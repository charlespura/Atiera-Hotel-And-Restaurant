<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('separation.approve');
if (hr_scope('separation.approve') !== 'all') {
    hr_forbidden('Only company-wide separation approvers can configure separation types.');
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('separation_type_id');
    if ($action === 'save') {
        $name = trim(mb_substr(hr_in('name'), 0, 100));
        $before = $id !== '' ? hr_one('SELECT * FROM hr_separation_types WHERE separation_type_id = ?', [$id]) : null;
        $used = $before ? (int) hr_val('SELECT COUNT(*) FROM separations WHERE type = ?', [$before['name']]) : 0;
        if ($name === '') {
            hr_flash('danger', 'Separation type name is required.');
        } elseif (!$before && $id !== '') {
            hr_flash('danger', 'Separation type not found.');
        } elseif ($used && $name !== $before['name']) {
            hr_flash('danger', 'This type is used by separation records, so its name is kept for history. Add a new type instead.');
        } elseif (hr_val('SELECT 1 FROM hr_separation_types WHERE name = ? AND separation_type_id <> ?', [$name, $id])) {
            hr_flash('danger', 'A separation type with that name already exists.');
        } elseif ($before) {
            $active = $before['system_key'] ? 1 : (isset($_POST['is_active']) ? 1 : 0);
            hr_exec('UPDATE hr_separation_types SET name = ?, is_active = ? WHERE separation_type_id = ?', [$name, $active, $id]);
            hr_audit('hr4.separation_type.update', ['description' => 'Changed separation type ' . $name, 'details' => ['separation_type_id' => $id], 'before' => $before, 'after' => ['name' => $name, 'is_active' => $active]]);
            hr_flash('success', 'Separation type updated.');
        } else {
            $newId = hr_uuid();
            $active = isset($_POST['is_active']) ? 1 : 0;
            hr_exec('INSERT INTO hr_separation_types (separation_type_id, name, is_active) VALUES (?, ?, ?)', [$newId, $name, $active]);
            hr_audit('hr4.separation_type.create', ['description' => 'Added separation type ' . $name, 'details' => ['separation_type_id' => $newId]]);
            hr_flash('success', 'Separation type added.');
        }
    } elseif ($action === 'delete') {
        $type = hr_one('SELECT * FROM hr_separation_types WHERE separation_type_id = ?', [$id]);
        if (!$type) {
            hr_flash('danger', 'Separation type not found.');
        } elseif ($type['system_key']) {
            hr_flash('danger', 'This type is required by a Self-Service or HR workflow and cannot be removed.');
        } else {
            $used = (int) hr_val('SELECT COUNT(*) FROM separations WHERE type = ?', [$type['name']]);
            if ($used) {
                hr_exec('UPDATE hr_separation_types SET is_active = 0 WHERE separation_type_id = ?', [$id]);
                hr_audit('hr4.separation_type.deactivate', ['description' => 'Deactivated separation type ' . $type['name'], 'details' => ['separation_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
                hr_flash('info', 'This type is used by separation records, so it was deactivated instead of deleted.');
            } else {
                hr_exec('DELETE FROM hr_separation_types WHERE separation_type_id = ?', [$id]);
                hr_audit('hr4.separation_type.delete', ['description' => 'Deleted unused separation type ' . $type['name'], 'details' => ['separation_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
                hr_flash('success', 'Separation type deleted.');
            }
        }
    }
    hr_redirect(hr_self());
}

$types = hr_all("SELECT t.*, (SELECT COUNT(*) FROM separations s WHERE s.type = t.name) AS used FROM hr_separation_types t ORDER BY t.system_key IS NULL, t.name");
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM hr_separation_types WHERE separation_type_id = ?', [$edit])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Separation types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Separation', 'separation'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Separation types <small>Used when HR records an employee separation</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Status</th><th class="hr-num">Records</th><th></th></tr></thead><tbody>
    <?php foreach ($types as $type): ?>
      <tr><td data-label="Type"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $type['separation_type_id']])) ?>"><strong><?= hr_e($type['name']) ?></strong></a><?= $type['system_key'] ? '<br><small class="hr-muted">Required by workflow</small>' : '' ?></td>
        <td data-label="Status"><?= hr_badge((int) $type['is_active'] ? 'Active' : 'Inactive') ?></td><td data-label="Records" class="hr-num"><?= (int) $type['used'] ?></td>
        <td data-label=""><?php if (!$type['system_key']): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="separation_type_id" value="<?= hr_e($type['separation_type_id']) ?>">
          <button class="ui-action ui-action-delete" data-ui-confirm="Remove <?= hr_e($type['name']) ?>?" data-ui-confirm-accept="Remove">Delete</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$types) {
        echo hr_empty(4, 'No separation types yet.');
    } ?>
    </tbody></table></div>
  </section>
  <aside class="hr-card">
    <?php if ($editing !== null): $type = $editing ?: ['is_active' => 1, 'system_key' => null];
        $used = $editing ? (int) hr_val('SELECT COUNT(*) FROM separations WHERE type = ?', [$editing['name']]) : 0; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['name']) : 'New separation type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="separation_type_id" value="<?= hr_e($type['separation_type_id'] ?? '') ?>">
        <label class="hr-field"><span>Type name</span><input name="name" required maxlength="100" value="<?= hr_e($type['name'] ?? '') ?>" <?= $used ? 'readonly' : '' ?>></label>
        <?php if ($used): ?><p class="hr-muted" style="margin:0">This type is already in use, so its name is locked to preserve the history.</p><?php endif; ?>
        <?php if ($type['system_key']): ?><p class="hr-muted" style="margin:0">Required by the employee resignation or probation workflow; it must stay active.</p>
        <?php else: ?><label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $type['is_active'] ? 'checked' : '' ?>> <span>Active (available for new records)</span></label><?php endif; ?>
        <button class="ui-button ui-button-primary" type="submit">Save separation type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How separation types work</div>
      <ol class="hr-timeline"><li>Active types appear on the HR separation form.</li><li>Types used by records can be deactivated but cannot be renamed or deleted.</li><li>Resignation and End of Contract stay active for Self-Service and probation workflows.</li></ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New separation type</a>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
