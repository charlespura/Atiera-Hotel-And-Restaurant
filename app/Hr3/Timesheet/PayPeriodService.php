<?php

namespace Atiera\Hr3\Timesheet;

use Mpdf\Mpdf;

/**
 * HR3 Cut-off review: the semi-monthly pay periods (1–15 and 16 to the end of the month) with their timesheet totals,
 * one period's employees, and approving or rejecting every Pending timesheet of a period that the approver may decide
 * (hr3_timesheet_decide(): their department or all for HR, never their own, never on a date whose payroll is approved).
 *
 * Needs app/Support/hr3/time.php, app/Support/hr3/notifications.php and vendor/autoload.php (the PDF).
 */
final class PayPeriodService
{
    /** "1–15" or "16–end" of a date, as SQL over t.period_start. */
    private const PERIOD_START = "IF(DAY(t.period_start) <= 15, DATE_FORMAT(t.period_start, '%Y-%m-01'), DATE_FORMAT(t.period_start, '%Y-%m-16'))";
    private const PERIOD_END = "IF(DAY(t.period_start) <= 15, DATE_FORMAT(t.period_start, '%Y-%m-15'), LAST_DAY(t.period_start))";

    /**
     * Each employee's totals per pay period, newest first: $scope 'own' sees only $userId; $filter holds
     * employee_name, department, position, status, start_date and end_date.
     */
    public function totals(string $scope, string $userId, array $filter): array
    {
        $filters = [];
        $params = [];
        $where = '';
        if ($scope === 'own') {
            $filters[] = 't.user_id = ?';
            $params[] = $userId;
        } elseif ($filter['employee_name']) {
            $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE ?";
            $params[] = '%' . $filter['employee_name'] . '%';
        }
        if ($filter['department']) {
            $filters[] = 'e.department_id = ?';
            $params[] = (string) $filter['department'];
        }
        if ($filter['position']) {
            $filters[] = 'e.position_id = ?';
            $params[] = (string) $filter['position'];
        }
        if ($filter['status']) {
            $filters[] = 't.status = ?';
            $params[] = (string) $filter['status'];
        }
        $startDate = $filter['start_date'];
        $endDate = $filter['end_date'];
        if ($startDate && $endDate) {
            $filters[] = 't.period_start BETWEEN ? AND ?';
            array_push($params, (string) $startDate, (string) $endDate);
        } elseif ($startDate) {
            $filters[] = 't.period_start >= ?';
            $params[] = (string) $startDate;
        } elseif ($endDate) {
            $filters[] = 't.period_start <= ?';
            $params[] = (string) $endDate;
        }
        if (!empty($filters)) {
            $where = 'WHERE ' . implode(' AND ', $filters);
        }

        return hr_all('
SELECT 
    t.user_id,
    CONCAT(e.first_name, \' \', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title,
    ' . self::PERIOD_START . ' AS period_start_15,
    ' . self::PERIOD_END . " AS period_end_15,
    SUM(t.total_hours) AS total_hours,
    SUM(t.overtime_hours) AS overtime_hours,
    SUM(t.undertime_hours) AS undertime_hours,
    SUM(t.break_hours) AS break_hours,
    -- Rejected if any is rejected, else Pending if any is pending, else Approved
    CASE 
        WHEN SUM(CASE WHEN t.status='Rejected' THEN 1 ELSE 0 END) > 0 THEN 'Rejected'
        WHEN SUM(CASE WHEN t.status='Pending' THEN 1 ELSE 0 END) > 0 THEN 'Pending'
        ELSE 'Approved'
    END AS status
FROM timesheet t
INNER JOIN employees e ON t.user_id = e.user_id
LEFT JOIN departments d ON e.department_id = d.department_id
LEFT JOIN positions p ON e.position_id = p.position_id
$where
GROUP BY t.user_id, period_start_15, period_end_15
ORDER BY period_start_15 DESC", $params);
    }

    /** The period totals as the HTML of the PDF report, with the cumulative hours at the bottom. */
    public static function reportHtml(array $rows): string
    {
        $totalWorkedHours = 0;
        $html = '
    <div style="text-align:center; margin-bottom:20px;">
        <img src="../picture/logo2.png" style="width:100px; height:auto; margin-bottom:10px;">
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
                $totalHours = floatval($row['total_hours']);
                $totalWorkedHours += $totalHours;

                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);

                $html .= '<tr>
                <td>' . htmlspecialchars($row['employee_name']) . '</td>
                <td>' . htmlspecialchars($row['department_name'] ?? 'N/A') . '</td>
                <td>' . htmlspecialchars($row['position_title'] ?? 'N/A') . '</td>
                <td>' . htmlspecialchars($row['period_start_15'] ?? $row['period_start'] ?? '') . ' → ' . htmlspecialchars($row['period_end_15'] ?? $row['period_end'] ?? '') . '</td>
                <td>' . $hours . ' hrs ' . $minutes . ' mins</td>
                <td>' . ($row['overtime_hours'] ?? 0) . ' hrs</td>
                <td>' . ($row['undertime_hours'] ?? 0) . ' hrs</td>
                <td>' . ($row['break_hours'] ?? 0) . ' hrs</td>
                <td>' . htmlspecialchars($row['status']) . '</td>
            </tr>';
            }
        } else {
            $html .= '<tr><td colspan="9" style="text-align:center;">No records found</td></tr>';
        }

        $html .= '</tbody></table>';

        $totalHrs = floor($totalWorkedHours);
        $totalMins = round(($totalWorkedHours - $totalHrs) * 60);

        $html .= '<p style="text-align:right; font-weight:bold; margin-top:10px;">
                Total Hours Worked: ' . $totalHrs . ' hrs ' . $totalMins . ' mins
              </p>';

        return $html;
    }

    /** Send $html as the protected PDF (one-time password, watermark, export register); ends the request. */
    public function sendPdf(string $html): void
    {
        $mpdf = new Mpdf(['format' => 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 15, 'margin_bottom' => 15, 'tempDir' => app_mpdf_temp_dir()]);
        require_once APP_ROOT . '/app/Support/system/export.php';
        $hrExport = hr_export_begin('timesheet_report', 'pdf', '15-day timesheet report');
        hr_export_protect_mpdf($mpdf, $hrExport);
        $mpdf->WriteHTML($html);
        hr_export_finish_mpdf($mpdf, $hrExport, 'timesheet_report.pdf');
    }

    /**
     * Approve or reject ($action 'Approved' or 'Rejected') every Pending timesheet from $periodStart to $periodEnd that
     * the approver may decide. The employees are told (one message each) and the decision is audited. Returns the
     * flash type and message.
     */
    public function decidePeriod(string $action, string $periodStart, string $periodEnd): array
    {
        [$scopeSql, $scopeArgs] = hr_scope_filter('timesheet.approve', 'e');
        $ids = array_column(hr_all(
            "SELECT t.timesheet_id FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                                     WHERE t.status = 'Pending' AND t.period_start BETWEEN ? AND ? AND $scopeSql",
            [$periodStart, $periodEnd, ...$scopeArgs]
        ), 'timesheet_id');
        $changing = hr3_timesheets_changing($ids, $action, true);
        $decided = hr3_timesheet_decide($ids, $action);
        hr3_timesheets_decided(array_values(array_intersect($changing, $decided['changed']))); // one message per employee
        app_audit('timesheet.period.' . ['Approved' => 'approve', 'Rejected' => 'reject'][$action], ['description' => $action . " pending timesheets from $periodStart to $periodEnd (" . count($decided['changed']) . ' changed)', 'details' => ['period_start' => $periodStart, 'period_end' => $periodEnd, 'status' => $action, 'changed' => $decided['changed'], 'skipped' => $decided['skipped']]]);

        $skippedCount = count($decided['skipped']);
        return [$decided['changed'] ? 'success' : 'danger', $decided['changed']
            ? count($decided['changed']) . " pending timesheet(s) from $periodStart to $periodEnd set to $action." . ($skippedCount ? " $skippedCount skipped (your own, or the payroll is approved)." : '')
            : 'No pending timesheets you can decide in that period.'];
    }

    /** The pay periods this person sees: their own timesheets ($scope 'own'), or those of the employees they approve. */
    public function periods(string $scope, string $userId): array
    {
        [$periodScopeSql, $periodScopeArgs] = $scope === 'own' ? ['t.user_id = ?', [$userId]] : hr_scope_filter('timesheet.approve', 'e');
        return hr_all('SELECT ' . self::PERIOD_START . ' AS period_start_15,
                          ' . self::PERIOD_END . " AS period_end_15,
                          GROUP_CONCAT(DISTINCT t.status) AS statuses, COUNT(*) AS timesheets, COUNT(DISTINCT t.user_id) AS people,
                          COALESCE(SUM(t.status = 'Pending'), 0) AS pending, COALESCE(SUM(t.total_hours), 0) AS hours
                     FROM timesheet t JOIN employees e ON e.user_id = t.user_id
                    WHERE $periodScopeSql
                    GROUP BY period_start_15, period_end_15
                    ORDER BY period_start_15 DESC", $periodScopeArgs);
    }

    /**
     * One period's employees with their totals: employees see their own row, department approvers their department
     * (and themselves), HR everyone.
     */
    public function employeesIn(string $viewStart, string $viewEnd, string $scope, string $userId, string $departmentId): array
    {
        $employeeScope = $scope === 'own' ? ' AND t.user_id = ?' : ($scope === 'department' ? ' AND (e.department_id = ? OR t.user_id = ?)' : '');
        $detailParams = $scope === 'own' ? [$viewStart, $viewEnd, $userId]
            : ($scope === 'department' ? [$viewStart, $viewEnd, $departmentId, $userId] : [$viewStart, $viewEnd]);
        return hr_all("SELECT COALESCE(NULLIF(TRIM(CONCAT_WS(' ', NULLIF(e.first_name, ''), NULLIF(e.last_name, ''))), ''), 'N/A') AS employee_name,
                                 d.name AS department_name, p.title AS position_title,
                                 SUM(t.total_hours) AS total_hours, SUM(t.overtime_hours) AS overtime, SUM(t.undertime_hours) AS undertime,
                                 COUNT(DISTINCT DATE(t.period_start)) AS days_worked,
                                 CASE WHEN SUM(t.status = 'Rejected') > 0 THEN 'Rejected' WHEN SUM(t.status = 'Pending') > 0 THEN 'Pending' ELSE 'Approved' END AS status
                            FROM timesheet t
                            LEFT JOIN employees e ON e.user_id = t.user_id
                            LEFT JOIN departments d ON d.department_id = e.department_id
                            LEFT JOIN positions p ON p.position_id = e.position_id
                           WHERE DATE(t.period_start) BETWEEN ? AND ?$employeeScope
                           GROUP BY t.user_id, e.first_name, e.last_name, d.name, p.title
                           ORDER BY e.last_name ASC", $detailParams);
    }
}
