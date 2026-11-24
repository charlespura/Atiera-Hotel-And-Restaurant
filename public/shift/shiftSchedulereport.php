<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

use Mpdf\Mpdf;
require_once __DIR__ . '/../../vendor/autoload.php';

include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// Capture filters
$filter_date    = $_GET['filter_date']    ?? '';
$filter_emp     = $_GET['filter_emp']     ?? '';
$filter_shift   = $_GET['filter_shift']   ?? '';
$filter_status  = $_GET['filter_status']  ?? '';
$filter_notes   = $_GET['filter_notes']   ?? '';

// Fetch filtered schedules
$sql = "
    SELECT es.schedule_id, es.work_date, es.status, es.notes,
           e.first_name, e.last_name,
           s.shift_code, s.name AS shift_name, s.start_time, s.end_time
    FROM employee_schedules es
    JOIN hr3_employeedbhr3.employees e ON es.employee_id = e.employee_id
    JOIN shifts s ON es.shift_id = s.shift_id
    WHERE 1=1
";
if ($filter_date)   $sql .= " AND es.work_date = '" . $shiftConn->real_escape_string($filter_date) . "'";
if ($filter_emp)    $sql .= " AND (e.first_name LIKE '%" . $shiftConn->real_escape_string($filter_emp) . "%' 
                              OR e.last_name LIKE '%" . $shiftConn->real_escape_string($filter_emp) . "%')";
if ($filter_shift)  $sql .= " AND (s.shift_code LIKE '%" . $shiftConn->real_escape_string($filter_shift) . "%' 
                              OR s.name LIKE '%" . $shiftConn->real_escape_string($filter_shift) . "%')";
if ($filter_status) $sql .= " AND es.status LIKE '%" . $shiftConn->real_escape_string($filter_status) . "%'";
if ($filter_notes)  $sql .= " AND es.notes LIKE '%" . $shiftConn->real_escape_string($filter_notes) . "%'";

$sql .= " ORDER BY es.work_date DESC, e.first_name";
$result = $shiftConn->query($sql);
// Set timezone to Manila
date_default_timezone_set('Asia/Manila');

// Build HTML for PDF
$html = '<div style="text-align:center; margin-bottom:20px;">
    <img src="../picture/logo2.png" style="width:100px; margin-bottom:10px;">
    <h2 style="margin:0; font-size:18pt;">ATIÉRA Hotel and Restaurant</h2>
    <h3 style="margin:5px 0; font-size:14pt;">Employee Shift Schedule</h3>';

// Optional filtered date
if($filter_date) $html .= '<p>📅 Date: ' . htmlspecialchars($filter_date) . '</p>';

// Add current generation date in Manila timezone
$html .= '<p>🖨️ Generated on: ' . date("Y-m-d H:i") . '</p>';

$html .= '</div>';

$html .= '<table border="1" cellpadding="5" cellspacing="0" width="100%" style="border-collapse:collapse;">
<thead style="background-color:#f2f2f2;">
<tr>
<th>Date</th>
<th>Employee</th>
<th>Shift</th>
<th>Time</th>
<th>Status</th>
<th>Notes</th>
</tr>
</thead>
<tbody>';

if($result && $result->num_rows > 0){
    while($row = $result->fetch_assoc()){
        $html .= '<tr>
<td>'.htmlspecialchars($row['work_date']).'</td>
<td>'.htmlspecialchars($row['first_name'].' '.$row['last_name']).'</td>
<td>'.htmlspecialchars($row['shift_code'].' - '.$row['shift_name']).'</td>
<td>'.substr($row['start_time'],0,5).' - '.substr($row['end_time'],0,5).'</td>
<td>'.htmlspecialchars($row['status']).'</td>
<td>'.htmlspecialchars($row['notes'] ?? 'No notes').'</td>
</tr>';
    }
} else {
    $html .= '<tr><td colspan="6" style="text-align:center;">No schedules found</td></tr>';
}

$html .= '</tbody></table>';

/* ---------------- GET PDF PASSWORD ---------------- */
$reportName = "Shift and Schedule"; // Report name
$password = '';
$stmtPass = $shiftConn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
$stmtPass->bind_param("s", $reportName);
$stmtPass->execute();
$resultPass = $stmtPass->get_result();
if ($rowPass = $resultPass->fetch_assoc()) {
    if ($rowPass['is_protected']) {
        $password = $rowPass['password'];
    }
}
$stmtPass->close();

/* ---------------- GENERATE PDF ---------------- */
$mpdf = new Mpdf([
    'format' => 'A4',
    'margin_left' => 10,
    'margin_right' => 10,
    'margin_top' => 15,
    'margin_bottom' => 15,
    'tempDir' => hr3_mpdf_temp_dir()
]);

// Apply password protection if available
if (!empty($password)) {
    $mpdf->SetProtection(['print', 'copy'], $password, $password);
}

$mpdf->WriteHTML($html);

// Optional: filename
$filename = 'shift_schedule_' . date('Ymd_His') . '.pdf';
$mpdf->Output($filename, 'I'); // open new tab download _blank
exit;
?>
