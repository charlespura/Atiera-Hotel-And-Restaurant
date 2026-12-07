<?php

/**
 * HR3 Shift schedule report (PDF), linked from ATIERAbot. schedule.view or schedule.manage: each person sees the
 * schedules in their scope (own, department or all); people who do not schedule see published weeks only
 * (app/Support/hr3/roster-sql.php). Export protection applies (app/Support/system/export.php).
 */
require_once __DIR__ . '/../../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster-sql.php';
hr_require_any('schedule.view', 'schedule.manage');
require_once APP_ROOT . '/vendor/autoload.php';

use Mpdf\Mpdf;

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
    JOIN employees e ON es.employee_id = e.employee_id
    JOIN shifts s ON es.shift_id = s.shift_id
    WHERE 1=1
";
// The wider of the two scopes; people who do not schedule see published weeks only.
$rank = static fn (string $permission): int => HR_SCOPE_RANK[hr_scope($permission) ?? ''] ?? 0;
$scopePermission = $rank('schedule.manage') >= $rank('schedule.view') ? 'schedule.manage' : 'schedule.view';
[$scopeSql, $params] = hr_scope_filter($scopePermission, 'e');
$sql .= ' AND ' . $scopeSql;
if (!hr_scope_at_least('schedule.manage', 'department')) {
    $sql .= ' AND ' . hr3_roster_published_sql('es');
}
if ($filter_date) {
    $sql .= " AND es.work_date = ?";
    $params[] = (string) $filter_date;
}
if ($filter_emp) {
    $sql .= " AND (e.first_name LIKE ? OR e.last_name LIKE ?)";
    array_push($params, "%$filter_emp%", "%$filter_emp%");
}
if ($filter_shift) {
    $sql .= " AND (s.shift_code LIKE ? OR s.name LIKE ?)";
    array_push($params, "%$filter_shift%", "%$filter_shift%");
}
if ($filter_status) {
    $sql .= " AND es.status LIKE ?";
    $params[] = "%$filter_status%";
}
if ($filter_notes) {
    $sql .= " AND es.notes LIKE ?";
    $params[] = "%$filter_notes%";
}

$sql .= " ORDER BY es.work_date DESC, e.first_name";
$rows = hr_all($sql, $params);
// Set timezone to Manila
date_default_timezone_set('Asia/Manila');

// Build HTML for PDF
$html = '<div style="text-align:center; margin-bottom:20px;">
    <img src="' . htmlspecialchars(APP_PUBLIC_ROOT . '/picture/logo2.png') . '" style="width:100px; margin-bottom:10px;">
    <h2 style="margin:0; font-size:18pt;">ATIÉRA Hotel and Restaurant</h2>
    <h3 style="margin:5px 0; font-size:14pt;">Employee Shift Schedule</h3>';

// Optional filtered date
if ($filter_date) {
    $html .= '<p>📅 Date: ' . htmlspecialchars($filter_date) . '</p>';
}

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

if ($rows) {
    foreach ($rows as $row) {
        $html .= '<tr>
<td>'.htmlspecialchars($row['work_date']).'</td>
<td>'.htmlspecialchars($row['first_name'].' '.$row['last_name']).'</td>
<td>'.htmlspecialchars($row['shift_code'].' - '.$row['shift_name']).'</td>
<td>'.htmlspecialchars(substr((string) $row['start_time'], 0, 5)).' - '.htmlspecialchars(substr((string) $row['end_time'], 0, 5)).'</td>
<td>'.htmlspecialchars($row['status']).'</td>
<td>'.htmlspecialchars($row['notes'] ?? 'No notes').'</td>
</tr>';
    }
} else {
    $html .= '<tr><td colspan="6" style="text-align:center;">No schedules found</td></tr>';
}

$html .= '</tbody></table>';

/* ---------------- GENERATE PDF ---------------- */
$mpdf = new Mpdf([
    'format' => 'A4',
    'margin_left' => 10,
    'margin_right' => 10,
    'margin_top' => 15,
    'margin_bottom' => 15,
    'tempDir' => app_mpdf_temp_dir()
]);

// One-time password, watermark and export register (Settings > Export protection).
require_once APP_ROOT . '/app/Support/system/export.php';
$hrExport = hr_export_begin('shift_report', 'pdf', 'Shift and schedule report');
hr_export_protect_mpdf($mpdf, $hrExport);
$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'shift_schedule_' . date('Ymd_His') . '.pdf', ['rows' => count($rows)]);
