<?php
/**
 * hr3/leave/blackouts.php, drawn by app/Http/Controllers/Hr3/Leave/BlackoutsController.php.
 *
 * Values from the controller: $departments, $rows, $types.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave blackout dates'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<div class="hr-split hr-split-form">
  <div>
    <section class="hr-card">
      <div class="hr-card-title">Blackout dates <small>Planned leave cannot be filed on these days</small></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Name</th><th>Dates</th><th>For</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $b): ?>
        <tr><td data-label="Name"><strong><?= hr_e($b['name']) ?></strong><?= $b['end_date'] < date('Y-m-d') ? ' <span class="hr-badge hr-badge-neutral">Past</span>' : '' ?></td>
          <td data-label="Dates"><?= hr_e(hr3n_dates_text($b['start_date'], $b['end_date'])) ?></td>
          <td data-label="For"><?= hr_e($b['department_name'] ?? 'Everyone') ?></td>
          <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="blackout_id" value="<?= (int) $b['blackout_id'] ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove this blackout?" data-ui-confirm-accept="Remove">Remove</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows) {
          echo hr_empty(4, 'No blackout dates. Add the hotel\'s peak dates on the right.');
      } ?>
      </tbody></table></div>
    </section>

    <section class="hr-card">
      <div class="hr-card-title">Leave that can still be filed on blackout dates <small><?php if (hr_scope('leave.balance.manage') === 'all'): ?><a class="hr-link" href="<?= hr_e(app_url('/hr3/leave/leave-type.php')) ?>">Manage types</a> · <?php endif; ?>Leave nobody can plan</small></div>
      <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="exempt">
        <div class="hr-actions" style="gap:16px">
          <?php foreach ($types as $t): ?>
            <label class="hr-check"><input type="checkbox" name="exempt[]" value="<?= (int) $t['leave_type_id'] ?>" <?= (int) $t['ignores_blackout'] ? 'checked' : '' ?>> <span><?= hr_e($t['leave_name']) ?></span></label>
          <?php endforeach; ?>
        </div>
        <p style="margin-top:12px"><button class="ui-button ui-button-primary" type="submit">Save</button></p>
      </form>
    </section>
  </div>

  <aside class="hr-card">
    <div class="hr-card-title">Add a blackout</div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="add">
      <label class="hr-field"><span>Name</span><input name="name" maxlength="120" required placeholder="For example: Christmas and New Year peak"></label>
      <label class="hr-field"><span>From</span><input type="date" name="start_date" required></label>
      <label class="hr-field"><span>To</span><input type="date" name="end_date" required></label>
      <label class="hr-field"><span>For</span><select name="department_id"><option value="">Everyone</option>
        <?php foreach ($departments as $d): ?><option value="<?= hr_e($d['department_id']) ?>"><?= hr_e($d['name']) ?></option><?php endforeach; ?></select></label>
      <button class="ui-button ui-button-primary" type="submit">Add blackout</button>
    </form>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
