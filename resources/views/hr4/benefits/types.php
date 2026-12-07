<?php
/**
 * hr4/benefits/types.php, drawn by app/Http/Controllers/Hr4/Benefits/TypesController.php.
 *
 * Values from the controller: $editing, $types.
 */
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
