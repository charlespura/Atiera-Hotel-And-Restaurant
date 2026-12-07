<?php
/**
 * HR3 No shift (schedule.manage, department scope): employees with no schedule row (neither a
 * shift nor a rest day) on a day of the chosen dates. Managers see their department, HR all departments.
 * Read only: schedules are given in Roster (assignShift.php) or Auto-balance.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_stat()
require_once __DIR__ . '/../../config/heartbeat.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
updateModuleHeartbeat('Employee Management');

const NO_SHIFT_MAX_DAYS = 62;
$allDepartments = hr_scope('schedule.manage') === 'all';
$start = hr_date_in('start_date') ?? date('Y-m-d', strtotime('monday this week'));
$end = hr_date_in('end_date') ?? date('Y-m-d', strtotime('sunday this week'));
$error = '';
if ($end < $start) {
    $error = 'End date cannot be before start date.';
} elseif ((strtotime($end) - strtotime($start)) / 86400 + 1 > NO_SHIFT_MAX_DAYS) {
    $error = 'Choose at most ' . NO_SHIFT_MAX_DAYS . ' days.';
}
$department = $allDepartments ? hr_get('department_id') : '';
$employee = hr_get('employee_id');

[$scopeSql, $scopeParams] = hr_scope_filter('schedule.manage', 'e');
$where = [$scopeSql];
$params = $scopeParams;
if ($department !== '') {
    $where[] = 'e.department_id = ?';
    $params[] = $department;
}
if ($employee !== '') {
    $where[] = 'e.employee_id = ?';
    $params[] = $employee;
}

$people = [];
$byDate = [];
$dates = [];
if ($error === '') {
    for ($d = $start; $d <= $end; $d = date('Y-m-d', strtotime("$d +1 day"))) {
        $dates[] = $d;
    }
    $staff = hr_all("SELECT e.employee_id, e.first_name, e.last_name, e.employee_code, e.hire_date, d.name AS department_name, p.title AS position_title
                       FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
                      WHERE " . implode(' AND ', $where) . ' ORDER BY d.name, e.first_name, e.last_name', $params);
    $scheduled = [];
    if ($staff) {
        $ids = array_map('strval', array_column($staff, 'employee_id'));
        foreach (hr_all(
            'SELECT employee_id, work_date FROM employee_schedules WHERE work_date BETWEEN ? AND ? AND employee_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge([$start, $end], $ids)
        ) as $row) {
            $scheduled[$row['employee_id']][$row['work_date']] = true;
        }
    }
    foreach ($staff as $row) {
        $missing = array_values(array_filter($dates, static fn ($d) => empty($scheduled[$row['employee_id']][$d])));
        if (!$missing) {
            continue;
        }
        $row['missing'] = $missing;
        $people[] = $row;
        foreach ($missing as $d) {
            $byDate[$d][] = $row;
        }
    }
    ksort($byDate);
}
$departments = $allDepartments ? array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id') : [];
$departmentCount = count(array_unique(array_map(static fn ($p) => $p['department_name'] ?? 'Unassigned', $people)));
$missingDays = array_sum(array_map(static fn ($p) => count($p['missing']), $people));
$name = static fn (array $p): string => trim($p['first_name'] . ' ' . $p['last_name']);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('No shift'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<section class="hr-card">
  <div class="hr-card-title">Employees without a schedule <small><?= hr_e(hr_date($start)) ?> – <?= hr_e(hr_date($end)) ?></small></div>
  <form method="get" class="hr-filters">
    <label class="hr-field"><span>From</span><input type="date" name="start_date" value="<?= hr_e($start) ?>" required></label>
    <label class="hr-field"><span>To</span><input type="date" name="end_date" value="<?= hr_e($end) ?>" required></label>
    <?php if ($allDepartments): ?>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map($departments, $department, true, 'All departments') ?></select></label>
    <?php endif; ?>
    <label class="hr-field"><span>Employee</span><select name="employee_id"><?= str_replace('Select employee…', 'All employees', hr_employee_options('schedule.manage', $employee, false)) ?></select></label>
    <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Show</button><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">This week</a></div>
  </form>
  <?php if ($error !== ''): ?><div class="hr-alert hr-alert-danger"><?= hr_e($error) ?></div><?php endif; ?>
</section>

<?php if ($error === ''): ?>
<div class="hr-grid hr-grid-4">
  <?= erp_stat('Employees without a shift', (string) count($people)) ?>
  <?= erp_stat('Days missing', (string) $missingDays, 'Employee-days with no shift or rest day') ?>
  <?= erp_stat('Departments', (string) $departmentCount) ?>
  <?= erp_stat('Dates checked', (string) count($dates)) ?>
</div>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title">By employee <small><a class="hr-link" href="<?= hr_e(app_url('/shift/assignShift.php')) ?>">Assign shifts</a></small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Department</th><th>Position</th><th class="hr-num">Days</th><th>Dates without a schedule</th></tr></thead><tbody>
    <?php foreach ($people as $p): ?>
      <tr>
        <td data-label="Employee"><strong><?= hr_e($name($p)) ?></strong><?= $p['employee_code'] ? '<br><small class="hr-muted">' . hr_e($p['employee_code']) . '</small>' : '' ?></td>
        <td data-label="Department"><?= hr_e($p['department_name'] ?? 'Unassigned') ?></td>
        <td data-label="Position"><?= hr_e($p['position_title'] ?? '—') ?></td>
        <td data-label="Days" class="hr-num"><?= count($p['missing']) ?></td>
        <td data-label="Dates"><?= hr_e(implode(', ', array_map(static fn ($d) => date('M j', strtotime($d)), $p['missing']))) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$people) {
        echo hr_empty(5, 'Everyone has a shift or a rest day on these dates.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">By date</div>
    <div class="ui-table-scroll"><table class="ui-table" data-no-datatable><thead><tr><th>Date and who</th><th class="hr-num">Employees</th></tr></thead><tbody>
    <?php foreach ($byDate as $d => $list): ?>
      <tr>
        <td data-label="Date"><strong><?= hr_e(hr_date($d)) ?></strong> <small class="hr-muted"><?= date('l', strtotime($d)) ?></small>
          <br><small><?= hr_e(implode(', ', array_map($name, $list))) ?></small></td>
        <td data-label="Employees" class="hr-num"><?= count($list) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$byDate) {
        echo hr_empty(2, 'No missing days.');
    } ?>
    </tbody></table></div>
  </aside>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
