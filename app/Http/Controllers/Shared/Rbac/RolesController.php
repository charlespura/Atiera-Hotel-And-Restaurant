<?php

/**
 * Roles: the list of roles with their number of users and permissions.
 *   role.assign / rbac.manage: view roles.
 *   rbac.manage: create a role (with no permissions), describe it, delete an unused custom role.
 * (/shared/rbac/roles.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/Rbac/RbacService.php; the page is resources/views/shared/rbac/roles.php.
 */

use Atiera\Shared\Rbac\RbacService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('role.assign', 'rbac.manage');

const RBAC_BUILT_IN = RbacService::BUILT_IN;
$canManage = hr_can('rbac.manage');

$rbac = new RbacService();
if (hr_is_post()) {
    hr_csrf_check();
    hr_require('rbac.manage');
    $action = hr_in('action');
    try {
        if (in_array($action, ['create', 'delete'], true)) {
            hr_step_up_require($action === 'create' ? 'create a role' : 'delete a role');
        }
        if ($action === 'create') {
            [$newId, $name] = $rbac->createRole(hr_in('name'), hr_in('description'));
            // A new role starts with no permissions: open it in the matrix to give it some.
            hr_flash('success', "Role \"$name\" created with no permissions. Choose what it can do below.");
            hr_redirect(app_url('/shared/rbac/matrix.php?role=' . rawurlencode($newId)));
        }
        if ($action === 'describe') {
            $rbac->describeRole(hr_in('role_id'), hr_in('description'));
            hr_flash('success', 'Description saved.');
        }
        if ($action === 'delete') {
            $name = $rbac->deleteRole(hr_in('role_id'));
            hr_flash('info', "Role \"$name\" deleted.");
        }
    } catch (mysqli_sql_exception $error) {
        hr_flash('danger', 'A role with that name already exists.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self());
}

$roles = $rbac->rolesWithCounts();

require APP_ROOT . '/resources/views/shared/rbac/roles.php';
