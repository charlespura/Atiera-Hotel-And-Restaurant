<?php
/**
 * HR3 Leave balances: everyone sees their own balance for the year. Balances are given by HR
 * (leave.balance.manage), one per employee, leave type and YEAR (app/Support/hr3/leave.php).
 *   leave.balance.manage (department or all): give or change an employee's balance. Never below the days already
 *                         used, never in a closed year, never for a leave type of the other gender.
 *   leave.balance.manage (all): start the next leave year (yearly credits) and close a leave year (carry-over up to
 *                         each type's limit, unused Service Incentive Leave converted to cash in the next payroll).
 * Each employee's balances are listed and changed in Staff balances (employeeLeaveBalance.php).
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/leave.php';
hr_require_any('leave.view', 'leave.request', 'leave.balance.manage');

$me = hr_me();
$balanceScope = hr_scope('leave.balance.manage');
$canManageBalance = in_array($balanceScope, ['department', 'all'], true);
$thisYear = (int) date('Y');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    // Start next leave year (credits) / close a leave year (carry-over and SIL cash conversion): HR for all departments.
    if (in_array($action, ['start_year', 'close_year'], true)) {
        $year = (int) hr_in('year');
        if ($balanceScope !== 'all') {
            hr_flash('danger', 'Only HR (leave balances for all departments) can start or close a leave year.');
        } elseif ($year < 2020 || $year > $thisYear + 1) {
            hr_flash('danger', 'Choose a valid year.');
        } else {
            try {
                if ($action === 'start_year') {
                    $made = hr3_leave_year_start($year);
                    hr_flash('success', "Leave year $year started: $made new balance(s) with the yearly credits.");
                } else {
                    $closed = hr3_leave_year_close($year);
                    hr_flash('success', "Leave year $year closed: {$closed['closed']} balance(s), " . hr3_num($closed['carried']) . ' day(s) carried over to ' . ($year + 1)
                        . ', ' . hr3_num($closed['converted']) . ' unused SIL day(s) to be paid in cash in the next payroll.');
                }
            } catch (Throwable $error) {
                hr_flash('danger', $error->getMessage());
            }
        }
    }

    if ($action === 'assign') {
        $target = hr3_person(hr_in('employee_id'));
        $year = (int) hr_in('year', (string) $thisYear);
        $total = round(max(0, hr_num('total_days')), 2);
        $typeIds = array_values(array_filter(array_map('intval', (array) ($_POST['leave_type_id'] ?? []))));
        if (!$canManageBalance) {
            hr_flash('danger', 'Only HR can give leave balances.');
        } elseif (!$target || !hr_can('leave.balance.manage', $target)) {
            hr_flash('danger', 'Choose an employee you manage balances for.');
        } elseif ($year < $thisYear - 1 || $year > $thisYear + 1) {
            hr_flash('danger', 'Balances can be given for last year, this year or next year.');
        } elseif (!$typeIds) {
            hr_flash('danger', 'Please select at least one leave type before assigning.');
        } else {
            $processed = [];
            $skipped = [];
            foreach ($typeIds as $typeId) {
                $type = hr_one('SELECT leave_type_id, leave_name, gender FROM leave_types WHERE leave_type_id = ?', [$typeId]);
                if (!$type) {
                    $skipped[] = "ID $typeId (unknown)";
                    continue;
                }
                // A leave type for one gender only: never given to an employee of the other (or an unspecified) gender.
                if ($type['gender'] !== 'Both' && strcasecmp(trim((string) $type['gender']), trim((string) ($target['gender'] ?? ''))) !== 0) {
                    $skipped[] = $type['leave_name'];
                    continue;
                }
                $existing = hr_one('SELECT * FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$target['employee_id'], $typeId, $year]);
                if ($existing) {
                    if ($existing['closed_at'] !== null || $total < (float) $existing['used_days']) {
                        $skipped[] = $type['leave_name'] . ($existing['closed_at'] !== null ? ' (year closed)' : ' (below the ' . hr3_num((float) $existing['used_days']) . ' day(s) already used)');
                        continue;
                    }
                    hr_exec('UPDATE employee_leave_balance SET total_days = ? WHERE employee_id = ? AND leave_type_id = ? AND year = ?', [$total, $target['employee_id'], $typeId, $year]);
                    hr3_notify_leave_balance($target['employee_id'], $typeId, $existing['total_days'], $total); // bell only
                } else {
                    hr_exec('INSERT INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days) VALUES (?, ?, ?, ?, 0)', [$target['employee_id'], $typeId, $year, $total]);
                    hr3_notify_leave_balance($target['employee_id'], $typeId, null, $total); // bell only
                }
                $processed[] = $type['leave_name'];
            }
            if ($processed) {
                app_audit('leave.balance.assign', ['description' => 'Gave ' . $target['name'] . ' ' . hr3_num($total) . " day(s) of $year " . implode(', ', $processed),
                    'details' => ['employee_id' => $target['employee_id'], 'year' => $year, 'total_days' => $total, 'leave_types' => $processed], 'target_user_id' => $target['user_id'] ?? null]);
            }
            $message = ($processed ? 'Leave balances updated for ' . count($processed) . ' leave type(s).' : 'No leave types could be assigned.')
                . ($skipped ? ' Skipped (gender, closed year, days already used or unknown type): ' . implode(', ', $skipped) . '.' : '');
            hr_flash($processed ? 'success' : 'danger', $message);
        }
    }
    hr_redirect(hr_self());
}

$year = (int) hr_get('year', (string) $thisYear);
$year = $year >= 2020 && $year <= $thisYear + 1 ? $year : $thisYear;
$balances = hr_all('SELECT b.*, lt.leave_name, (b.total_days - b.used_days) AS remaining_days,
                           (SELECT COALESCE(SUM(lr.total_days), 0) FROM leave_requests lr WHERE lr.employee_id = b.employee_id AND lr.leave_type_id = b.leave_type_id
                                   AND lr.status = \'Pending\' AND COALESCE(lr.balance_year, YEAR(lr.start_date)) = b.year) AS pending_days
                      FROM employee_leave_balance b JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                     WHERE b.year = ? AND b.employee_id = ? ORDER BY lt.leave_name', [$year, (string) ($me['employee_id'] ?? '')]);
$leaveTypes = $canManageBalance ? hr_all('SELECT leave_type_id, leave_name, gender FROM leave_types ORDER BY leave_name') : [];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave balance'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">My leave balance
        <form method="get" class="hr-inline-form"><label class="hr-muted" for="balanceYear">Year</label>
          <select id="balanceYear" class="hr-input" name="year" onchange="this.form.submit()"><?= hr_options(range($thisYear + 1, $thisYear - 3), $year) ?></select></form></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Leave type</th><th class="hr-num">Total days</th><th class="hr-num">Used</th><th class="hr-num">Pending</th><th class="hr-num">Remaining</th></tr></thead><tbody>
      <?php foreach ($balances as $b): $left = (float) $b['remaining_days']; ?>
        <tr>
          <td data-label="Leave type"><strong><?= hr_e($b['leave_name']) ?></strong>
            <?= (float) $b['carried_over'] > 0 ? '<br><small class="hr-muted">+' . hr3_num((float) $b['carried_over']) . ' carried over</small>' : '' ?>
            <?= $b['closed_at'] !== null ? ' ' . hr_badge('Closed') : '' ?></td>
          <td data-label="Total days" class="hr-num"><?= hr3_num((float) $b['total_days']) ?></td>
          <td data-label="Used" class="hr-num"><?= hr3_num((float) $b['used_days']) ?></td>
          <td data-label="Pending" class="hr-num"><?= hr3_num((float) $b['pending_days']) ?></td>
          <td data-label="Remaining" class="hr-num"><span class="hr-badge <?= $left <= 0 ? 'hr-badge-danger' : 'hr-badge-success' ?>"><?= hr3_num($left) ?> day(s)</span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$balances) {
          echo hr_empty(5, "No leave balances assigned for $year yet.");
      } ?>
      </tbody></table></div>
      <p class="hr-muted" style="margin:12px 0 0">Days waiting for approval are reserved: you can file only what is left after them.</p>
    </section>

    <?php if ($balanceScope === 'all'): ?>
    <section class="hr-card">
      <div class="hr-card-title">Leave year</div>
      <p class="hr-muted" style="margin-top:0">Start the next year in December so leave for January can be filed (each employee gets the yearly credit of each leave type).
        Close a year from January 1: unused days carry over up to each type's limit, and unused Service Incentive Leave is paid in cash in the next payroll.</p>
      <div class="hr-actions">
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="start_year"><input type="hidden" name="year" value="<?= $thisYear + 1 ?>">
          <button class="ui-button ui-button-primary" type="submit" data-ui-confirm="Start leave year <?= $thisYear + 1 ?>?" data-ui-confirm-message="Every employee gets the <?= $thisYear + 1 ?> leave credits." data-ui-confirm-accept="Start leave year">Start leave year <?= $thisYear + 1 ?></button></form>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="close_year"><input type="hidden" name="year" value="<?= $thisYear - 1 ?>">
          <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Close leave year <?= $thisYear - 1 ?>?" data-ui-confirm-message="Carry-over and SIL conversion cannot be undone." data-ui-confirm-accept="Close leave year">Close leave year <?= $thisYear - 1 ?></button></form>
      </div>
    </section>
    <?php endif; ?>
  </div>

  <?php if ($canManageBalance): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Give a leave balance <small><?php if (hr_scope('leave.balance.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/leave/leaveType.php')) ?>">Manage types</a> · <?php endif; ?><?php if (hr_scope_at_least('leave.view', 'department')): ?><a class="hr-link" href="<?= hr_e(app_url('/leave/employeeLeaveBalance.php')) ?>">Staff balances</a><?php endif; ?></small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign">
      <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options('leave.balance.manage') ?></select></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Year</span><select name="year"><?= hr_options([$thisYear, $thisYear + 1, $thisYear - 1], $thisYear) ?></select></label>
        <label class="hr-field"><span>Total days</span><input type="number" name="total_days" min="0" step="0.5" required></label>
      </div>
      <div class="hr-actions" style="gap:16px">
        <?php foreach ($leaveTypes as $t): ?>
          <label class="hr-check"><input type="checkbox" name="leave_type_id[]" value="<?= (int) $t['leave_type_id'] ?>">
            <span><?= hr_e($t['leave_name']) ?><?= $t['gender'] !== 'Both' ? ' <small class="hr-muted">(' . hr_e(strtolower($t['gender'])) . ')</small>' : '' ?></span></label>
        <?php endforeach; ?>
      </div>
      <p class="hr-muted" style="margin:0">An existing balance of that year is changed to the new total. It can't go below the days already used, a closed year can't change,
        and a leave type for one gender is skipped for the other.</p>
      <button class="ui-button ui-button-primary" type="submit">Save balance</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
