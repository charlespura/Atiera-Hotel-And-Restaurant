<?php

namespace App\Hr4\Diagnostics;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Diagnostic scheduling requests (legacy app/Hr4/Diagnostics/RequestService.php): filing and resubmitting, and every
 * step after it (approve or return, confirm the clinic's endorsement, reschedule, change the clinic, cancel, complete
 * with the routing slip, bill the SOA). Each step throws RuleViolation with the message to show; the permission
 * checks are the caller's.
 */
final class RequestService
{
    private const STALE = 'This request was just changed by someone else. Check its status and try again.';

    public function __construct(
        private Diagnostics $diagnostics,
        private Notifier $notifier,
        private AuditTrail $audit,
        private UploadStore $uploads,
    ) {}

    /**
     * The employee's request still in progress (the form allows one at a time), or null.
     *
     * @return array<string, mixed>|null
     */
    public function openRequest(string $employeeId): ?array
    {
        return Db::one(
            'SELECT request_id, ref_no, status FROM diag_requests WHERE employee_id = ? AND status IN (?, ?, ?, ?) ORDER BY created_at DESC LIMIT 1',
            [$employeeId, ...Diagnostics::OPEN_STATUSES],
        );
    }

    /**
     * Active clinics for the scheduling form.
     *
     * @return list<array<string, mixed>>
     */
    public function activeBranches(): array
    {
        return Db::all('SELECT branch_id, code, name, region, email, address FROM diag_branches WHERE is_active = 1 ORDER BY name');
    }

    /** @return array<string, mixed>|null */
    public function branchName(string $branchId): ?array
    {
        return Db::one('SELECT code, name FROM diag_branches WHERE branch_id = ?', [$branchId]);
    }

    /**
     * Files a new request, or resubmits the employee's returned one ($editing). The branch box accepts
     * "Name (CODE)" from the list, the code alone, or the exact name. Returns [request id, ref no].
     *
     * @param array<string, mixed>|null $editing
     * @param array<string, mixed>|null $open
     * @param array<string, mixed>|null $profile
     * @return array{mixed, mixed}
     */
    public function submit(?array $profile, ?array $editing, ?array $open, string $typed, ?string $date, string $mobile, string $email, User $me): array
    {
        $today = date('Y-m-d');
        if (! $profile) {
            throw new RuleViolation(__('Your account is not linked to an employee record. Please contact HR.'));
        }
        if ($profile['missing']) {
            throw new RuleViolation(__('Your profile is missing: :value1. Ask HR to update it first.', ['value1' => implode(', ', $profile['missing'])]));
        }
        if ($open) {
            throw new RuleViolation(__('You already have a check-up request in progress (:value1, :value2).', ['value1' => $open['ref_no'], 'value2' => $open['status']]));
        }
        $code = preg_match('/\(([^()]+)\)\s*$/', $typed, $match) ? $match[1] : $typed;
        $branch = Db::one('SELECT * FROM diag_branches WHERE is_active = 1 AND (code = ? OR name = ?) LIMIT 1', [$code, $typed]);
        $mobile = mb_substr($mobile, 0, 32);
        $email = mb_substr(strtolower($email), 0, 160);
        if (! $branch) {
            throw new RuleViolation(__('Choose a diagnostic center from the list.'));
        }
        if (! $date || $date < $today) {
            throw new RuleViolation(__('Choose a schedule date from today onwards. Past dates cannot be booked.'));
        }
        if ($date > date('Y-m-d', (int) strtotime('+1 year'))) {
            throw new RuleViolation(__('Book within the next 12 months.'));
        }
        if (! preg_match('/^[0-9+()\s-]{7,20}$/', $mobile)) {
            throw new RuleViolation(__('Enter a valid mobile number, e.g. 0917 555 0192.'));
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }
        $values = [$profile['department_id'], $branch['branch_id'], $date, $profile['patient_name'], $profile['age'], $profile['gender'],
            $profile['position_title'], $profile['cost_center'], $mobile, $email];
        if ($editing) {
            $id = $editing['request_id'];
            if (! Db::exec('UPDATE diag_requests SET department_id = ?, branch_id = ?, schedule_date = ?, patient_name = ?, age = ?, gender = ?, position_title = ?,
                                  cost_center = ?, mobile = ?, email = ?, status = ?, proposed_date = NULL, package_id = NULL, referral_file = NULL,
                                  referral_sent_to = NULL, signatory_name = NULL, approved_by = NULL, approved_at = NULL, endorsed_by = NULL, endorsed_at = NULL
                            WHERE request_id = ? AND status = ?', [...$values, Diagnostics::FOR_APPROVAL, $id, Diagnostics::RETURNED])) {
                throw new RuleViolation(__('This request is no longer returned to you. Refresh and check its status.'));
            }
            $this->diagnostics->forget($editing['referral_file']);
            $ref = $editing['ref_no'];
            $this->diagnostics->log($id, 'Resubmitted', 'Resubmitted by the employee: '.$branch['name'].' on '.$date.'.');
        } else {
            $id = (string) Str::uuid();
            $ref = Db::tx(function () use ($id, $values, $profile, $me): string {
                Db::exec(
                    'INSERT INTO diag_requests (request_id, department_id, branch_id, schedule_date, patient_name, age, gender, position_title, cost_center,
                                                mobile, email, employee_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, ...$values, $profile['employee_id'], $me->user_id],
                );
                // The running number is the row's AUTO_INCREMENT seq (legacy read it from insert_id).
                $ref = Diagnostics::refNo((int) Db::val('SELECT seq FROM diag_requests WHERE request_id = ?', [$id]), $profile['department_code']);
                Db::exec('UPDATE diag_requests SET ref_no = ? WHERE request_id = ?', [$ref, $id]);

                return $ref;
            });
            $this->diagnostics->log($id, 'Submitted', null);
        }
        $this->notifier->permission(
            'diagnostic.approve',
            $profile['department_id'],
            'diag_requests',
            $id,
            $editing ? 'Check-up request resubmitted' : 'New check-up request',
            $profile['patient_name'].' ('.$profile['position_title'].') requested a check-up at '.$branch['name'].' on '.Format::date($date).' · '.$ref.'.',
        );
        $this->audit->log(
            $editing ? 'diagnostics.request.resubmit' : 'diagnostics.request.submit',
            ['ref_no' => $ref, 'branch' => $branch['name'], 'schedule_date' => $date],
        );

        return [$id, $ref];
    }

    /**
     * HR approves under a package (the chosen one, or the one for the employee's tier); returns the receipt to show.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public function approve(array $request, string $remarks, string $packageId, User $me): array
    {
        $id = $request['request_id'];
        if ($request['status'] !== Diagnostics::FOR_APPROVAL) {
            throw new RuleViolation(__('This request is no longer waiting for approval.'));
        }
        if ($this->diagnostics->isMine($me, $request)) {
            throw new RuleViolation(__('You cannot approve your own request. Another HR approver must review it.'));
        }
        if (! Db::val('SELECT is_active FROM diag_branches WHERE branch_id = ?', [$request['branch_id']])) {
            throw new RuleViolation(__(':value1 is no longer an active clinic. Return the request so the employee can pick another one.', ['value1' => $request['branch_name']]));
        }
        $note = mb_substr($remarks, 0, 500);
        $package = Db::one('SELECT * FROM diag_packages WHERE package_id = ? AND is_active = 1', [$packageId])
            ?? $this->diagnostics->packageForTier($this->diagnostics->profile($request['employee_id'])['tier'] ?? 'Staff');
        if (! $package) {
            throw new RuleViolation(__('There is no active check-up package. Add one in Clinic setup → Packages first.'));
        }
        $draft = ['package_id' => $package['package_id'], 'package_code' => $package['code'], 'package_name' => $package['name'], 'package_tests' => $package['tests']] + $request;
        [$file, $signatory] = $this->diagnostics->makeReferral($draft);
        [$to] = $this->diagnostics->recipients($draft);
        $changed = Db::exec(
            'UPDATE diag_requests SET status = ?, package_id = ?, approved_by = ?, approved_at = NOW(), referral_file = ?, referral_sent_to = ?,
                                   signatory_name = ?, proposed_date = NULL WHERE request_id = ? AND status = ?',
            [Diagnostics::PENDING, $package['package_id'], $me->user_id, $file, mb_substr(implode(', ', $to), 0, 255), $signatory['name'], $id, Diagnostics::FOR_APPROVAL],
        );
        if (! $changed) {
            $this->diagnostics->forget($file);
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->log($id, 'Approved', $note !== '' ? $note : 'Approved under '.$package['name'].'. Referral slip sent to '.$request['branch_name'].'.');
        [$sent, $to, $cc] = $this->diagnostics->emailReferral($draft, $file, 'new');
        $this->diagnostics->notifyPatient(
            $request,
            'Check-up request approved',
            'Your check-up request '.$request['ref_no'].' was approved under '.$package['name'].'. The referral slip was sent to '
            .$request['branch_name'].' for '.Format::date($request['schedule_date']).'. HR will tell you once the clinic confirms.',
        );
        $this->audit->log('diagnostics.request.approve', ['ref_no' => $request['ref_no'], 'package' => $package['name'], 'branch' => $request['branch_name'],
            'schedule_date' => $request['schedule_date'], 'signatory' => $signatory['name']], ['target_user_id' => $request['user_id']]);

        return ['id' => $id, 'title' => 'Request approved!', 'line' => 'Referral slip generated automatically ('.$package['name'].')',
            'to' => $to, 'cc' => $cc, 'sent' => $sent];
    }

    /**
     * HR returns the request to the employee with remarks; returns the message to show.
     *
     * @param array<string, mixed> $request
     */
    public function returnToEmployee(array $request, string $remarks): string
    {
        $id = $request['request_id'];
        $note = mb_substr($remarks, 0, 500);
        if ($request['status'] !== Diagnostics::FOR_APPROVAL) {
            throw new RuleViolation(__('Only a request waiting for approval can be returned.'));
        }
        if ($note === '') {
            throw new RuleViolation(__('Add remarks so the employee knows what to fix.'));
        }
        if (! Db::exec('UPDATE diag_requests SET status = ? WHERE request_id = ? AND status = ?', [Diagnostics::RETURNED, $id, Diagnostics::FOR_APPROVAL])) {
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->log($id, 'Returned', $note);
        $this->diagnostics->notifyPatient(
            $request,
            'Check-up request returned',
            'Your check-up request '.$request['ref_no'].' was returned: '.$note.' Edit and resubmit it, or cancel it.',
            true,
        );
        $this->audit->log('diagnostics.request.return', ['ref_no' => $request['ref_no'], 'remarks' => $note], ['target_user_id' => $request['user_id']]);

        return 'Request '.$request['ref_no'].' returned to '.$request['patient_name'].' with your remarks.';
    }

    /**
     * HR records that the clinic confirmed the schedule; returns the message to show.
     *
     * @param array<string, mixed> $request
     */
    public function confirm(array $request, string $remarks, User $me): string
    {
        $id = $request['request_id'];
        if ($request['status'] !== Diagnostics::PENDING) {
            throw new RuleViolation(__('Only an approved request waiting for the clinic can be confirmed.'));
        }
        $note = mb_substr($remarks, 0, 500);
        if (! Db::exec(
            'UPDATE diag_requests SET status = ?, endorsed_by = ?, endorsed_at = NOW() WHERE request_id = ? AND status = ?',
            [Diagnostics::ENDORSED, $me->user_id, $id, Diagnostics::PENDING],
        )) {
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->log($id, 'Endorsed', $note !== '' ? $note : $request['branch_name'].' confirmed the schedule on '.Format::date($request['schedule_date']).'.', $note !== '');
        $this->diagnostics->notifyPatient(
            $request,
            'Check-up schedule confirmed',
            'Your check-up on '.Format::date($request['schedule_date']).' at '.$request['branch_name'].' is confirmed ('.$request['ref_no']
            .'). Bring a company ID. After the check-up, upload the signed routing slip in ATIERA.',
        );
        $this->audit->log('diagnostics.request.endorse', ['ref_no' => $request['ref_no'], 'branch' => $request['branch_name'], 'schedule_date' => $request['schedule_date']], ['target_user_id' => $request['user_id']]);

        return 'Endorsement confirmed. '.$request['patient_name'].' was notified.';
    }

    /**
     * Moves the date before the clinic confirms: "direct" moves and confirms it, "return" asks the employee to
     * confirm the clinic's proposed date. Returns the message to show.
     *
     * @param array<string, mixed> $request
     */
    public function reschedule(array $request, ?string $newDate, string $mode, string $reason, User $me): string
    {
        $id = $request['request_id'];
        if ($request['status'] !== Diagnostics::PENDING) {
            throw new RuleViolation(__('The date can be changed only while the clinic has not confirmed yet.'));
        }
        $mode = $mode === 'return' ? 'return' : 'direct';
        $reason = mb_substr($reason, 0, 300);
        if (! $newDate || $newDate < date('Y-m-d')) {
            throw new RuleViolation(__('Choose a new date from today onwards.'));
        }
        if ($newDate === $request['schedule_date']) {
            throw new RuleViolation(__('That is already the scheduled date.'));
        }
        if ($reason === '') {
            throw new RuleViolation(__('Enter the reason or the clinic\'s note.'));
        }
        if ($mode === 'direct') {
            $draft = ['schedule_date' => $newDate] + $request;
            [$file, $signatory] = $this->diagnostics->makeReferral($draft);
            if (! Db::exec('UPDATE diag_requests SET schedule_date = ?, status = ?, endorsed_by = ?, endorsed_at = NOW(), referral_file = ?, signatory_name = ?
                           WHERE request_id = ? AND status = ?', [$newDate, Diagnostics::ENDORSED, $me->user_id, $file, $signatory['name'], $id, Diagnostics::PENDING])) {
                $this->diagnostics->forget($file);
                throw new RuleViolation(__(self::STALE));
            }
            $this->diagnostics->forget($request['referral_file']);
            $this->diagnostics->log($id, 'Rescheduled', 'Rescheduled from '.$request['schedule_date'].' to '.$newDate.' & confirmed. Reason: '.$reason);
            $this->diagnostics->emailReferral($draft, $file, 'date');
            $this->diagnostics->notifyPatient(
                $request,
                'Check-up moved to '.Format::date($newDate),
                'Your check-up '.$request['ref_no'].' at '.$request['branch_name'].' was moved from '.Format::date($request['schedule_date']).' to '
                .Format::date($newDate).' and is confirmed. Reason: '.$reason,
            );
            $message = 'Schedule date updated to '.$newDate.' and endorsement confirmed! Notification sent to the patient and HR.';
        } else {
            if (! Db::exec('UPDATE diag_requests SET status = ?, proposed_date = ? WHERE request_id = ? AND status = ?', [Diagnostics::RETURNED, $newDate, $id, Diagnostics::PENDING])) {
                throw new RuleViolation(__(self::STALE));
            }
            $this->diagnostics->log($id, 'Returned for new date', 'The clinic proposes '.$newDate.' instead of '.$request['schedule_date'].'. Reason: '.$reason
                .' Please confirm the new date (or choose another) and resubmit.');
            $this->diagnostics->notifyPatient(
                $request,
                'Please confirm a new check-up date',
                'The clinic cannot take you on '.Format::date($request['schedule_date']).' and proposes '.Format::date($newDate).' ('.$reason
                .'). Open request '.$request['ref_no'].', confirm the date and resubmit.',
                true,
            );
            $message = 'Request returned to '.$request['patient_name'].' to confirm '.Format::date($newDate).'.';
        }
        $this->audit->log('diagnostics.request.reschedule', ['ref_no' => $request['ref_no'], 'from' => $request['schedule_date'], 'to' => $newDate, 'mode' => $mode, 'reason' => $reason], ['target_user_id' => $request['user_id']]);

        return $message;
    }

    /**
     * Moves the request to another clinic (and the date given) before it confirms; returns the receipt to show.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    public function changeBranch(array $request, string $branchId, ?string $newDate, string $reason): array
    {
        $id = $request['request_id'];
        if ($request['status'] !== Diagnostics::PENDING) {
            throw new RuleViolation(__('The clinic can be changed only while it has not confirmed yet.'));
        }
        $branch = Db::one('SELECT * FROM diag_branches WHERE branch_id = ? AND is_active = 1', [$branchId]);
        $reason = mb_substr($reason, 0, 300);
        if (! $branch) {
            throw new RuleViolation(__('Choose an active diagnostic center.'));
        }
        if ($branch['branch_id'] === $request['branch_id']) {
            throw new RuleViolation(__('The request is already at :value1.', ['value1' => $branch['name']]));
        }
        if (! $newDate || ($newDate !== $request['schedule_date'] && $newDate < date('Y-m-d'))) {
            throw new RuleViolation(__('The new schedule date must be today or later. Leave it blank to keep the current date.'));
        }
        if ($reason === '') {
            throw new RuleViolation(__('Enter the reason for the transfer.'));
        }
        $draft = ['branch_id' => $branch['branch_id'], 'branch_code' => $branch['code'], 'branch_name' => $branch['name'], 'branch_email' => $branch['email'],
            'branch_address' => $branch['address'], 'schedule_date' => $newDate] + $request;
        [$file, $signatory] = $this->diagnostics->makeReferral($draft);
        [$to] = $this->diagnostics->recipients($draft);
        if (! Db::exec(
            'UPDATE diag_requests SET branch_id = ?, schedule_date = ?, referral_file = ?, referral_sent_to = ?, signatory_name = ? WHERE request_id = ? AND status = ?',
            [$branch['branch_id'], $newDate, $file, mb_substr(implode(', ', $to), 0, 255), $signatory['name'], $id, Diagnostics::PENDING],
        )) {
            $this->diagnostics->forget($file);
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->forget($request['referral_file']);
        $this->diagnostics->log($id, 'Clinic changed', 'Diagnostic center changed from "'.$request['branch_name'].'" to "'.$branch['name'].'".'
            .($newDate !== $request['schedule_date'] ? ' New date: '.$newDate.'.' : '').' Reason: '.$reason);
        [$sent, $to, $cc] = $this->diagnostics->emailReferral($draft, $file, 'branch');
        $this->diagnostics->notifyPatient(
            $request,
            'Check-up moved to '.$branch['name'],
            'Your check-up '.$request['ref_no'].' was moved to '.$branch['name'].' ('.$branch['address'].') on '.Format::date($newDate).'. Reason: '.$reason,
        );
        $this->audit->log('diagnostics.request.change_branch', ['ref_no' => $request['ref_no'], 'from' => $request['branch_name'], 'to' => $branch['name'],
            'schedule_date' => $newDate, 'reason' => $reason], ['target_user_id' => $request['user_id']]);

        return ['id' => $id, 'title' => 'Diagnostic center updated to '.$branch['name'].'!',
            'line' => 'Referral slip regenerated automatically', 'to' => $to, 'cc' => $cc, 'sent' => $sent];
    }

    /**
     * The employee cancels their own returned request; returns the message to show.
     *
     * @param array<string, mixed> $request
     */
    public function cancel(array $request, User $me): string
    {
        $id = $request['request_id'];
        if (! $this->diagnostics->isMine($me, $request) || $request['status'] !== Diagnostics::RETURNED) {
            throw new RuleViolation(__('Only your own returned request can be cancelled.'));
        }
        if (! Db::exec('UPDATE diag_requests SET status = ? WHERE request_id = ? AND status = ?', [Diagnostics::CANCELLED, $id, Diagnostics::RETURNED])) {
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->log($id, 'Cancelled', 'Cancelled by the employee.', false);
        $this->audit->log('diagnostics.request.cancel', ['ref_no' => $request['ref_no']], ['target_user_id' => $request['user_id']]);

        return 'Request '.$request['ref_no'].' cancelled.';
    }

    /**
     * The employee records the check-up as done and uploads the signed routing slip.
     *
     * @param array<string, mixed> $request
     */
    public function complete(array $request, ?string $actual, ?UploadedFile $upload, User $me): void
    {
        $id = $request['request_id'];
        $today = date('Y-m-d');
        if (! $this->diagnostics->isMine($me, $request) || $request['status'] !== Diagnostics::ENDORSED) {
            throw new RuleViolation(__('Only your own confirmed check-up can be completed.'));
        }
        if (! $actual || $actual > $today) {
            throw new RuleViolation(__('Enter the date you actually had the check-up (today or earlier).'));
        }
        if ($actual < substr((string) $request['created_at'], 0, 10)) {
            throw new RuleViolation(__('The check-up date cannot be before you filed the request.'));
        }
        if (! $upload) {
            throw new RuleViolation(__('Please choose a file to upload.'));
        }
        $file = $this->uploads->store($upload, 'diagnostics', Diagnostics::ROUTING_TYPES, 10485760);
        $name = mb_substr((string) preg_replace('/[^\pL\pN ._()-]/u', '_', $upload->getClientOriginalName() ?: 'routing-slip'), 0, 160);
        if (! Db::exec('UPDATE diag_requests SET status = ?, actual_checkup_date = ?, routing_slip_file = ?, routing_slip_name = ?, completed_at = NOW()
                       WHERE request_id = ? AND status = ?', [Diagnostics::COMPLETED, $actual, $file, $name, $id, Diagnostics::ENDORSED])) {
            $this->diagnostics->forget($file);
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->log($id, 'Check-up completed', 'Check-up done on '.$actual.'. Routing slip uploaded.', false);
        $this->notifier->permission(
            'diagnostic.bill',
            $request['department_id'],
            'diag_requests',
            $id,
            'Check-up completed: SOA needed',
            $request['patient_name'].' finished the check-up at '.$request['branch_name'].' on '.Format::date($actual).' ('.$request['ref_no']
            .'). Encode the clinic\'s statement of account when it arrives.',
        );
        $this->audit->log('diagnostics.request.complete', ['ref_no' => $request['ref_no'], 'actual_checkup_date' => $actual]);
    }

    /**
     * HR encodes the clinic's statement of account, which closes the request; returns the message to show.
     *
     * @param array<string, mixed> $request
     */
    public function bill(array $request, string $soaRef, ?string $soaDate, float $amount, ?string $due, User $me): string
    {
        $id = $request['request_id'];
        if ($request['status'] !== Diagnostics::COMPLETED) {
            throw new RuleViolation(__('Only a completed check-up can be billed.'));
        }
        $soaRef = mb_substr($soaRef, 0, 40);
        $amount = round($amount, 2);
        if ($soaRef === '' || ! $soaDate || ! $due || $amount <= 0) {
            throw new RuleViolation(__('Fill in the SOA number, SOA date, billing amount and payment due date.'));
        }
        if ($amount > 999999) {
            throw new RuleViolation(__('The billing amount looks too high. Check it and try again.'));
        }
        if ($soaDate < $request['actual_checkup_date']) {
            throw new RuleViolation(__('The SOA date cannot be before the check-up date (:value1).', ['value1' => $request['actual_checkup_date']]));
        }
        if ($due < $soaDate) {
            throw new RuleViolation(__('The payment due date cannot be before the SOA date.'));
        }
        if (! Db::exec('UPDATE diag_requests SET status = ?, soa_ref = ?, soa_date = ?, soa_amount = ?, soa_due_date = ?, billed_by = ?, billed_at = NOW()
                       WHERE request_id = ? AND status = ?', [Diagnostics::BILLED, $soaRef, $soaDate, $amount, $due, $me->user_id, $id, Diagnostics::COMPLETED])) {
            throw new RuleViolation(__(self::STALE));
        }
        $this->diagnostics->log($id, 'Billed', 'SOA '.$soaRef.' of '.Format::money($amount).' encoded; due '.$due.'.', false);
        $this->audit->log('diagnostics.request.bill', ['ref_no' => $request['ref_no'], 'soa_ref' => $soaRef, 'amount' => $amount, 'due' => $due], ['target_user_id' => $request['user_id']]);

        return 'SOA saved. Request '.$request['ref_no'].' is now Billed / Closed.';
    }

    /**
     * Clinics a pending request can move to (active, not its own).
     *
     * @return list<array<string, mixed>>
     */
    public function otherBranches(string $branchId): array
    {
        return Db::all('SELECT branch_id, code, name FROM diag_branches WHERE is_active = 1 AND branch_id <> ? ORDER BY name', [$branchId]);
    }

    /**
     * The requests list the user may see: [counts by status, rows]. Approvers see "For Approval" first,
     * everyone else their "Returned" ones.
     *
     * @return array{array<array-key, int>, list<array<string, mixed>>}
     */
    public function list(User $user, string $status, string $search, bool $approver): array
    {
        [$scope, $params] = $this->diagnostics->listScope($user);
        $where = [$scope];
        $counts = array_map('intval', array_column(Db::all("SELECT r.status, COUNT(*) AS n FROM diag_requests r WHERE $scope GROUP BY r.status", $params), 'n', 'status'));
        if ($status !== '') {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = '(r.ref_no LIKE ? OR r.patient_name LIKE ? OR r.position_title LIKE ? OR b.name LIKE ? OR b.code LIKE ? OR r.status LIKE ? OR r.cost_center LIKE ?)';
            array_push($params, ...array_fill(0, 7, '%'.$search.'%'));
        }
        $rows = Db::all('SELECT r.request_id, r.ref_no, r.patient_name, r.gender, r.position_title, r.schedule_date, r.cost_center, r.status, b.name AS branch_name
                           FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id
                          WHERE '.implode(' AND ', $where).'
                          ORDER BY r.status = ? DESC, r.created_at DESC', [...$params, $approver ? Diagnostics::FOR_APPROVAL : Diagnostics::RETURNED]);

        return [$counts, $rows];
    }
}
