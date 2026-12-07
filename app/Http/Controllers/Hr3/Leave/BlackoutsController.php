<?php

/**
 * HR3 Leave blackout dates (/hr3/leave/blackouts.php through public/router.php, which signs the user in first). HR only (leave.approve for
 * everyone). The rules are in app/Hr3/Leave/LeaveBlackoutService.php; the page is resources/views/hr3/leave/blackouts.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Leave\LeaveBlackoutService;

require_once APP_ROOT . '/app/Support/hr3/leave.php';
if (hr_scope('leave.approve') !== 'all') {
    hr_forbidden('Only HR sets blackout dates.');
}

$blackouts = new LeaveBlackoutService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'add') {
        $name = mb_substr(hr_in('name'), 0, 120);
        try {
            $pending = $blackouts->add($name, hr_date_in('start_date'), hr_date_in('end_date'), hr_in('department_id'), $_SESSION['user_id'] ?? null);
            hr_flash('success', "Blackout added: $name." . ($pending ? " $pending pending request(s) fall on these dates: their approvers see a warning." : ''));
        } catch (ValidationException $error) {
            hr_flash('danger', $error->getMessage());
        }
    } elseif ($action === 'delete') {
        $row = $blackouts->delete((int) hr_in('blackout_id'));
        if ($row) {
            hr_flash('info', 'Blackout removed: ' . $row['name'] . '.');
        }
    } elseif ($action === 'exempt') {
        $blackouts->saveExemptions((array) ($_POST['exempt'] ?? []));
        hr_flash('success', 'Saved which leave types can be filed on blackout dates.');
    }
    hr_redirect(hr_self());
}

$rows = $blackouts->recent();
$departments = $blackouts->departments();
$types = $blackouts->leaveTypes();

require APP_ROOT . '/resources/views/hr3/leave/blackouts.php';
