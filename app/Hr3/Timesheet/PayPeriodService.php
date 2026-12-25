<?php

namespace App\Hr3\Timesheet;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * HR3 Cut-off review (legacy app/Hr3/Timesheet/PayPeriodService.php): the semi-monthly pay periods (1–15 and 16 to the
 * end of the month) with their timesheet totals, one period's employees, and approving or rejecting every Pending
 * timesheet of a period that the approver may decide (TimesheetService::apply(): their department or all for HR,
 * never their own, never on a date whose payroll is approved).
 *
 * The legacy SQL grouped with MariaDB's IF/DATE_FORMAT/LAST_DAY; here the rows are read once and grouped by
 * TimeRules::halfMonth() in PHP, which gives the same periods.
 */
final class PayPeriodService
{
    public function __construct(
        private Access $access,
        private AuditTrail $audit,
        private TimesheetService $timesheets,
        private TimesheetNotices $notices,
    ) {}

    /**
     * Each employee's totals per pay period, newest first, for the PDF: $scope 'own' sees only $userId; $filter holds
     * employee_name, department, position, status, start_date and end_date.
     *
     * @param  array<string, string>  $filter
     * @return list<array<string, mixed>>
     */
    public function totals(string $scope, string $userId, array $filter): array
    {
        $query = $this->base();
        if ($scope === 'own') {
            $query->where('t.user_id', $userId);
        } elseif (($filter['employee_name'] ?? '') !== '') {
            $query->whereRaw("CONCAT(e.first_name,' ',e.last_name) LIKE ?", ['%'.$filter['employee_name'].'%']);
        }
        foreach (['department' => 'e.department_id', 'position' => 'e.position_id', 'status' => 't.status'] as $key => $column) {
            if (($filter[$key] ?? '') !== '') {
                $query->where($column, (string) $filter[$key]);
            }
        }
        $start = (string) ($filter['start_date'] ?? '');
        $end = (string) ($filter['end_date'] ?? '');
        if ($start !== '' && $end !== '') {
            $query->whereBetween('t.period_start', [$start, $end]);
        } elseif ($start !== '') {
            $query->where('t.period_start', '>=', $start);
        } elseif ($end !== '') {
            $query->where('t.period_start', '<=', $end);
        }

        $groups = [];
        foreach ($query->get() as $row) {
            [$periodStart, $periodEnd] = TimeRules::halfMonth(substr((string) $row->period_start, 0, 10));
            $key = $row->user_id.'|'.$periodStart;
            $groups[$key] ??= [
                'user_id' => (string) $row->user_id,
                'employee_name' => (string) $row->employee_name,
                'department_name' => $row->department_name,
                'position_title' => $row->position_title,
                'period_start_15' => $periodStart,
                'period_end_15' => $periodEnd,
                'total_hours' => 0.0,
                'overtime_hours' => 0.0,
                'undertime_hours' => 0.0,
                'break_hours' => 0.0,
                'statuses' => [],
            ];
            foreach (['total_hours', 'overtime_hours', 'undertime_hours', 'break_hours'] as $sum) {
                $groups[$key][$sum] += (float) $row->{$sum};
            }
            $groups[$key]['statuses'][] = (string) $row->status;
        }
        $rows = array_map(static function (array $group): array {
            $group['status'] = self::rollUp($group['statuses']);
            unset($group['statuses']);

            return $group;
        }, array_values($groups));
        usort($rows, static fn (array $a, array $b): int => strcmp($b['period_start_15'], $a['period_start_15']));

        return $rows;
    }

    /**
     * The pay periods this person sees, newest first: their own timesheets ($scope 'own'), or those of the employees
     * they approve.
     *
     * @return list<array{period_start_15: string, period_end_15: string, statuses: string, timesheets: int, people: int, pending: int, hours: float}>
     */
    public function periods(User $user, string $scope): array
    {
        $query = DB::table('timesheet as t')->join('employees as e', 'e.user_id', '=', 't.user_id');
        if ($scope === 'own') {
            $query->where('t.user_id', $user->user_id);
        } else {
            [$sql, $args] = $this->access->scopeWhere($user, 'timesheet.approve', 'e');
            $query->whereRaw($sql, $args);
        }

        $periods = [];
        foreach ($query->get(['t.user_id', 't.period_start', 't.status', 't.total_hours']) as $row) {
            [$start, $end] = TimeRules::halfMonth(substr((string) $row->period_start, 0, 10));
            $periods[$start] ??= ['period_start_15' => $start, 'period_end_15' => $end, 'statuses' => [], 'timesheets' => 0, 'people' => [], 'pending' => 0, 'hours' => 0.0];
            $periods[$start]['statuses'][(string) $row->status] = true;
            $periods[$start]['timesheets']++;
            $periods[$start]['people'][(string) $row->user_id] = true;
            $periods[$start]['pending'] += $row->status === 'Pending' ? 1 : 0;
            $periods[$start]['hours'] += (float) $row->total_hours;
        }
        krsort($periods);

        return array_values(array_map(static fn (array $p): array => [
            'period_start_15' => $p['period_start_15'],
            'period_end_15' => $p['period_end_15'],
            'statuses' => implode(',', array_keys($p['statuses'])),
            'timesheets' => $p['timesheets'],
            'people' => count($p['people']),
            'pending' => $p['pending'],
            'hours' => round($p['hours'], 2),
        ], $periods));
    }

    /**
     * One period's employees with their totals, by last name: employees see their own row, department approvers their
     * department (and themselves), HR everyone.
     *
     * @return list<array<string, mixed>>
     */
    public function employeesIn(string $viewStart, string $viewEnd, string $scope, string $userId, string $departmentId): array
    {
        $query = DB::table('timesheet as t')
            ->leftJoin('employees as e', 'e.user_id', '=', 't.user_id')
            ->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
            ->leftJoin('positions as p', 'p.position_id', '=', 'e.position_id')
            ->whereRaw('DATE(t.period_start) BETWEEN ? AND ?', [$viewStart, $viewEnd]);
        if ($scope === 'own') {
            $query->where('t.user_id', $userId);
        } elseif ($scope === 'department') {
            $query->where(fn ($q) => $q->where('e.department_id', $departmentId)->orWhere('t.user_id', $userId));
        }

        $people = [];
        foreach ($query->get(['t.user_id', 't.period_start', 't.status', 't.total_hours', 't.overtime_hours', 't.undertime_hours', 'e.first_name', 'e.last_name', 'd.name as department_name', 'p.title as position_title']) as $row) {
            $name = trim(implode(' ', array_filter([(string) $row->first_name, (string) $row->last_name], static fn (string $part): bool => $part !== '')));
            $person = $people[(string) $row->user_id] ?? [
                'employee_name' => $name !== '' ? $name : 'N/A',
                'last_name' => (string) $row->last_name,
                'department_name' => $row->department_name !== null ? (string) $row->department_name : null,
                'position_title' => $row->position_title !== null ? (string) $row->position_title : null,
                'total_hours' => 0.0,
                'overtime' => 0.0,
                'undertime' => 0.0,
                'days' => [],
                'statuses' => [],
            ];
            $person['total_hours'] += (float) $row->total_hours;
            $person['overtime'] += (float) $row->overtime_hours;
            $person['undertime'] += (float) $row->undertime_hours;
            $person['days'][substr((string) $row->period_start, 0, 10)] = true;
            $person['statuses'][] = (string) $row->status;
            $people[(string) $row->user_id] = $person;
        }
        uasort($people, static fn (array $a, array $b): int => strcmp($a['last_name'], $b['last_name']));

        return array_values(array_map(static fn (array $person): array => [
            'employee_name' => $person['employee_name'],
            'department_name' => $person['department_name'],
            'position_title' => $person['position_title'],
            'total_hours' => round($person['total_hours'], 2),
            'overtime' => round($person['overtime'], 2),
            'undertime' => round($person['undertime'], 2),
            'days_worked' => count($person['days']),
            'status' => self::rollUp($person['statuses']),
        ], $people));
    }

    /**
     * Approve or reject ($action 'Approved' or 'Rejected') every Pending timesheet from $periodStart to $periodEnd that
     * the approver may decide. The employees are told (one message each) and the decision is audited. Returns the
     * flash type and message.
     *
     * @return array{0: 'success'|'danger', 1: string}
     */
    public function decidePeriod(User $user, string $action, string $periodStart, string $periodEnd): array
    {
        [$sql, $args] = $this->access->scopeWhere($user, 'timesheet.approve', 'e');
        $ids = array_values(DB::table('timesheet as t')->join('employees as e', 'e.user_id', '=', 't.user_id')
            ->where('t.status', 'Pending')->whereBetween('t.period_start', [$periodStart, $periodEnd])->whereRaw($sql, $args)
            ->pluck('t.timesheet_id')->map(static fn ($id): string => (string) $id)->all());
        $changing = $this->notices->changing($ids, $action, true);
        $decided = $this->timesheets->apply($user, $ids, $action);
        $this->notices->decided(array_values(array_intersect($changing, $decided['changed']))); // one message per employee
        $this->audit->log('timesheet.period.'.['Approved' => 'approve', 'Rejected' => 'reject'][$action], [
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'status' => $action,
            'changed' => $decided['changed'],
            'skipped' => $decided['skipped'],
        ], ['description' => $action." pending timesheets from $periodStart to $periodEnd (".count($decided['changed']).' changed)']);

        $skippedCount = count($decided['skipped']);

        return [$decided['changed'] ? 'success' : 'danger', $decided['changed']
            ? count($decided['changed'])." pending timesheet(s) from $periodStart to $periodEnd set to $action.".($skippedCount ? " $skippedCount skipped (your own, or the payroll is approved)." : '')
            : 'No pending timesheets you can decide in that period.'];
    }

    /**
     * The period totals as the HTML of the PDF report, with the cumulative hours at the bottom.
     *
     * @param list<array<string, mixed>> $rows
     */
    public static function reportHtml(array $rows): string
    {
        $totalWorkedHours = 0;
        $logo = public_path('picture/logo2.png');
        $html = '
    <div style="text-align:center; margin-bottom:20px;">
        <img src="'.e($logo).'" style="width:100px; height:auto; margin-bottom:10px;">
        <div style="font-size:18px; font-weight:bold;">ATIÉRA Hotel and Restaurant</div>
    </div>
    <h2 style="text-align:center; margin-bottom:15px;">Timesheet Report</h2>
    <table border="1" cellpadding="5" cellspacing="0" width="100%">
        <thead>
            <tr style="background-color:#f2f2f2;">
                <th>Employee</th><th>Department</th><th>Position</th><th>Period</th>
                <th>Total Hours</th><th>Overtime</th><th>Undertime</th><th>Break</th><th>Status</th>
            </tr>
        </thead>
        <tbody>';

        if ($rows) {
            foreach ($rows as $row) {
                $totalHours = (float) $row['total_hours'];
                $totalWorkedHours += $totalHours;
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
                $html .= '<tr>
                <td>'.e($row['employee_name']).'</td>
                <td>'.e($row['department_name'] ?? 'N/A').'</td>
                <td>'.e($row['position_title'] ?? 'N/A').'</td>
                <td>'.e($row['period_start_15']).' → '.e($row['period_end_15']).'</td>
                <td>'.$hours.' hrs '.$minutes.' mins</td>
                <td>'.round((float) $row['overtime_hours'], 2).' hrs</td>
                <td>'.round((float) $row['undertime_hours'], 2).' hrs</td>
                <td>'.round((float) $row['break_hours'], 2).' hrs</td>
                <td>'.e($row['status']).'</td>
            </tr>';
            }
        } else {
            $html .= '<tr><td colspan="9" style="text-align:center;">No records found</td></tr>';
        }
        $html .= '</tbody></table>';
        $totalHrs = floor($totalWorkedHours);
        $totalMins = round(($totalWorkedHours - $totalHrs) * 60);

        return $html.'<p style="text-align:right; font-weight:bold; margin-top:10px;">
                Total Hours Worked: '.$totalHrs.' hrs '.$totalMins.' mins
              </p>';
    }

    /**
     * "Rejected" if any is rejected, else "Pending" if any is pending, else "Approved".
     *
     * @param array<mixed> $statuses
     */
    public static function rollUp(array $statuses): string
    {
        return in_array('Rejected', $statuses, true) ? 'Rejected' : (in_array('Pending', $statuses, true) ? 'Pending' : 'Approved');
    }

    private function base(): Builder
    {
        return DB::table('timesheet as t')
            ->join('employees as e', 't.user_id', '=', 'e.user_id')
            ->leftJoin('departments as d', 'e.department_id', '=', 'd.department_id')
            ->leftJoin('positions as p', 'e.position_id', '=', 'p.position_id')
            ->select(['t.user_id', 't.period_start', 't.status', 't.total_hours', 't.overtime_hours', 't.undertime_hours', 't.break_hours', 'd.name as department_name', 'p.title as position_title'])
            ->selectRaw("CONCAT(e.first_name, ' ', e.last_name) AS employee_name");
    }
}
