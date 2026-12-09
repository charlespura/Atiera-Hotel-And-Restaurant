<?php
/**
 * hr3/leave/leave-type.php, drawn by app/Http/Controllers/Hr3/Leave/LeaveTypeController.php.
 *
 * Values from the controller: $balanceRules, $canEditTypes, $countRules, $editing, $rulesText, $types.
 */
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
        <label class="hr-field"><span>Balance</span><select name="balance_rule"><?= hr_options_map($balanceRules, $t['balance_rule']) ?></select></label>
        <label class="hr-field"><span>Count</span><select name="count_rule"><?= hr_options_map($countRules, $t['count_rule']) ?></select></label>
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
