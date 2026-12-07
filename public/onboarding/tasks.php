<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/onboarding_notifications.php';
hr_require('onboarding.task.view');

$me = hr_me();
$employeeId = hr_in('employee');
if ($employeeId === '' && hr_scope('onboarding.task.view') === 'own') {
    $employeeId = (string) $me['employee_id'];
}
$employee = $employeeId !== '' ? hr_employee($employeeId) : null;
if ($employee) {
    hr_require('onboarding.task.view', hr_target($employee));
}

if (hr_is_post()) {
    hr_csrf_check();
    if (!$employee) {
        hr_redirect(hr_self());
    }
    $action = hr_in('action');
    if (in_array($action, ['complete', 'reopen'], true)) {
        hr_require('onboarding.task.complete', hr_target($employee));
        if ($action === 'complete') {
            $completed = hr_exec(
                'UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE task_id = ? AND employee_id = ? AND completed_at IS NULL',
                [$me['user_id'], hr_in('task_id'), $employeeId]
            );
            if ($completed) {
                hr_notify_onboarding_finished($employeeId); // only when this was the last open task
            }
        } else {
            hr_exec('UPDATE onboarding_tasks SET completed_at = NULL, completed_by = NULL WHERE task_id = ? AND employee_id = ?', [hr_in('task_id'), $employeeId]);
        }
        hr_flash('success', $action === 'complete' ? 'Task completed.' : 'Task reopened.');
    }
    if ($action === 'add' && hr_scope_at_least('onboarding.task.complete', 'department') && hr_can('onboarding.task.complete', hr_target($employee))) {
        if (hr_in('title') === '') {
            hr_flash('danger', 'Enter a task title.');
        } else {
            $taskId = hr_uuid();
            hr_exec(
                'INSERT INTO onboarding_tasks (task_id, employee_id, title, owner_area, due_date) VALUES (?, ?, ?, ?, ?)',
                [$taskId, $employeeId, mb_substr(hr_in('title'), 0, 200), in_array(hr_in('owner_area'), ['HR1', 'HR2', 'HR3', 'HR4', 'IT', 'Department'], true) ? hr_in('owner_area') : 'Department', hr_date_in('due_date')]
            );
            hr_notify_onboarding_assigned($employeeId, [$taskId]); // the people who do that area's work
            hr_flash('success', 'Task added.');
        }
    }
    hr_redirect(hr_self(['employee' => $employeeId]));
}

[$where, $params] = hr_scope_filter('onboarding.task.view');
$showAll = hr_get('all') === '1';
$people = hr_all(
    "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.hire_date, d.name AS department_name,
            COUNT(t.task_id) AS total, SUM(t.completed_at IS NOT NULL) AS done,
            SUM(t.completed_at IS NULL AND t.due_date < CURDATE()) AS overdue
       FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
       LEFT JOIN departments d ON d.department_id = e.department_id
      WHERE $where GROUP BY e.employee_id " . ($showAll ? '' : 'HAVING done < total') . '
      ORDER BY e.hire_date DESC',
    $params
);
$tasks = $employee ? hr_all(
    "SELECT t.*, u.username AS completed_by_name FROM onboarding_tasks t LEFT JOIN users u ON u.user_id = t.completed_by
      WHERE t.employee_id = ? ORDER BY t.completed_at IS NOT NULL, t.due_date, t.title",
    [$employeeId]
) : [];
$canComplete = $employee && hr_can('onboarding.task.complete', hr_target($employee));
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Onboarding tasks'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Onboarding', 'onboarding'); ?>

<div class="hr-split">
  <section class="hr-card">
    <?php if ($employee): $done = count(array_filter($tasks, static fn ($t) => $t['completed_at'])); ?>
      <div class="hr-card-title"><span><?= hr_e($employee['full_name']) ?> <small><?= hr_e($employee['employee_code']) ?> · <?= hr_e($employee['position_title']) ?> · <?= hr_e($employee['department_name']) ?> · hired <?= hr_date($employee['hire_date']) ?></small></span>
        <span class="hr-muted"><?= $done ?>/<?= count($tasks) ?> done</span></div>
      <div class="hr-progress" style="margin-bottom:14px"><span style="width:<?= $tasks ? round($done / count($tasks) * 100) : 0 ?>%"></span></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Task</th><th>Owner</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($tasks as $task): $overdue = !$task['completed_at'] && $task['due_date'] && $task['due_date'] < date('Y-m-d'); ?>
        <tr>
          <td data-label="Task"><?= hr_e($task['title']) ?>
            <?php if ($task['action_url'] && !$task['completed_at']): ?><br><a class="hr-link" style="font-size:13px" href="<?= hr_e(app_url($task['action_url']) . (str_contains($task['action_url'], 'governmentIds') ? '?employee=' . rawurlencode($employeeId) : '')) ?>">Open the related page →</a><?php endif; ?></td>
          <td data-label="Owner"><?= hr_e($task['owner_area']) ?></td>
          <td data-label="Due"><?= hr_date($task['due_date']) ?></td>
          <td data-label="Status"><?= $task['completed_at'] ? hr_badge('Done') . '<br><small class="hr-muted">' . hr_e($task['completed_by_name']) . ' · ' . hr_date($task['completed_at']) . '</small>' : hr_badge($overdue ? 'Overdue' : 'Pending') ?></td>
          <td data-label=""><?php if ($canComplete): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>"><input type="hidden" name="task_id" value="<?= hr_e($task['task_id']) ?>">
              <?php if ($task['completed_at']): ?><button class="ui-action" name="action" value="reopen">Reopen</button>
              <?php else: ?><button class="ui-action ui-action-approve" name="action" value="complete">Mark done</button><?php endif; ?></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$tasks) {
          echo hr_empty(5, 'No onboarding tasks for this employee.');
      } ?>
      </tbody></table></div>

      <?php if ($canComplete && hr_scope_at_least('onboarding.task.complete', 'department')): ?>
        <h3 class="hr-section-title">Add a task</h3>
        <form method="post" class="hr-form-row"><?= hr_csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="employee" value="<?= hr_e($employeeId) ?>">
          <label class="hr-field"><span>Task</span><input name="title" required maxlength="200"></label>
          <label class="hr-field"><span>Owner</span><select name="owner_area"><?= hr_options(['Department', 'HR1', 'HR2', 'HR3', 'HR4', 'IT']) ?></select></label>
          <label class="hr-field"><span>Due</span><input type="date" name="due_date"></label>
          <div class="hr-field"><span>&nbsp;</span><button class="ui-button ui-button-primary" type="submit">Add</button></div>
        </form>
      <?php endif; ?>
    <?php else: ?>
      <div class="hr-card-title">Onboarding <small>Step 10: every hire gets a checklist from the templates</small></div>
      <p class="hr-muted">Choose a new hire on the right to see and complete their tasks.</p>
    <?php endif; ?>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">New hires <a class="hr-link" style="font-size:13px" href="<?= hr_e(hr_self($showAll ? [] : ['all' => 1])) ?>"><?= $showAll ? 'Open only' : 'Show all' ?></a></div>
    <?php foreach ($people as $person): ?>
      <a class="hr-tile" href="<?= hr_e(hr_self(['employee' => $person['employee_id']] + ($showAll ? ['all' => 1] : []))) ?>" <?= $person['employee_id'] === $employeeId ? 'style="border-color:var(--accent)"' : '' ?>>
        <strong><?= hr_e($person['name']) ?></strong>
        <span><?= hr_e($person['department_name']) ?> · hired <?= hr_date($person['hire_date']) ?></span>
        <span><?= (int) $person['done'] ?>/<?= (int) $person['total'] ?> done<?= $person['overdue'] ? ' · ' . (int) $person['overdue'] . ' overdue' : '' ?></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$people): ?><p class="hr-muted">No one is onboarding right now.</p><?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
