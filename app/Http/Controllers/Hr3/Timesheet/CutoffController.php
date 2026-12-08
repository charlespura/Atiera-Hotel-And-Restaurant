<?php

/**
 * HR3 → HR4 hand-off (/hr3/timesheet/cutoff.php through public/router.php, which signs the user in first): the cut-off checklist and closing.
 * The rules are in app/Hr3/Timesheet/cutoff.php; the page is resources/views/hr3/timesheet/cutoff.php.
 *   Managers (timesheet.approve, department) see their department's open items so they can clear them.
 *   HR (timesheet.approve, everyone) closes the period once it has ended; its HR3 records are then final and
 *   payroll is told. Payroll officers (payroll.run) see the status.
 */

use Atiera\Hr3\Timesheet\CutoffService;

require_once APP_ROOT . '/app/Hr3/Timesheet/cutoff.php';
if (!hr_scope_at_least('timesheet.approve', 'department') && !hr_can('payroll.run')) {
    hr_forbidden();
}

$hr = hr_scope('timesheet.approve') === 'all';
$seesAll = $hr || hr_can('payroll.run');
$periods = hr3_cutoff_periods(8);
$pick = hr_date_in('start');
[$start, $end] = $pick ? hr3_half_month($pick) : $periods[1]; // the last finished period by default
$departmentId = $seesAll ? (hr_get('department') ?: null) : (string) ($_SESSION['department_id'] ?? '');

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    [$postStart, $postEnd] = hr3_half_month(hr_date_in('start') ?? $start);
    if ($action === 'refresh') {
        if (!hr_scope_at_least('timesheet.approve', 'department')) {
            hr_forbidden();
        }
        hr3_cutoff_refresh($postStart, $postEnd);
        hr_flash('success', 'Checked again: absences, timesheets and attendance exceptions are up to date.');
    } elseif ($action === 'close') {
        $done = hr3_cutoff_close($postStart, $postEnd, hr_in('override'));
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    } elseif ($action === 'reopen') {
        $done = hr3_cutoff_reopen($postStart, $postEnd, hr_in('reason'));
        hr_flash($done['ok'] ? 'success' : 'danger', $done['message']);
    }
    hr_redirect(hr_self(array_filter(['start' => $postStart, 'department' => $seesAll ? hr_in('department') : ''])));
}

$cutoff = hr3_cutoff_get($start, $end);
$closed = $cutoff && $cutoff['status'] === 'Closed';
$checklist = hr3_cutoff_checklist($start, $end, $departmentId ?: null);
$blocking = hr3_cutoff_blocking($checklist);
$ended = $end < date('Y-m-d');
$cutoffData = new CutoffService();
$departments = $seesAll ? $cutoffData->departments() : [];
$payroll = $cutoffData->payrollFor($start, $end);
$label = hr3_period_label($start, $end);
$payrollFinal = $payroll && in_array($payroll['status'], ['Approved', 'Released'], true); // already final through payroll

require APP_ROOT . '/resources/views/hr3/timesheet/cutoff.php';
