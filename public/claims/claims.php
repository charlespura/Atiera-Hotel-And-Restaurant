<?php
/**
 * HR3 File a claim: create a claim (draft), add its expenses and receipts, submit it, and, for approvers, endorse,
 * approve, return or reject it. Every rule is in app/Support/hr3/claims.php (hr3c_handle_post()): only drafts
 * change, submitting checks the expenses and receipts, the department manager endorses, Finance / Admin approves
 * (never their own claim or one they endorsed), FIN pays. The page opens after a password or NFC check and hides
 * amounts until the password is entered again (app/Support/hr3/claims_lock.php).
 *
 * The claim being worked on: ?claim_id= (or the one just created, kept in the session); ?reset=1 starts a new one.
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/hr3/claims.php';
require_once APP_ROOT . '/app/Support/hr3/claims_lock.php';

if (isset($_GET['reset']) && $_GET['reset'] == 1) {
    unset($_SESSION['created_claim_id']);
    hr_redirect(hr_self());
}

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self(array_filter(['claim_id' => (string) ($_SESSION['created_claim_id'] ?? '')])));
}

// The claim being worked on: from the form, the address, or the one just created (in that order). Opening another
// claim from the address forgets the one in the session.
$claimIdFromUrl = $_GET['claim_id'] ?? null;
$claimIdFromSession = $_SESSION['created_claim_id'] ?? null;
if ($claimIdFromUrl && $claimIdFromSession && $claimIdFromUrl !== $claimIdFromSession) {
    unset($_SESSION['created_claim_id']);
}
$claimId = $_POST['claim_id'] ?? $claimIdFromUrl ?? ($_SESSION['created_claim_id'] ?? null);
if ($claimId && !isset($_SESSION['created_claim_id'])) {
    $_SESSION['created_claim_id'] = $claimId;
}

// Create, add expenses and receipts, submit, endorse, approve, return, reject and cancel.
$claimAction = hr3c_handle_post((string) ($_SESSION['employee_id'] ?? ''));
if ($claimAction) {
    hr_flash($claimAction['ok'] ? 'success' : 'danger', $claimAction['message']);
    if (!empty($claimAction['redirect'])) {
        hr_redirect($claimAction['redirect']);
    }
    $back = (string) ($claimAction['claim_id'] ?? $claimId ?? '');
    hr_redirect(hr_self(array_filter(['claim_id' => $back])));
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self(array_filter(['claim_id' => (string) $claimId])));
}

// The claim as it is now, and only for someone allowed to see it.
$claimRules = $claimId ? hr3c_claim((string) $claimId) : null;
if ($claimId && (!$claimRules || !hr3c_can_view($claimRules))) {
    unset($_SESSION['created_claim_id']);
    $claimId = null;
    $claimRules = null;
}
$claim = $claimRules ? hr_one('SELECT c.*, e.event_name FROM claims c LEFT JOIN claim_event_types e ON c.event_type_id = e.event_type_id WHERE c.claim_id = ?', [$claimId]) : null;
$claimEditable = $claimRules ? hr3c_can_edit($claimRules) : false;
$claimButtons = $claimRules ? hr3c_actions($claimRules) : [];
$accessScope = hr_view_scope('claims.approve'); // 'all' may file for any employee

if ($lock['open']) {
    if ($claim) {
        $expenseRows = hr_all('SELECT ex.*, t.expense_name FROM claim_expenses ex LEFT JOIN claim_expense_types t ON ex.expense_type_id = t.expense_type_id
                                WHERE ex.claim_id = ? ORDER BY ex.expense_date, ex.created_at', [$claimId]);
        $attachmentRows = hr_all('SELECT * FROM claim_attachments WHERE claim_id = ? ORDER BY date_added', [$claimId]);
        $people = hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE employee_id IN (?, ?, ?)",
            [(string) $claim['endorsed_by'], (string) $claim['approved_by'], (string) $claim['cancelled_by']]);
        $names = array_column($people, 'name', 'employee_id');
        $expenseTypes = hr_all('SELECT expense_type_id, expense_name, max_amount, receipt_required FROM claim_expense_types WHERE is_active = 1 ORDER BY expense_name');
    } else {
        $myClaims = hr_all('SELECT c.claim_id, c.reference_id, c.status, c.currency_code, c.total_amount, c.created_at, e.event_name
                              FROM claims c LEFT JOIN claim_event_types e ON e.event_type_id = c.event_type_id
                             WHERE c.employee_id = ? ORDER BY c.created_at DESC LIMIT 100', [(string) ($_SESSION['employee_id'] ?? '')]);
        $events = hr_all('SELECT event_type_id, event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name');
        $currencies = hr_all('SELECT currency_code, currency_name FROM currencies WHERE is_active = 1 ORDER BY currency_code');
    }
}
$filingDays = (int) hr_setting('claim_filing_days', 60);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('File a claim'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<?php if (!$lock['open']): hr3c_lock_render($lock); ?>

<?php elseif (!$claim): ?>
<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">My claims <small><?= hr3c_amounts_control() ?></small></div>
    <div class="ui-table-scroll"><table class="ui-table" data-order='[[4,"desc"]]'><thead><tr><th>Reference</th><th>Event</th><th>Status</th><th class="hr-num">Amount</th><th>Created</th></tr></thead><tbody>
    <?php foreach ($myClaims as $c): ?>
      <tr>
        <td data-label="Reference"><a class="hr-link" href="<?= hr_e(hr_self(['claim_id' => $c['claim_id']])) ?>"><strong><?= hr_e($c['reference_id']) ?></strong></a></td>
        <td data-label="Event"><?= hr_e($c['event_name'] ?? '—') ?></td>
        <td data-label="Status"><?= hr_badge($c['status']) ?></td>
        <td data-label="Amount" class="hr-num"><?= hr3c_amount($c['total_amount'], (string) $c['currency_code']) ?></td>
        <td data-label="Created" data-order="<?= hr_e((string) $c['created_at']) ?>"><?= hr_e(hr_datetime($c['created_at'])) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$myClaims) echo hr_empty(5, 'You have no claims yet. Create one on the right.'); ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">Create claim request <small>A draft: add expenses and receipts next</small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?>
      <?php if ($accessScope === 'all'): ?>
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options('claims.approve', $_SESSION['employee_id'] ?? null) ?></select></label>
      <?php else: ?>
        <input type="hidden" name="employee_id" value="<?= hr_e((string) ($_SESSION['employee_id'] ?? '')) ?>">
      <?php endif; ?>
      <label class="hr-field"><span>Event<?php if (hr_scope_at_least('claims.approve', 'department')): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=claim_event_type')) ?>">Manage types</a><?php endif; ?></span><select name="event_type_id" required><option value="">Select event…</option>
        <?php foreach ($events as $r): ?><option value="<?= hr_e($r['event_type_id']) ?>"><?= hr_e($r['event_name']) ?></option><?php endforeach; ?></select></label>
      <label class="hr-field"><span>Currency</span><select name="currency_code" required>
        <?php foreach ($currencies as $r): ?><option value="<?= hr_e($r['currency_code']) ?>"<?= $r['currency_code'] === 'PHP' ? ' selected' : '' ?>><?= hr_e($r['currency_code'] . ' · ' . $r['currency_name']) ?></option><?php endforeach; ?></select></label>
      <label class="hr-field"><span>Remarks</span><textarea name="remarks" rows="3" required></textarea></label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit" name="create_claim" value="1">Create claim</button></div>
    </form>
    <div class="hr-card-title" style="margin-top:18px">How claims work</div>
    <ol class="hr-timeline">
      <li>Create the claim, then add each expense (from the last <?= $filingDays ?> days) and its receipt.</li>
      <li>Submit it: it locks, and your department manager endorses it.</li>
      <li>Finance / Admin approves it, and FIN → Payments pays it.</li>
      <li>A returned claim comes back as a draft with a note, so you can fix it and submit again.</li>
    </ol>
  </aside>
</div>

<?php else: ?>
<div class="hr-split hr-split-form">
  <div style="display:grid;gap:18px;min-width:0">
    <section class="hr-card">
      <div class="hr-card-title">Claim <?= hr_e($claim['reference_id']) ?> <small><?= hr_badge($claim['status']) ?></small></div>
      <?php if (!empty($claim['return_note']) && $claim['status'] === 'Initiated'): ?>
        <div class="hr-alert hr-alert-warning">Returned for changes: <?= hr_e($claim['return_note']) ?></div>
      <?php elseif (!$claimEditable): ?>
        <div class="hr-alert hr-alert-info">This claim is <?= hr_e(strtolower($claim['status'])) ?>: its expenses and receipts can no longer change.</div>
      <?php endif; ?>
      <dl class="hr-kv">
        <dt>Employee</dt><dd><?= hr_e($claimRules['employee_name']) ?></dd>
        <dt>Event</dt><dd><?= hr_e($claim['event_name'] ?? '—') ?></dd>
        <dt>Currency</dt><dd><?= hr_e($claim['currency_code']) ?></dd>
        <dt>Total</dt><dd><strong><?= hr3c_amount($claim['total_amount'], (string) $claim['currency_code']) ?></strong></dd>
        <dt>Remarks</dt><dd><?= hr_e((string) $claim['remarks']) ?></dd>
        <dt>Created</dt><dd><?= hr_e(hr_datetime($claim['created_at'])) ?></dd>
        <?php if ($claim['submitted_at']): ?><dt>Submitted</dt><dd><?= hr_e(hr_datetime($claim['submitted_at'])) ?></dd><?php endif; ?>
        <?php if ($claim['endorsed_at']): ?><dt>Endorsed</dt><dd><?= hr_e(hr_datetime($claim['endorsed_at'])) ?><?= isset($names[$claim['endorsed_by']]) ? ' by ' . hr_e($names[$claim['endorsed_by']]) : '' ?></dd><?php endif; ?>
        <?php if ($claim['approved_at']): ?><dt><?= $claim['status'] === 'Rejected' ? 'Rejected' : 'Approved' ?></dt><dd><?= hr_e(hr_datetime($claim['approved_at'])) ?><?= isset($names[$claim['approved_by']]) ? ' by ' . hr_e($names[$claim['approved_by']]) : '' ?></dd><?php endif; ?>
        <?php if ($claim['paid_at']): ?><dt>Paid</dt><dd><?= hr_e(hr_datetime($claim['paid_at'])) ?><?= $claim['paid_by'] ? ' by ' . hr_e($claim['paid_by']) : '' ?></dd><?php endif; ?>
        <?php if ($claim['cancelled_at']): ?><dt><?= $claim['status'] === 'Rejected' ? 'Rejected' : 'Cancelled' ?></dt><dd><?= hr_e(hr_datetime($claim['cancelled_at'])) ?><?= isset($names[$claim['cancelled_by']]) ? ' by ' . hr_e($names[$claim['cancelled_by']]) : '' ?><?= $claim['cancelled_reason'] ? ': ' . hr_e($claim['cancelled_reason']) : '' ?></dd><?php endif; ?>
      </dl>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Expenses <small><?= count($expenseRows) ?> line(s)</small></div>
      <?php if ($claimEditable): ?>
        <form method="post" class="hr-filters" style="margin-bottom:14px"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
          <label class="hr-field"><span>Expense type<?php if (hr_scope_at_least('claims.approve', 'department')): ?> · <a class="hr-link" href="<?= hr_e(app_url('/claims/expensesType.php')) ?>">Manage types</a><?php endif; ?></span><select name="expense_type_id" required><option value="">Select type…</option>
            <?php foreach ($expenseTypes as $t): ?><option value="<?= hr_e($t['expense_type_id']) ?>"><?= hr_e($t['expense_name'] . ((float) $t['max_amount'] > 0 ? ' (up to ' . number_format((float) $t['max_amount'], 2) . ')' : '') . ($t['receipt_required'] ? ' · receipt' : '')) ?></option><?php endforeach; ?></select></label>
          <label class="hr-field"><span>Date</span><input type="date" name="expense_date" required max="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d', strtotime('-' . $filingDays . ' days')) ?>"></label>
          <label class="hr-field"><span>Note</span><input name="note" maxlength="500"></label>
          <label class="hr-field"><span>Amount</span><input type="number" step="0.01" min="0.01" name="amount" required></label>
          <button class="ui-button ui-button-primary" type="submit" name="add_expense" value="1">Add expense</button>
        </form>
      <?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Type</th><th>Date</th><th>Note</th><th class="hr-num">Amount</th></tr></thead><tbody>
      <?php foreach ($expenseRows as $r): ?>
        <tr>
          <td data-label="Type"><?= hr_e($r['expense_name'] ?? '—') ?></td>
          <td data-label="Date"><?= hr_e(hr_date($r['expense_date'])) ?></td>
          <td data-label="Note"><?= hr_e((string) $r['note']) ?></td>
          <td data-label="Amount" class="hr-num"><?= hr3c_amount($r['amount']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($expenseRows): ?>
        <tr><td colspan="3"><strong>Total</strong></td><td data-label="Total" class="hr-num"><strong><?= hr3c_amount(array_sum(array_column($expenseRows, 'amount')), (string) $claim['currency_code']) ?></strong></td></tr>
      <?php else: echo hr_empty(4, 'No expenses yet.'); endif; ?>
      </tbody></table></div>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Receipts and attachments <small><?= count($attachmentRows) ?> file(s)</small></div>
      <?php if ($claimEditable): ?>
        <form method="post" enctype="multipart/form-data" class="hr-filters" style="margin-bottom:14px"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
          <label class="hr-field"><span>File</span><input type="file" name="file" required></label>
          <label class="hr-field"><span>Description</span><input name="description" maxlength="255"></label>
          <button class="ui-button ui-button-primary" type="submit" name="add_attachment" value="1">Upload</button>
        </form>
      <?php endif; ?>
      <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>File</th><th>Description</th><th>Added</th><th></th></tr></thead><tbody>
      <?php foreach ($attachmentRows as $r): $fileUrl = hr3_file_url('claim', (string) $r['attachment_id']); ?>
        <tr>
          <td data-label="File"><?= hr_e($r['file_name']) ?></td>
          <td data-label="Description"><?= hr_e((string) $r['description']) ?></td>
          <td data-label="Added"><?= hr_e(hr_datetime($r['date_added'])) ?></td>
          <td data-label=""><?php if (!empty($r['file_path'])): ?><a class="ui-action ui-action-view" href="<?= hr_e($fileUrl) ?>" target="_blank" rel="noopener">View</a> <a class="ui-action ui-action-edit" href="<?= hr_e($fileUrl) ?>" download>Download</a><?php else: ?><span class="hr-muted">No file</span><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$attachmentRows) echo hr_empty(4, 'No attachments yet.'); ?>
      </tbody></table></div>
    </section>
  </div>

  <aside class="hr-card">
    <div class="hr-card-title">What you can do <small><a class="hr-link" href="<?= hr_e(hr_self(['reset' => 1])) ?>">New claim</a></small></div>
    <div class="hr-actions" style="margin-bottom:14px"><?= hr3c_amounts_control() ?></div>
    <?php if (!$claimButtons): ?>
      <p class="hr-muted">Nothing is waiting on you for this claim.</p>
    <?php endif; ?>

    <?php if (in_array('submit', $claimButtons, true)): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
        <p class="hr-muted">Submitting locks the claim and sends it to your department manager.</p>
        <button class="ui-button ui-button-primary" type="submit" name="submit_claim" value="1" data-ui-confirm="Submit claim <?= hr_e($claim['reference_id']) ?>?" data-ui-confirm-message="Its expenses and receipts can no longer change." data-ui-confirm-accept="Submit" data-ui-confirm-tone="primary">Submit claim</button>
      </form>
    <?php endif; ?>

    <?php if (in_array('endorse', $claimButtons, true) || in_array('approve', $claimButtons, true)): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
        <label class="hr-field"><span>Note (optional)</span><input name="review_note" maxlength="500"></label>
        <?php if (in_array('endorse', $claimButtons, true)): ?>
          <button class="ui-action ui-action-approve" type="submit" name="endorse_claim" value="1" title="Department approval: Finance approves next">Endorse</button>
        <?php endif; ?>
        <?php if (in_array('approve', $claimButtons, true)): ?>
          <button class="ui-action ui-action-approve" type="submit" name="approve_claim" value="1" title="Final approval: FIN pays it">Approve</button>
        <?php endif; ?>
      </form>
    <?php endif; ?>

    <?php if (in_array('return', $claimButtons, true)): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
        <label class="hr-field"><span>Return for changes: what to fix</span><textarea name="return_note" rows="2" maxlength="500" required></textarea></label>
        <button class="ui-action ui-action-edit" type="submit" name="return_claim" value="1">Return to employee</button>
      </form>
    <?php endif; ?>

    <?php if (in_array('reject', $claimButtons, true)): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
        <label class="hr-field"><span>Reject: reason</span><textarea name="reject_reason" rows="2" required></textarea></label>
        <button class="ui-action ui-action-reject" type="submit" name="reject_claim" value="1" data-ui-confirm="Reject claim <?= hr_e($claim['reference_id']) ?>?" data-ui-confirm-message="Rejecting is final." data-ui-confirm-accept="Reject">Reject</button>
      </form>
    <?php endif; ?>

    <?php if (in_array('cancel', $claimButtons, true)): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="claim_id" value="<?= hr_e((string) $claimId) ?>">
        <label class="hr-field"><span>Cancel: reason</span><textarea name="cancel_reason" rows="2" required></textarea></label>
        <button class="ui-action ui-action-delete" type="submit" name="cancel_claim" value="1" data-ui-confirm="Cancel claim <?= hr_e($claim['reference_id']) ?>?" data-ui-confirm-message="Cancelling is final." data-ui-confirm-accept="Cancel claim">Cancel claim</button>
      </form>
    <?php endif; ?>

    <?php if (isset($_SESSION['verification_method'])): ?>
      <p class="hr-muted" style="margin-top:14px">Verified with <?= $_SESSION['verification_method'] === 'nfc' ? 'your NFC tag' : 'your password' ?>.</p>
    <?php endif; ?>
  </aside>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
