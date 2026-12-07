<?php
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/hr.php';

$groups = hr_configurable_type_groups();
$manageableGroups = array_filter($groups, static fn ($spec): bool => hr_scope_at_least($spec['permission'], $spec['minimum_scope'] ?? 'all'));
if (!$manageableGroups) {
    hr_forbidden('You do not have permission to configure dropdown types.');
}
$groupKey = hr_in('group', (string) array_key_first($manageableGroups));
if (!isset($groups[$groupKey]) || !isset($manageableGroups[$groupKey])) {
    hr_forbidden('You do not have permission to configure this dropdown type.');
}
$spec = $groups[$groupKey];
hr_require($spec['permission']);

function configurable_type_row(string $group, string $id): ?array
{
    return hr_one('SELECT * FROM hr_configurable_types WHERE group_key = ? AND type_id = ?', [$group, $id]);
}

$formError = '';
$formValues = [];
$formTypeId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $id = hr_in('type_id');
    $back = ['group' => $groupKey];

    if ($action === 'save') {
        $formTypeId = $id;
        foreach (['name', 'description', 'behavior_key', 'sort_order'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_active'] = isset($_POST['is_active']);
        try {
            $maxLength = max(1, min(100, (int) ($spec['max_length'] ?? 100)));
            $name = trim(mb_substr(hr_in('name'), 0, $maxLength));
            $description = !empty($spec['description']) ? mb_substr(trim(hr_in('description')), 0, 255) : null;
            $before = $id !== '' ? configurable_type_row($groupKey, $id) : null;
            $used = $before ? hr_configurable_type_usage($groupKey, $before['name']) : 0;
            $systemType = $before && !empty($before['system_key']);
            $behaviorOptions = $spec['behaviors'] ?? [];
            $behavior = $behaviorOptions ? hr_in('behavior_key') : null;
            $behavior = $behaviorOptions && !array_key_exists($behavior, $behaviorOptions) ? (string) array_key_first($behaviorOptions) : $behavior;
            $nameChanged = $before && $name !== $before['name'];
            $behaviorChanged = $before && !$systemType && $before['behavior_key'] !== $behavior;

            if ($name === '') {
                $formError = 'Type name is required.';
            } elseif ($id !== '' && !$before) {
                $formError = 'Type not found.';
            } elseif ($systemType && $nameChanged) {
                $formError = 'This built-in type is required by a system workflow and cannot be renamed or deactivated.';
            } elseif ($used && $behaviorChanged) {
                $formError = 'This type is already used, so its workflow classification is locked.';
            } elseif (hr_val('SELECT 1 FROM hr_configurable_types WHERE group_key = ? AND name = ? AND type_id <> ?', [$groupKey, $name, $id])) {
                $formError = 'A type with that name already exists in this dropdown.';
            } else {
                $inactiveBehavior = in_array((string) $behavior, $spec['inactive_behaviors'] ?? [], true);
                $isActive = $systemType ? 1 : ($inactiveBehavior ? 0 : (isset($_POST['is_active']) ? 1 : 0));
                $sortOrder = max(0, min(9999, (int) hr_in('sort_order', '0')));
                if ($before) {
                    hr_tx(function () use ($spec, $before, $name, $description, $behavior, $systemType, $isActive, $sortOrder, $id, $groupKey, $nameChanged) {
                        if ($nameChanged) {
                            foreach ($spec['uses'] as [$table, $column]) {
                                // These identifiers come only from hr_configurable_type_groups().
                                hr_exec("UPDATE `$table` SET `$column` = ? WHERE `$column` = ?", [$name, $before['name']]);
                            }
                        }
                        $savedBehavior = $systemType ? $before['behavior_key'] : $behavior;
                        hr_exec(
                            'UPDATE hr_configurable_types SET name = ?, description = ?, behavior_key = ?, is_active = ?, sort_order = ? WHERE type_id = ? AND group_key = ?',
                            [$name, $description, $savedBehavior, $isActive, $sortOrder, $id, $groupKey]
                        );
                        if (!empty($spec['mirror'])) {
                            $mirror = $spec['mirror'];
                            $sets = ["`{$mirror['name']}` = ?", "`{$mirror['active']}` = ?"];
                            $values = [$name, $isActive];
                            if (isset($mirror['description'])) {
                                $sets[] = "`{$mirror['description']}` = ?";
                                $values[] = $description;
                            }
                            if (isset($mirror['behavior'])) {
                                $sets[] = "`{$mirror['behavior']}` = ?";
                                $values[] = $savedBehavior;
                            }
                            if (isset($mirror['updated_at'])) {
                                $sets[] = "`{$mirror['updated_at']}` = NOW()";
                            }
                            $values[] = $id;
                            hr_exec('UPDATE `' . $mirror['table'] . '` SET ' . implode(', ', $sets) . ' WHERE `' . $mirror['id'] . '` = ?', $values);
                        }
                    });
                    hr_audit('configurable_type.update', ['description' => 'Updated ' . $spec['label'] . ' option ' . $name,
                        'details' => ['group' => $groupKey, 'type_id' => $id], 'before' => $before,
                        'after' => ['name' => $name, 'description' => $description, 'behavior_key' => $behavior, 'is_active' => $isActive, 'sort_order' => $sortOrder]]);
                    hr_flash('success', 'Dropdown type updated.');
                } else {
                    $id = hr_uuid();
                    $sortOrder = $sortOrder ?: ((int) hr_val('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM hr_configurable_types WHERE group_key = ?', [$groupKey]));
                    $isActive = in_array((string) $behavior, $spec['inactive_behaviors'] ?? [], true) ? 0 : (isset($_POST['is_active']) ? 1 : 0);
                    hr_tx(function () use ($spec, $id, $groupKey, $name, $description, $behavior, $isActive, $sortOrder) {
                        hr_exec(
                            'INSERT INTO hr_configurable_types (type_id, group_key, name, description, behavior_key, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)',
                            [$id, $groupKey, $name, $description, $behavior, $isActive, $sortOrder]
                        );
                        if (!empty($spec['mirror'])) {
                            $mirror = $spec['mirror'];
                            $columns = [$mirror['id'], $mirror['name'], $mirror['active']];
                            $values = [$id, $name, $isActive];
                            if (isset($mirror['description'])) {
                                $columns[] = $mirror['description'];
                                $values[] = $description;
                            }
                            if (isset($mirror['behavior'])) {
                                $columns[] = $mirror['behavior'];
                                $values[] = $behavior;
                            }
                            if (isset($mirror['updated_at'])) {
                                $columns[] = $mirror['updated_at'];
                                $values[] = date('Y-m-d H:i:s');
                            }
                            if (isset($mirror['created_at'])) {
                                $columns[] = $mirror['created_at'];
                                $values[] = date('Y-m-d H:i:s');
                            }
                            $quoted = array_map(static fn ($column): string => '`' . $column . '`', $columns);
                            hr_exec('INSERT INTO `' . $mirror['table'] . '` (' . implode(', ', $quoted) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')', $values);
                        }
                    });
                    hr_audit('configurable_type.create', ['description' => 'Added ' . $spec['label'] . ' option ' . $name, 'details' => ['group' => $groupKey, 'type_id' => $id]]);
                    hr_flash('success', 'Dropdown type added.');
                }
            }
        } catch (mysqli_sql_exception $error) {
            if ((int) $error->getCode() !== 1062) {
                throw $error;
            }
            $formError = 'A type with that name already exists in this dropdown.';
        }
    } elseif ($action === 'remove') {
        $type = configurable_type_row($groupKey, $id);
        if (!$type) {
            hr_flash('danger', 'Type not found.');
        } elseif (!empty($type['system_key'])) {
            hr_flash('danger', 'This built-in type is required by a system workflow and cannot be removed.');
        } elseif (hr_configurable_type_usage($groupKey, $type['name']) > 0) {
            hr_tx(function () use ($spec, $id): void {
                hr_exec('UPDATE hr_configurable_types SET is_active = 0 WHERE type_id = ?', [$id]);
                if (!empty($spec['mirror'])) {
                    $mirror = $spec['mirror'];
                    hr_exec('UPDATE `' . $mirror['table'] . '` SET `' . $mirror['active'] . '` = 0' . (isset($mirror['updated_at']) ? ', `' . $mirror['updated_at'] . '` = NOW()' : '') . ' WHERE `' . $mirror['id'] . '` = ?', [$id]);
                }
            });
            hr_audit('configurable_type.deactivate', ['description' => 'Deactivated ' . $spec['label'] . ' option ' . $type['name'],
                'details' => ['group' => $groupKey, 'type_id' => $id], 'before' => $type, 'after' => ['is_active' => 0]]);
            hr_flash('info', 'This type is in use, so it was deactivated and kept in history.');
        } else {
            hr_tx(function () use ($spec, $id): void {
                if (!empty($spec['mirror'])) {
                    $mirror = $spec['mirror'];
                    hr_exec('DELETE FROM `' . $mirror['table'] . '` WHERE `' . $mirror['id'] . '` = ?', [$id]);
                }
                hr_exec('DELETE FROM hr_configurable_types WHERE type_id = ?', [$id]);
            });
            hr_audit('configurable_type.delete', ['description' => 'Deleted unused ' . $spec['label'] . ' option ' . $type['name'],
                'details' => ['group' => $groupKey, 'type_id' => $id], 'before' => $type, 'after' => ['deleted' => true]]);
            hr_flash('success', 'Unused type deleted.');
        }
    }
    if ($action !== 'save' || $formError === '') {
        hr_redirect(hr_self($back));
    }
}

$types = hr_all('SELECT * FROM hr_configurable_types WHERE group_key = ? ORDER BY sort_order, name', [$groupKey]);
foreach ($types as &$type) {
    $type['used'] = hr_configurable_type_usage($groupKey, $type['name']);
}
unset($type);
$edit = $formTypeId !== '' ? $formTypeId : (!hr_is_post() ? hr_get('edit') : '');
$editing = $edit !== '' ? ($edit === 'new' ? [] : configurable_type_row($groupKey, $edit)) : null;
$typeForm = $formValues ?: ($editing ?? []);
$editingUsed = $editing && !empty($editing['type_id']) ? hr_configurable_type_usage($groupKey, $editing['name']) : 0;
$editingSystem = $editing && !empty($editing['system_key']);
// Values for the edit modal (hr_edit_attrs). Built-in types keep their name; built-in and used
// types keep their classification; half-day is only kept by types that already have it.
$inactiveBehaviors = $spec['inactive_behaviors'] ?? [];
$typeValues = static function (array $t) use ($spec, $inactiveBehaviors): array {
    $system = !empty($t['system_key']);
    $used = !empty($t['type_id']) && (int) ($t['used'] ?? 0) > 0;
    $values = ['type_id' => $t['type_id'] ?? '', 'name' => $t['name'] ?? '', 'sort_order' => (string) ($t['sort_order'] ?? 0), 'is_active' => (int) ($t['is_active'] ?? 1)];
    if (!empty($spec['description'])) {
        $values['description'] = $t['description'] ?? '';
    }
    $inactive = false;
    if (!empty($spec['behaviors'])) {
        $offered = array_values(array_diff(array_keys($spec['behaviors']), empty($t['type_id']) ? ['half_day'] : []));
        $values['behavior_key'] = $t['behavior_key'] ?? ($offered[0] ?? '');
        $inactive = in_array((string) $values['behavior_key'], $inactiveBehaviors, true);
        $values['__hideOptions'] = empty($t['type_id']) ? ['behavior_key' => ['half_day']] : [];
    }
    $values['__lock'] = array_merge($system ? ['name'] : [], $system || $used ? ['behavior_key'] : []);
    $values['__show'] = array_merge($used && !$system ? ['used'] : [], $system ? ['system'] : [], $inactive && !$system ? ['inactive'] : [], !$system && !$inactive ? ['active'] : []);
    return $values;
};
$baseUrl = app_url('/settings/configurableTypes.php');
$relatedSettings = [];
foreach (['shift', 'leave', 'attendance', 'claims'] as $moduleKey) {
    $module = hr_module_tabs_config()[$moduleKey] ?? null;
    foreach ($module[1] ?? [] as $tab) {
        [$path, $label, $icon, $permissions] = $tab;
        $options = $tab[5] ?? [];
        if (empty($options['configure']) || !hr_module_tab_visible($permissions, $options)) {
            continue;
        }
        if (is_callable($label)) {
            $label = (string) $label();
        }
        $targetPath = $path;
        if (parse_url($path, PHP_URL_PATH) === '/shift/holiday.php') {
            $targetPath = '/shift/holiday.php?tab=types';
            $label = 'Holiday types';
        }
        $target = app_url($targetPath);
        if (isset($relatedSettings[$target])) {
            continue;
        }
        $relatedSettings[$target] = ['label' => (string) $label, 'icon' => $icon];
    }
}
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
