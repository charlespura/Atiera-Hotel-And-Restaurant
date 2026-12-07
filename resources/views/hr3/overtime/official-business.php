<?php
/**
 * hr3/overtime/official-business.php, drawn by app/Http/Controllers/Hr3/Overtime/OfficialBusinessController.php.
 *
 * Values from the controller: $decided, $me, $mine, $queue, $when.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Official business'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Overtime & OB', 'overtime'); ?>

<div class="hr-split hr-split-form">
  <div>
    <?php if (hr_can('ob.approve')): ?>
    <section class="hr-card">
      <div class="hr-card-title">Waiting for your approval <small><?= count($queue) ?> request(s)</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Official business</th><th>Scheduled · clocked</th><th>Where and why</th><th>Decision</th></tr></thead><tbody>
      <?php foreach ($queue as $r): ?>
        <tr>
          <td data-label="Employee"><strong><?= hr_e($r['name']) ?></strong><br><small class="hr-muted"><?= hr_e($r['department_name'] ?? '') ?></small></td>
          <td data-label="Official business"><?= hr_date($r['work_date']) ?> · <strong><?= $r['whole_day'] ? 'Whole day' : hr3_hours((float) $r['hours']) ?></strong>
            <br><small class="hr-muted"><?= hr_e(hr3_request_span($r)) ?></small><?= $r['filed_late'] ? '<br>' . hr_badge('Filed late') : '' ?></td>
          <td data-label="Scheduled · clocked"><small><?= $r['context'] ?></small></td>
          <td data-label="Where and why"><strong><?= hr_e($r['destination']) ?></strong><br><?= hr_e($r['purpose']) ?></td>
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
          echo hr_empty(5, 'Nothing waiting for you.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if (hr_can('ob.request')): ?>
    <section class="hr-card">
      <div class="hr-card-title">My official business</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Date</th><th>Time</th><th>Where and why</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($mine as $r): ?>
        <tr>
          <td data-label="Date"><?= hr_date($r['work_date']) ?></td>
          <td data-label="Time"><?= hr_e($when($r)) ?></td>
          <td data-label="Where and why"><strong><?= hr_e($r['destination']) ?></strong><br><?= hr_e($r['purpose']) ?><?= $r['review_note'] ? '<br><small class="hr-muted">Approver: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td>
          <td data-label=""><?php if ($r['status'] === 'Pending'): ?>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="request_id" value="<?= hr_e($r['request_id']) ?>">
              <button class="ui-action ui-action-delete" name="action" value="cancel" data-ui-confirm="Cancel this official business request?" data-ui-confirm-accept="Cancel request">Cancel</button></form>
          <?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$mine) {
          echo hr_empty(5, 'No official business filed yet.');
      } ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($decided): ?>
    <section class="hr-card">
      <div class="hr-card-title">Decided in the last 30 days</div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Employee</th><th>Date</th><th>Time</th><th>Status</th><th>Note</th></tr></thead><tbody>
      <?php foreach ($decided as $r): ?>
        <tr><td data-label="Employee"><?= hr_e($r['name']) ?></td><td data-label="Date"><?= hr_date($r['work_date']) ?></td><td data-label="Time"><?= hr_e($when($r)) ?></td>
          <td data-label="Status"><?= hr_badge($r['status']) ?></td><td data-label="Note"><?= hr_e($r['review_note'] ?: '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    </section>
    <?php endif; ?>
  </div>

  <?php if (hr_can('ob.request') && !empty($me['employee_id'])): ?>
  <aside class="hr-card">
    <div class="hr-card-title">File official business</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="request">
      <label class="hr-field"><span>Date</span><input type="date" name="work_date" required value="<?= hr_e(hr_date_in('work_date') ?? date('Y-m-d')) ?>"
        min="<?= date('Y-m-d', strtotime('-' . HR3_REQUEST_MAX_DAYS_BACK . ' days')) ?>" max="<?= date('Y-m-d', strtotime('+' . HR3_REQUEST_MAX_DAYS_AHEAD . ' days')) ?>"></label>
      <label class="hr-check"><input type="checkbox" name="whole_day" value="1"><span>Whole day (uses my scheduled shift)</span></label>
      <label class="hr-field"><span>From</span><input type="time" name="start_time"><small class="hr-muted">Leave empty for a whole day.</small></label>
      <label class="hr-field"><span>To</span><input type="time" name="end_time"></label>
      <label class="hr-field"><span>Where</span><input name="destination" required maxlength="200" placeholder="For example: Supplier warehouse, Pasig"></label>
      <label class="hr-field"><span>Purpose</span><textarea name="purpose" rows="2" maxlength="500" required placeholder="For example: pick up banquet linens"></textarea></label>
      <p class="hr-muted" style="margin:0">Approved official business is not counted as absent, late or undertime, and payroll does not deduct it. File before you go; in an emergency, file within <?= HR3_REQUEST_MAX_DAYS_BACK ?> days.</p>
      <button class="ui-button ui-button-primary" type="submit">Send for approval</button>
    </form>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
