<?php

/**
 * HR3 Roster / My schedule (/hr3/shift/assign-shift.php through public/router.php, which signs the user in first). schedule.view, own scope.
 * The grid and the saving rules are in app/Hr3/Shift/RosterService.php; the page is resources/views/hr3/shift/assign-shift.php.
 *   schedule.manage (department or all): the week grid of one department and position. Each cell is a shift, a rest
 *     day or nothing. Save writes only the changed cells, each through the HR3 schedule rules, and tells the employee
 *     once per week. Quick fill gives one value to the ticked employees on the ticked days; Copy previous week
 *     repeats last week. Approved whole-day leave and unpaid holidays are locked. Department managers see their own
 *     department only.
 *   Everyone else: their own month, published weeks only (app/Support/hr3/roster.php), with calendar export and a
 *     private calendar link for Google Calendar or a phone (app/Support/hr3/calendar.php); Reset link makes a new one.
 */

use Atiera\Hr3\Shift\RosterService;

require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/fin/fin.php'; // erp_stat()
require_once APP_ROOT . '/app/Support/hr3/time.php';
require_once APP_ROOT . '/app/Support/hr3/notifications.php'; // schedule change messages
require_once APP_ROOT . '/app/Support/hr3/roster.php';
require_once APP_ROOT . '/app/Support/hr3/calendar.php'; // calendar file and private calendar link
require_once APP_ROOT . '/app/Support/hr3/discord.php'; // Connect with Discord
require_once APP_ROOT . '/config/heartbeat.php';
hr_require_any('schedule.view', 'schedule.manage');
updateModuleHeartbeat('Shift and Schedule');

$roster = new RosterService();
$me = (string) ($_SESSION['employee_id'] ?? '');
$isManager = hr_scope_at_least('schedule.manage', 'department');
$ownDepartment = hr_scope('schedule.manage') === 'department';
$userDepartment = (string) ($_SESSION['department_id'] ?? (hr_me()['department_id'] ?? ''));

/** Locked: approved whole-day leave or an unpaid holiday (nothing can be scheduled). Used by the grid. */
function roster_locked(array $week, string $employeeId, string $date): bool
{
    return RosterService::locked($week, $employeeId, $date);
}

// ---------- Manager: filters (a notification link ?id= opens the week of that schedule) ----------
$department = '';
$position = '';
$monday = RosterService::monday(hr_get('week_start', date('Y-m-d')));
if ($isManager) {
    $department = $ownDepartment ? $userDepartment : hr_get('department');
    $position = hr_get('role');
    if (hr_get('id') !== '') {
        $hit = $roster->scheduleFor(hr_get('id'));
        if ($hit && (!$ownDepartment || (string) $hit['department_id'] === $userDepartment)) {
            [$department, $position, $monday] = [(string) $hit['department_id'], (string) $hit['position_id'], RosterService::monday($hit['work_date'])];
        }
    }
    if ($department !== '' && !$roster->departmentExists($department)) {
        $department = '';
    }
}

// ---------- My schedule: a new private calendar link (the old one stops working) ----------
if (hr_is_post() && hr_in('action') === 'reset_calendar_link') {
    hr_csrf_check();
    if ($me === '' || !hr3_calendar_feed_url($me, true)) {
        hr_forbidden('There is no calendar link to reset.');
    }
    hr_audit('hr3.calendar_link.reset', ['description' => 'Reset their private calendar link']);
    hr_flash('success', 'Your calendar link was reset. Add it to your calendar again: the old link no longer works.');
    hr_redirect(hr_self());
}

// ---------- Manager: save the grid, quick fill, copy the previous week ----------
if (hr_is_post()) {
    hr_csrf_check();
    if (!$isManager) {
        hr_forbidden('You do not manage schedules.');
    }
    $department = $ownDepartment ? $userDepartment : hr_in('department');
    $position = hr_in('role');
    $monday = RosterService::monday(hr_in('week_start'));
    $back = hr_self(['department' => $ownDepartment ? null : $department, 'role' => $position, 'week_start' => $monday]);
    $week = $roster->week($department, $position, $monday);
    $action = hr_in('action');

    // The wanted value of each cell: [employee][date] => '' | 'rest' | shift id.
    $wanted = [];
    if ($action === 'save') {
        foreach ((array) ($_POST['cell'] ?? []) as $employeeId => $dates) {
            foreach ((array) $dates as $date => $value) {
                $wanted[(string) $employeeId][(string) $date] = (string) $value;
            }
        }
    } elseif ($action === 'fill') {
        $value = hr_in('fill_value');
        $dayIndexes = array_map('intval', (array) ($_POST['fill_days'] ?? []));
        $ticked = array_map('strval', (array) ($_POST['employees'] ?? []));
        if (!$ticked || !$dayIndexes) {
            hr_flash('warning', 'Tick at least one employee and one day first.');
            hr_redirect($back);
        }
        foreach ($ticked as $employeeId) {
            foreach ($dayIndexes as $i) {
                if (isset($week['days'][$i])) {
                    $wanted[$employeeId][$week['days'][$i]] = $value;
                }
            }
        }
    } elseif ($action === 'copy') {
        $previous = $roster->week($department, $position, date('Y-m-d', strtotime("$monday -7 days")));
        foreach ($week['employees'] as $e) {
            foreach ($week['days'] as $i => $date) {
                $wanted[(string) $e['employee_id']][$date] = (string) ($previous['cells'][$e['employee_id']][$previous['days'][$i]] ?? '');
            }
        }
    }

    ['saved' => $saved, 'errors' => $errors, 'warnings' => $warnings] = $roster->saveCells($week, $wanted);
    // Notes (Save only): a note alone is not a work day.
    $notesSaved = $action === 'save' ? $roster->saveNotes($week, (array) ($_POST['note'] ?? [])) : 0;

    if ($errors) {
        hr_flash('danger', count($errors) . ' cell(s) not saved: ' . implode(' · ', array_slice($errors, 0, 6)) . (count($errors) > 6 ? ' …' : ''));
    }
    if ($warnings) {
        hr_flash('warning', implode(' ', array_keys($warnings)));
    }
    hr_flash($saved || $notesSaved ? 'success' : 'info', $saved || $notesSaved
        ? $saved . ' schedule cell(s)' . ($notesSaved ? " and $notesSaved note(s)" : '') . ' saved. The employees are told about their new schedule.'
        : 'Nothing changed.');
    hr_redirect($back);
}

// ---------- Page data ----------
$discord = $roster->discordOf($me);
$discordLink = $discord ? '' : hr3_discord_link('/hr3/shift/assign-shift.php');
$shifts = $roster->activeShifts();
$shiftLabel = static fn (array $s): string => $s['shift_code'] . ' (' . date('g:i A', strtotime($s['start_time'])) . '–' . date('g:i A', strtotime($s['end_time'])) . ')';

if ($isManager) {
    $departments = $roster->departments($ownDepartment, $userDepartment);
    $positions = $roster->positionsIn($department);
    if (!in_array($position, array_column($positions, 'position_id'), true)) {
        $position = '';
    }
    $week = $roster->week($department, $position, $monday);
    $published = $department !== '' && hr3_roster_is_published($department, $monday);
    $stats = $roster->stats();
    $keep = ['department' => $ownDepartment ? null : ($department ?: null), 'role' => $position ?: null];
} else {
    $year = max(2000, min(2100, (int) hr_get('year', date('Y'))));
    $month = max(1, min(12, (int) hr_get('month', date('m'))));
    $monthStart = sprintf('%04d-%02d-01', $year, $month);
    $monthEnd = date('Y-m-t', strtotime($monthStart));
    // Staff see only published weeks (app/Support/hr3/roster.php); a draft week shows a note instead.
    $draftWeeks = hr3_roster_draft_weeks($me, $monthStart, $monthEnd);
    $mine = $roster->mySchedule($me, $monthStart, $monthEnd);
    $myLeave = $roster->myLeave($me, $monthStart, $monthEnd);
    $monthHolidays = $roster->holidaysBetween($monthStart, $monthEnd);
    $allShifts = $roster->allShifts();
    $icsUrl = app_url('/hr3/shift/download-calendar.php') . '?' . http_build_query(['employee_id' => $me, 'month' => $month, 'year' => $year]);
    $feedUrl = $me !== '' ? hr3_calendar_feed_url($me) : null; // null until the calendar_feed migration is imported
    $prev = date('Y-m', strtotime("$monthStart -1 month"));
    $next = date('Y-m', strtotime("$monthStart +1 month"));
}

require APP_ROOT . '/resources/views/hr3/shift/assign-shift.php';
