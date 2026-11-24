<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';

use Mpdf\Mpdf;

require_once __DIR__ . '/../../vendor/autoload.php';
include __DIR__ . '/../../config/database/main.php';

$where = [];
$params = [];
$types = "";

/* ---------------- FILTERS ---------------- */
if (!empty($_POST['employee_id'])) {
    $where[] = "(a.employee_id LIKE ? OR CONCAT(e.first_name,' ',e.last_name) LIKE ?)";
    $params[] = "%".$_POST['employee_id']."%";
    $params[] = "%".$_POST['employee_id']."%";
    $types .= "ss";
}

if (!empty($_POST['date_from'])) {
    $where[] = "a.work_date >= ?";
    $params[] = $_POST['date_from'];
    $types .= "s";
}

if (!empty($_POST['date_to'])) {
    $where[] = "a.work_date <= ?";
    $params[] = $_POST['date_to'];
    $types .= "s";
}

/* ---------------- QUERY ---------------- */
$sql = "
SELECT 
    a.*,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title
FROM attendance_anomalies a
LEFT JOIN hr3_employeedbhr3.employees e 
    ON a.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d 
    ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p 
    ON e.position_id = p.position_id
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.work_date DESC";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* ---------------- HTML ---------------- */
date_default_timezone_set('Asia/Manila'); // Manila timezone

$html = '
<h2 style="text-align:center;">Attendance Anomalies Report</h2>
<p>Generated on: '.date("Y-m-d H:i").'</p>

<table border="1" width="100%" cellpadding="6" style="border-collapse:collapse;">
<tr style="background:#f0f0f0;">
<th>Employee</th>
<th>Work Date</th>
<th>Anomalies</th>
<th>Explanation</th>
</tr>';

while ($row = $result->fetch_assoc()) {
    $anoms = implode(", ", json_decode($row['anomalies'], true));
    
    $employee_info = htmlspecialchars($row['employee_name'] ?? 'Unknown') . '<br>'
                   . htmlspecialchars($row['position_title'] ?? '—') . ' • '
                   . htmlspecialchars($row['department_name'] ?? '—') . '<br>'
                   . '<small>ID: ' . htmlspecialchars($row['employee_id']) . '</small>';

    $html .= "
    <tr>
        <td>{$employee_info}</td>
        <td>".htmlspecialchars($row['work_date'])."</td>
        <td>{$anoms}</td>
        <td>".htmlspecialchars($row['explanation'])."</td>
    </tr>";
}

$html .= "</table>";

/* ---------------- GET PDF PASSWORD ---------------- */
$reportName = "Time And attendance Report"; // Match your `report_passwords.report_name`
$password = '';
$stmtPass = $conn->prepare("SELECT password, is_protected FROM report_passwords WHERE report_name = ? LIMIT 1");
$stmtPass->bind_param("s", $reportName);
$stmtPass->execute();
$resultPass = $stmtPass->get_result();
if ($rowPass = $resultPass->fetch_assoc()) {
    if ($rowPass['is_protected']) {
        $password = $rowPass['password']; // Use password from DB
    }
}
$stmtPass->close();

/* ---------------- MPDF ---------------- */
$mpdfConfig = [
    'tempDir' => hr3_mpdf_temp_dir(),
    'margin_top' => 15
];

$mpdf = new Mpdf($mpdfConfig);

// Apply password if set
if (!empty($password)) {
    $mpdf->SetProtection(['print', 'copy'], $password, $password); // user & owner password same
}

$mpdf->WriteHTML($html);
$mpdf->Output("Attendance_Anomalies_Report.pdf", "I"); 
exit;
?>