<?php
/**
 * adm/administrative/legal.php, drawn by app/Http/Controllers/Adm/Administrative/LegalController.php.
 *
 * Values from the controller: $attention, $canManage, $departments, $documents, $editing, $legalTypes, $list, $notes, $pill, $showClosed, $type, $view.
 */
?>
<!DOCTYPE html>
<html lang="en">
<?php $legalHeading = 'Legal | ' . ($view ? $view['title'] : 'Legal items'); ?>
<head><?php hr_head($legalHeading); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open($legalHeading, 'adm_legal'); ?>

<?php if ($view): [$label, $tone] = legal_expiry($view); ?>
  <p><a class="hr-link" href="<?= hr_e(hr_self()) ?>">← All legal items</a></p>
  <div class="hr-split">
    <section class="hr-card">
      <div class="hr-card-title"><span><?= hr_e($view['title']) ?> <?= hr_badge($view['type']) ?></span><span class="hr-badge hr-badge-<?= $tone ?: 'neutral' ?>"><?= hr_e($label) ?></span></div>
      <dl class="hr-kv">
        <?php if ($view['counterparty']): ?><dt><?= $view['type'] === 'Case' ? 'Other party' : ($view['type'] === 'Permit' ? 'Issuing agency' : 'Supplier / party') ?></dt><dd><?= hr_e($view['counterparty']) ?></dd><?php endif; ?>
        <?php if ($view['reference_no']): ?><dt>Reference no.</dt><dd><?= hr_e($view['reference_no']) ?></dd><?php endif; ?>
        <dt>Department</dt><dd><?= hr_e($view['department_name'] ?? 'Company-wide') ?></dd>
        <dt><?= $view['type'] === 'Case' ? 'Filed' : 'Start' ?></dt><dd><?= hr_date($view['start_date']) ?: '—' ?></dd>
        <dt><?= $view['type'] === 'Case' ? 'Deadline' : 'End / expiry' ?></dt><dd><?= hr_date($view['end_date']) ?: '—' ?></dd>
        <?php if ($view['amount'] !== null): ?><dt>Value</dt><dd><?= hr_money($view['amount']) ?></dd><?php endif; ?>
        <?php if ($view['next_action']): ?><dt>Next action</dt><dd><?= hr_e($view['next_action']) ?><?= $view['next_action_date'] ? ' · ' . hr_date($view['next_action_date']) : '' ?></dd><?php endif; ?>
        <?php if ($view['document_title']): ?><dt>Document</dt><dd><a class="hr-link" href="<?= hr_e(app_url('/adm/administrative/records.php?id=' . rawurlencode($view['document_id']))) ?>"><?= hr_e($view['document_title']) ?></a></dd><?php endif; ?>
        <dt>Owner</dt><dd><?= hr_e($view['owner_name']) ?></dd>
      </dl>
      <?php if ($canManage): ?>
        <form method="post" class="hr-actions" style="margin-top:14px"><?= hr_csrf_field() ?><input type="hidden" name="matter_id" value="<?= hr_e($view['matter_id']) ?>">
          <a class="ui-button ui-button-secondary" data-ui-action="edit" href="<?= hr_e(hr_self(['edit' => $view['matter_id']])) ?>">Edit</a>
          <button class="ui-button ui-button-secondary" name="action" value="<?= $view['status'] === 'Open' ? 'close' : 'reopen' ?>"><?= $view['status'] === 'Open' ? ($view['type'] === 'Case' ? 'Close case' : 'Mark closed') : 'Reopen' ?></button>
        </form>
      <?php endif; ?>
    </section>
    <aside class="hr-card">
      <div class="hr-card-title">Notes and updates</div>
      <?php if ($canManage): ?>
        <form method="post" class="hr-form" style="margin-bottom:14px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="note"><input type="hidden" name="matter_id" value="<?= hr_e($view['matter_id']) ?>">
          <label class="hr-field"><span>Add a note</span><textarea name="note" rows="2" required placeholder="For example: hearing moved to Dec 5; renewal filed"></textarea></label>
          <button class="ui-button ui-button-primary" type="submit">Add note</button></form>
      <?php endif; ?>
      <ol class="hr-timeline"><?php foreach ($notes as $n): ?><li><?= nl2br(hr_e($n['note'])) ?><time><?= hr_e($n['created_by_name']) ?> · <?= hr_datetime($n['created_at']) ?></time></li><?php endforeach; ?></ol>
      <?php if (!$notes): ?><p class="hr-muted">No notes yet.</p><?php endif; ?>
    </aside>
  </div>
<?php else: ?>
<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Legal <small><?= $attention ?> need attention (expired or within 30 days)</small></div>
    <div class="hr-actions" style="margin-bottom:14px"><?= $pill('', 'All') ?><?php foreach ($legalTypes as $value) {
        echo $pill($value, $value);
    } ?>
      <a class="ui-action" href="<?= hr_e(hr_self(array_filter(['type' => $type, 'closed' => $showClosed ? '' : '1']))) ?>"><?= $showClosed ? 'Hide closed' : 'Show closed' ?></a></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Title</th><th>Type</th><th>Party / agency</th><th>End / deadline</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($list as $m): [$label, $tone] = legal_expiry($m); ?>
      <tr><td data-label="Title"><strong><?= hr_e($m['title']) ?></strong><?= $m['reference_no'] ? '<br><small class="hr-muted">' . hr_e($m['reference_no']) . '</small>' : '' ?></td>
        <td data-label="Type"><?= hr_e($m['type']) ?><br><small class="hr-muted"><?= hr_e($m['department_name'] ?? 'Company-wide') ?></small></td>
        <td data-label="Party"><?= hr_e($m['counterparty'] ?? '—') ?></td>
        <td data-label="End"><?= $m['end_date'] ? hr_date($m['end_date']) : '—' ?><?= $m['next_action'] ? '<br><small class="hr-muted">Next: ' . hr_e($m['next_action']) . ($m['next_action_date'] ? ' · ' . hr_date($m['next_action_date']) : '') . '</small>' : '' ?></td>
        <td data-label="Status"><span class="hr-badge hr-badge-<?= $tone ?: 'neutral' ?>"><?= hr_e($label) ?></span></td>
        <td data-label=""><a class="ui-action ui-action-view" href="<?= hr_e(hr_self(['id' => $m['matter_id']])) ?>">Open</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$list) {
        echo hr_empty(6, 'Nothing here yet.');
    } ?>
    </tbody></table></div>
  </section>
  <?php if ($canManage): $m = $editing ?? []; ?>
  <aside class="hr-card">
    <div class="hr-card-title"><?= $editing ? 'Edit' : 'Add a contract, permit or case' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="matter_id" value="<?= hr_e($m['matter_id'] ?? '') ?>">
      <label class="hr-field"><span>Type<?php if (hr_scope('legal.manage') === 'all'): ?> · <a class="hr-link" href="<?= hr_e(app_url('/shared/settings/configurable-types.php?group=legal_type')) ?>">Manage types</a><?php endif; ?></span><select name="type"><?= hr_options($legalTypes, $m['type'] ?? 'Contract') ?></select></label>
      <label class="hr-field"><span>Title</span><input name="title" required maxlength="200" value="<?= hr_e($m['title'] ?? '') ?>" placeholder="For example: Sanitary permit 2026"></label>
      <label class="hr-field"><span>LOG1 supplier (contracts)</span><select name="supplier_id"><?= hr_options_map(['' => 'Not a supplier'] + array_column(hr_all("SELECT supplier_id, name FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name"), 'name', 'supplier_id'), $m['supplier_id'] ?? '') ?></select><small class="hr-muted">Shows the contract on the supplier's page in Logistics.</small></label>
      <label class="hr-field"><span>Party / agency</span><input name="counterparty" maxlength="200" value="<?= hr_e($m['counterparty'] ?? '') ?>" placeholder="Supplier, city hall office, complainant…"></label>
      <label class="hr-field"><span>Reference no.</span><input name="reference_no" maxlength="100" value="<?= hr_e($m['reference_no'] ?? '') ?>"></label>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map(['' => 'Company-wide'] + $departments, $m['department_id'] ?? '') ?></select></label>
      <label class="hr-field"><span>Start / filed</span><input type="date" name="start_date" value="<?= hr_e($m['start_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>End / expiry / deadline</span><input type="date" name="end_date" value="<?= hr_e($m['end_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>Contract value (optional)</span><input type="number" step="0.01" min="0" name="amount" value="<?= hr_e($m['amount'] ?? '') ?>"></label>
      <label class="hr-field"><span>Next action</span><input name="next_action" maxlength="255" value="<?= hr_e($m['next_action'] ?? '') ?>" placeholder="For example: file renewal, hearing"></label>
      <label class="hr-field"><span>Next action date</span><input type="date" name="next_action_date" value="<?= hr_e($m['next_action_date'] ?? '') ?>"></label>
      <label class="hr-field"><span>Linked document</span><select name="document_id"><?= hr_options_map(['' => 'None'] + $documents, $m['document_id'] ?? '') ?></select><small class="hr-muted">Upload the file in Documents and records first.</small></label>
      <?php if (!$editing): ?><label class="hr-field"><span>First note (optional)</span><textarea name="note" rows="2"></textarea></label><?php endif; ?>
      <button class="ui-button ui-button-primary" type="submit">Save</button>
      <?php if ($editing): ?><a class="hr-link" href="<?= hr_e(hr_self(['id' => $editing['matter_id']])) ?>">Cancel</a><?php endif; ?>
    </form>
  </aside>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
