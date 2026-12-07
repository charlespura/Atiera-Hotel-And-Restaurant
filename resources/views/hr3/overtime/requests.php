<?php
/**
 * hr3/overtime/requests.php, drawn by app/Http/Controllers/Hr3/Overtime/RequestsController.php.
 *
 * Values from the controller: $approvalNeeded, $decided, $me, $mine, $multiplier, $myMonth, $queue.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Overtime'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Overtime', 'overtime'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('overtime.approve')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> request(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Overtime asked</th><th>Clocked overtime</th><th>Scheduled · clocked</th><th>Reason</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Overtime"><?= hr_date($r['work_date']) ?> · <strong><?= overtime_hours((float) $r['hours']) ?></strong><br><small class="hr-muted"><?= hr_e(overtime_span($r)) ?></small>
            <?= $r['filed_late'] ? '<br>' . hr_badge('Filed late') : '' ?></td>
          <td data-label="Clocked overtime"><?php if ($r['clocked_ot'] === null): ?><small class="hr-muted"><?= $r['work_date'] > date('Y-m-d') ? 'Not worked yet' : 'No timesheet yet' ?></small>
            <?php else: ?><strong><?= overtime_hours($r['clocked_ot']) ?></strong>
              <?php if ($r['clocked_ot'] + 0.01 < (float) $r['hours']): ?><br><?= hr_badge('Conflict') ?> <small>Asks more than the clock shows</small><?php endif; ?>
            <?php endif; ?></td>
          <td data-label="Scheduled · clocked"><small><?= $r['context'] ?></small></td>
          <td data-label="Reason"><?= hr_e($r['reason']) ?></td>
          <td data-label="Decision">
            <form method="post" class="hr-inline-form" style="flex-wrap:wrap"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <input class="hr-input" name="review_note" maxlength="500" placeholder="Note (needed to reject)" aria-label="Note for <?= hr_e($r['name']) ?>">
              <button class="ui-action ui-action-approve" name="action" value="approve">Approve</button>
              <button class="ui-action ui-action-reject" name="action" value="reject">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$queue) {
          echo hr_empty(6, 'Nothing waiting for you.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if (hr_can('overtime.request')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My overtime <small>Approved this month: <?= overtime_hours($myMonth) ?></small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Time</th><th>Hours</th><th>Reason</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td data-label="Date"><?= hr_date($r['work_date']) ?></td>
          <td data-label="Time"><?= hr_e(overtime_span($r)) ?></td>
          <td data-label="Hours"><?= overtime_hours((float) $r['hours']) ?></td>
          <td data-label="Reason"><?= hr_e($r['reason']) ?><?= $r['review_note'] ? '<br><small class="hr-muted">Approver: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label=""><?php if ($r['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this overtime request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(6, 'No overtime filed yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($decided): ?>
    <section class="hr-card">
      <div class="hr-card-title">Decided in the last 30 days</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Date</th><th>Hours</th><th>Status</th><th>Note</th></tr></thead><tbody>
      <?php foreach ($decided as $r): ?>
        <tr><td data-label="Employee"><?= hr_e($r['name']) ?></td><td data-label="Date"><?= hr_date($r['work_date']) ?></td><td data-label="Hours"><?= overtime_hours((float) $r['hours']) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td><td data-label="Note"><?= hr_e($r['review_note'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('overtime.request') && !empty($me['employee_id'])): ?>
  <aside class="hr-card">
    <div class="hr-card-title">File overtime</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Date</span><input type="date" name="work_date" required value="<?= hr_e(hr_date_in('work_date') ?? date('Y-m-d')) ?>"
        min="<?= date('Y-m-d', strtotime('-' . OT_MAX_DAYS_BACK . ' days')) ?>" max="<?= date('Y-m-d', strtotime('+' . OT_MAX_DAYS_AHEAD . ' days')) ?>"></label>
      <label class="hr-field"><span>From</span><input type="time" name="start_time" required></label>
      <label class="hr-field"><span>To</span><input type="time" name="end_time" required><small class="hr-muted">An end time earlier than the start means the next day.</small></label>
      <label class="hr-field"><span>Reason</span><textarea name="reason" rows="2" maxlength="500" required placeholder="For example: banquet for 200 guests ran late"></textarea></label>
      <p class="hr-muted" style="margin:0">File before you work overtime. In an emergency, file within <?= OT_MAX_DAYS_BACK ?> days; it is marked <em>filed late</em>.
        <?= $approvalNeeded ? 'Payroll pays only approved overtime, ' : 'Overtime is paid ' ?>at <?= (int) round($multiplier * 100) ?>% of your hourly rate.</p>
      <button class="ui-button ui-button-primary" type="submit">Send for approval</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
