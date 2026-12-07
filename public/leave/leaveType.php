<?php
/**
 * HR3 Leave types (leave.approve, department scope, can look). Only HR (leave.balance.manage for all departments)
 * adds, changes or deletes them. Each type's rules are read by app/Support/hr3/leave.php:
 *   balance_rule  yearly (needs a yearly balance), per_event (each time up to the days; maternity, paternity) or
 *                 none (leave without pay); count_rule work_days or calendar_days; months of service needed; most
 *                 times per employee; carry-over limit; attachment needed above N days; file N days ahead;
 *                 convertible (unused days paid in cash at year end, SIL).
 * A type with leave requests or used balances is kept for the record.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr3/leave.php';
if (!hr_scope_at_least('leave.approve', 'department')) {
    hr_forbidden();
}

$canEditTypes = hr_scope('leave.balance.manage') === 'all';
const LEAVE_BALANCE_RULES = ['yearly' => 'Yearly balance (given each year)', 'per_event' => 'Each time, up to the days (maternity, paternity)', 'none' => 'No balance (leave without pay)'];
const LEAVE_COUNT_RULES = ['work_days' => 'Work days only (rest days and holidays do not count)', 'calendar_days' => 'Calendar days (maternity, special leave for women)'];

/** The form's values, cleaned. */
function leave_type_from_post(): array
{
    $number = static fn (string $key): ?float => hr_in($key) !== '' ? max(0, (float) hr_in($key)) : null;
    return [
        'leave_name' => mb_substr(hr_in('leave_name'), 0, 100),
        'description' => mb_substr(hr_in('description'), 0, 1000),
        'max_days_per_year' => hr_in('max_days_per_year') !== '' ? max(0, (int) hr_in('max_days_per_year')) : null,
        'gender' => in_array(hr_in('gender'), ['Both', 'Male', 'Female'], true) ? hr_in('gender') : 'Both',
        'is_paid' => hr_in('is_paid', '1') === '0' ? 0 : 1,
        'balance_rule' => isset(LEAVE_BALANCE_RULES[hr_in('balance_rule')]) ? hr_in('balance_rule') : 'yearly',
        'count_rule' => isset(LEAVE_COUNT_RULES[hr_in('count_rule')]) ? hr_in('count_rule') : 'work_days',
        'min_service_months' => (int) ($number('min_service_months') ?? 0),
        'max_events' => $number('max_events') === null ? null : (int) $number('max_events'),
        'carry_over_max' => (float) ($number('carry_over_max') ?? 0),
        'convertible' => hr_in('convertible') !== '' ? 1 : 0,
        'attachment_after_days' => $number('attachment_after_days'),
        'notice_days' => (int) ($number('notice_days') ?? 0),
    ];
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = (int) hr_in('leave_type_id');
    if (!$canEditTypes) {
        hr_flash('danger', 'Only HR can change leave types.');
        hr_redirect(hr_self());
    }
    if ($action === 'save') {
        $type = leave_type_from_post();
        if ($type['leave_name'] === '') {
            hr_flash('danger', 'Leave name is required.');
            hr_redirect(hr_self(['edit' => $id ?: 'new']));
        }
        $columns = array_keys($type);
        $before = $id ? hr_one('SELECT * FROM leave_types WHERE leave_type_id = ?', [$id]) : null;
        if ($before) {
            hr_exec('UPDATE leave_types SET ' . implode(' = ?, ', $columns) . ' = ? WHERE leave_type_id = ?', [...array_values($type), $id]);
            app_audit('leave.type.update', ['description' => 'Changed the leave type ' . $type['leave_name'], 'details' => ['leave_type_id' => $id],
                'before' => array_intersect_key($before, $type), 'after' => $type]);
            hr_flash('success', 'Leave type updated.');
        } else {
            hr_exec('INSERT INTO leave_types (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($type));
            $id = (int) hr_db()->insert_id;
            app_audit('leave.type.create', ['description' => 'Added the leave type ' . $type['leave_name'], 'details' => ['leave_type_id' => $id]]);
            hr_flash('success', 'Leave type added. Give employees a balance in Credits and leave year when it needs one.');
        }
    }
    if ($action === 'delete') {
        $type = hr_one('SELECT * FROM leave_types WHERE leave_type_id = ?', [$id]);
        $inUse = (int) hr_val('SELECT (SELECT COUNT(*) FROM leave_requests WHERE leave_type_id = ?) + (SELECT COUNT(*) FROM employee_leave_balance WHERE leave_type_id = ? AND used_days > 0)', [$id, $id]);
        if (!$type) {
            hr_flash('danger', 'Leave type not found.');
        } elseif ($inUse > 0) {
            hr_flash('danger', 'This leave type has leave requests or used balances, so it is kept for the record.');
        } else {
            hr_exec('DELETE FROM leave_types WHERE leave_type_id = ?', [$id]);
            app_audit('leave.type.delete', ['description' => 'Deleted the leave type ' . $type['leave_name'], 'details' => ['leave_type_id' => $id]]);
            hr_flash('success', 'Leave type deleted.');
        }
    }
    hr_redirect(hr_self());
}

$types = hr_all('SELECT * FROM leave_types ORDER BY leave_type_id');
$edit = hr_get('edit');
$editing = $canEditTypes && $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM leave_types WHERE leave_type_id = ?', [(int) $edit])) : null;
$rulesText = static function (array $t): string {
    $parts = [$t['count_rule'] === 'calendar_days' ? 'Calendar days' : 'Work days'];
    if ((int) $t['min_service_months'] > 0) {
        $parts[] = (int) $t['min_service_months'] . ' months of service';
    }
    if ($t['max_events'] !== null) {
        $parts[] = 'up to ' . (int) $t['max_events'] . ' times';
    }
    if ((float) $t['carry_over_max'] > 0) {
        $parts[] = 'carry over ' . hr3_num((float) $t['carry_over_max']);
    }
    if ($t['attachment_after_days'] !== null) {
        $parts[] = (float) $t['attachment_after_days'] > 0 ? 'attachment above ' . hr3_num((float) $t['attachment_after_days']) . ' day(s)' : 'attachment needed';
    }
    if ((int) $t['notice_days'] > 0) {
        $parts[] = 'file ' . (int) $t['notice_days'] . ' days ahead';
    }
    if ((int) $t['convertible']) {
        $parts[] = 'cash at year end';
    }
    return implode(' · ', $parts);
};
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Leave types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Leave management', 'leave'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Leave types <small><?= $canEditTypes ? 'Click a name to change it' : 'Only HR changes leave types' ?></small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Leave type</th><th class="hr-num">Days</th><th>Balance</th><th>Rules</th><th>For</th><th>Paid</th><th></th></tr></thead><tbody>
    <?php foreach ($types as $t): ?>
      <tr>
        <td data-label="Leave type"><?= $canEditTypes ? '<a class="hr-link" href="' . hr_e(hr_self(['edit' => $t['leave_type_id']])) . '"><strong>' . hr_e($t['leave_name']) . '</strong></a>' : '<strong>' . hr_e($t['leave_name']) . '</strong>' ?>
          <?= $t['description'] ? '<br><small class="hr-muted">' . hr_e($t['description']) . '</small>' : '' ?></td>
        <td data-label="Days" class="hr-num"><?= $t['max_days_per_year'] !== null && (int) $t['max_days_per_year'] > 0 ? (int) $t['max_days_per_year'] : '—' ?></td>
        <td data-label="Balance"><?= hr_e(['yearly' => 'Yearly', 'per_event' => 'Each time', 'none' => 'None'][$t['balance_rule']] ?? $t['balance_rule']) ?></td>
        <td data-label="Rules"><small><?= hr_e($rulesText($t)) ?></small></td>
        <td data-label="For"><span class="hr-badge <?= $t['gender'] === 'Both' ? 'hr-badge-info' : 'hr-badge-purple' ?>"><?= hr_e($t['gender'] === 'Both' ? 'Everyone' : $t['gender']) ?></span></td>
        <td data-label="Paid"><span class="hr-badge <?= (int) $t['is_paid'] ? 'hr-badge-success' : 'hr-badge-danger' ?>"><?= (int) $t['is_paid'] ? 'Paid' : 'Unpaid' ?></span></td>
        <td data-label=""><?php if ($canEditTypes): ?>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="leave_type_id" value="<?= (int) $t['leave_type_id'] ?>">
            <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Delete <?= hr_e($t['leave_name']) ?>?" data-ui-confirm-message="A leave type with leave requests or used balances is kept for the record." data-ui-confirm-accept="Delete">Delete</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$types) {
        echo hr_empty(7, 'No leave types yet.');
    } ?>
    </tbody></table></div>
  </section>

  <?php if ($canEditTypes): ?>
  <aside class="hr-card">
    <?php if ($editing !== null): $t = $editing ?: ['gender' => 'Both', 'is_paid' => 1, 'balance_rule' => 'yearly', 'count_rule' => 'work_days']; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['leave_name']) : 'New leave type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="leave_type_id" value="<?= (int) ($t['leave_type_id'] ?? 0) ?>">
        <label class="hr-field"><span>Leave name</span><input name="leave_name" required maxlength="100" value="<?= hr_e($t['leave_name'] ?? '') ?>"></label>
        <label class="hr-field"><span>Days (per year, or each time for per-event leave; 0 = no limit)</span><input type="number" name="max_days_per_year" min="0" value="<?= hr_e($t['max_days_per_year'] ?? '') ?>"></label>
        <label class="hr-field"><span>For</span><select name="gender"><?= hr_options_map(['Both' => 'Everyone', 'Male' => 'Male employees', 'Female' => 'Female employees'], $t['gender']) ?></select></label>
        <label class="hr-field"><span>Paid</span><select name="is_paid"><?= hr_options_map(['1' => 'Yes (paid)', '0' => 'No (unpaid)'], (string) (int) $t['is_paid']) ?></select></label>
        <label class="hr-field"><span>Balance</span><select name="balance_rule"><?= hr_options_map(LEAVE_BALANCE_RULES, $t['balance_rule']) ?></select></label>
        <label class="hr-field"><span>Count</span><select name="count_rule"><?= hr_options_map(LEAVE_COUNT_RULES, $t['count_rule']) ?></select></label>
        <label class="hr-field"><span>Months of service needed</span><input type="number" name="min_service_months" min="0" value="<?= hr_e($t['min_service_months'] ?? '') ?>"></label>
        <label class="hr-field"><span>Most times per employee</span><input type="number" name="max_events" min="0" placeholder="No limit" value="<?= hr_e($t['max_events'] ?? '') ?>"></label>
        <label class="hr-field"><span>Carry over up to (days)</span><input type="number" name="carry_over_max" min="0" step="0.5" value="<?= hr_e(isset($t['carry_over_max']) ? hr3_num((float) $t['carry_over_max']) : '') ?>"></label>
        <label class="hr-field"><span>Attachment above (days)</span><input type="number" name="attachment_after_days" min="0" step="0.5" placeholder="Never" value="<?= hr_e(isset($t['attachment_after_days']) ? hr3_num((float) $t['attachment_after_days']) : '') ?>"></label>
        <label class="hr-field"><span>File ahead (days)</span><input type="number" name="notice_days" min="0" value="<?= hr_e($t['notice_days'] ?? '') ?>"></label>
        <label class="hr-field"><span>Description</span><textarea name="description" rows="2" maxlength="1000"><?= hr_e($t['description'] ?? '') ?></textarea></label>
        <label class="hr-check"><input type="checkbox" name="convertible" value="1" <?= !empty($t['convertible']) ? 'checked' : '' ?>> <span>Unused days paid in cash at year end (SIL)</span></label>
        <button class="ui-button ui-button-primary" type="submit">Save leave type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How leave types work</div>
      <ol class="hr-timeline">
        <li><strong>Yearly</strong> types need a balance that HR gives each year (vacation, sick, SIL).</li>
        <li><strong>Each time</strong> types allow up to their days on every request (maternity 105, paternity 7).</li>
        <li><strong>None</strong> needs no balance: leave without pay is deducted in payroll.</li>
        <li>Blackout dates and which types still work on them are set in Blackout dates.</li>
      </ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New leave type</a>
    <?php endif; ?>
  </aside>
  <?php endif; ?>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
