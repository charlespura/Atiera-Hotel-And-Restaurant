<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('competency.assess');

$me = hr_me();
$employeeId = hr_in('employee') ?: (string) $me['employee_id'];
$employee = hr_employee($employeeId);
if (!$employee) {
    hr_forbidden('Employee not found.');
}
hr_require('competency.assess', hr_target($employee));
$isSelf = $employeeId === $me['employee_id'];
$assessorType = $isSelf ? 'Self' : (hr_scope('competency.assess') === 'all' ? 'HR' : 'Manager');

if (hr_is_post()) {
    hr_csrf_check();
    $saved = 0;
    $rated = [];
    hr_tx(function () use ($employeeId, $assessorType, $me, &$saved, &$rated) {
        foreach ((array) ($_POST['level'] ?? []) as $competencyId => $level) {
            $level = (int) $level;
            if ($level >= 1 && $level <= 5 && hr_val('SELECT 1 FROM competencies WHERE competency_id = ?', [(string) $competencyId])) {
                hr_exec(
                    'INSERT INTO competency_assessments (assessment_id, employee_id, competency_id, level, assessor_type, assessed_by, notes) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [hr_uuid(), $employeeId, (string) $competencyId, $level, $assessorType, $me['employee_id'], mb_substr(hr_in('notes'), 0, 500) ?: null]
                );
                $rated[(string) $competencyId] = $level;
                $saved++;
            }
        }
    });
    if ($saved) {
        $ratings = $saved === 1 ? '1 competency' : "$saved competencies";
        if ($isSelf) {
            // The department head adds the official rating.
            hr_notify_permission(
                'competency.assess',
                $employee['department_id'],
                'competency_assessments',
                $employeeId,
                'Self-assessment submitted',
                $employee['full_name'] . " rated themselves on $ratings. Add your rating to complete the assessment.",
                ['scope' => 'department']
            );
        } elseif ($employee['user_id']) {
            // The employee hears the result, and which ratings are below what their position needs.
            $below = [];
            $required = 0; // rated competencies that this position requires
            foreach (hr_all('SELECT c.competency_id, c.name, pc.required_level FROM competencies c
                               JOIN position_competencies pc ON pc.competency_id = c.competency_id AND pc.position_id = ?', [(string) $employee['position_id']]) as $row) {
                if (isset($rated[$row['competency_id']])) {
                    $required++;
                    if ($rated[$row['competency_id']] < (int) $row['required_level']) {
                        $below[] = $row['name'];
                    }
                }
            }
            hr_notify(
                'employee',
                $employee['user_id'],
                $employee['department_id'],
                'competency_assessments',
                $employeeId,
                'Your competencies were rated',
                ($assessorType === 'HR' ? 'HR' : 'Your manager') . " rated $ratings."
                . ($below ? ' Below what your position needs: ' . implode(', ', array_slice($below, 0, 4)) . (count($below) > 4 ? ' and ' . (count($below) - 4) . ' more' : '') . '. Ask about training in HR2 Learning.' : ($required ? ' All meet what your position needs.' : ''))
            );
        }
    }
    hr_flash($saved ? 'success' : 'warning', $saved ? "$saved rating(s) saved as a $assessorType assessment." : 'Choose at least one rating.');
    hr_redirect(hr_self(['employee' => $employeeId]));
}

/** Latest rating per competency and assessor type. */
$latest = [];
foreach (hr_all('SELECT competency_id, assessor_type, level, assessed_at FROM competency_assessments WHERE employee_id = ? ORDER BY assessed_at', [$employeeId]) as $row) {
    $latest[$row['competency_id']][$row['assessor_type'] === 'Self' ? 'self' : 'official'] = $row;
}
$rows = hr_all(
    "SELECT c.competency_id, c.name, c.category, pc.required_level FROM competencies c
       LEFT JOIN position_competencies pc ON pc.competency_id = c.competency_id AND pc.position_id = ?
       LEFT JOIN hr_configurable_types t ON t.group_key = 'competency_category' AND t.name = c.category
      ORDER BY pc.required_level IS NULL, COALESCE(t.sort_order, 9999), c.category, c.name",
    [(string) $employee['position_id']]
);

// Gap report for managers/HR: employees whose latest official (or self) rating is below the position requirement.
$gapReport = [];
if (hr_scope_at_least('competency.assess', 'department')) {
    [$where, $params] = hr_scope_filter('competency.assess');
    $gapReport = hr_all(
        "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position_title,
                COUNT(pc.competency_id) AS required,
                SUM(COALESCE((SELECT ca.level FROM competency_assessments ca WHERE ca.employee_id = e.employee_id AND ca.competency_id = pc.competency_id
                              ORDER BY ca.assessor_type = 'Self', ca.assessed_at DESC LIMIT 1), 0) < pc.required_level) AS gaps
           FROM employees e JOIN position_competencies pc ON pc.position_id = e.position_id
           LEFT JOIN positions p ON p.position_id = e.position_id
          WHERE $where AND e.status IN (1, 2)
          GROUP BY e.employee_id HAVING gaps > 0 ORDER BY gaps DESC, name",
        $params
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Competency assessments'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Competencies', 'competency'); ?>

<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> <small><?= hr_e($employee['position_title'] ?? 'No position') ?> · <?= hr_e($employee['department_name']) ?></small></span>
      <?php if (hr_scope('competency.assess') !== 'own'): ?>
        <form method="get" class="hr-inline-form"><select class="hr-input" name="employee" onchange="this.form.submit()"><?= hr_employee_options('competency.assess', $employeeId) ?></select></form>
      <?php endif; ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Competency</th><th>Required</th><th>Self</th><th>Manager / HR</th><th>Gap</th><th>Your rating (<?= $assessorType ?>)</th></tr></thead><tbody>
      <?php foreach ($rows as $row): $self = $latest[$row['competency_id']]['self'] ?? null;
          $official = $latest[$row['competency_id']]['official'] ?? null;
          $current = $official['level'] ?? $self['level'] ?? null;
          $gap = $row['required_level'] && $current !== null ? (int) $row['required_level'] - (int) $current : null; ?>
        <tr>
          <td data-label="Competency"><?= hr_e($row['name']) ?> <small class="hr-muted"><?= hr_e($row['category']) ?></small></td>
          <td data-label="Required"><?= $row['required_level'] ? (int) $row['required_level'] : '—' ?></td>
          <td data-label="Self"><?= $self ? (int) $self['level'] : '—' ?></td>
          <td data-label="Manager/HR"><?= $official ? (int) $official['level'] : '—' ?></td>
          <td data-label="Gap"><?= $gap === null ? ($row['required_level'] ? hr_badge('Pending') : '—') : ($gap > 0 ? hr_badge('Reject') . " -$gap" : hr_badge('Done')) ?></td>
          <td data-label="Your rating"><select class="hr-input" name="level[<?= hr_e($row['competency_id']) ?>]"><?= hr_options_map(['' => '—', 1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']) ?></select></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
      <label class="hr-field"><span>Notes</span><input name="notes" maxlength="500" placeholder="Evidence or examples (optional)"></label>
      <button class="ui-button ui-button-primary" type="submit">Save ratings</button>
      <p class="hr-muted">Gaps use the latest manager/HR rating, or the self-rating if no one else has rated yet. Close gaps with <a class="hr-link" href="<?= hr_e(app_url('/learning/courses.php')) ?>">courses</a> and <a class="hr-link" href="<?= hr_e(app_url('/training/sessions.php')) ?>">training sessions</a>.</p>
    </form>
  </section>

  <?php if ($gapReport || hr_scope_at_least('competency.assess', 'department')): ?>
  <aside class="hr-card">
    <div class="hr-card-title">Gap report <small><?= hr_scope('competency.assess') === 'all' ? 'all departments' : 'your department' ?></small></div>
    <?php foreach ($gapReport as $row): ?>
      <a class="hr-tile" href="<?= hr_e(hr_self(['employee' => $row['employee_id']])) ?>"><strong><?= hr_e($row['name']) ?></strong>
        <span><?= hr_e($row['position_title']) ?> · <?= (int) $row['gaps'] ?> of <?= (int) $row['required'] ?> required competencies below level</span></a>
    <?php endforeach; ?>
    <?php if (!$gapReport): ?><p class="hr-muted">No gaps found. Set required levels in the library, then rate employees.</p><?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
