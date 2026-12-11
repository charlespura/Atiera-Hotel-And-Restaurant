<?php

namespace App\Http\Controllers\Hr3\Timesheet;

use App\Hr3\Timesheet\DashboardOverview;
use App\Hr3\Timesheet\DashboardService;
use App\Models\User;
use App\Shared\Approvals\ApprovalInbox;
use App\Shared\Navigation\PageAccess;
use App\Support\Access;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard (legacy app/Http/Controllers/Hr3/Timesheet/DashboardController.php): the first page after sign-in, for
 * every role.
 *  1. Welcome banner: greeting, what this person sees (company, department or own records), quick actions and My day.
 *  2. Needs your attention: My approvals by kind plus other to-dos, most urgent first.
 *  3. Department snapshot: a figure for each department the person has a permission in.
 *  4. Workforce, for attendance.view at department or all scope: today, trends, who is out, attendance watch, activity.
 *     The department filter is only for all scope; department scope always sees its own department.
 *     Personal view, for own scope: my month, the last 14 days, leave balances, shifts and requests.
 */
final class DashboardController
{
    private const BASE = '/hr3/timesheet/dashboard';

    /** hr_display_role(): the role shown under the greeting. */
    private const DISPLAY_ROLE_ORDER = ['Super Admin', 'Admin', 'HR3 Admin', 'Payroll Officer', 'Finance Manager', 'Accountant', 'Finance',
        'Administrative Officer', 'Procurement Officer', 'Inventory Officer', 'Front Desk Officer', 'Housekeeping Supervisor', 'Restaurant Supervisor',
        'Banquet Coordinator', 'Fleet Dispatcher', 'Recruiter', 'Training Officer', 'Manager', 'Restaurant Server', 'Kitchen Staff', 'Room Attendant',
        'Driver', 'Interviewer'];

    public function legacy(Request $request): RedirectResponse
    {
        return redirect(self::BASE.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 308);
    }

    public function index(Request $request, DashboardService $dashboard, DashboardOverview $overview, ApprovalInbox $approvals, PageAccess $pages, Access $access): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $me = $access->for($user);
        $now = time();

        $scope = $dashboard->scope($user);
        $team = $scope !== 'own';
        $withPay = $dashboard->canSeePay($user);
        $departments = $scope === 'all' ? $dashboard->departments() : [];
        $requested = (string) $request->query('dept', '');
        $department = in_array($requested, array_column($departments, 'department_id'), true) ? $requested : '';
        $days = in_array((int) $request->query('days'), DashboardService::PERIODS, true) ? (int) $request->query('days') : 30;

        $board = $overview->overview($user);
        $quick = $overview->quickActions($user, (int) $board['approvals']);
        $myDay = $dashboard->myDay($user, $now);
        $workforce = $team ? $dashboard->workforce($user, $scope, $department, $days, $withPay, $now) : null;
        $personal = $team ? null : $dashboard->personal($user, $now);

        $employee = $dashboard->employee((string) ($me['employee_id'] ?? ''));
        $firstName = trim((string) ($employee['preferred_name'] ?? '')) ?: trim((string) ($employee['first_name'] ?? '')) ?: $user->displayName();
        $hour = (int) date('G', $now);
        $departmentName = trim((string) ($employee['department'] ?? ''));
        $filteredName = $department !== '' ? (string) (array_column($departments, 'name', 'department_id')[$department] ?? '') : '';

        if ($workforce) {
            $workforce['activity'] = array_map(static fn (array $item): array => $item + ['ago' => DashboardService::ago($item['at'], $now),
                'when' => date('M j, Y g:i A', (int) strtotime($item['at']))], $workforce['activity']);
            $workforce['today_list'] = array_map(static fn (array $row): array => $row + ['initials' => DashboardService::initials($row['name']),
                'starts_at' => DashboardService::time($row['starts']), 'in_at' => DashboardService::time($row['first_in'])], $workforce['today_list']);
            foreach (['leave_soon', 'watch', 'hired'] as $list) {
                $workforce[$list] = array_map(static fn (array $row): array => $row + ['initials' => DashboardService::initials($row['name'])], $workforce[$list]);
            }
        }
        if ($personal) {
            $personal['requests'] = array_map(static fn (array $row): array => $row + ['ago' => DashboardService::ago($row['at'], $now)], $personal['requests']);
            $personal['shifts'] = array_map(static fn (array $row): array => $row + [
                'starts_at' => $row['start_time'] ? DashboardService::time($row['work_date'].' '.$row['start_time']) : null,
                'ends_at' => $row['start_time'] ? DashboardService::time($row['work_date'].' '.$row['end_time']) : null,
            ], $personal['shifts']);
            $personal['strip'] = array_map(static fn (array $day): array => $day + ['in_at' => $day['first_in'] ? DashboardService::time($day['first_in']) : null], $personal['strip']);
            if ($personal['payslip'] && $access->scope($user, 'payslip.view') === null) {
                $personal['payslip'] = null; // the last net pay shows only with payslip.view
            }
            if ($personal['payslip']) {
                $personal['payslip']['net_pay_text'] = Format::money($personal['payslip']['net_pay']);
            }
        }

        $link = static fn (string $path): ?string => $pages->link($user, $path);

        return Inertia::render('hr3/timesheet/dashboard', [
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'),
            'firstName' => $firstName,
            'today' => date('l, F j, Y', $now),
            'todayDate' => date('Y-m-d', $now),
            'thisMonth' => date('Y-m', $now),
            'monthName' => date('F', $now),
            'asOf' => date('g:i A', $now),
            'displayRole' => self::displayRole($me['roles']),
            'departmentName' => $departmentName,
            'filteredName' => $filteredName,
            'scope' => $scope,
            'scopeLabel' => match ($scope) {
                'all' => 'Company-wide view',
                'department' => 'Your department'.($departmentName !== '' ? ': '.$departmentName : ''),
                default => 'Your own records',
            },
            'quick' => $quick,
            'myDay' => $myDay,
            'todos' => $board['todos'],
            'approvals' => (int) $board['approvals'],
            'covering' => array_values(array_map(static fn (array $row): string => (string) $row[0], $board['covering'])),
            'escalationDays' => $approvals->escalationDays(),
            'cards' => $board['cards'],
            'groups' => array_map(static fn (array $group): string => $group[0], DashboardOverview::GROUPS),
            'departments' => $departments,
            'department' => $department,
            'days' => $days,
            'periods' => DashboardService::PERIODS,
            'grace' => $dashboard->grace(),
            'workforce' => $workforce,
            'personal' => $personal,
            'links' => [
                'timesheet' => $link('/hr3/timesheet/timesheet.php'),
                'inbox' => $link('/shared/approvals/inbox.php'),
                'time' => $link('/hr3/time-attendance/time.php'),
                'leave' => $link('/hr3/leave/assign-leave.php'),
                'claims' => $link('/hr3/claims/view-assign-claim.php'),
                'employees' => $link('/shared/employee/employee.php'),
                'exceptions' => $link('/hr3/time-attendance/exceptions.php'),
                'details' => $link('/shared/employee/view-personal-details.php'),
                'ess' => $link('/hr2/ess/home.php'),
                'balance' => $link('/hr3/leave/leave-balance.php'),
                'schedule' => $link('/hr3/shift/assign-shift.php'),
                'overtime' => $link('/hr3/overtime/requests.php'),
                'corrections' => $link('/hr3/time-attendance/corrections.php'),
            ],
        ]);
    }

    /** hr_display_role(). */
    public static function displayRole(array $roles): string
    {
        foreach (self::DISPLAY_ROLE_ORDER as $role) {
            if (in_array($role, $roles, true)) {
                return $role;
            }
        }
        foreach ($roles as $role) {
            if ($role !== 'Employee') {
                return (string) $role; // a custom role created on the Roles page
            }
        }

        return 'Employee';
    }
}
