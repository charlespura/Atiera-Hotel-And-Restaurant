<?php

/**
 * Settings > Dropdown types: the options of each configurable dropdown the user may manage (add, rename,
 * reorder, classify, deactivate or delete). (/shared/settings/configurable-types.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/Settings/ConfigurableTypeService.php; the page is resources/views/shared/settings/configurable-types.php.
 */

use Atiera\Shared\Settings\ConfigurableTypeService;

require_once APP_ROOT . '/app/Support/system/hr.php';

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

$typeService = new ConfigurableTypeService($groupKey, $spec);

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
            hr_flash('success', $typeService->save($id, [
                'name' => hr_in('name'), 'description' => hr_in('description'), 'behavior_key' => hr_in('behavior_key'), 'sort_order' => hr_in('sort_order', '0'),
            ], isset($_POST['is_active'])));
        } catch (RuntimeException $error) {
            $formError = $error->getMessage();
        }
    } elseif ($action === 'remove') {
        [$flashType, $message] = $typeService->remove($id);
        hr_flash($flashType, $message);
    }
    if ($action !== 'save' || $formError === '') {
        hr_redirect(hr_self($back));
    }
}

$types = $typeService->types();
$edit = $formTypeId !== '' ? $formTypeId : (!hr_is_post() ? hr_get('edit') : '');
$editing = $edit !== '' ? ($edit === 'new' ? [] : $typeService->find($edit)) : null;
$typeForm = $formValues ?: ($editing ?? []);
$editingUsed = $editing && !empty($editing['type_id']) ? $typeService->usage($editing['name']) : 0;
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
$baseUrl = app_url('/shared/settings/configurable-types.php');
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
        if (parse_url($path, PHP_URL_PATH) === '/hr3/shift/holiday.php') {
            $targetPath = '/hr3/shift/holiday.php?tab=types';
            $label = 'Holiday types';
        }
        $target = app_url($targetPath);
        if (isset($relatedSettings[$target])) {
            continue;
        }
        $relatedSettings[$target] = ['label' => (string) $label, 'icon' => $icon];
    }
}

require APP_ROOT . '/resources/views/shared/settings/configurable-types.php';
