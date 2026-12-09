<?php
/**
 * hr3/shift/status-type.php, drawn by app/Http/Controllers/Hr3/Shift/StatusTypeController.php.
 *
 * Values from the controller: $editing, $isSystem, $statusValues, $statuses.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Shift request statuses'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Shift and schedule', 'shift'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Shift request statuses</div>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>"<?= hr_edit_attrs('statusModal', 'Add status', $statusValues(['is_active' => 1, 'status_name' => ''])) ?>>Add status</a></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Status</th><th>Description</th><th>Active</th><th class="hr-num">Requests</th><th></th></tr></thead><tbody>
    <?php foreach ($statuses as $s): ?>
      <tr>
        <td data-label="Status"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $s['status_id']])) ?>"<?= hr_edit_attrs('statusModal', 'Edit status: ' . $s['status_name'], $statusValues($s)) ?>><?= hr_badge(ucfirst($s['status_name'])) ?></a>
          <?= $isSystem($s) ? '<small class="hr-muted">built in</small>' : '' ?></td>
        <td data-label="Description"><?= hr_e($s['description'] ?: '—') ?></td>
        <td data-label="Active"><?= hr_badge((int) $s['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Requests" class="hr-num"><?= (int) $s['used'] ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($s['status_name']) ?>" title="Edit <?= hr_e($s['status_name']) ?>" href="<?= hr_e(hr_self(['edit' => $s['status_id']])) ?>"<?= hr_edit_attrs('statusModal', 'Edit status: ' . $s['status_name'], $statusValues($s)) ?>></a><?php if (!$isSystem($s)): ?>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="status_id" value="<?= hr_e($s['status_id']) ?>">
            <button class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete <?= hr_e($s['status_name']) ?>" title="Delete" type="submit" data-ui-confirm="Delete <?= hr_e($s['status_name']) ?>?" data-ui-confirm-message="A status used by shift requests is kept for the record." data-ui-confirm-accept="Delete">Delete</button></form>
        <?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$statuses) {
        echo hr_empty(5, 'No statuses yet.');
    } ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
      <div class="hr-card-title">How statuses work</div>
      <ol class="hr-timeline">
        <li>A shift request starts <strong>pending</strong>.</li>
        <li>The manager <strong>approves</strong> or <strong>rejects</strong> it; the employee can <strong>cancel</strong> it while pending.</li>
        <li>These four are built in. Extra statuses are for reference only.</li>
      </ol>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
<?php $s = $editing ?: ['is_active' => 1, 'status_name' => ''];
$locked = $editing && $isSystem($editing); ?>
<?php hr_edit_modal_open('statusModal', $editing ? 'Edit status: ' . $editing['status_name'] : 'Add status', $editing !== null); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="status_id" value="<?= hr_e($s['status_id'] ?? '') ?>">
  <label class="hr-field"><span>Status name<span data-edit-show="builtin"<?= $locked ? '' : ' hidden' ?>> (built in, can't be renamed)</span></span><input name="status_name" required maxlength="32" value="<?= hr_e($s['status_name']) ?>" <?= $locked ? 'readonly' : '' ?>></label>
  <label class="hr-field"><span>Description</span><input name="description" maxlength="255" value="<?= hr_e($s['description'] ?? '') ?>"></label>
  <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $s['is_active'] ? 'checked' : '' ?>> <span>Active</span></label>
  <?= hr_edit_modal_footer(hr_self(), 'Save status') ?>
</form>
<?php hr_edit_modal_close(); ?>
</body>
</html>
