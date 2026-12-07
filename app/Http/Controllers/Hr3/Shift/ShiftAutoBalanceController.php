<?php

/**
 * HR3 Shift auto-balance (/hr3/shift/shift-auto-balance.php through public/router.php, which signs the user in first). schedule.manage,
 * department scope: managers balance their own department, HR any department. The rotation rules are in
 * app/Hr3/Shift/AutoBalanceService.php; the page is resources/views/hr3/shift/shift-auto-balance.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Shift\AutoBalanceService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // schedule change messages
require_once APP_ROOT . '/app/Support/hr3/time.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}

$autoBalance = new AutoBalanceService();
$ownDepartment = hr_scope('schedule.manage') === 'department';
$userDepartment = (string) ($_SESSION['department_id'] ?? (hr_me()['department_id'] ?? ''));
$activeShifts = $autoBalance->activeShifts();

if (hr_is_post()) {
    hr_csrf_check();
    $department_id = $ownDepartment ? $userDepartment : hr_in('department_id'); // managers balance their own department only
    $position_id   = hr_in('position_id');
    $chosen        = array_values(array_filter($activeShifts, static fn ($sh) => in_array($sh['shift_id'], (array) ($_POST['shift_ids'] ?? []), true)));
    $back = hr_self(['department_id' => $department_id ?: null, 'position_id' => $position_id ?: null]);
    try {
        [$type, $message] = $autoBalance->balance(
            $department_id,
            $position_id,
            hr_in('start_date'),
            max(0, min(31, (int) hr_in('duration_days'))),
            hr_in('replace_existing') !== '',
            $chosen
        );
        hr_flash($type, $message);
    } catch (ValidationException $e) {
        hr_flash('danger', $e->getMessage());
    }
    hr_redirect($back);
}

$departments = $autoBalance->departments($ownDepartment, $userDepartment);
$department = $ownDepartment ? $userDepartment : hr_get('department_id');
$positions = $autoBalance->positionsIn($department);
$position = in_array(hr_get('position_id'), array_column($positions, 'position_id'), true) ? hr_get('position_id') : '';
$people = $autoBalance->staff($department, $position);
$departmentMap = array_column($departments, 'name', 'department_id');
$positionMap = array_column($positions, 'title', 'position_id');

require APP_ROOT . '/resources/views/hr3/shift/shift-auto-balance.php';
