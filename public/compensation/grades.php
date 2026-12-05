<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require_any('compensation.manage', 'compensation.approve');

$canEdit = hr_can('compensation.approve') || hr_can('compensation.manage');

$formError = '';
$formValues = [];
$formGradeId = '';
if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    $action = hr_in('action');
    if ($action === 'save') {
        $formGradeId = hr_in('grade_id');
        foreach (['code', 'name', 'min_salary', 'max_salary'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
    }
    try {
        if ($action === 'save') {
            $min = hr_num('min_salary');
            $max = hr_num('max_salary');
            if (hr_in('code') === '' || hr_in('name') === '' || $min <= 0 || $max < $min) {
                throw new RuntimeException('Enter a code, name and a valid salary range.');
            }
            if (hr_in('grade_id') !== '') {
                hr_exec('UPDATE salary_grades SET code = ?, name = ?, min_salary = ?, max_salary = ? WHERE grade_id = ?', [hr_in('code'), hr_in('name'), $min, $max, hr_in('grade_id')]);
            } else {
                hr_exec('INSERT INTO salary_grades (grade_id, code, name, min_salary, max_salary) VALUES (?, ?, ?, ?, ?)', [hr_uuid(), hr_in('code'), hr_in('name'), $min, $max]);
            }
            hr_flash('success', 'Salary grade saved.');
        }
        if ($action === 'assign') {
            hr_exec('UPDATE positions SET grade = ? WHERE position_id = ?', [hr_in('grade') ?: null, hr_in('position_id')]);
            hr_flash('success', 'Position grade updated.');
        }
    } catch (mysqli_sql_exception $error) {
        if ($action === 'save') $formError = 'That grade code already exists.';
        else hr_flash('danger', 'That grade code already exists.');
    } catch (RuntimeException $error) {
        if ($action === 'save') $formError = $error->getMessage();
        else hr_flash('danger', $error->getMessage());
    }
    if ($action !== 'save' || $formError === '') hr_redirect(hr_self());
}

$grades = hr_all(
    "SELECT g.*, (SELECT COUNT(*) FROM positions p WHERE p.grade = g.code) AS positions,
            (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)) AS employees,
            (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)
                AND (e.salary_amount < g.min_salary OR e.salary_amount > g.max_salary)) AS outside
       FROM salary_grades g ORDER BY g.min_salary"
);
$positions = hr_all("SELECT p.position_id, p.title, p.grade, d.name AS department_name FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title");
$editing = $formGradeId !== '' ? hr_one('SELECT * FROM salary_grades WHERE grade_id = ?', [$formGradeId]) : null;
$gradeForm = $formValues ?: ($editing ?? []);
$codes = array_column($grades, 'code');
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
        <?php if ($canEdit): ?><button class="ui-button ui-button-primary" type="button" id="addGradeButton">Add grade</button><?php endif; ?></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Grade</th><th class="hr-num">Range</th><th>Positions</th><th>Employees</th><th></th></tr></thead><tbody>
      <?php foreach ($grades as $g): ?>
        <tr><td data-label="Grade"><strong><?= hr_e($g['code']) ?></strong> · <?= hr_e($g['name']) ?></td>
          <td data-label="Range" class="hr-num"><?= hr_money($g['min_salary']) ?> – <?= hr_money($g['max_salary']) ?></td>
          <td data-label="Positions"><?= (int) $g['positions'] ?></td>
          <td data-label="Employees"><?= (int) $g['employees'] ?><?= $g['outside'] ? ' · ' . hr_badge('Hold') . ' ' . (int) $g['outside'] . ' outside range' : '' ?></td>
          <td data-label=""><?php if ($canEdit): ?><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($g['code']) ?>" title="Edit <?= hr_e($g['code']) ?>" data-edit-grade="<?= hr_e(json_encode($g, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button><?php endif; ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$grades) echo hr_empty(5, 'No salary grades yet.'); ?>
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
<div id="gradeModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="gradeModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="gradeModalTitle"><?= $formGradeId !== '' ? 'Edit grade: ' . hr_e(($gradeForm['code'] ?? '') . ' · ' . ($gradeForm['name'] ?? '')) : 'Add grade' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="grade_id" id="grade_id" value="<?= hr_e($formGradeId) ?>">
      <div class="hr-form-row"><label class="hr-field"><span>Code</span><input name="code" id="grade_code" required maxlength="16" value="<?= hr_e($gradeForm['code'] ?? '') ?>" placeholder="SG-5"></label>
        <label class="hr-field"><span>Name</span><input name="name" id="grade_name" required maxlength="64" value="<?= hr_e($gradeForm['name'] ?? '') ?>"></label></div>
      <div class="hr-form-row"><label class="hr-field"><span>Minimum</span><input type="number" step="0.01" name="min_salary" id="grade_min_salary" required value="<?= hr_e($gradeForm['min_salary'] ?? '') ?>"></label>
        <label class="hr-field"><span>Maximum</span><input type="number" step="0.01" name="max_salary" id="grade_max_salary" required value="<?= hr_e($gradeForm['max_salary'] ?? '') ?>"></label></div>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeGradeModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save</button></div>
    </form>
  </div>
</div>
<script>
function closeGradeModal() { document.getElementById('gradeModal').classList.add('hidden'); }
document.getElementById('addGradeButton').addEventListener('click', function () {
  const modal = document.getElementById('gradeModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('gradeModalTitle').textContent = 'Add grade';
  document.getElementById('grade_id').value = '';
  document.getElementById('grade_code').value = '';
  document.getElementById('grade_name').value = '';
  document.getElementById('grade_min_salary').value = '';
  document.getElementById('grade_max_salary').value = '';
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-grade]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editGrade);
    const modal = document.getElementById('gradeModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('gradeModalTitle').textContent = 'Edit grade: ' + record.code + ' · ' + record.name;
    document.getElementById('grade_id').value = record.grade_id;
    document.getElementById('grade_code').value = record.code;
    document.getElementById('grade_name').value = record.name;
    document.getElementById('grade_min_salary').value = record.min_salary;
    document.getElementById('grade_max_salary').value = record.max_salary;
    modal.classList.remove('hidden');
  });
});
</script>
<?php endif; ?>
</body>
</html>
