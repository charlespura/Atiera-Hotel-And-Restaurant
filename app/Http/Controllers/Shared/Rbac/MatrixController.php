<?php

/**
 * Permission matrix: each role's scope (own, department, all) per permission.
 *   role.assign / rbac.manage: view the matrix.
 *   rbac.manage: change a role's permissions (not Super Admin's, which has them all; rbac.manage itself stays
 *                with Super Admin).
 * (/shared/rbac/matrix.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/Rbac/RbacService.php; the page is resources/views/shared/rbac/matrix.php.
 */

use Atiera\Shared\Rbac\RbacService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('role.assign', 'rbac.manage');

$canManage = hr_can('rbac.manage');
$rbac = new RbacService();
$roles = $rbac->matrixRoles();
$permissions = $rbac->permissions();

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('rbac.manage');
    $roleId = hr_in('role_id');
    try {
        hr_step_up_require('change role permissions');
        $role = $rbac->editableRole($roles, $roleId);
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        hr_redirect(hr_self(['role' => $roleId]));
    }
    $changes = $rbac->savePermissions($role, $permissions, $_POST['scope'] ?? null);
    hr_flash('success', "Saved $changes change(s) for {$role['name']}. They apply on the users' next click.");
    hr_redirect(hr_self(['role' => $roleId]));
}

$grants = $rbac->grants();
$editRole = hr_get('role');
$short = ['own' => 'O', 'department' => 'D', 'all' => 'A'];

require APP_ROOT . '/resources/views/shared/rbac/matrix.php';
