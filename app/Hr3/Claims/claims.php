<?php

/**
 * HR3 claims and reimbursement (/hr3/claims/claims.php and view-assign-claim.php), docs/hr3-processes.md:
 *
 *   Initiated (draft)  the employee adds expenses and receipts. Only drafts can change.
 *   Submitted          locked. Needs at least one expense, an amount above zero, receipts for expense types that
 *                      require one, no expense in the future or older than claim_filing_days, the per-line limit of
 *                      the expense type, and no duplicate (same type, date and amount in another active claim).
 *   Endorsed           the department manager (claims.approve, department scope) agreed. When the department has no
 *                      other approver, a submitted claim goes straight to Endorsed.
 *   Approved           Finance / Admin (claims.approve, all) approved it: never their own claim, never the person
 *                      who endorsed it. FIN → Payments pays it (Paid).
 *   Returned           an approver sends a Submitted or Endorsed claim back to draft with a note.
 *   Rejected / Cancelled  final, with the reason. The employee cancels a draft or a submitted claim.
 */
require_once dirname(__DIR__) . '/time.php';
require_once dirname(__DIR__) . '/notifications.php'; // requests and decisions notify the people involved
require_once dirname(__DIR__) . '/files.php'; // attachments are private files

const HR3C_EDITABLE = ['Initiated'];

function hr3c_claim(?string $claimId): ?array
{
    if (!$claimId) {
        return null;
    }
    return hr_one("SELECT c.*, e.department_id, e.user_id AS employee_user_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name
                     FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.claim_id = ?", [$claimId]);
}

function hr3c_is_owner(array $claim): bool
{
    return (string) $claim['employee_id'] === (string) ($_SESSION['employee_id'] ?? '');
}

/** May the signed-in person see this claim? The employee, or an approver / payer whose scope covers them. */
function hr3c_can_view(array $claim): bool
{
    $target = ['employee_id' => $claim['employee_id'], 'department_id' => $claim['department_id']];
    return hr3c_is_owner($claim) || hr_can('claims.approve', $target) || hr_can('claims.pay', $target) || hr_can('claims.view', $target);
}

/** May the signed-in person change the draft (expenses, attachments)? The employee, or company-wide claims staff. */
function hr3c_can_edit(array $claim): bool
{
    return in_array($claim['status'], HR3C_EDITABLE, true) && (hr3c_is_owner($claim) || hr_scope('claims.approve') === 'all');
}

/** Other people who could endorse this employee's claims in their department (department-scope approvers). */
function hr3c_department_endorsers(array $claim): int
{
    return (int) hr_val("SELECT COUNT(DISTINCT u.user_id) FROM users u
                           JOIN employees e ON e.user_id = u.user_id
                           JOIN user_roles ur ON ur.user_id = u.user_id
                           JOIN role_permissions rp ON rp.role_id = ur.role_id
                           JOIN permissions p ON p.permission_id = rp.permission_id
                          WHERE p.name = 'claims.approve' AND rp.scope = 'department' AND u.is_active = 1
                            AND e.department_id = ? AND e.employee_id <> ?", [$claim['department_id'], $claim['employee_id']]);
}

/** Create a draft. An employee for themselves; company-wide claims staff for anyone. */
function hr3c_create(string $employeeId, ?string $eventTypeId, string $currency, string $remarks): array
{
    $employee = hr3_person($employeeId);
    if (!$employee) {
        return ['ok' => false, 'message' => 'Choose an employee.'];
    }
    if ((string) $employee['employee_id'] !== (string) ($_SESSION['employee_id'] ?? '') && hr_scope('claims.approve') !== 'all') {
        return ['ok' => false, 'message' => 'You can create claims only for yourself.'];
    }
    $currency = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $currency) ?: 'PHP', 0, 3));
    $id = uniqid('claim_');
    $reference = 'CL' . date('YmdHis') . random_int(100, 999);
    hr_exec("INSERT INTO claims (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks, created_at, updated_at)
             VALUES (?, ?, ?, ?, 'Initiated', ?, ?, NOW(), NOW())", [$id, $employee['employee_id'], $reference, $eventTypeId ?: null, $currency, trim($remarks)]);
    return ['ok' => true, 'message' => 'Claim draft created. Add the expenses and receipts, then submit it.', 'claim_id' => $id];
}

/** Errors of one expense line (date window, amount, type limit, duplicate). */
function hr3c_expense_errors(array $claim, ?string $typeId, string $date, float $amount, ?string $ignoreExpenseId = null): array
{
    $errors = [];
    $days = (int) hr_setting('claim_filing_days', 60);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
        $errors[] = 'Enter the date of the expense.';
    } elseif ($date > date('Y-m-d')) {
        $errors[] = 'An expense cannot be in the future.';
    } elseif ($date < date('Y-m-d', strtotime("-$days days"))) {
        $errors[] = "Expenses older than $days days cannot be claimed.";
    }
    if ($amount <= 0) {
        $errors[] = 'The amount must be more than zero.';
    }
    $type = $typeId ? hr_one('SELECT expense_name, is_active, max_amount FROM claim_expense_types WHERE expense_type_id = ?', [$typeId]) : null;
    if (!$type || !(int) $type['is_active']) {
        $errors[] = 'Choose an active expense type.';
    } elseif ($type['max_amount'] !== null && $amount > (float) $type['max_amount']) {
        $errors[] = $type['expense_name'] . ' is up to ' . hr_money($type['max_amount']) . ' per expense.';
    }
    if (!$errors && hr_val("SELECT 1 FROM claim_expenses x JOIN claims c ON c.claim_id = x.claim_id
                             WHERE c.employee_id = ? AND c.status NOT IN ('Rejected', 'Cancelled') AND x.expense_type_id = ? AND x.expense_date = ?
                               AND x.amount = ? AND x.expense_id <> ? LIMIT 1", [$claim['employee_id'], $typeId, $date, $amount, $ignoreExpenseId ?? ''])) {
        $errors[] = 'The same expense (type, date and amount) is already in another claim.';
    }
    return $errors;
}

function hr3c_add_expense(string $claimId, ?string $typeId, string $date, string $note, float $amount): array
{
    $claim = hr3c_claim($claimId);
    if (!$claim || !hr3c_can_edit($claim)) {
        return ['ok' => false, 'message' => $claim && !in_array($claim['status'], HR3C_EDITABLE, true)
            ? 'Only a draft can change. A submitted claim is locked; the approver can return it to you for changes.' : 'Claim not found.'];
    }
    $errors = hr3c_expense_errors($claim, $typeId, $date, $amount);
    if ($errors) {
        return ['ok' => false, 'message' => implode(' ', $errors)];
    }
    hr_exec(
        'INSERT INTO claim_expenses (expense_id, claim_id, expense_type_id, expense_date, note, amount) VALUES (?, ?, ?, ?, ?, ?)',
        [uniqid('exp_'), $claimId, $typeId, $date, trim($note), round($amount, 2)]
    );
    return ['ok' => true, 'message' => 'Expense added.'];
}

/** Add a receipt to a draft: PDF, JPG or PNG up to 5 MB, stored privately (app/Hr3/files.php). */
function hr3c_add_attachment(string $claimId, array $file, string $description): array
{
    $claim = hr3c_claim($claimId);
    if (!$claim || !hr3c_can_edit($claim)) {
        return ['ok' => false, 'message' => 'Receipts can be added only to a draft claim of yours. A submitted claim is locked; the approver can return it for changes.'];
    }
    try {
        $stored = hr3_store_upload($file, 'claims');
    } catch (Throwable $error) {
        return ['ok' => false, 'message' => $error->getMessage()];
    }
    $name = mb_substr(preg_replace('/[^\pL\pN ._()-]/u', '_', basename((string) ($file['name'] ?? 'receipt'))), 0, 200);
    hr_exec(
        'INSERT INTO claim_attachments (attachment_id, claim_id, file_name, file_type, file_size, description, file_path, date_added, added_by)
             VALUES (UUID(), ?, ?, ?, ?, ?, ?, NOW(), ?)',
        [$claimId, $name, (new finfo(FILEINFO_MIME_TYPE))->file(hr3_file_abs($stored, 'claims')) ?: '', (int) $file['size'], mb_substr(trim($description), 0, 255),
         $stored, $_SESSION['employee_id'] ?? null]
    );
    return ['ok' => true, 'message' => 'Receipt uploaded.'];
}

/** Submit a draft: every check in the header, then Submitted (or Endorsed when nobody in the department endorses). */
function hr3c_submit(string $claimId): array
{
    $claim = hr3c_claim($claimId);
    if (!$claim || !(hr3c_is_owner($claim) || hr_scope('claims.approve') === 'all')) {
        return ['ok' => false, 'message' => 'Claim not found.'];
    }
    if ($claim['status'] !== 'Initiated') {
        return ['ok' => false, 'message' => 'This claim was already ' . strtolower($claim['status']) . '.'];
    }
    $lines = hr_all('SELECT x.*, t.receipt_required, t.expense_name FROM claim_expenses x LEFT JOIN claim_expense_types t ON t.expense_type_id = x.expense_type_id WHERE x.claim_id = ?', [$claimId]);
    if (!$lines) {
        return ['ok' => false, 'message' => 'Add at least one expense before submitting.'];
    }
    $errors = [];
    $total = 0.0;
    $needsReceipt = false;
    foreach ($lines as $line) {
        $total += (float) $line['amount'];
        $needsReceipt = $needsReceipt || (int) ($line['receipt_required'] ?? 1) === 1;
        foreach (hr3c_expense_errors($claim, $line['expense_type_id'], (string) $line['expense_date'], (float) $line['amount'], $line['expense_id']) as $e) {
            $errors[] = ($line['expense_name'] ?? 'Expense') . ' (' . $line['expense_date'] . '): ' . $e;
        }
    }
    if ($total <= 0) {
        $errors[] = 'The total must be more than zero.';
    }
    if ($needsReceipt && !hr_val('SELECT 1 FROM claim_attachments WHERE claim_id = ? LIMIT 1', [$claimId])) {
        $errors[] = 'Attach the receipt(s) before submitting.';
    }
    if ($errors) {
        return ['ok' => false, 'message' => implode(' ', array_unique($errors))];
    }
    $direct = hr3c_department_endorsers($claim) === 0;
    hr_exec(
        "UPDATE claims SET status = ?, submitted_at = NOW(), return_note = NULL, updated_at = NOW() WHERE claim_id = ? AND status = 'Initiated'",
        [$direct ? 'Endorsed' : 'Submitted', $claimId]
    );
    hr_audit('claims.claim.submit', ['description' => 'Submitted claim ' . $claim['reference_id'] . ' (' . hr_money($total) . ')', 'details' => ['claim_id' => $claimId, 'total' => $total, 'direct_to_finance' => $direct]]);
    if ($direct) {
        hr3c_notify_final($claimId, $claim, 'submitted');
    } elseif (function_exists('hr3_claim_submitted')) {
        hr3_claim_submitted($claimId); // the department approvers
    }
    return ['ok' => true, 'message' => $direct ? 'Claim submitted. It goes straight to Finance for approval (no other approver in your department).'
        : 'Claim submitted to your manager. It is now locked.'];
}

/** Tell the company-wide approvers that a claim waits for their approval. */
function hr3c_notify_final(string $claimId, array $claim, string $how): void
{
    if (function_exists('hr3_notify_approvers')) {
        hr3_notify_approvers(
            'claims.approve',
            null,
            'claims',
            $claimId,
            'Claim to approve',
            $claim['employee_name'] . "'s claim " . $claim['reference_id'] . ($how === 'endorsed' ? ' was endorsed by the department manager' : ' was submitted') . ' and waits for your approval.'
        );
    }
}

/**
 * The approver's decision on a claim: endorse (Submitted → Endorsed), approve (Endorsed → Approved), return (to draft)
 * or reject. Returns ['ok', 'message'].
 */
function hr3c_decide(string $claimId, string $action, string $note = ''): array
{
    $claim = hr3c_claim($claimId);
    if (!$claim) {
        return ['ok' => false, 'message' => 'Claim not found.'];
    }
    $target = ['employee_id' => $claim['employee_id'], 'department_id' => $claim['department_id']];
    if (!hr3_can_decide('claims.approve', $target)) {
        return ['ok' => false, 'message' => hr3c_is_owner($claim) ? 'You cannot decide your own claim.' : 'Only the approvers of this employee can decide this claim.'];
    }
    $note = trim($note);
    $me = (string) ($_SESSION['employee_id'] ?? '');
    switch ($action) {
        case 'endorse':
            if ($claim['status'] !== 'Submitted') {
                return ['ok' => false, 'message' => 'Only a submitted claim can be endorsed.'];
            }
            hr_exec("UPDATE claims SET status = 'Endorsed', endorsed_by = ?, endorsed_at = NOW(), updated_at = NOW() WHERE claim_id = ? AND status = 'Submitted'", [$me, $claimId]);
            hr3c_notify_final($claimId, $claim, 'endorsed');
            $message = 'Claim endorsed. Finance approves it next.';
            break;
        case 'approve':
            if ($claim['status'] !== 'Endorsed') {
                return ['ok' => false, 'message' => $claim['status'] === 'Submitted' ? 'The department manager endorses it first.' : 'Only an endorsed claim can be approved.'];
            }
            if (hr_scope('claims.approve') !== 'all') {
                return ['ok' => false, 'message' => 'Final approval is for Finance or Admin.'];
            }
            if ((string) $claim['endorsed_by'] !== '' && (string) $claim['endorsed_by'] === $me) {
                return ['ok' => false, 'message' => 'You endorsed this claim: another approver gives the final approval.'];
            }
            hr_exec("UPDATE claims SET status = 'Approved', approved_by = ?, approved_at = NOW(), updated_at = NOW() WHERE claim_id = ? AND status = 'Endorsed'", [$me, $claimId]);
            if (function_exists('hr3_claim_decided')) {
                hr3_claim_decided($claimId); // the employee, and FIN to pay it
            }
            $message = "Claim {$claim['reference_id']} ({$claim['employee_name']}) approved. FIN → Payments releases it.";
            break;
        case 'return':
        case 'reject':
            if (!in_array($claim['status'], ['Submitted', 'Endorsed'], true)) {
                return ['ok' => false, 'message' => 'Only a submitted or endorsed claim can be ' . ($action === 'return' ? 'returned.' : 'rejected.')];
            }
            if ($note === '') {
                return ['ok' => false, 'message' => 'Give the reason.'];
            }
            if ($action === 'return') {
                hr_exec(
                    "UPDATE claims SET status = 'Initiated', return_note = ?, endorsed_by = NULL, endorsed_at = NULL, updated_at = NOW() WHERE claim_id = ? AND status = ?",
                    [$note, $claimId, $claim['status']]
                );
                if (function_exists('hr3_notify_employee')) {
                    hr3_notify_employee(
                        (string) $claim['employee_id'],
                        'claims',
                        $claimId,
                        'Claim returned for changes',
                        'Your claim ' . $claim['reference_id'] . ' was returned to you: ' . $note . ' Change it and submit it again.',
                        ['action' => true]
                    );
                }
                $message = 'Claim returned to the employee for changes.';
            } else {
                hr_exec(
                    "UPDATE claims SET status = 'Rejected', cancelled_by = ?, cancelled_reason = ?, updated_at = NOW() WHERE claim_id = ? AND status = ?",
                    [$me, $note, $claimId, $claim['status']]
                );
                if (function_exists('hr3_claim_decided')) {
                    hr3_claim_decided($claimId, null, $note);
                }
                $message = 'Claim rejected.';
            }
            break;
        default:
            return ['ok' => false, 'message' => 'Choose a decision.'];
    }
    hr_audit('claims.claim.' . $action, ['description' => ucfirst($action) . ' claim ' . $claim['reference_id'] . ' of ' . $claim['employee_name'],
        'details' => ['claim_id' => $claimId, 'note' => $note], 'before' => ['status' => $claim['status']]]);
    return ['ok' => true, 'message' => $message];
}

/** Cancel: the employee (draft or submitted), or company-wide claims staff (also endorsed). */
function hr3c_cancel(string $claimId, string $reason): array
{
    $claim = hr3c_claim($claimId);
    if (!$claim) {
        return ['ok' => false, 'message' => 'Claim not found.'];
    }
    $reason = trim($reason);
    $allowed = hr3c_is_owner($claim) ? ['Initiated', 'Submitted'] : (hr_scope('claims.approve') === 'all' ? ['Initiated', 'Submitted', 'Endorsed'] : []);
    if (!$allowed) {
        return ['ok' => false, 'message' => 'You cannot cancel this claim.'];
    }
    if (!in_array($claim['status'], $allowed, true)) {
        return ['ok' => false, 'message' => 'This claim is ' . strtolower($claim['status']) . ' and can no longer be cancelled.'];
    }
    if ($reason === '') {
        return ['ok' => false, 'message' => 'Give the reason for cancelling.'];
    }
    hr_exec(
        "UPDATE claims SET status = 'Cancelled', cancelled_by = ?, cancelled_reason = ?, cancelled_at = NOW(), updated_at = NOW() WHERE claim_id = ? AND status = ?",
        [$_SESSION['employee_id'] ?? null, $reason, $claimId, $claim['status']]
    );
    if (!hr3c_is_owner($claim) && function_exists('hr3_claim_decided')) {
        hr3_claim_decided($claimId);
    }
    hr_audit('claims.claim.cancel', ['description' => 'Cancelled claim ' . $claim['reference_id'], 'details' => ['claim_id' => $claimId, 'reason' => $reason], 'before' => ['status' => $claim['status']]]);
    return ['ok' => true, 'message' => 'Claim cancelled.'];
}

/** The decision buttons the signed-in person gets for a claim. */
function hr3c_actions(array $claim): array
{
    $actions = [];
    $target = ['employee_id' => $claim['employee_id'], 'department_id' => $claim['department_id']];
    $approver = hr3_can_decide('claims.approve', $target);
    if ($claim['status'] === 'Initiated' && (hr3c_is_owner($claim) || hr_scope('claims.approve') === 'all')) {
        $actions[] = 'submit';
    }
    if ($approver && $claim['status'] === 'Submitted') {
        $actions[] = 'endorse';
    }
    if ($approver && $claim['status'] === 'Endorsed' && hr_scope('claims.approve') === 'all' && (string) $claim['endorsed_by'] !== (string) ($_SESSION['employee_id'] ?? '')) {
        $actions[] = 'approve';
    }
    if ($approver && in_array($claim['status'], ['Submitted', 'Endorsed'], true)) {
        $actions[] = 'return';
        $actions[] = 'reject';
    }
    if ((hr3c_is_owner($claim) && in_array($claim['status'], ['Initiated', 'Submitted'], true))
        || (hr_scope('claims.approve') === 'all' && in_array($claim['status'], ['Initiated', 'Submitted', 'Endorsed'], true))) {
        $actions[] = 'cancel';
    }
    return $actions;
}

/**
 * The claim forms of /hr3/claims/claims.php (and the old copy in view-assign-claim.php): one handler, so both pages
 * follow the same rules. Returns ['ok', 'message', 'claim_id'?, 'redirect'?] or null when the POST is not a claim action.
 */
function hr3c_handle_post(string $selfEmployeeId): ?array
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return null;
    }
    $claimId = (string) ($_POST['claim_id'] ?? ($_SESSION['created_claim_id'] ?? ''));
    if (isset($_POST['create_claim'])) {
        $result = hr3c_create(
            (string) (($_POST['employee_id'] ?? '') !== '' ? $_POST['employee_id'] : $selfEmployeeId),
            ($_POST['event_type_id'] ?? '') ?: null,
            (string) ($_POST['currency_code'] ?? 'PHP'),
            (string) ($_POST['remarks'] ?? '')
        );
        if ($result['ok']) {
            $_SESSION['created_claim_id'] = $result['claim_id'];
            $result['redirect'] = 'claims.php?claim_id=' . urlencode($result['claim_id']);
        }
        return $result;
    }
    if (isset($_POST['add_attachment'])) {
        return hr3c_add_attachment($claimId, (array) ($_FILES['file'] ?? []), (string) ($_POST['description'] ?? ''));
    }
    if (isset($_POST['add_expense'])) {
        return hr3c_add_expense(
            $claimId,
            ($_POST['expense_type_id'] ?? '') ?: null,
            (string) ($_POST['expense_date'] ?? ''),
            (string) ($_POST['note'] ?? ''),
            (float) ($_POST['amount'] ?? 0)
        );
    }
    if (isset($_POST['submit_claim'])) {
        return hr3c_submit($claimId);
    }
    if (isset($_POST['endorse_claim'])) {
        return hr3c_decide($claimId, 'endorse', (string) ($_POST['review_note'] ?? ''));
    }
    if (isset($_POST['approve_claim'])) {
        $claim = hr3c_claim($claimId);
        // One "Approve" button: the department step endorses, the company-wide step gives the final approval.
        return hr3c_decide($claimId, $claim && $claim['status'] === 'Submitted' ? 'endorse' : 'approve', (string) ($_POST['review_note'] ?? ''));
    }
    if (isset($_POST['return_claim'])) {
        return hr3c_decide($claimId, 'return', (string) ($_POST['return_note'] ?? ''));
    }
    if (isset($_POST['reject_claim'])) {
        return hr3c_decide($claimId, 'reject', (string) ($_POST['reject_reason'] ?? ''));
    }
    if (isset($_POST['cancel_claim'])) {
        return hr3c_cancel($claimId, (string) ($_POST['cancel_reason'] ?? ''));
    }
    return null;
}
