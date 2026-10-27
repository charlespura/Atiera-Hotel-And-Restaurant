<?php
require_once dirname(__DIR__) . '/bootstrap/paths.php';
require_once __DIR__ . '/../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include heartbeat file
require_once '../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('TimeSheet');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font as StyleFont;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

require_once __DIR__ . '/../vendor/autoload.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Get session info
$roles = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role = trim($roleArray[0]);

$userName = $_SESSION['user_name'] ?? 'Guest';
$userId = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$userDepartmentId = $_SESSION['department_id'] ?? null;

// Can edit timesheets?
$canEdit = in_array($role, ['Admin','Manager']);

date_default_timezone_set('Asia/Manila');

// DB connections
include __DIR__ . '/../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../config/database/main.php';
$mainConn = $conn;

// Auto-sync daily timesheet
// ✅ Auto-sync daily timesheet (with Overnight Shift Handling)
$syncSql = "
INSERT INTO hr3_maindbhr3.timesheet (
    timesheet_id, user_id, schedule_id, period_start, period_end,
    total_hours, break_hours, overtime_hours, undertime_hours, status
)
SELECT 
    UUID(),
    a.user_id,
    a.schedule_id,
    DATE(a.clock_in) AS period_start,
    DATE(a.clock_in) AS period_end,

    -- ✅ Actual total hours worked
    ROUND(SUM(a.hours_worked), 2) AS total_hours,

    -- ✅ Total break hours (in decimal)
    IFNULL(SUM(TIMESTAMPDIFF(MINUTE, a.break_in, a.break_out)) / 60, 0) AS break_hours,

    -- ✅ Compute shift duration in hours (handles overnight)
    ROUND(SUM(
        CASE 
            WHEN a.hours_worked > (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            )
            THEN a.hours_worked - (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            )
            ELSE 0
        END
    ), 2) AS overtime_hours,

    -- ✅ Compute Undertime hours
    ROUND(SUM(
        CASE 
            WHEN a.hours_worked < (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            )
            THEN (
                (TIME_TO_SEC(
                    TIMEDIFF(
                        IF(s.end_time < s.start_time, ADDTIME(s.end_time, '24:00:00'), s.end_time),
                        s.start_time
                    )
                ) / 60 - IFNULL(s.break_minutes, 0)
                ) / 60
            ) - a.hours_worked
            ELSE 0
        END
    ), 2) AS undertime_hours,

    'Pending' AS status

FROM hr3_maindbhr3.attendance a
LEFT JOIN hr3_maindbhr3.employee_schedules es ON a.schedule_id = es.schedule_id
LEFT JOIN hr3_maindbhr3.shifts s ON es.shift_id = s.shift_id
WHERE a.clock_in IS NOT NULL
GROUP BY a.user_id, a.schedule_id, DATE(a.clock_in)
ON DUPLICATE KEY UPDATE
    schedule_id = VALUES(schedule_id),
    total_hours = VALUES(total_hours),
    break_hours = VALUES(break_hours),
    overtime_hours = VALUES(overtime_hours),
    undertime_hours = VALUES(undertime_hours),
    updated_at = NOW();
";

$mainConn->query($syncSql);

// Handle single Approve/Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['timesheet_action'], $_POST['timesheet_id'])) {
    $timesheet_id = $_POST['timesheet_id'];
    $action = $_POST['timesheet_action'];

    $stmt = $mainConn->prepare("UPDATE timesheet SET status = ? WHERE timesheet_id = ?");
    $stmt->bind_param('ss', $action, $timesheet_id);
    $stmt->execute();
}

// Handle bulk Approve/Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_action'], $_POST['timesheet_ids'])) {
    $bulk_action = $_POST['bulk_action'];
    $ids = $_POST['timesheet_ids'];

    if (!empty($ids) && in_array($bulk_action, ['Approved', 'Rejected'])) {
        $escaped_ids = array_map(function($id) use ($mainConn) {
            return "'" . $mainConn->real_escape_string($id) . "'";
        }, $ids);
        $ids_list = implode(',', $escaped_ids);
        $mainConn->query("UPDATE timesheet SET status='$bulk_action' WHERE timesheet_id IN ($ids_list)");
    }
}

// ==========================
// APPLY APPROVED LEAVE TO TIMESHEET
// ==========================
$leaveSql = "
SELECT 
    lr.leave_request_id,
    e.user_id,               -- ✅ CORRECT FOR TIMESHEET
    lr.start_date,
    lr.end_date,
    lt.leave_name,
    lt.is_paid
FROM hr3_maindbhr3.leave_requests lr
JOIN hr3_employeedbhr3.employees e 
    ON lr.employee_id = e.employee_id
JOIN hr3_maindbhr3.leave_types lt 
    ON lr.leave_type_id = lt.leave_type_id
WHERE lr.status = 'Approved'
";

$leaveRes = $mainConn->query($leaveSql);

if ($leaveRes && $leaveRes->num_rows > 0) {

    while ($leave = $leaveRes->fetch_assoc()) {

        // ✅ USE user_id (NOT employee_id)
        $userIdTS = $leave['user_id'];
        if (empty($userIdTS)) continue; // safety check

        $start = strtotime($leave['start_date']);
        $end   = strtotime($leave['end_date']);
        $leaveName = $leave['leave_name'];
        $isPaid = (int)$leave['is_paid'];

        // Company standard hours
        $paidHours = $isPaid ? 8 : 0;

        for ($date = $start; $date <= $end; $date = strtotime('+1 day', $date)) {

            // OPTIONAL: Skip weekends
            if (date('N', $date) >= 6) continue;

            $workDate = date('Y-m-d', $date);
            $remarks = $leaveName . ($isPaid ? ' (Paid)' : ' (Unpaid)');

            // Check if timesheet already exists
            $stmtCheck = $mainConn->prepare("
                SELECT timesheet_id, remarks 
                FROM timesheet
                WHERE user_id = ?
                  AND period_start = ?
            ");
            $stmtCheck->bind_param("ss", $userIdTS, $workDate);
            $stmtCheck->execute();
            $existing = $stmtCheck->get_result()->fetch_assoc();
            $stmtCheck->close();

            if ($existing) {
                // Only override empty or existing leave records
                if ($existing['remarks'] === null || str_contains($existing['remarks'], 'Leave')) {
                    $stmtUpdate = $mainConn->prepare("
                        UPDATE timesheet
                        SET total_hours = ?,
                            overtime_hours = 0,
                            undertime_hours = 0,
                            break_hours = 0,
                            status = 'Approved',
                            remarks = ?
                        WHERE timesheet_id = ?
                    ");
                    $stmtUpdate->bind_param(
                        "dss",
                        $paidHours,
                        $remarks,
                        $existing['timesheet_id']
                    );
                    $stmtUpdate->execute();
                    $stmtUpdate->close();
                }
            } else {
                // Insert new leave timesheet
                $stmtInsert = $mainConn->prepare("
                    INSERT INTO timesheet
                    (timesheet_id, user_id, schedule_id, period_start, period_end,
                     total_hours, break_hours, overtime_hours, undertime_hours,
                     late_minutes, break_violation, status, remarks, created_at)
                    VALUES
                    (UUID(), ?, NULL, ?, ?, ?, 0, 0, 0, 0, 0, 'Approved', ?, NOW())
                ");

                $stmtInsert->bind_param(
                    "sssds",
                    $userIdTS,
                    $workDate,
                    $workDate,
                    $paidHours,
                    $remarks
                );

                $stmtInsert->execute();
                $stmtInsert->close();
            }
        }
    }
}

// --- FILTERS ---
$filters = [];

// Employees: only their own
if ($role === 'Employee') {
    $filters[] = "t.user_id = '" . $mainConn->real_escape_string($userId) . "'";
}

// Managers: only employees in their department
elseif ($role === 'Manager' && $userDepartmentId) {
    $filters[] = "e.department_id = '" . $mainConn->real_escape_string($userDepartmentId) . "'";
}

// Admin: no restriction

// Additional GET filters
if (!empty($_GET['employee_name'])) {
    $filters[] = "CONCAT(e.first_name,' ',e.last_name) LIKE '%".$mainConn->real_escape_string($_GET['employee_name'])."%'";
}
if (!empty($_GET['department'])) {
    $filters[] = "e.department_id = '".$mainConn->real_escape_string($_GET['department'])."'";
}
if (!empty($_GET['position'])) {
    $filters[] = "e.position_id = '".$mainConn->real_escape_string($_GET['position'])."'";
}
if (!empty($_GET['status'])) {
    $filters[] = "t.status = '".$mainConn->real_escape_string($_GET['status'])."'";
}
if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
    $filters[] = "t.period_start BETWEEN '".$mainConn->real_escape_string($_GET['start_date'])."' AND '".$mainConn->real_escape_string($_GET['end_date'])."'";
}
if (!empty($_GET['id'])) {
    $requestedId = $mainConn->real_escape_string($_GET['id']);
    $filters[] = "(t.timesheet_id = '".$requestedId."' OR t.schedule_id = '".$requestedId."')";
} else {
    $requestedId = '';
}

$where = !empty($filters) ? "WHERE ".implode(" AND ", $filters) : "";

// Fetch timesheets
$sql = "
SELECT 
    t.*, 
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title
FROM hr3_maindbhr3.timesheet t
INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
$where
ORDER BY t.period_start DESC
";

$res = $mainConn->query($sql);

// Fetch all departments and positions
$deptRes = $mainConn->query("SELECT department_id, name FROM hr3_employeedbhr3.departments");
$posRes = $mainConn->query("SELECT position_id, title FROM hr3_employeedbhr3.positions");

// Function to generate PDF HTML
function generateTimesheetHTML($res, $filters = [], $role = '', $userName = '') {
    $totalWorkedHours = 0;
    $totalOvertime = 0;
    $totalUndertime = 0;
    $totalBreakHours = 0;
    $pendingCount = 0;
    $approvedCount = 0;
    $rejectedCount = 0;
    
    // Calculate totals and counts
    if ($res && $res->num_rows > 0) {
        $res->data_seek(0);
        while ($row = $res->fetch_assoc()) {
            $totalWorkedHours += floatval($row['total_hours']);
            $totalOvertime += floatval($row['overtime_hours']);
            $totalUndertime += floatval($row['undertime_hours']);
            $totalBreakHours += floatval($row['break_hours']);
            
            switch($row['status']) {
                case 'Pending': $pendingCount++; break;
                case 'Approved': $approvedCount++; break;
                case 'Rejected': $rejectedCount++; break;
            }
        }
        $res->data_seek(0);
    }
    
    // Format filter information
    $filterText = '';
    if (!empty($filters)) {
        $filterText .= '<div style="background-color:#f8f9fc; border-left:4px solid #4e73df; padding:10px 12px; margin-bottom:20px; font-size:9px;">';
        $filterText .= '<strong style="color:#4e73df; font-size:10px;">📋 ACTIVE FILTERS:</strong><br>';
        foreach($filters as $key => $value) {
            if (!empty($value)) {
                $filterText .= '<span style="display:inline-block; background:#e3e6f0; padding:2px 8px; margin:2px 4px 2px 0; border-radius:12px; font-size:8px;">';
                $filterText .= ucfirst(str_replace('_', ' ', $key)) . ': ' . htmlspecialchars($value);
                $filterText .= '</span>';
            }
        }
        $filterText .= '</div>';
    }

    $html = '
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <style>
            @page {
                size: 8.5in 14in; /* Long Bond Paper Size (Legal) - PORTRAIT */
                margin-top: 0.8in;
                margin-bottom: 0.8in;
                margin-left: 0.6in;
                margin-right: 0.6in;
                header: page-header;
                footer: page-footer;
            }
            body {
                font-family: "Helvetica", "Arial", sans-serif;
                line-height: 1.4;
                color: #2c3e50;
                font-size: 9pt;
            }
            .header {
                text-align: center;
                margin-bottom: 15px;
                padding-bottom: 10px;
                border-bottom: 2px solid #cbb26a;
            }
            .logo {
                width: 80px;
                height: auto;
                margin-bottom: 3px;
            }
            .company-name {
                font-size: 20pt;
                font-weight: bold;
                color: #1a3e60;
                letter-spacing: 1px;
                margin: 0;
                font-family: "Times New Roman", serif;
            }
            .company-sub {
                font-size: 10pt;
                color: #cbb26a;
                font-style: italic;
                margin-top: 2px;
            }
            .report-title {
                font-size: 14pt;
                color: #2c3e50;
                margin: 10px 0 0;
                text-transform: uppercase;
                letter-spacing: 2px;
                font-weight: bold;
                border-top: 1px solid #cbb26a;
                border-bottom: 1px solid #cbb26a;
                padding: 6px 0;
                background: linear-gradient(to right, #f8f9fc, #ffffff);
            }
            .report-meta {
                background: #f8f9fc;
                padding: 10px 12px;
                margin-bottom: 15px;
                border: 1px solid #e0e0e0;
                display: flex;
                justify-content: space-between;
                flex-wrap: wrap;
                border-radius: 0;
                font-size: 8.5pt;
            }
            .meta-item {
                margin: 2px 0;
            }
            .meta-label {
                font-weight: bold;
                color: #1a3e60;
                font-size: 7pt;
                text-transform: uppercase;
                letter-spacing: 0.5px;
            }
            .meta-value {
                font-size: 9pt;
                color: #2c3e50;
            }
            .summary-box {
                background: linear-gradient(145deg, #1a3e60 0%, #2c5a7a 100%);
                color: white;
                padding: 12px 10px;
                margin-bottom: 20px;
                display: flex;
                justify-content: space-around;
                flex-wrap: wrap;
                border: 1px solid #cbb26a;
            }
            .summary-item {
                text-align: center;
                padding: 0 5px;
            }
            .summary-label {
                font-size: 8pt;
                text-transform: uppercase;
                opacity: 0.9;
                margin-bottom: 3px;
                letter-spacing: 0.5px;
            }
            .summary-value {
                font-size: 20pt;
                font-weight: bold;
                line-height: 1.1;
            }
            .summary-sub {
                font-size: 7pt;
                opacity: 0.9;
                font-style: italic;
            }
            .stats-grid {
                display: flex;
                flex-wrap: wrap;
                margin-bottom: 20px;
                gap: 8px;
            }
            .stat-card {
                flex: 1;
                min-width: 120px;
                padding: 10px 8px;
                border-radius: 0;
                box-shadow: 0 1px 3px rgba(0,0,0,0.05);
                border: 1px solid #e0e0e0;
            }
            .stat-card.green { background: #f0f9f0; border-left: 4px solid #28a745; }
            .stat-card.yellow { background: #fff9e6; border-left: 4px solid #ffc107; }
            .stat-card.red { background: #fff0f0; border-left: 4px solid #dc3545; }
            .stat-card.blue { background: #e6f3f7; border-left: 4px solid #17a2b8; }
            .stat-title {
                font-size: 9pt;
                font-weight: bold;
                margin-bottom: 3px;
                color: #1a3e60;
            }
            .stat-number {
                font-size: 18pt;
                font-weight: bold;
                line-height: 1;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 15px 0;
                font-size: 7.5pt;
                border: 1px solid #c0c0c0;
                table-layout: fixed;
            }
            th {
                background: #1a3e60;
                color: white;
                font-weight: bold;
                padding: 8px 3px;
                text-align: left;
                border: 1px solid #1a3e60;
                font-size: 7pt;
                text-transform: uppercase;
                letter-spacing: 0.3px;
                word-wrap: break-word;
            }
            td {
                padding: 6px 3px;
                border: 1px solid #d0d0d0;
                vertical-align: middle;
                word-wrap: break-word;
            }
            tr:nth-child(even) {
                background: #fafafa;
            }
            .status-badge {
                display: inline-block;
                padding: 3px 6px;
                font-size: 6.5pt;
                font-weight: bold;
                text-align: center;
                min-width: 45px;
                letter-spacing: 0.2px;
            }
            .status-approved { background: #28a745; color: white; border-radius: 0; }
            .status-pending { background: #ffc107; color: #2c3e50; border-radius: 0; }
            .status-rejected { background: #dc3545; color: white; border-radius: 0; }
            .footer {
                margin-top: 25px;
                padding-top: 12px;
                border-top: 1px solid #cbb26a;
                font-size: 7pt;
                color: #666;
                text-align: center;
            }
            .signature-line {
                margin-top: 35px;
                padding-top: 15px;
                border-top: 1px dashed #cbb26a;
            }
            .signature-box {
                width: 30%;
                text-align: center;
                display: inline-block;
                margin: 0 1.5%;
            }
            .signature-line-space {
                margin-bottom: 3px;
                font-family: "Times New Roman", serif;
                font-size: 10pt;
                color: #1a3e60;
            }
            .watermark {
                position: fixed;
                opacity: 0.03;
                font-size: 50pt;
                transform: rotate(-45deg);
                width: 100%;
                text-align: center;
                z-index: -1;
            }
            .total-section {
                margin-top: 15px;
                padding: 12px;
                background: #f8f9fc;
                border: 1px solid #1a3e60;
                border-left: 5px solid #cbb26a;
                font-size: 8pt;
            }
            /* Column width definitions for PORTRAIT */
            .col-employee { width: 11%; }
            .col-dept { width: 7%; }
            .col-position { width: 8%; }
            .col-date { width: 9%; }
            .col-hours { width: 7%; }
            .col-ot { width: 5%; }
            .col-ut { width: 5%; }
            .col-break { width: 5%; }
            .col-status { width: 7%; }
            .col-remarks { width: 36%; }
        </style>
    </head>
    <body>
        
        <!-- Watermark -->
        <div class="watermark">ATIÉRA HOTEL</div>
        
        <!-- Page Header -->
        <htmlpageheader name="page-header">
            <table style="width: 100%; border-bottom: 1px solid #cbb26a; padding-bottom: 3px;">
                <tr>
                    <td style="width: 15%;">
                        <img src="../picture/logo2.png" style="width: 45px; height: auto;">
                    </td>
                    <td style="width: 70%; text-align: center; font-size: 12pt; font-weight: bold; color: #1a3e60; font-family: Times New Roman, serif;">
                        ATIÉRA HOTEL AND RESTAURANT
                    </td>
                    <td style="width: 15%; text-align: right; font-size: 6pt; color: #666;">
                        HR-F-016<br>Rev. 01
                    </td>
                </tr>
            </table>
        </htmlpageheader>
        
        <!-- Page Footer -->
        <htmlpagefooter name="page-footer">
            <table style="width: 100%; border-top: 1px solid #cbb26a; padding-top: 3px; margin-top: 3px;">
                <tr>
                    <td style="width: 40%; text-align: left; font-size: 6pt; color: #666;">
                        <i>Generated by: ' . htmlspecialchars($userName) . '</i>
                    </td>
                    <td style="width: 30%; text-align: center; font-size: 6pt; color: #666;">
                        CONFIDENTIAL
                    </td>
                    <td style="width: 30%; text-align: right; font-size: 6pt; color: #666;">
                        Page {PAGENO} of {nbpg}
                    </td>
                </tr>
            </table>
        </htmlpagefooter>
        
        <!-- Main Content -->
        <div class="header">
            <div class="company-name">ATIÉRA</div>
            <div class="company-sub">Hotel and Restaurant • Since 2010</div>
            <div class="report-title">EMPLOYEE TIMESHEET REPORT</div>
        </div>
        
        <div class="report-meta">
            <div class="meta-item">
                <div class="meta-label">📅 Period Covered</div>
                <div class="meta-value">' . (isset($_GET['start_date']) && !empty($_GET['start_date']) ? date('M d, Y', strtotime($_GET['start_date'])) : 'ALL TIME') . ' — ' . (isset($_GET['end_date']) && !empty($_GET['end_date']) ? date('M d, Y', strtotime($_GET['end_date'])) : 'PRESENT') . '</div>
            </div>
            <div class="meta-item">
                <div class="meta-label">🕒 Date Generated</div>
                <div class="meta-value">' . date('M d, Y h:i A') . '</div>
            </div>
            <div class="meta-item">
                <div class="meta-label">👤 Prepared By</div>
                <div class="meta-value">' . htmlspecialchars($userName) . '</div>
            </div>
            <div class="meta-item">
                <div class="meta-label">📋 Report ID</div>
                <div class="meta-value">TS-' . date('Ymd-His') . '</div>
            </div>
        </div>
        
        ' . $filterText . '
        
        <!-- Executive Summary Cards -->
        <div class="summary-box">
            <div class="summary-item">
                <div class="summary-label">Total Entries</div>
                <div class="summary-value">' . ($res ? $res->num_rows : 0) . '</div>
                <div class="summary-sub">Records</div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Total Hours</div>
                <div class="summary-value">' . number_format($totalWorkedHours, 1) . '</div>
                <div class="summary-sub">Hours Worked</div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Daily Avg</div>
                <div class="summary-value">' . number_format($totalWorkedHours / max(1, ($res ? $res->num_rows : 1)), 1) . '</div>
                <div class="summary-sub">Hrs/Entry</div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Overtime</div>
                <div class="summary-value">' . number_format($totalOvertime, 1) . '</div>
                <div class="summary-sub">Total Hrs</div>
            </div>
        </div>
        
        <!-- Status Distribution -->
        <div class="stats-grid">
            <div class="stat-card green">
                <div class="stat-title">✓ APPROVED</div>
                <div class="stat-number">' . $approvedCount . '</div>
                <div style="font-size: 7pt; margin-top: 3px; color: #28a745;">' . number_format($approvedCount / max(1, $res->num_rows) * 100, 1) . '%</div>
            </div>
            <div class="stat-card yellow">
                <div class="stat-title">⏳ PENDING</div>
                <div class="stat-number">' . $pendingCount . '</div>
                <div style="font-size: 7pt; margin-top: 3px; color: #856404;">' . number_format($pendingCount / max(1, $res->num_rows) * 100, 1) . '%</div>
            </div>
            <div class="stat-card red">
                <div class="stat-title">✗ REJECTED</div>
                <div class="stat-number">' . $rejectedCount . '</div>
                <div style="font-size: 7pt; margin-top: 3px; color: #dc3545;">' . number_format($rejectedCount / max(1, $res->num_rows) * 100, 1) . '%</div>
            </div>
            <div class="stat-card blue">
                <div class="stat-title">⚡ OVERTIME</div>
                <div class="stat-number">' . number_format($totalOvertime, 1) . '</div>
                <div style="font-size: 7pt; margin-top: 3px; color: #17a2b8;">Hours</div>
            </div>
        </div>
        
        <!-- Timesheet Details Table - PORTRAIT OPTIMIZED -->
        <div style="margin-bottom: 8px;">
            <h3 style="color: #1a3e60; border-bottom: 1px solid #cbb26a; padding-bottom: 3px; font-size: 11pt; font-weight: bold; text-transform: uppercase;">📋 TIMESHEET DETAILS</h3>
        </div>
        
        <table>
            <thead>
                <tr>
                    <th width="11%">Employee</th>
                    <th width="7%">Dept</th>
                    <th width="8%">Position</th>
                    <th width="9%">Work Date</th>
                    <th width="7%">Total Hrs</th>
                    <th width="5%">OT</th>
                    <th width="5%">UT</th>
                    <th width="5%">Break</th>
                    <th width="7%">Status</th>
                    <th width="36%">Remarks</th>
                </tr>
            </thead>
            <tbody>';

    if ($res && $res->num_rows > 0) {
        while ($row = $res->fetch_assoc()) {
            $totalHours = floatval($row['total_hours']);
            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);
            $totalHoursFormatted = $hours . 'h ' . ($minutes > 0 ? $minutes . 'm' : '0m');
            
            // Format status badge class
            $statusClass = '';
            switch($row['status']) {
                case 'Approved': $statusClass = 'status-approved'; break;
                case 'Pending': $statusClass = 'status-pending'; break;
                case 'Rejected': $statusClass = 'status-rejected'; break;
            }
            
            // Format date
            $periodDate = date('M d, Y', strtotime($row['period_start']));
            
            // Truncate long text for PORTRAIT mode
            $employeeName = htmlspecialchars($row['employee_name'] ?? 'N/A');
            if (strlen($employeeName) > 18) {
                $employeeName = substr($employeeName, 0, 15) . '...';
            }
            
            $deptName = htmlspecialchars($row['department_name'] ?? 'N/A');
            if (strlen($deptName) > 10) {
                $deptName = substr($deptName, 0, 8) . '...';
            }
            
            $position = htmlspecialchars($row['position_title'] ?? 'N/A');
            if (strlen($position) > 12) {
                $position = substr($position, 0, 10) . '...';
            }
            
            $remarks = htmlspecialchars($row['remarks'] ?? '—');
            if (strlen($remarks) > 35) {
                $remarks = substr($remarks, 0, 32) . '...';
            }
            
            $html .= '<tr>
                <td style="font-weight: bold; font-size: 7pt;">' . $employeeName . '</td>
                <td style="font-size: 7pt;">' . $deptName . '</td>
                <td style="font-size: 7pt;">' . $position . '</td>
                <td style="font-size: 7pt;">' . $periodDate . '</td>
                <td style="font-weight: bold; text-align: center; font-size: 7pt;">' . $totalHoursFormatted . '</td>
                <td style="text-align: center; color: ' . ($row['overtime_hours'] > 0 ? '#28a745' : '#999') . '; font-size: 7pt;">' . number_format($row['overtime_hours'], 1) . '</td>
                <td style="text-align: center; color: ' . ($row['undertime_hours'] > 0 ? '#dc3545' : '#999') . '; font-size: 7pt;">' . number_format($row['undertime_hours'], 1) . '</td>
                <td style="text-align: center; font-size: 7pt;">' . number_format($row['break_hours'], 1) . '</td>
                <td style="text-align: center;">
                    <span class="status-badge ' . $statusClass . '">' . htmlspecialchars($row['status']) . '</span>
                </td>
                <td style="font-size: 6.5pt; color: #555;">' . $remarks . '</td>
            </tr>';
        }
    } else {
        $html .= '<tr>
            <td colspan="10" style="text-align: center; padding: 20px; color: #666;">
                <div style="font-size: 12pt; margin-bottom: 5px;">📭 No Records Found</div>
                <div style="font-size: 8pt;">No timesheet entries match the selected filter criteria.</div>
            </td>
        </tr>';
    }

    // Format total hours for display
    $totalHrs = floor($totalWorkedHours);
    $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
    $totalFormatted = $totalHrs . ' hrs ' . $totalMins . ' mins';

    $html .= '</tbody>
        </table>
        
        <!-- Summary Section - PORTRAIT -->
        <div class="total-section">
            <table style="width: 100%; border: none; margin: 0; background: transparent;">
                <tr>
                    <td style="border: none; width: 50%; vertical-align: top; padding-right: 5px;">
                        <strong style="font-size: 10pt; color: #1a3e60;">📊 HOURS SUMMARY</strong>
                        <div style="margin-top: 5px;">
                            <table style="width: 100%; border: none; font-size: 7.5pt; margin: 0;">
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Total Hours Worked:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . $totalFormatted . '</td>
                                </tr>
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Total Overtime:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . number_format($totalOvertime, 2) . ' hrs</td>
                                </tr>
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Total Undertime:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . number_format($totalUndertime, 2) . ' hrs</td>
                                </tr>
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Total Break Hours:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . number_format($totalBreakHours, 2) . ' hrs</td>
                                </tr>
                            </table>
                        </div>
                    </td>
                    <td style="border: none; width: 50%; vertical-align: top; padding-left: 5px;">
                        <strong style="font-size: 10pt; color: #1a3e60;">📈 STATUS SUMMARY</strong>
                        <div style="margin-top: 5px;">
                            <table style="width: 100%; border: none; font-size: 7.5pt; margin: 0;">
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Approved:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . $approvedCount . ' (' . number_format($approvedCount / max(1, $res->num_rows) * 100, 1) . '%)</td>
                                </tr>
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Pending:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . $pendingCount . ' (' . number_format($pendingCount / max(1, $res->num_rows) * 100, 1) . '%)</td>
                                </tr>
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Rejected:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . $rejectedCount . ' (' . number_format($rejectedCount / max(1, $res->num_rows) * 100, 1) . '%)</td>
                                </tr>
                                <tr>
                                    <td style="border: none; padding: 2px 0;">Overtime Rate:</td>
                                    <td style="border: none; text-align: right; font-weight: bold;">' . number_format(($totalOvertime > 0 ? ($totalOvertime / max(1, $totalWorkedHours) * 100) : 0), 1) . '%</td>
                                </tr>
                            </table>
                        </div>
                    </td>
                </tr>
            </table>
        </div>';
        
    // Add signature section
    $html .= '<div class="signature-line">
            <div style="text-align: center; margin-bottom: 15px;">
                <span style="background: #1a3e60; color: white; padding: 3px 15px; font-size: 8pt; letter-spacing: 1px;">CERTIFICATION AND APPROVAL</span>
            </div>
            <table style="width: 100%; border: none; margin-top: 10px;">
                <tr>
                    <td style="border: none; width: 33%; text-align: center;">
                        <div class="signature-line-space">_________________________</div>
                        <div style="font-weight: bold; color: #1a3e60; margin-top: 3px; font-size: 9pt;">' . htmlspecialchars($userName) . '</div>
                        <div style="font-size: 7pt; color: #666;">Prepared By</div>
                        <div style="font-size: 6pt; color: #999;">' . date('M d, Y') . '</div>
                    </td>
                    <td style="border: none; width: 34%; text-align: center;">
                        <div class="signature-line-space">_________________________</div>
                        <div style="font-weight: bold; color: #1a3e60; margin-top: 3px; font-size: 9pt;">HR Department</div>
                        <div style="font-size: 7pt; color: #666;">Reviewed By</div>
                        <div style="font-size: 6pt; color: #999;">HR Manager</div>
                    </td>
                    <td style="border: none; width: 33%; text-align: center;">
                        <div class="signature-line-space">_________________________</div>
                        <div style="font-weight: bold; color: #1a3e60; margin-top: 3px; font-size: 9pt;">Management</div>
                        <div style="font-size: 7pt; color: #666;">Approved By</div>
                        <div style="font-size: 6pt; color: #999;">General Manager</div>
                    </td>
                </tr>
            </table>
        </div>
        
        <div class="footer">
            <table style="width: 100%; border: none;">
                <tr>
                    <td style="border: none; text-align: left; width: 50%; font-size: 6pt;">
                        <span style="background: #1a3e60; color: white; padding: 1px 6px;">CONFIDENTIAL</span>
                    </td>
                    <td style="border: none; text-align: right; width: 50%; font-size: 6pt;">
                        Document No: TS-' . date('Ymd') . '
                    </td>
                </tr>
            </table>
            <p style="margin-top: 3px; font-size: 5.5pt; color: #999;">© ' . date('Y') . ' ATIÉRA Hotel and Restaurant - HRMS. This document is electronically generated.</p>
        </div>
        
    </body>
    </html>';

    return $html;
}

// Function to generate Excel file
function generateTimesheetExcel($res, $filters = [], $userName = '') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    
    // Set document properties
    $spreadsheet->getProperties()
        ->setCreator($userName)
        ->setLastModifiedBy($userName)
        ->setTitle("Timesheet Report")
        ->setSubject("Employee Timesheet Report")
        ->setDescription("Timesheet report generated from HRMS")
        ->setKeywords("timesheet attendance hr")
        ->setCategory("HR Reports");
    
    // Add header with company info
    $sheet->setCellValue('A1', 'ATIÉRA HOTEL AND RESTAURANT');
    $sheet->setCellValue('A2', 'EMPLOYEE TIMESHEET REPORT');
    $sheet->setCellValue('A3', 'Generated: ' . date('M d, Y h:i A'));
    $sheet->setCellValue('A4', 'Prepared By: ' . $userName);
    
    // Add filter information
    $row = 6;
    if (!empty($filters)) {
        $sheet->setCellValue('A' . $row, 'ACTIVE FILTERS:');
        $row++;
        foreach($filters as $key => $value) {
            if (!empty($value)) {
                $sheet->setCellValue('A' . $row, ucfirst(str_replace('_', ' ', $key)) . ': ' . $value);
                $row++;
            }
        }
        $row += 2;
    } else {
        $row = 8;
    }
    
    // Calculate totals
    $totalWorkedHours = 0;
    $totalOvertime = 0;
    $totalUndertime = 0;
    $totalBreakHours = 0;
    $pendingCount = 0;
    $approvedCount = 0;
    $rejectedCount = 0;
    
    if ($res && $res->num_rows > 0) {
        $res->data_seek(0);
        while ($dataRow = $res->fetch_assoc()) {
            $totalWorkedHours += floatval($dataRow['total_hours']);
            $totalOvertime += floatval($dataRow['overtime_hours']);
            $totalUndertime += floatval($dataRow['undertime_hours']);
            $totalBreakHours += floatval($dataRow['break_hours']);
            
            switch($dataRow['status']) {
                case 'Pending': $pendingCount++; break;
                case 'Approved': $approvedCount++; break;
                case 'Rejected': $rejectedCount++; break;
            }
        }
        $res->data_seek(0);
    }
    
    // Add summary section
    $sheet->setCellValue('A' . $row, 'SUMMARY STATISTICS');
    $row++;
    $sheet->setCellValue('A' . $row, 'Total Entries:');
    $sheet->setCellValue('B' . $row, $res->num_rows);
    $row++;
    $sheet->setCellValue('A' . $row, 'Total Hours Worked:');
    $sheet->setCellValue('B' . $row, number_format($totalWorkedHours, 2) . ' hrs');
    $row++;
    $sheet->setCellValue('A' . $row, 'Total Overtime:');
    $sheet->setCellValue('B' . $row, number_format($totalOvertime, 2) . ' hrs');
    $row++;
    $sheet->setCellValue('A' . $row, 'Total Undertime:');
    $sheet->setCellValue('B' . $row, number_format($totalUndertime, 2) . ' hrs');
    $row++;
    $sheet->setCellValue('A' . $row, 'Total Break Hours:');
    $sheet->setCellValue('B' . $row, number_format($totalBreakHours, 2) . ' hrs');
    $row += 2;
    
    // Add status distribution
    $sheet->setCellValue('A' . $row, 'STATUS DISTRIBUTION');
    $row++;
    $sheet->setCellValue('A' . $row, 'Approved:');
    $sheet->setCellValue('B' . $row, $approvedCount . ' (' . number_format($approvedCount / max(1, $res->num_rows) * 100, 1) . '%)');
    $row++;
    $sheet->setCellValue('A' . $row, 'Pending:');
    $sheet->setCellValue('B' . $row, $pendingCount . ' (' . number_format($pendingCount / max(1, $res->num_rows) * 100, 1) . '%)');
    $row++;
    $sheet->setCellValue('A' . $row, 'Rejected:');
    $sheet->setCellValue('B' . $row, $rejectedCount . ' (' . number_format($rejectedCount / max(1, $res->num_rows) * 100, 1) . '%)');
    $row += 2;
    
    // Table headers
    $headers = ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks'];
    $col = 'A';
    foreach ($headers as $header) {
        $sheet->setCellValue($col . $row, $header);
        $col++;
    }
    
    // Style headers
    $headerStyle = [
        'font' => [
            'bold' => true,
            'color' => ['rgb' => 'FFFFFF'],
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => '1A3E60'],
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => '000000'],
            ],
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
        ],
    ];
    $sheet->getStyle('A' . $row . ':J' . $row)->applyFromArray($headerStyle);
    
    // Data rows
    $dataRow = $row + 1;
    if ($res && $res->num_rows > 0) {
        $res->data_seek(0);
        while ($data = $res->fetch_assoc()) {
            $totalHours = floatval($data['total_hours']);
            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);
            $totalHoursFormatted = $hours . 'h ' . ($minutes > 0 ? $minutes . 'm' : '0m');
            
            $sheet->setCellValue('A' . $dataRow, $data['employee_name'] ?? 'N/A');
            $sheet->setCellValue('B' . $dataRow, $data['department_name'] ?? 'N/A');
            $sheet->setCellValue('C' . $dataRow, $data['position_title'] ?? 'N/A');
            $sheet->setCellValue('D' . $dataRow, date('M d, Y', strtotime($data['period_start'])));
            $sheet->setCellValue('E' . $dataRow, $totalHoursFormatted);
            $sheet->setCellValue('F' . $dataRow, number_format($data['overtime_hours'], 2));
            $sheet->setCellValue('G' . $dataRow, number_format($data['undertime_hours'], 2));
            $sheet->setCellValue('H' . $dataRow, number_format($data['break_hours'], 2));
            $sheet->setCellValue('I' . $dataRow, $data['status']);
            $sheet->setCellValue('J' . $dataRow, $data['remarks'] ?? '');
            
            // Color code status
            $statusCell = 'I' . $dataRow;
            if ($data['status'] == 'Approved') {
                $sheet->getStyle($statusCell)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('28A745');
                $sheet->getStyle($statusCell)->getFont()->getColor()->setRGB('FFFFFF');
            } elseif ($data['status'] == 'Pending') {
                $sheet->getStyle($statusCell)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('FFC107');
            } elseif ($data['status'] == 'Rejected') {
                $sheet->getStyle($statusCell)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('DC3545');
                $sheet->getStyle($statusCell)->getFont()->getColor()->setRGB('FFFFFF');
            }
            
            $dataRow++;
        }
    }
    
    // Auto-size columns
    foreach (range('A', 'J') as $col) {
        $sheet->getColumnDimension($col)->setAutoSize(true);
    }
    
    // Add borders to data
    $lastRow = $dataRow - 1;
    $dataRange = 'A' . ($row + 1) . ':J' . $lastRow;
    $sheet->getStyle($dataRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    
    // Add alternating row colors
    for ($i = $row + 1; $i <= $lastRow; $i++) {
        if ($i % 2 == 0) {
            $sheet->getStyle('A' . $i . ':J' . $i)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F2F2F2');
        }
    }
    
    // Add footer with generation info
    $footerRow = $lastRow + 3;
    $sheet->setCellValue('A' . $footerRow, 'Generated on: ' . date('Y-m-d H:i:s'));
    $sheet->setCellValue('A' . ($footerRow + 1), 'Generated by: ' . $userName);
    $sheet->setCellValue('A' . ($footerRow + 2), 'Confidential - For internal use only');
    
    return $spreadsheet;
}

// Handle PDF/Excel exports
if(isset($_GET['export'])) {
    $exportType = $_GET['export'];
    
    // Re-fetch the data with all filters for export
    $exportSql = "
    SELECT 
        t.*, 
        CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
        d.name AS department_name,
        p.title AS position_title
    FROM hr3_maindbhr3.timesheet t
    INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
    LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
    LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
    $where
    ORDER BY t.period_start DESC
    ";
    
    $exportRes = $mainConn->query($exportSql);
    
    // Collect active filters for display
    $activeFilters = [
        'employee' => $_GET['employee_name'] ?? '',
        'department' => $_GET['department'] ?? '',
        'position' => $_GET['position'] ?? '',
        'status' => $_GET['status'] ?? '',
        'from' => isset($_GET['start_date']) && !empty($_GET['start_date']) ? date('M d, Y', strtotime($_GET['start_date'])) : '',
        'to' => isset($_GET['end_date']) && !empty($_GET['end_date']) ? date('M d, Y', strtotime($_GET['end_date'])) : ''
    ];
    
    $reportName = "Timesheet Report";
    $password = '';
    $stmtPass = $mainConn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
    $stmtPass->bind_param("s", $reportName);
    $stmtPass->execute();
    $resultPass = $stmtPass->get_result();
    if ($rowPass = $resultPass->fetch_assoc()) {
        if ($rowPass['is_protected']) {
            $password = $rowPass['password'];
        }
    }
    $stmtPass->close();

    if ($exportType == 'pdf') {
        // Generate PDF
        $html = generateTimesheetHTML($exportRes, $activeFilters, $role, $userName);
        
        // Generate PDF with LONG BOND PAPER - PORTRAIT settings
        $mpdf = new Mpdf([
            'format' => 'LEGAL',
            'orientation' => 'P',
            'margin_left' => 15,
            'margin_right' => 15,
            'margin_top' => 35,
            'margin_bottom' => 25,
            'margin_header' => 8,
            'margin_footer' => 8,
            'tempDir' => hr3_mpdf_temp_dir()
        ]);
        
        // Set PDF metadata
        $mpdf->SetTitle('Timesheet Report - ' . date('Y-m-d'));
        $mpdf->SetAuthor($userName);
        $mpdf->SetCreator('ATIÉRA HRMS v2.0');
        $mpdf->SetSubject('Employee Timesheet Report - Long Bond Paper (Portrait)');
        $mpdf->SetKeywords('timesheet, attendance, hr, report, legal, portrait');
        
        // Apply password if protected
        if (!empty($password)) {
            $mpdf->SetProtection(['print', 'copy', 'print-highres'], $password, $password);
        }
        
        $mpdf->WriteHTML($html);
        
        // Output PDF
        $mpdf->Output('Timesheet_Report_' . date('Y-m-d') . '.pdf', 'I');
        exit;
        
    } elseif ($exportType == 'excel') {
        // Generate Excel
        $spreadsheet = generateTimesheetExcel($exportRes, $activeFilters, $userName);
        if (!empty($password)) {
            $spreadsheet->getSecurity()->setLockWindows(true);
            $spreadsheet->getSecurity()->setLockStructure(true);
            $spreadsheet->getSecurity()->setWorkbookPassword($password);
        }

        $xlsxName = 'Timesheet_Report_' . date('Y-m-d') . '.xlsx';
        if (!empty($password)) {
            $tmpDir = hr3_storage_path('reports');
            if (!is_dir($tmpDir)) {
                mkdir($tmpDir, 0775, true);
            }
            $tmpXlsx = tempnam($tmpDir, 'ts_xlsx_');
            if ($tmpXlsx === false) {
                die('Failed to create temporary file for Excel export.');
            }
            $writer = new Xlsx($spreadsheet);
            if (method_exists($writer, 'setPassword')) {
                $writer->setPassword($password);
            }
            $writer->save($tmpXlsx);

            if (class_exists('ZipArchive')) {
                $zipName = 'Timesheet_Report_' . date('Y-m-d') . '.zip';
                $tmpZip = tempnam($tmpDir, 'ts_zip_');
                if ($tmpZip === false) {
                    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                    header('Content-Disposition: attachment;filename="' . $xlsxName . '"');
                    header('Cache-Control: max-age=0');
                    readfile($tmpXlsx);
                    @unlink($tmpXlsx);
                    exit;
                }
                $zip = new ZipArchive();
                if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    if (method_exists($zip, 'setPassword')) {
                        $zip->setPassword($password);
                    }
                    $zip->addFile($tmpXlsx, $xlsxName);
                    if (method_exists($zip, 'setEncryptionName')) {
                        $zip->setEncryptionName($xlsxName, ZipArchive::EM_AES_256);
                    }
                    $zip->close();

                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment;filename="' . $zipName . '"');
                    header('Content-Length: ' . filesize($tmpZip));
                    readfile($tmpZip);
                    @unlink($tmpZip);
                } else {
                    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                    header('Content-Disposition: attachment;filename="' . $xlsxName . '"');
                    header('Cache-Control: max-age=0');
                    readfile($tmpXlsx);
                }
            } else {
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment;filename="' . $xlsxName . '"');
                header('Cache-Control: max-age=0');
                readfile($tmpXlsx);
            }

            @unlink($tmpXlsx);
            exit;
        }

        // Set headers for download
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $xlsxName . '"');
        header('Cache-Control: max-age=0');

        // Create writer and output to browser
        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
        
    } elseif ($exportType == 'csv') {
        // Generate CSV
        $csvName = 'Timesheet_Report_' . date('Y-m-d') . '.csv';
        if (!empty($password)) {
            $tmpDir = hr3_storage_path('reports');
            if (!is_dir($tmpDir)) {
                mkdir($tmpDir, 0775, true);
            }
            $tmpCsv = tempnam($tmpDir, 'ts_csv_');
            if ($tmpCsv === false) {
                die('Failed to create temporary file for CSV export.');
            }
            $output = fopen($tmpCsv, 'w');
        } else {
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment;filename="' . $csvName . '"');
            $output = fopen('php://output', 'w');
        }
        
        // Add UTF-8 BOM for Excel compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Add headers
        fputcsv($output, ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks']);
        
        // Add data
        if ($exportRes && $exportRes->num_rows > 0) {
            $exportRes->data_seek(0);
            while ($row = $exportRes->fetch_assoc()) {
                $totalHours = floatval($row['total_hours']);
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
                $totalHoursFormatted = $hours . 'h ' . ($minutes > 0 ? $minutes . 'm' : '0m');
                
                fputcsv($output, [
                    $row['employee_name'] ?? 'N/A',
                    $row['department_name'] ?? 'N/A',
                    $row['position_title'] ?? 'N/A',
                    date('Y-m-d', strtotime($row['period_start'])),
                    $totalHoursFormatted,
                    number_format($row['overtime_hours'], 2),
                    number_format($row['undertime_hours'], 2),
                    number_format($row['break_hours'], 2),
                    $row['status'],
                    $row['remarks'] ?? ''
                ]);
            }
        }
        
        fclose($output);

        if (!empty($password)) {
            if (!class_exists('ZipArchive')) {
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment;filename="' . $csvName . '"');
                readfile($tmpCsv);
                @unlink($tmpCsv);
                exit;
            }
            $zipName = 'Timesheet_Report_' . date('Y-m-d') . '.zip';
            $tmpZip = tempnam($tmpDir, 'ts_zip_');
            if ($tmpZip === false) {
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment;filename="' . $csvName . '"');
                readfile($tmpCsv);
                @unlink($tmpCsv);
                exit;
            }
            $zip = new ZipArchive();
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                if (method_exists($zip, 'setPassword')) {
                    $zip->setPassword($password);
                }
                $zip->addFile($tmpCsv, $csvName);
                if (method_exists($zip, 'setEncryptionName')) {
                    $zip->setEncryptionName($csvName, ZipArchive::EM_AES_256);
                }
                $zip->close();
            } else {
                header('Content-Type: text/csv');
                header('Content-Disposition: attachment;filename="' . $csvName . '"');
                readfile($tmpCsv);
                @unlink($tmpCsv);
                @unlink($tmpZip);
                exit;
            }
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment;filename="' . $zipName . '"');
            header('Content-Length: ' . filesize($tmpZip));
            readfile($tmpZip);
            @unlink($tmpCsv);
            @unlink($tmpZip);
        }
        exit;
    }
}

// Remove old PDF generation code and replace with new export handling
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Timesheet | View Timesheet</title>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<style>
/* Custom styles for export dropdown */
.export-dropdown {
    position: relative;
    display: inline-block;
}

.export-dropdown-content {
    display: none;
    position: absolute;
    right: 0;
    background-color: white;
    min-width: 160px;
    box-shadow: 0px 8px 16px 0px rgba(0,0,0,0.2);
    z-index: 1;
    border-radius: 0.5rem;
    overflow: hidden;
}

.export-dropdown:hover .export-dropdown-content {
    display: block;
}

.export-dropdown-content a {
    color: #333;
    padding: 12px 16px;
    text-decoration: none;
    display: flex;
    align-items: center;
    gap: 8px;
    transition: background-color 0.3s;
}

.export-dropdown-content a:hover {
    background-color: #f1f5f9;
}

.export-dropdown-content a i {
    width: 18px;
    height: 18px;
}
.timesheet-highlight {
    outline: 2px solid #f59e0b;
    background-color: #fffbeb;
}
/* Keep dates and durations readable when browser zoom reduces the viewport. */
.timesheet-records { min-width: 0; width: 100%; max-width: 100%; }
.timesheet-table-toolbar, .timesheet-table-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}
.timesheet-table-viewport {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overscroll-behavior-x: contain;
    border: 1px solid var(--border);
    border-radius: 10px;
}
#timesheetTable { min-width: 76rem; table-layout: auto; }
#timesheetTable .timesheet-employee { min-width: 10rem; }
#timesheetTable .timesheet-period { min-width: 13rem; white-space: nowrap; }
#timesheetTable .timesheet-duration { white-space: nowrap; font-variant-numeric: tabular-nums; }
#timesheetTable .timesheet-remarks { min-width: 13rem; max-width: 24rem; overflow-wrap: anywhere; }
#timesheetTable .timesheet-period-separator { padding-inline: 4px; color: var(--muted); }
</style>
<script>
document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
});
</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
    <?php include __DIR__ . '/../resources/views/layouts/sidebar.php'; ?>
    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800">Timesheet | View Timesheet</h2>
                <?php include __DIR__ . '/../resources/views/layouts/header.php'; ?>
            </div>

            <?php include 'timesheetnavbar.php'; ?>

         <div class="bg-white shadow-md rounded-2xl p-6 md:p-10 w-full mx-auto mt-6 mb-10">
    <div class="max-w-7xl mx-auto">
        <div class="flex justify-between items-center mb-4">
            <h1 class="text-2xl font-bold flex items-center gap-2">
                <i data-lucide="clock"></i>
                Timesheet Management (<?= htmlspecialchars($role) ?>)
            </h1>
            
            <?php if (in_array($role, ['Admin', 'Manager'])): ?>
            <!-- Export Dropdown -->
            <div class="export-dropdown">
                <button class="bg-blue-600 text-white px-4 py-2 rounded-lg flex items-center gap-2 hover:bg-blue-700 transition">
                    <i data-lucide="download" class="w-4 h-4"></i>
                    Export Report
                    <i data-lucide="chevron-down" class="w-4 h-4"></i>
                </button>
                <div class="export-dropdown-content">
                    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'pdf'])) ?>" target="_blank">
                        <i data-lucide="file-text" class="w-4 h-4 text-red-500"></i>
                        PDF Document
                    </a>
                    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'excel'])) ?>">
                        <i data-lucide="file-spreadsheet" class="w-4 h-4 text-green-600"></i>
                        Excel Spreadsheet
                    </a>
                    <a href="?<?= http_build_query(array_merge($_GET, ['export' => 'csv'])) ?>">
                        <i data-lucide="table" class="w-4 h-4 text-blue-600"></i>
                        CSV File
                    </a>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php $canEdit = in_array($role, ['Manager', 'Admin']); ?>
        
<?php
// Current role
$roles = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role = trim($roleArray[0]);

// Manager's department
$userDeptId = $_SESSION['department_id'] ?? '';

// Filters from GET
$employeeName   = $_GET['employee_name'] ?? '';
$selectedDept   = $_GET['department'] ?? ($role=='Manager' ? $userDeptId : '');
$selectedPos    = $_GET['position'] ?? '';
$selectedStatus = $_GET['status'] ?? '';
$startDate      = $_GET['start_date'] ?? '';
$endDate        = $_GET['end_date'] ?? '';
?>

<?php
// For admin, fetch all positions
if ($role === 'Admin') {
    $posSql = "SELECT position_id, title FROM hr3_employeedbhr3.positions";
} else {
    // Manager: fetch only positions of employees in their department
    $posSql = "
        SELECT DISTINCT p.position_id, p.title
        FROM hr3_employeedbhr3.positions p
        JOIN hr3_employeedbhr3.employees e 
          ON e.position_id = p.position_id
        WHERE e.department_id = ?
    ";
}
$posStmt = $empConn->prepare($posSql);
if ($role !== 'Admin') {
    $posStmt->bind_param("s", $userDeptId);
}
$posStmt->execute();
$posRes = $posStmt->get_result();
?>

<?php if (in_array($role, ['Admin', 'Manager'])): ?>
<form method="GET" class="mb-6 flex flex-wrap gap-2 items-end" id="filterForm">

    <!-- Employee Name -->
    <div class="flex flex-col">
        <label class="text-sm">Employee</label>
      <input type="text" 
       id="employeeInput"
       name="employee_name" 
       class="border rounded px-2 py-1 w-full md:w-48" 
       placeholder="Type employee..." 
       value="<?= htmlspecialchars($employeeName) ?>">

    </div>

    <!-- Department -->
    <div class="flex flex-col">
        <label class="text-sm">Department</label>
        <select name="department" class="border rounded px-2 py-1 w-full md:w-48" onchange="this.form.submit()" <?= $role=='Manager' ? 'disabled' : '' ?>>
            <option value="">All</option>
            <?php 
            if ($deptRes) {
                $deptRes->data_seek(0);
                while($dept = $deptRes->fetch_assoc()):
                    // Managers only see their own department
                    if ($role=='Manager' && $dept['department_id'] != $userDeptId) continue;
                    $isSelected = $selectedDept==$dept['department_id'] ? 'selected' : '';
            ?>
                <option value="<?= $dept['department_id'] ?>" <?= $isSelected ?>>
                    <?= htmlspecialchars($dept['name']) ?>
                </option>
            <?php endwhile; } ?>
        </select>

        <?php if ($role=='Manager'): ?>
            <input type="hidden" name="department" value="<?= htmlspecialchars($userDeptId) ?>">
        <?php endif; ?>
    </div>

    <!-- Position -->
    <div class="flex flex-col">
        <label class="text-sm">Position</label>
       <select name="position" class="border rounded px-2 py-1 w-full md:w-48" onchange="this.form.submit()">
    <option value="">All</option>
    <?php while($pos = $posRes->fetch_assoc()): ?>
        <option value="<?= $pos['position_id'] ?>" <?= $selectedPos == $pos['position_id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($pos['title']) ?>
        </option>
    <?php endwhile; ?>
</select>

    </div>

    <!-- Status -->
    <div class="flex flex-col">
        <label class="text-sm">Status</label>
        <select name="status" class="border rounded px-2 py-1 w-full md:w-36" onchange="this.form.submit()">
            <option value="">All</option>
            <option value="Pending" <?= $selectedStatus=='Pending'?'selected':'' ?>>Pending</option>
            <option value="Approved" <?= $selectedStatus=='Approved'?'selected':'' ?>>Approved</option>
            <option value="Rejected" <?= $selectedStatus=='Rejected'?'selected':'' ?>>Rejected</option>
        </select>
    </div>

    <!-- Start Date -->
    <div class="flex flex-col">
        <label class="text-sm">Start Date</label>
        <input type="date" name="start_date" class="border rounded px-2 py-1 w-full md:w-40" value="<?= htmlspecialchars($startDate) ?>" onchange="this.form.submit()">
    </div>

    <!-- End Date -->
    <div class="flex flex-col">
        <label class="text-sm">End Date</label>
        <input type="date" name="end_date" class="border rounded px-2 py-1 w-full md:w-40" value="<?= htmlspecialchars($endDate) ?>" onchange="this.form.submit()">
    </div>

    <!-- Buttons -->
    <div class="flex flex-col gap-1">
        <button type="submit" name="clear_filters" value="1" class="bg-gray-500 text-white px-3 py-1 rounded w-full md:w-auto" onclick="const url = '<?= strtok($_SERVER['REQUEST_URI'], '?') ?>'; if (window.HRNavigation) window.HRNavigation.navigate(url); else window.location.href = url; return false;">
            Clear Filters
        </button>
    </div>
</form>
<?php endif; ?>

<script>
// Auto-submit employee text field after typing (debounce 500ms)
let typingTimer;
const employeeInput = document.getElementById("employeeInput");
if (employeeInput) {
    employeeInput.addEventListener("keyup", function() {
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => {
            document.getElementById("filterForm").submit();
        }, 1000);
    });
}
</script>


        <!-- BULK ACTION -->
        <?php if ($canEdit): ?>
        <form method="POST" id="bulkForm">
            <div class="mb-4 flex flex-wrap gap-2 items-center">
                <select name="bulk_action" class="border rounded px-2 py-1">
                    <option value="">Bulk Action</option>
                    <option value="Approved">Approve Selected</option>
                    <option value="Rejected">Reject Selected</option>
                </select>
                <button type="submit" class="bg-blue-500 text-white px-3 py-1 rounded">Apply</button>
            </div>
        <?php endif; ?>

<!-- Dashboard Stats Cards -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-6">
    <?php
    // Calculate totals from current filtered results
    $totalEntries = $res->num_rows;
    $totalHoursSum = 0;
    $pendingCount = 0;
    $totalOvertime = 0;
    
    if($res && $totalEntries > 0) {
        $res->data_seek(0);
        while($row = $res->fetch_assoc()) {
            $totalHoursSum += floatval($row['total_hours']);
            if($row['status'] == 'Pending') $pendingCount++;
            $totalOvertime += floatval($row['overtime_hours']);
        }
        $res->data_seek(0);
    }
    ?>
    
    <!-- Card: Total Entries -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Entries</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalEntries ?></p>
        </div>
        <i data-lucide="file-text" class="w-10 h-10 text-blue-500"></i>
    </div>
    
    <!-- Card: Total Hours -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Total Hours</h3>
            <p class="text-2xl font-bold text-gray-800"><?= number_format($totalHoursSum, 1) ?>h</p>
        </div>
        <i data-lucide="clock" class="w-10 h-10 text-green-500"></i>
    </div>
    
    <!-- Card: Pending -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Pending</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $pendingCount ?></p>
        </div>
        <i data-lucide="hourglass" class="w-10 h-10 text-yellow-500"></i>
    </div>
    
    <!-- Card: Overtime (4th card - will appear on second row) -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Overtime</h3>
            <p class="text-2xl font-bold text-gray-800"><?= number_format($totalOvertime, 1) ?>h</p>
        </div>
        <i data-lucide="trending-up" class="w-10 h-10 text-purple-500"></i>
    </div>
    
    <!-- Card: Average Per Day (5th card - will appear on second row) -->
    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
        <div>
            <h3 class="text-gray-500 text-sm font-medium">Avg/Day</h3>
            <p class="text-2xl font-bold text-gray-800"><?= $totalEntries ? number_format($totalHoursSum/$totalEntries, 1) : 0 ?>h</p>
        </div>
        <i data-lucide="bar-chart-2" class="w-10 h-10 text-indigo-500"></i>
    </div>
</div>
<!-- TIMESHEET TABLE -->
<h2 class="text-2xl font-bold mb-4">All Timesheets</h2>

<div class="ui-table-scroll timesheet-records">
<table id="timesheetTable" class="ui-table min-w-full bg-white border rounded shadow">
    <thead class="bg-gray-100">
        <tr>
            <?php if ($canEdit): ?>
                <th class="py-2 px-3 border text-left text-sm md:text-base">
                    <input type="checkbox" id="select_all" aria-label="Select all timesheets">
                </th>
            <?php endif; ?>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Employee</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Period</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Total Hours</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Overtime</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Undertime</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Break</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Status</th>
            <th class="py-2 px-3 border text-left text-sm md:text-base">Remarks</th>

            <th class="py-2 px-3 border text-left text-sm md:text-base">Actions</th>
        </tr>
    </thead>
   <tbody>
    <?php if ($res && $res->num_rows > 0): ?>
        <?php while($row = $res->fetch_assoc()): ?>
            <?php
                $totalHours = floatval($row['total_hours']);
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
                $isHighlighted = $requestedId && ($row['timesheet_id'] === $requestedId || $row['schedule_id'] === $requestedId);
            ?>
       <tr class="hover:bg-gray-50<?= $isHighlighted ? ' timesheet-highlight' : '' ?>">
    <?php if ($canEdit): ?>
        <td class="py-2 px-3 border text-sm md:text-base text-center">
            <input type="checkbox" name="timesheet_ids[]" value="<?= $row['timesheet_id'] ?>">
        </td>
    <?php endif; ?>

    <!-- Employee -->
    <td class="timesheet-employee py-2 px-3 border text-sm md:text-base">
        <div class="text-gray-800 font-medium"><?= htmlspecialchars($row['employee_name']) ?></div>
        <div class="text-xs text-gray-500">
            <?= htmlspecialchars($row['department_name'] ?? 'N/A') ?> • <?= htmlspecialchars($row['position_title'] ?? 'N/A') ?>
        </div>
    </td>

    <!-- Period -->
    <td class="timesheet-period py-2 px-3 border text-sm md:text-base">
        <time datetime="<?= htmlspecialchars($row['period_start']) ?>"><?= htmlspecialchars($row['period_start']) ?></time>
        <span class="timesheet-period-separator" aria-label="to">→</span>
        <time datetime="<?= htmlspecialchars($row['period_end']) ?>"><?= htmlspecialchars($row['period_end']) ?></time>
    </td>

    <!-- Total Hours -->
    <td class="timesheet-duration py-2 px-3 border text-sm md:text-base">
        <?php
            $totalHours = floatval($row['total_hours']);
            $hours = floor($totalHours);
            $minutes = round(($totalHours - $hours) * 60);
        ?>
        <?= $hours ?> hrs <?= $minutes ?> mins
    </td>

    <!-- Overtime -->
    <td class="timesheet-duration py-2 px-3 border text-green-600 text-sm md:text-base">
        <?= $row['overtime_hours'] ?? 0 ?> hrs
    </td>

    <!-- Undertime -->
    <td class="timesheet-duration py-2 px-3 border text-red-600 text-sm md:text-base">
        <?= $row['undertime_hours'] ?? 0 ?> hrs
    </td>

    <!-- Break -->
    <td class="timesheet-duration py-2 px-3 border text-sm md:text-base">
        <?= $row['break_hours'] ?? 0 ?> hrs
    </td>

    <!-- Status -->
 <td class="py-2 px-3 border text-sm md:text-base">
    <span class="status-text px-2 py-1 rounded-full text-xs font-medium 
        <?= $row['status']=='Approved' ? 'bg-green-100 text-green-700' : 
           ($row['status']=='Rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700') ?>">
        <?= htmlspecialchars($row['status']) ?>
    </span>
</td>


    <!-- Remarks -->
    <td class="timesheet-remarks py-2 px-3 border text-sm md:text-base">
        <?= htmlspecialchars($row['remarks'] ?? '') ?>
    </td>
<td class="py-2 px-3 border text-sm md:text-base">
    <?php 
        // Determine if this timesheet is finalized
        $isFinal = in_array($row['status'], ['Approved', 'Rejected']);
    ?>

    <?php if ($canEdit): ?>
        <div class="flex items-center justify-center space-x-2">

            <!-- Approve Button -->
            <button type="button"
                class="approve-btn p-3 rounded flex items-center justify-center
                    <?= $isFinal ? 'bg-gray-300 cursor-not-allowed' : 'bg-green-600 hover:bg-green-700 text-white' ?>"
                data-id="<?= $row['timesheet_id'] ?>"
                data-action="Approved"
                title="<?= $isFinal ? 'Already finalized' : 'Approve' ?>"
                <?= $isFinal ? 'disabled' : '' ?>>

                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6"
                     fill="none" viewBox="0 0 24 24"
                     stroke="<?= $isFinal ? '#9ca3af' : 'white' ?>" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
            </button>

            <!-- Reject Button -->
            <button type="button"
                class="reject-btn p-3 rounded flex items-center justify-center
                    <?= $isFinal ? 'bg-gray-300 cursor-not-allowed' : 'bg-red-500 hover:bg-red-600 text-white' ?>"
                data-id="<?= $row['timesheet_id'] ?>"
                data-action="Rejected"
                title="<?= $isFinal ? 'Already finalized' : 'Reject' ?>"
                <?= $isFinal ? 'disabled' : '' ?>>

                <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6"
                     fill="none" viewBox="0 0 24 24"
                     stroke="<?= $isFinal ? '#9ca3af' : 'white' ?>" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>

        </div>
    <?php else: ?>
        <span class="text-gray-400 text-xs">No Actions</span>
    <?php endif; ?>
</td>


</tr>

        <?php endwhile; ?>
    <?php else: ?>
        <!-- Empty row matching column count -->
        <tr>
          <?php 
    $cols = $canEdit ? 10 : 9; 
    for ($i = 0; $i < $cols; $i++): 
?>
    <td class="py-4 px-3 border text-center text-gray-500">
        <?php if ($i == 0): ?>No timesheet records found.<?php endif; ?>
    </td>
<?php endfor; ?>

        </tr>
    <?php endif; ?>
</tbody>

</table>
</div>

<!-- DataTables Setup -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    $('#timesheetTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: true,
        autoWidth: false,
        dom: '<"timesheet-table-toolbar"lf><"timesheet-table-viewport"t><"timesheet-table-footer"ip>',
        initComplete: function () {
            const viewport = this.api().table().container().querySelector('.timesheet-table-viewport');
            viewport.setAttribute('tabindex', '0');
            viewport.setAttribute('role', 'region');
            viewport.setAttribute('aria-label', 'Scrollable timesheet records');
        },
        columnDefs: [
            { orderable: false, targets: [<?= $canEdit ? '0, 9' : '8' ?>] }
        ]
    });

    // Select All logic
    $('#select_all').on('click', function() {
        $('input[name="timesheet_ids[]"]').prop('checked', this.checked);
    });

    $(document).on('change', 'input[name="timesheet_ids[]"]', function() {
        $('#select_all').prop('checked', $('input[name="timesheet_ids[]"]').length === $('input[name="timesheet_ids[]"]:checked').length);
    });
});

</script>

    <?php if ($role === 'Employee'): ?>
        <?php
         $totalWorkedHours = 0;
            $totalHrs = floor($totalWorkedHours);
            $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
        ?>
        <p class="mt-4 font-bold text-right">
            Total Hours Worked: <?= $totalHrs ?> hrs <?= $totalMins ?> mins
        </p>
    <?php endif; ?>
</div>

<?php if ($canEdit): ?>
</form>
<?php endif; ?>

<!-- ✅ Select All Checkbox -->
<script>
document.getElementById('select_all')?.addEventListener('change', function(e){
    document.querySelectorAll('input[name="timesheet_ids[]"]').forEach(cb => cb.checked = e.target.checked);
});
</script>
<!-- ✅ Approve/Reject Confirmation Modal -->
<div id="actionModal"
     class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="actionTitle">
  <div id="actionModalContent"
       class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
    <h2 id="actionTitle" class="ui-modal-title text-lg font-bold mb-4 text-gray-800">Confirm Action</h2>
    <p id="actionMessage" class="mb-6 text-gray-600">
      Are you sure you want to approve this timesheet?
    </p>

    <div class="ui-modal-footer flex justify-end space-x-3">
      <button onclick="closeActionModal()"
              class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close="" aria-label="No, Cancel" type="button">
        No, Cancel
      </button>
      <button id="confirmActionBtn"
              class="ui-button ui-button-primary px-4 py-2 rounded text-white font-medium" type="button">
        Yes, Confirm
      </button>
    </div>
  </div>
</div>
<script>
let pendingAction = null;
let pendingData = {};

// 🔹 Open Modal with dynamic color and message
function openActionModal(actionType, callback, extraData = {}) {
  const modal = document.getElementById('actionModal');
  const modalContent = document.getElementById('actionModalContent');
  const title = document.getElementById('actionTitle');
  const message = document.getElementById('actionMessage');
  const confirmBtn = document.getElementById('confirmActionBtn');

  // Save callback & data for later confirmation
  pendingAction = callback;
  pendingData = extraData;

  // Set color scheme
  const isApprove = actionType.toLowerCase() === 'approve';
  confirmBtn.className = `ui-button ${isApprove ? 'ui-button-primary' : 'ui-button-danger'} px-4 py-2 rounded text-white font-medium transition-colors duration-200 ${
    isApprove ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'
  }`;

  // Update modal text
  title.textContent = isApprove ? 'Approve Timesheet' : 'Reject Timesheet';
  message.textContent = `Are you sure you want to ${actionType.toLowerCase()} ${extraData?.count ? extraData.count + ' selected timesheet(s)' : 'this timesheet'}?`;

  // Show modal with animation
  modal.classList.remove('hidden');
  modal.style.opacity = '0';
  modalContent.style.opacity = '0';
  modalContent.style.transform = 'scale(0.9) translateY(10px)';

  requestAnimationFrame(() => {
    modal.style.transition = 'opacity 0.25s ease';
    modalContent.style.transition = 'all 0.25s cubic-bezier(0.4, 0, 0.2, 1)';
    modal.style.opacity = '1';
    modalContent.style.opacity = '1';
    modalContent.style.transform = 'scale(1) translateY(0)';
  });
}

// 🔹 Close Modal
function closeActionModal() {
  const modal = document.getElementById('actionModal');
  const modalContent = document.getElementById('actionModalContent');

  modal.style.transition = 'opacity 0.2s ease';
  modalContent.style.transition = 'all 0.2s ease';
  modal.style.opacity = '0';
  modalContent.style.opacity = '0';
  modalContent.style.transform = 'scale(0.95) translateY(10px)';

  setTimeout(() => modal.classList.add('hidden'), 200);
}

// 🔹 Handle confirm button click
document.getElementById('confirmActionBtn').addEventListener('click', () => {
  if (pendingAction) pendingAction(pendingData);
  closeActionModal();
});


// ✅ SINGLE APPROVE/REJECT AJAX
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.approve-btn, .reject-btn').forEach(button => {
    button.addEventListener('click', function () {
      const timesheetId = this.dataset.id;
      const action = this.dataset.action;
      const row = this.closest('tr');
      const isApprove = action.toLowerCase() === 'approved';

      openActionModal(isApprove ? 'Approve' : 'Reject', async () => {
        this.disabled = true;

        try {
          const response = await fetch('timesheet_action.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
              timesheet_id: timesheetId,
              action: action
            })
          });

          const result = await response.json();

          if (result.status === 'success') {
            const statusCell = row.querySelector('.status-text');
            if (!statusCell) return;

            const newStatus = result.new_status.trim();

            // ✅ UPDATE TEXT
            statusCell.textContent = newStatus;

            // ✅ UPDATE COLOR
            statusCell.className =
              'status-text px-2 py-1 rounded-full text-xs font-medium ' +
              (newStatus === 'Approved'
                ? 'bg-green-100 text-green-700'
                : newStatus === 'Rejected'
                ? 'bg-red-100 text-red-700'
                : 'bg-yellow-100 text-yellow-700');

            // ✨ Highlight row
            row.style.transition = 'background 0.4s';
            row.style.backgroundColor = '#e6fffa';
            setTimeout(() => (row.style.backgroundColor = ''), 600);

            // 🔒 Disable buttons after final action
            row.querySelectorAll('.approve-btn, .reject-btn').forEach(btn => {
              btn.disabled = true;
              btn.classList.add('bg-gray-300', 'cursor-not-allowed');
              btn.classList.remove(
                'bg-green-600',
                'bg-red-500',
                'hover:bg-green-700',
                'hover:bg-red-600'
              );
            });
          } else {
            alert('Error: ' + result.message);
          }
        } catch (err) {
          alert('Request failed: ' + err.message);
        } finally {
          this.disabled = false;
        }
      });
    });
  });
});


// ✅ BULK APPROVE/REJECT AJAX
document.addEventListener('DOMContentLoaded', () => {
  const bulkForm = document.getElementById('bulkForm');
  if (!bulkForm) return;

  bulkForm.addEventListener('submit', function (e) {
    e.preventDefault();

    const action = this.querySelector('select[name="bulk_action"]').value;
    const checkboxes = document.querySelectorAll('input[name="timesheet_ids[]"]:checked');
    const selectedIds = Array.from(checkboxes).map(cb => cb.value);

    if (!action) return alert('Please select a bulk action.');
    if (selectedIds.length === 0) return alert('Please select at least one timesheet.');

    openActionModal(action, async () => {
      try {
        const response = await fetch('timesheet_action.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({
            action: action,
            'timesheet_ids[]': selectedIds
          })
        });

        const result = await response.json();

        if (result.status === 'success') {
          selectedIds.forEach(id => {
            const row = document.querySelector(`input[value="${id}"]`)?.closest('tr');
            if (!row) return;

            const statusCell = row.querySelector('.status-text');
            if (!statusCell) return;

            // ✅ UPDATE TEXT
            statusCell.textContent = action;

            // ✅ UPDATE COLOR
            statusCell.className =
              'status-text px-2 py-1 rounded-full text-xs font-medium ' +
              (action === 'Approved'
                ? 'bg-green-100 text-green-700'
                : 'bg-red-100 text-red-700');

            // ✨ Highlight row
            row.style.transition = 'background 0.4s';
            row.style.backgroundColor = '#e6fffa';
            setTimeout(() => (row.style.backgroundColor = ''), 600);

            // 🔒 Disable buttons
            row.querySelectorAll('.approve-btn, .reject-btn').forEach(btn => {
              btn.disabled = true;
              btn.classList.add('bg-gray-300', 'cursor-not-allowed');
            });
          });

          alert(`✅ ${result.count} timesheet(s) ${action.toLowerCase()} successfully!`);
        } else {
          alert('Error: ' + result.message);
        }
      } catch (err) {
        alert('Request failed: ' + err.message);
      }
    }, { count: selectedIds.length });
  });
});

</script>

    </div>
</body>
</html>
