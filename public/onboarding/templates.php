<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once HR3_ROOT . '/app/Support/hr.php';
hr_require('onboarding.template.manage');

const ONBOARDING_AREAS = ['HR1', 'HR2', 'HR3', 'HR4', 'IT', 'Department'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $templateId = hr_in('template_id');
    if ($action === 'save') {
        $url = hr_in('action_url');
        if (hr_in('title') === '') {
            hr_flash('danger', 'Enter a task title.');
        } elseif ($url !== '' && !preg_match('~^/[A-Za-z0-9_/-]+\.php$~', $url)) {
            hr_flash('danger', 'The related page must look like /folder/page.php');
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
            } catch (mysqli_sql_exception $error) {
                hr_flash('danger', 'A task with this title already exists for that department.');
            }
        }
    }
    if ($action === 'delete') {
        hr_exec('DELETE FROM onboarding_templates WHERE template_id = ?', [$templateId]);
        hr_flash('info', 'Template deleted. Existing tasks are kept.');
    }
    hr_redirect(hr_self());
}

$templates = hr_all("SELECT t.*, d.name AS department_name FROM onboarding_templates t LEFT JOIN departments d ON d.department_id = t.department_id ORDER BY t.sort_order, t.title");
$editing = hr_get('edit') !== '' ? hr_one('SELECT * FROM onboarding_templates WHERE template_id = ?', [hr_get('edit')]) : null;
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
    <div class="hr-card-title">Onboarding checklist templates <small>Copied to each new hire's task list when they are hired</small></div>
    <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>#</th><th>Task</th><th>Owner</th><th>Due</th><th>Department</th><th>Active</th><th></th></tr></thead><tbody>
    <?php foreach ($templates as $t): ?>
      <tr>
        <td data-label="#"><?= (int) $t['sort_order'] ?></td>
        <td data-label="Task"><?= hr_e($t['title']) ?><?= $t['action_url'] ? '<br><small class="hr-muted">' . hr_e($t['action_url']) . '</small>' : '' ?></td>
        <td data-label="Owner"><?= hr_e($t['owner_area']) ?></td>
        <td data-label="Due">Day <?= (int) $t['days_after_hire'] ?></td>
        <td data-label="Department"><?= hr_e($t['department_name'] ?? 'All') ?></td>
        <td data-label="Active"><?= $t['is_active'] ? hr_badge('Active') : hr_badge('Archived') ?></td>
        <td data-label=""><div class="hr-actions"><a class="ui-action ui-action-edit ui-action-icon" data-ui-action="edit" aria-label="Edit" title="Edit" href="<?= hr_e(hr_self(['edit' => $t['template_id']])) ?>"></a>
          <form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="template_id" value="<?= hr_e($t['template_id']) ?>"><button data-ui-confirm="Delete this template?" data-ui-confirm-message="New hires will no longer get this task. Existing tasks are kept." data-ui-confirm-accept="Delete" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete" title="Delete" name="action" value="delete">Delete</button></form></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  </section>
  <section class="hr-card">
    <div class="hr-card-title"><?= $editing ? 'Edit template' : 'New template' ?></div>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="template_id" value="<?= hr_e($editing['template_id'] ?? '') ?>">
      <label class="hr-field"><span>Task</span><input name="title" required maxlength="200" value="<?= hr_e($editing['title'] ?? '') ?>"></label>
      <div class="hr-form-row">
        <label class="hr-field"><span>Owner</span><select name="owner_area"><?= hr_options(ONBOARDING_AREAS, $editing['owner_area'] ?? 'HR1') ?></select></label>
        <label class="hr-field"><span>Due (days after start)</span><input type="number" name="days_after_hire" min="0" max="180" value="<?= (int) ($editing['days_after_hire'] ?? 1) ?>"></label>
        <label class="hr-field"><span>Order</span><input type="number" name="sort_order" value="<?= (int) ($editing['sort_order'] ?? 200) ?>"></label>
      </div>
      <label class="hr-field"><span>Department</span><select name="department_id"><?= hr_options_map($departments, $editing['department_id'] ?? '') ?></select></label>
      <label class="hr-field"><span>Related page (optional)</span><input name="action_url" placeholder="/shift/assignShift.php" value="<?= hr_e($editing['action_url'] ?? '') ?>"></label>
      <label class="hr-check"><input type="checkbox" name="is_active" value="1" <?= ($editing['is_active'] ?? 1) ? 'checked' : '' ?>> Active</label>
      <div class="hr-actions"><button class="ui-button ui-button-primary" type="submit">Save</button><?php if ($editing): ?><a class="ui-button ui-button-secondary" href="<?= hr_e(hr_self()) ?>">Cancel</a><?php endif; ?></div>
    </form>
  </section>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
