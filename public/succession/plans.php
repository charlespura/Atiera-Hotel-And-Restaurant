<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('succession.plan.view');

$canManage = hr_can('succession.plan.manage');

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('succession.plan.manage');
    $action = hr_in('action');
    $planId = hr_in('plan_id');
    try {
        if ($action === 'create') {
            if (hr_in('position_id') === '') {
                throw new RuntimeException('Choose the key position.');
            }
            hr_exec(
                'INSERT INTO succession_plans (plan_id, position_id, incumbent_employee_id, risk, notes) VALUES (?, ?, ?, ?, ?)',
                [hr_uuid(), hr_in('position_id'), hr_in('incumbent') ?: null, in_array(hr_in('risk'), ['Low', 'Medium', 'High'], true) ? hr_in('risk') : 'Medium', hr_in('notes') ?: null]
            );
            hr_flash('success', 'Succession plan created.');
        }
        if ($action === 'add_candidate') {
            if (hr_in('employee_id') === '') {
                throw new RuntimeException('Choose a candidate.');
            }
            $readiness = in_array(hr_in('readiness'), ['Ready now', '1-2 years', '3+ years'], true) ? hr_in('readiness') : '1-2 years';
            hr_exec(
                'INSERT INTO succession_candidates (plan_id, employee_id, readiness, development_plan) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE readiness = VALUES(readiness), development_plan = VALUES(development_plan)',
                [$planId, hr_in('employee_id'), $readiness, hr_in('development_plan') ?: null]
            );
            // Succession plans are confidential: the candidate is not told. The head of the department that owns the
            // key position is (department-scope succession.plan.view: the same people who can open this plan).
            $candidate = hr_one("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name, p.title AS position_title,
                                        COALESCE(p.department_id, inc.department_id) AS plan_department_id
                                   FROM employees e JOIN succession_plans sp ON sp.plan_id = ? JOIN positions p ON p.position_id = sp.position_id
                                   LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id
                                  WHERE e.employee_id = ?", [$planId, hr_in('employee_id')]);
            if ($candidate) {
                hr_notify_permission(
                    'succession.plan.view',
                    $candidate['plan_department_id'],
                    'succession_plans',
                    $planId,
                    'Successor named',
                    $candidate['name'] . ' is a successor for ' . $candidate['position_title'] . " (readiness: $readiness). See the development plan in HR2 Succession.",
                    ['scope' => 'department', 'alerts' => false, 'action' => false]
                );
            }
            hr_flash('success', 'Candidate saved.');
        }
        if ($action === 'remove_candidate') {
            hr_exec('DELETE FROM succession_candidates WHERE plan_id = ? AND employee_id = ?', [$planId, hr_in('employee_id')]);
        }
        if ($action === 'delete_plan') {
            hr_exec('DELETE FROM succession_plans WHERE plan_id = ?', [$planId]);
            hr_flash('info', 'Plan deleted.');
        }
    } catch (mysqli_sql_exception $error) {
        hr_flash('danger', 'That position already has a succession plan.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

$where = '1 = 1';
$params = [];
if (hr_scope('succession.plan.view') !== 'all') {
    $where = '(p.department_id = ? OR inc.department_id = ?)';
    $params = [$_SESSION['department_id'] ?? '', $_SESSION['department_id'] ?? ''];
}
$plans = hr_all(
    "SELECT sp.*, p.title AS position_title, d.name AS department_name, CONCAT(inc.first_name, ' ', inc.last_name) AS incumbent
       FROM succession_plans sp JOIN positions p ON p.position_id = sp.position_id
       LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id
       LEFT JOIN departments d ON d.department_id = COALESCE(p.department_id, inc.department_id)
      WHERE $where ORDER BY FIELD(sp.risk, 'High', 'Medium', 'Low'), p.title",
    $params
);
$candidates = [];
foreach ($plans as $plan) {
    // Fit: required competencies of the TARGET position that the candidate already meets (latest rating).
    $candidates[$plan['plan_id']] = hr_all(
        "SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, cp.title AS current_position,
                (SELECT COUNT(*) FROM position_competencies pc WHERE pc.position_id = ?) AS required,
                (SELECT COUNT(*) FROM position_competencies pc WHERE pc.position_id = ? AND COALESCE((SELECT ca.level FROM competency_assessments ca
                    WHERE ca.employee_id = e.employee_id AND ca.competency_id = pc.competency_id ORDER BY ca.assessor_type = 'Self', ca.assessed_at DESC LIMIT 1), 0) >= pc.required_level) AS met,
                (SELECT COUNT(*) FROM course_enrollments x WHERE x.employee_id = e.employee_id AND x.status = 'Completed') AS courses
           FROM succession_candidates c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN positions cp ON cp.position_id = e.position_id
          WHERE c.plan_id = ? ORDER BY FIELD(c.readiness, 'Ready now', '1-2 years', '3+ years'), name",
        [$plan['position_id'], $plan['position_id'], $plan['plan_id']]
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Succession plans'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Succession', 'succession'); ?>

<div class="<?= $canManage ? 'hr-split hr-split-form' : '' ?>">
  <div>
    <?php foreach ($plans as $plan): ?>
      <section class="hr-card">
        <div class="hr-card-title"><span><?= hr_e($plan['position_title']) ?> <small><?= hr_e($plan['department_name']) ?> · incumbent: <?= hr_e($plan['incumbent'] ?: 'vacant') ?></small></span>
          <span><?= hr_badge($plan['risk']) ?> <small class="hr-muted">risk</small></span></div>
        <?php if ($plan['notes']): ?><p class="hr-muted" style="margin-top:0"><?= hr_e($plan['notes']) ?></p><?php endif; ?>
        <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Candidate</th><th>Readiness</th><th>Competency fit</th><th>Development plan</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($candidates[$plan['plan_id']] as $c): $fit = $c['required'] ? round($c['met'] / $c['required'] * 100) : null; ?>
          <tr>
            <td data-label="Candidate"><?= hr_e($c['name']) ?><br><small class="hr-muted"><?= hr_e($c['current_position']) ?> · <?= (int) $c['courses'] ?> course(s) completed</small></td>
            <td data-label="Readiness"><?= hr_badge($c['readiness']) ?></td>
            <td data-label="Fit"><?php if ($fit === null): ?><span class="hr-muted">No requirements set</span><?php else: ?><div class="hr-progress" style="width:120px"><span style="width:<?= $fit ?>%"></span></div><small><?= (int) $c['met'] ?>/<?= (int) $c['required'] ?> met</small><?php endif; ?></td>
            <td data-label="Plan"><?= hr_e($c['development_plan'] ?: '—') ?></td>
            <?php if ($canManage): ?><td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="plan_id" value="<?= hr_e($plan['plan_id']) ?>"><input type="hidden" name="employee_id" value="<?= hr_e($c['employee_id']) ?>"><button class="ui-action ui-action-delete" name="action" value="remove_candidate">Remove</button></form></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$candidates[$plan['plan_id']]) {
            echo hr_empty(5, 'No candidates yet.');
        } ?>
        </tbody></table></div>
        <?php if ($canManage): ?>
          <form method="post" class="hr-form-row" style="margin-top:12px"><?= hr_csrf_field() ?><input type="hidden" name="plan_id" value="<?= hr_e($plan['plan_id']) ?>"><input type="hidden" name="action" value="add_candidate">
            <label class="hr-field"><span>Candidate</span><select name="employee_id" required><?= hr_employee_options() ?></select></label>
            <label class="hr-field"><span>Readiness</span><select name="readiness"><?= hr_options(['Ready now', '1-2 years', '3+ years'], '1-2 years') ?></select></label>
            <label class="hr-field"><span>Development plan</span><input name="development_plan" maxlength="1000"></label>
            <div class="hr-field"><span>&nbsp;</span><div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Add</button>
              <button class="ui-button ui-button-danger" type="submit" name="action" value="delete_plan" formnovalidate data-ui-action="delete" data-ui-confirm="Delete this plan?" data-ui-confirm-message="The succession plan and its candidate list are deleted." data-ui-confirm-accept="Delete">Delete plan</button></div></div>
          </form>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
    <?php if (!$plans): ?><div class="hr-card hr-muted">No succession plans yet.</div><?php endif; ?>
  </div>

  <?php if ($canManage): ?>
  <aside class="hr-card">
    <div class="hr-card-title">New plan for a key position</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="create">
      <label class="hr-field"><span>Key position</span><select name="position_id" required><?= hr_position_options() ?></select></label>
      <label class="hr-field"><span>Current incumbent</span><select name="incumbent"><?= hr_employee_options() ?></select></label>
      <label class="hr-field"><span>Risk of losing the incumbent</span><select name="risk"><?= hr_options(['Low', 'Medium', 'High'], 'Medium') ?></select></label>
      <label class="hr-field"><span>Notes</span><textarea name="notes" rows="2"></textarea></label>
      <button class="ui-button ui-button-primary" type="submit">Create plan</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
