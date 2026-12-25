<?php

namespace App\Hr3\Timesheet;

use App\Support\Format;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * The timesheet report files (legacy app/Hr3/Timesheet/timesheet-export.php, moved unchanged): the PDF page on long
 * bond paper and the Excel workbook of the filtered timesheets. TimesheetExportService protects and registers them.
 */
final class TimesheetReportLayout
{
    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $filters
     */
    public static function html(array $rows, array $filters = [], string $role = '', string $userName = ''): string
    {
        $totalWorkedHours = 0;
        $totalOvertime = 0;
        $totalUndertime = 0;
        $totalBreakHours = 0;
        $pendingCount = 0;
        $approvedCount = 0;
        $rejectedCount = 0;

        // Calculate totals and counts
        if ($rows) {
            foreach ($rows as $row) {
                $totalWorkedHours += floatval($row['total_hours']);
                $totalOvertime += floatval($row['overtime_hours']);
                $totalUndertime += floatval($row['undertime_hours']);
                $totalBreakHours += floatval($row['break_hours']);

                switch ($row['status']) {
                    case 'Pending': $pendingCount++;
                        break;
                    case 'Approved': $approvedCount++;
                        break;
                    case 'Rejected': $rejectedCount++;
                        break;
                }
            }
        }

        // Format filter information
        $filterText = '';
        if (! empty($filters)) {
            $filterText .= '<div style="background-color:#f8f9fc; border-left:4px solid #4e73df; padding:10px 12px; margin-bottom:20px; font-size:9px;">';
            $filterText .= '<strong style="color:#4e73df; font-size:10px;">'.htmlspecialchars(__('📋 ACTIVE FILTERS:'), ENT_QUOTES, 'UTF-8').'</strong><br>';
            foreach ($filters as $key => $value) {
                if (! empty($value)) {
                    $filterText .= '<span style="display:inline-block; background:#e3e6f0; padding:2px 8px; margin:2px 4px 2px 0; border-radius:12px; font-size:8px;">';
                    $filterText .= ucfirst(str_replace('_', ' ', $key)).': '.htmlspecialchars($value);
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
                            <i>Generated by: '.htmlspecialchars($userName).'</i>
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
                <div class="company-sub">'.htmlspecialchars(__('Hotel and Restaurant • Since 2010'), ENT_QUOTES, 'UTF-8').'</div>
                <div class="report-title">'.htmlspecialchars(__('EMPLOYEE TIMESHEET REPORT'), ENT_QUOTES, 'UTF-8').'</div>
            </div>

            <div class="report-meta">
                <div class="meta-item">
                    <div class="meta-label">'.htmlspecialchars(__('📅 Period Covered'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="meta-value">'.(isset($_GET['start_date']) && ! empty($_GET['start_date']) ? date('M d, Y', strtotime($_GET['start_date'])) : 'ALL TIME').' — '.(isset($_GET['end_date']) && ! empty($_GET['end_date']) ? date('M d, Y', strtotime($_GET['end_date'])) : 'PRESENT').'</div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">'.htmlspecialchars(__('🕒 Date Generated'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="meta-value">'.date('M d, Y h:i A').'</div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">'.htmlspecialchars(__('👤 Prepared By'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="meta-value">'.htmlspecialchars($userName).'</div>
                </div>
                <div class="meta-item">
                    <div class="meta-label">'.htmlspecialchars(__('📋 Report ID'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="meta-value">TS-'.date('Ymd-His').'</div>
                </div>
            </div>

            '.$filterText.'

            <!-- Executive Summary Cards -->
            <div class="summary-box">
                <div class="summary-item">
                    <div class="summary-label">'.htmlspecialchars(__('Total Entries'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="summary-value">'.count($rows).'</div>
                    <div class="summary-sub">'.htmlspecialchars(__('Records'), ENT_QUOTES, 'UTF-8').'</div>
                </div>
                <div class="summary-item">
                    <div class="summary-label">'.htmlspecialchars(__('Total Hours'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="summary-value">'.number_format($totalWorkedHours, 1).'</div>
                    <div class="summary-sub">'.htmlspecialchars(__('Hours Worked'), ENT_QUOTES, 'UTF-8').'</div>
                </div>
                <div class="summary-item">
                    <div class="summary-label">'.htmlspecialchars(__('Daily Avg'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="summary-value">'.number_format($totalWorkedHours / max(1, count($rows)), 1).'</div>
                    <div class="summary-sub">'.htmlspecialchars(__('Hrs/Entry'), ENT_QUOTES, 'UTF-8').'</div>
                </div>
                <div class="summary-item">
                    <div class="summary-label">'.htmlspecialchars(__('Overtime'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="summary-value">'.number_format($totalOvertime, 1).'</div>
                    <div class="summary-sub">'.htmlspecialchars(__('Total Hrs'), ENT_QUOTES, 'UTF-8').'</div>
                </div>
            </div>

            <!-- Status Distribution -->
            <div class="stats-grid">
                <div class="stat-card green">
                    <div class="stat-title">'.htmlspecialchars(__('✓ APPROVED'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="stat-number">'.$approvedCount.'</div>
                    <div style="font-size: 7pt; margin-top: 3px; color: #28a745;">'.number_format($approvedCount / max(1, count($rows)) * 100, 1).'%</div>
                </div>
                <div class="stat-card yellow">
                    <div class="stat-title">'.htmlspecialchars(__('⏳ PENDING'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="stat-number">'.$pendingCount.'</div>
                    <div style="font-size: 7pt; margin-top: 3px; color: #856404;">'.number_format($pendingCount / max(1, count($rows)) * 100, 1).'%</div>
                </div>
                <div class="stat-card red">
                    <div class="stat-title">'.htmlspecialchars(__('✗ REJECTED'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="stat-number">'.$rejectedCount.'</div>
                    <div style="font-size: 7pt; margin-top: 3px; color: #dc3545;">'.number_format($rejectedCount / max(1, count($rows)) * 100, 1).'%</div>
                </div>
                <div class="stat-card blue">
                    <div class="stat-title">'.htmlspecialchars(__('⚡ OVERTIME'), ENT_QUOTES, 'UTF-8').'</div>
                    <div class="stat-number">'.number_format($totalOvertime, 1).'</div>
                    <div style="font-size: 7pt; margin-top: 3px; color: #17a2b8;">'.htmlspecialchars(__('Hours'), ENT_QUOTES, 'UTF-8').'</div>
                </div>
            </div>

            <!-- Timesheet Details Table - PORTRAIT OPTIMIZED -->
            <div style="margin-bottom: 8px;">
                <h3 style="color: #1a3e60; border-bottom: 1px solid #cbb26a; padding-bottom: 3px; font-size: 11pt; font-weight: bold; text-transform: uppercase;">'.htmlspecialchars(__('📋 TIMESHEET DETAILS'), ENT_QUOTES, 'UTF-8').'</h3>
            </div>

            <table>
                <thead>
                    <tr>
                        <th width="11%">'.htmlspecialchars(__('Employee'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="7%">'.htmlspecialchars(__('Dept'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="8%">'.htmlspecialchars(__('Position'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="9%">'.htmlspecialchars(__('Work Date'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="7%">'.htmlspecialchars(__('Total Hrs'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="5%">'.htmlspecialchars(__('OT'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="5%">'.htmlspecialchars(__('UT'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="5%">'.htmlspecialchars(__('Break'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="7%">'.htmlspecialchars(__('Status'), ENT_QUOTES, 'UTF-8').'</th>
                        <th width="36%">'.htmlspecialchars(__('Remarks'), ENT_QUOTES, 'UTF-8').'</th>
                    </tr>
                </thead>
                <tbody>';

        if ($rows) {
            foreach ($rows as $row) {
                $totalHours = floatval($row['total_hours']);
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
                $totalHoursFormatted = $hours.'h '.($minutes > 0 ? $minutes.'m' : '0m');

                // Format status badge class
                $statusClass = '';
                switch ($row['status']) {
                    case 'Approved': $statusClass = 'status-approved';
                        break;
                    case 'Pending': $statusClass = 'status-pending';
                        break;
                    case 'Rejected': $statusClass = 'status-rejected';
                        break;
                }

                // Format date
                $periodDate = date('M d, Y', strtotime($row['period_start']));

                // Truncate long text for PORTRAIT mode
                $employeeName = htmlspecialchars($row['employee_name'] ?? 'N/A');
                if (strlen($employeeName) > 18) {
                    $employeeName = substr($employeeName, 0, 15).'...';
                }

                $deptName = htmlspecialchars($row['department_name'] ?? 'N/A');
                if (strlen($deptName) > 10) {
                    $deptName = substr($deptName, 0, 8).'...';
                }

                $position = htmlspecialchars($row['position_title'] ?? 'N/A');
                if (strlen($position) > 12) {
                    $position = substr($position, 0, 10).'...';
                }

                $remarks = htmlspecialchars($row['remarks'] ?? '—');
                if (strlen($remarks) > 35) {
                    $remarks = substr($remarks, 0, 32).'...';
                }

                $html .= '<tr>
                    <td style="font-weight: bold; font-size: 7pt;">'.$employeeName.'</td>
                    <td style="font-size: 7pt;">'.$deptName.'</td>
                    <td style="font-size: 7pt;">'.$position.'</td>
                    <td style="font-size: 7pt;">'.$periodDate.'</td>
                    <td style="font-weight: bold; text-align: center; font-size: 7pt;">'.$totalHoursFormatted.'</td>
                    <td style="text-align: center; color: '.($row['overtime_hours'] > 0 ? '#28a745' : '#999').'; font-size: 7pt;">'.number_format($row['overtime_hours'], 1).'</td>
                    <td style="text-align: center; color: '.($row['undertime_hours'] > 0 ? '#dc3545' : '#999').'; font-size: 7pt;">'.number_format($row['undertime_hours'], 1).'</td>
                    <td style="text-align: center; font-size: 7pt;">'.number_format($row['break_hours'], 1).'</td>
                    <td style="text-align: center;">
                        <span class="status-badge '.$statusClass.'">'.htmlspecialchars($row['status']).'</span>
                    </td>
                    <td style="font-size: 6.5pt; color: #555;">'.$remarks.'</td>
                </tr>';
            }
        } else {
            $html .= '<tr>
                <td colspan="10" style="text-align: center; padding: 20px; color: #666;">
                    <div style="font-size: 12pt; margin-bottom: 5px;">'.htmlspecialchars(__('📭 No Records Found'), ENT_QUOTES, 'UTF-8').'</div>
                    <div style="font-size: 8pt;">'.htmlspecialchars(__('No timesheet entries match the selected filter criteria.'), ENT_QUOTES, 'UTF-8').'</div>
                </td>
            </tr>';
        }

        // Format total hours for display
        $totalHrs = floor($totalWorkedHours);
        $totalMins = round(($totalWorkedHours - $totalHrs) * 60);
        $totalFormatted = $totalHrs.' hrs '.$totalMins.' mins';

        $html .= '</tbody>
            </table>

            <!-- Summary Section - PORTRAIT -->
            <div class="total-section">
                <table style="width: 100%; border: none; margin: 0; background: transparent;">
                    <tr>
                        <td style="border: none; width: 50%; vertical-align: top; padding-right: 5px;">
                            <strong style="font-size: 10pt; color: #1a3e60;">'.htmlspecialchars(__('📊 HOURS SUMMARY'), ENT_QUOTES, 'UTF-8').'</strong>
                            <div style="margin-top: 5px;">
                                <table style="width: 100%; border: none; font-size: 7.5pt; margin: 0;">
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Total Hours Worked:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.$totalFormatted.'</td>
                                    </tr>
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Total Overtime:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.number_format($totalOvertime, 2).' hrs</td>
                                    </tr>
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Total Undertime:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.number_format($totalUndertime, 2).' hrs</td>
                                    </tr>
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Total Break Hours:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.number_format($totalBreakHours, 2).' hrs</td>
                                    </tr>
                                </table>
                            </div>
                        </td>
                        <td style="border: none; width: 50%; vertical-align: top; padding-left: 5px;">
                            <strong style="font-size: 10pt; color: #1a3e60;">'.htmlspecialchars(__('📈 STATUS SUMMARY'), ENT_QUOTES, 'UTF-8').'</strong>
                            <div style="margin-top: 5px;">
                                <table style="width: 100%; border: none; font-size: 7.5pt; margin: 0;">
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Approved:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.$approvedCount.' ('.number_format($approvedCount / max(1, count($rows)) * 100, 1).'%)</td>
                                    </tr>
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Pending:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.$pendingCount.' ('.number_format($pendingCount / max(1, count($rows)) * 100, 1).'%)</td>
                                    </tr>
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Rejected:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.$rejectedCount.' ('.number_format($rejectedCount / max(1, count($rows)) * 100, 1).'%)</td>
                                    </tr>
                                    <tr>
                                        <td style="border: none; padding: 2px 0;">'.htmlspecialchars(__('Overtime Rate:'), ENT_QUOTES, 'UTF-8').'</td>
                                        <td style="border: none; text-align: right; font-weight: bold;">'.number_format(($totalOvertime > 0 ? ($totalOvertime / max(1, $totalWorkedHours) * 100) : 0), 1).'%</td>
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
                    <span style="background: #1a3e60; color: white; padding: 3px 15px; font-size: 8pt; letter-spacing: 1px;">'.htmlspecialchars(__('CERTIFICATION AND APPROVAL'), ENT_QUOTES, 'UTF-8').'</span>
                </div>
                <table style="width: 100%; border: none; margin-top: 10px;">
                    <tr>
                        <td style="border: none; width: 33%; text-align: center;">
                            <div class="signature-line-space">_________________________</div>
                            <div style="font-weight: bold; color: #1a3e60; margin-top: 3px; font-size: 9pt;">'.htmlspecialchars($userName).'</div>
                            <div style="font-size: 7pt; color: #666;">'.htmlspecialchars(__('Prepared By'), ENT_QUOTES, 'UTF-8').'</div>
                            <div style="font-size: 6pt; color: #999;">'.date('M d, Y').'</div>
                        </td>
                        <td style="border: none; width: 34%; text-align: center;">
                            <div class="signature-line-space">_________________________</div>
                            <div style="font-weight: bold; color: #1a3e60; margin-top: 3px; font-size: 9pt;">'.htmlspecialchars(__('HR Department'), ENT_QUOTES, 'UTF-8').'</div>
                            <div style="font-size: 7pt; color: #666;">'.htmlspecialchars(__('Reviewed By'), ENT_QUOTES, 'UTF-8').'</div>
                            <div style="font-size: 6pt; color: #999;">'.htmlspecialchars(__('HR Manager'), ENT_QUOTES, 'UTF-8').'</div>
                        </td>
                        <td style="border: none; width: 33%; text-align: center;">
                            <div class="signature-line-space">_________________________</div>
                            <div style="font-weight: bold; color: #1a3e60; margin-top: 3px; font-size: 9pt;">'.htmlspecialchars(__('Management'), ENT_QUOTES, 'UTF-8').'</div>
                            <div style="font-size: 7pt; color: #666;">'.htmlspecialchars(__('Approved By'), ENT_QUOTES, 'UTF-8').'</div>
                            <div style="font-size: 6pt; color: #999;">'.htmlspecialchars(__('General Manager'), ENT_QUOTES, 'UTF-8').'</div>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="footer">
                <table style="width: 100%; border: none;">
                    <tr>
                        <td style="border: none; text-align: left; width: 50%; font-size: 6pt;">
                            <span style="background: #1a3e60; color: white; padding: 1px 6px;">'.htmlspecialchars(__('CONFIDENTIAL'), ENT_QUOTES, 'UTF-8').'</span>
                        </td>
                        <td style="border: none; text-align: right; width: 50%; font-size: 6pt;">
                            Document No: TS-'.date('Ymd').'
                        </td>
                    </tr>
                </table>
                <p style="margin-top: 3px; font-size: 5.5pt; color: #999;">© '.date('Y').' ATIÉRA Hotel and Restaurant - HRMS. This document is electronically generated.</p>
            </div>

        </body>
        </html>';

        return $html;
    }

    // Function to generate Excel file
    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $filters
     */
    public static function excel(array $rows, array $filters = [], string $userName = ''): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // Set document properties
        $spreadsheet->getProperties()
            ->setCreator($userName)
            ->setLastModifiedBy($userName)
            ->setTitle('Timesheet Report')
            ->setSubject('Employee Timesheet Report')
            ->setDescription('Timesheet report generated from HRMS')
            ->setKeywords('timesheet attendance hr')
            ->setCategory('HR Reports');

        // Add header with company info
        $sheet->setCellValue('A1', 'ATIÉRA HOTEL AND RESTAURANT');
        $sheet->setCellValue('A2', __('EMPLOYEE TIMESHEET REPORT'));
        $sheet->setCellValue('A3', __('Generated: :date', ['date' => Format::date(date('Y-m-d H:i:s'), 'M d, Y h:i A')]));
        $sheet->setCellValue('A4', __('Prepared By: :name', ['name' => $userName]));

        // Add filter information
        $row = 6;
        if (! empty($filters)) {
            $sheet->setCellValue('A'.$row, __('ACTIVE FILTERS:'));
            $row++;
            foreach ($filters as $key => $value) {
                if (! empty($value)) {
                    $sheet->setCellValue('A'.$row, ucfirst(str_replace('_', ' ', $key)).': '.$value);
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

        if ($rows) {
            foreach ($rows as $dataRow) {
                $totalWorkedHours += floatval($dataRow['total_hours']);
                $totalOvertime += floatval($dataRow['overtime_hours']);
                $totalUndertime += floatval($dataRow['undertime_hours']);
                $totalBreakHours += floatval($dataRow['break_hours']);

                switch ($dataRow['status']) {
                    case 'Pending': $pendingCount++;
                        break;
                    case 'Approved': $approvedCount++;
                        break;
                    case 'Rejected': $rejectedCount++;
                        break;
                }
            }
        }

        // Add summary section
        $sheet->setCellValue('A'.$row, __('SUMMARY STATISTICS'));
        $row++;
        $sheet->setCellValue('A'.$row, __('Total Entries:'));
        $sheet->setCellValue('B'.$row, count($rows));
        $row++;
        $sheet->setCellValue('A'.$row, __('Total Hours Worked:'));
        $sheet->setCellValue('B'.$row, number_format($totalWorkedHours, 2).' hrs');
        $row++;
        $sheet->setCellValue('A'.$row, __('Total Overtime:'));
        $sheet->setCellValue('B'.$row, number_format($totalOvertime, 2).' hrs');
        $row++;
        $sheet->setCellValue('A'.$row, __('Total Undertime:'));
        $sheet->setCellValue('B'.$row, number_format($totalUndertime, 2).' hrs');
        $row++;
        $sheet->setCellValue('A'.$row, __('Total Break Hours:'));
        $sheet->setCellValue('B'.$row, number_format($totalBreakHours, 2).' hrs');
        $row += 2;

        // Add status distribution
        $sheet->setCellValue('A'.$row, __('STATUS DISTRIBUTION'));
        $row++;
        $sheet->setCellValue('A'.$row, __('Approved:'));
        $sheet->setCellValue('B'.$row, $approvedCount.' ('.number_format($approvedCount / max(1, count($rows)) * 100, 1).'%)');
        $row++;
        $sheet->setCellValue('A'.$row, __('Pending:'));
        $sheet->setCellValue('B'.$row, $pendingCount.' ('.number_format($pendingCount / max(1, count($rows)) * 100, 1).'%)');
        $row++;
        $sheet->setCellValue('A'.$row, __('Rejected:'));
        $sheet->setCellValue('B'.$row, $rejectedCount.' ('.number_format($rejectedCount / max(1, count($rows)) * 100, 1).'%)');
        $row += 2;

        // Table headers
        $headers = ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks'];
        $col = 'A';
        foreach ($headers as $header) {
            $sheet->setCellValue($col.$row, __($header));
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
        $sheet->getStyle('A'.$row.':J'.$row)->applyFromArray($headerStyle);

        // Data rows
        $dataRow = $row + 1;
        if ($rows) {
            foreach ($rows as $data) {
                $totalHours = floatval($data['total_hours']);
                $hours = floor($totalHours);
                $minutes = round(($totalHours - $hours) * 60);
                $totalHoursFormatted = $hours.'h '.($minutes > 0 ? $minutes.'m' : '0m');

                $sheet->setCellValue('A'.$dataRow, $data['employee_name'] ?? 'N/A');
                $sheet->setCellValue('B'.$dataRow, $data['department_name'] ?? 'N/A');
                $sheet->setCellValue('C'.$dataRow, $data['position_title'] ?? 'N/A');
                $sheet->setCellValue('D'.$dataRow, date('M d, Y', strtotime($data['period_start'])));
                $sheet->setCellValue('E'.$dataRow, $totalHoursFormatted);
                $sheet->setCellValue('F'.$dataRow, number_format($data['overtime_hours'], 2));
                $sheet->setCellValue('G'.$dataRow, number_format($data['undertime_hours'], 2));
                $sheet->setCellValue('H'.$dataRow, number_format($data['break_hours'], 2));
                $sheet->setCellValue('I'.$dataRow, $data['status']);
                $sheet->setCellValue('J'.$dataRow, $data['remarks'] ?? '');

                // Color code status
                $statusCell = 'I'.$dataRow;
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
        $dataRange = 'A'.($row + 1).':J'.$lastRow;
        $sheet->getStyle($dataRange)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Add alternating row colors
        for ($i = $row + 1; $i <= $lastRow; $i++) {
            if ($i % 2 == 0) {
                $sheet->getStyle('A'.$i.':J'.$i)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F2F2F2');
            }
        }

        // Add footer with generation info
        $footerRow = $lastRow + 3;
        $sheet->setCellValue('A'.$footerRow, 'Generated on: '.date('Y-m-d H:i:s'));
        $sheet->setCellValue('A'.($footerRow + 1), 'Generated by: '.$userName);
        $sheet->setCellValue('A'.($footerRow + 2), 'Confidential - For internal use only');

        return $spreadsheet;
    }
}
