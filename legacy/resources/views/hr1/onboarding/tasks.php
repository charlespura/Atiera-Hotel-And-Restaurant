<?php
/**
 * hr1/onboarding/tasks.php, drawn by app/Http/Controllers/Hr1/Onboarding/TasksController.php.
 *
 * Values from the controller: $canComplete, $employee, $employeeId, $people, $showAll, $tasks.
 */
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
