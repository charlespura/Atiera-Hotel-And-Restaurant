<?php

namespace App\Hr3\Timesheet;

use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * The timesheet list as a protected download (legacy app/Hr3/Timesheet/TimesheetExportService.php): pdf on long bond
 * paper, excel or csv. The one-time password, watermark and export register stay in legacy/app/System/export.php,
 * and the report layout is the legacy generateTimesheetHTML() / generateTimesheetExcel(), so a file looks the same
 * whichever app made it.
 */
final class TimesheetExportService
{
    /**
     * Send $rows as $type (pdf, excel or csv). $filters (employee, department, position, status, from, to) are printed
     * on the report. The download ends the request.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $filters
     */
    public function send(string $type, array $rows, array $filters, string $scope, string $userName): void
    {
        require_once base_path('legacy/app/System/export.php');
        require_once base_path('legacy/app/Hr3/Timesheet/timesheet-export.php');
        $export = $this->call('hr_export_begin', ['timesheet_report', $type === 'excel' ? 'xlsx' : $type, 'Timesheet report']);
        $meta = ['rows' => count($rows), 'filters' => array_filter($filters)];

        if ($type === 'pdf') {
            $html = $this->call('generateTimesheetHTML', [$rows, $filters, $scope, $userName]);
            $pdf = new Mpdf([
                'format' => 'LEGAL',
                'orientation' => 'P',
                'margin_left' => 15,
                'margin_right' => 15,
                'margin_top' => 35,
                'margin_bottom' => 25,
                'margin_header' => 8,
                'margin_footer' => 8,
                'tempDir' => $this->pdfTempDirectory(),
            ]);
            $this->call('hr_export_protect_mpdf', [$pdf, $export]);
            $pdf->SetTitle('Timesheet Report - '.date('Y-m-d'));
            $pdf->SetKeywords('timesheet, attendance, hr, report, legal, portrait');
            $pdf->WriteHTML((string) $html);
            $this->call('hr_export_finish_mpdf', [$pdf, $export, 'Timesheet_Report_'.date('Y-m-d').'.pdf', $meta]);
        } elseif ($type === 'excel') {
            $book = $this->call('generateTimesheetExcel', [$rows, $filters, $userName]);
            $this->call('hr_export_mark_spreadsheet', [$book, $export]);
            $temp = (string) $this->call('hr_export_temp_file', []);
            (new Xlsx($book))->save($temp);
            $this->call('hr_export_finish_file', [$export, $temp, 'Timesheet_Report_'.date('Y-m-d').'.xlsx', $meta]);
        } elseif ($type === 'csv') {
            $temp = (string) $this->call('hr_export_temp_file', []);
            $output = fopen($temp, 'w');
            if ($output === false) {
                throw new RuntimeException('The CSV export could not be written.');
            }
            fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel.
            fputcsv($output, ['Timesheet report · Confidential · '.$export['id'].' · exported by '.$export['by'].' on '.$export['at']]);
            fputcsv($output, ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks']);
            foreach ($rows as $row) {
                $total = (float) $row['total_hours'];
                $hours = floor($total);
                $minutes = round(($total - $hours) * 60);
                fputcsv($output, array_map(fn (string $cell) => $this->call('hr_export_safe_cell', [$cell]), [
                    (string) ($row['employee_name'] ?? 'N/A'),
                    (string) ($row['department_name'] ?? 'N/A'),
                    (string) ($row['position_title'] ?? 'N/A'),
                    date('Y-m-d', (int) strtotime((string) $row['period_start'])),
                    $hours.'h '.($minutes > 0 ? $minutes.'m' : '0m'),
                    number_format((float) $row['overtime_hours'], 2),
                    number_format((float) $row['undertime_hours'], 2),
                    number_format((float) $row['break_hours'], 2),
                    (string) $row['status'],
                    (string) ($row['remarks'] ?? ''),
                ]));
            }
            fclose($output);
            $this->call('hr_export_finish_file', [$export, $temp, 'Timesheet_Report_'.date('Y-m-d').'.csv', $meta]);
        }
    }

    /**
     * Send ready-made report $html as a protected A4 PDF (one-time password, watermark, export register), as the
     * legacy 15-day and employee reports did. $margins: left, right, top, bottom in mm; $orientation P or L. The
     * download ends the request.
     *
     * @param  array<string, mixed>  $meta
     * @param  array{0: int, 1: int, 2: int, 3: int}  $margins
     */
    public function sendPdf(string $key, string $label, string $html, string $filename, array $meta = [], array $margins = [10, 10, 15, 15], string $orientation = 'P'): void
    {
        require_once base_path('legacy/app/System/export.php');
        [$left, $right, $top, $bottom] = $margins;
        $pdf = new Mpdf(['format' => 'A4', 'orientation' => $orientation, 'margin_left' => $left, 'margin_right' => $right, 'margin_top' => $top, 'margin_bottom' => $bottom, 'tempDir' => $this->pdfTempDirectory()]);
        $export = $this->call('hr_export_begin', [$key, 'pdf', $label]);
        $this->call('hr_export_protect_mpdf', [$pdf, $export]);
        $pdf->WriteHTML($html);
        $this->call('hr_export_finish_mpdf', [$pdf, $export, $filename, $meta]);
    }

    private function pdfTempDirectory(): string
    {
        $directory = storage_path('framework/cache/mpdf');
        if (! is_dir($directory) && ! mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('The PDF cache directory could not be created.');
        }

        return $directory;
    }

    /** @param list<mixed> $arguments */
    private function call(string $function, array $arguments): mixed
    {
        if (! is_callable($function)) {
            throw new RuntimeException('The protected export is not available.');
        }

        return call_user_func_array($function, $arguments);
    }
}
