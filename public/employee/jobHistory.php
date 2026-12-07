<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('employee.view');

$me = hr_me();
$employeeId = hr_in('employee') ?: (hr_scope('employee.view') === 'own' ? (string) $me['employee_id'] : '');
$employee = $employeeId !== '' ? hr_employee($employeeId) : null;
if ($employee) {
    hr_require('employee.view', hr_target($employee));
}

if (hr_is_post() && $employee) {
    hr_csrf_check();
    hr_require('employee.status.change', hr_target($employee));
    $type = hr_in('change_type');
    $departmentId = hr_in('department_id') ?: $employee['department_id'];
    $positionId = hr_in('position_id') ?: $employee['position_id'];
    $salary = hr_in('salary') !== '' ? hr_num('salary') : (float) $employee['salary_amount'];
    $effective = hr_date_in('effective_date') ?? date('Y-m-d');
    if (!in_array($type, ['Transfer', 'Promotion', 'Demotion'], true)) {
        hr_flash('danger', 'Choose the type of change.');
    } elseif ($departmentId === $employee['department_id'] && $positionId === $employee['position_id'] && abs($salary - (float) $employee['salary_amount']) < 0.01) {
        hr_flash('warning', 'Nothing changed.');
    } else {
        hr_tx(function () use ($employee, $type, $departmentId, $positionId, $salary, $effective, $me) {
            // Updating the master record is what moves the employee to the new manager's HR3 view.
            hr_exec('UPDATE employees SET department_id = ?, position_id = ?, salary_amount = ? WHERE employee_id = ?', [$departmentId, $positionId, $salary, $employee['employee_id']]);
            hr_exec(
                'INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, to_department_id, from_position_id, to_position_id, from_salary, to_salary, effective_date, remarks, changed_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [hr_uuid(), $employee['employee_id'], $type, $employee['department_id'], $departmentId, $employee['position_id'], $positionId,
                 $employee['salary_amount'], $salary, $effective, hr_in('remarks') ?: null, $me['user_id']]
            );
        });
        hr_audit('hr4.employee.' . strtolower($type), ['employee_id' => $employee['employee_id'], 'to_department_id' => $departmentId, 'to_position_id' => $positionId, 'to_salary' => $salary], $employee['user_id']);
        if ($employee['user_id']) {
            hr_notify('employee', $employee['user_id'], null, 'employee_job_history', $employee['employee_id'], "Your $type was recorded", 'Effective ' . hr_date($effective) . '.');
        }
        if ($departmentId !== $employee['department_id']) {
            // The new department's head (people who see that department's staff list, not company-wide HR).
            hr_notify_permission(
                'employee.view',
                $departmentId,
                'employees',
                $employee['employee_id'],
                'New team member',
                $employee['full_name'] . ' transferred to your department, effective ' . hr_date($effective) . '.',
                ['scope' => 'department']
            );
        }
        hr_flash('success', "$type saved. HR3 schedules, leave approvals and timesheets now follow the new department.");
    }
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$history = $employee ? hr_all(
    "SELECT h.*, fd.name AS from_dept, td.name AS to_dept, fp.title AS from_pos, tp.title AS to_pos, u.username
       FROM employee_job_history h
       LEFT JOIN departments fd ON fd.department_id = h.from_department_id LEFT JOIN departments td ON td.department_id = h.to_department_id
       LEFT JOIN positions fp ON fp.position_id = h.from_position_id LEFT JOIN positions tp ON tp.position_id = h.to_position_id
       LEFT JOIN users u ON u.user_id = h.changed_by
      WHERE h.employee_id = ? ORDER BY h.effective_date DESC, h.created_at DESC",
    [$employeeId]
) : [];
$documents = $employee ? hr_all('SELECT * FROM employee_documents WHERE employee_id = ? ORDER BY uploaded_at DESC', [$employeeId]) : [];
$canSensitive = $employee && hr_can('employee.sensitive.view', hr_target($employee));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('201 file and job history'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Employee', hr_scope('employee.view') === 'own' ? 'ess' : 'employee'); ?>

<section class="hr-card">
  <form method="get" class="hr-filters"><label class="hr-field" style="min-width:320px"><span>Employee</span>
    <select name="employee" onchange="this.form.submit()"><?= hr_employee_options('employee.view', $employeeId, false) ?></select></label><noscript><button class="ui-button ui-button-secondary">Open</button></noscript></form>
</section>

<?php if ($employee): ?>
<div class="hr-split">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><?= hr_e($employee['full_name']) ?> <?= hr_badge($employee['status_name']) ?></div>
      <dl class="hr-kv">
        <dt>Employee code</dt><dd><?= hr_e($employee['employee_code']) ?></dd>
        <dt>Position</dt><dd><?= hr_e($employee['position_title'] ?? '—') ?><?= $employee['position_grade'] ? ' · grade ' . hr_e($employee['position_grade']) : '' ?></dd>
        <dt>Department</dt><dd><?= hr_e($employee['department_name'] ?? '—') ?></dd>
        <dt>Employment</dt><dd><?= hr_e($employee['contract_name'] ?? '—') ?> · hired <?= hr_date($employee['hire_date']) ?><?= $employee['end_date'] ? ' · ended ' . hr_date($employee['end_date']) : '' ?></dd>
        <?php if ($canSensitive): ?><dt>Monthly salary</dt><dd><?= hr_money($employee['salary_amount']) ?></dd><?php endif; ?>
        <dt>Contact</dt><dd><?= hr_e($employee['personal_email'] ?: '—') ?> · <?= hr_e($employee['phone'] ?: '—') ?></dd>
        <dt>Staff login</dt><dd><?= $employee['user_id'] ? hr_e($employee['user_email']) . ' · ' . ($employee['user_active'] ? hr_badge('Active') : hr_badge('Terminated')) : 'No account linked' ?></dd>
      </dl>
      <?php if ($canSensitive): ?><p><a class="hr-link" href="<?= hr_e(app_url('/employee/governmentIds.php?employee=' . rawurlencode($employeeId))) ?>">Government IDs and bank account →</a></p><?php endif; ?>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Job history</div>
      <ol class="hr-timeline">
        <?php foreach ($history as $h): ?>
          <li><strong><?= hr_e($h['change_type']) ?></strong> · <?= hr_date($h['effective_date']) ?>
            <?php if ($h['from_pos'] !== $h['to_pos'] || $h['from_dept'] !== $h['to_dept']): ?><br><?= hr_e(trim(($h['from_pos'] ?? '') . ' · ' . ($h['from_dept'] ?? ''), ' ·') ?: 'New') ?> → <?= hr_e(trim(($h['to_pos'] ?? '') . ' · ' . ($h['to_dept'] ?? ''), ' ·') ?: '—') ?><?php endif; ?>
            <?php if ($canSensitive && $h['to_salary'] !== null && $h['from_salary'] !== $h['to_salary']): ?><br>Salary <?= $h['from_salary'] !== null ? hr_money($h['from_salary']) . ' → ' : '' ?><?= hr_money($h['to_salary']) ?><?php endif; ?>
            <?php if ($h['remarks']): ?><br><span class="hr-muted"><?= hr_e($h['remarks']) ?></span><?php endif; ?>
            <time><?= hr_e($h['username'] ?? 'system') ?> · <?= hr_datetime($h['created_at']) ?></time></li>
        <?php endforeach; ?>
        <?php if (!$history): ?><li class="hr-muted">No history recorded yet.</li><?php endif; ?>
      </ol>
    </section>

    <?php if ($canSensitive): ?>
    <section class="hr-card">
      <div class="hr-card-title">201 file documents</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Document</th><th>Type</th><th>Added</th></tr></thead><tbody>
      <?php foreach ($documents as $doc): ?>
        <tr><td><?= str_starts_with((string) $doc['file_reference'], 'private:')
              ? '<a class="hr-link" target="_blank" rel="noopener" data-native-navigation href="' . hr_e(app_url('/applicants/file.php?employee_doc=' . rawurlencode($doc['doc_id']))) . '">' . hr_e($doc['doc_name']) . '</a>'
              : hr_e($doc['doc_name']) ?></td><td><?= hr_e($doc['doc_type']) ?></td><td><?= hr_date($doc['uploaded_at']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$documents) {
          echo hr_empty(3, 'No documents.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('employee.status.change', hr_target($employee)) && (int) $employee['status'] !== 4): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Transfer or promote</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
      <label class="hr-field"><span>Change</span><select name="change_type" required><?= hr_options(['Transfer', 'Promotion', 'Demotion'], null, true) ?></select></label>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_department_options($employee['department_id'], false) ?></select></label>
      <label class="hr-field"><span>Position</span><select name="position_id"><?= hr_position_options($employee['position_id'], false) ?></select></label>
      <label class="hr-field"><span>New monthly salary</span><input type="number" step="0.01" min="0" name="salary" placeholder="<?= hr_e($employee['salary_amount']) ?> (unchanged)"></label>
      <label class="hr-field"><span>Effective date</span><input type="date" name="effective_date" value="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Remarks</span><input name="remarks" maxlength="500"></label>
      <button class="ui-button ui-button-primary" type="submit">Save change</button>
      <p class="hr-muted">For salary-only changes use Compensation → Salary adjustments (needs approval).</p>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
