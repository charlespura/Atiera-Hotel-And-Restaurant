<?php
/**
 * hr3/shift/req-shift.php, drawn by app/Http/Controllers/Hr3/Shift/ReqShiftController.php.
 *
 * Values from the controller: $actions, $count, $coworkers, $detail, $isApprover, $me, $requestTypes, $rows, $shiftText, $shifts, $tab, $tabs, $typeLabel, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift requests'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<?php if ($view): $acts = $actions($view); ?>
<div class="hr-split">
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($typeLabel($view['request_type'])) ?> · <?= hr_e($view['employee_name']) ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Back to shift requests</a></small></div>
    <dl class="hr-kv">
      <dt>Status</dt><dd><?= hr_badge(ucfirst((string) $view['status'])) ?></dd>
      <dt>Employee</dt><dd><?= hr_e($view['employee_name']) ?><?= $view['department'] ? ' · ' . hr_e($view['department']) : '' ?></dd>
      <dt>Request date</dt><dd><?= hr_e(hr_date($view['request_date'])) ?> (<?= date('l', strtotime($view['request_date'])) ?>)</dd>
      <dt>Type</dt><dd><?= hr_e($typeLabel($view['request_type'])) ?></dd>
      <dt>Shift</dt><dd><?= hr_e($shiftText($view)) ?></dd>
      <?php if ($detail($view) !== ''): ?><dt>Details</dt><dd><?= hr_e($detail($view)) ?></dd><?php endif; ?>
      <dt>Notes</dt><dd><?= hr_e($view['notes'] ?: '—') ?></dd>
      <dt>Submitted</dt><dd><?= hr_e(hr_datetime($view['created_at'])) ?></dd>
      <?php if (!empty($view['approved_at'])): ?><dt>Decided</dt><dd><?= hr_e(hr_datetime($view['approved_at'])) ?></dd><?php endif; ?>
      <?php if (!empty($view['review_note'])): ?><dt>Decision note</dt><dd><?= hr_e($view['review_note']) ?></dd><?php endif; ?>
    </dl>
  </section>
  <aside class="hr-card">
    <div class="hr-card-title">Decision</div>
    <?php if ($acts !== ''): ?><div class="hr-actions"><?= $acts ?></div>
    <?php else: ?><p class="hr-muted" style="margin:0"><?= $view['status'] === 'pending' ? 'Waiting for the approver.' : 'This request was ' . hr_e($view['status']) . '. Decided requests are kept for the record.' ?></p><?php endif; ?>
  </aside>
</div>
<?php else: ?>

<div class="hr-grid hr-grid-3">
  <?= erp_stat('Pending', (string) $count('pending'), $isApprover ? 'Waiting for a decision' : 'Your requests in review') ?>
  <?= erp_stat('Approved', (string) $count('approved'), 'Applied to the schedule') ?>
  <?= erp_stat('Rejected', (string) $count('rejected'), 'Kept for the record') ?>
</div>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title"><?= hr_e($tabs[$tab][0]) ?>
      <?php if ($tab !== 'mine'): ?><small><button class="ui-action ui-action-delete" type="submit" form="bulkCancel" data-ui-confirm="Cancel the ticked requests?" data-ui-confirm-message="Ticked pending requests are cancelled. Decided requests are kept for the record." data-ui-confirm-accept="Cancel requests">Cancel ticked</button></small><?php endif; ?></div>
    <?= erp_tabs($tabs, $tab) ?>
    <?php if ($tab !== 'mine'): ?><form method="post" id="bulkCancel"><?= hr_csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="back" value="list"><input type="hidden" name="tab" value="<?= hr_e($tab) ?>"></form><?php endif; ?>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr>
      <?php if ($tab !== 'mine'): ?><th></th><?php endif; ?><th>Employee</th><th>Request date</th><th>Type</th><th>Shift</th><th>Details</th><th>Status</th><th>Submitted</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <?php if ($tab !== 'mine'): ?><td data-label=""><?php if ($r['status'] === 'pending'): ?><input type="checkbox" name="request_ids[]" form="bulkCancel" value="<?= hr_e($r['request_id']) ?>" aria-label="Tick the request of <?= hr_e($r['employee_name']) ?>"><?php endif; ?></td><?php endif; ?>
        <td data-label="Employee"><a class="hr-link" href="<?= hr_e(hr_self(['id' => $r['request_id']])) ?>"><strong><?= hr_e($r['employee_name']) ?></strong></a><?= $r['department'] ? '<br><small class="hr-muted">' . hr_e($r['department']) . '</small>' : '' ?></td>
        <td data-label="Request date" data-order="<?= hr_e($r['request_date']) ?>"><?= hr_e(hr_date($r['request_date'])) ?><br><small class="hr-muted"><?= date('l', strtotime($r['request_date'])) ?></small></td>
        <td data-label="Type"><?= hr_e($typeLabel($r['request_type'])) ?></td>
        <td data-label="Shift"><?= hr_e($shiftText($r)) ?></td>
        <td data-label="Details"><?= hr_e(trim($detail($r) . ($r['notes'] ? ' · ' . $r['notes'] : ''), ' ·') ?: '—') ?><?= $r['review_note'] ? '<br><small class="hr-muted">Note: ' . hr_e($r['review_note']) . '</small>' : '' ?></td>
        <td data-label="Status"><?= hr_badge(ucfirst((string) $r['status'])) ?></td>
        <td data-label="Submitted" data-order="<?= hr_e($r['created_at']) ?>"><?= hr_e(hr_datetime($r['created_at'])) ?></td>
        <td data-label=""><div class="hr-actions"><?= $actions($r, $tab) ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows) {
        echo hr_empty($tab !== 'mine' ? 9 : 8, $tab === 'approve' ? 'Nothing waiting for your decision.' : 'No shift requests yet.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <div class="hr-card-title">New shift request <small>Swaps need the co-worker's OK first</small></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="file">
      <?php if ($isApprover): ?>
        <label class="hr-field"><span>Employee</span><select name="employee_id" required><?= hr_employee_options('schedule.manage', $me) ?></select></label>
      <?php endif; ?>
      <div class="hr-form-row">
        <label class="hr-field"><span>Request date</span><input type="date" name="request_date" required></label>
        <label class="hr-field"><span>Request type<?php if ($isApprover): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=shift_request_type')) ?>">Manage types</a><?php endif; ?></span><select name="request_type" required><option value="">Select type</option>
          <?php foreach ($requestTypes as $t): ?><option value="<?= hr_e($t['type_name']) ?>"><?= hr_e($typeLabel($t['type_name'])) ?></option><?php endforeach; ?></select></label>
      </div>
      <label class="hr-field"><span>Shift (extra shift, or the day worked instead)</span><select name="shift_id"><option value="">No shift</option>
        <?php foreach ($shifts as $s): ?><option value="<?= hr_e($s['shift_id']) ?>"><?= hr_e($shiftText($s)) ?></option><?php endforeach; ?></select></label>
      <label class="hr-field"><span>Work instead on (change of rest day, same week)</span><input type="date" name="other_date" min="<?= date('Y-m-d') ?>"></label>
      <label class="hr-field"><span>Swap with (swap only)</span><select name="swap_employee_id"><option value="">Select co-worker</option>
        <?php foreach ($coworkers as $c): ?><option value="<?= hr_e($c['employee_id']) ?>"><?= hr_e($c['name']) ?></option><?php endforeach; ?></select></label>
      <label class="hr-field"><span>Notes</span><textarea name="notes" rows="2" maxlength="1000" placeholder="Reason or details for the approver"></textarea></label>
      <p class="hr-muted" style="margin:0">To be absent without working another day, file leave instead.<?= $isApprover ? ' A request you file for someone else is approved at once.' : '' ?></p>
      <button class="ui-button ui-button-primary" type="submit">Submit request</button>
    </form>
  </aside>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
