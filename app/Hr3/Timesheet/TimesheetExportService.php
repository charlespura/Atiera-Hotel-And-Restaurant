<?php

namespace Atiera\Hr3\Timesheet;

use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The timesheet list as a protected download (one-time password, watermark and export register: Settings > Export
 * protection, app/Support/system/export.php): pdf on long bond paper, excel or csv.
 *
 * Needs vendor/autoload.php and app/Hr3/Timesheet/timesheet-export.php (generateTimesheetHTML(), generateTimesheetExcel()).
 */
final class TimesheetExportService
{
    /**
     * Send $exportRows as $exportType. $activeFilters (employee, department, position, status, from, to) are printed on
     * the report. A pdf, excel or csv download ends the request.
     */
    public function send(string $exportType, array $exportRows, array $activeFilters, string $accessScope, string $userName): void
    {
        require_once APP_ROOT . '/app/Support/system/export.php';
        $hrExport = hr_export_begin('timesheet_report', $exportType === 'excel' ? 'xlsx' : (string) $exportType, 'Timesheet report');
        $hrMeta = ['rows' => count($exportRows), 'filters' => array_filter($activeFilters)];

        if ($exportType == 'pdf') {
            $html = generateTimesheetHTML($exportRows, $activeFilters, $accessScope, $userName);

            // Long bond paper, portrait.
            $mpdf = new Mpdf([
                'format' => 'LEGAL',
                'orientation' => 'P',
                'margin_left' => 15,
                'margin_right' => 15,
                'margin_top' => 35,
                'margin_bottom' => 25,
                'margin_header' => 8,
                'margin_footer' => 8,
                'tempDir' => app_mpdf_temp_dir()
            ]);
            hr_export_protect_mpdf($mpdf, $hrExport);
            $mpdf->SetTitle('Timesheet Report - ' . date('Y-m-d'));
            $mpdf->SetKeywords('timesheet, attendance, hr, report, legal, portrait');
            $mpdf->WriteHTML($html);
            hr_export_finish_mpdf($mpdf, $hrExport, 'Timesheet_Report_' . date('Y-m-d') . '.pdf', $hrMeta);
        } elseif ($exportType == 'excel') {
            $spreadsheet = generateTimesheetExcel($exportRows, $activeFilters, $userName);
            hr_export_mark_spreadsheet($spreadsheet, $hrExport);
            $tmpXlsx = hr_export_temp_file();
            (new Xlsx($spreadsheet))->save($tmpXlsx);
            hr_export_finish_file($hrExport, $tmpXlsx, 'Timesheet_Report_' . date('Y-m-d') . '.xlsx', $hrMeta);
        } elseif ($exportType == 'csv') {
            $tmpCsv = hr_export_temp_file();
            $output = fopen($tmpCsv, 'w');

            // UTF-8 BOM for Excel.
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($output, ['Timesheet report · Confidential · ' . $hrExport['id'] . ' · exported by ' . $hrExport['by'] . ' on ' . $hrExport['at']]);
            fputcsv($output, ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks']);
            foreach ($exportRows as $row) {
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
            fclose($output);
            hr_export_finish_file($hrExport, $tmpCsv, 'Timesheet_Report_' . date('Y-m-d') . '.csv', $hrMeta);
        }
    }
}
