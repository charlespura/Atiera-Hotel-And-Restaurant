<?php

/**
 * CORE1 Housekeeping.
 *   housekeeping.view (own): a room attendant sees and finishes the rooms assigned to them.
 *   housekeeping.manage:     plan and assign tasks, inspect finished rooms, set rooms out of order
 *                            (they stop being sold) and back in service.
 * Room status: check-out → Dirty → cleaned (Clean) → inspected (Inspected, ready to sell). Problems in a room
 * become LOG1 maintenance work orders; amenities and linen are requested from the LOG1 storerooms.
 * HR3: an attendant on approved leave that day cannot be assigned; one with no shift gets a warning.
 * (/core1/hotel/housekeeping.php through public/router.php, which signs the user in first.)
 * The rules are in app/Core1/Hotel/HousekeepingService.php; the page is resources/views/core1/hotel/housekeeping.php.
 */

use Atiera\Core1\Hotel\HousekeepingService;

require_once APP_ROOT . '/app/Hr3/Staffing/workforce.php'; // CORE1 helpers + HR3 leave and shift check
hr_require_any('housekeeping.view', 'housekeeping.manage');

$me = hr_me();
$canManage = hr_can('housekeeping.manage');
$date = hr_date_in('date') ?: date('Y-m-d');

$housekeeping = new HousekeepingService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $back = ['date' => $date, 'tab' => hr_in('tab') ?: 'tasks'];
    try {
        if (in_array($action, ['start', 'done', 'inspect', 'assign'], true)) {
            $task = $housekeeping->task(hr_in('task_id'));
            if (!$task) {
                throw new RuntimeException('Task not found.');
            }
            $mine = $task['employee_id'] && $task['employee_id'] === $me['employee_id'];
            if (!$canManage && !$mine) {
                hr_forbidden('This room is assigned to someone else.');
            }
            if ($action === 'assign') {
                hr_require('housekeeping.manage');
                [$employee, $warning] = $housekeeping->assign($task, hr_in('employee_id'));
                if ($warning) {
                    hr_flash('warning', $warning);
                }
                hr_flash('success', 'Room ' . $task['room_no'] . ($employee ? ' assigned to ' . $employee['full_name'] . '.' : ' unassigned.'));
            }
            if ($action === 'start' && $housekeeping->start($task, $me['employee_id'])) {
                hr_flash('info', 'Room ' . $task['room_no'] . ' in progress.');
            }
            if ($action === 'done') {
                $housekeeping->finish($task, hr_in('notes'));
                hr_flash('success', 'Room ' . $task['room_no'] . ' done. A supervisor inspects it next.');
            }
            if ($action === 'inspect') {
                hr_require('housekeeping.manage');
                $passed = hr_in('result') !== 'redo';
                $housekeeping->inspect($task, $passed, hr_in('notes'), $me['user_id']);
                if ($passed) {
                    hr_flash('success', 'Room ' . $task['room_no'] . ' inspected and ready to sell.');
                } else {
                    hr_flash('warning', 'Room ' . $task['room_no'] . ' sent back to the attendant.');
                }
            }
        }

        if ($action === 'task_create') {
            hr_require('housekeeping.manage');
            $kind = hr_in('kind');
            $room = $housekeeping->plan(hr_in('room_id'), $kind, $date, hr_in('notes'));
            hr_flash('success', "$kind planned for room " . $room['room_no'] . '.');
        }

        if ($action === 'room_status') {
            hr_require('housekeeping.manage');
            [$room, $status] = $housekeeping->setRoomStatus(hr_in('room_id'), hr_in('status'), hr_in('note'));
            hr_flash('success', 'Room ' . $room['room_no'] . ' is now ' . strtolower($status) . '.');
            $back['tab'] = 'rooms';
        }

        if ($action === 'report') {
            hr_require_any('housekeeping.view', 'housekeeping.manage');
            $woNo = $housekeeping->reportProblem(hr_in('room_id'), hr_in('issue'), hr_in('priority'), $me);
            hr_flash('success', "$woNo sent to maintenance (LOG1).");
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self($back));
}

$tabs = ['tasks' => [$canManage ? 'Tasks' : 'My rooms', null]];
if ($canManage) {
    $tabs['rooms'] = ['Room status', null];
    $tabs['plan'] = ['Plan a task', null];
}
$tab = erp_current_tab($tabs);
$tasks = $housekeeping->tasks($date, $canManage || hr_scope('housekeeping.view') === 'all', $me['employee_id'] ?? '');
$attendants = $housekeeping->attendants();
$roomOptions = hr_options_map($housekeeping->rooms(), null, true, 'Select room…');

require APP_ROOT . '/resources/views/core1/hotel/housekeeping.php';
