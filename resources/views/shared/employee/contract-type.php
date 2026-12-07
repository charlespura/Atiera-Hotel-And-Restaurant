<?php
/**
 * shared/employee/contract-type.php, drawn by app/Http/Controllers/Shared/Employee/ContractTypeController.php.
 *
 * Values from the controller: $editing, $systemType, $types, $used.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Employment types'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Employment Types', 'employee'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="hr-card-title">Employment types <small>Used for employee records, requisitions and offers. “Any” on a requisition means no type restriction.</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Type</th><th>Workflow</th><th>Status</th><th class="hr-num">Employees</th><th class="hr-num">Recruitment records</th><th></th></tr></thead><tbody>
    <?php foreach ($types as $type): $recruitmentCount = (int) $type['requisition_count'] + (int) $type['offer_count']; ?>
      <tr>
        <td data-label="Type"><a class="hr-link" href="<?= hr_e(hr_self(['edit' => $type['contract_type_id']])) ?>"><strong><?= hr_e($type['name']) ?></strong></a><?php if (!empty($type['system_key'])): ?> <small class="hr-muted">Built in</small><?php endif; ?></td>
        <td data-label="Workflow"><?= (int) $type['is_probationary'] ? 'Probation reviews' : 'Standard' ?></td>
        <td data-label="Status"><?= hr_badge((int) $type['is_active'] ? 'Active' : 'Inactive') ?></td>
        <td data-label="Employees" class="hr-num"><?= (int) $type['employee_count'] ?></td>
        <td data-label="Recruitment records" class="hr-num"><?= $recruitmentCount ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit <?= hr_e($type['name']) ?>" title="Edit <?= hr_e($type['name']) ?>" href="<?= hr_e(hr_self(['edit' => $type['contract_type_id']])) ?>"></a><?php if (!empty($type['system_key'])): ?><span class="hr-muted">Required</span><?php else: ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="contract_type_id" value="<?= hr_e($type['contract_type_id']) ?>"><button class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" type="submit" aria-label="<?= ($type['employee_count'] || $recruitmentCount) ? 'Deactivate' : 'Delete' ?> <?= hr_e($type['name']) ?>" title="<?= ($type['employee_count'] || $recruitmentCount) ? 'Deactivate (in use)' : 'Delete' ?>" data-ui-confirm="<?= ($type['employee_count'] || $recruitmentCount) ? 'Deactivate' : 'Delete' ?> <?= hr_e($type['name']) ?>?" data-ui-confirm-message="<?= ($type['employee_count'] || $recruitmentCount) ? 'It is in use, so it is deactivated and kept for existing records. It is no longer offered for new records.' : 'It is not used anywhere, so it is permanently deleted.' ?>" data-ui-confirm-accept="<?= ($type['employee_count'] || $recruitmentCount) ? 'Deactivate' : 'Delete' ?>"><?= ($type['employee_count'] || $recruitmentCount) ? 'Deactivate' : 'Delete' ?></button></form><?php endif; ?></div></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$types): ?><tr><td colspan="6">No employment types are configured yet.</td></tr><?php endif; ?>
    </tbody></table></div>
  </section>

  <aside class="hr-card">
    <?php if (is_array($editing)): $type = $editing ?: ['is_active' => 1, 'is_probationary' => 0]; ?>
      <div class="hr-card-title"><?= !empty($type['contract_type_id']) ? 'Edit ' . hr_e($type['name']) : 'New employment type' ?> <small><a class="hr-link" href="<?= hr_e(hr_self()) ?>">Close</a></small></div>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="contract_type_id" value="<?= hr_e($type['contract_type_id'] ?? '') ?>">
        <label class="hr-field"><span>Type name</span><input name="name" required maxlength="64" value="<?= hr_e($type['name'] ?? '') ?>" <?= $systemType ? 'readonly' : '' ?>></label>
        <label class="hr-field"><span>Description</span><textarea name="description" rows="3" maxlength="2000"><?= hr_e($type['description'] ?? '') ?></textarea></label>
        <?php if ($used && !$systemType): ?><p class="hr-muted" style="margin:0">This type is in use. Renaming it updates every record that uses it; its probation setting stays locked.</p><?php endif; ?>
        <?php if (!$systemType): ?>
          <?php if ($used): ?><input type="hidden" name="is_probationary" value="<?= (int) ($type['is_probationary'] ?? 0) ?>"><?php endif; ?>
          <label class="hr-check"><input type="checkbox" name="is_probationary" value="1" <?= (int) ($type['is_probationary'] ?? 0) ? 'checked' : '' ?> <?= $used ? 'disabled' : '' ?>> <span>Probationary type (create reviews and exclude from regular appraisal cycles)</span></label>
          <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= (int) ($type['is_active'] ?? 1) ? 'checked' : '' ?>> <span>Active (available for new employees and recruitment)</span></label>
        <?php else: ?>
          <p class="hr-muted" style="margin:0">This built-in type supports the probation and regularization workflow and stays available for new records.</p>
        <?php endif; ?>
        <button class="ui-button ui-button-primary" type="submit">Save employment type</button>
      </form>
    <?php else: ?>
      <div class="hr-card-title">How employment types work</div>
      <ol class="hr-timeline"><li>Active types appear in employee, requisition and offer forms.</li><li>“Any” on a requisition leaves the type unrestricted.</li><li>Used types stay in history and can be deactivated; unused types can be deleted.</li><li>Probationary types receive probation reviews and are excluded from regular appraisal cycles.</li></ol>
      <a class="ui-button ui-button-primary" href="<?= hr_e(hr_self(['edit' => 'new'])) ?>">+ New employment type</a>
    <?php endif; ?>
  </aside>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
