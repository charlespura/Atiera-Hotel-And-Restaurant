<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once dirname(__DIR__) . '/../bootstrap/paths.php';
require_once __DIR__ . '/../../lib/shift/vendor/autoload.php';
$mpdf = new \Mpdf\Mpdf([
    'tempDir'=>hr3_mpdf_temp_dir(),
    'format'=>'A4',
    'orientation'=>'P'
]);

include __DIR__ . '/../../config/database/connection.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/connection.php';
$shiftConn = $conn;

// Read POST data
$selected_department = (string) ($_POST['department'] ?? '');
$selected_role = (string) ($_POST['role'] ?? '');
$week_start_input = (string) ($_POST['week_start'] ?? date('Y-m-d', strtotime('monday this week')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week_start_input)) {
    $week_start_input = date('Y-m-d', strtotime('monday this week'));
}
// Values from the form never go into the SQL text (prepared below), and a department manager exports only their
// own department.
require_once __DIR__ . '/../../app/Support/hr.php';
if (hr_scope('schedule.manage') !== 'all' && hr_scope('schedule.view') !== 'all') {
    $selected_department = (string) ($_SESSION['department_id'] ?? '');
}

// Get employees
$employees = [];
if ($selected_role) {
    $employees = hr_q("SELECT employee_id, CONCAT(first_name,' ',last_name) AS fullname FROM employees
                        WHERE position_id = ? AND (? = '' OR department_id = ?) ORDER BY first_name",
        [$selected_role, $selected_department, $selected_department])->get_result();
}

// Get shifts
$shiftsArray = [];
$shiftsResult = $shiftConn->query("SELECT shift_id, shift_code, start_time, end_time FROM shifts ORDER BY start_time");
while($row = $shiftsResult->fetch_assoc()){
    $shiftsArray[$row['shift_id']] = $row;
}

// Week days
$days = [];
for($i = 0; $i < 7; $i++){
    $days[] = date('Y-m-d', strtotime("$week_start_input +$i days"));
}

// Get schedules and notes
$schedules = [];
$notes = [];
if ($selected_role) {
    $dayStart = $days[0];
    $dayEnd = end($days);
    $res = hr_q("SELECT employee_id, shift_id, work_date, notes FROM employee_schedules WHERE work_date BETWEEN ? AND ?", [$dayStart, $dayEnd])->get_result();
    while($row = $res->fetch_assoc()){
        $schedules[$row['employee_id']][$row['work_date']] = $row['shift_id'];
        $notes[$row['employee_id']][$row['work_date']] = $row['notes'];
    }
}
// Fetch department name
$department_name = '';
if ($selected_department) {
    $deptRes = hr_q("SELECT name FROM departments WHERE department_id = ? LIMIT 1", [$selected_department])->get_result();
    if ($deptRes && $deptRes->num_rows > 0) {
        $department_name = $deptRes->fetch_assoc()['name'];
    }
}

// Fetch role title
$role_name = '';
if ($selected_role) {
    $roleRes = hr_q("SELECT title FROM positions WHERE position_id = ? LIMIT 1", [$selected_role])->get_result();
    if ($roleRes && $roleRes->num_rows > 0) {
        $role_name = $roleRes->fetch_assoc()['title'];
    }
}

// Then use $department_name and $role_name in your PDF header:
$html = '<div style="text-align:center; margin-bottom:20px;">
    <img src="../picture/logo.png" width="120"><br>


    <h2>ATIÉRA Hotel and Restaurant</h2>
    <h3>Shift Report</h3>
    <p>Department: ' . htmlspecialchars($department_name) . '</p>
    <p>Position: ' . htmlspecialchars($role_name) . '</p>
    <p>Week Starting: ' . date('m/d/Y', strtotime($week_start_input)) . '</p>
</div>';


$html .= '<table border="1" cellpadding="6" cellspacing="0" width="100%" style="border-collapse: collapse;">
    <thead>
        <tr style="background-color:#f2f2f2;">
            <th style="padding:8px;">Employee</th>';

foreach ($days as $day) {
    $html .= '<th style="padding:8px; text-align:center;">' . date('D<br>m/d', strtotime($day)) . '</th>';
}
$html .= '</tr></thead><tbody>';

if ($employees->num_rows > 0) {
    while($emp = $employees->fetch_assoc()){
        $html .= '<tr>';
        $html .= '<td style="padding:6px;">' . htmlspecialchars($emp['fullname']) . '</td>';
        foreach ($days as $day) {
            $shift_id = $schedules[$emp['employee_id']][$day] ?? '';
            $note_text = $notes[$emp['employee_id']][$day] ?? '';
            if ($shift_id && isset($shiftsArray[$shift_id])) {
                $s = $shiftsArray[$shift_id];
                $html .= '<td style="padding:6px; text-align:center;">' . $s['shift_code'] . '<br>' . $s['start_time'] . '-' . $s['end_time'];
                if ($note_text) $html .= '<br><small>Note: ' . htmlspecialchars($note_text) . '</small>';
                $html .= '</td>';
            } else {
                $html .= '<td style="padding:6px; text-align:center;">Off';
                if ($note_text) $html .= '<br><small>Note: ' . htmlspecialchars($note_text) . '</small>';
                $html .= '</td>';
            }
        }
        $html .= '</tr>';
    }
} else {
    $html .= '<tr><td colspan="' . (count($days)+1) . '" style="text-align:center; padding:8px;">No employees found for this role.</td></tr>';
}

$html .= '</tbody></table>';

// One-time password, watermark and export register (Settings > Export protection).
require_once HR3_ROOT . '/app/Support/export.php';
$hrExport = hr_export_begin('shift_report', 'pdf', 'Shift report');
hr_export_protect_mpdf($mpdf, $hrExport);
$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'ShiftReport_' . date('Ymd') . '.pdf');
?>
