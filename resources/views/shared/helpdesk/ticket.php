<?php
/**
 * shared/helpdesk/ticket.php, drawn by app/Http/Controllers/Shared/Helpdesk/TicketController.php.
 *
 * Values from the controller: $allowedStatuses, $canAssign, $canCreatePurchaseRequest, $canCreateStockRequest, $canPickUp,
 * $isHandler, $isRequester, $me, $purchaseRequest, $resourceRequest, $staff, $stockRequest, $ticket, $timeline.
 */

$open = in_array($ticket['status'], ['Closed', 'Cancelled'], true) === false;
$eventLabels = [
    'created' => 'Request sent', 'status' => 'Status changed', 'assignment' => 'Assigned', 'comment' => 'Comment',
    'note' => 'Internal note', 'room' => 'Hotel room', 'lost_item' => 'Lost & Found item linked',
    'purchase' => 'Purchase request', 'stock_request' => 'Stock request', 'sla_breach' => 'Past its target time',
];
// SLA rows: [label, due time, what happened instead when it is no longer running].
$slaRows = [
    ['First response', $ticket['response_due_at'], $ticket['first_response_at'] ? 'Answered ' . hr_datetime($ticket['first_response_at']) : ''],
    ['Resolution', $ticket['resolve_due_at'], match ($ticket['status']) {
        'Resolved', 'Closed' => 'Resolved ' . hr_datetime($ticket['resolved_at']),
        'Cancelled' => 'Cancelled',
        default => '',
    }],
];
$csrf = hr_csrf_field();
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Helpdesk | ' . $ticket['ticket_no']); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Helpdesk | ' . $ticket['ticket_no'], 'shared_helpdesk'); ?>

<p style="margin-bottom:12px"><a class="hr-link" href="<?= hr_e(app_url($isHandler ? '/shared/helpdesk/queue.php' : '/shared/helpdesk/my-tickets.php')) ?>">← Back to the list</a></p>
<div class="hr-split">
  <div>
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($ticket['title']) ?></span><span><?= hr_badge($ticket['status']) ?> <?= hr_badge($ticket['priority']) ?><?= $ticket['is_breached'] ? ' ' . hr_badge('Overdue') : '' ?></span></div>
      <dl class="hr-kv">
        <dt>Ticket</dt><dd><?= hr_e($ticket['ticket_no']) ?> · sent <?= hr_datetime($ticket['created_at']) ?></dd>
        <dt>Requested by</dt><dd><?= hr_e($ticket['requester_name'] ?: 'Staff') ?></dd>
        <dt>Sent to</dt><dd><?= hr_e($ticket['department_name']) ?> · <?= hr_e($ticket['category_name']) ?></dd>
        <dt>Assigned to</dt><dd><?= hr_e($ticket['assignee_name'] ?: 'Nobody yet') ?></dd>
        <?php if ($ticket['location']): ?><dt>Location</dt><dd><?= hr_e($ticket['location']) ?></dd><?php endif; ?>
        <?php if ($ticket['room_no']): ?><dt>Hotel room</dt><dd><?= hr_e($ticket['room_no']) ?><?= $ticket['room_previous_status'] ? '<br><small class="hr-muted">Out of Order while this request is open</small>' : '' ?></dd><?php endif; ?>
        <?php if ($ticket['lost_item_id'] && $ticket['lost_item_tag'] && hr_can('lostfound.manage')): ?><dt>Lost &amp; Found</dt><dd><a class="hr-link" href="<?= hr_e(app_url('/core1/hotel/lost-found.php?item=' . rawurlencode($ticket['lost_item_id']))) ?>"><?= hr_e($ticket['lost_item_tag']) ?></a></dd><?php endif; ?>
        <?php if ($ticket['estimated_cost'] !== null): ?><dt>Estimated cost</dt><dd><?= hr_money($ticket['estimated_cost']) ?></dd><?php endif; ?>
        <dt>Description</dt><dd><?= nl2br(hr_e($ticket['description'])) ?></dd>
        <?php if ($ticket['attachment_path']): ?><dt>Photo</dt><dd><a class="hr-link" href="<?= hr_e(hr_self(['id' => $ticket['ticket_id'], 'file' => 'photo'])) ?>" target="_blank" rel="noopener" data-native-navigation>View the photo</a></dd><?php endif; ?>
        <?php if ($purchaseRequest): ?><dt>Purchase request</dt><dd><a class="hr-link" href="<?= hr_e(app_url('/log1/logistics/requests.php?id=' . rawurlencode($purchaseRequest['pr_id']))) ?>"><?= hr_e($purchaseRequest['pr_no']) ?></a> <?= hr_badge($purchaseRequest['status']) ?></dd><?php endif; ?>
        <?php if ($stockRequest): ?><dt>Stock request</dt><dd><a class="hr-link" href="<?= hr_e(app_url('/log1/logistics/inventory.php?tab=requests&id=' . rawurlencode($stockRequest['request_id']))) ?>"><?= hr_e($stockRequest['request_no']) ?></a> <?= hr_badge($stockRequest['status']) ?></dd><?php endif; ?>
      </dl>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Timeline</div>
      <ol class="hr-timeline">
      <?php foreach ($timeline as $e): ?>
        <li><strong><?= hr_e($eventLabels[$e['event_type']] ?? ucfirst(str_replace('_', ' ', $e['event_type']))) ?></strong><?= $e['is_internal'] ? ' ' . hr_badge('Internal') : '' ?>
          <?php if ($e['old_value'] || $e['new_value']): ?><br><small class="hr-muted"><?= $e['old_value'] ? hr_e($e['old_value']) . ' → ' : '' ?><?= hr_e((string) $e['new_value']) ?></small><?php endif; ?>
          <?php if ($e['note']): ?><br><?= nl2br(hr_e($e['note'])) ?><?php endif; ?>
          <time><?= hr_e($e['actor_name']) ?> · <?= hr_datetime($e['created_at']) ?></time></li>
      <?php endforeach; ?>
      </ol>
      <?php if (!$timeline): ?><p class="hr-muted">Nothing yet.</p><?php endif; ?>
    </section>
  </div>

  <aside>
    <section class="hr-card">
      <div class="hr-card-title">Target times</div>
      <dl class="hr-kv">
      <?php foreach ($slaRows as [$label, $due, $done]): ?>
        <dt><?= hr_e($label) ?></dt>
        <dd><?php if ($done !== ''): ?><?= hr_e($done) ?>
          <?php elseif ($ticket['status'] === 'On Hold'): ?><?= hr_badge('On Hold') ?><br><small class="hr-muted">Paused while the ticket is on hold</small>
          <?php else: ?><span data-sla-due="<?= (int) strtotime($due) ?>" data-sla-start="<?= (int) strtotime($ticket['created_at']) + (int) $ticket['paused_minutes'] * 60 ?>"></span><br><small class="hr-muted">Due <?= hr_datetime($due) ?></small><?php endif; ?></dd>
      <?php endforeach; ?>
      <?php if ($ticket['paused_minutes']): ?><dt>Paused</dt><dd><?= (int) $ticket['paused_minutes'] ?> min</dd><?php endif; ?>
      </dl>
    </section>

    <?php if ($isHandler && $open): ?>
    <section class="hr-card">
      <div class="hr-card-title">Work on it</div>
      <?php if (in_array($ticket['status'], ['Open', 'Assigned'], true) && $canAssign): ?>
        <form method="post" class="hr-form"><?= $csrf ?><input type="hidden" name="action" value="assign">
          <label class="hr-field"><span>Assign to</span><select name="employee_id" required><option value="">Choose a person</option>
            <?php foreach ($staff as $p): ?><option value="<?= hr_e($p['employee_id']) ?>"<?= (string) $ticket['assigned_employee_id'] === (string) $p['employee_id'] ? ' selected' : '' ?>><?= hr_e($p['name']) ?></option><?php endforeach; ?>
          </select></label>
          <button class="ui-button ui-button-secondary" type="submit">Assign</button>
        </form>
      <?php elseif (in_array($ticket['status'], ['Open', 'Assigned'], true) && $canPickUp): ?>
        <form method="post" class="hr-form"><?= $csrf ?><input type="hidden" name="action" value="assign"><input type="hidden" name="employee_id" value="">
          <button class="ui-button ui-button-primary" type="submit">Pick up this ticket</button></form>
      <?php endif; ?>
      <?php if ($allowedStatuses): ?>
        <form method="post" class="hr-form" style="margin-top:16px"><?= $csrf ?><input type="hidden" name="action" value="status">
          <label class="hr-field"><span>Move to</span><select name="status" required><?php foreach ($allowedStatuses as $s): ?><option><?= hr_e($s) ?></option><?php endforeach; ?></select></label>
          <label class="hr-field"><span>Note (optional)</span><textarea name="status_note" rows="2" maxlength="2000"></textarea></label>
          <button class="ui-button ui-button-primary" type="submit">Update status</button>
        </form>
      <?php elseif (!$canAssign && !$canPickUp && $ticket['status'] !== 'Resolved'): ?>
        <p class="hr-muted">Assigned to <?= hr_e($ticket['assignee_name'] ?: 'someone else') ?>. Only they or a department head can update it.</p>
      <?php endif; ?>
      <?php if ($resourceRequest && (($canCreatePurchaseRequest && !$purchaseRequest) || ($canCreateStockRequest && !$stockRequest))): ?>
        <div class="hr-actions" style="margin-top:16px">
          <?php if ($canCreateStockRequest && !$stockRequest): ?><a class="ui-action" href="<?= hr_e(app_url('/log1/logistics/inventory.php?tab=requests&helpdesk_id=' . rawurlencode($ticket['ticket_id']))) ?>">Request stock</a><?php endif; ?>
          <?php if ($canCreatePurchaseRequest && !$purchaseRequest): ?><a class="ui-action" href="<?= hr_e(app_url('/log1/logistics/requests.php?new=1&helpdesk_id=' . rawurlencode($ticket['ticket_id']))) ?>">Raise a purchase request</a><?php endif; ?>
        </div>
        <small class="hr-muted">A purchase request goes through the usual department head and Finance budget approval.</small>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($isRequester && in_array($ticket['status'], ['Open', 'Resolved'], true)): ?>
    <section class="hr-card">
      <div class="hr-card-title"><?= $ticket['status'] === 'Resolved' ? 'Is it fixed?' : 'Your request' ?></div>
      <div class="hr-actions">
      <?php if ($ticket['status'] === 'Resolved'): ?>
        <form method="post"><?= $csrf ?><input type="hidden" name="action" value="confirm"><button class="ui-button ui-button-primary" type="submit">Yes, close it</button></form>
        <form method="post"><?= $csrf ?><input type="hidden" name="action" value="reopen"><button class="ui-button ui-button-secondary" type="submit">No, reopen it</button></form>
      <?php else: ?>
        <form method="post"><?= $csrf ?><input type="hidden" name="action" value="cancel"><button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Cancel this request?" data-ui-confirm-accept="Cancel request">Cancel request</button></form>
      <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if (($isRequester || $isHandler) && $open): ?>
    <section class="hr-card">
      <div class="hr-card-title">Add a comment</div>
      <form method="post" class="hr-form"><?= $csrf ?><input type="hidden" name="action" value="comment">
        <label class="hr-field"><span>Message</span><textarea name="comment" rows="3" maxlength="5000" required></textarea></label>
        <?php if ($isHandler): ?><label class="hr-check"><input type="checkbox" name="internal" value="1"><span>Internal note: only your department sees it</span></label><?php endif; ?>
        <button class="ui-button ui-button-primary" type="submit">Post</button>
      </form>
    </section>
    <?php endif; ?>
  </aside>
</div>

<script>
// Live countdown for the target times: green while on time, amber in the last quarter, red when overdue.
(() => {
  const els = document.querySelectorAll('[data-sla-due]');
  if (!els.length) return;
  const span = s => { const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60); return d ? d + 'd ' + h + 'h' : h + 'h ' + m + 'm'; };
  const tick = () => {
    const now = Date.now() / 1000;
    els.forEach(el => {
      const due = +el.dataset.slaDue, start = +el.dataset.slaStart, left = due - now, used = (now - start) / Math.max(1, due - start);
      const tone = left <= 0 ? 'danger' : (used >= .75 ? 'warning' : 'success');
      el.className = 'hr-badge hr-badge-' + tone;
      el.textContent = left <= 0 ? 'Overdue by ' + span(-left) : span(left) + ' left';
    });
  };
  tick();
  setInterval(tick, 30000);
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
