<?php

namespace App\Hr3\TimeAttendance;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use DateTimeImmutable;

/**
 * HR3 Employee attendance report (legacy public/hr3/time-attendance/employee-attendance-report.php): the attendance
 * rows in the viewer's attendance.view scope, filtered by name and dates, laid out as the legacy landscape PDF.
 */
final class AttendanceReportService
{
    public function __construct(private Access $access) {}

    /** Why the dates cannot be exported, or null when they can (real dates, From not after To, at most a year). */
    public function dateError(string $start, string $end): ?string
    {
        $isDate = static function (string $value): bool {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $date !== false && $date->format('Y-m-d') === $value;
        };
        if (($start !== '' && ! $isDate($start)) || ($end !== '' && ! $isDate($end))) {
            return 'Choose valid From and To dates on the Attendance log, then export again.';
        }
        if ($start !== '' && $end !== '' && $start > $end) {
            return 'The From date is after the To date. Fix the dates on the Attendance log, then export again.';
        }
        if ($start !== '' && $end !== '' && (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days > 366) {
            return 'Export at most one year at a time.';
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public function rows(User $user, string $employee, string $start, string $end): array
    {
        [$scopeSql, $params] = $this->access->scopeWhere($user, 'attendance.view', 'e');
        $sql = "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name, p.title AS position,
                       u.username, s.work_date, a.clock_in, a.clock_out, a.break_in, a.break_out, a.break_violation, a.break_over_minutes,
                       a.hours_worked, a.remarks
                  FROM attendance a
                  JOIN users u ON a.user_id = u.user_id
                  JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                  JOIN employees e ON s.employee_id = e.employee_id
                  LEFT JOIN departments d ON e.department_id = d.department_id
                  LEFT JOIN positions p ON e.position_id = p.position_id
                 WHERE 1=1 AND $scopeSql";
        if ($employee !== '') {
            $sql .= " AND CONCAT(e.first_name, ' ', e.last_name) LIKE ?";
            $params[] = '%'.$employee.'%';
        }
        if ($start !== '') {
            $sql .= ' AND s.work_date >= ?';
            $params[] = $start;
        }
        if ($end !== '') {
            $sql .= ' AND s.work_date <= ?';
            $params[] = $end;
        }

        return Db::all($sql.' ORDER BY e.employee_id ASC, s.work_date DESC', $params);
    }

    /** formatHoursWorked(): "7h 30m", "0m", or "-" when there is no value. */
    public static function hours(mixed $decimalHours): string
    {
        if ($decimalHours === null || $decimalHours === '') {
            return '-';
        }
        $totalMinutes = (int) round((float) $decimalHours * 60);
        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;
        $text = ($hours > 0 ? $hours.'h ' : '').($minutes > 0 ? $minutes.'m' : '');

        return $hours === 0 && $minutes === 0 ? '0m' : $text;
    }

    /** @param list<array<string, mixed>> $rows */
    public function html(array $rows, string $generatedAt): string
    {
        $e = static fn (mixed $value): string => htmlspecialchars((string) $value);
        $html = '
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
h2 { text-align: center; margin-bottom: 8px; }
table { width: 100%; border-collapse: collapse; }
th, td { border: 1px solid #999; padding: 6px; vertical-align: top; }
th { background: #f0f0f0; font-size: 9px; }
.small { font-size: 9px; color: #555; }
.violation { background-color: #fde2e2; }
</style>

<h2>Employee Attendance Report</h2>
<p>Generated on: '.$generatedAt.'</p>

<table>
<thead>
<tr>
    <th>Employee</th>
    <th>Username</th>
    <th>Date</th>
    <th>Clock in</th>
    <th>Clock out</th>
    <th>Break</th>
    <th>Violation</th>
    <th>Hours</th>
    <th>Remarks</th>
</tr>
</thead>
<tbody>
';
        foreach ($rows as $row) {
            $html .= '<tr class="'.($row['break_violation'] ? 'violation' : '').'">
            <td><strong>'.$e($row['employee_name']).'</strong><br>
                         <span class="small">'.$e($row['position']).' • '.$e($row['department_name']).'<br>
                         ID: '.$e($row['employee_id']).'</span></td>
            <td>'.$e($row['username']).'</td>
            <td>'.$e($row['work_date']).'</td>
            <td>'.$e($row['clock_in'] ?? '-').'</td>
            <td>'.$e($row['clock_out'] ?? '-').'</td>
            <td>In: '.$e($row['break_in'] ?? '-').'<br>Out: '.$e($row['break_out'] ?? '-').'</td>
            <td>'.($row['break_violation'] ? 'Exceeded '.(int) $row['break_over_minutes'].' min' : '-').'</td>
            <td>'.self::hours($row['hours_worked']).'</td>
            <td>'.$e($row['remarks'] ?? '-').'</td>
        </tr>';
        }
        if ($rows === []) {
            $html .= '<tr><td colspan="9" style="text-align:center;">No attendance records found</td></tr>';
        }

        return $html.'</tbody></table>';
    }
}
