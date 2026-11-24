<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
hr_require_any('compensation.manage', 'compensation.approve');

$canEdit = hr_can('compensation.approve') || hr_can('compensation.manage');

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canEdit) {
        hr_forbidden();
    }
    $action = hr_in('action');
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
        hr_flash('danger', 'That grade code already exists.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

$grades = hr_all(
    "SELECT g.*, (SELECT COUNT(*) FROM positions p WHERE p.grade = g.code) AS positions,
            (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)) AS employees,
            (SELECT COUNT(*) FROM employees e JOIN positions p ON p.position_id = e.position_id WHERE p.grade = g.code AND e.status IN (1,2)
                AND (e.salary_amount < g.min_salary OR e.salary_amount > g.max_salary)) AS outside
       FROM salary_grades g ORDER BY g.min_salary"
);
$positions = hr_all("SELECT p.position_id, p.title, p.grade, d.name AS department_name FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id ORDER BY p.title");
$editing = hr_get('edit') !== '' ? hr_one('SELECT * FROM salary_grades WHERE grade_id = ?', [hr_get('edit')]) : null;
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
      <div class="hr-card-title">Salary grades <small>Monthly ranges; employees outside their range are flagged</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Grade</th><th class="hr-num">Range</th><th>Positions</th><th>Employees</th><th></th></tr></thead><tbody>
      <?php foreach ($grades as $g): ?>
        <tr><td data-label="Grade"><strong><?= hr_e($g['code']) ?></strong> · <?= hr_e($g['name']) ?></td>
          <td data-label="Range" class="hr-num"><?= hr_money($g['min_salary']) ?> – <?= hr_money($g['max_salary']) ?></td>
          <td data-label="Positions"><?= (int) $g['positions'] ?></td>
          <td data-label="Employees"><?= (int) $g['employees'] ?><?= $g['outside'] ? ' · ' . hr_badge('Hold') . ' ' . (int) $g['outside'] . ' outside range' : '' ?></td>
          <td data-label=""><?php if ($canEdit): ?><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit" title="Edit" href="<?= hr_e(hr_self(['edit' => $g['grade_id']])) ?>"></a><?php endif; ?></td></tr>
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
  <?php if ($canEdit): ?>
  <aside class="hr-card">
    <div class="hr-card-title"><?= $editing ? 'Edit grade' : 'New grade' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="grade_id" value="<?= hr_e($editing['grade_id'] ?? '') ?>">
      <div class="hr-form-row"><label class="hr-field"><span>Code</span><input name="code" required maxlength="16" value="<?= hr_e($editing['code'] ?? '') ?>" placeholder="SG-5"></label>
        <label class="hr-field"><span>Name</span><input name="name" required maxlength="64" value="<?= hr_e($editing['name'] ?? '') ?>"></label></div>
      <div class="hr-form-row"><label class="hr-field"><span>Minimum</span><input type="number" step="0.01" name="min_salary" required value="<?= hr_e($editing['min_salary'] ?? '') ?>"></label>
        <label class="hr-field"><span>Maximum</span><input type="number" step="0.01" name="max_salary" required value="<?= hr_e($editing['max_salary'] ?? '') ?>"></label></div>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Save</button><?php if ($editing): ?><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Cancel</a><?php endif; ?></div>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
