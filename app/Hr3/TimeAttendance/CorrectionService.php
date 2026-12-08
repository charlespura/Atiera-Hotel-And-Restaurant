<?php

namespace Atiera\Hr3\TimeAttendance;

/**
 * HR3 Attendance corrections: the lists of the Corrections page. Filing, approving, rejecting and cancelling a
 * correction are hr3_correction_file / _approve / _reject / _cancel in app/Hr3/TimeAttendance/exceptions.php.
 *
 * Needs app/Hr3/TimeAttendance/exceptions.php.
 */
final class CorrectionService
{
    public const STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'];
    public const SOURCES = ['Employee', 'HR entry'];

    /**
     * The active employees with an account HR may enter a correction for (attendance.correction.approve scope),
     * never $myEmployeeId: employee_id => "Name (CODE · Department)".
     */
    public function employeesFor(string $myEmployeeId): array
    {
        [$where, $params] = hr_scope_filter('attendance.correction.approve');
        $employees = [];
        foreach (hr_all("SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, d.name AS department_name
                           FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                          WHERE e.status = 1 AND e.user_id IS NOT NULL AND e.employee_id <> ? AND $where ORDER BY name", [$myEmployeeId, ...$params]) as $e) {
            $employees[(string) $e['employee_id']] = $e['name'] . ' (' . trim(($e['employee_code'] ?? '') . ' · ' . ($e['department_name'] ?? ''), ' ·') . ')';
        }
        return $employees;
    }

    /** The day to fill in: $date when it can be corrected, else the first day without a pending correction. */
    public static function chosenDay(array $days, ?string $date): ?array
    {
        $chosen = null;
        foreach ($days as $day) {
            if ($day['date'] === $date && !$day['pending']) {
                $chosen = $day;
            }
        }
        return $chosen ?? array_values(array_filter($days, static fn (array $d): bool => !$d['pending']))[0] ?? null;
    }

    /** The employee's own corrections, newest first (at most 100). */
    public function mine($employeeId): array
    {
        return hr_all("SELECT * FROM attendance_corrections WHERE employee_id = ? ORDER BY created_at DESC LIMIT 100", [$employeeId]);
    }

    /** Pending corrections the approver may decide: in their scope, never their own or ones they filed. */
    public function queue(string $myEmployeeId, string $myUserId): array
    {
        [$where, $params] = hr_scope_filter('attendance.correction.approve');
        return hr_all(
            "SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, e.department_id, d.name AS department_name, s.name AS shift_name, s.start_time, s.end_time
                           FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                           JOIN employee_schedules es ON es.schedule_id = c.schedule_id LEFT JOIN shifts s ON s.shift_id = es.shift_id
                          WHERE c.status = 'Pending' AND c.employee_id <> ? AND c.requested_by <> ? AND $where ORDER BY c.work_date, c.created_at",
            [$myEmployeeId, $myUserId, ...$params]
        );
    }

    /** Every correction in the approver's scope matching $filters (q, from, to, status, source), at most 500. */
    public function history(array $filters): array
    {
        [$where, $params] = hr_scope_filter('attendance.correction.approve');
        $hw = [$where, 'c.work_date BETWEEN ? AND ?'];
        $hp = [...$params, $filters['from'], $filters['to']];
        if ($filters['q'] !== '') {
            $hw[] = "(CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.employee_code LIKE ?)";
            array_push($hp, '%' . $filters['q'] . '%', '%' . $filters['q'] . '%');
        }
        foreach (['status', 'source'] as $key) {
            if ($filters[$key] !== '') {
                $hw[] = "c.$key = ?";
                $hp[] = $filters[$key];
            }
        }
        return hr_all("SELECT c.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code,
                              COALESCE(CONCAT(fe.first_name, ' ', fe.last_name), fu.username) AS filed_by_name,
                              COALESCE(CONCAT(re.first_name, ' ', re.last_name), ru.username) AS reviewed_by_name
                         FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id
                         LEFT JOIN users fu ON fu.user_id = COALESCE(c.filed_by, c.requested_by) LEFT JOIN employees fe ON fe.user_id = COALESCE(c.filed_by, c.requested_by)
                         LEFT JOIN users ru ON ru.user_id = c.reviewed_by LEFT JOIN employees re ON re.user_id = c.reviewed_by
                        WHERE " . implode(' AND ', $hw) . ' ORDER BY c.work_date DESC, c.created_at DESC LIMIT 500', $hp);
    }
}
