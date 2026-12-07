<?php

namespace Atiera\Hr3\Leave;

/**
 * HR3 Leave calendar: who is off each day of a month, the blackout dates and holidays, and how many people a
 * department has, so an approver sees coverage before deciding.
 *
 * Needs app/Support/hr3/leave.php.
 */
final class LeaveCalendarService
{
    /** Departments the calendar can show: every one, or only $ownDepartmentId. */
    public function departments(bool $all, string $ownDepartmentId): array
    {
        return $all ? hr_all('SELECT department_id, name FROM departments ORDER BY name')
            : hr_all('SELECT department_id, name FROM departments WHERE department_id = ?', [$ownDepartmentId]);
    }

    /**
     * Approved and pending leave from $first to $last (Y-m-d), by date: each date lists the requests that count it.
     * $departmentId '' = everyone.
     */
    public function leaveByDate(string $first, string $last, string $departmentId): array
    {
        $params = [$last, $first];
        $deptWhere = '';
        if ($departmentId !== '') {
            $deptWhere = ' AND e.department_id = ?';
            $params[] = $departmentId;
        }
        $byDate = [];
        foreach (hr_all("SELECT lr.leave_request_id, lr.employee_id, lr.start_date, lr.end_date, lr.half_day, lr.counted_dates, lr.status, lt.leave_name,
                                CONCAT(e.first_name, ' ', e.last_name) AS name
                           FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                          WHERE lr.status IN ('Approved', 'Pending') AND lr.start_date <= ? AND lr.end_date >= ?$deptWhere ORDER BY name", $params) as $leave) {
            foreach (hr3_leave_dates_of($leave) as $date) {
                if ($date >= $first && $date <= $last) {
                    $byDate[$date][] = $leave;
                }
            }
        }
        return $byDate;
    }

    /** Active employees of a department ('' = everyone). */
    public function headcount(string $departmentId): int
    {
        return (int) hr_val('SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2)' . ($departmentId !== '' ? ' AND e.department_id = ?' : ''), $departmentId !== '' ? [$departmentId] : []);
    }

    /** Blackouts from $first to $last: a department's own and the hotel-wide ones, or every one for everyone. */
    public function blackouts(string $departmentId, string $first, string $last): array
    {
        $blackouts = hr3_leave_blackouts($departmentId !== '' ? $departmentId : null, $first, $last);
        if ($departmentId === '') {
            $blackouts = hr_all('SELECT * FROM leave_blackouts WHERE start_date <= ? AND end_date >= ? ORDER BY start_date', [$last, $first]);
        }
        return $blackouts;
    }

    /** The holiday of each date from $first to $last that has one (hr3_holiday()), by date. */
    public function holidays(string $first, string $last): array
    {
        $holidays = [];
        for ($d = strtotime($first); $d <= strtotime($last); $d = strtotime('+1 day', $d)) {
            $date = date('Y-m-d', $d);
            $holidays[$date] = hr3_holiday($date);
        }
        return $holidays;
    }

    /** Above this share of a department off (percent), a day is marked as short-staffed. */
    public function maxOffPercent(): float
    {
        return (float) hr_setting('leave_max_off_percent', 30);
    }
}
