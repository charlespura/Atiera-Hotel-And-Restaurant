<?php
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
// Include heartbeat file
require_once __DIR__ . '/../../config/heartbeat.php';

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

require_once __DIR__ . '/../../vendor/autoload.php';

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
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
require_once __DIR__ . '/../../app/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)
$mainConn = $conn;

// Timesheets are made from attendance and approved leave by the shared HR3 rules (app/Support/hr3_time.php):
// late, undertime and overtime against the shift, and only Pending timesheets are ever recalculated.
require_once __DIR__ . '/../../app/Support/hr3_time.php';
$timesheetsSince = (string) hr_val('SELECT NOW()'); // database time on the connection that makes the timesheets (hr_db())
try {
    hr3_timesheet_sync($role === 'Employee' ? ['user_id' => (string) $userId] : []);
} catch (Throwable $error) {
    error_log('Timesheet sync failed: ' . $error->getMessage());
}
hr3_timesheets_waiting($timesheetsSince); // approvers hear about new timesheets, at most once a day per department

// Approve / reject (forms without JavaScript): timesheet.approve for the employee's department, never your own,
// only Pending, never on a date whose payroll is approved (hr3_timesheet_decide()).
$timesheetPost = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['timesheet_action'], $_POST['timesheet_id']) || isset($_POST['bulk_action'], $_POST['timesheet_ids']))) {
    $postAction = (string) ($_POST['timesheet_action'] ?? $_POST['bulk_action']);
    $postIds = isset($_POST['timesheet_ids']) ? (array) $_POST['timesheet_ids'] : [(string) $_POST['timesheet_id']];
    $changing = hr3_timesheets_changing($postIds, $postAction, true);
    $timesheetPost = hr3_timesheet_decide($postIds, $postAction, (string) ($_POST['review_note'] ?? ''));
    hr3_timesheets_decided(array_values(array_intersect($changing, $timesheetPost['changed'])));
    if ($timesheetPost['changed']) {
        hr3_audit('timesheet.bulk.' . (['Approved' => 'approve', 'Rejected' => 'reject'][$postAction] ?? 'update'),
            ['description' => $postAction . ' ' . count($timesheetPost['changed']) . ' timesheet(s)', 'details' => ['timesheet_ids' => $timesheetPost['changed'], 'skipped' => $timesheetPost['skipped']]]);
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
// Without dates the page shows the last 31 days, not every timesheet ever (the page grew to megabytes and slowed
// down every month). Pick older dates in the filter to see them.
if (empty($_GET['start_date']) && empty($_GET['end_date']) && empty($_GET['id'])) {
    $_GET['start_date'] = date('Y-m-d', strtotime('-31 days'));
    $_GET['end_date'] = date('Y-m-d');
}
$validDate = static fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
foreach (['start_date', 'end_date'] as $key) {
    if (!empty($_GET[$key]) && !$validDate($_GET[$key])) {
        unset($_GET[$key]);
    }
}
if (!empty($_GET['start_date']) && empty($_GET['end_date'])) {
    $_GET['end_date'] = date('Y-m-d');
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
FROM timesheet t
INNER JOIN employees e ON t.user_id = e.user_id
LEFT JOIN departments d ON e.department_id = d.department_id
LEFT JOIN positions p ON e.position_id = p.position_id
$where
ORDER BY t.period_start DESC
";

$res = $mainConn->query($sql);

// Fetch all departments and positions
$deptRes = $mainConn->query("SELECT department_id, name FROM departments");
$posRes = $mainConn->query("SELECT position_id, title FROM positions");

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
    FROM timesheet t
    INNER JOIN employees e ON t.user_id = e.user_id
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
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
    
    // One-time password, watermark and export register (Settings > Export protection).
    require_once HR3_ROOT . '/app/Support/export.php';
    $hrExport = hr_export_begin('timesheet_report', $exportType === 'excel' ? 'xlsx' : (string) $exportType, 'Timesheet report');
    $hrMeta = ['rows' => $exportRes ? $exportRes->num_rows : 0, 'filters' => array_filter($activeFilters)];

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
        hr_export_protect_mpdf($mpdf, $hrExport);

        // Set PDF metadata
        $mpdf->SetTitle('Timesheet Report - ' . date('Y-m-d'));
        $mpdf->SetKeywords('timesheet, attendance, hr, report, legal, portrait');

        $mpdf->WriteHTML($html);
        hr_export_finish_mpdf($mpdf, $hrExport, 'Timesheet_Report_' . date('Y-m-d') . '.pdf', $hrMeta);

    } elseif ($exportType == 'excel') {
        $spreadsheet = generateTimesheetExcel($exportRes, $activeFilters, $userName);
        hr_export_mark_spreadsheet($spreadsheet, $hrExport);
        $tmpXlsx = hr_export_temp_file();
        (new Xlsx($spreadsheet))->save($tmpXlsx);
        hr_export_finish_file($hrExport, $tmpXlsx, 'Timesheet_Report_' . date('Y-m-d') . '.xlsx', $hrMeta);

    } elseif ($exportType == 'csv') {
        $tmpCsv = hr_export_temp_file();
        $output = fopen($tmpCsv, 'w');

        // Add UTF-8 BOM for Excel compatibility
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['Timesheet report · Confidential · ' . $hrExport['id'] . ' · exported by ' . $hrExport['by'] . ' on ' . $hrExport['at']]);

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

                fputcsv($output, array_map('hr_export_safe_cell', [
                    $row['employee_name'] ?? 'N/A',
                    $row['department_name'] ?? 'N/A',
                    $row['position_title'] ?? 'N/A',
                    date('Y-m-d', strtotime($row['period_start'])),
                    $totalHoursFormatted,
                    number_format($row['overtime_hours'], 2),
                    number_format($row['undertime_hours'], 2),
                    number_format($row['break_hours'], 2),
                    (string) $row['status'],
                    (string) ($row['remarks'] ?? '')
                ]));
            }
        }
        fclose($output);
        hr_export_finish_file($hrExport, $tmpCsv, 'Timesheet_Report_' . date('Y-m-d') . '.csv', $hrMeta);
    }
}

// Remove old PDF generation code and replace with new export handling
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Timesheet | View Timesheet</title>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<style>
.timesheet-highlight > td { background-color: #fffbeb !important; }
.timesheet-highlight > td:first-child { box-shadow: inset 3px 0 0 #f59e0b; }
#timesheetTable .timesheet-period,
#timesheetTable .timesheet-duration { white-space: nowrap; font-variant-numeric: tabular-nums; }
#timesheetTable .timesheet-remarks { min-width: 12rem; max-width: 22rem; overflow-wrap: anywhere; }
.ts-field { display: flex; flex-direction: column; gap: 4px; }
.ts-field label { font-size: .75rem; font-weight: 500; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; }
</style>
<script>
document.addEventListener("DOMContentLoaded", function () {
    lucide.createIcons();
});
</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-100">
<?php
$canEdit = in_array($role, ['Manager', 'Admin']);
$userDeptId = $_SESSION['department_id'] ?? '';

// Filters from GET
$employeeName   = $_GET['employee_name'] ?? '';
$selectedDept   = $_GET['department'] ?? ($role == 'Manager' ? $userDeptId : '');
$selectedPos    = $_GET['position'] ?? '';
$selectedStatus = $_GET['status'] ?? '';
$startDate      = $_GET['start_date'] ?? '';
$endDate        = $_GET['end_date'] ?? '';

// Admin sees every position; a manager only the positions in their department.
if ($role === 'Admin') {
    $posStmt = $empConn->prepare("SELECT position_id, title FROM positions ORDER BY title");
} else {
    $posStmt = $empConn->prepare("
        SELECT DISTINCT p.position_id, p.title
        FROM positions p
        JOIN employees e ON e.position_id = p.position_id
        WHERE e.department_id = ?
        ORDER BY p.title
    ");
    $posStmt->bind_param("s", $userDeptId);
}
$posStmt->execute();
$posRes = $posStmt->get_result();

// Totals for the cards, from the filtered rows
$totalEntries = $res ? $res->num_rows : 0;
$totalHoursSum = 0;
$pendingCount = 0;
$totalOvertime = 0;
if ($res && $totalEntries > 0) {
    $res->data_seek(0);
    while ($row = $res->fetch_assoc()) {
        $totalHoursSum += floatval($row['total_hours']);
        if ($row['status'] == 'Pending') $pendingCount++;
        $totalOvertime += floatval($row['overtime_hours']);
    }
    $res->data_seek(0);
}

$statusBadge = static fn ($status) => $status === 'Approved' ? 'bg-green-100 text-green-700'
    : ($status === 'Rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700');
$fmtHours = static function ($value) {
    $value = floatval($value);
    $h = floor($value);
    $m = round(($value - $h) * 60);
    return $h . 'h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
};
$thClass = 'px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider';
?>

<div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">

            <!-- Header -->
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Timesheet | View Timesheet</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

            <?php include __DIR__ . '/timesheetnavbar.php'; ?>

            <!-- Page Body -->
            <div class="bg-white shadow-md rounded-2xl p-6 md:p-10 w-full mx-auto mt-10 mb-10">

                <div class="flex flex-wrap justify-between items-center gap-3 mb-6">
                    <div>
                        <h2 class="text-2xl font-semibold">Timesheets</h2>
                        <p class="text-sm text-gray-500 mt-1">
                            <?= $role === 'Employee' ? 'Your daily timesheets' : 'Review and approve daily timesheets' ?>
                            <?php if ($startDate && $endDate): ?>
                                &middot; <?= htmlspecialchars(date('M d, Y', strtotime($startDate))) ?> – <?= htmlspecialchars(date('M d, Y', strtotime($endDate))) ?>
                            <?php endif; ?>
                        </p>
                    </div>

                    <?php if (in_array($role, ['Admin', 'Manager'])): ?>
            <!-- Timesheet report: summary totals, department, position and approver, for the current filters. -->
                    <div class="flex flex-wrap items-center gap-2" aria-label="Timesheet report">
                        <?php foreach (['pdf' => ['file-text', 'PDF'], 'excel' => ['file-spreadsheet', 'Excel'], 'csv' => ['file', 'CSV']] as $format => [$icon, $label]): ?>
                        <a class="ui-button ui-button-secondary inline-flex items-center gap-2 px-4 py-2 rounded border text-sm"
                           href="?<?= htmlspecialchars(http_build_query(array_merge($_GET, ['export' => $format])), ENT_QUOTES) ?>"
                           <?= $format === 'pdf' ? 'target="_blank" rel="noopener"' : '' ?>>
                            <i data-lucide="<?= $icon ?>" aria-hidden="true"></i> <?= $label ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Summary -->
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 mb-6">
                    <?php foreach ([
                        ['Total entries', $totalEntries, 'file-text', 'text-blue-600 bg-blue-50'],
                        ['Total hours', number_format($totalHoursSum, 1) . 'h', 'clock', 'text-green-600 bg-green-50'],
                        ['Pending', $pendingCount, 'hourglass', 'text-yellow-600 bg-yellow-50'],
                        ['Overtime', number_format($totalOvertime, 1) . 'h', 'trending-up', 'text-purple-600 bg-purple-50'],
                        ['Average / day', ($totalEntries ? number_format($totalHoursSum / $totalEntries, 1) : '0') . 'h', 'bar-chart-2', 'text-indigo-600 bg-indigo-50'],
                    ] as [$label, $value, $icon, $tone]): ?>
                    <div class="border border-gray-200 rounded-xl p-4 flex items-center gap-3">
                        <span class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0 <?= $tone ?>">
                            <i data-lucide="<?= $icon ?>" class="w-5 h-5" aria-hidden="true"></i>
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-gray-500 uppercase tracking-wider"><?= $label ?></p>
                            <p class="text-xl font-semibold text-gray-800"><?= $value ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($canEdit): ?>
                <!-- Filters -->
                <form method="GET" id="filterForm" class="bg-gray-50 border border-gray-200 rounded-xl p-4 mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3 items-end">
                    <div class="ts-field lg:col-span-2">
                        <label for="employeeInput">Employee</label>
                        <input type="text" id="employeeInput" name="employee_name" class="w-full p-2 border rounded bg-white"
                               placeholder="Type a name..." value="<?= htmlspecialchars($employeeName) ?>">
                    </div>

                    <div class="ts-field">
                        <label for="filterDepartment">Department</label>
                        <select id="filterDepartment" name="department" class="w-full p-2 border rounded bg-white" onchange="this.form.submit()" <?= $role == 'Manager' ? 'disabled' : '' ?>>
                            <option value="">All</option>
                            <?php if ($deptRes) {
                                $deptRes->data_seek(0);
                                while ($dept = $deptRes->fetch_assoc()):
                                    if ($role == 'Manager' && $dept['department_id'] != $userDeptId) continue; ?>
                                <option value="<?= htmlspecialchars($dept['department_id']) ?>" <?= $selectedDept == $dept['department_id'] ? 'selected' : '' ?>><?= htmlspecialchars($dept['name']) ?></option>
                            <?php endwhile; } ?>
                        </select>
                        <?php if ($role == 'Manager'): ?>
                            <input type="hidden" name="department" value="<?= htmlspecialchars($userDeptId) ?>">
                        <?php endif; ?>
                    </div>

                    <div class="ts-field">
                        <label for="filterPosition">Position</label>
                        <select id="filterPosition" name="position" class="w-full p-2 border rounded bg-white" onchange="this.form.submit()">
                            <option value="">All</option>
                            <?php while ($pos = $posRes->fetch_assoc()): ?>
                                <option value="<?= htmlspecialchars($pos['position_id']) ?>" <?= $selectedPos == $pos['position_id'] ? 'selected' : '' ?>><?= htmlspecialchars($pos['title']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>

                    <div class="ts-field">
                        <label for="filterStatus">Status</label>
                        <select id="filterStatus" name="status" class="w-full p-2 border rounded bg-white" onchange="this.form.submit()">
                            <option value="">All</option>
                            <?php foreach (['Pending', 'Approved', 'Rejected'] as $s): ?>
                                <option value="<?= $s ?>" <?= $selectedStatus == $s ? 'selected' : '' ?>><?= $s ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="ts-field">
                        <label for="filterStart">From</label>
                        <input type="date" id="filterStart" name="start_date" class="w-full p-2 border rounded bg-white" value="<?= htmlspecialchars($startDate) ?>" onchange="this.form.submit()">
                    </div>

                    <div class="ts-field">
                        <label for="filterEnd">To</label>
                        <input type="date" id="filterEnd" name="end_date" class="w-full p-2 border rounded bg-white" value="<?= htmlspecialchars($endDate) ?>" onchange="this.form.submit()">
                    </div>

                    <div class="sm:col-span-2 lg:col-span-7 flex justify-end">
                        <a href="<?= htmlspecialchars(strtok($_SERVER['REQUEST_URI'], '?')) ?>"
                           class="ui-button ui-button-secondary inline-flex items-center gap-2 px-4 py-2 rounded border text-sm">
                            <i data-lucide="rotate-ccw" aria-hidden="true"></i> Clear filters
                        </a>
                    </div>
                </form>

                <script>
                // Submit the employee filter a second after typing stops.
                (function () {
                    let typingTimer;
                    const employeeInput = document.getElementById("employeeInput");
                    if (!employeeInput) return;
                    employeeInput.addEventListener("keyup", function () {
                        clearTimeout(typingTimer);
                        typingTimer = setTimeout(() => document.getElementById("filterForm").submit(), 1000);
                    });
                })();
                </script>
                <?php endif; ?>

                <?php if ($canEdit): ?>
                <form method="POST" id="bulkForm">
                    <!-- Bulk action -->
                    <div class="flex flex-wrap items-center gap-2 mb-4">
                        <label for="bulkAction" class="sr-only">Bulk action</label>
                        <select id="bulkAction" name="bulk_action" class="p-2 border rounded bg-white text-sm">
                            <option value="">Bulk action...</option>
                            <option value="Approved">Approve selected</option>
                            <option value="Rejected">Reject selected</option>
                        </select>
                        <button type="submit" class="ui-button ui-button-primary px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600 text-sm">Apply</button>
                        <span id="selectedCount" class="text-sm text-gray-500"></span>
                    </div>
                <?php endif; ?>

                <!-- Responsive Wrapper -->
                <div class="overflow-x-auto w-full">
                    <table id="timesheetTable" class="ui-table min-w-full w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <?php if ($canEdit): ?>
                                <th class="px-4 py-2 text-left"><input type="checkbox" id="select_all" aria-label="Select all timesheets"></th>
                                <?php endif; ?>
                                <th class="<?= $thClass ?>">Employee</th>
                                <th class="<?= $thClass ?>">Period</th>
                                <th class="<?= $thClass ?>">Total Hours</th>
                                <th class="<?= $thClass ?>">Overtime</th>
                                <th class="<?= $thClass ?>">Undertime</th>
                                <th class="<?= $thClass ?>">Break</th>
                                <th class="<?= $thClass ?>">Status</th>
                                <th class="<?= $thClass ?>">Remarks</th>
                                <th class="<?= str_replace('text-left', 'text-center', $thClass) ?>">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                        <?php if ($res && $res->num_rows > 0): ?>
                            <?php while ($row = $res->fetch_assoc()):
                                $isHighlighted = $requestedId && ($row['timesheet_id'] === $requestedId || $row['schedule_id'] === $requestedId);
                                $isFinal = in_array($row['status'], ['Approved', 'Rejected']);
                                $ot = floatval($row['overtime_hours'] ?? 0);
                                $ut = floatval($row['undertime_hours'] ?? 0);
                                $tsId = htmlspecialchars($row['timesheet_id'], ENT_QUOTES);
                            ?>
                            <tr class="text-xs sm:text-sm<?= $isHighlighted ? ' timesheet-highlight' : '' ?>">
                                <?php if ($canEdit): ?>
                                <td class="px-4 py-3"><input type="checkbox" name="timesheet_ids[]" value="<?= $tsId ?>" aria-label="Select timesheet of <?= htmlspecialchars($row['employee_name'], ENT_QUOTES) ?>"></td>
                                <?php endif; ?>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-medium text-gray-800"><?= htmlspecialchars($row['employee_name']) ?></div>
                                    <div class="text-xs text-gray-500"><?= htmlspecialchars($row['department_name'] ?? 'N/A') ?> &middot; <?= htmlspecialchars($row['position_title'] ?? 'N/A') ?></div>
                                </td>

                                <td class="timesheet-period px-4 py-3" data-order="<?= htmlspecialchars($row['period_start']) ?>">
                                    <time datetime="<?= htmlspecialchars($row['period_start']) ?>"><?= htmlspecialchars(date('M d, Y', strtotime($row['period_start']))) ?></time>
                                    <?php if ($row['period_end'] && $row['period_end'] !== $row['period_start']): ?>
                                        <span class="text-gray-400 px-1" aria-label="to">→</span>
                                        <time datetime="<?= htmlspecialchars($row['period_end']) ?>"><?= htmlspecialchars(date('M d, Y', strtotime($row['period_end']))) ?></time>
                                    <?php endif; ?>
                                </td>

                                <td class="timesheet-duration px-4 py-3 font-medium text-gray-800" data-order="<?= floatval($row['total_hours']) ?>"><?= $fmtHours($row['total_hours']) ?></td>
                                <td class="timesheet-duration px-4 py-3 <?= $ot > 0 ? 'text-green-600 font-medium' : 'text-gray-400' ?>" data-order="<?= $ot ?>"><?= number_format($ot, 2) ?> h</td>
                                <td class="timesheet-duration px-4 py-3 <?= $ut > 0 ? 'text-red-600 font-medium' : 'text-gray-400' ?>" data-order="<?= $ut ?>"><?= number_format($ut, 2) ?> h</td>
                                <td class="timesheet-duration px-4 py-3 text-gray-600"><?= number_format(floatval($row['break_hours'] ?? 0), 2) ?> h</td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="status-text inline-block px-2 py-1 rounded-full text-xs font-medium <?= $statusBadge($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span>
                                </td>

                                <td class="timesheet-remarks px-4 py-3 text-gray-600"><?= htmlspecialchars($row['remarks'] ?? '') ?: '<span class="text-gray-400">—</span>' ?></td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <?php if ($canEdit): ?>
                                    <div class="ui-actions flex items-center justify-center space-x-2">
                                        <button type="button" class="approve-btn ui-action ui-action-approve ui-action-icon p-2 rounded transition"
                                                data-ui-action="approve" data-id="<?= $tsId ?>" data-action="Approved"
                                                aria-label="Approve timesheet" title="<?= $isFinal ? 'Already finalized' : 'Approve' ?>" <?= $isFinal ? 'disabled' : '' ?>>
                                            <i data-lucide="check" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="reject-btn ui-action ui-action-delete ui-action-icon p-2 rounded transition"
                                                data-ui-action="reject" data-id="<?= $tsId ?>" data-action="Rejected"
                                                aria-label="Reject timesheet" title="<?= $isFinal ? 'Already finalized' : 'Reject' ?>" <?= $isFinal ? 'disabled' : '' ?>>
                                            <i data-lucide="x" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <?php else: ?>
                                    <span class="text-gray-400 text-xs">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($canEdit): ?>
                </form>
                <?php endif; ?>

                <?php if ($role === 'Employee'): ?>
                <div class="mt-6 flex justify-end">
                    <div class="border border-gray-200 rounded-xl px-5 py-3 text-sm">
                        <span class="text-gray-500">Total hours worked:</span>
                        <span class="font-semibold text-gray-800 ml-1"><?= $fmtHours($totalHoursSum) ?></span>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </main>
    </div>
</div>

<!-- Approve/Reject Confirmation Modal -->
<div id="actionModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal role="dialog" aria-modal="true" aria-labelledby="actionTitle" tabindex="-1">
    <div id="actionModalContent" class="ui-modal-panel bg-white rounded-lg shadow-lg w-96 p-6 transform scale-95 opacity-0 transition-all duration-300">
        <h2 id="actionTitle" class="ui-modal-header text-lg font-bold mb-4">Confirm action</h2>
        <p id="actionMessage" class="mb-6 text-gray-600">Are you sure you want to approve this timesheet?</p>
        <div class="ui-modal-footer flex justify-end space-x-3">
            <button onclick="closeActionModal()" class="ui-button ui-button-secondary px-4 py-2 rounded bg-gray-300 hover:bg-gray-400 text-gray-700" data-ui-modal-close type="button">Cancel</button>
            <button id="confirmActionBtn" class="ui-button ui-button-primary px-4 py-2 rounded text-white" type="button">Confirm</button>
        </div>
    </div>
</div>

<script>
const STATUS_BADGE = {
    Approved: 'bg-green-100 text-green-700',
    Rejected: 'bg-red-100 text-red-700',
    Pending: 'bg-yellow-100 text-yellow-700'
};

function markRow(row, status) {
    const badge = row.querySelector('.status-text');
    if (badge) {
        badge.textContent = status;
        badge.className = 'status-text inline-block px-2 py-1 rounded-full text-xs font-medium ' + (STATUS_BADGE[status] || STATUS_BADGE.Pending);
    }
    row.style.transition = 'background 0.4s';
    row.style.backgroundColor = '#e6fffa';
    setTimeout(() => (row.style.backgroundColor = ''), 600);
    row.querySelectorAll('.approve-btn, .reject-btn').forEach(btn => {
        btn.disabled = true;
        btn.title = 'Already finalized';
    });
    const box = row.querySelector('input[name="timesheet_ids[]"]');
    if (box) box.checked = false;
}

$(function () {
    const table = $('#timesheetTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        order: [[<?= $canEdit ? 2 : 1 ?>, 'desc']],
        scrollX: true,
        autoWidth: false,
        columnDefs: [{ targets: [<?= $canEdit ? '0, 9' : '8' ?>], orderable: false, searchable: false }],
        language: {
            search: 'Search records:',
            searchPlaceholder: 'Search timesheets...',
            lengthMenu: 'Show _MENU_ entries',
            info: 'Showing _START_ to _END_ of _TOTAL_ timesheets',
            infoEmpty: 'No timesheets to display',
            emptyTable: 'No timesheets found for these filters.',
            zeroRecords: 'No matching timesheets found.',
            paginate: { previous: 'Prev', next: 'Next' }
        },
        drawCallback: function () { if (window.lucide) lucide.createIcons(); }
    });

    // Select all (only the rows on every page that DataTables holds)
    const boxes = () => $(table.rows().nodes()).find('input[name="timesheet_ids[]"]');
    const updateCount = () => {
        const n = boxes().filter(':checked').length;
        $('#selectedCount').text(n ? n + ' selected' : '');
        $('#select_all').prop('checked', n > 0 && n === boxes().length);
    };
    $(document).on('change', '#select_all', function () { boxes().prop('checked', this.checked); updateCount(); });
    $(document).on('change', 'input[name="timesheet_ids[]"]', updateCount);
    window.tsSelectedIds = () => boxes().filter(':checked').map((_, el) => el.value).get();
    window.tsRowFor = id => boxes().filter((_, el) => el.value === String(id)).closest('tr')[0];
    window.tsUpdateCount = updateCount;
});

let pendingAction = null;
let pendingData = {};

function openActionModal(actionType, callback, extraData = {}) {
    const modal = document.getElementById('actionModal');
    const modalContent = document.getElementById('actionModalContent');
    const confirmBtn = document.getElementById('confirmActionBtn');
    pendingAction = callback;
    pendingData = extraData;

    const isApprove = actionType.toLowerCase().startsWith('approve');
    confirmBtn.className = 'ui-button ' + (isApprove ? 'ui-button-primary' : 'ui-button-danger') + ' px-4 py-2 rounded text-white';
    confirmBtn.textContent = isApprove ? 'Approve' : 'Reject';
    document.getElementById('actionTitle').textContent = isApprove ? 'Approve timesheet?' : 'Reject timesheet?';
    document.getElementById('actionMessage').textContent =
        'Are you sure you want to ' + (isApprove ? 'approve' : 'reject') + ' ' +
        (extraData.count ? extraData.count + ' selected timesheet(s)' : 'this timesheet') + '?';

    modal.classList.remove('hidden');
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);
}

function closeActionModal() {
    const modalContent = document.getElementById('actionModalContent');
    modalContent.classList.add('scale-95', 'opacity-0');
    modalContent.classList.remove('scale-100', 'opacity-100');
    document.getElementById('actionModal').classList.add('hidden');
}

document.getElementById('confirmActionBtn').addEventListener('click', () => {
    if (pendingAction) pendingAction(pendingData);
    closeActionModal();
});

// Single approve / reject
$(document).on('click', '.approve-btn, .reject-btn', function () {
    const button = this;
    const timesheetId = button.dataset.id;
    const action = button.dataset.action;
    const row = button.closest('tr');

    openActionModal(action === 'Approved' ? 'Approve' : 'Reject', async () => {
        button.disabled = true;
        try {
            const response = await fetch('timesheet_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ timesheet_id: timesheetId, action: action })
            });
            const result = await response.json();
            if (result.status === 'success') {
                markRow(row, result.new_status.trim());
                return;
            }
            alert('Error: ' + result.message);
        } catch (err) {
            alert('Request failed: ' + err.message);
        }
        button.disabled = false;
    });
});

// Bulk approve / reject
document.getElementById('bulkForm')?.addEventListener('submit', function (e) {
    e.preventDefault();
    const action = this.querySelector('select[name="bulk_action"]').value;
    const selectedIds = window.tsSelectedIds ? window.tsSelectedIds() : [];

    if (!action) return alert('Please choose a bulk action.');
    if (selectedIds.length === 0) return alert('Please select at least one timesheet.');

    openActionModal(action, async () => {
        try {
            const response = await fetch('timesheet_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                // One timesheet_ids[] entry per ID (an array value would be sent as one "a,b,c" string).
                body: new URLSearchParams([['action', action], ...selectedIds.map(id => ['timesheet_ids[]', id])])
            });
            const result = await response.json();
            if (result.status === 'success') {
                (result.changed || selectedIds).forEach(id => {
                    const row = window.tsRowFor(id);
                    if (row) markRow(row, action);
                });
                window.tsUpdateCount();
                alert(result.count + ' timesheet(s) ' + action.toLowerCase() + '.' + (result.message ? '\n' + result.message : ''));
            } else {
                alert('Error: ' + result.message);
            }
        } catch (err) {
            alert('Request failed: ' + err.message);
        }
    }, { count: selectedIds.length });
});
</script>
</body>
</html>
