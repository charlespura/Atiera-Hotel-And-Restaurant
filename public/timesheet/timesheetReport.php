<?php
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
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
$accessScope = hr_view_scope('timesheet.approve'); // from permissions: 'all', 'department' or 'own'

// For Manager, get department ID
$userDeptId = null;
if($accessScope === 'department'){
    $stmtDept = $mainConn->prepare("SELECT department_id FROM employees WHERE user_id=? LIMIT 1");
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
if($accessScope === 'all'){
    $empRes = $mainConn->query("SELECT user_id, CONCAT(first_name,' ',last_name) as full_name FROM employees ORDER BY first_name");
} elseif($accessScope === 'department' && $userDeptId){
    $stmt = $mainConn->prepare("SELECT user_id, CONCAT(first_name,' ',last_name) as full_name FROM employees WHERE department_id=? ORDER BY first_name");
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

if($accessScope === 'department' && $userDeptId){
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
FROM timesheet t
INNER JOIN employees e ON t.user_id = e.user_id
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

    // One-time password, watermark and export register (Settings > Export protection).
    require_once HR3_ROOT . '/app/Support/export.php';
    $hrExport = hr_export_begin('timesheet_report', 'pdf', 'Timesheet report');
    hr_export_protect_mpdf($mpdf, $hrExport);

    $employeeFileName = preg_replace("/[^a-zA-Z0-9_-]/", "_", $employeeName);
    $filename = "Timesheet_Report_{$employeeFileName}_" . date("Y-m-d") . ".pdf";

    $mpdf->WriteHTML($html);
    hr_export_finish_mpdf($mpdf, $hrExport, $filename, ['rows' => count($rows), 'filters' => ['Employee' => $employeeName, 'From' => $startDate, 'To' => $endDate]]);
}
?>
<?php
// Screen helpers
$selectedName = '';
foreach ($employeeList as $emp) {
    if ($emp['user_id'] === $selectedUserId) { $selectedName = $emp['full_name']; break; }
}
if ($selectedName === '' && $rows) {
    $selectedName = (string) ($rows[0]['employee_name'] ?? '');
}
$sumOt = $sumUt = $sumBreak = 0;
$approvedCount = $pendingCount = 0;
foreach ($rows as $r) {
    $sumOt += floatval($r['overtime_hours'] ?? 0);
    $sumUt += floatval($r['undertime_hours'] ?? 0);
    $sumBreak += floatval($r['break_hours'] ?? 0);
    if ($r['status'] === 'Approved') $approvedCount++;
    if ($r['status'] === 'Pending') $pendingCount++;
}
$fmtHours = static function ($value) {
    $value = floatval($value);
    $h = floor($value);
    $m = round(($value - $h) * 60);
    return $h . 'h ' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . 'm';
};
$statusBadge = static fn ($status) => $status === 'Approved' ? 'bg-green-100 text-green-700'
    : ($status === 'Rejected' ? 'bg-red-100 text-red-700' : 'bg-yellow-100 text-yellow-700');
$thClass = 'px-4 py-2 text-left text-xs sm:text-sm font-medium text-gray-500 uppercase tracking-wider';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Timesheet Report | ATIÉRA</title>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<style>
.ts-field { display: flex; flex-direction: column; gap: 4px; }
.ts-field label { font-size: .75rem; font-weight: 500; color: #6b7280; text-transform: uppercase; letter-spacing: .04em; }
#reportTable .ts-num { white-space: nowrap; font-variant-numeric: tabular-nums; }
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

<div class="flex h-full">
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-4">

            <!-- Header -->
            <div class="flex items-center justify-between border-b">
                <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Timesheet | Report</h2>
                <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
            </div>

            <?php include __DIR__ . '/timesheetnavbar.php'; ?>

            <!-- Page Body -->
            <div class="bg-white shadow-md rounded-2xl p-6 md:p-10 w-full mx-auto mt-10 mb-10">

                <div class="mb-6">
                    <h2 class="text-2xl font-semibold">Timesheet Report</h2>
                    <p class="text-sm text-gray-500 mt-1">Pick an employee and a date range to see their timesheets.</p>
                </div>

                <!-- Filters -->
                <form method="GET" class="bg-gray-50 border border-gray-200 rounded-xl p-4 mb-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                    <div class="ts-field lg:col-span-2">
                        <label for="reportEmployee">Employee</label>
                        <select id="reportEmployee" name="employee_id" class="w-full p-2 border rounded bg-white" required>
                            <option value="">Select employee...</option>
                            <?php foreach ($employeeList as $emp): if (empty($emp['user_id'])) continue; // no login account, so no timesheets ?>
                                <option value="<?= htmlspecialchars($emp['user_id']) ?>" <?= $selectedUserId === $emp['user_id'] ? 'selected' : '' ?>><?= htmlspecialchars($emp['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="ts-field">
                        <label for="reportStart">From</label>
                        <input type="date" id="reportStart" name="start_date" class="w-full p-2 border rounded bg-white" value="<?= htmlspecialchars($startDate) ?>">
                    </div>
                    <div class="ts-field">
                        <label for="reportEnd">To</label>
                        <input type="date" id="reportEnd" name="end_date" class="w-full p-2 border rounded bg-white" value="<?= htmlspecialchars($endDate) ?>">
                    </div>
                    <div>
                        <button type="submit" class="ui-button ui-button-primary w-full inline-flex items-center justify-center gap-2 px-4 py-2 bg-blue-500 text-white rounded hover:bg-blue-600">
                            <i data-lucide="search" aria-hidden="true"></i> Show report
                        </button>
                    </div>
                </form>

                <?php if ($selectedUserId): ?>

                <!-- Summary -->
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 mb-6">
                    <?php foreach ([
                        ['Records', count($rows), 'file-text', 'text-blue-600 bg-blue-50'],
                        ['Total hours', $fmtHours($totalHours), 'clock', 'text-green-600 bg-green-50'],
                        ['Overtime', number_format($sumOt, 1) . 'h', 'trending-up', 'text-purple-600 bg-purple-50'],
                        ['Undertime', number_format($sumUt, 1) . 'h', 'trending-down', 'text-red-600 bg-red-50'],
                        ['Approved', $approvedCount . ' / ' . count($rows), 'check-circle', 'text-indigo-600 bg-indigo-50'],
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

                <div class="mb-4">
                    <h3 class="text-lg font-semibold text-gray-800"><?= htmlspecialchars($selectedName ?: 'Timesheet records') ?></h3>
                    <p class="text-sm text-gray-500">
                        <?php if ($startDate || $endDate): ?>
                            <?= $startDate ? htmlspecialchars(date('M d, Y', strtotime($startDate))) : 'Start' ?> – <?= $endDate ? htmlspecialchars(date('M d, Y', strtotime($endDate))) : 'today' ?>
                        <?php else: ?>
                            All dates
                        <?php endif; ?>
                    </p>
                </div>

                <!-- Responsive Wrapper -->
                <div class="overflow-x-auto w-full">
                    <table id="reportTable" class="ui-table min-w-full w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="<?= $thClass ?>">Period</th>
                                <th class="<?= $thClass ?>">Total Hours</th>
                                <th class="<?= $thClass ?>">Overtime</th>
                                <th class="<?= $thClass ?>">Undertime</th>
                                <th class="<?= $thClass ?>">Break</th>
                                <th class="<?= $thClass ?>">Status</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                        <?php foreach ($rows as $row):
                            $ot = floatval($row['overtime_hours'] ?? 0);
                            $ut = floatval($row['undertime_hours'] ?? 0);
                        ?>
                            <tr class="text-xs sm:text-sm">
                                <td class="px-4 py-3 whitespace-nowrap" data-order="<?= htmlspecialchars($row['period_start']) ?>">
                                    <?= htmlspecialchars(date('M d, Y', strtotime($row['period_start']))) ?>
                                    <?php if ($row['period_end'] && $row['period_end'] !== $row['period_start']): ?>
                                        <span class="text-gray-400 px-1">→</span><?= htmlspecialchars(date('M d, Y', strtotime($row['period_end']))) ?>
                                    <?php endif; ?>
                                </td>
                                <td class="ts-num px-4 py-3 font-medium text-gray-800" data-order="<?= floatval($row['total_hours']) ?>"><?= $fmtHours($row['total_hours']) ?></td>
                                <td class="ts-num px-4 py-3 <?= $ot > 0 ? 'text-green-600 font-medium' : 'text-gray-400' ?>" data-order="<?= $ot ?>"><?= number_format($ot, 2) ?> h</td>
                                <td class="ts-num px-4 py-3 <?= $ut > 0 ? 'text-red-600 font-medium' : 'text-gray-400' ?>" data-order="<?= $ut ?>"><?= number_format($ut, 2) ?> h</td>
                                <td class="ts-num px-4 py-3 text-gray-600"><?= number_format(floatval($row['break_hours'] ?? 0), 2) ?> h</td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-block px-2 py-1 rounded-full text-xs font-medium <?= $statusBadge($row['status']) ?>"><?= htmlspecialchars($row['status']) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($rows): ?>
                <div class="mt-6 flex justify-end">
                    <div class="border border-gray-200 rounded-xl px-5 py-3 text-sm">
                        <span class="text-gray-500">Total hours worked:</span>
                        <span class="font-semibold text-gray-800 ml-1"><?= $fmtHours($totalHours) ?></span>
                    </div>
                </div>
                <?php endif; ?>

                <?php else: ?>
                <!-- Nothing picked yet -->
                <div class="border border-dashed border-gray-300 rounded-xl p-12 text-center">
                    <span class="inline-flex items-center justify-center w-14 h-14 bg-gray-100 rounded-full mb-4">
                        <i data-lucide="file-text" class="w-7 h-7 text-gray-400" aria-hidden="true"></i>
                    </span>
                    <h3 class="text-lg font-medium text-gray-800 mb-1">No employee selected</h3>
                    <p class="text-sm text-gray-500">Choose an employee and a date range above, then select Show report.</p>
                </div>
                <?php endif; ?>

            </div>
        </main>
    </div>
</div>

<script>
$(function () {
    if (!document.getElementById('reportTable')) return;
    $('#reportTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        order: [[0, 'desc']],
        scrollX: true,
        autoWidth: false,
        language: {
            search: 'Search records:',
            searchPlaceholder: 'Search timesheets...',
            lengthMenu: 'Show _MENU_ entries',
            info: 'Showing _START_ to _END_ of _TOTAL_ timesheets',
            infoEmpty: 'No timesheets to display',
            emptyTable: 'No timesheets found for this employee and dates.',
            zeroRecords: 'No matching timesheets found.',
            paginate: { previous: 'Prev', next: 'Next' }
        }
    });
});
</script>
</body>
</html>
