<?php
/**
 * HR3 Holidays (schedule.manage, department scope, can look). Holidays are company-wide: only HR (schedule.manage
 * for all departments) adds, changes or deletes them and their types.
 *   A holiday type's pay rule is how payroll pays work on that day (app/Support/hr4.php): regular +100%,
 *   special +30%, none = a normal day.
 *   Copy recurring: the fixed-date recurring holidays of a year are copied to the next year. Holidays that move
 *   every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) are entered from the proclamation.
 *   A holiday type used by holidays is kept.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
require_once APP_ROOT . '/app/Support/fin.php'; // erp_tabs(), erp_stat()
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
$canEdit = hr_scope('schedule.manage') === 'all';
const HOLIDAY_PAY_RULES = ['regular' => 'Regular holiday (+100% for work)', 'special' => 'Special day (+30% for work)', 'none' => 'Normal day (no premium)'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if (!$canEdit) {
        hr_flash('danger', 'Only HR can change holidays.');
        hr_redirect(hr_self());
    }
    $userId = (string) ($_SESSION['user_id'] ?? '');

    if ($action === 'copy_recurring') {
        $fromYear = (int) hr_in('year');
        $copied = 0;
        $rows = hr_all("SELECT holiday_type_id, holiday_name, holiday_date, description FROM holidays
                         WHERE is_recurring_yearly = 1 AND status = 'Active' AND YEAR(holiday_date) = ?", [$fromYear]);
        foreach ($rows as $h) {
            $next = ($fromYear + 1) . substr($h['holiday_date'], 4);
            if (!checkdate((int) substr($next, 5, 2), (int) substr($next, 8, 2), $fromYear + 1)) {
                continue; // February 29
            }
            $copied += hr_exec(
                "INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by)
                                SELECT UUID(), ?, ?, ?, ?, 1, 'Active', ? FROM DUAL
                                 WHERE NOT EXISTS (SELECT 1 FROM holidays WHERE holiday_name = ? AND YEAR(holiday_date) = ?)",
                [$h['holiday_type_id'], $h['holiday_name'], $next, $h['description'], $userId, $h['holiday_name'], $fromYear + 1]
            );
        }
        app_audit('schedule.holiday.copy', ['description' => "Copied $copied recurring holiday(s) from $fromYear to " . ($fromYear + 1)]);
        hr_flash('success', "$copied holiday(s) copied to " . ($fromYear + 1) . '. Add the holidays that move every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) from the proclamation.');
        hr_redirect(hr_self(['year' => $fromYear + 1]));
    }

    if ($action === 'save_holiday') {
        $id = hr_in('holiday_id');
        $row = [
            'holiday_type_id' => hr_in('holiday_type_id'),
            'holiday_name' => mb_substr(hr_in('holiday_name'), 0, 200),
            'holiday_date' => hr_date_in('holiday_date'),
            'description' => mb_substr(hr_in('description'), 0, 1000),
            'is_recurring_yearly' => hr_in('is_recurring_yearly') !== '' ? 1 : 0,
            'status' => hr_in('status') === 'Inactive' ? 'Inactive' : 'Active',
        ];
        $before = $id !== '' ? hr_one('SELECT * FROM holidays WHERE holiday_id = ?', [$id]) : null;
        if ($row['holiday_name'] === '' || !$row['holiday_date'] || !hr_val('SELECT 1 FROM holiday_types WHERE holiday_type_id = ?', [$row['holiday_type_id']])) {
            hr_flash('danger', 'Enter the holiday name, date and type.');
            hr_redirect(hr_self(['edit' => $before ? $id : 'new']));
        }
        if ($before) {
            hr_exec('UPDATE holidays SET holiday_type_id = ?, holiday_name = ?, holiday_date = ?, description = ?, is_recurring_yearly = ?, status = ? WHERE holiday_id = ?', [...array_values($row), $id]);
            app_audit('schedule.holiday.update', ['description' => 'Changed the holiday ' . $row['holiday_name'], 'details' => ['holiday_id' => $id],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            hr_flash('success', 'Holiday updated.');
        } else {
            hr_exec('INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by) VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?)', [...array_values($row), $userId]);
            app_audit('schedule.holiday.create', ['description' => 'Added the holiday ' . $row['holiday_name'] . ' on ' . $row['holiday_date']]);
            hr_flash('success', 'Holiday added.');
        }
        hr_redirect(hr_self(['year' => substr($row['holiday_date'], 0, 4)]));
    }

    if ($action === 'delete_holiday') {
        $h = hr_one('SELECT * FROM holidays WHERE holiday_id = ?', [hr_in('holiday_id')]);
        if ($h) {
            hr_exec('DELETE FROM holidays WHERE holiday_id = ?', [$h['holiday_id']]);
            app_audit('schedule.holiday.delete', ['description' => 'Deleted the holiday ' . $h['holiday_name'] . ' on ' . $h['holiday_date']]);
            hr_flash('success', 'Holiday deleted.');
        }
        hr_redirect(hr_self(['year' => $h ? substr($h['holiday_date'], 0, 4) : null]));
    }

    if ($action === 'save_type') {
        $id = hr_in('type_id');
        $color = hr_in('color_code');
        $row = [
            'type_name' => mb_substr(hr_in('type_name'), 0, 100),
            'description' => mb_substr(hr_in('description'), 0, 1000),
            'color_code' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#3b82f6',
            'is_paid' => hr_in('is_paid') !== '' ? 1 : 0,
            'pay_rule' => isset(HOLIDAY_PAY_RULES[hr_in('pay_rule')]) ? hr_in('pay_rule') : 'none',
        ];
        $before = $id !== '' ? hr_one('SELECT * FROM holiday_types WHERE holiday_type_id = ?', [$id]) : null;
        if ($row['type_name'] === '') {
            hr_flash('danger', 'Type name is required.');
            hr_redirect(hr_self(['tab' => 'types', 'edit' => $before ? $id : 'new']));
        }
        if ($before) {
            hr_exec('UPDATE holiday_types SET type_name = ?, description = ?, color_code = ?, is_paid = ?, pay_rule = ? WHERE holiday_type_id = ?', [...array_values($row), $id]);
            app_audit('schedule.holiday_type.update', ['description' => 'Changed the holiday type ' . $row['type_name'], 'details' => ['holiday_type_id' => $id],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            hr_flash('success', 'Holiday type updated.');
        } else {
            hr_exec('INSERT INTO holiday_types (holiday_type_id, type_name, description, color_code, is_paid, pay_rule) VALUES (UUID(), ?, ?, ?, ?, ?)', array_values($row));
            app_audit('schedule.holiday_type.create', ['description' => 'Added the holiday type ' . $row['type_name']]);
            hr_flash('success', 'Holiday type added.');
        }
        hr_redirect(hr_self(['tab' => 'types']));
    }

    if ($action === 'delete_type') {
        $t = hr_one('SELECT * FROM holiday_types WHERE holiday_type_id = ?', [hr_in('type_id')]);
        if (!$t) {
            hr_flash('danger', 'Holiday type not found.');
        } elseif (hr_val('SELECT 1 FROM holidays WHERE holiday_type_id = ? LIMIT 1', [$t['holiday_type_id']])) {
            hr_flash('danger', 'This holiday type is used by holidays, so it is kept. Change or delete those holidays first.');
        } else {
            hr_exec('DELETE FROM holiday_types WHERE holiday_type_id = ?', [$t['holiday_type_id']]);
            app_audit('schedule.holiday_type.delete', ['description' => 'Deleted the holiday type ' . $t['type_name']]);
            hr_flash('success', 'Holiday type deleted.');
        }
        hr_redirect(hr_self(['tab' => 'types']));
    }
    hr_redirect(hr_self());
}

$year = (int) hr_get('year', date('Y'));
$year = $year >= 2000 && $year <= 2100 ? $year : (int) date('Y');
$month = (int) hr_get('month');
$types = hr_all('SELECT t.*, (SELECT COUNT(*) FROM holidays h WHERE h.holiday_type_id = t.holiday_type_id) AS used FROM holiday_types t ORDER BY t.type_name');
$typeMap = array_column($types, 'type_name', 'holiday_type_id');
$holidays = hr_all('SELECT h.*, t.type_name, t.color_code, t.is_paid AS type_is_paid, t.pay_rule FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                     WHERE YEAR(h.holiday_date) = ?' . ($month >= 1 && $month <= 12 ? ' AND MONTH(h.holiday_date) = ' . $month : '') . ' ORDER BY h.holiday_date', [$year]);
$stats = hr_one("SELECT COUNT(*) AS total, COALESCE(SUM(MONTH(holiday_date) = MONTH(CURDATE())), 0) AS this_month,
                        COALESCE(SUM(holiday_date >= CURDATE() AND status = 'Active'), 0) AS upcoming
                   FROM holidays WHERE YEAR(holiday_date) = YEAR(CURDATE())") ?: [];
$next = hr_one("SELECT h.holiday_name, h.holiday_date, DATEDIFF(h.holiday_date, CURDATE()) AS days FROM holidays h WHERE h.holiday_date >= CURDATE() AND h.status = 'Active' ORDER BY h.holiday_date LIMIT 1");

$tabs = ['holidays' => ['Holidays', count($holidays)], 'types' => ['Holiday types', count($types)]];
$tab = erp_current_tab($tabs);
$edit = hr_get('edit');
$editing = null;
if ($canEdit && $edit !== '') {
    $editing = $edit === 'new' ? [] : ($tab === 'types' ? hr_one('SELECT * FROM holiday_types WHERE holiday_type_id = ?', [$edit]) : hr_one('SELECT * FROM holidays WHERE holiday_id = ?', [$edit]));
}
// Values for the edit modals (hr_edit_attrs).
$holidayDefaults = ['status' => 'Active', 'is_recurring_yearly' => 0, 'holiday_type_id' => ''];
$typeDefaults = ['color_code' => '#3b82f6', 'is_paid' => 1, 'pay_rule' => 'none'];
$holidayValues = static fn (array $h): array => ['holiday_id' => $h['holiday_id'] ?? '', 'holiday_name' => $h['holiday_name'] ?? '', 'holiday_date' => $h['holiday_date'] ?? '',
    'holiday_type_id' => $h['holiday_type_id'], 'status' => $h['status'], 'description' => $h['description'] ?? '', 'is_recurring_yearly' => (int) $h['is_recurring_yearly'],
    '__labels' => ['holiday_type_id' => $h['type_name'] ?? '']];
$typeValues = static fn (array $t): array => ['type_id' => $t['holiday_type_id'] ?? '', 'type_name' => $t['type_name'] ?? '', 'pay_rule' => $t['pay_rule'],
    'color_code' => $t['color_code'], 'description' => $t['description'] ?? '', 'is_paid' => (int) $t['is_paid']];
$swatch = static fn (string $color): string => '<span aria-hidden="true" style="display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;background:' . hr_e(preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#94a3b8') . '"></span>';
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
    <label class="hr-field"><span>Type · <a class="hr-link" href="<?= hr_e(app_url('/shift/holiday.php?tab=types')) ?>">Manage types</a></span><select name="holiday_type_id" required><?= hr_options_map($typeMap, $h['holiday_type_id'], true, 'Select type…') ?></select></label>
  </div>
  <label class="hr-field"><span>Status</span><select name="status"><?= hr_options(['Active', 'Inactive'], $h['status']) ?></select></label>
  <label class="hr-field"><span>Description</span><textarea name="description" rows="2" maxlength="1000"><?= hr_e($h['description'] ?? '') ?></textarea></label>
  <label class="hr-check"><input type="checkbox" name="is_recurring_yearly" value="1" <?= (int) $h['is_recurring_yearly'] ? 'checked' : '' ?>> <span>Same date every year (copied with Copy recurring)</span></label>
  <?= hr_edit_modal_footer(hr_self(['year' => $year]), 'Save holiday') ?>
</form>
<?php hr_edit_modal_close(); endif; ?>
</body>
</html>
