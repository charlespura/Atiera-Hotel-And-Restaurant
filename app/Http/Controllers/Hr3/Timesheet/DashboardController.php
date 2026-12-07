<?php

/**
 * Dashboard (/hr3/timesheet/dashboard.php through public/router.php, which signs the user in first): the first page after sign-in, for every
 * role. Data comes from app/Support/shared/dashboard.php; the page is resources/views/hr3/timesheet/dashboard.php.
 *
 *  1. Welcome banner: greeting, what this person sees (company, department or own records), quick actions and My day
 *     (today's shift, clock-in, leave).
 *  2. Needs your attention: My approvals by kind plus other to-dos, most urgent first.
 *  3. Department snapshot: a figure for each department the person has a permission in (partials/hr-overview.php).
 *  4. Workforce, for attendance.view at department or all scope: today, trends, who is out, attendance watch, activity.
 *     The department filter is only for all scope; department scope always sees its own department.
 *     Personal view, for own scope: my month, the last 14 days, leave balances, shifts and requests.
 */

use Atiera\Hr3\Timesheet\DashboardService;

require_once APP_ROOT . '/app/Support/shared/dashboard.php';
require_once APP_ROOT . '/config/heartbeat.php';
updateModuleHeartbeat('HR3 Dashboard');

$me = hr_me();
$scope = dash_scope();
$team = $scope !== 'own';
$withPay = dash_can_see_pay();
$dashboardData = new DashboardService();
$departments = $scope === 'all' ? $dashboardData->departments() : [];
$department = in_array(hr_get('dept'), array_column($departments, 'department_id'), true) ? hr_get('dept') : '';
$days = in_array((int) hr_get('days'), DASH_PERIODS, true) ? (int) hr_get('days') : 30;

$overview = dash_overview();
$todos = $overview['todos'];
$myDay = dash_my_day();
$quick = dash_quick_actions($overview['approvals']);
$workforce = $team ? dash_workforce($scope, $department, $days, $withPay) : null;
$personal = $team ? null : dash_personal();

$employee = $dashboardData->employee((string) ($me['employee_id'] ?? ''));
$firstName = trim((string) ($employee['preferred_name'] ?? '')) ?: trim((string) ($employee['first_name'] ?? '')) ?: (string) $me['name'];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$departmentName = trim((string) ($employee['department'] ?? ''));
$filteredName = $department !== '' ? (string) (array_column($departments, 'name', 'department_id')[$department] ?? '') : '';
$scopeLabel = match ($scope) {
    'all' => 'Company-wide view',
    'department' => 'Your department' . ($departmentName !== '' ? ': ' . $departmentName : ''),
    default => 'Your own records',
};
$query = array_filter(['dept' => $department, 'days' => $days !== 30 ? $days : null]);
$selfUrl = app_url('/hr3/timesheet/dashboard.php') . ($query ? '?' . http_build_query($query) : '');
$inboxUrl = dash_link('/shared/approvals/inbox.php');
$plural = static fn (int $n, string $word): string => $n . ' ' . $word . ($n === 1 ? '' : 's');
$num = static fn (float $v): string => rtrim(rtrim(number_format($v, 1), '0'), '.');
$pct = static fn (?float $v): string => $v === null ? '—' : $num($v) . '%';

$stateLabels = ['on_time' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'not_in' => 'Not in', 'leave' => 'Leave', 'holiday' => 'Holiday', 'upcoming' => 'Shift', 'off' => 'Off'];

// Chart data: attendance per day and leave days per month (also shown as tables).
$chartData = null;
if ($workforce) {
    $trend = $workforce['trend'];
    $months = $workforce['leave_months'];
    $thisMonth = date('Y-m');
    $chartData = [
        'trend' => [
            'labels' => array_map(static fn ($d) => date('M j', strtotime($d)), array_keys($trend)),
            'expected' => array_values(array_map(static fn ($t) => $t['scheduled'] - $t['leave'], $trend)),
            'present' => array_values(array_column($trend, 'present')),
            'late' => array_values(array_column($trend, 'late')),
        ],
        'leave' => [
            'labels' => array_map(static fn ($m) => date('M Y', strtotime("$m-01")), array_keys($months)),
            'days' => array_values(array_column($months, 'days')),
            'ahead' => array_map(static fn ($m) => $m > $thisMonth, array_keys($months)),
        ],
        'today' => [
            'labels' => ['On time', 'Late', 'Not in', 'Shift not started'],
            'values' => [max(0, $workforce['today_state']['present'] - $workforce['today_state']['late']), $workforce['today_state']['late'],
                $workforce['today_state']['not_in'], $workforce['today_state']['upcoming']],
            'present' => $workforce['today_state']['present'],
            'scheduled' => max(0, $workforce['today_state']['scheduled'] - $workforce['today_state']['leave']),
        ],
    ];
}

require APP_ROOT . '/resources/views/hr3/timesheet/dashboard.php';
