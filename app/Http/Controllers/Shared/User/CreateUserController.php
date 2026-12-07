<?php

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/shared/user-accounts.php'; // who may create which account, invites, one-time passwords

/*
 * Give an employee access to ATIERA (every department).
 *   1 Who      an employee without an account (managers: their department only)
 *   2 Access   roles suggested from the department and position; several may be ticked
 *   3 Sign-in  username + email; an emailed invite link, or a one-time password when there is no email
 *   4 Review   then create; the result (invite link or one-time password) is shown once
 * "Several people" gives the same roles to many employees at once.
 * The face photo for clock-in is no longer taken here: HR3 face enrollment or the kiosk does it.
 * (/shared/user/create-user.php through public/router.php, which signs the user in first.)
 * The creation is in app/Shared/User/AccountCreationService.php; the page is resources/views/shared/user/create-user.php.
 */

use Atiera\Shared\User\AccountCreationService;

$creation = new AccountCreationService();
$scope = ua_creator_scope();
if ($scope === null) {
    hr_forbidden('You do not have permission to create accounts.');
}
$mode = hr_in('mode') === 'bulk' ? 'bulk' : 'single';
$formError = '';
$form = ['employee_id' => '', 'username' => '', 'email' => '', 'role_ids' => [], 'method' => 'invite'];

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        hr_step_up_require('create a user account');
        $results = [];
        $failures = [];
        if ($action === 'create') {
            $form = [
                'employee_id' => hr_in('employee_id'),
                'username' => hr_in('username'),
                'email' => hr_in('email'),
                'role_ids' => array_map('strval', (array) ($_POST['role_ids'] ?? [])),
                'method' => hr_in('method') === 'otp' ? 'otp' : 'invite',
            ];
            $results[] = $creation->create($form);
        } elseif ($action === 'bulk') {
            $mode = 'bulk';
            $employeeIds = array_values(array_unique(array_map('strval', (array) ($_POST['employee_ids'] ?? []))));
            $roleIds = array_map('strval', (array) ($_POST['role_ids'] ?? []));
            $method = hr_in('method') === 'otp' ? 'otp' : 'invite';
            [$results, $failures] = $creation->createMany($employeeIds, $roleIds, $method);
        }
        if ($results || $failures) {
            // Shown once on the next page load, then forgotten (one-time passwords are never stored in plain text).
            $_SESSION['ua_results'] = ['results' => $results, 'failures' => $failures];
            hr_redirect(hr_self($mode === 'bulk' ? ['mode' => 'bulk'] : []));
        }
    } catch (RuntimeException $error) {
        $formError = $error->getMessage();
    }
}

$shown = $_SESSION['ua_results'] ?? null;
unset($_SESSION['ua_results']);

$roles = $creation->roles();
$roleIdByName = array_column($roles, 'role_id', 'name');
[$employees, $employeeData, $departmentsShown] = $creation->employeeChoices($roles);
$employeeRoleId = $roleIdByName['Employee'] ?? '';
$roleData = array_map(static fn (array $role): array => [
    'id' => $role['role_id'], 'name' => $role['name'], 'description' => (string) $role['description'],
    'needs2fa' => $role['needs_2fa'], 'blocked' => $role['blocked'],
], $roles);
$h = static fn ($value): string => hr_e((string) $value);

require APP_ROOT . '/resources/views/shared/user/create-user.php';
