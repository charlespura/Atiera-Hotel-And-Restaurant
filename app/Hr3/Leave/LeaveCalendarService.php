<?php

namespace App\Hr3\Leave;

use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/** Calendar data for the leave approvers who can see a department or the whole company. */
final class LeaveCalendarService
{
    public function __construct(private Settings $settings) {}

    /** @return array<int, array<mixed>> */
    public function departments(bool $all, string $ownDepartmentId): array
    {
        $query = DB::table('departments')->orderBy('name');
        if (! $all) {
            $query->where('department_id', $ownDepartmentId);
        }

        return $query->get(['department_id', 'name'])->map(fn ($row) => (array) $row)->all();
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function leaveByDate(string $first, string $last, string $departmentId): array
    {
        $leaves = DB::table('leave_requests as lr')->join('employees as e', 'e.employee_id', '=', 'lr.employee_id')
            ->join('leave_types as lt', 'lt.leave_type_id', '=', 'lr.leave_type_id')
            ->whereIn('lr.status', ['Approved', 'Pending'])->where('lr.start_date', '<=', $last)->where('lr.end_date', '>=', $first)
            ->when($departmentId !== '', fn ($query) => $query->where('e.department_id', $departmentId))
            ->orderBy('e.first_name')->orderBy('e.last_name')
            ->get(['lr.leave_request_id', 'lr.employee_id', 'lr.start_date', 'lr.end_date', 'lr.half_day', 'lr.counted_dates', 'lr.status', 'lt.leave_name',
                DB::raw("CONCAT(e.first_name, ' ', e.last_name) AS name")]);
        $byDate = [];
        foreach ($leaves as $leave) {
            $dates = json_decode((string) $leave->counted_dates, true);
            if (! is_array($dates)) {
                $dates = $this->dates($leave->start_date, $leave->end_date);
            }
            foreach ($dates as $date) {
                if (is_string($date) && $date >= $first && $date <= $last) {
                    $byDate[$date][] = (array) $leave;
                }
            }
        }

        return $byDate;
    }

    public function headcount(string $departmentId): int
    {
        return DB::table('employees')->whereIn('status', [1, 2])->when($departmentId !== '', fn ($query) => $query->where('department_id', $departmentId))->count();
    }

    /** @return array<int, array<mixed>> */
    public function blackouts(string $departmentId, string $first, string $last): array
    {
        return DB::table('leave_blackouts')->where('start_date', '<=', $last)->where('end_date', '>=', $first)
            ->when($departmentId !== '', fn ($query) => $query->where(fn ($q) => $q->whereNull('department_id')->orWhere('department_id', '')->orWhere('department_id', $departmentId)))
            ->orderBy('start_date')->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * One active holiday per date; regular holidays take precedence over special holidays.
     *
     * @return array<array-key, array<mixed>>
     */
    public function holidays(string $first, string $last): array
    {
        $rows = DB::table('holidays as h')->join('holiday_types as t', 't.holiday_type_id', '=', 'h.holiday_type_id')
            ->where('h.status', 'Active')->whereBetween('h.holiday_date', [$first, $last])
            ->whereIn('t.pay_rule', ['regular', 'special'])->orderByRaw("t.pay_rule = 'regular' DESC")
            ->get(['h.holiday_date', 'h.holiday_name', 't.type_name', 't.pay_rule']);
        $holidays = [];
        foreach ($rows as $row) {
            $holidays[$row->holiday_date] ??= (array) $row;
        }

        return $holidays;
    }

    public function maxOffPercent(): float
    {
        return (float) $this->settings->get('leave_max_off_percent', 30);
    }

    /** @return list<string> */
    private function dates(string $start, string $end): array
    {
        $dates = [];
        for ($day = strtotime((string) $start); $day !== false && $day <= strtotime((string) $end); $day = strtotime('+1 day', $day)) {
            $dates[] = date('Y-m-d', $day);
        }

        return $dates;
    }
}
