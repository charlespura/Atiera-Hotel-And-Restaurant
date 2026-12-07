<?php
/**
 * HR3 Staff leave balances (leave.view, department or all scope): every employee's balances for a year, one row
 * per employee; ?employee= opens their balance per leave type.
 *   leave.balance.manage: change a total (never below the days already used, never in a closed year) and delete a
 *                         balance nobody used yet. A used balance is history: lower its total instead.
 * New balances, the leave year and the yearly credits are on leaveBalance.php.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/leave.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
if (!hr_scope_at_least('leave.view', 'department')) {
    hr_forbidden();
}

$canManageBalance = in_array(hr_scope('leave.balance.manage'), ['department', 'all'], true);
$thisYear = (int) date('Y');

/** One balance with the employee's department, when this person may change it. */
function balance_row_in_scope(int $id): ?array
{
    $row = hr_one("SELECT b.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, lt.leave_name
                     FROM employee_leave_balance b JOIN employees e ON e.employee_id = b.employee_id JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                    WHERE b.id = ?", [$id]);
    return $row && hr_can('leave.balance.manage', hr_target($row)) ? $row : null;
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $row = balance_row_in_scope((int) hr_in('balance_id'));
    if (!$canManageBalance) {
        hr_flash('danger', 'Only HR can change leave balances.');
    } elseif (!$row) {
        hr_flash('danger', 'Leave balance not found.');
    } elseif ($action === 'update') {
        $total = round(max(0, hr_num('total_days')), 2);
        if ($row['closed_at'] !== null) {
            hr_flash('danger', "The {$row['year']} leave year is closed: its balances can no longer change.");
        } elseif ($total < (float) $row['used_days']) {
            hr_flash('danger', 'The total cannot be less than the ' . hr3_num((float) $row['used_days']) . ' day(s) already used.');
        } else {
            hr_exec('UPDATE employee_leave_balance SET total_days = ? WHERE id = ?', [$total, (int) $row['id']]);
            hr3_notify_leave_balance($row['employee_id'], $row['leave_type_id'], $row['total_days'], $total); // bell only
            app_audit('leave.balance.update', ['description' => 'Changed ' . $row['name'] . "'s {$row['year']} " . $row['leave_name'] . ' from ' . hr3_num((float) $row['total_days']) . ' to ' . hr3_num($total) . ' day(s)',
                'details' => ['balance_id' => (int) $row['id'], 'year' => (int) $row['year']], 'target_user_id' => $row['user_id']]);
            hr_flash('success', 'Leave balance updated.');
        }
    } elseif ($action === 'delete') {
        // A balance that days were taken from is history: set it to what was used instead of deleting it.
        if ((float) $row['used_days'] > 0 || $row['closed_at'] !== null) {
            hr_flash('danger', 'This balance was already used (or its year is closed), so it is kept. Lower the total to the days used instead.');
        } else {
            hr_exec('DELETE FROM employee_leave_balance WHERE id = ? AND used_days = 0 AND closed_at IS NULL', [(int) $row['id']]);
            app_audit('leave.balance.delete', ['description' => 'Deleted ' . $row['name'] . "'s unused {$row['year']} " . $row['leave_name'] . ' balance',
                'details' => ['balance_id' => (int) $row['id'], 'year' => (int) $row['year']], 'target_user_id' => $row['user_id']]);
            hr_flash('success', 'Leave balance deleted.');
        }
    }
    hr_redirect(hr_self(['year' => hr_in('year'), 'employee' => hr_in('employee')]));
}

$year = (int) hr_get('year', (string) $thisYear);
$year = $year >= $thisYear - 3 && $year <= $thisYear + 1 ? $year : $thisYear;
[$scopeWhere, $scopeParams] = hr_scope_filter('leave.view', 'e');
$balances = hr_all("SELECT b.id AS balance_id, b.employee_id, b.year, b.total_days, b.used_days, (b.total_days - b.used_days) AS remaining_days,
                           b.carried_over, b.converted_days, b.closed_at, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, lt.leave_name
                      FROM employee_leave_balance b JOIN employees e ON e.employee_id = b.employee_id JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                      LEFT JOIN departments d ON d.department_id = e.department_id
                     WHERE b.year = ? AND $scopeWhere ORDER BY e.first_name, e.last_name, lt.leave_name", [$year, ...$scopeParams]);

$people = [];
foreach ($balances as $b) {
    $id = (string) $b['employee_id'];
    $people[$id] ??= ['name' => $b['name'], 'department' => $b['department_name'], 'rows' => [], 'total' => 0.0, 'used' => 0.0, 'over' => 0];
    $people[$id]['rows'][] = $b;
    $people[$id]['total'] += (float) $b['total_days'];
    $people[$id]['used'] += (float) $b['used_days'];
    $people[$id]['over'] += (float) $b['remaining_days'] < 0 ? 1 : 0;
}
$sumTotal = array_sum(array_column($people, 'total'));
$sumUsed = array_sum(array_column($people, 'used'));
$open = hr_get('employee');
$person = $people[$open] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head($person ? $person['name'] . ' · leave balances' : 'Staff leave balances'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<?php if ($person): ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self(['year' => $year])) ?>">← Staff balances</a></p>
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($person['name']) ?></span><small><?= hr_e($person['department'] ?? '') ?> · <?= $year ?> · <?= hr3_num($person['used']) ?> of <?= hr3_num($person['total']) ?> day(s) used</small></div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Leave type</th><th>Total days</th><th class="hr-num">Used</th><th class="hr-num">Remaining</th><th></th></tr></thead><tbody>
    <?php foreach ($person['rows'] as $b): $total = (float) $b['total_days'];
        $used = (float) $b['used_days'];
        $left = (float) $b['remaining_days']; ?>
      <tr>
        <td data-label="Leave type"><strong><?= hr_e($b['leave_name']) ?></strong>
          <?= (float) $b['carried_over'] > 0 ? '<br><small class="hr-muted">+' . hr3_num((float) $b['carried_over']) . ' carried over</small>' : '' ?>
          <?= $b['closed_at'] !== null ? ' ' . hr_badge('Closed') : '' ?></td>
        <td data-label="Total days">
          <?php if ($canManageBalance && $b['closed_at'] === null): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="update">
              <input type="hidden" name="balance_id" value="<?= (int) $b['balance_id'] ?>"><input type="hidden" name="year" value="<?= $year ?>"><input type="hidden" name="employee" value="<?= hr_e($open) ?>">
              <input class="hr-input" type="number" name="total_days" value="<?= hr_e(hr3_num($total)) ?>" min="<?= hr_e(hr3_num($used)) ?>" step="0.5" required style="width:96px" aria-label="Total days for <?= hr_e($b['leave_name']) ?>">
              <button class="ui-action ui-action-edit" type="submit">Save</button></form>
          <?php else: ?><?= hr3_num($total) ?><?php endif; ?></td>
        <td data-label="Used" class="hr-num"><?= hr3_num($used) ?></td>
        <td data-label="Remaining" class="hr-num"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : ($left < 2 ? 'hr-badge-warning' : 'hr-badge-success') ?>"><?= hr3_num($left) ?> day(s)</span></td>
        <td data-label="">
          <?php if ($canManageBalance && $used == 0 && $b['closed_at'] === null): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete">
              <input type="hidden" name="balance_id" value="<?= (int) $b['balance_id'] ?>"><input type="hidden" name="year" value="<?= $year ?>"><input type="hidden" name="employee" value="<?= hr_e($open) ?>">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete this leave balance?"
                data-ui-confirm-message="<?= hr_e($person['name'] . ' – ' . $b['leave_name'] . ' (' . $year . '). No days were used from it, so it can be removed.') ?>" data-ui-confirm-accept="Delete">Delete</button></form>
          <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <p class="hr-muted" style="margin:12px 0 0">Carried-over days are included in the total. A total can't go below the days already used, and a closed year can't change.</p>
  </section>

<?php else: ?>
  <div class="hr-grid hr-grid-4">
    <?= erp_stat('Employees', (string) count($people), "With a $year balance") ?>
    <?= erp_stat('Days entitled', hr3_num($sumTotal), 'Carried-over days included') ?>
    <?= erp_stat('Days used', hr3_num($sumUsed), ($sumTotal > 0 ? round($sumUsed / $sumTotal * 100) : 0) . '% of entitlement') ?>
    <?= erp_stat('Days remaining', hr3_num($sumTotal - $sumUsed), 'Still available to file') ?>
  </div>

  <section class="hr-card">
    <div class="hr-card-title">Staff leave balances
      <form method="get" class="hr-inline-form"><label class="hr-muted" for="balanceYear">Year</label>
        <select id="balanceYear" class="hr-input" name="year" onchange="this.form.submit()"><?= hr_options(range($thisYear + 1, $thisYear - 3), $year) ?></select></form></div>
    <div class="ui-table-scroll"><table class="ui-table" data-page-length="25"><thead><tr><th>Employee</th><th class="hr-num">Leave types</th><th class="hr-num">Entitled</th><th>Used</th><th class="hr-num">Remaining</th></tr></thead><tbody>
    <?php foreach ($people as $id => $p): $left = $p['total'] - $p['used'];
        $pct = $p['total'] > 0 ? min(100, round($p['used'] / $p['total'] * 100)) : 0; ?>
      <tr>
        <td data-label="Employee"><a class="hr-link" href="<?= hr_e(hr_self(['year' => $year, 'employee' => $id])) ?>"><strong><?= hr_e($p['name']) ?></strong></a>
          <?= $p['over'] ? ' <span class="hr-badge hr-badge-danger" title="Leave types where more days were used than given">' . $p['over'] . ' overdrawn</span>' : '' ?>
          <br><small class="hr-muted"><?= hr_e($p['department'] ?? '') ?></small></td>
        <td data-label="Leave types" class="hr-num"><?= count($p['rows']) ?></td>
        <td data-label="Entitled" class="hr-num" data-order="<?= $p['total'] ?>"><?= hr3_num($p['total']) ?></td>
        <td data-label="Used" data-order="<?= $p['used'] ?>"><?= hr3_num($p['used']) ?> <span class="hr-muted">of <?= hr3_num($p['total']) ?></span>
          <div class="hr-progress" style="margin-top:6px"><span style="width: <?= $pct ?>%"></span></div></td>
        <td data-label="Remaining" class="hr-num" data-order="<?= $left ?>"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : 'hr-badge-success' ?>"><?= hr3_num($left) ?> day(s)</span></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$people) {
        echo hr_empty(5, "No leave balances for $year.");
    } ?>
    </tbody></table></div>
    <?php if ($canManageBalance): ?><p style="margin:12px 0 0"><a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/leave/leaveBalance.php')) ?>">+ Give a leave balance</a></p><?php endif; ?>
  </section>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
