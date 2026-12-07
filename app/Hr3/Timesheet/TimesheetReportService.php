<?php

namespace Atiera\Hr3\Timesheet;

use Mpdf\Mpdf;

/**
 * HR3 Timesheet report: one employee's timesheets for a date range, with the totals. Managers pick from their
 * department, HR from everyone; employees see only their own.
 *
 * Needs vendor/autoload.php (the PDF).
 */
final class TimesheetReportService
{
    /** The department of the person with this login, for department scope. */
    public function departmentOfUser(string $userId)
    {
        return hr_val('SELECT department_id FROM employees WHERE user_id = ? LIMIT 1', [$userId]);
    }

    /** The employees this person reports on: everyone for 'all', their department for 'department', nobody otherwise. */
    public function employees(string $scope, $departmentId): array
    {
        if ($scope === 'all') {
            return hr_all("SELECT user_id, CONCAT(first_name,' ',last_name) AS full_name FROM employees ORDER BY first_name");
        }
        if ($scope === 'department' && $departmentId) {
            return hr_all("SELECT user_id, CONCAT(first_name,' ',last_name) AS full_name FROM employees WHERE department_id = ? ORDER BY first_name", [(string) $departmentId]);
        }
        return [];
    }

    /** The timesheets in scope, newest first, of one login ($selectedUserId, '' for all) and dates. */
    public function rows(string $scope, $departmentId, string $userId, string $selectedUserId, string $startDate, string $endDate): array
    {
        $where = [];
        $params = [];
        if ($scope === 'department' && $departmentId) {
            $where[] = 'e.department_id = ?';
            $params[] = (string) $departmentId;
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
        $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        return hr_all("SELECT t.*, CONCAT(e.first_name,' ',e.last_name) AS employee_name
                  FROM timesheet t INNER JOIN employees e ON t.user_id = e.user_id
                  $whereSQL
                 ORDER BY t.period_start DESC", $params);
    }

    /** The report as the HTML of the PDF. */
    public static function reportHtml($rows, $employeeName, $startDate, $endDate, $totalHours)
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
        <img src="../picture/logo2.png">
        <div class="hotel-name">ATIÉRA Hotel and Restaurant</div>
    </div>';

        $html .= '<div class="report-title">Timesheet Report</div>';

        $html .= '<div class="info-section">
        <div class="info-grid">
            <div class="info-item"><strong>Employee:</strong> ' . htmlspecialchars($employeeName) . '</div>
            <div class="info-item"><strong>Period:</strong> ' . htmlspecialchars($startDate) . ' → ' . htmlspecialchars($endDate) . '</div>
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
                $hours = floor($row['total_hours']);
                $minutes = round(($row['total_hours'] - $hours) * 60);
                $html .= '<tr>
                <td>' . htmlspecialchars($row['period_start']) . ' → ' . htmlspecialchars($row['period_end']) . '</td>
                <td>' . $hours . ' hrs ' . $minutes . ' mins</td>
                <td>' . number_format($row['overtime_hours'] ?? 0, 1) . ' hrs</td>
                <td>' . number_format($row['undertime_hours'] ?? 0, 1) . ' hrs</td>
                <td>' . number_format($row['break_hours'] ?? 0, 1) . ' hrs</td>
                <td>' . htmlspecialchars($row['status']) . '</td>
            </tr>';
            }
        } else {
            $html .= '<tr><td colspan="6" style="text-align:center; padding: 20px;">No records found</td></tr>';
        }

        $html .= '</tbody></table>';

        $totalHoursInt = floor($totalHours);
        $totalMinutes = round(($totalHours - $totalHoursInt) * 60);
        $html .= '<div class="total-section">Total Hours Worked: ' . $totalHoursInt . ' hrs ' . $totalMinutes . ' mins</div>';

        $html .= '</body></html>';
        return $html;
    }

    /** Send the report of $employeeName as the protected PDF (one-time password, watermark, export register); ends the request. */
    public function sendPdf(array $rows, string $employeeName, string $startDate, string $endDate, float $totalHours): void
    {
        $html = self::reportHtml($rows, $employeeName, $startDate, $endDate, $totalHours);

        $mpdf = new Mpdf([
            'format' => 'A4',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 20,
            'margin_bottom' => 20,
            'tempDir' => app_mpdf_temp_dir()
        ]);

        require_once APP_ROOT . '/app/Support/system/export.php';
        $hrExport = hr_export_begin('timesheet_report', 'pdf', 'Timesheet report');
        hr_export_protect_mpdf($mpdf, $hrExport);

        $employeeFileName = preg_replace("/[^a-zA-Z0-9_-]/", "_", $employeeName);
        $filename = "Timesheet_Report_{$employeeFileName}_" . date("Y-m-d") . ".pdf";

        $mpdf->WriteHTML($html);
        hr_export_finish_mpdf($mpdf, $hrExport, $filename, ['rows' => count($rows), 'filters' => ['Employee' => $employeeName, 'From' => $startDate, 'To' => $endDate]]);
    }
}
