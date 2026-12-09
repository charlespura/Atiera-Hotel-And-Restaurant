<?php
/**
 * shared/settings/configurable-types.php, drawn by app/Http/Controllers/Shared/Settings/ConfigurableTypesController.php.
 *
 * Values from the controller: $baseUrl, $editing, $editingSystem, $editingUsed, $formError, $formTypeId, $formValues, $groupKey, $inactiveBehaviors, $manageableGroups, $relatedSettings, $spec, $typeForm, $typeValues, $types.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Configurable dropdown types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Configurable Types', 'settings'); ?>

<section class="hr-card">
  <div class="hr-card-title">Configurable dropdowns <small>Add, edit, deactivate or remove business-defined options.</small></div>
  <nav class="hr-pills" aria-label="Dropdown type groups" style="margin-bottom:14px">
    <?php foreach ($manageableGroups as $key => $group): ?>
      <a class="hr-pill<?= $key === $groupKey ? ' is-active' : '' ?>"<?= $key === $groupKey ? ' aria-current="page"' : '' ?> href="<?= hr_e($baseUrl . '?group=' . rawurlencode($key)) ?>"><?= hr_e($group['label']) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($relatedSettings): ?>
  <section class="hr-card" style="margin:0 0 14px">
    <div class="hr-card-title">More HR3 settings <small>Settings with pay, leave, or workflow rules open their existing HR3 editor.</small></div>
    <nav class="hr-pills" aria-label="HR3 configuration pages">
      <?php foreach ($relatedSettings as $url => $link): ?>
        <a class="hr-pill" href="<?= hr_e($url) ?>"><i data-lucide="<?= hr_e($link['icon']) ?>" class="w-4 h-4"></i><?= hr_e($link['label']) ?></a>
      <?php endforeach; ?>
    </nav>
  </section>
  <?php endif; ?>

  <div class="hr-split hr-split-form">
    <section class="hr-card">
      <div class="flex items-center justify-between gap-4"><div class="hr-card-title"><?= hr_e($spec['label']) ?></div><button class="ui-button ui-button-primary" type="button" id="addTypeButton"<?= hr_edit_attrs('typeModal', 'Add type', $typeValues([])) ?>>Add type</button></div>
      <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Option</th><?php if (!empty($spec['description'])): ?><th>Description</th><?php endif; ?><?php if (!empty($spec['behaviors'])): ?><th>Classification</th><?php endif; ?><th>Status</th><th class="hr-num">Used records</th><th>Order</th><th></th></tr></thead><tbody>
      <?php foreach ($types as $type): ?>
        <tr>
          <td data-label="Option"><strong><?= hr_e($type['name']) ?></strong><?php if (!empty($type['system_key'])): ?> <small class="hr-muted">Built in</small><?php endif; ?></td>
          <?php if (!empty($spec['description'])): ?><td data-label="Description"><?= hr_e($type['description'] ?: '—') ?></td><?php endif; ?>
          <?php if (!empty($spec['behaviors'])): ?><td data-label="Classification"><?= hr_e($spec['behaviors'][$type['behavior_key']] ?? '—') ?></td><?php endif; ?>
          <td data-label="Status"><?= hr_badge((int) $type['is_active'] ? 'Active' : 'Inactive') ?></td>
          <td data-label="Used records" class="hr-num"><?= (int) $type['used'] ?></td>
          <td data-label="Order"><?= (int) $type['sort_order'] ?></td>
          <td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($type['name']) ?>" title="Edit <?= hr_e($type['name']) ?>"<?= hr_edit_attrs('typeModal', 'Edit type: ' . $type['name'], $typeValues($type)) ?>></button><?php if (!empty($type['system_key'])): ?><span class="hr-muted">Required</span><?php else: ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="group" value="<?= hr_e($groupKey) ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="type_id" value="<?= hr_e($type['type_id']) ?>"><button class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" type="submit" aria-label="<?= ((int) $type['used']) ? 'Deactivate' : 'Delete' ?> <?= hr_e($type['name']) ?>" title="<?= ((int) $type['used']) ? 'Deactivate (in use)' : 'Delete' ?>" data-ui-confirm="<?= ((int) $type['used']) ? 'Deactivate' : 'Delete' ?> <?= hr_e($type['name']) ?>?" data-ui-confirm-message="<?= ((int) $type['used']) ? 'It is in use, so it is deactivated and kept for existing records. It is no longer offered for new records.' : 'It is not used anywhere, so it is permanently deleted.' ?>" data-ui-confirm-accept="<?= ((int) $type['used']) ? 'Deactivate' : 'Delete' ?>"><?= ((int) $type['used']) ? 'Deactivate' : 'Delete' ?></button></form><?php endif; ?></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$types): ?><tr><td colspan="<?= 5 + (int) !empty($spec['description']) + (int) !empty($spec['behaviors']) ?>">No types are configured for this dropdown.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>

  </div>
</section>

<?php hr_shell_close(); ?>
</div>
<?php $modalType = is_array($editing) ? ($editing ?: ['is_active' => 1, 'sort_order' => 0]) : [];
if ($formTypeId !== '' && !isset($modalType['type_id'])) {
    $modalType['type_id'] = $formTypeId;
} $modalOpen = $formError !== '' || is_array($editing); ?>
<?php hr_edit_modal_open('typeModal', !empty($modalType['type_id']) ? 'Edit type: ' . ($typeForm['name'] ?? $modalType['name'] ?? '') : 'Add type', $modalOpen, $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="group" value="<?= hr_e($groupKey) ?>"><input type="hidden" name="action" value="save"><input type="hidden" name="type_id" value="<?= hr_e($formTypeId ?: ($modalType['type_id'] ?? '')) ?>">
  <label class="hr-field"><span>Type name</span><input name="name" required maxlength="<?= (int) ($spec['max_length'] ?? 100) ?>" value="<?= hr_e($typeForm['name'] ?? '') ?>" <?= $editingSystem ? 'readonly' : '' ?>></label>
  <?php if (!empty($spec['description'])): ?><label class="hr-field"><span>Description</span><textarea name="description" maxlength="255" rows="3"><?= hr_e($typeForm['description'] ?? '') ?></textarea></label><?php endif; ?>
  <?php if (!empty($spec['behaviors'])): ?>
    <label class="hr-field"><span>Classification</span><select name="behavior_key" <?= $editingUsed || $editingSystem ? 'disabled' : '' ?>><?php foreach ($spec['behaviors'] as $key => $label): ?><option value="<?= hr_e($key) ?>" <?= ($typeForm['behavior_key'] ?? '') === $key ? 'selected' : '' ?> <?= $key === 'half_day' && empty($modalType['type_id']) ? 'hidden disabled' : '' ?>><?= hr_e($label) ?></option><?php endforeach; ?></select></label>
    <input type="hidden" name="behavior_key" value="<?= hr_e($typeForm['behavior_key'] ?? $modalType['behavior_key'] ?? '') ?>" <?= $editingUsed || $editingSystem ? '' : 'disabled' ?>>
  <?php endif; ?>
  <p class="hr-muted" style="margin:0" data-edit-show="used"<?= $editingUsed && !$editingSystem ? '' : ' hidden' ?>>This type is in use. Renaming it updates the linked records, while its classification stays locked. You can also deactivate it for new records.</p>
  <label class="hr-field"><span>Display order</span><input type="number" name="sort_order" min="0" max="9999" value="<?= hr_e($typeForm['sort_order'] ?? '0') ?>"></label>
  <div data-edit-show="active"<?= !$editingSystem && !in_array((string) ($typeForm['behavior_key'] ?? ''), $inactiveBehaviors, true) ? '' : ' hidden' ?>><label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= array_key_exists('is_active', $formValues) ? ($formValues['is_active'] ? 'checked' : '') : ((int) ($typeForm['is_active'] ?? 1) ? 'checked' : '') ?>> <span>Active (available for new records)</span></label></div>
  <p class="hr-muted" style="margin:0" data-edit-show="inactive"<?= !$editingSystem && in_array((string) ($typeForm['behavior_key'] ?? ''), $inactiveBehaviors, true) ? '' : ' hidden' ?>>This workflow is handled in Leave and cannot be offered as a shift request.</p>
  <p class="hr-muted" style="margin:0" data-edit-show="system"<?= $editingSystem ? '' : ' hidden' ?>>This built-in type is needed by a system workflow and stays active.</p>
  <?= hr_edit_modal_footer(hr_self(['group' => $groupKey]), 'Save type') ?>
</form>
<?php hr_edit_modal_close(); ?>
</body>
</html>
