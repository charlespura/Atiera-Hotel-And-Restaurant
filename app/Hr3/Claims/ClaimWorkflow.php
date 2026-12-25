<?php

namespace App\Hr3\Claims;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Files\UploadStore;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;

/** Legacy claim workflow, using Laravel's connection and authenticated actor. */
final class ClaimWorkflow
{
    /** @return array<string, mixed>|null */
    public function hr3c_claim(?string $claimId): ?array
    {
        if (! $claimId) {
            return null;
        }

        return Db::one("SELECT c.*, e.department_id, e.user_id AS employee_user_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                     FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.claim_id = ?", [$claimId]);
    }

    /** @param array<string, mixed> $claim */
    public function hr3c_is_owner(array $claim): bool
    {
        return (string) $claim['employee_id'] === $this->employeeId();
    }

    /**
     * May the signed-in person see this claim? The employee, or an approver / payer whose scope covers them.
     *
     * @param array<string, mixed> $claim
     */
    public function hr3c_can_view(array $claim): bool
    {
        $target = ['employee_id' => $claim['employee_id'], 'department_id' => $claim['department_id']];

        return $this->hr3c_is_owner($claim) || $this->can('claims.approve', $target) || $this->can('claims.pay', $target) || $this->can('claims.view', $target);
    }

    /**
     * May the signed-in person change the draft (expenses, attachments)? The employee, or company-wide claims staff.
     *
     * @param array<string, mixed> $claim
     */
    public function hr3c_can_edit(array $claim): bool
    {
        return in_array($claim['status'], ['Initiated'], true) && ($this->hr3c_is_owner($claim) || $this->scope('claims.approve') === 'all');
    }

    /**
     * Other people who could endorse this employee's claims in their department (department-scope approvers).
     *
     * @param array<string, mixed> $claim
     */
    public function hr3c_department_endorsers(array $claim): int
    {
        return (int) Db::val("SELECT COUNT(DISTINCT u.user_id) FROM users u
                           JOIN employees e ON e.user_id = u.user_id
                           JOIN user_roles ur ON ur.user_id = u.user_id
                           JOIN role_permissions rp ON rp.role_id = ur.role_id
                           JOIN permissions p ON p.permission_id = rp.permission_id
                          WHERE p.name = 'claims.approve' AND rp.scope = 'department' AND u.is_active = 1
                            AND e.department_id = ? AND e.employee_id <> ?", [$claim['department_id'], $claim['employee_id']]);
    }

    /**
     * A claim reference (CL + date and time + three random digits) that no claim has yet. Two claims made in the same
     * second could draw the same digits, which the unique key on reference_id refuses, so draw again until it is free.
     *
     * @param  (callable(): string)|null  $draw  makes one candidate; tests pass a fixed sequence
     */
    public static function newReference(?callable $draw = null): string
    {
        $draw ??= static fn (): string => 'CL'.date('YmdHis').random_int(100, 999);
        for ($try = 0; $try < 50; $try++) {
            $reference = $draw();
            if (Db::val('SELECT 1 FROM claims WHERE reference_id = ?', [$reference]) === null) {
                return $reference;
            }
        }
        throw new \RuntimeException('No free claim reference after 50 tries.');
    }

    /**
     * Create a draft. An employee for themselves; company-wide claims staff for anyone.
     *
     * @return array<string, mixed>
     */
    public function hr3c_create(string $employeeId, ?string $eventTypeId, string $currency, string $remarks): array
    {
        $employee = $this->person($employeeId);
        if (! $employee) {
            return ['ok' => false, 'message' => __('Choose an employee.')];
        }
        if ((string) $employee['employee_id'] !== $this->employeeId() && $this->scope('claims.approve') !== 'all') {
            return ['ok' => false, 'message' => __('You can create claims only for yourself.')];
        }
        $currency = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $currency) ?: 'PHP', 0, 3));
        $id = uniqid('claim_');
        $reference = self::newReference();
        Db::exec("INSERT INTO claims (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'Initiated', ?, ?, NOW(), NOW())", [$id, $employee['employee_id'], $reference, $eventTypeId ?: null, $currency, trim($remarks)]);

        return ['ok' => true, 'message' => __('Claim draft created. Add the expenses and receipts, then submit it.'), 'claim_id' => $id];
    }

    /**
     * Errors of one expense line (date window, amount, type limit, duplicate).
     *
     * @param array<string, mixed> $claim
     * @return array<string, string>
     */
    public function hr3c_expense_errors(array $claim, ?string $typeId, string $date, float $amount, ?string $ignoreExpenseId = null): array
    {
        $errors = [];
        $days = (int) app(Settings::class)->get('claim_filing_days', 60);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
            $errors['expense_date'] = 'Enter the date of the expense.';
        } elseif ($date > date('Y-m-d')) {
            $errors['expense_date'] = 'An expense cannot be in the future.';
        } elseif ($date < date('Y-m-d', (int) strtotime("-$days days"))) {
            $errors['expense_date'] = "Expenses older than $days days cannot be claimed.";
        }
        if ($amount <= 0) {
            $errors['amount'] = 'The amount must be more than zero.';
        }
        $type = $typeId ? Db::one('SELECT expense_name, is_active, max_amount FROM claim_expense_types WHERE expense_type_id = ?', [$typeId]) : null;
        if (! $type || ! (int) $type['is_active']) {
            $errors['expense_type_id'] = 'Choose an active expense type.';
        } elseif ($type['max_amount'] !== null && $amount > (float) $type['max_amount']) {
            $errors['amount'] = $type['expense_name'].' is up to '.$this->money($type['max_amount']).' per expense.';
        }
        if (! $errors && Db::val("SELECT 1 FROM claim_expenses x JOIN claims c ON c.claim_id = x.claim_id
                             WHERE c.employee_id = ? AND c.status NOT IN ('Rejected', 'Cancelled') AND x.expense_type_id = ? AND x.expense_date = ?
                               AND x.amount = ? AND x.expense_id <> ? LIMIT 1", [$claim['employee_id'], $typeId, $date, $amount, $ignoreExpenseId ?? ''])) {
            $errors['amount'] = 'The same expense (type, date and amount) is already in another claim.';
        }

        return $errors;
    }

    /** @return array<string, mixed> */
    public function hr3c_add_expense(string $claimId, ?string $typeId, string $date, string $note, float $amount): array
    {
        $claim = $this->hr3c_claim($claimId);
        if (! $claim || ! $this->hr3c_can_edit($claim)) {
            return ['ok' => false, 'message' => $claim && ! in_array($claim['status'], ['Initiated'], true)
                ? 'Only a draft can change. A submitted claim is locked; the approver can return it to you for changes.' : 'Claim not found.'];
        }
        $errors = $this->hr3c_expense_errors($claim, $typeId, $date, $amount);
        if ($errors) {
            return ['ok' => false, 'message' => implode(' ', $errors), 'errors' => $errors];
        }
        Db::exec(
            'INSERT INTO claim_expenses (expense_id, claim_id, expense_type_id, expense_date, note, amount) VALUES (?, ?, ?, ?, ?, ?)',
            [uniqid('exp_'), $claimId, $typeId, $date, trim($note), round($amount, 2)]
        );

        return ['ok' => true, 'message' => __('Expense added.')];
    }

    /**
     * Add a receipt to a draft: PDF, JPG or PNG up to 5 MB, stored privately (app/Hr3/files.php).
     *
     * @return array<string, mixed>
     */
    public function hr3c_add_attachment(string $claimId, UploadedFile $file, string $description): array
    {
        $claim = $this->hr3c_claim($claimId);
        if (! $claim || ! $this->hr3c_can_edit($claim)) {
            return ['ok' => false, 'message' => __('Receipts can be added only to a draft claim of yours. A submitted claim is locked; the approver can return it for changes.')];
        }
        try {
            $size = (int) $file->getSize();
            $mime = $file->getMimeType();
            $name = mb_substr(preg_replace('/[^\pL\pN ._()-]/u', '_', basename($file->getClientOriginalName())), 0, 200);
            $stored = app(UploadStore::class)->store($file, 'claims', ['pdf', 'jpg', 'jpeg', 'png']);
        } catch (RuleViolation $error) {
            return ['ok' => false, 'message' => $error->getMessage(), 'errors' => ['file' => $error->getMessage()]];
        }
        Db::exec(
            'INSERT INTO claim_attachments (attachment_id, claim_id, file_name, file_type, file_size, description, file_path, date_added, added_by) VALUES (UUID(), ?, ?, ?, ?, ?, ?, NOW(), ?)',
            [$claimId, $name, $mime, $size, mb_substr(trim($description), 0, 255), 'private:'.$stored, $this->employeeId() ?: null]
        );

        return ['ok' => true, 'message' => __('Receipt uploaded.')];
    }

    /**
     * Submit a draft: every check in the header, then Submitted (or Endorsed when nobody in the department endorses).
     *
     * @return array<string, mixed>
     */
    public function hr3c_submit(string $claimId): array
    {
        $claim = $this->hr3c_claim($claimId);
        if (! $claim || ! ($this->hr3c_is_owner($claim) || $this->scope('claims.approve') === 'all')) {
            return ['ok' => false, 'message' => __('Claim not found.')];
        }
        if ($claim['status'] !== 'Initiated') {
            return ['ok' => false, 'message' => 'This claim was already '.strtolower($claim['status']).'.'];
        }
        $lines = Db::all('SELECT x.*, t.receipt_required, t.expense_name FROM claim_expenses x LEFT JOIN claim_expense_types t ON t.expense_type_id = x.expense_type_id WHERE x.claim_id = ?', [$claimId]);
        if (! $lines) {
            return ['ok' => false, 'message' => __('Add at least one expense before submitting.')];
        }
        $errors = [];
        $total = 0.0;
        $needsReceipt = false;
        foreach ($lines as $line) {
            $total += (float) $line['amount'];
            $needsReceipt = $needsReceipt || (int) ($line['receipt_required'] ?? 1) === 1;
            foreach ($this->hr3c_expense_errors($claim, $line['expense_type_id'], (string) $line['expense_date'], (float) $line['amount'], $line['expense_id']) as $e) {
                $errors[] = ($line['expense_name'] ?? 'Expense').' ('.$line['expense_date'].'): '.$e;
            }
        }
        if ($total <= 0) {
            $errors[] = 'The total must be more than zero.';
        }
        if ($needsReceipt && ! Db::val('SELECT 1 FROM claim_attachments WHERE claim_id = ? LIMIT 1', [$claimId])) {
            $errors[] = 'Attach the receipt(s) before submitting.';
        }
        if ($errors) {
            return ['ok' => false, 'message' => implode(' ', array_unique($errors))];
        }
        $direct = $this->hr3c_department_endorsers($claim) === 0;
        Db::exec(
            "UPDATE claims SET status = ?, submitted_at = NOW(), return_note = NULL, updated_at = NOW() WHERE claim_id = ? AND status = 'Initiated'",
            [$direct ? 'Endorsed' : 'Submitted', $claimId]
        );
        $this->record('claims.claim.submit', ['description' => 'Submitted claim '.$claim['reference_id'].' ('.$this->money($total).')', 'details' => ['claim_id' => $claimId, 'total' => $total, 'direct_to_finance' => $direct]]);
        if ($direct) {
            $this->hr3c_notify_final($claimId, $claim, 'submitted');
        } else {
            $this->notifySubmitted($claimId); // the department approvers
        }

        return ['ok' => true, 'message' => $direct ? 'Claim submitted. It goes straight to Finance for approval (no other approver in your department).'
            : 'Claim submitted to your manager. It is now locked.'];
    }

    /**
     * Tell the company-wide approvers that a claim waits for their approval.
     *
     * @param array<string, mixed> $claim
     */
    public function hr3c_notify_final(string $claimId, array $claim, string $how): void
    {

        app(Notifier::class)->permission(
            'claims.approve',
            null,
            'claims',
            $claimId,
            'Claim to approve',
            $claim['employee_name']."'s claim ".$claim['reference_id'].($how === 'endorsed' ? ' was endorsed by the department manager' : ' was submitted').' and waits for your approval.'
        );

    }

    /**
     * The approver's decision on a claim: endorse (Submitted → Endorsed), approve (Endorsed → Approved), return (to draft)
     * or reject. Returns ['ok', 'message'].
     *
     * @return array<string, mixed>
     */
    public function hr3c_decide(string $claimId, string $action, string $note = ''): array
    {
        $claim = $this->hr3c_claim($claimId);
        if (! $claim) {
            return ['ok' => false, 'message' => __('Claim not found.')];
        }
        $target = ['employee_id' => $claim['employee_id'], 'department_id' => $claim['department_id']];
        if (! $this->canDecide('claims.approve', $target)) {
            return ['ok' => false, 'message' => $this->hr3c_is_owner($claim) ? 'You cannot decide your own claim.' : 'Only the approvers of this employee can decide this claim.'];
        }
        $note = trim($note);
        $me = $this->employeeId();
        switch ($action) {
            case 'endorse':
                if ($claim['status'] !== 'Submitted') {
                    return ['ok' => false, 'message' => __('Only a submitted claim can be endorsed.')];
                }
                Db::exec("UPDATE claims SET status = 'Endorsed', endorsed_by = ?, endorsed_at = NOW(), updated_at = NOW() WHERE claim_id = ? AND status = 'Submitted'", [$me, $claimId]);
                $this->hr3c_notify_final($claimId, $claim, 'endorsed');
                $message = 'Claim endorsed. Finance approves it next.';
                break;
            case 'approve':
                if ($claim['status'] !== 'Endorsed') {
                    return ['ok' => false, 'message' => $claim['status'] === 'Submitted' ? 'The department manager endorses it first.' : 'Only an endorsed claim can be approved.'];
                }
                if ($this->scope('claims.approve') !== 'all') {
                    return ['ok' => false, 'message' => __('Final approval is for Finance or Admin.')];
                }
                if ((string) $claim['endorsed_by'] !== '' && (string) $claim['endorsed_by'] === $me) {
                    return ['ok' => false, 'message' => __('You endorsed this claim: another approver gives the final approval.')];
                }
                Db::exec("UPDATE claims SET status = 'Approved', approved_by = ?, approved_at = NOW(), updated_at = NOW() WHERE claim_id = ? AND status = 'Endorsed'", [$me, $claimId]);

                $this->notifyDecided($claimId); // the employee, and FIN to pay it

                $message = "Claim {$claim['reference_id']} ({$claim['employee_name']}) approved. FIN → Payments releases it.";
                break;
            case 'return':
            case 'reject':
                if (! in_array($claim['status'], ['Submitted', 'Endorsed'], true)) {
                    return ['ok' => false, 'message' => 'Only a submitted or endorsed claim can be '.($action === 'return' ? 'returned.' : 'rejected.')];
                }
                if ($note === '') {
                    return ['ok' => false, 'message' => __('Give the reason.')];
                }
                if ($action === 'return') {
                    Db::exec(
                        "UPDATE claims SET status = 'Initiated', return_note = ?, endorsed_by = NULL, endorsed_at = NULL, updated_at = NOW() WHERE claim_id = ? AND status = ?",
                        [$note, $claimId, $claim['status']]
                    );

                    $this->notifyEmployee(
                        (string) $claim['employee_id'],
                        'claims',
                        $claimId,
                        'Claim returned for changes',
                        'Your claim '.$claim['reference_id'].' was returned to you: '.$note.' Change it and submit it again.',
                        ['action' => true]
                    );

                    $message = 'Claim returned to the employee for changes.';
                } else {
                    Db::exec(
                        "UPDATE claims SET status = 'Rejected', cancelled_by = ?, cancelled_reason = ?, updated_at = NOW() WHERE claim_id = ? AND status = ?",
                        [$me, $note, $claimId, $claim['status']]
                    );

                    $this->notifyDecided($claimId, null, $note);

                    $message = 'Claim rejected.';
                }
                break;
            default:
                return ['ok' => false, 'message' => __('Choose a decision.')];
        }
        $this->record('claims.claim.'.$action, ['description' => ucfirst($action).' claim '.$claim['reference_id'].' of '.$claim['employee_name'],
            'details' => ['claim_id' => $claimId, 'note' => $note], 'before' => ['status' => $claim['status']]]);

        return ['ok' => true, 'message' => $message];
    }

    /**
     * Cancel: the employee (draft or submitted), or company-wide claims staff (also endorsed).
     *
     * @return array<string, mixed>
     */
    public function hr3c_cancel(string $claimId, string $reason): array
    {
        $claim = $this->hr3c_claim($claimId);
        if (! $claim) {
            return ['ok' => false, 'message' => __('Claim not found.')];
        }
        $reason = trim($reason);
        $allowed = $this->hr3c_is_owner($claim) ? ['Initiated', 'Submitted'] : ($this->scope('claims.approve') === 'all' ? ['Initiated', 'Submitted', 'Endorsed'] : []);
        if (! $allowed) {
            return ['ok' => false, 'message' => __('You cannot cancel this claim.')];
        }
        if (! in_array($claim['status'], $allowed, true)) {
            return ['ok' => false, 'message' => 'This claim is '.strtolower($claim['status']).' and can no longer be cancelled.'];
        }
        if ($reason === '') {
            return ['ok' => false, 'message' => __('Give the reason for cancelling.')];
        }
        Db::exec(
            "UPDATE claims SET status = 'Cancelled', cancelled_by = ?, cancelled_reason = ?, cancelled_at = NOW(), updated_at = NOW() WHERE claim_id = ? AND status = ?",
            [$this->employeeId(), $reason, $claimId, $claim['status']]
        );
        if (! $this->hr3c_is_owner($claim)) {
            $this->notifyDecided($claimId);
        } elseif ($claim['status'] === 'Submitted') {
            $this->notifyCancelled($claimId, $reason);
        }
        $this->record('claims.claim.cancel', ['description' => 'Cancelled claim '.$claim['reference_id'], 'details' => ['claim_id' => $claimId, 'reason' => $reason], 'before' => ['status' => $claim['status']]]);

        return ['ok' => true, 'message' => __('Claim cancelled.')];
    }

    /**
     * The decision buttons the signed-in person gets for a claim.
     *
     * @param array<string, mixed> $claim
     * @return list<string>
     */
    public function hr3c_actions(array $claim): array
    {
        $actions = [];
        $target = ['employee_id' => $claim['employee_id'], 'department_id' => $claim['department_id']];
        $approver = $this->canDecide('claims.approve', $target);
        if ($claim['status'] === 'Initiated' && ($this->hr3c_is_owner($claim) || $this->scope('claims.approve') === 'all')) {
            $actions[] = 'submit';
        }
        if ($approver && $claim['status'] === 'Submitted') {
            $actions[] = 'endorse';
        }
        if ($approver && $claim['status'] === 'Endorsed' && $this->scope('claims.approve') === 'all' && (string) $claim['endorsed_by'] !== $this->employeeId()) {
            $actions[] = 'approve';
        }
        if ($approver && in_array($claim['status'], ['Submitted', 'Endorsed'], true)) {
            $actions[] = 'return';
            $actions[] = 'reject';
        }
        if (($this->hr3c_is_owner($claim) && in_array($claim['status'], ['Initiated', 'Submitted'], true))
            || ($this->scope('claims.approve') === 'all' && in_array($claim['status'], ['Initiated', 'Submitted', 'Endorsed'], true))) {
            $actions[] = 'cancel';
        }

        return $actions;
    }

    private function user(): User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : throw new AuthenticationException;
    }

    public function employeeId(): string
    {
        return (string) (app(Access::class)->for($this->user())['employee_id'] ?? '');
    }

    public function scope(string $permission): ?string
    {
        return app(Access::class)->scope($this->user(), $permission);
    }

    /** @param array<string, mixed> $target */
    private function can(string $permission, array $target): bool
    {
        return app(Access::class)->can($this->user(), $permission, $target);
    }

    /** @param array<string, mixed> $target */
    private function canDecide(string $permission, array $target): bool
    {
        return in_array($this->scope($permission), ['department', 'all'], true)
            && ($this->employeeId() === '' || $target['employee_id'] !== $this->employeeId()) && $this->can($permission, $target);
    }

    /** @return array<string, mixed>|null */
    private function person(string $id): ?array
    {
        return Db::one('SELECT * FROM employees WHERE employee_id = ?', [$id]);
    }

    private function money(int|float|string|null $amount, string $currency = 'PHP'): string
    {
        return ($currency === 'PHP' ? '₱' : $currency.' ').number_format((float) $amount, 2);
    }

    /** @param array<string, mixed> $options */
    private function record(string $action, array $options): void
    {
        $details = $options['details'] ?? [];
        unset($options['details']);
        app(AuditTrail::class)->log($action, $details, $options);
    }

    /** @param array<string, bool> $options */
    private function notifyEmployee(string $employeeId, string $source, string $id, string $title, string $message, array $options = []): void
    {
        $employee = $this->person($employeeId);
        if ($employee && $employee['user_id'] !== Auth::id()) {
            app(Notifier::class)->user('employee', $employee['user_id'], $employee['department_id'], $source, $id, $title, $message, true, (bool) ($options['action'] ?? false));
        }
    }

    /** @param array<string, mixed> $claim */
    private function claimText(array $claim): string
    {
        $type = trim((string) ($claim['event_name'] ?? ''));

        return 'claim '.$claim['reference_id'].' for '.$this->money($claim['total_amount'], $claim['currency_code']).($type !== '' ? " ($type)" : '');
    }

    private function note(string $label, ?string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', (string) $text));
        if ($text === '') {
            return '';
        }
        $text = mb_strimwidth($text, 0, 160, '…');

        return " $label: $text".(preg_match('/[.!?…]$/u', $text) ? '' : '.');
    }

    /**
     * The claim with the name of its event, for the messages.
     *
     * @param array<string, mixed> $claim
     * @return array<string, mixed>
     */
    private function withEvent(array $claim): array
    {
        return array_merge($claim, (array) (new ClaimService)->find((string) $claim['claim_id']));
    }

    private function notifySubmitted(string $id): void
    {
        $claim = $this->hr3c_claim($id);
        if (! $claim || $claim['status'] !== 'Submitted') {
            return;
        }
        $claim = $this->withEvent($claim);
        app(Notifier::class)->permission(
            'claims.approve',
            $claim['department_id'],
            'claims',
            $id,
            'Claim from '.$claim['employee_name'],
            $claim['employee_name'].' submitted '.$this->claimText($claim).'.'.$this->note('Purpose', $claim['remarks'])
        );
    }

    /** The employee withdrew a submitted claim: tell the people who were asked to approve it. */
    private function notifyCancelled(string $id, string $reason): void
    {
        $claim = $this->hr3c_claim($id);
        if (! $claim) {
            return;
        }
        $claim = $this->withEvent($claim);
        app(Notifier::class)->cancelled(
            'claims.approve',
            $claim['department_id'],
            'claims',
            $id,
            'Claim cancelled',
            $claim['employee_name'].' cancelled their '.$this->claimText($claim).'.'.$this->note('Reason', $reason)
        );
    }

    private function notifyDecided(string $id, ?string $actor = null, ?string $reason = null): void
    {
        $claim = $this->hr3c_claim($id);
        if (! $claim || ! in_array($claim['status'], ['Approved', 'Rejected', 'Paid', 'Cancelled'], true)) {
            return;
        }
        $claim = $this->withEvent($claim);
        $text = $this->claimText($claim);
        $reason = $this->note('Reason', $reason ?? $claim['cancelled_reason']);
        $inFin = strtoupper(trim((string) $claim['currency_code']) ?: 'PHP') === 'PHP' && (float) $claim['total_amount'] > 0;
        [$title, $message] = match ($claim['status']) {
            'Approved' => ['Claim approved', "Your $text was approved.".($inFin ? ' Finance will release the payment.' : '')],
            'Rejected' => ['Claim not approved', "Your $text was not approved.$reason"],
            'Paid' => ['Claim paid', "Your $text was paid."],
            default => ['Claim cancelled', "Your $text was cancelled.$reason"],
        };
        $this->notifyEmployee($claim['employee_id'], 'claims', $id, $title, $message);
        if ($claim['status'] === 'Approved') {
            $about = $claim['employee_name']."'s $text was approved.";
            app(Notifier::class)->permission(
                $inFin ? 'disbursement.release' : 'claims.pay',
                $inFin ? null : $claim['department_id'],
                $inFin ? 'fin_vouchers' : 'claims',
                $id,
                'Claim approved: ready to pay',
                $about.($inFin ? ' Pay it in FIN → Payments.' : ' Mark it paid in Claims after paying it.')
            );
        }
    }

    /** @return array<string, mixed>|null */
    public function attachment(string $attachmentId): ?array
    {
        return Db::one('SELECT * FROM claim_attachments WHERE attachment_id = ?', [$attachmentId]);
    }
}
