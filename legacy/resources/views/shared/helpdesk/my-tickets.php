<?php
/**
 * shared/helpdesk/my-tickets.php, drawn by app/Http/Controllers/Shared/Helpdesk/MyTicketsController.php.
 *
 * Values from the controller: $tickets (requests the signed-in user sent).
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Helpdesk | My requests'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Helpdesk | My requests', 'shared_helpdesk'); ?>

<section class="hr-card">
  <div class="hr-card-title"><span>My requests <span class="hr-count"><?= count($tickets) ?></span></span><a class="ui-button ui-button-primary" href="<?= hr_e(app_url('/shared/helpdesk/new.php')) ?>">New request</a></div>
  <p class="hr-muted" style="margin-top:0">Requests you sent to other departments. Open one to follow it, reply, or confirm it is fixed.</p>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Ticket</th><th>Request</th><th>Sent to</th><th>Priority</th><th>Status</th><th>Updated</th></tr></thead><tbody>
  <?php foreach ($tickets as $t): ?>
    <tr>
      <td data-label="Ticket"><a class="hr-link" href="<?= hr_e(app_url('/shared/helpdesk/ticket.php?id=' . rawurlencode($t['ticket_id']))) ?>"><?= hr_e($t['ticket_no']) ?></a></td>
      <td data-label="Request"><strong><?= hr_e($t['title']) ?></strong><br><small class="hr-muted"><?= hr_e($t['category_name']) ?></small></td>
      <td data-label="Sent to"><?= hr_e($t['department_name']) ?></td>
      <td data-label="Priority"><?= hr_badge($t['priority']) ?></td>
      <td data-label="Status"><?= hr_badge($t['status']) ?><?= $t['is_breached'] ? ' ' . hr_badge('Overdue') : '' ?></td>
      <td data-label="Updated"><?= hr_datetime($t['updated_at']) ?></td>
    </tr>
  <?php endforeach;
if (!$tickets) {
    echo hr_empty(6, 'You have not sent a request yet.');
} ?>
  </tbody></table></div>
</section>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
