<?php
/**
 * hr1/onboarding/templates.php, drawn by app/Http/Controllers/Hr1/Onboarding/TemplatesController.php.
 *
 * Values from the controller: $departments, $formError, $formTemplateId, $formValues, $templateForm, $templateValues, $templates.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Onboarding templates'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Onboarding', 'onboarding'); ?>

<div class="hr-split hr-split-form">
  <section class="hr-card">
    <div class="flex items-center justify-between gap-4"><div class="hr-card-title">Onboarding checklist templates <small>Copied to each new hire's task list when they are hired</small></div>
      <button class="ui-button ui-button-primary" type="button" id="addTemplateButton"<?= hr_edit_attrs('templateModal', 'Add template', $templateValues([])) ?>>Add template</button></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>#</th><th>Task</th><th>Owner</th><th>Due</th><th>Department</th><th>Active</th><th></th></tr></thead><tbody>
    <?php foreach ($templates as $t): ?>
      <tr>
        <td data-label="#"><?= (int) $t['sort_order'] ?></td>
        <td data-label="Task"><?= hr_e($t['title']) ?><?= $t['action_url'] ? '<br><small class="hr-muted">' . hr_e($t['action_url']) . '</small>' : '' ?></td>
        <td data-label="Owner"><?= hr_e($t['owner_area']) ?></td>
        <td data-label="Due">Day <?= (int) $t['days_after_hire'] ?></td>
        <td data-label="Department"><?= hr_e($t['department_name'] ?? 'All') ?></td>
        <td data-label="Active"><?= $t['is_active'] ? hr_badge('Active') : hr_badge('Archived') ?></td>
        <td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($t['title']) ?>" title="Edit <?= hr_e($t['title']) ?>"<?= hr_edit_attrs('templateModal', 'Edit template: ' . $t['title'], $templateValues($t)) ?>></button>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="template_id" value="<?= hr_e($t['template_id']) ?>"><button data-ui-confirm="Delete this template?" data-ui-confirm-message="New hires will no longer get this task. Existing tasks are kept." data-ui-confirm-accept="Delete" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete">Delete</button></form></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
</div>

<?php hr_shell_close(); ?>
</div>
<?php hr_edit_modal_open('templateModal', $formTemplateId !== '' ? 'Edit template: ' . ($templateForm['title'] ?? '') : 'Add template', $formError !== '', $formError); ?>
<form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="template_id" id="template_id" value="<?= hr_e($formTemplateId) ?>">
  <label class="hr-field"><span>Task</span><input name="title" id="template_title" required maxlength="200" value="<?= hr_e($templateForm['title'] ?? '') ?>"></label>
  <div class="hr-form-row">
    <label class="hr-field"><span>Owner</span><select name="owner_area" id="template_owner_area"><?= hr_options(ONBOARDING_AREAS, $templateForm['owner_area'] ?? 'HR1') ?></select></label>
    <label class="hr-field"><span>Due (days after start)</span><input type="number" name="days_after_hire" id="template_days_after_hire" min="0" max="180" value="<?= hr_e($templateForm['days_after_hire'] ?? '1') ?>"></label>
    <label class="hr-field"><span>Order</span><input type="number" name="sort_order" id="template_sort_order" value="<?= hr_e($templateForm['sort_order'] ?? '200') ?>"></label>
  </div>
  <label class="hr-field"><span>Department</span><select name="department_id" id="template_department_id"><?= hr_options_map($departments, $templateForm['department_id'] ?? '') ?></select></label>
  <label class="hr-field"><span>Related page (optional)</span><input name="action_url" id="template_action_url" placeholder="/hr3/shift/assign-shift.php" value="<?= hr_e($templateForm['action_url'] ?? '') ?>"></label>
  <label class="hr-check"><input type="checkbox" name="is_active" id="template_is_active" value="1" <?= array_key_exists('is_active', $formValues) ? ($formValues['is_active'] ? 'checked' : '') : (($templateForm['is_active'] ?? 1) ? 'checked' : '') ?>> Active</label>
  <?= hr_edit_modal_footer(hr_self(), 'Save') ?>
</form>
<?php hr_edit_modal_close(); ?>
</body>
</html>
