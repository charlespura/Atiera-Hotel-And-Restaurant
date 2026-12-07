<?php

/**
 * User roles: which users hold which roles.
 *   role.assign: add and remove roles (not on their own account).
 *   rbac.manage: also Admin and Super Admin; at least one Super Admin remains.
 * (/shared/rbac/assignments.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/Rbac/RbacService.php; the page is resources/views/shared/rbac/assignments.php.
 */

use Atiera\Shared\Rbac\RbacService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('role.assign', 'rbac.manage');

const RBAC_PROTECTED = RbacService::PROTECTED;
$me = hr_me();
$rbac = new RbacService();
$roles = $rbac->rolesByName();
$roleNames = array_column($roles, 'name', 'role_id');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        [$roleName, $username] = $rbac->assign(
            hr_in('user_id'),
            hr_in('role_id'),
            $action,
            $roleNames,
            $me,
            hr_can('rbac.manage'),
            static fn () => hr_step_up_require($action === 'add' ? 'add this role' : 'remove this role')
        );
        hr_flash('success', ($action === 'add' ? 'Added ' : 'Removed ') . "$roleName " . ($action === 'add' ? 'to ' : 'from ') . $username . '. It applies on their next click.');
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['q' => hr_get('q'), 'role' => hr_get('role')]));
}

$search = hr_get('q');
$roleFilter = hr_get('role');
$users = $rbac->users($search, $roleFilter);
$canSeeAudit = hr_can('audit.view');

require APP_ROOT . '/resources/views/shared/rbac/assignments.php';
