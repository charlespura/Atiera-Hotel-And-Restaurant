<?php
/**
 * shared/helpdesk/queue.php, drawn by app/Http/Controllers/Shared/Helpdesk/QueueController.php.
 *
 * Values from the controller: $tickets (requests sent to the user's department; every department for admins).
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Helpdesk | Department queue'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Helpdesk | Department queue', 'shared_helpdesk'); ?>

<section class="hr-card">
  <div class="hr-card-title"><span>Department queue <span class="hr-count"><?= count($tickets) ?></span></span></div>
  <p class="hr-muted" style="margin-top:0">Requests sent to your department. Pick up a ticket nobody has yet, or open it to work on it.</p>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Ticket</th><th>Request</th><th>Requester</th><th>Priority</th><th>Status</th><th>Assigned to</th><th></th></tr></thead><tbody>
  <?php foreach ($tickets as $t): $link = app_url('/shared/helpdesk/ticket.php?id=' . rawurlencode($t['ticket_id'])); ?>
    <tr>
      <td data-label="Ticket"><a class="hr-link" href="<?= hr_e($link) ?>"><?= hr_e($t['ticket_no']) ?></a><br><small class="hr-muted"><?= hr_datetime($t['created_at']) ?></small></td>
      <td data-label="Request"><strong><?= hr_e($t['title']) ?></strong><br><small class="hr-muted"><?= hr_e($t['department_name']) ?> · <?= hr_e($t['category_name']) ?></small></td>
      <td data-label="Requester"><?= hr_e($t['requester_name'] ?: 'Staff') ?></td>
      <td data-label="Priority"><?= hr_badge($t['priority']) ?><?= $t['is_breached'] ? ' ' . hr_badge('Overdue') : '' ?><br><small class="hr-muted">Resolve by <?= hr_datetime($t['resolve_due_at']) ?></small></td>
      <td data-label="Status"><?= hr_badge($t['status']) ?></td>
      <td data-label="Assigned to"><?= hr_e($t['assignee_name'] ?: 'Unassigned') ?></td>
      <td data-label=""><div class="hr-actions">
        <a class="ui-action ui-action-view" href="<?= hr_e($link) ?>">Open</a>
        <?php if (in_array($t['status'], ['Open', 'Assigned'], true) && empty($t['assigned_employee_id'])): ?>
          <form method="post" action="<?= hr_e($link) ?>"><?= hr_csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="employee_id" value=""><button class="ui-action" type="submit">Pick up</button></form>
        <?php endif; ?>
      </div></td>
    </tr>
  <?php endforeach;
if (!$tickets) {
    echo hr_empty(7, 'No requests in this queue.');
} ?>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
