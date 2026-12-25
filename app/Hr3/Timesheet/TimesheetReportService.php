<?php

namespace App\Hr3\Timesheet;

use Illuminate\Support\Facades\DB;

/**
 * HR3 Timesheet report (legacy app/Hr3/Timesheet/TimesheetReportService.php): one employee's timesheets for a date
 * range, with the totals. Managers pick from their department, HR from everyone; employees see only their own.
 */
final class TimesheetReportService
{
    /** The department of the person with this login, for department scope. */
    public function departmentOfUser(string $userId): ?string
    {
        $department = DB::table('employees')->where('user_id', $userId)->value('department_id');

        return $department !== null ? (string) $department : null;
    }

    /**
     * The employees this person reports on: everyone for 'all', their department for 'department', nobody otherwise.
     *
     * @return list<array{user_id: string|null, full_name: string}>
     */
    public function employees(string $scope, ?string $departmentId): array
    {
        if ($scope === 'all') {
            $rows = DB::select("SELECT user_id, CONCAT(first_name,' ',last_name) AS full_name FROM employees ORDER BY first_name");
        } elseif ($scope === 'department' && $departmentId) {
            $rows = DB::select("SELECT user_id, CONCAT(first_name,' ',last_name) AS full_name FROM employees WHERE department_id = ? ORDER BY first_name", [$departmentId]);
        } else {
            return [];
        }

        return array_map(static fn (\stdClass $row): array => [
            'user_id' => $row->user_id !== null ? (string) $row->user_id : null,
            'full_name' => (string) $row->full_name,
        ], array_values($rows));
    }

    /**
     * The timesheets in scope, newest first, of one login ($selectedUserId, '' for all) and dates.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $scope, ?string $departmentId, string $userId, string $selectedUserId, string $startDate, string $endDate): array
    {
        $where = [];
        $params = [];
        if ($scope === 'department' && $departmentId) {
            $where[] = 'e.department_id = ?';
            $params[] = $departmentId;
        } elseif ($scope === 'own') {
            $where[] = 't.user_id = ?'; // no employees to report on: never someone else's timesheets
            $params[] = $userId;
        }
        if ($selectedUserId !== '') {
            $where[] = 't.user_id = ?';
            $params[] = $selectedUserId;
        }
        if ($startDate && $endDate) {
            $where[] = 't.period_start BETWEEN ? AND ?';
            array_push($params, $startDate, $endDate);
        } elseif ($startDate) {
            $where[] = 't.period_start >= ?';
            $params[] = $startDate;
        } elseif ($endDate) {
            $where[] = 't.period_start <= ?';
            $params[] = $endDate;
        }
        $whereSql = $where ? 'WHERE '.implode(' AND ', $where) : '';

        return array_values(array_map(static fn (\stdClass $row): array => (array) $row, DB::select("SELECT t.*, CONCAT(e.first_name,' ',e.last_name) AS employee_name
                  FROM timesheet t INNER JOIN employees e ON t.user_id = e.user_id
                  $whereSql
                 ORDER BY t.period_start DESC", $params)));
    }

    /**
     * The report as the HTML of the PDF.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function reportHtml(array $rows, string $employeeName, string $startDate, string $endDate, float $totalHours): string
    {
        $html = '<!DOCTYPE html>
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; }
            .header { text-align: center; margin-bottom: 30px; }
            .header img { width: 100px; height: auto; margin-bottom: 10px; }
            .hotel-name { font-size: 20px; font-weight: bold; color: #333; margin-bottom: 5px; }
            .report-title { font-size: 24px; font-weight: bold; color: #2563eb; margin-bottom: 20px; text-align: center; }
            .info-section { background: #f3f4f6; padding: 15px; border-radius: 8px; margin-bottom: 25px; }
            .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; }
            .info-item { font-size: 14px; }
            .info-item strong { color: #374151; }
            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
            th { background-color: #2563eb; color: white; padding: 12px; font-size: 14px; }
            td { padding: 10px; border: 1px solid #e5e7eb; font-size: 13px; }
            tr:nth-child(even) { background-color: #f9fafb; }
            .total-section { text-align: right; font-size: 16px; font-weight: bold; margin-top: 20px; padding: 15px; background: #f3f4f6; border-radius: 8px; }
        </style>
    </head>
    <body>';
        $html .= '<div class="header">
        <img src="'.e(public_path('picture/logo2.png')).'">
        <div class="hotel-name">ATIÉRA Hotel and Restaurant</div>
    </div>';
        $html .= '<div class="report-title">Timesheet Report</div>';
        $html .= '<div class="info-section">
        <div class="info-grid">
            <div class="info-item"><strong>Employee:</strong> '.e($employeeName).'</div>
            <div class="info-item"><strong>Period:</strong> '.e($startDate).' → '.e($endDate).'</div>
        </div>
    </div>';
        $html .= '<table>
        <thead>
            <tr>
                <th>Period</th>
                <th>Total Hours</th>
                <th>Overtime</th>
                <th>Undertime</th>
                <th>Break</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>';
        if ($rows) {
            foreach ($rows as $row) {
                $total = (float) $row['total_hours'];
                $hours = floor($total);
                $minutes = round(($total - $hours) * 60);
                $html .= '<tr>
                <td>'.e((string) $row['period_start']).' → '.e((string) $row['period_end']).'</td>
                <td>'.$hours.' hrs '.$minutes.' mins</td>
                <td>'.number_format((float) ($row['overtime_hours'] ?? 0), 1).' hrs</td>
                <td>'.number_format((float) ($row['undertime_hours'] ?? 0), 1).' hrs</td>
                <td>'.number_format((float) ($row['break_hours'] ?? 0), 1).' hrs</td>
                <td>'.e((string) $row['status']).'</td>
            </tr>';
            }
        } else {
            $html .= '<tr><td colspan="6" style="text-align:center; padding: 20px;">No records found</td></tr>';
        }
        $html .= '</tbody></table>';
        $totalHoursInt = floor($totalHours);
        $totalMinutes = round(($totalHours - $totalHoursInt) * 60);
        $html .= '<div class="total-section">Total Hours Worked: '.$totalHoursInt.' hrs '.$totalMinutes.' mins</div>';

        return $html.'</body></html>';
    }
}
