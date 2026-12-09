<?php
/**
 * hr4/compensation/grades.php, drawn by app/Http/Controllers/Hr4/Compensation/GradesController.php.
 *
 * Values from the controller: $canEdit, $codes, $formError, $formGradeId, $gradeForm, $gradeValues, $grades, $positions.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Salary grades'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Compensation', 'compensation'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Salary grades <small>Monthly ranges; employees outside their range are flagged</small></div>
        <?php if ($canEdit): ?><button class="ui-button ui-button-primary" type="button" id="addGradeButton"<?= hr_edit_attrs('gradeModal', 'Add grade', $gradeValues([])) ?>>Add grade</button><?php endif; ?></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Grade</th><th class="hr-num">Range</th><th>Positions</th><th>Employees</th><th></th></tr></thead><tbody>
      <?php foreach ($grades as $g): ?>
        <tr><td data-label="Grade"><strong><?= hr_e($g['code']) ?></strong> · <?= hr_e($g['name']) ?></td>
          <td data-label="Range" class="hr-num"><?= hr_money($g['min_salary']) ?> – <?= hr_money($g['max_salary']) ?></td>
          <td data-label="Positions"><?= (int) $g['positions'] ?></td>
          <td data-label="Employees"><?= (int) $g['employees'] ?><?= $g['outside'] ? ' · ' . hr_badge('Hold') . ' ' . (int) $g['outside'] . ' outside range' : '' ?></td>
          <td data-label=""><?php if ($canEdit): ?><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($g['code']) ?>" title="Edit <?= hr_e($g['code']) ?>"<?= hr_edit_attrs('gradeModal', 'Edit grade: ' . $g['code'] . ' · ' . $g['name'], $gradeValues($g)) ?>></button><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$grades) {
          echo hr_empty(5, 'No salary grades yet.');
      } ?>
      </tbody></table></div>
    </section>
    <section class="hr-card">
      <div class="hr-card-title">Position grades</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Position</th><th>Grade</th></tr></thead><tbody>
      <?php foreach ($positions as $p): ?>
        <tr><td><?= hr_e($p['title']) ?> <small class="hr-muted"><?= hr_e($p['department_name']) ?></small></td>
          <td><?php if ($canEdit): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="position_id" value="<?= hr_e($p['position_id']) ?>">
              <select class="hr-input" name="grade" onchange="this.form.submit()"><?= hr_options($codes, $p['grade'], true, '—') ?></select></form><?php else: ?><?= hr_e($p['grade'] ?: '—') ?><?php endif; ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
  </div>
</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canEdit): ?>
<?php hr_edit_modal_open('gradeModal', $formGradeId !== '' ? 'Edit grade: ' . ($gradeForm['code'] ?? '') . ' · ' . ($gradeForm['name'] ?? '') : 'Add grade', $formError !== '', $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="grade_id" id="grade_id" value="<?= hr_e($formGradeId) ?>">
  <div class="hr-form-row"><label class="hr-field"><span>Code</span><input name="code" id="grade_code" required maxlength="16" value="<?= hr_e($gradeForm['code'] ?? '') ?>" placeholder="SG-5"></label>
    <label class="hr-field"><span>Name</span><input name="name" id="grade_name" required maxlength="64" value="<?= hr_e($gradeForm['name'] ?? '') ?>"></label></div>
  <div class="hr-form-row"><label class="hr-field"><span>Minimum</span><input type="number" step="0.01" name="min_salary" id="grade_min_salary" required value="<?= hr_e($gradeForm['min_salary'] ?? '') ?>"></label>
    <label class="hr-field"><span>Maximum</span><input type="number" step="0.01" name="max_salary" id="grade_max_salary" required value="<?= hr_e($gradeForm['max_salary'] ?? '') ?>"></label></div>
  <?= hr_edit_modal_footer(hr_self(), 'Save') ?>
</form>
<?php hr_edit_modal_close(); ?>
<?php endif; ?>
</body>
</html>
