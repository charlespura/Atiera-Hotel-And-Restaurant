<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('benefits.manage');
if (hr_scope('benefits.manage') !== 'all') {
    hr_forbidden('Only company-wide benefits managers can configure benefit types.');
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('benefit_type_id');
    if ($action === 'save') {
        $name = trim(mb_substr(hr_in('name'), 0, 100));
        $before = $id !== '' ? hr_one('SELECT * FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]) : null;
        $used = $before ? (int) hr_val('SELECT COUNT(*) FROM benefit_plans WHERE type = ?', [$before['name']]) : 0;
        if ($name === '') {
            hr_flash('danger', 'Benefit type name is required.');
        } elseif (!$before && $id !== '') {
            hr_flash('danger', 'Benefit type not found.');
        } elseif ($used && $name !== $before['name']) {
            hr_flash('danger', 'This type is used by benefit plans, so its name is kept for those records. Add a new type instead.');
        } elseif (hr_val('SELECT 1 FROM hr_benefit_types WHERE name = ? AND benefit_type_id <> ?', [$name, $id])) {
            hr_flash('danger', 'A benefit type with that name already exists.');
        } elseif ($before) {
            $active = isset($_POST['is_active']) ? 1 : 0;
            hr_exec('UPDATE hr_benefit_types SET name = ?, is_active = ? WHERE benefit_type_id = ?', [$name, $active, $id]);
            hr_audit('hr4.benefit_type.update', ['description' => 'Changed benefit type ' . $name, 'details' => ['benefit_type_id' => $id], 'before' => $before, 'after' => ['name' => $name, 'is_active' => $active]]);
            hr_flash('success', 'Benefit type updated.');
        } else {
            $newId = hr_uuid();
            $active = isset($_POST['is_active']) ? 1 : 0;
            hr_exec('INSERT INTO hr_benefit_types (benefit_type_id, name, is_active) VALUES (?, ?, ?)', [$newId, $name, $active]);
            hr_audit('hr4.benefit_type.create', ['description' => 'Added benefit type ' . $name, 'details' => ['benefit_type_id' => $newId]]);
            hr_flash('success', 'Benefit type added.');
        }
    } elseif ($action === 'delete') {
        $type = hr_one('SELECT * FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]);
        if (!$type) {
            hr_flash('danger', 'Benefit type not found.');
        } else {
            $used = (int) hr_val('SELECT COUNT(*) FROM benefit_plans WHERE type = ?', [$type['name']]);
            if ($used) {
                hr_exec('UPDATE hr_benefit_types SET is_active = 0 WHERE benefit_type_id = ?', [$id]);
                hr_audit('hr4.benefit_type.deactivate', ['description' => 'Deactivated benefit type ' . $type['name'], 'details' => ['benefit_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
                hr_flash('info', 'This type is used by benefit plans, so it was deactivated instead of deleted.');
            } else {
                hr_exec('DELETE FROM hr_benefit_types WHERE benefit_type_id = ?', [$id]);
                hr_audit('hr4.benefit_type.delete', ['description' => 'Deleted unused benefit type ' . $type['name'], 'details' => ['benefit_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
                hr_flash('success', 'Benefit type deleted.');
            }
        }
    }
    hr_redirect(hr_self());
}

$types = hr_all('SELECT t.*, (SELECT COUNT(*) FROM benefit_plans p WHERE p.type = t.name) AS used FROM hr_benefit_types t ORDER BY t.name');
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM hr_benefit_types WHERE benefit_type_id = ?', [$edit])) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Benefit types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Benefits', 'benefits'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Benefit types <small>Used when HR creates a benefit plan</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Status</th><th class="hr-num">Plans</th><th></th></tr></thead><tbody>
    <?php foreach ($types as $type): ?>
      <tr><td data-label="Type"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $type['benefit_type_id']])) ?>"><strong><?= hr_e($type['name']) ?></strong></a></td>
        <td data-label="Status"><?= hr_badge((int) $type['is_active'] ? 'Active' : 'Inactive') ?></td><td data-label="Plans" class="hr-num"><?= (int) $type['used'] ?></td>
        <td data-label=""><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="benefit_type_id" value="<?= hr_e($type['benefit_type_id']) ?>">
          <button class="ui-action ui-action-delete" data-ui-confirm="Remove <?= hr_e($type['name']) ?>?" data-ui-confirm-accept="Remove">Delete</button></form></td></tr>
    <?php endforeach; ?>
    <?php if (!$types) {
        echo hr_empty(4, 'No benefit types yet.');
    } ?>
    </tbody></table></div>
  </section>
  <aside class="hr-card">
    <?php if ($editing !== null): $type = $editing ?: ['is_active' => 1];
        $used = $editing ? (int) hr_val('SELECT COUNT(*) FROM benefit_plans WHERE type = ?', [$editing['name']]) : 0; ?>
      <div class="hr-card-title"><?= $editing ? 'Edit ' . hr_e($editing['name']) : 'New benefit type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="benefit_type_id" value="<?= hr_e($type['benefit_type_id'] ?? '') ?>">
        <label class="hr-field"><span>Type name</span><input name="name" required maxlength="100" value="<?= hr_e($type['name'] ?? '') ?>" <?= $used ? 'readonly' : '' ?>></label>
        <?php if ($used): ?><p class="hr-muted" style="margin:0">This type is already used by plans, so its name is locked to preserve their records.</p><?php endif; ?>
        <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) $type['is_active'] ? 'checked' : '' ?>> <span>Active (available for new plans)</span></label>
        <button class="ui-button ui-button-primary" type="submit">Save benefit type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How benefit types work</div>
      <ol class="hr-timeline"><li>Active types appear when HR creates a plan.</li><li>Types used by plans can be deactivated but not deleted or renamed.</li><li>Plan enrollments and payroll deductions continue to use their existing plans.</li></ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New benefit type</a>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
