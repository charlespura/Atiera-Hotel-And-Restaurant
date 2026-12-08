<?php

/**
 * HR1 Onboarding tasks (/hr1/onboarding/tasks.php through public/router.php, which signs the user in first): the new hires with open
 * tasks and one hire's checklist (?employee=), to complete, reopen or add tasks. The rules are in
 * app/Hr1/Onboarding/TaskService.php; the page is resources/views/hr1/onboarding/tasks.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Onboarding\TaskService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Hr1/Onboarding/onboarding-notifications.php';
hr_require('onboarding.task.view');

$me = hr_me();
$employeeId = hr_in('employee');
if ($employeeId === '' && hr_scope('onboarding.task.view') === 'own') {
    $employeeId = (string) $me['employee_id'];
}
$employee = $employeeId !== '' ? hr_employee($employeeId) : null;
if ($employee) {
    hr_require('onboarding.task.view', hr_target($employee));
}
$taskService = new TaskService();

if (hr_is_post()) {
    hr_csrf_check();
    if (!$employee) {
        hr_redirect(hr_self());
    }
    $action = hr_in('action');
    if (in_array($action, ['complete', 'reopen'], true)) {
        hr_require('onboarding.task.complete', hr_target($employee));
        if ($action === 'complete') {
            $taskService->complete($employeeId, hr_in('task_id'), $me['user_id']);
        } else {
            $taskService->reopen($employeeId, hr_in('task_id'));
        }
        hr_flash('success', $action === 'complete' ? 'Task completed.' : 'Task reopened.');
    }
    if ($action === 'add' && hr_scope_at_least('onboarding.task.complete', 'department') && hr_can('onboarding.task.complete', hr_target($employee))) {
        try {
            $taskService->add($employeeId, hr_in('title'), hr_in('owner_area'), hr_date_in('due_date'));
            hr_flash('success', 'Task added.');
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }
    hr_redirect(hr_self(['employee' => $employeeId]));
}

$showAll = hr_get('all') === '1';
$people = $taskService->people($showAll);
$tasks = $employee ? $taskService->tasks($employeeId) : [];
$canComplete = $employee && hr_can('onboarding.task.complete', hr_target($employee));

require APP_ROOT . '/resources/views/hr1/onboarding/tasks.php';
