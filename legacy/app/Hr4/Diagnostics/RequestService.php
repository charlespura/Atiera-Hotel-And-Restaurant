<?php

namespace Atiera\Hr4\Diagnostics;

use mysqli;
use RuntimeException;

/**
 * Diagnostic scheduling requests: filing and resubmitting, and every step after it (approve or return,
 * confirm the clinic's endorsement, reschedule, change the clinic, cancel, complete with the routing slip,
 * bill the SOA). The process and its rules: app/Hr4/Diagnostics/diagnostics.php and docs/diagnostic-scheduling.md.
 * Each step throws RuntimeException with the message to show; the permission checks are the caller's.
 */
final class RequestService
{
    private const STALE = 'This request was just changed by someone else. Check its status and try again.';

    public function __construct()
    {
        require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
    }

    /** The employee's request still in progress (the form allows one at a time), or null. */
    public function openRequest(string $employeeId): ?array
    {
        return hr_one(
            'SELECT request_id, ref_no, status FROM diag_requests WHERE employee_id = ? AND status IN (?, ?, ?, ?) ORDER BY created_at DESC LIMIT 1',
            [$employeeId, ...DIAG_OPEN_STATUSES]
        );
    }

    /** Active clinics for the scheduling form. */
    public function activeBranches(): array
    {
        return hr_all('SELECT branch_id, code, name, region, email, address FROM diag_branches WHERE is_active = 1 ORDER BY name');
    }

    public function branchName(string $branchId): ?array
    {
        return hr_one('SELECT code, name FROM diag_branches WHERE branch_id = ?', [$branchId]);
    }

    /**
     * Files a new request, or resubmits the employee's returned one ($editing). The branch box accepts
     * "Name (CODE)" from the list, the code alone, or the exact name. Returns [request id, ref no].
     */
    public function submit(?array $profile, ?array $editing, ?array $open, string $typed, ?string $date, string $mobile, string $email, array $me): array
    {
        $today = date('Y-m-d');
        if (!$profile) {
            throw new RuntimeException('Your account is not linked to an employee record. Please contact HR.');
        }
        if ($profile['missing']) {
            throw new RuntimeException('Your profile is missing: ' . implode(', ', $profile['missing']) . '. Ask HR to update it first.');
        }
        if ($open) {
            throw new RuntimeException('You already have a check-up request in progress (' . $open['ref_no'] . ', ' . $open['status'] . ').');
        }
        $code = preg_match('/\(([^()]+)\)\s*$/', $typed, $match) ? $match[1] : $typed;
        $branch = hr_one('SELECT * FROM diag_branches WHERE is_active = 1 AND (code = ? OR name = ?) LIMIT 1', [$code, $typed]);
        $mobile = mb_substr($mobile, 0, 32);
        $email = mb_substr(strtolower($email), 0, 160);
        if (!$branch) {
            throw new RuntimeException('Choose a diagnostic center from the list.');
        }
        if (!$date || $date < $today) {
            throw new RuntimeException('Choose a schedule date from today onwards. Past dates cannot be booked.');
        }
        if ($date > date('Y-m-d', strtotime('+1 year'))) {
            throw new RuntimeException('Book within the next 12 months.');
        }
        if (!preg_match('/^[0-9+()\s-]{7,20}$/', $mobile)) {
            throw new RuntimeException('Enter a valid mobile number, e.g. 0917 555 0192.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        $values = [$profile['department_id'], $branch['branch_id'], $date, $profile['patient_name'], $profile['age'], $profile['gender'],
                   $profile['position_title'], $profile['cost_center'], $mobile, $email];
        if ($editing) {
            $id = $editing['request_id'];
            if (!hr_exec('UPDATE diag_requests SET department_id = ?, branch_id = ?, schedule_date = ?, patient_name = ?, age = ?, gender = ?, position_title = ?,
                                  cost_center = ?, mobile = ?, email = ?, status = ?, proposed_date = NULL, package_id = NULL, referral_file = NULL,
                                  referral_sent_to = NULL, signatory_name = NULL, approved_by = NULL, approved_at = NULL, endorsed_by = NULL, endorsed_at = NULL
                            WHERE request_id = ? AND status = ?', [...$values, DIAG_FOR_APPROVAL, $id, DIAG_RETURNED])) {
                throw new RuntimeException('This request is no longer returned to you. Refresh and check its status.');
            }
            if ($editing['referral_file']) {
                @unlink(hr_private_path($editing['referral_file']));
            }
            $ref = $editing['ref_no'];
            diag_log($id, 'Resubmitted', 'Resubmitted by the employee: ' . $branch['name'] . ' on ' . $date . '.');
        } else {
            $id = hr_uuid();
            $ref = hr_tx(static function (mysqli $db) use ($id, $values, $profile, $me): string {
                hr_exec(
                    'INSERT INTO diag_requests (request_id, department_id, branch_id, schedule_date, patient_name, age, gender, position_title, cost_center,
                                                    mobile, email, employee_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$id, ...$values, $profile['employee_id'], $me['user_id']]
                );
                $ref = diag_ref_no((int) $db->insert_id, $profile['department_code']);
                hr_exec('UPDATE diag_requests SET ref_no = ? WHERE request_id = ?', [$ref, $id]);

                return $ref;
            });
            diag_log($id, 'Submitted', null);
        }
        hr_notify_permission(
            'diagnostic.approve',
            $profile['department_id'],
            'diag_requests',
            $id,
            $editing ? 'Check-up request resubmitted' : 'New check-up request',
            $profile['patient_name'] . ' (' . $profile['position_title'] . ') requested a check-up at ' . $branch['name'] . ' on ' . hr_date($date) . ' · ' . $ref . '.'
        );
        hr_audit(
            $editing ? 'diagnostics.request.resubmit' : 'diagnostics.request.submit',
            ['ref_no' => $ref, 'branch' => $branch['name'], 'schedule_date' => $date]
        );

        return [$id, $ref];
    }

    /** HR approves under a package (the chosen one, or the one for the employee's tier); returns the receipt to show. */
    public function approve(array $request, string $remarks, string $packageId, array $me): array
    {
        $id = $request['request_id'];
        if ($request['status'] !== DIAG_FOR_APPROVAL) {
            throw new RuntimeException('This request is no longer waiting for approval.');
        }
        if (diag_is_mine($request)) {
            throw new RuntimeException('You cannot approve your own request. Another HR approver must review it.');
        }
        if (!hr_val('SELECT is_active FROM diag_branches WHERE branch_id = ?', [$request['branch_id']])) {
            throw new RuntimeException($request['branch_name'] . ' is no longer an active clinic. Return the request so the employee can pick another one.');
        }
        $note = mb_substr($remarks, 0, 500);
        $package = hr_one('SELECT * FROM diag_packages WHERE package_id = ? AND is_active = 1', [$packageId])
            ?? diag_package_for_tier(diag_profile($request['employee_id'])['tier'] ?? 'Staff');
        if (!$package) {
            throw new RuntimeException('There is no active check-up package. Add one in Clinic setup → Packages first.');
        }
        $draft = ['package_id' => $package['package_id'], 'package_code' => $package['code'], 'package_name' => $package['name'], 'package_tests' => $package['tests']] + $request;
        [$file, $signatory] = diag_make_referral($draft);
        [$to] = diag_recipients($draft);
        $changed = hr_exec(
            'UPDATE diag_requests SET status = ?, package_id = ?, approved_by = ?, approved_at = NOW(), referral_file = ?, referral_sent_to = ?,
                                   signatory_name = ?, proposed_date = NULL WHERE request_id = ? AND status = ?',
            [DIAG_PENDING, $package['package_id'], $me['user_id'], $file, mb_substr(implode(', ', $to), 0, 255), $signatory['name'], $id, DIAG_FOR_APPROVAL]
        );
        if (!$changed) {
            @unlink(hr_private_path($file));
            throw new RuntimeException(self::STALE);
        }
        diag_log($id, 'Approved', $note !== '' ? $note : 'Approved under ' . $package['name'] . '. Referral slip sent to ' . $request['branch_name'] . '.');
        [$sent, $to, $cc] = diag_email_referral($draft, $file, 'new');
        diag_notify_patient(
            $request,
            'Check-up request approved',
            'Your check-up request ' . $request['ref_no'] . ' was approved under ' . $package['name'] . '. The referral slip was sent to '
            . $request['branch_name'] . ' for ' . hr_date($request['schedule_date']) . '. HR will tell you once the clinic confirms.'
        );
        hr_audit('diagnostics.request.approve', ['ref_no' => $request['ref_no'], 'package' => $package['name'], 'branch' => $request['branch_name'],
            'schedule_date' => $request['schedule_date'], 'signatory' => $signatory['name']], $request['user_id']);

        return ['id' => $id, 'title' => 'Request approved!', 'line' => 'Referral slip generated automatically (' . $package['name'] . ')',
            'to' => $to, 'cc' => $cc, 'sent' => $sent];
    }

    /** HR returns the request to the employee with remarks; returns the message to show. */
    public function returnToEmployee(array $request, string $remarks): string
    {
        $id = $request['request_id'];
        $note = mb_substr($remarks, 0, 500);
        if ($request['status'] !== DIAG_FOR_APPROVAL) {
            throw new RuntimeException('Only a request waiting for approval can be returned.');
        }
        if ($note === '') {
            throw new RuntimeException('Add remarks so the employee knows what to fix.');
        }
        if (!hr_exec('UPDATE diag_requests SET status = ? WHERE request_id = ? AND status = ?', [DIAG_RETURNED, $id, DIAG_FOR_APPROVAL])) {
            throw new RuntimeException(self::STALE);
        }
        diag_log($id, 'Returned', $note);
        diag_notify_patient(
            $request,
            'Check-up request returned',
            'Your check-up request ' . $request['ref_no'] . ' was returned: ' . $note . ' Edit and resubmit it, or cancel it.',
            true
        );
        hr_audit('diagnostics.request.return', ['ref_no' => $request['ref_no'], 'remarks' => $note], $request['user_id']);

        return 'Request ' . $request['ref_no'] . ' returned to ' . $request['patient_name'] . ' with your remarks.';
    }

    /** HR records that the clinic confirmed the schedule; returns the message to show. */
    public function confirm(array $request, string $remarks, array $me): string
    {
        $id = $request['request_id'];
        if ($request['status'] !== DIAG_PENDING) {
            throw new RuntimeException('Only an approved request waiting for the clinic can be confirmed.');
        }
        $note = mb_substr($remarks, 0, 500);
        if (!hr_exec(
            'UPDATE diag_requests SET status = ?, endorsed_by = ?, endorsed_at = NOW() WHERE request_id = ? AND status = ?',
            [DIAG_ENDORSED, $me['user_id'], $id, DIAG_PENDING]
        )) {
            throw new RuntimeException(self::STALE);
        }
        diag_log($id, 'Endorsed', $note !== '' ? $note : $request['branch_name'] . ' confirmed the schedule on ' . hr_date($request['schedule_date']) . '.', $note !== '');
        diag_notify_patient(
            $request,
            'Check-up schedule confirmed',
            'Your check-up on ' . hr_date($request['schedule_date']) . ' at ' . $request['branch_name'] . ' is confirmed (' . $request['ref_no']
            . '). Bring a company ID. After the check-up, upload the signed routing slip in ATIERA.'
        );
        hr_audit('diagnostics.request.endorse', ['ref_no' => $request['ref_no'], 'branch' => $request['branch_name'], 'schedule_date' => $request['schedule_date']], $request['user_id']);

        return 'Endorsement confirmed. ' . $request['patient_name'] . ' was notified.';
    }

    /**
     * Moves the date before the clinic confirms: "direct" moves and confirms it, "return" asks the employee to
     * confirm the clinic's proposed date. Returns the message to show.
     */
    public function reschedule(array $request, ?string $newDate, string $mode, string $reason, array $me): string
    {
        $id = $request['request_id'];
        if ($request['status'] !== DIAG_PENDING) {
            throw new RuntimeException('The date can be changed only while the clinic has not confirmed yet.');
        }
        $mode = $mode === 'return' ? 'return' : 'direct';
        $reason = mb_substr($reason, 0, 300);
        if (!$newDate || $newDate < date('Y-m-d')) {
            throw new RuntimeException('Choose a new date from today onwards.');
        }
        if ($newDate === $request['schedule_date']) {
            throw new RuntimeException('That is already the scheduled date.');
        }
        if ($reason === '') {
            throw new RuntimeException('Enter the reason or the clinic\'s note.');
        }
        if ($mode === 'direct') {
            $draft = ['schedule_date' => $newDate] + $request;
            [$file, $signatory] = diag_make_referral($draft);
            if (!hr_exec('UPDATE diag_requests SET schedule_date = ?, status = ?, endorsed_by = ?, endorsed_at = NOW(), referral_file = ?, signatory_name = ?
                           WHERE request_id = ? AND status = ?', [$newDate, DIAG_ENDORSED, $me['user_id'], $file, $signatory['name'], $id, DIAG_PENDING])) {
                @unlink(hr_private_path($file));
                throw new RuntimeException(self::STALE);
            }
            if ($request['referral_file']) {
                @unlink(hr_private_path($request['referral_file']));
            }
            diag_log($id, 'Rescheduled', 'Rescheduled from ' . $request['schedule_date'] . ' to ' . $newDate . ' & confirmed. Reason: ' . $reason);
            diag_email_referral($draft, $file, 'date');
            diag_notify_patient(
                $request,
                'Check-up moved to ' . hr_date($newDate),
                'Your check-up ' . $request['ref_no'] . ' at ' . $request['branch_name'] . ' was moved from ' . hr_date($request['schedule_date']) . ' to '
                . hr_date($newDate) . ' and is confirmed. Reason: ' . $reason
            );
            $message = 'Schedule date updated to ' . $newDate . ' and endorsement confirmed! Notification sent to the patient and HR.';
        } else {
            if (!hr_exec('UPDATE diag_requests SET status = ?, proposed_date = ? WHERE request_id = ? AND status = ?', [DIAG_RETURNED, $newDate, $id, DIAG_PENDING])) {
                throw new RuntimeException(self::STALE);
            }
            diag_log($id, 'Returned for new date', 'The clinic proposes ' . $newDate . ' instead of ' . $request['schedule_date'] . '. Reason: ' . $reason
                . ' Please confirm the new date (or choose another) and resubmit.');
            diag_notify_patient(
                $request,
                'Please confirm a new check-up date',
                'The clinic cannot take you on ' . hr_date($request['schedule_date']) . ' and proposes ' . hr_date($newDate) . ' (' . $reason
                . '). Open request ' . $request['ref_no'] . ', confirm the date and resubmit.',
                true
            );
            $message = 'Request returned to ' . $request['patient_name'] . ' to confirm ' . hr_date($newDate) . '.';
        }
        hr_audit('diagnostics.request.reschedule', ['ref_no' => $request['ref_no'], 'from' => $request['schedule_date'], 'to' => $newDate, 'mode' => $mode, 'reason' => $reason], $request['user_id']);

        return $message;
    }

    /** Moves the request to another clinic (and the date given, null if it was not a date) before it confirms; returns the receipt to show. */
    public function changeBranch(array $request, string $branchId, ?string $newDate, string $reason): array
    {
        $id = $request['request_id'];
        if ($request['status'] !== DIAG_PENDING) {
            throw new RuntimeException('The clinic can be changed only while it has not confirmed yet.');
        }
        $branch = hr_one('SELECT * FROM diag_branches WHERE branch_id = ? AND is_active = 1', [$branchId]);
        $reason = mb_substr($reason, 0, 300);
        if (!$branch) {
            throw new RuntimeException('Choose an active diagnostic center.');
        }
        if ($branch['branch_id'] === $request['branch_id']) {
            throw new RuntimeException('The request is already at ' . $branch['name'] . '.');
        }
        if (!$newDate || ($newDate !== $request['schedule_date'] && $newDate < date('Y-m-d'))) {
            throw new RuntimeException('The new schedule date must be today or later. Leave it blank to keep the current date.');
        }
        if ($reason === '') {
            throw new RuntimeException('Enter the reason for the transfer.');
        }
        $draft = ['branch_id' => $branch['branch_id'], 'branch_code' => $branch['code'], 'branch_name' => $branch['name'], 'branch_email' => $branch['email'],
                  'branch_address' => $branch['address'], 'schedule_date' => $newDate] + $request;
        [$file, $signatory] = diag_make_referral($draft);
        [$to] = diag_recipients($draft);
        if (!hr_exec(
            'UPDATE diag_requests SET branch_id = ?, schedule_date = ?, referral_file = ?, referral_sent_to = ?, signatory_name = ? WHERE request_id = ? AND status = ?',
            [$branch['branch_id'], $newDate, $file, mb_substr(implode(', ', $to), 0, 255), $signatory['name'], $id, DIAG_PENDING]
        )) {
            @unlink(hr_private_path($file));
            throw new RuntimeException(self::STALE);
        }
        if ($request['referral_file']) {
            @unlink(hr_private_path($request['referral_file']));
        }
        diag_log($id, 'Clinic changed', 'Diagnostic center changed from "' . $request['branch_name'] . '" to "' . $branch['name'] . '".'
            . ($newDate !== $request['schedule_date'] ? ' New date: ' . $newDate . '.' : '') . ' Reason: ' . $reason);
        [$sent, $to, $cc] = diag_email_referral($draft, $file, 'branch');
        diag_notify_patient(
            $request,
            'Check-up moved to ' . $branch['name'],
            'Your check-up ' . $request['ref_no'] . ' was moved to ' . $branch['name'] . ' (' . $branch['address'] . ') on ' . hr_date($newDate) . '. Reason: ' . $reason
        );
        hr_audit('diagnostics.request.change_branch', ['ref_no' => $request['ref_no'], 'from' => $request['branch_name'], 'to' => $branch['name'],
            'schedule_date' => $newDate, 'reason' => $reason], $request['user_id']);

        return ['id' => $id, 'title' => 'Diagnostic center updated to ' . $branch['name'] . '!',
            'line' => 'Referral slip regenerated automatically', 'to' => $to, 'cc' => $cc, 'sent' => $sent];
    }

    /** The employee cancels their own returned request; returns the message to show. */
    public function cancel(array $request): string
    {
        $id = $request['request_id'];
        if (!diag_is_mine($request) || $request['status'] !== DIAG_RETURNED) {
            throw new RuntimeException('Only your own returned request can be cancelled.');
        }
        if (!hr_exec('UPDATE diag_requests SET status = ? WHERE request_id = ? AND status = ?', [DIAG_CANCELLED, $id, DIAG_RETURNED])) {
            throw new RuntimeException(self::STALE);
        }
        diag_log($id, 'Cancelled', 'Cancelled by the employee.', false);
        hr_audit('diagnostics.request.cancel', ['ref_no' => $request['ref_no']], $request['user_id']);

        return 'Request ' . $request['ref_no'] . ' cancelled.';
    }

    /** The employee records the check-up as done and uploads the signed routing slip. */
    public function complete(array $request, ?string $actual, ?array $upload): void
    {
        $id = $request['request_id'];
        $today = date('Y-m-d');
        if (!diag_is_mine($request) || $request['status'] !== DIAG_ENDORSED) {
            throw new RuntimeException('Only your own confirmed check-up can be completed.');
        }
        if (!$actual || $actual > $today) {
            throw new RuntimeException('Enter the date you actually had the check-up (today or earlier).');
        }
        if ($actual < substr($request['created_at'], 0, 10)) {
            throw new RuntimeException('The check-up date cannot be before you filed the request.');
        }
        $file = hr_store_upload($upload, 'diagnostics', DIAG_ROUTING_TYPES, 10485760);
        $name = mb_substr(preg_replace('/[^\pL\pN ._()-]/u', '_', (string) ($upload['name'] ?? 'routing-slip')), 0, 160);
        if (!hr_exec('UPDATE diag_requests SET status = ?, actual_checkup_date = ?, routing_slip_file = ?, routing_slip_name = ?, completed_at = NOW()
                       WHERE request_id = ? AND status = ?', [DIAG_COMPLETED, $actual, $file, $name, $id, DIAG_ENDORSED])) {
            @unlink(hr_private_path($file));
            throw new RuntimeException(self::STALE);
        }
        diag_log($id, 'Check-up completed', 'Check-up done on ' . $actual . '. Routing slip uploaded.', false);
        hr_notify_permission(
            'diagnostic.bill',
            $request['department_id'],
            'diag_requests',
            $id,
            'Check-up completed: SOA needed',
            $request['patient_name'] . ' finished the check-up at ' . $request['branch_name'] . ' on ' . hr_date($actual) . ' (' . $request['ref_no']
            . '). Encode the clinic\'s statement of account when it arrives.'
        );
        hr_audit('diagnostics.request.complete', ['ref_no' => $request['ref_no'], 'actual_checkup_date' => $actual]);
    }

    /** HR encodes the clinic's statement of account, which closes the request; returns the message to show. */
    public function bill(array $request, string $soaRef, ?string $soaDate, float $amount, ?string $due, array $me): string
    {
        $id = $request['request_id'];
        if ($request['status'] !== DIAG_COMPLETED) {
            throw new RuntimeException('Only a completed check-up can be billed.');
        }
        $soaRef = mb_substr($soaRef, 0, 40);
        $amount = round($amount, 2);
        if ($soaRef === '' || !$soaDate || !$due || $amount <= 0) {
            throw new RuntimeException('Fill in the SOA number, SOA date, billing amount and payment due date.');
        }
        if ($amount > 999999) {
            throw new RuntimeException('The billing amount looks too high. Check it and try again.');
        }
        if ($soaDate < $request['actual_checkup_date']) {
            throw new RuntimeException('The SOA date cannot be before the check-up date (' . $request['actual_checkup_date'] . ').');
        }
        if ($due < $soaDate) {
            throw new RuntimeException('The payment due date cannot be before the SOA date.');
        }
        if (!hr_exec('UPDATE diag_requests SET status = ?, soa_ref = ?, soa_date = ?, soa_amount = ?, soa_due_date = ?, billed_by = ?, billed_at = NOW()
                       WHERE request_id = ? AND status = ?', [DIAG_BILLED, $soaRef, $soaDate, $amount, $due, $me['user_id'], $id, DIAG_COMPLETED])) {
            throw new RuntimeException(self::STALE);
        }
        diag_log($id, 'Billed', 'SOA ' . $soaRef . ' of ' . hr_money($amount) . ' encoded; due ' . $due . '.', false);
        hr_audit('diagnostics.request.bill', ['ref_no' => $request['ref_no'], 'soa_ref' => $soaRef, 'amount' => $amount, 'due' => $due], $request['user_id']);

        return 'SOA saved. Request ' . $request['ref_no'] . ' is now Billed / Closed.';
    }

    /** Clinics a pending request can move to (active, not its own). */
    public function otherBranches(string $branchId): array
    {
        return hr_all('SELECT branch_id, code, name FROM diag_branches WHERE is_active = 1 AND branch_id <> ? ORDER BY name', [$branchId]);
    }

    /**
     * The requests list the user may see: [counts by status, rows]. Approvers see "For Approval" first,
     * everyone else their "Returned" ones.
     */
    public function list(string $status, string $search, bool $approver): array
    {
        [$scope, $params] = diag_list_scope();
        $where = [$scope];
        $counts = array_column(hr_all("SELECT r.status, COUNT(*) AS n FROM diag_requests r WHERE $scope GROUP BY r.status", $params), 'n', 'status');
        if ($status !== '') {
            $where[] = 'r.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $where[] = '(r.ref_no LIKE ? OR r.patient_name LIKE ? OR r.position_title LIKE ? OR b.name LIKE ? OR b.code LIKE ? OR r.status LIKE ? OR r.cost_center LIKE ?)';
            array_push($params, ...array_fill(0, 7, '%' . $search . '%'));
        }
        $rows = hr_all('SELECT r.request_id, r.ref_no, r.patient_name, r.gender, r.position_title, r.schedule_date, r.cost_center, r.status, b.name AS branch_name
                          FROM diag_requests r JOIN diag_branches b ON b.branch_id = r.branch_id
                         WHERE ' . implode(' AND ', $where) . '
                         ORDER BY r.status = ? DESC, r.created_at DESC', [...$params, $approver ? DIAG_FOR_APPROVAL : DIAG_RETURNED]);

        return [$counts, $rows];
    }
}
