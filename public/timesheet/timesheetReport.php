<?php
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// DB connections
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;
use Mpdf\Mpdf;
require_once __DIR__ . '/../../vendor/autoload.php';

// Redirect if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Get user info and role
$userId    = $_SESSION['user_id'] ?? null;
$roles     = $_SESSION['roles'] ?? 'Employee';
$roleArray = explode(',', $roles);
$role      = trim($roleArray[0]);

// For Manager, get department ID
$userDeptId = null;
if($role === 'Manager'){
    $stmtDept = $mainConn->prepare("SELECT department_id FROM hr3_employeedbhr3.employees WHERE user_id=? LIMIT 1");
    $stmtDept->bind_param("s", $userId);
    $stmtDept->execute();
    $resDept = $stmtDept->get_result();
    if($rowDept = $resDept->fetch_assoc()){
        $userDeptId = $rowDept['department_id'];
    }
    $stmtDept->close();
}

date_default_timezone_set('Asia/Manila');

// Fetch employees for autocomplete
$employeeList = [];
if($role == 'Admin'){
    $empRes = $mainConn->query("SELECT user_id, CONCAT(first_name,' ',last_name) as full_name FROM hr3_employeedbhr3.employees ORDER BY first_name");
} elseif($role == 'Manager' && $userDeptId){
    $stmt = $mainConn->prepare("SELECT user_id, CONCAT(first_name,' ',last_name) as full_name FROM hr3_employeedbhr3.employees WHERE department_id=? ORDER BY first_name");
    $stmt->bind_param("s", $userDeptId);
    $stmt->execute();
    $empRes = $stmt->get_result();
}

if(isset($empRes)){
    while($emp = $empRes->fetch_assoc()){
        $employeeList[] = $emp;
    }
}

// Handle search filters
$selectedUserId = $_GET['employee_id'] ?? '';
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
$where = [];

if($role == 'Manager' && $userDeptId){
    $where[] = "e.department_id='".$mainConn->real_escape_string($userDeptId)."'";
}

if($selectedUserId){
    $where[] = "t.user_id='".$mainConn->real_escape_string($selectedUserId)."'";
}

if($startDate && $endDate){
    $where[] = "t.period_start BETWEEN '".$mainConn->real_escape_string($startDate)."' AND '".$mainConn->real_escape_string($endDate)."'";
} elseif($startDate){
    $where[] = "t.period_start >= '".$mainConn->real_escape_string($startDate)."'";
} elseif($endDate){
    $where[] = "t.period_start <= '".$mainConn->real_escape_string($endDate)."'";
}

$whereSQL = '';
if(!empty($where)) $whereSQL = 'WHERE '.implode(' AND ', $where);

// Fetch timesheet
$sql = "
SELECT t.*, CONCAT(e.first_name,' ',e.last_name) AS employee_name
FROM hr3_maindbhr3.timesheet t
INNER JOIN hr3_employeedbhr3.employees e ON t.user_id = e.user_id
$whereSQL
ORDER BY t.period_start DESC
";
$res = $mainConn->query($sql);

// Calculate total hours
$totalHours = 0;
$rows = [];
if($res && $res->num_rows>0){
    while($row=$res->fetch_assoc()){
        $totalHours += floatval($row['total_hours']);
        $rows[] = $row;
    }
}

// Generate PDF HTML
function generateReportHTML($rows, $employeeName, $startDate, $endDate, $totalHours) {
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

    if($rows){
        foreach($rows as $row){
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

if(isset($_GET['download_pdf']) && $selectedUserId){
    $employeeName = '';
    foreach($employeeList as $emp){
        if($emp['user_id'] == $selectedUserId){
            $employeeName = $emp['full_name'];
            break;
        }
    }

    $html = generateReportHTML($rows, $employeeName, $startDate, $endDate, $totalHours);

    $mpdf = new Mpdf([
        'format' => 'A4',
        'margin_left' => 15,
        'margin_right' => 15,
        'margin_top' => 20,
        'margin_bottom' => 20,
        'tempDir' => hr3_mpdf_temp_dir()
    ]);

    // GET PDF PASSWORD
    $reportName = "Timesheet Report";
    $password = '';
    $stmtPass = $mainConn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
    $stmtPass->bind_param("s", $reportName);
    $stmtPass->execute();
    $resultPass = $stmtPass->get_result();
    if($rowPass = $resultPass->fetch_assoc()){
        if($rowPass['is_protected']){
            $password = $rowPass['password'];
        }
    }
    $stmtPass->close();

    if(!empty($password)){
        $mpdf->SetProtection(['print', 'copy'], $password, $password);
    }

    $employeeFileName = preg_replace("/[^a-zA-Z0-9_-]/", "_", $employeeName);
    $filename = "Timesheet_Report_{$employeeFileName}_" . date("Y-m-d") . ".pdf";

    $mpdf->WriteHTML($html);
    $mpdf->Output($filename, 'I');
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timesheet Report | ATIÉRA</title>
    <?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
        body { font-family: 'Inter', sans-serif; }
        .gradient-bg { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
    </style>
</head>
<body class="bg-gray-50 h-screen overflow-hidden">

    <!-- FLEX LAYOUT: Sidebar + Main -->
    <div class="flex h-full">

        <!-- Sidebar -->
        <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-y-auto">

            <!-- Top Navigation Bar -->
            <div class="bg-white border-b sticky top-0 z-10">
                <div class="flex items-center justify-between px-6 py-3">
                    <!-- Left: Title with icon -->
                    <div class="flex items-center space-x-3">
                        <div class="p-2 bg-blue-100 rounded-lg">
                            <i data-lucide="clock" class="w-5 h-5 text-blue-600"></i>
                        </div>
                        <h1 class="text-xl font-semibold text-gray-800">Timesheet Report</h1>
                    </div>

                    <!-- Right: Profile -->
                    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
                </div>

                <!-- Navigation Tabs -->
                <?php include __DIR__ . '/timesheetnavbar.php'; ?>
            </div>

            <!-- Main Content Area -->
            <div class="flex-1 p-6">
                <div class="max-w-7xl mx-auto">
                    
                    <!-- Page Header -->
                    <div class="mb-6">
                        <h2 class="text-2xl font-bold text-gray-800">Generate Timesheet Report</h2>
                        <p class="text-gray-600 mt-1">View and export employee timesheet records</p>
                    </div>

                    <!-- Main Card -->
                    <div class="bg-white rounded-xl shadow-lg overflow-hidden">
                        
                        <!-- Search Form Card -->
                        <div class="p-6 border-b border-gray-200">
                            <form method="GET" class="space-y-4">
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                    <!-- Employee Field -->
                                    <div class="col-span-1">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            <i data-lucide="user" class="w-4 h-4 inline mr-1"></i>
                                            Employee
                                        </label>
                                        <input list="employees" 
                                               name="employee_id" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                               value="<?= htmlspecialchars($selectedUserId ?? '') ?>"
                                               placeholder="Select employee..." 
                                               required>
                                        <datalist id="employees">
                                            <?php foreach($employeeList as $emp): ?>
                                                <option value="<?= $emp['user_id'] ?>"><?= htmlspecialchars($emp['full_name']) ?></option>
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>

                                    <!-- Start Date -->
                                    <div class="col-span-1">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            <i data-lucide="calendar" class="w-4 h-4 inline mr-1"></i>
                                            Start Date
                                        </label>
                                        <input type="date" 
                                               name="start_date" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                               value="<?= htmlspecialchars($startDate) ?>">
                                    </div>

                                    <!-- End Date -->
                                    <div class="col-span-1">
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            <i data-lucide="calendar" class="w-4 h-4 inline mr-1"></i>
                                            End Date
                                        </label>
                                        <input type="date" 
                                               name="end_date" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                               value="<?= htmlspecialchars($endDate) ?>">
                                    </div>

                                    <!-- Search Button -->
                                    <div class="col-span-1 flex items-end">
                                        <button type="submit" 
                                                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium py-2 px-4 rounded-lg transition duration-150 ease-in-out flex items-center justify-center space-x-2">
                                            <i data-lucide="search" class="w-4 h-4"></i>
                                            <span>Search</span>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- Results Section -->
                        <?php if($selectedUserId): ?>
                            <div class="p-6">
                                <!-- Results Header -->
                                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-4">
                                    <div>
                                        <h3 class="text-lg font-semibold text-gray-800">Timesheet Records</h3>
                                        <?php if(!empty($rows)): ?>
                                            <p class="text-sm text-gray-600 mt-1">
                                                Found <?= count($rows) ?> record(s) for the selected period
                                            </p>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <!-- Download PDF Button -->
                                    <a href="?employee_id=<?= $selectedUserId ?>&start_date=<?= $startDate ?>&end_date=<?= $endDate ?>&download_pdf=1" 
                                       class="mt-2 sm:mt-0 inline-flex items-center px-4 py-2 bg-green-600 hover:bg-green-700 text-white font-medium rounded-lg transition duration-150 ease-in-out space-x-2"
                                       target="_blank">
                                        <i data-lucide="file-text" class="w-4 h-4"></i>
                                        <span>Download PDF</span>
                                    </a>
                                </div>

                                <!-- Table Container -->
                                <div class="overflow-x-auto border border-gray-200 rounded-lg">
                                    <table class="ui-table min-w-full divide-y divide-gray-200">
                                        <thead class="bg-gray-50">
                                            <tr>
                                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Period</th>
                                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total Hours</th>
                                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Overtime</th>
                                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Undertime</th>
                                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Break</th>
                                                <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white divide-y divide-gray-200">
                                            <?php if($rows): ?>
                                                <?php foreach($rows as $row): 
                                                    $hours = floor($row['total_hours']);
                                                    $minutes = round(($row['total_hours'] - $hours) * 60);
                                                    
                                                    // Status badge color
                                                    $statusColor = 'gray';
                                                    if($row['status'] === 'Approved') $statusColor = 'green';
                                                    elseif($row['status'] === 'Pending') $statusColor = 'yellow';
                                                    elseif($row['status'] === 'Rejected') $statusColor = 'red';
                                                ?>
                                                <tr class="hover:bg-gray-50 transition duration-150">
                                                    <td class="px-4 py-3 text-sm text-gray-900">
                                                        <?= htmlspecialchars($row['period_start']) ?> 
                                                        <span class="text-gray-400">→</span> 
                                                        <?= htmlspecialchars($row['period_end']) ?>
                                                    </td>
                                                    <td class="px-4 py-3 text-sm font-medium text-gray-900">
                                                        <?= $hours ?>h <?= $minutes ?>m
                                                    </td>
                                                    <td class="px-4 py-3 text-sm text-gray-600">
                                                        <?= number_format($row['overtime_hours'] ?? 0, 1) ?>h
                                                    </td>
                                                    <td class="px-4 py-3 text-sm text-gray-600">
                                                        <?= number_format($row['undertime_hours'] ?? 0, 1) ?>h
                                                    </td>
                                                    <td class="px-4 py-3 text-sm text-gray-600">
                                                        <?= number_format($row['break_hours'] ?? 0, 1) ?>h
                                                    </td>
                                                    <td class="px-4 py-3">
                                                        <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-<?= $statusColor ?>-100 text-<?= $statusColor ?>-800">
                                                            <?= htmlspecialchars($row['status']) ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="6" class="px-4 py-8 text-center text-gray-500">
                                                        <i data-lucide="inbox" class="w-12 h-12 mx-auto mb-3 text-gray-400"></i>
                                                        <p>No records found for the selected criteria</p>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Total Hours Summary -->
                                <?php if($rows): 
                                    $totalHoursInt = floor($totalHours);
                                    $totalMinutes = round(($totalHours - $totalHoursInt) * 60);
                                ?>
                                <div class="mt-4 p-4 bg-blue-50 rounded-lg flex justify-between items-center">
                                    <span class="text-sm font-medium text-gray-700">Total Hours Worked:</span>
                                    <span class="text-lg font-bold text-blue-700"><?= $totalHoursInt ?> hours <?= $totalMinutes ?> minutes</span>
                                </div>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <!-- Empty State -->
                            <div class="p-12 text-center">
                                <div class="inline-flex items-center justify-center w-16 h-16 bg-gray-100 rounded-full mb-4">
                                    <i data-lucide="file-text" class="w-8 h-8 text-gray-400"></i>
                                </div>
                                <h3 class="text-lg font-medium text-gray-900 mb-1">No Report Selected</h3>
                                <p class="text-gray-500 mb-4">Please select an employee and date range to generate the report</p>
                                <div class="text-sm text-gray-400">
                                    <p>You can filter by:</p>
                                    <ul class="mt-2 space-y-1">
                                        <li>• Individual employee</li>
                                        <li>• Date range</li>
                                        <li>• Department (if Manager)</li>
                                    </ul>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            lucide.createIcons();
        });
    </script>
</body>
</html>
