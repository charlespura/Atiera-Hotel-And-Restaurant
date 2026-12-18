<?php

namespace App\Hr3\Timesheet;

use App\Support\Exports\ProtectedExport;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * The timesheet list as a protected download (legacy app/Hr3/Timesheet/TimesheetExportService.php): pdf on long bond
 * paper, excel or csv, laid out by TimesheetReportLayout; ProtectedExport adds the one-time password, watermark and
 * export register.
 */
final class TimesheetExportService
{
    public function __construct(private ProtectedExport $exports) {}

    /**
     * Send $rows as $type (pdf, excel or csv). $filters (employee, department, position, status, from, to) are printed
     * on the report. The download ends the request.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $filters
     */
    public function send(string $type, array $rows, array $filters, string $scope, string $userName): never
    {
        $export = $this->exports->begin('timesheet_report', $type === 'excel' ? 'xlsx' : $type, 'Timesheet report');
        $meta = ['rows' => count($rows), 'filters' => array_filter($filters)];

        if ($type === 'pdf') {
            $pdf = new Mpdf([
                'format' => 'LEGAL',
                'orientation' => 'P',
                'margin_left' => 15,
                'margin_right' => 15,
                'margin_top' => 35,
                'margin_bottom' => 25,
                'margin_header' => 8,
                'margin_footer' => 8,
                'tempDir' => ProtectedExport::pdfTempDirectory(),
            ]);
            $this->exports->protectMpdf($pdf, $export);
            $pdf->SetTitle('Timesheet Report - '.date('Y-m-d'));
            $pdf->SetKeywords('timesheet, attendance, hr, report, legal, portrait');
            $pdf->WriteHTML((string) TimesheetReportLayout::html($rows, $filters, $scope, $userName));
            $this->exports->finishMpdf($pdf, $export, 'Timesheet_Report_'.date('Y-m-d').'.pdf', $meta);
        }
        $temp = $this->exports->tempFile();
        if ($type === 'excel') {
            $book = TimesheetReportLayout::excel($rows, $filters, $userName);
            $this->exports->markSpreadsheet($book, $export);
            (new Xlsx($book))->save($temp);
            $this->exports->finishFile($export, $temp, 'Timesheet_Report_'.date('Y-m-d').'.xlsx', $meta);
        }
        $output = fopen($temp, 'w');
        if ($output === false) {
            throw new RuntimeException('The CSV export could not be written.');
        }
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM for Excel.
        fputcsv($output, ['Timesheet report · Confidential · '.$export['id'].' · exported by '.$export['by'].' on '.$export['at']]);
        fputcsv($output, array_map(static fn (string $label): string => __($label), ['Employee', 'Department', 'Position', 'Work Date', 'Total Hours', 'Overtime', 'Undertime', 'Break Hours', 'Status', 'Remarks']));
        foreach ($rows as $row) {
            $total = (float) $row['total_hours'];
            $hours = floor($total);
            $minutes = round(($total - $hours) * 60);
            fputcsv($output, array_map(ProtectedExport::safeCell(...), [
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
        $this->exports->finishFile($export, $temp, 'Timesheet_Report_'.date('Y-m-d').'.csv', $meta);
    }

    /**
     * Send ready-made report $html as a protected A4 PDF (one-time password, watermark, export register), as the
     * legacy 15-day and employee reports did. $margins: left, right, top, bottom in mm; $orientation P or L. The
     * download ends the request.
     *
     * @param  array<string, mixed>  $meta
     * @param  array{0: int, 1: int, 2: int, 3: int}  $margins
     */
    public function sendPdf(string $key, string $label, string $html, string $filename, array $meta = [], array $margins = [10, 10, 15, 15], string $orientation = 'P'): never
    {
        [$left, $right, $top, $bottom] = $margins;
        $export = $this->exports->begin($key, 'pdf', $label);
        $pdf = new Mpdf(['format' => 'A4', 'orientation' => $orientation, 'margin_left' => $left, 'margin_right' => $right, 'margin_top' => $top, 'margin_bottom' => $bottom, 'tempDir' => ProtectedExport::pdfTempDirectory()]);
        $this->exports->protectMpdf($pdf, $export);
        $pdf->WriteHTML($html);
        $this->exports->finishMpdf($pdf, $export, $filename, $meta);
    }
}
