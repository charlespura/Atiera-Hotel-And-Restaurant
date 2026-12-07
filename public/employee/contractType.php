<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';
hr_require('employee.edit');
if (hr_scope('employee.edit') !== 'all') {
    hr_forbidden('Only company-wide employee editors can configure employment types.');
}

function contract_type_usage(string $id): int
{
    return (int) hr_val(
        'SELECT (SELECT COUNT(*) FROM employees WHERE contract_type_id = ?)
              + (SELECT COUNT(*) FROM job_requisitions WHERE contract_type_id = ?)
              + (SELECT COUNT(*) FROM job_offers WHERE contract_type_id = ?)',
        [$id, $id, $id]
    );
}

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('contract_type_id');

    if ($action === 'save') {
        $name = trim(mb_substr(hr_in('name'), 0, 64));
        $description = trim(mb_substr(hr_in('description'), 0, 2000));
        $before = $id !== '' ? hr_one('SELECT * FROM contract_types WHERE contract_type_id = ?', [$id]) : null;
        $used = $before ? contract_type_usage($id) : 0;
        $systemType = $before && !empty($before['system_key']);
        $requestedProbationary = (string) ($_POST['is_probationary'] ?? '0') === '1';
        $nameChanged = $before && $name !== $before['name'];
        $probationChanged = $before && !$systemType && (int) $before['is_probationary'] !== (int) $requestedProbationary;

        if ($name === '') {
            hr_flash('danger', 'Employment type name is required.');
        } elseif ($id !== '' && !$before) {
            hr_flash('danger', 'Employment type not found.');
        } elseif ($systemType && $nameChanged) {
            hr_flash('danger', 'This built-in type is required by an HR workflow and cannot be renamed.');
        } elseif ($used && $probationChanged) {
            hr_flash('danger', 'This type is already in use, so its probation workflow setting is locked.');
        } elseif (hr_val('SELECT 1 FROM contract_types WHERE name = ? AND contract_type_id <> ?', [$name, $id])) {
            hr_flash('danger', 'An employment type with that name already exists.');
        } else {
            $isActive = $systemType ? 1 : (isset($_POST['is_active']) ? 1 : 0);
            $isProbationary = $systemType ? (int) $before['is_probationary'] : (int) $requestedProbationary;
            if ($before) {
                hr_exec(
                    'UPDATE contract_types SET name = ?, description = ?, is_active = ?, is_probationary = ? WHERE contract_type_id = ?',
                    [$name, $description !== '' ? $description : null, $isActive, $isProbationary, $id]
                );
                hr_audit('hr1.contract_type.update', ['description' => 'Updated employment type ' . $name, 'details' => ['contract_type_id' => $id], 'before' => $before,
                    'after' => ['name' => $name, 'description' => $description, 'is_active' => $isActive, 'is_probationary' => $isProbationary]]);
                hr_flash('success', 'Employment type updated.');
            } else {
                $newId = hr_uuid();
                hr_exec(
                    'INSERT INTO contract_types (contract_type_id, name, description, is_active, is_probationary) VALUES (?, ?, ?, ?, ?)',
                    [$newId, $name, $description !== '' ? $description : null, $isActive, $isProbationary]
                );
                hr_audit('hr1.contract_type.create', ['description' => 'Added employment type ' . $name, 'details' => ['contract_type_id' => $newId]]);
                hr_flash('success', 'Employment type added.');
            }
        }
    } elseif ($action === 'delete') {
        $type = hr_one('SELECT * FROM contract_types WHERE contract_type_id = ?', [$id]);
        if (!$type) {
            hr_flash('danger', 'Employment type not found.');
        } elseif (!empty($type['system_key'])) {
            hr_flash('danger', 'This built-in type is required by an HR workflow and cannot be deleted.');
        } elseif (contract_type_usage($id) > 0) {
            hr_exec('UPDATE contract_types SET is_active = 0 WHERE contract_type_id = ?', [$id]);
            hr_audit('hr1.contract_type.deactivate', ['description' => 'Deactivated employment type ' . $type['name'], 'details' => ['contract_type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
            hr_flash('info', 'This type is already used, so it was deactivated instead of deleted.');
        } else {
            hr_exec('DELETE FROM contract_types WHERE contract_type_id = ?', [$id]);
            hr_audit('hr1.contract_type.delete', ['description' => 'Deleted unused employment type ' . $type['name'], 'details' => ['contract_type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
            hr_flash('success', 'Employment type deleted.');
        }
    }
    hr_redirect(hr_self());
}

$types = hr_all(
    "SELECT t.*,
            (SELECT COUNT(*) FROM employees e WHERE e.contract_type_id = t.contract_type_id) AS employee_count,
            (SELECT COUNT(*) FROM job_requisitions r WHERE r.contract_type_id = t.contract_type_id) AS requisition_count,
            (SELECT COUNT(*) FROM job_offers o WHERE o.contract_type_id = t.contract_type_id) AS offer_count
       FROM contract_types t WHERE t.name <> '' ORDER BY t.name"
);
$edit = hr_get('edit');
$editing = $edit !== '' ? ($edit === 'new' ? [] : hr_one('SELECT * FROM contract_types WHERE contract_type_id = ?', [$edit])) : null;
$used = $editing && !empty($editing['contract_type_id']) ? contract_type_usage($editing['contract_type_id']) : 0;
$systemType = $editing && !empty($editing['system_key']);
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
