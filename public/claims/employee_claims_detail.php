<?php
/**
 * HR3 One employee's claims (?employee_id=), opened from Claims to review / My claims. Only for someone whose
 * claims.view scope covers the employee. Each claim opens in claims.php. Opens after a password check;
 * amounts stay hidden until the password is entered again (app/Support/hr3/claims_lock.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/claims_lock.php';

$employee_id = hr_get('employee_id');
if ($employee_id === '') {
    hr_redirect(app_url('/claims/claims.php'));
}
$employee = hr_one('SELECT e.*, d.name AS department_name, p.title AS position_title FROM employees e
                     LEFT JOIN departments d ON e.department_id = d.department_id LEFT JOIN positions p ON e.position_id = p.position_id
                    WHERE e.employee_id = ?', [$employee_id]);
if (!$employee) {
    hr_redirect(app_url('/claims/claims.php'));
}

// The employee_id comes from the address: check this person is in the viewer's claims.view scope.
$employeeId = $_SESSION['employee_id'] ?? null;
$canViewTheseClaims = !empty($_SESSION['permissions'])
    ? hr_can('claims.view', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])
    : (hr_view_scope('claims.approve') === 'all' || $employee['employee_id'] === $employeeId);
if (!$canViewTheseClaims) {
    hr_forbidden('You can only view claims you are allowed to see.');
}

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self(['employee_id' => $employee_id]));
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self(['employee_id' => $employee_id]));
}

$claims = hr_all('SELECT c.claim_id, c.reference_id, et.event_name, c.currency_code, DATE(c.created_at) AS submitted_date, c.status, c.total_amount, c.remarks
                    FROM claims c LEFT JOIN claim_event_types et ON c.event_type_id = et.event_type_id
                   WHERE c.employee_id = ? ORDER BY c.created_at DESC', [$employee_id]);
$counts = array_count_values(array_column($claims, 'status'));
$employeeName = trim($employee['first_name'] . ' ' . $employee['last_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Claims of ' . $employeeName); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<?php if (!$lock['open']): hr3c_lock_render($lock);
else: ?>

<section class="hr-card">
  <div class="hr-card-title"><?= hr_e($employeeName) ?> <small><a class="hr-link" href="<?= hr_e(app_url('/claims/viewAssignClaim.php')) ?>">Back to claims</a></small></div>
  <dl class="hr-kv">
    <dt>Department</dt><dd><?= hr_e($employee['department_name'] ?? '—') ?></dd>
    <dt>Position</dt><dd><?= hr_e($employee['position_title'] ?? '—') ?></dd>
  </dl>
</section>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Total claims', (string) count($claims), 'All statuses') ?>
  <?= erp_stat('Waiting for approval', (string) (($counts['Submitted'] ?? 0) + ($counts['Endorsed'] ?? 0)), 'Submitted or endorsed') ?>
  <?= erp_stat('Approved', (string) ($counts['Approved'] ?? 0), ($counts['Paid'] ?? 0) . ' paid') ?>
  <?= erp_stat('Drafts', (string) ($counts['Initiated'] ?? 0), ($counts['Rejected'] ?? 0) . ' rejected, ' . ($counts['Cancelled'] ?? 0) . ' cancelled') ?>
</div>

<section class="hr-card">
  <div class="hr-card-title">Claim history <small><?= hr3c_amounts_control() ?></small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[3,"desc"]]'><thead><tr>
    <th>Reference</th><th>Event</th><th>Currency</th><th>Created</th><th>Status</th><th class="hr-num">Amount</th><th>Remarks</th><th></th></tr></thead><tbody>
  <?php foreach ($claims as $c): ?>
    <tr>
      <td data-label="Reference"><strong><?= hr_e($c['reference_id']) ?></strong></td>
      <td data-label="Event"><?= hr_e($c['event_name'] ?? '—') ?></td>
      <td data-label="Currency"><?= hr_e($c['currency_code']) ?></td>
      <td data-label="Created" data-order="<?= hr_e((string) $c['submitted_date']) ?>"><?= hr_e(hr_date($c['submitted_date'])) ?></td>
      <td data-label="Status"><?= hr_badge($c['status']) ?></td>
      <td data-label="Amount" class="hr-num"><?= hr3c_amount($c['total_amount']) ?></td>
      <td data-label="Remarks"><?= hr_e((string) $c['remarks']) ?></td>
      <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(app_url('/claims/claims.php?claim_id=' . urlencode($c['claim_id']))) ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$claims) {
      echo hr_empty(8, 'This employee has no claims.');
  } ?>
  </tbody></table></div>
  <p class="hr-muted">Total of all claims: <?= hr3c_amount(array_sum(array_column($claims, 'total_amount'))) ?></p>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
