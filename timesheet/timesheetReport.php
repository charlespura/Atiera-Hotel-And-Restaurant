<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();
// DB connections
include __DIR__ . '/../dbconnection/mainDb.php';
$mainConn = $conn;
use Mpdf\Mpdf;
require_once __DIR__ . '/../vendor/autoload.php';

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

// Populate Employee MasterList based on role
$employeeList = [];
if($role === 'Admin'){
    $empRes = $mainConn->query("SELECT user_id, CONCAT(first_name,' ',last_name) as full_name FROM hr3_employeedbhr3.employees ORDER BY first_name");
} elseif($role === 'Manager' && $userDeptId){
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

while($emp = $empRes->fetch_assoc()){
    $employeeList[] = $emp;
}

// Handle search filters
$selectedUserId = $_GET['employee_id'] ?? '';
$startDate = $_GET['start_date'] ?? '';
$endDate = $_GET['end_date'] ?? '';
$where = [];

if($role == 'Manager' && $userDeptId){
    $where[] = "e.department_id='".$mainConn->real_escape_string($userDeptId)."'";
}

// Optional: filter by selected employee
$selectedUserId = $_GET['employee_id'] ?? '';
if($selectedUserId){
    $where[] = "t.user_id='".$mainConn->real_escape_string($selectedUserId)."'";
}

// Date range filter
$startDate = $_GET['start_date'] ?? '';
$endDate   = $_GET['end_date'] ?? '';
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
if($res && $res->num_rows>0){
    while($row=$res->fetch_assoc()){
        $totalHours += floatval($row['total_hours']);
        $rows[] = $row;
    }
} else {
    $rows = [];
}

// Generate PDF HTML
function generateReportHTML($rows, $employeeName, $startDate, $endDate, $totalHours) {
    $html = '<div style="text-align:center; margin-bottom:20px;">
    <img src="../picture/logo2.png" style="width:100px; height:auto; margin-bottom:10px;">
    <div style="font-size:18px; font-weight:bold;">ATIÉRA Hotel and Restaurant</div>
    </div>';

    $html .= '<h2 style="text-align:center; margin-bottom:15px;">Timesheet Report</h2>';
    $html .= '<p><strong>Employee:</strong> '.htmlspecialchars($employeeName).' &nbsp; | &nbsp; <strong>Period:</strong> '.htmlspecialchars($startDate).' → '.htmlspecialchars($endDate).'</p>';

    $html .= '<table border="1" cellpadding="5" cellspacing="0" width="100%">
    <thead>
    <tr style="background-color:#f2f2f2;">
        <th>Period</th><th>Total Hours</th><th>Overtime</th><th>Undertime</th><th>Break</th><th>Status</th>
    </tr>
    </thead>
    <tbody>';

    if($rows){
        foreach($rows as $row){
            $hours = floor($row['total_hours']);
            $minutes = round(($row['total_hours'] - $hours)*60);
            $html .= '<tr>
<td>'.htmlspecialchars($row['period_start']).' → '.htmlspecialchars($row['period_end']).'</td>
<td>'.$hours.' hrs '.$minutes.' mins</td>
<td>'.($row['overtime_hours'] ?? 0).' hrs</td>
<td>'.($row['undertime_hours'] ?? 0).' hrs</td>
<td>'.($row['break_hours'] ?? 0).' hrs</td>
<td>'.htmlspecialchars($row['status']).'</td>
</tr>';
        }
    } else {
        $html .= '<tr><td colspan="6" style="text-align:center;">No records found</td></tr>';
    }

    $html .= '</tbody></table>';
    $html .= '<p style="text-align:right; font-weight:bold; margin-top:10px;">Total Hours Worked: '.$totalHours.' hrs</p>';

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
        'format'=>'A4',
        'margin_left'=>10,
        'margin_right'=>10,
        'margin_top'=>15,
        'margin_bottom'=>15,
        'tempDir'=>__DIR__.'/../tmp'
    ]);

    // --- GET PDF PASSWORD ---
    $reportName = "Timesheet Report";
    $password = '';
    $stmtPass = $mainConn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
    $stmtPass->bind_param("s", $reportName);
    $stmtPass->execute();
    $resultPass = $stmtPass->get_result();
    if($rowPass = $resultPass->fetch_assoc()){
        if($rowPass['is_protected']){
            $password = $rowPass['password']; // user & owner password same
        }
    }
    $stmtPass->close();

    // Apply password if set (user & owner)
    if(!empty($password)){
        $mpdf->SetProtection(['print','copy'], $password, $password);
    }

    // Sanitize employee name for filename
    $employeeFileName = preg_replace("/[^a-zA-Z0-9_-]/", "_", $employeeName);
    $filename = "Timesheet_Report_{$employeeFileName}_" . date("Y-m-d") . ".pdf";

    $mpdf->WriteHTML($html);
    $mpdf->Output($filename, 'I'); // will prompt password if protected
    exit;
}

?>



<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Timesheet | Report</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Timesheet | Report</h2>

  <?php include '../profile.php'; ?>


        </div>

        
<?php 
include 'timesheetnavbar.php'; ?>


        <!-- Page Body -->
        <p class="text-gray-600"></p>
      </main>
     

      <div class="bg-white shadow-md rounded-2xl p-4 sm:p-10 w-full mx-auto mt-10 mb-10">

    <h1 class="text-2xl font-bold mb-4">Timesheet Report</h1>

    <!-- Search Form -->
    <form method="GET" class="mb-4 flex flex-wrap gap-2 sm:flex-nowrap">
        <div class="flex-1 min-w-[120px]">
            <label class="block text-sm mb-1">Employee:</label>
           <!-- Employee Search -->
<input list="employees" name="employee_id" class="border px-2 py-1 rounded w-full" required
       value="<?= htmlspecialchars($selectedUserId ?? '') ?>">
<datalist id="employees">
    <?php foreach($employeeList as $emp): ?>
        <option value="<?= $emp['user_id'] ?>"><?= htmlspecialchars($emp['full_name']) ?></option>
    <?php endforeach; ?>
</datalist>

        </div>
        <div class="flex-1 min-w-[120px]">
            <label class="block text-sm mb-1">Start Date:</label>
            <input type="date" name="start_date" class="border px-2 py-1 rounded w-full" value="<?= htmlspecialchars($startDate) ?>">
        </div>
        <div class="flex-1 min-w-[120px]">
            <label class="block text-sm mb-1">End Date:</label>
            <input type="date" name="end_date" class="border px-2 py-1 rounded w-full" value="<?= htmlspecialchars($endDate) ?>">
        </div>
        <div class="flex flex-col justify-end">
            <button type="submit" class="bg-blue-500 text-white px-3 py-1 rounded mt-2 sm:mt-0">Search</button>
        </div>
    </form>

    <?php if($selectedUserId): ?>
        <h2 class="text-xl font-semibold mb-2">Timesheet Records</h2>
        <div class="overflow-x-auto">
            <table class="w-full border border-gray-300 text-left table-auto text-sm min-w-[600px]">
                <thead class="bg-gray-100">
                    <tr>
                        <th class="px-2 py-1">Period</th>
                        <th class="px-2 py-1">Total Hours</th>
                        <th class="px-2 py-1">Overtime</th>
                        <th class="px-2 py-1">Undertime</th>
                        <th class="px-2 py-1">Break</th>
                        <th class="px-2 py-1">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($rows): ?>
                        <?php foreach($rows as $row): 
                            $hours = floor($row['total_hours']);
                            $minutes = round(($row['total_hours'] - $hours)*60);
                        ?>
                        <tr class="border-t">
                            <td class="px-2 py-1"><?= htmlspecialchars($row['period_start']) ?> → <?= htmlspecialchars($row['period_end']) ?></td>
                            <td class="px-2 py-1"><?= $hours ?> hrs <?= $minutes ?> mins</td>
                            <td class="px-2 py-1"><?= $row['overtime_hours'] ?? 0 ?> hrs</td>
                            <td class="px-2 py-1"><?= $row['undertime_hours'] ?? 0 ?> hrs</td>
                            <td class="px-2 py-1"><?= $row['break_hours'] ?? 0 ?> hrs</td>
                            <td class="px-2 py-1"><?= htmlspecialchars($row['status']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="px-2 py-4 text-center">No records found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php
        $totalHoursInt = floor($totalHours); // whole hours
        $totalMinutes = round(($totalHours - $totalHoursInt) * 60); // remaining minutes
        ?>
        <p class="mt-2 font-bold">Total Hours Worked: <?= $totalHoursInt ?> hrs <?= $totalMinutes ?> mins</p>

        <a href="?employee_id=<?= $selectedUserId ?>&start_date=<?= $startDate ?>&end_date=<?= $endDate ?>&download_pdf=1" 
           class="mt-3 inline-block bg-green-500 text-white px-4 py-2 rounded" target="_blank">Download PDF</a>
    <?php endif; ?>
</div>
    </div>
  </div>

</body>
</html>
