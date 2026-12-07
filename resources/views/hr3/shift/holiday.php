<?php
/**
 * hr3/shift/holiday.php, drawn by app/Http/Controllers/Hr3/Shift/HolidayController.php.
 *
 * Values from the controller: $canEdit, $editing, $holidayDefaults, $holidayValues, $holidays, $month, $next, $stats, $swatch, $tab, $tabs, $typeDefaults, $typeMap, $typeValues, $types, $year.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Holidays'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<div class="hr-grid hr-grid-4">
  <?= erp_stat('Holidays this year', (string) (int) ($stats['total'] ?? 0)) ?>
  <?= erp_stat('This month', (string) (int) ($stats['this_month'] ?? 0)) ?>
  <?= erp_stat('Upcoming', (string) (int) ($stats['upcoming'] ?? 0)) ?>
  <?= erp_stat('Next holiday', $next ? hr_date($next['holiday_date']) : '—', $next ? $next['holiday_name'] . ' · in ' . (int) $next['days'] . ' day(s)' : '') ?>
</div>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4 flex-wrap"><div class="hr-card-title"><?= $tab === 'types' ? 'Holiday types' : 'Holidays of ' . $year ?>
      <?php if ($canEdit && $tab === 'holidays'): ?><small>
        <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="copy_recurring"><input type="hidden" name="year" value="<?= $year ?>">
          <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Copy recurring holidays to <?= $year + 1 ?>?" data-ui-confirm-message="Fixed-date recurring holidays of <?= $year ?> are copied to <?= $year + 1 ?>. Holidays that already exist there are skipped." data-ui-confirm-accept="Copy holidays">Copy recurring to <?= $year + 1 ?></button></form></small><?php endif; ?></div>
      <?php if ($canEdit): ?><a class="ui-button ui-button-primary" href="<?= hr_e($tab === 'types' ? hr_self(['tab' => 'types', 'edit' => 'new']) : hr_self(['edit' => 'new', 'year' => $year])) ?>"<?= $tab === 'types' ? hr_edit_attrs('holidayTypeModal', 'Add holiday type', $typeValues($typeDefaults)) : hr_edit_attrs('holidayModal', 'Add holiday', $holidayValues($holidayDefaults)) ?>><?= $tab === 'types' ? 'Add holiday type' : 'Add holiday' ?></a><?php endif; ?></div>
    <?= erp_tabs($tabs, $tab, ['year' => $year]) ?>

    <?php if ($tab === 'holidays'): ?>
      <form method="get" class="hr-filters"><input type="hidden" name="tab" value="holidays">
        <label class="hr-field"><span>Year</span><select name="year" onchange="this.form.submit()"><?= hr_options(range((int) date('Y') + 1, (int) date('Y') - 3), $year) ?></select></label>
        <label class="hr-field"><span>Month</span><select name="month" onchange="this.form.submit()">
          <?= hr_options_map(array_combine(range(1, 12), array_map(static fn ($m) => date('F', mktime(0, 0, 0, $m, 1)), range(1, 12))), $month ?: '', true, 'All months') ?></select></label>
      </form>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Holiday</th><th>Date</th><th>Type</th><th>Pay</th><th>Recurring</th><th>Status</th><th></th></tr></thead><tbody>
      <?php foreach ($holidays as $h): ?>
        <tr>
          <td data-label="Holiday"><?= $canEdit ? '<a class="hr-link" href="' . hr_e(hr_self(['edit' => $h['holiday_id'], 'year' => $year])) . '"' . hr_edit_attrs('holidayModal', 'Edit holiday: ' . $h['holiday_name'], $holidayValues($h)) . '><strong>' . hr_e($h['holiday_name']) . '</strong></a>' : '<strong>' . hr_e($h['holiday_name']) . '</strong>' ?>
            <?= $h['description'] ? '<br><small class="hr-muted">' . hr_e($h['description']) . '</small>' : '' ?></td>
          <td data-label="Date" data-order="<?= hr_e($h['holiday_date']) ?>"><?= hr_e(hr_date($h['holiday_date'])) ?><br><small class="hr-muted"><?= date('l', strtotime($h['holiday_date'])) ?></small></td>
          <td data-label="Type"><?= $swatch((string) $h['color_code']) . hr_e($h['type_name']) ?></td>
          <td data-label="Pay"><?= hr_e(['regular' => 'Regular +100%', 'special' => 'Special +30%', 'none' => 'Normal'][$h['pay_rule']] ?? '—') ?><?= (int) $h['type_is_paid'] ? '' : ' · unpaid' ?></td>
          <td data-label="Recurring"><?= (int) $h['is_recurring_yearly'] ? 'Every year' : 'This year' ?></td>
          <td data-label="Status"><?= hr_badge($h['status']) ?></td>
          <td data-label=""><?php if ($canEdit): ?><div class="hr-actions">
            <a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($h['holiday_name']) ?>" title="Edit <?= hr_e($h['holiday_name']) ?>" href="<?= hr_e(hr_self(['edit' => $h['holiday_id'], 'year' => $year])) ?>"<?= hr_edit_attrs('holidayModal', 'Edit holiday: ' . $h['holiday_name'], $holidayValues($h)) ?>></a>
            <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete_holiday"><input type="hidden" name="holiday_id" value="<?= hr_e($h['holiday_id']) ?>">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($h['holiday_name']) ?>?" data-ui-confirm-message="The holiday on <?= hr_e(hr_date($h['holiday_date'])) ?> will be deleted. Payroll no longer pays it as a holiday." data-ui-confirm-accept="Delete">Delete</button></form>
          </div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$holidays) {
          echo hr_empty(7, "No holidays in $year" . ($month ? ' for ' . date('F', mktime(0, 0, 0, $month, 1)) : '') . '.');
      } ?>
      </tbody></table></div>
    <?php else: ?>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Pay rule</th><th>Paid</th><th class="hr-num">Holidays</th><th></th></tr></thead><tbody>
      <?php foreach ($types as $t): ?>
        <tr>
          <td data-label="Type"><?= $swatch((string) $t['color_code']) ?><?= $canEdit ? '<a class="hr-link" href="' . hr_e(hr_self(['tab' => 'types', 'edit' => $t['holiday_type_id']])) . '"' . hr_edit_attrs('holidayTypeModal', 'Edit holiday type: ' . $t['type_name'], $typeValues($t)) . '><strong>' . hr_e($t['type_name']) . '</strong></a>' : '<strong>' . hr_e($t['type_name']) . '</strong>' ?>
            <?= $t['description'] ? '<br><small class="hr-muted">' . hr_e($t['description']) . '</small>' : '' ?></td>
          <td data-label="Pay rule"><?= hr_e(HOLIDAY_PAY_RULES[$t['pay_rule']] ?? $t['pay_rule']) ?></td>
          <td data-label="Paid"><span class="hr-badge <?= (int) $t['is_paid'] ? 'hr-badge-success' : 'hr-badge-danger' ?>"><?= (int) $t['is_paid'] ? 'Paid' : 'Unpaid' ?></span></td>
          <td data-label="Holidays" class="hr-num"><?= (int) $t['used'] ?></td>
          <td data-label=""><?php if ($canEdit): ?><div class="hr-actions">
            <a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($t['type_name']) ?>" title="Edit <?= hr_e($t['type_name']) ?>" href="<?= hr_e(hr_self(['tab' => 'types', 'edit' => $t['holiday_type_id']])) ?>"<?= hr_edit_attrs('holidayTypeModal', 'Edit holiday type: ' . $t['type_name'], $typeValues($t)) ?>></a>
            <?php if (!(int) $t['used']): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete_type"><input type="hidden" name="type_id" value="<?= hr_e($t['holiday_type_id']) ?>">
              <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($t['type_name']) ?>?" data-ui-confirm-message="The holiday type will be deleted." data-ui-confirm-accept="Delete">Delete</button></form><?php endif; ?>
          </div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$types) {
          echo hr_empty(5, 'No holiday types yet.');
      } ?>
      </tbody></table></div>
    <?php endif; ?>
  </section>

  <?php if ($canEdit): ?>
  <aside class="hr-card">
      <div class="hr-card-title">How holidays work</div>
      <ol class="hr-timeline">
        <li>A holiday's <strong>type</strong> sets how payroll pays work on that day.</li>
        <li><strong>Recurring</strong> holidays keep their date; copy them to next year in one step.</li>
        <li>Holidays that move each year are added from the proclamation.</li>
      </ol>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
<?php if ($canEdit && $tab === 'types'): $t = $editing ?: $typeDefaults; ?>
<?php hr_edit_modal_open('holidayTypeModal', $editing ? 'Edit holiday type: ' . $editing['type_name'] : 'Add holiday type', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_type"><input type="hidden" name="type_id" value="<?= hr_e($t['holiday_type_id'] ?? '') ?>">
  <label class="hr-field"><span>Type name</span><input name="type_name" required maxlength="100" value="<?= hr_e($t['type_name'] ?? '') ?>"></label>
  <label class="hr-field"><span>Pay rule (how payroll pays work on the day)</span><select name="pay_rule"><?= hr_options_map(HOLIDAY_PAY_RULES, $t['pay_rule']) ?></select></label>
  <label class="hr-field"><span>Color</span><input type="color" name="color_code" value="<?= hr_e($t['color_code']) ?>"></label>
  <label class="hr-field"><span>Description</span><textarea name="description" rows="2" maxlength="1000"><?= hr_e($t['description'] ?? '') ?></textarea></label>
  <label class="hr-check"><input type="checkbox" name="is_paid" value="1" <?= (int) $t['is_paid'] ? 'checked' : '' ?>> <span>Paid holiday</span></label>
  <?= hr_edit_modal_footer(hr_self(['tab' => 'types']), 'Save holiday type') ?>
</form>
<?php hr_edit_modal_close();
elseif ($canEdit): $h = $editing ?: $holidayDefaults; ?>
<?php hr_edit_modal_open('holidayModal', $editing ? 'Edit holiday: ' . $editing['holiday_name'] : 'Add holiday', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save_holiday"><input type="hidden" name="holiday_id" value="<?= hr_e($h['holiday_id'] ?? '') ?>">
  <label class="hr-field"><span>Holiday name</span><input name="holiday_name" required maxlength="200" value="<?= hr_e($h['holiday_name'] ?? '') ?>"></label>
  <div class="hr-form-row">
    <label class="hr-field"><span>Date</span><input type="date" name="holiday_date" required value="<?= hr_e($h['holiday_date'] ?? '') ?>"></label>
    <label class="hr-field"><span>Type · <a class="hr-link" href="<?= hr_e(app_url('/hr3/shift/holiday.php?tab=types')) ?>">Manage types</a></span><select name="holiday_type_id" required><?= hr_options_map($typeMap, $h['holiday_type_id'], true, 'Select type…') ?></select></label>
  </div>
  <label class="hr-field"><span>Status</span><select name="status"><?= hr_options(['Active', 'Inactive'], $h['status']) ?></select></label>
  <label class="hr-field"><span>Description</span><textarea name="description" rows="2" maxlength="1000"><?= hr_e($h['description'] ?? '') ?></textarea></label>
  <label class="hr-check"><input type="checkbox" name="is_recurring_yearly" value="1" <?= (int) $h['is_recurring_yearly'] ? 'checked' : '' ?>> <span>Same date every year (copied with Copy recurring)</span></label>
  <?= hr_edit_modal_footer(hr_self(['year' => $year]), 'Save holiday') ?>
</form>
<?php hr_edit_modal_close(); endif; ?>
</body>
</html>
