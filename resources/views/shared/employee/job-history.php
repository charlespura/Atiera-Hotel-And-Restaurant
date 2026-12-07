<?php
/**
 * shared/employee/job-history.php, drawn by app/Http/Controllers/Shared/Employee/JobHistoryController.php.
 *
 * Values from the controller: $canSensitive, $documents, $employee, $employeeId, $history.
 */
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
      <?php if ($canSensitive): ?><p><a class="hr-link" href="<?= hr_e(app_url('/shared/employee/government-ids.php?employee=' . rawurlencode($employeeId))) ?>">Government IDs and bank account →</a></p><?php endif; ?>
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
              ? '<a class="hr-link" target="_blank" rel="noopener" data-native-navigation href="' . hr_e(app_url('/hr1/applicants/file.php?employee_doc=' . rawurlencode($doc['doc_id']))) . '">' . hr_e($doc['doc_name']) . '</a>'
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
