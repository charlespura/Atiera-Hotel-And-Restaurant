<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('onboarding.template.manage');

const ONBOARDING_AREAS = ['HR1', 'HR2', 'HR3', 'HR4', 'IT', 'Department'];

$formError = '';
$formValues = [];
$formTemplateId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $templateId = hr_in('template_id');
    if ($action === 'save') {
        $formTemplateId = $templateId;
        foreach (['title', 'owner_area', 'days_after_hire', 'department_id', 'action_url', 'sort_order'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_active'] = isset($_POST['is_active']);
        $url = hr_in('action_url');
        if (hr_in('title') === '') {
            $formError = 'Enter a task title.';
        } elseif ($url !== '' && !preg_match('~^/[A-Za-z0-9_/-]+\.php$~', $url)) {
            $formError = 'The related page must look like /folder/page.php';
        } else {
            $values = [mb_substr(hr_in('title'), 0, 200), in_array(hr_in('owner_area'), ONBOARDING_AREAS, true) ? hr_in('owner_area') : 'HR1',
                max(0, (int) hr_in('days_after_hire')), hr_in('department_id'), $url ?: null, (int) hr_in('sort_order'), isset($_POST['is_active']) ? 1 : 0];
            try {
                if ($templateId !== '') {
                    hr_exec('UPDATE onboarding_templates SET title = ?, owner_area = ?, days_after_hire = ?, department_id = ?, action_url = ?, sort_order = ?, is_active = ? WHERE template_id = ?', [...$values, $templateId]);
                } else {
                    hr_exec('INSERT INTO onboarding_templates (title, owner_area, days_after_hire, department_id, action_url, sort_order, is_active, template_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$values, hr_uuid()]);
                }
                hr_flash('success', 'Template saved. New hires get this task from now on.');
                hr_redirect(hr_self());
            } catch (mysqli_sql_exception $error) {
                $formError = 'A task with this title already exists for that department.';
            }
        }
    }
    if ($action === 'delete') {
        hr_exec('DELETE FROM onboarding_templates WHERE template_id = ?', [$templateId]);
        hr_flash('info', 'Template deleted. Existing tasks are kept.');
    }
    if ($action !== 'save' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$templates = hr_all("SELECT t.*, d.name AS department_name FROM onboarding_templates t LEFT JOIN departments d ON d.department_id = t.department_id ORDER BY t.sort_order, t.title");
$editing = $formTemplateId !== '' ? hr_one('SELECT * FROM onboarding_templates WHERE template_id = ?', [$formTemplateId]) : null;
$templateForm = $formValues ?: ($editing ?? []);
$departments = ['' => 'Every department'] + array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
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
      <button class="ui-button ui-button-primary" type="button" id="addTemplateButton">Add template</button></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>#</th><th>Task</th><th>Owner</th><th>Due</th><th>Department</th><th>Active</th><th></th></tr></thead><tbody>
    <?php foreach ($templates as $t): ?>
      <tr>
        <td data-label="#"><?= (int) $t['sort_order'] ?></td>
        <td data-label="Task"><?= hr_e($t['title']) ?><?= $t['action_url'] ? '<br><small class="hr-muted">' . hr_e($t['action_url']) . '</small>' : '' ?></td>
        <td data-label="Owner"><?= hr_e($t['owner_area']) ?></td>
        <td data-label="Due">Day <?= (int) $t['days_after_hire'] ?></td>
        <td data-label="Department"><?= hr_e($t['department_name'] ?? 'All') ?></td>
        <td data-label="Active"><?= $t['is_active'] ? hr_badge('Active') : hr_badge('Archived') ?></td>
        <td data-label=""><div class="hr-actions"><button class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" type="button" aria-label="Edit <?= hr_e($t['title']) ?>" title="Edit <?= hr_e($t['title']) ?>" data-edit-template="<?= hr_e(json_encode($t, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)) ?>"></button>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="template_id" value="<?= hr_e($t['template_id']) ?>"><button data-ui-confirm="Delete this template?" data-ui-confirm-message="New hires will no longer get this task. Existing tasks are kept." data-ui-confirm-accept="Delete" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete">Delete</button></form></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
</div>

<?php hr_shell_close(); ?>
</div>
<div id="templateModal" class="ui-modal-form fixed inset-0 bg-black/50 <?= $formError !== '' ? '' : 'hidden' ?> items-center justify-center z-50" data-ui-modal aria-labelledby="templateModalTitle" role="dialog" aria-modal="true" tabindex="-1">
  <div class="ui-modal-panel">
    <h2 class="ui-modal-header" id="templateModalTitle"><?= $formTemplateId !== '' ? 'Edit template: ' . hr_e($templateForm['title'] ?? '') : 'Add template' ?></h2>
    <?php if ($formError !== ''): ?><p class="hr-alert hr-alert-danger" role="alert"><?= hr_e($formError) ?></p><?php endif; ?>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="template_id" id="template_id" value="<?= hr_e($formTemplateId) ?>">
      <label class="hr-field"><span>Task</span><input name="title" id="template_title" required maxlength="200" value="<?= hr_e($templateForm['title'] ?? '') ?>"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Owner</span><select name="owner_area" id="template_owner_area"><?= hr_options(ONBOARDING_AREAS, $templateForm['owner_area'] ?? 'HR1') ?></select></label>
        <label class="hr-field"><span>Due (days after start)</span><input type="number" name="days_after_hire" id="template_days_after_hire" min="0" max="180" value="<?= hr_e($templateForm['days_after_hire'] ?? '1') ?>"></label>
        <label class="hr-field"><span>Order</span><input type="number" name="sort_order" id="template_sort_order" value="<?= hr_e($templateForm['sort_order'] ?? '200') ?>"></label>
      </div>
      <label class="hr-field"><span>Department</span><select name="department_id" id="template_department_id"><?= hr_options_map($departments, $templateForm['department_id'] ?? '') ?></select></label>
      <label class="hr-field"><span>Related page (optional)</span><input name="action_url" id="template_action_url" placeholder="/shift/assignShift.php" value="<?= hr_e($templateForm['action_url'] ?? '') ?>"></label>
      <label class="hr-check"><input type="checkbox" name="is_active" id="template_is_active" value="1" <?= array_key_exists('is_active', $formValues) ? ($formValues['is_active'] ? 'checked' : '') : (($templateForm['is_active'] ?? 1) ? 'checked' : '') ?>> Active</label>
      <div class="ui-modal-footer"><button class="ui-button ui-button-secondary" type="button" data-ui-modal-close onclick="closeTemplateModal()">Cancel</button><button class="ui-button ui-button-primary" type="submit">Save</button></div>
    </form>
  </div>
</div>
<script>
function closeTemplateModal() { document.getElementById('templateModal').classList.add('hidden'); }
document.getElementById('addTemplateButton').addEventListener('click', function () {
  const modal = document.getElementById('templateModal');
  modal.querySelector('form').reset();
  modal.querySelector('[role="alert"]')?.remove();
  document.getElementById('templateModalTitle').textContent = 'Add template';
  document.getElementById('template_id').value = '';
  document.getElementById('template_title').value = '';
  document.getElementById('template_owner_area').value = 'HR1';
  document.getElementById('template_days_after_hire').value = '1';
  document.getElementById('template_sort_order').value = '200';
  document.getElementById('template_department_id').value = '';
  document.getElementById('template_action_url').value = '';
  document.getElementById('template_is_active').checked = true;
  modal.classList.remove('hidden');
});
document.querySelectorAll('[data-edit-template]').forEach(function (button) {
  button.addEventListener('click', function () {
    const record = JSON.parse(button.dataset.editTemplate);
    const modal = document.getElementById('templateModal');
    modal.querySelector('[role="alert"]')?.remove();
    document.getElementById('templateModalTitle').textContent = 'Edit template: ' + record.title;
    document.getElementById('template_id').value = record.template_id;
    document.getElementById('template_title').value = record.title;
    document.getElementById('template_owner_area').value = record.owner_area;
    document.getElementById('template_days_after_hire').value = record.days_after_hire;
    document.getElementById('template_sort_order').value = record.sort_order;
    document.getElementById('template_department_id').value = record.department_id || '';
    document.getElementById('template_action_url').value = record.action_url || '';
    document.getElementById('template_is_active').checked = Number(record.is_active) === 1;
    modal.classList.remove('hidden');
  });
});
</script>
</body>
</html>
