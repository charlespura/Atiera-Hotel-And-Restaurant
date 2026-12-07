<?php
/**
 * HR3 Claims to review / My claims: claims grouped by employee, in the viewer's claims.approve scope (everyone,
 * their department, or only their own). Each row opens the employee's claims (employee_claims_detail.php), and each
 * claim opens in claims.php, where the decisions are made (app/Support/hr3/claims.php). Opens after a password
 * check; amounts stay hidden until the password is entered again (app/Support/hr3/claims_lock.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/claims_lock.php';

if (isset($_GET['reset']) && $_GET['reset'] == 1) {
    unset($_SESSION['created_claim_id']);
    hr_redirect(app_url('/claims/claims.php'));
}

$lock = hr3c_lock();
if ($lock['open'] && hr3c_amounts_post()) {
    hr_redirect(hr_self(array_intersect_key($_GET, array_flip(['employee_name', 'reference_id', 'department_id', 'event_type', 'status', 'from_date', 'to_date', 'amount_range', 'claim_age', 'currency', 'current_only']))));
}
if (hr_is_post() && !$lock['open'] && !isset($_POST['verify_password'])) {
    hr_redirect(hr_self());
}

$employeeId = (string) ($_SESSION['employee_id'] ?? '');
$accessScope = hr_view_scope('claims.approve'); // 'all', 'department' or 'own'
$userDeptId = $accessScope === 'department' && $employeeId !== '' ? hr_val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]) : null;

// The viewer's scope, as SQL on employees e.
if ($accessScope === 'department') {
    [$scopeSql, $scopeArgs] = $userDeptId ? [' AND e.department_id = ?', [(string) $userDeptId]] : [' AND 1 = 0', []];
} elseif ($accessScope === 'own') {
    [$scopeSql, $scopeArgs] = [' AND c.employee_id = ?', [$employeeId]];
} else {
    [$scopeSql, $scopeArgs] = ['', []];
}

$filters = [
    'employee_name' => trim((string) hr_get('employee_name')),
    'reference_id' => trim((string) hr_get('reference_id')),
    'department_id' => (string) hr_get('department_id'),
    'event_type' => (string) hr_get('event_type'),
    'status' => (string) hr_get('status'),
    'from_date' => hr_date_in('from_date') ?? '',
    'to_date' => hr_date_in('to_date') ?? '',
    'amount_range' => (string) hr_get('amount_range'),
    'claim_age' => (string) hr_get('claim_age'),
    'currency' => (string) hr_get('currency'),
    'current_only' => isset($_GET['current_only']),
];
$amountRanges = ['0-1000' => 'Below 1,000', '1000-5000' => '1,000 - 5,000', '5000-10000' => '5,000 - 10,000', '10000-50000' => '10,000 - 50,000', '50000+' => 'Above 50,000'];
$claimAges = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'quarter' => 'This quarter', 'year' => 'This year'];
$statuses = ['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'];

if ($lock['open']) {
    // Dashboard numbers (approvers only), for everything in scope.
    $metrics = null;
    if ($accessScope !== 'own') {
        $metrics = hr_one("SELECT COUNT(DISTINCT c.employee_id) AS employees, COUNT(*) AS total,
                                  SUM(c.status IN ('Submitted', 'Endorsed')) AS pending, SUM(c.status = 'Approved') AS approved,
                                  SUM(c.status = 'Paid') AS paid, SUM(c.status = 'Cancelled') AS cancelled,
                                  IFNULL(SUM(c.total_amount), 0) AS amount,
                                  SUM(c.created_at >= CURDATE() AND c.status IN ('Submitted', 'Approved')) AS today
                             FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE 1 = 1 $scopeSql", $scopeArgs) ?: [];
        $decided = (int) $metrics['pending'] + (int) $metrics['approved'];
        $metrics['rate'] = $decided > 0 ? round((int) $metrics['approved'] / $decided * 100, 1) : 0;
        $metrics['average'] = (int) $metrics['total'] > 0 ? (float) $metrics['amount'] / (int) $metrics['total'] : 0;
    }

    // Claims grouped by employee, with the filters.
    $sql = "SELECT c.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name,
                   COUNT(c.claim_id) AS total_claims,
                   SUM(c.status = 'Initiated') AS initiated_claims, SUM(c.status IN ('Submitted', 'Endorsed')) AS pending_claims,
                   SUM(c.status = 'Approved') AS approved_claims, SUM(c.status = 'Paid') AS paid_claims,
                   SUM(c.status = 'Rejected') AS rejected_claims, SUM(c.status = 'Cancelled') AS cancelled_claims,
                   IFNULL(SUM(c.total_amount), 0) AS total_amount
              FROM claims c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
             WHERE 1 = 1 $scopeSql";
    $args = $scopeArgs;
    if ($filters['employee_name'] !== '') {
        $sql .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
        $args[] = '%' . $filters['employee_name'] . '%';
    }
    if ($filters['reference_id'] !== '') {
        $sql .= ' AND c.reference_id LIKE ?';
        $args[] = '%' . $filters['reference_id'] . '%';
    }
    if ($filters['department_id'] !== '') {
        $sql .= ' AND e.department_id = ?';
        $args[] = $filters['department_id'];
    }
    if ($filters['event_type'] !== '') {
        $sql .= ' AND c.event_type_id IN (SELECT event_type_id FROM claim_event_types WHERE event_name = ?)';
        $args[] = $filters['event_type'];
    }
    if (in_array($filters['status'], $statuses, true)) {
        $sql .= ' AND c.status = ?';
        $args[] = $filters['status'];
    }
    if ($filters['from_date'] !== '') {
        $sql .= ' AND DATE(c.created_at) >= ?';
        $args[] = $filters['from_date'];
    }
    if ($filters['to_date'] !== '') {
        $sql .= ' AND DATE(c.created_at) <= ?';
        $args[] = $filters['to_date'];
    }
    if ($filters['currency'] !== '') {
        $sql .= ' AND c.currency_code = ?';
        $args[] = $filters['currency'];
    }
    $sql .= [
        '0-1000' => ' AND c.total_amount BETWEEN 0 AND 1000', '1000-5000' => ' AND c.total_amount BETWEEN 1000 AND 5000',
        '5000-10000' => ' AND c.total_amount BETWEEN 5000 AND 10000', '10000-50000' => ' AND c.total_amount BETWEEN 10000 AND 50000',
        '50000+' => ' AND c.total_amount > 50000',
    ][$filters['amount_range']] ?? '';
    $ageStart = [
        'today' => date('Y-m-d'), 'week' => date('Y-m-d', strtotime('monday this week')), 'month' => date('Y-m-01'),
        'quarter' => date('Y-m-d', mktime(0, 0, 0, intdiv((int) date('n') - 1, 3) * 3 + 1, 1)), 'year' => date('Y-01-01'),
    ][$filters['claim_age']] ?? null;
    if ($ageStart) {
        $sql .= ' AND DATE(c.created_at) >= ?';
        $args[] = $ageStart;
    }
    if ($filters['current_only']) {
        $sql .= ' AND e.status IN (1, 2)'; // 1 Active, 2 On leave
    }
    $employees = hr_all($sql . ' GROUP BY c.employee_id ORDER BY employee_name', $args);

    $departments = $accessScope === 'all' ? hr_all('SELECT department_id, name FROM departments ORDER BY name') : [];
    $eventTypes = hr_all('SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name');
    $currencies = hr_all('SELECT currency_code FROM currencies WHERE is_active = 1 ORDER BY currency_code');
}
$quick = [
    'Today' => ['from_date' => date('Y-m-d'), 'to_date' => date('Y-m-d')],
    'Waiting for approval' => ['status' => 'Submitted'],
    'Approved' => ['status' => 'Approved'],
    'High value (10,000 - 50,000)' => ['amount_range' => '10000-50000'],
    'This month' => ['from_date' => date('Y-m-01'), 'to_date' => date('Y-m-d')],
];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($accessScope === 'own' ? 'My claims' : 'Claims to review'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Claims and reimbursement', 'claims'); ?>

<?php if (!$lock['open']): hr3c_lock_render($lock);
else: ?>

<?php if ($metrics !== null): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees with claims', (string) (int) $metrics['employees'], 'In your scope') ?>
  <?= erp_stat('Total claims', (string) (int) $metrics['total'], 'All statuses') ?>
  <?= erp_stat('Waiting for approval', (string) (int) $metrics['pending'], 'Submitted or endorsed') ?>
  <?= erp_stat('Approved', (string) (int) $metrics['approved'], 'Waiting for FIN to pay') ?>
  <?= erp_stat('Paid', (string) (int) $metrics['paid'], 'Paid by FIN') ?>
  <?= erp_stat('Cancelled', (string) (int) $metrics['cancelled'], 'By the employee or claims staff') ?>
  <?= erp_stat('Approval rate', $metrics['rate'] . '%', 'Approved of approved and waiting') ?>
  <?= erp_stat("Today's claims", (string) (int) $metrics['today'], 'Submitted or approved today') ?>
</div>
<?php endif; ?>

<section class="hr-card">
  <div class="hr-card-title">Filters <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Clear</a></small></div>
  <div class="hr-pills">
    <?php foreach ($quick as $label => $query): ?>
      <a class="hr-pill<?= array_intersect_assoc($query, $filters) === $query ? ' is-active' : '' ?>" href="<?= hr_e(hr_self($query)) ?>"><?= hr_e($label) ?></a>
    <?php endforeach; ?>
  </div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>Employee name</span><input name="employee_name" value="<?= hr_e($filters['employee_name']) ?>" placeholder="Search by name"></label>
    <label class="hr-field"><span>Reference</span><input name="reference_id" value="<?= hr_e($filters['reference_id']) ?>"></label>
    <?php if ($departments): ?>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map(array_column($departments, 'name', 'department_id'), $filters['department_id'], true, 'All departments') ?></select></label>
    <?php endif; ?>
    <label class="hr-field"><span>Event<?php if (hr_scope_at_least('claims.approve', 'department')): ?> · <a class="hr-link" href="<?= hr_e(app_url('/settings/configurableTypes.php?group=claim_event_type')) ?>">Manage types</a><?php endif; ?></span><select name="event_type"><?php $names = array_column($eventTypes, 'event_name');
echo hr_options_map(array_combine($names, $names) ?: [], $filters['event_type'], true, 'All events'); ?></select></label>
    <label class="hr-field"><span>Status</span><select name="status"><?= hr_options_map(array_combine($statuses, $statuses), $filters['status'], true, 'All statuses') ?></select></label>
    <label class="hr-field"><span>From</span><input type="date" name="from_date" value="<?= hr_e($filters['from_date']) ?>"></label>
    <label class="hr-field"><span>To</span><input type="date" name="to_date" value="<?= hr_e($filters['to_date']) ?>"></label>
    <label class="hr-field"><span>Amount</span><select name="amount_range"><?= hr_options_map($amountRanges, $filters['amount_range'], true, 'Any amount') ?></select></label>
    <label class="hr-field"><span>Claim age</span><select name="claim_age"><?= hr_options_map($claimAges, $filters['claim_age'], true, 'Any age') ?></select></label>
    <label class="hr-field"><span>Currency</span><select name="currency"><?php $codes = array_column($currencies, 'currency_code');
echo hr_options_map(array_combine($codes, $codes) ?: [], $filters['currency'], true, 'All currencies'); ?></select></label>
    <label class="hr-check"><input type="checkbox" name="current_only" value="1"<?= $filters['current_only'] ? ' checked' : '' ?>> Current employees only</label>
    <button class="ui-button ui-button-primary" type="submit">Filter</button>
  </form>
</section>

<section class="hr-card">
  <div class="hr-card-title">Claims by employee <small><?= hr3c_amounts_control() ?></small></div>
  <div class="ui-table-scroll"><table class="ui-table" data-order='[[0,"asc"]]'><thead><tr>
    <th>Employee</th><th>Department</th><th class="hr-num">Total</th><th class="hr-num">Draft</th><th class="hr-num">Waiting</th><th class="hr-num">Approved</th>
    <th class="hr-num">Paid</th><th class="hr-num">Rejected</th><th class="hr-num">Cancelled</th><th class="hr-num">Amount</th><th></th></tr></thead><tbody>
  <?php foreach ($employees as $emp): ?>
    <tr>
      <td data-label="Employee"><strong><?= hr_e($emp['employee_name']) ?></strong></td>
      <td data-label="Department"><?= hr_e($emp['department_name'] ?? '—') ?></td>
      <td data-label="Total" class="hr-num"><?= (int) $emp['total_claims'] ?></td>
      <td data-label="Draft" class="hr-num"><?= (int) $emp['initiated_claims'] ?></td>
      <td data-label="Waiting" class="hr-num"><?= (int) $emp['pending_claims'] ? '<span class="hr-badge hr-badge-warning">' . (int) $emp['pending_claims'] . '</span>' : '0' ?></td>
      <td data-label="Approved" class="hr-num"><?= (int) $emp['approved_claims'] ?></td>
      <td data-label="Paid" class="hr-num"><?= (int) $emp['paid_claims'] ?></td>
      <td data-label="Rejected" class="hr-num"><?= (int) $emp['rejected_claims'] ?></td>
      <td data-label="Cancelled" class="hr-num"><?= (int) $emp['cancelled_claims'] ?></td>
      <td data-label="Amount" class="hr-num"><?= hr3c_amount($emp['total_amount']) ?></td>
      <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(app_url('/claims/employee_claims_detail.php?employee_id=' . urlencode($emp['employee_id']))) ?>">View claims</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$employees) {
      echo hr_empty(11, 'No claims match these filters.');
  } ?>
  </tbody></table></div>
  <?php if ($metrics !== null): ?>
    <p class="hr-muted">Total amount in scope: <?= hr3c_amount($metrics['amount']) ?> · average per claim: <?= hr3c_amount($metrics['average']) ?></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
