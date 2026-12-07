<?php

/**
 * HR3 Shift report as a PDF (the Download PDF button of hr3/shift/pdfreport.php). Same rules as that page: schedule.manage,
 * department scope only for its own department (app/Support/hr3/roster.php). Export protection applies
 * (app/Support/system/export.php).
 */
require_once __DIR__ . '/../../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once APP_ROOT . '/app/Support/system/hr.php';
require_once APP_ROOT . '/app/Support/hr3/roster.php';
if (!hr_scope_at_least('schedule.manage', 'department')) {
    hr_forbidden();
}
require_once APP_ROOT . '/vendor/autoload.php'; // mPDF from the project's Composer install (lib/shift/vendor was a second copy)

$department = hr3_shift_report_department((string) ($_POST['department'] ?? ''));
$position = (string) ($_POST['role'] ?? '');
$weekStart = (string) ($_POST['week_start'] ?? '');
$monday = hr3_week_start(preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekStart) ? $weekStart : 'today');
$report = hr3_shift_report($department, $position, $monday);
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

$html = '<div style="text-align:center; margin-bottom:20px;">'
    . '<img src="' . $e(APP_PUBLIC_ROOT . '/picture/logo.png') . '" width="120"><br>'
    . '<h2>ATIÉRA Hotel and Restaurant</h2><h3>Shift Report</h3>'
    . '<p>Department: ' . $e($report['department']) . '</p>'
    . '<p>Position: ' . $e($report['position']) . '</p>'
    . '<p>Week: ' . $e(date('m/d/Y', strtotime($report['days'][0]))) . ' – ' . $e(date('m/d/Y', strtotime($report['days'][6]))) . '</p>'
    . '</div>';
$html .= '<table border="1" cellpadding="6" cellspacing="0" width="100%" style="border-collapse: collapse;"><thead><tr style="background-color:#f2f2f2;">'
    . '<th style="padding:8px;">Employee</th>';
foreach ($report['days'] as $day) {
    $html .= '<th style="padding:8px; text-align:center;">' . date('D', strtotime($day)) . '<br>' . date('m/d', strtotime($day)) . '</th>';
}
$html .= '</tr></thead><tbody>';
foreach ($report['rows'] as $row) {
    $html .= '<tr><td style="padding:6px;">' . $e($row['name']) . '</td>';
    foreach ($row['cells'] as [$label, $note]) {
        $html .= '<td style="padding:6px; text-align:center;">' . $e($label)
            . ($note !== '' ? '<br><small>Note: ' . $e($note) . '</small>' : '') . '</td>';
    }
    $html .= '</tr>';
}
if (!$report['rows']) {
    $html .= '<tr><td colspan="8" style="text-align:center; padding:8px;">No employees found for this position.</td></tr>';
}
$html .= '</tbody></table>';

$mpdf = new \Mpdf\Mpdf(['tempDir' => app_mpdf_temp_dir(), 'format' => 'A4', 'orientation' => 'P']);
// One-time password, watermark and export register (Settings > Export protection).
require_once APP_ROOT . '/app/Support/system/export.php';
$hrExport = hr_export_begin('shift_report', 'pdf', 'Shift report');
hr_export_protect_mpdf($mpdf, $hrExport);
$mpdf->WriteHTML($html);
hr_export_finish_mpdf($mpdf, $hrExport, 'ShiftReport_' . date('Ymd') . '.pdf');
