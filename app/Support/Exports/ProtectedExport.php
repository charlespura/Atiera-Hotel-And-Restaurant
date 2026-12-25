<?php

namespace App\Support\Exports;

use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\FieldCrypto;
use App\Support\StepUp;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB as Query;
use Illuminate\Support\Facades\Log;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use ZipArchive;

/**
 * Report exports (PDF, Excel, CSV) with a one-time password per file (legacy app/System/export.php).
 *
 * Every export gets an ID (EXP-YYMMDD-XXXX) printed on the file with the name of the person who made it. The report's
 * protection level (Settings > Export protection) decides what happens next:
 *   none      the file downloads straight away (still watermarked and registered)
 *   password  a new random password locks this one file; the "Export ready" page shows it once
 *   confirm   as "password", after a fresh step-up (the person re-enters their login password)
 * PDF files are locked with the PDF password; Excel and CSV come inside a ZIP locked with AES-256. The password is
 * kept encrypted (HR_DATA_KEY) in report_exports so an admin can look it up. Locked files stay for 24 hours under
 * storage/private/exports, then are removed.
 *
 * The finishing methods never return: they end the request by throwing an HttpResponseException with the file or
 * the "Export ready" page, so the callers (controllers and services) stay as they were with the legacy functions.
 */
final class ProtectedExport
{
    public const LEVELS = [
        'none' => 'No password',
        'password' => 'One-time password',
        'confirm' => 'One-time password + confirm identity',
    ];

    public const HOURS = 24;

    /** hr_export_reports(): key => [label, module, default level, pages with PDF/Excel buttons]. */
    public const REPORTS = [
        // HR1: talent acquisition
        'requisitions' => ['Manpower requisitions', 'HR1', 'none', ['hr1/recruitment/requisitions.php']],
        'job_postings' => ['Job postings', 'HR1', 'none', ['hr1/recruitment/postings.php']],
        'interviews' => ['Interview schedule and scores', 'HR1', 'password', ['hr1/applicants/interviews.php']],
        'job_offers' => ['Job offers', 'HR1', 'password', ['hr1/applicants/offers.php']],
        'onboarding' => ['Onboarding tasks', 'HR1', 'none', ['hr1/onboarding/tasks.php']],
        'pre_employment' => ['Pre-employment requirements', 'HR1', 'password', ['hr1/onboarding/requirements.php']],
        'appraisals' => ['Performance appraisals', 'HR1', 'password', ['hr1/performance/appraisals.php']],
        'probation' => ['Probation reviews', 'HR1', 'password', ['hr1/performance/probation.php']],
        // HR2: talent development
        'competencies' => ['Competency library and gaps', 'HR2', 'none', ['hr2/competency/library.php', 'hr2/competency/assessments.php']],
        'training_sessions' => ['Training sessions and attendance', 'HR2', 'none', ['hr2/training/sessions.php']],
        'succession' => ['Succession plans', 'HR2', 'password', ['hr2/succession/plans.php']],
        // HR3: workforce operations
        'attendance_log' => ['Attendance log, exceptions, corrections and absences', 'HR3', 'password', ['hr3/time-attendance/time.php', 'hr3/time-attendance/exceptions.php',
            'hr3/time-attendance/corrections.php', 'hr3/time-attendance/absence-management.php']],
        'attendance_report' => ['Attendance reports (PDF / Excel / CSV buttons)', 'HR3', 'password', []],
        'timesheet_report' => ['Timesheet reports and cut-off checklist', 'HR3', 'password', ['hr3/timesheet/timesheet.php', 'hr3/timesheet/timesheet-report.php', 'hr3/timesheet/cutoff.php']],
        'leave' => ['Leave requests and balances', 'HR3', 'password', ['hr3/leave/assign-leave.php', 'hr3/leave/leave-balance.php', 'hr3/leave/employee-leave-balance.php', 'hr3/leave/blackouts.php']],
        'claims' => ['Claims', 'HR3', 'password', ['hr3/claims/claims-view.php', 'hr3/claims/claims.php']],
        'shifts' => ['Shift schedules and requests', 'HR3', 'none', ['hr3/shift/view-shift.php', 'hr3/shift/req-shift.php', 'hr3/shift/no-shift.php', 'hr3/shift/publish.php']],
        'shift_report' => ['Shift and schedule reports', 'HR3', 'password', []],
        'overtime' => ['Overtime and official business', 'HR3', 'none', ['hr3/overtime/requests.php', 'hr3/overtime/official-business.php']],
        // HR4: compensation and HCM
        'employees' => ['Employee masterlist and job history', 'HR4', 'password', ['shared/employee/employee.php', 'shared/employee/job-history.php']],
        'payroll' => ['Payroll register', 'HR4', 'confirm', ['hr4/payroll/periods.php']],
        'remittances' => ['Government remittances (SSS, PhilHealth, Pag-IBIG, BIR 1601-C, alphalist)', 'HR4', 'confirm', ['hr4/payroll/remittances.php']],
        'loans' => ['Loans and cash advances', 'HR4', 'password', ['hr4/loans/requests.php']],
        'service_charge' => ['Service charge sharing', 'HR4', 'password', ['hr4/payroll/service-charge.php']],
        'compensation' => ['Salary grades and adjustments', 'HR4', 'confirm', ['hr4/compensation/grades.php', 'hr4/compensation/adjustments.php']],
        'benefits' => ['Benefit plans and enrollments', 'HR4', 'password', ['hr4/benefits/plans.php']],
        'diagnostics' => ['Diagnostic scheduling and SOA ledger (CSV / Excel buttons)', 'HR4', 'password', []],
        'separation' => ['Separations and clearance', 'HR4', 'password', ['hr4/separation/requests.php']],
        'analytics' => ['HR analytics', 'HR4', 'none', ['hr4/analytics/overview.php']],
        'payslips' => ['My payslips', 'ESS', 'password', ['hr2/ess/payslips.php']],
        // Administrative
        'facilities' => ['Facility reservations', 'ADM', 'none', ['adm/administrative/facilities.php']],
        'records' => ['Documents and records register', 'ADM', 'password', ['adm/administrative/records.php']],
        'legal' => ['Contracts, permits and cases', 'ADM', 'password', ['adm/administrative/legal.php']],
        'visitors' => ['Visitor log', 'ADM', 'password', ['adm/administrative/visitors.php']],
        // LOG1 Logistics 1
        'suppliers' => ['Supplier list', 'LOG1', 'none', ['log1/logistics/suppliers.php']],
        'purchase_requests' => ['Purchase requests', 'LOG1', 'none', ['log1/logistics/requests.php']],
        'purchase_orders' => ['Purchase orders and receiving', 'LOG1', 'none', ['log1/logistics/orders.php']],
        'inventory' => ['Stock levels and movements', 'LOG1', 'none', ['log1/logistics/inventory.php']],
        'assets' => ['Asset register and work orders', 'LOG1', 'none', ['log1/logistics/assets.php']],
        'logistics_documents' => ['Logistics documents', 'LOG1', 'none', ['log1/logistics/documents.php']],
        // CORE1 Hotel, CORE2 Restaurant, LOG2 Fleet
        'reservations' => ['Reservations and availability', 'CORE1', 'password', ['core1/hotel/reservations.php']],
        'frontdesk' => ['Arrivals, in-house guests and departures', 'CORE1', 'password', ['core1/hotel/frontdesk.php']],
        'rooms' => ['Room status and rates', 'CORE1', 'none', ['core1/hotel/rooms.php']],
        'housekeeping' => ['Housekeeping tasks', 'CORE1', 'none', ['core1/hotel/housekeeping.php']],
        'lost_found' => ['Lost & Found items and guest inquiries', 'CORE1', 'password', ['core1/hotel/lost-found.php']],
        'guests' => ['Guest list and feedback', 'CORE1', 'password', ['core1/hotel/guests.php']],
        'restaurant_sales' => ['Restaurant orders and sales', 'CORE2', 'none', ['core2/restaurant/pos.php']],
        'menu' => ['Menu, prices and food cost', 'CORE2', 'none', ['core2/restaurant/menu.php']],
        'table_bookings' => ['Table bookings', 'CORE2', 'none', ['core2/restaurant/tables.php']],
        'banquets' => ['Banquets and events', 'CORE2', 'none', ['core2/restaurant/banquets.php']],
        'trips' => ['Vehicle trips', 'LOG2', 'none', ['log2/fleet/trips.php']],
        'vehicles' => ['Vehicles and drivers', 'LOG2', 'none', ['log2/fleet/vehicles.php']],
        'fleet_costs' => ['Fuel and transport costs', 'LOG2', 'none', ['log2/fleet/costs.php']],
        // FIN Financials
        'payables' => ['Supplier bills and payments', 'FIN', 'password', ['fin/financials/payables.php']],
        'receivables' => ['Invoices, collections and customers', 'FIN', 'password', ['fin/financials/receivables.php']],
        'ledger' => ['Journal and general ledger', 'FIN', 'password', ['fin/financials/ledger.php', 'fin/financials/closing.php']],
        'budgets' => ['Budgets', 'FIN', 'password', ['fin/financials/budgets.php']],
        'financial_reports' => ['Financial statements and tax reports', 'FIN', 'confirm', ['fin/financials/reports.php']],
        // System
        'executive_dashboard' => ['Owner / GM dashboard tables', 'SYS', 'password', ['shared/executive/dashboard.php']],
        'user_accounts' => ['User accounts and roles', 'SYS', 'password', ['shared/rbac/assignments.php', 'shared/user/user-profile.php']],
        'sign_in_log' => ['Sign-in log', 'SYS', 'password', ['shared/user/user-log.php']],
        'audit_trail' => ['Audit trail', 'SYS', 'confirm', []],
    ];

    private const TYPES = ['pdf' => 'application/pdf', 'zip' => 'application/zip', 'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

    public function __construct(private AuditTrail $audit, private FieldCrypto $crypto, private Access $access) {}

    /** The protection level for a report: the admin's choice, or the default. */
    public function level(string $key): string
    {
        // Personal downloads can include pay records. Always require fresh confirmation.
        if ($key === 'my_data') {
            return 'confirm';
        }

        $default = self::REPORTS[$key][2] ?? 'password';
        try {
            $level = (string) (Db::val('SELECT protection FROM report_export_settings WHERE report_key = ?', [$key]) ?? $default);
        } catch (Throwable) {
            $level = $default; // table not imported yet
        }

        return isset(self::LEVELS[$level]) ? $level : $default;
    }

    /**
     * Starts an export for the signed-in person: the report's level, a new export ID and one-time password. A report
     * that asks to confirm identity sends the person to the step-up page first (coming back to this address).
     *
     * @return array<string, string|null>
     */
    public function begin(string $key, string $format, ?string $label = null): array
    {
        $request = request();
        $user = $request->user();
        if (! $user instanceof User) {
            throw new HttpResponseException(response('Sign in to export reports.', 403));
        }
        $format = strtolower($format) === 'excel' ? 'xlsx' : strtolower($format);
        if (! in_array($format, ['pdf', 'xlsx', 'csv'], true)) {
            throw new HttpResponseException(response('Unknown export format.', 400));
        }
        if (random_int(1, 20) === 1) {
            $this->cleanup();
        }
        $label ??= self::REPORTS[$key][0] ?? 'Report';
        $level = $this->level($key);
        if ($level === 'confirm' && ! StepUp::fresh($request)) {
            throw new HttpResponseException(StepUp::redirect('export '.$label, $this->returnTo($request)));
        }

        return [
            'id' => 'EXP-'.CarbonImmutable::now()->format('ymd').'-'.self::random(4),
            'key' => $key,
            'label' => $label,
            'format' => $format,
            'level' => $level,
            'password' => $level === 'none' ? null : self::random(12, true),
            'user_id' => (string) $user->user_id,
            'by' => $user->displayName(),
            'role' => implode(', ', $this->access->for($user)['roles']) ?: null,
            'at' => CarbonImmutable::now()->format('M j, Y g:i A'),
        ];
    }

    /** Random text without look-alike characters (0/O, 1/I/L), grouped as XXXX-XXXX-XXXX when asked. */
    public static function random(int $length, bool $grouped = false): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $text = '';
        for ($i = 0; $i < $length; $i++) {
            $text .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $grouped ? implode('-', str_split($text, 4)) : $text;
    }

    /**
     * A new mPDF document with the export watermark (and password, when the report has one).
     *
     * @param array<string, string|null> $ctx
     */
    public function mpdf(array $ctx, bool $landscape = false): Mpdf
    {
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => $landscape ? 'A4-L' : 'A4', 'default_font_size' => 9,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 14,
            'tempDir' => self::pdfTempDirectory(),
        ]);
        $this->protectMpdf($mpdf, $ctx);

        return $mpdf;
    }

    /**
     * Watermark and lock an mPDF document. Call it before WriteHTML(), so every page gets the watermark.
     *
     * @param array<string, string|null> $ctx
     */
    public function protectMpdf(Mpdf $mpdf, array $ctx): void
    {
        $mpdf->SetTitle($ctx['label']);
        $mpdf->SetAuthor($ctx['by']);
        $mpdf->SetCreator('ATIERA Hotel & Restaurant');
        $mpdf->SetSubject('Confidential · '.$ctx['id']);
        $mpdf->SetWatermarkText('CONFIDENTIAL · '.$ctx['id'].' · '.$ctx['by'], 0.07);
        $mpdf->watermark_font = 'dejavusans';
        $mpdf->showWatermarkText = true;
        if ($ctx['password'] !== null) {
            // Anyone with the password can open, read and print; the owner password stays unknown.
            $mpdf->SetProtection(['print', 'print-highres', 'copy'], $ctx['password'], bin2hex(random_bytes(16)), 128);
        }
    }

    /**
     * Exports a table as PDF, Excel or CSV and delivers it. $columns: header labels; $rows: row arrays in the same
     * order (cells may contain new lines). $meta: subtitle, filters (label => value), page.
     *
     * @param array<array-key, mixed> $columns
     * @param array<string, mixed> $meta
     * @param array<array-key, array<int, mixed>> $rows
     * @param array<string, string|null> $ctx
     */
    public function table(array $ctx, string $title, array $columns, array $rows, array $meta = []): never
    {
        $translatedTitle = __($title);
        if (is_string($translatedTitle)) {
            $title = $translatedTitle;
        }
        $columns = array_values(array_map(static fn ($c): string => __(self::text($c)), $columns));
        $rows = array_map(static fn ($row): array => array_map(static fn ($c): string => self::text($c), array_values((array) $row)), $rows);
        $filters = array_filter((array) ($meta['filters'] ?? []), static fn ($v): bool => is_scalar($v) && trim((string) $v) !== '');
        $filterText = implode(' · ', array_map(static fn ($k, $v): string => __($k).': '.$v, array_keys($filters), $filters));
        $byLine = __('Exported by :name on :date · :id · :count rows', ['name' => $ctx['by'].($ctx['role'] ? ' ('.$ctx['role'].')' : ''), 'date' => $ctx['at'], 'id' => $ctx['id'], 'count' => count($rows)]);
        $fileBase = preg_replace('/[^A-Za-z0-9]+/', '_', $title).'_'.CarbonImmutable::now()->format('Y-m-d').'_'.$ctx['id'];
        $meta['rows'] = count($rows);
        $meta['filters'] = $filters;
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        if ($ctx['format'] === 'pdf') {
            $mpdf = $this->mpdf($ctx, count($columns) > 6);
            $mpdf->SetHTMLFooter('<table width="100%" style="font-size:7.5pt;color:#666"><tr><td>'.$e(__('Confidential')).' · '.$e($ctx['id']).' · '.$e($ctx['by']).'</td><td align="right">'.$e(__('Page :page of :total', ['page' => '{PAGENO}', 'total' => '{nbpg}'])).'</td></tr></table>');
            $html = '<style>body{font-family:dejavusans,sans-serif;color:#111}h1{font-size:14pt;margin:0 0 2px}.meta{color:#555;font-size:8pt;margin:0 0 8px}
                table.data{width:100%;border-collapse:collapse;font-size:8pt}table.data th{background:#1f3a63;color:#fff;text-align:left;padding:4px 5px}
                table.data td{border-bottom:1px solid #ddd;padding:4px 5px;vertical-align:top}table.data tr:nth-child(even) td{background:#f5f7fa}</style>'
                .'<h1>'.$e($title).'</h1>'
                .(! empty($meta['subtitle']) ? '<p class="meta">'.$e((string) $meta['subtitle']).'</p>' : '')
                .'<p class="meta">'.$e($byLine).($filterText !== '' ? '<br>'.$e(__('Filters:')).' '.$e($filterText) : '').'</p>'
                .'<table class="data" repeat_header="1"><thead><tr>';
            foreach ($columns as $column) {
                $html .= '<th>'.$e($column).'</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $html .= '<tr>';
                foreach (array_keys($columns) as $index) {
                    $html .= '<td>'.nl2br($e($row[$index] ?? '')).'</td>';
                }
                $html .= '</tr>';
            }
            if (! $rows) {
                $html .= '<tr><td colspan="'.max(1, count($columns)).'">'.$e(__('No rows.')).'</td></tr>';
            }
            $mpdf->WriteHTML($html.'</tbody></table>');
            $this->finishMpdf($mpdf, $ctx, $fileBase.'.pdf', $meta);
        }

        $temp = $this->tempFile();
        if ($ctx['format'] === 'csv') {
            $out = fopen($temp, 'w') ?: throw new RuntimeException('The CSV export could not be written.');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [$title], ',', '"', '');
            fputcsv($out, [$byLine], ',', '"', '');
            if ($filterText !== '') {
                fputcsv($out, ['Filters: '.$filterText], ',', '"', '');
            }
            fputcsv($out, [], ',', '"', '');
            fputcsv($out, $columns, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safeCell(...), $row), ',', '"', '');
            }
            fclose($out);
            $this->finishFile($ctx, $temp, $fileBase.'.csv', $meta);
        }

        $book = new Spreadsheet;
        $book->getProperties()->setCreator($ctx['by'])->setTitle($title)->setSubject('Confidential · '.$ctx['id'])->setCompany('ATIERA');
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr((string) preg_replace('~[\\\\/?*\[\]:]~', ' ', $title), 0, 31));
        $last = Coordinate::stringFromColumnIndex(max(1, count($columns)));
        $sheet->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', $byLine.' · CONFIDENTIAL', DataType::TYPE_STRING);
        $sheet->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('666666');
        $headerRow = 4;
        if ($filterText !== '') {
            $sheet->setCellValueExplicit('A3', 'Filters: '.$filterText, DataType::TYPE_STRING);
            $headerRow = 5;
        }
        foreach ($columns as $index => $column) {
            $sheet->setCellValueExplicit([$index + 1, $headerRow], $column, DataType::TYPE_STRING);
        }
        $sheet->getStyle("A{$headerRow}:{$last}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3A63']],
        ]);
        $line = $headerRow;
        foreach ($rows as $row) {
            $line++;
            foreach (array_keys($columns) as $index) {
                $value = $row[$index] ?? '';
                $plain = str_replace(',', '', $value);
                if ($value !== '' && preg_match('/^-?\d{1,15}(\.\d+)?$/', $plain) && ! preg_match('/^0\d/', $plain)) {
                    $sheet->setCellValueExplicit([$index + 1, $line], (float) $plain, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit([$index + 1, $line], $value, DataType::TYPE_STRING);
                }
            }
        }
        if ($line > $headerRow) {
            $sheet->getStyle('A'.($headerRow + 1).":{$last}{$line}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->setAutoFilter("A{$headerRow}:{$last}{$line}");
        }
        foreach ($columns as $index => $column) {
            $longest = mb_strlen($column);
            foreach ($rows as $row) {
                foreach (explode("\n", $row[$index] ?? '') as $part) {
                    $longest = max($longest, mb_strlen($part));
                }
            }
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth(min(60, max(10, $longest + 2)));
        }
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->getHeaderFooter()->setOddFooter('&LConfidential · '.$ctx['id'].' · '.$ctx['by'].'&RPage &P of &N');
        $sheet->getPageSetup()->setOrientation(count($columns) > 6 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        (new Xlsx($book))->save($temp);
        $this->finishFile($ctx, $temp, $fileBase.'.xlsx', $meta);
    }

    /**
     * Marks a workbook built by a report page: confidential footer and properties on every sheet.
     *
     * @param array<string, string|null> $ctx
     */
    public function markSpreadsheet(Spreadsheet $book, array $ctx): void
    {
        $book->getProperties()->setCreator($ctx['by'])->setLastModifiedBy($ctx['by'])->setSubject('Confidential · '.$ctx['id'])->setCompany('ATIERA');
        foreach ($book->getAllSheets() as $sheet) {
            $sheet->getHeaderFooter()->setOddFooter('&LConfidential · '.$ctx['id'].' · '.$ctx['by'].'&RPage &P of &N');
        }
    }

    public static function text(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        $value = preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '';

        return mb_substr(trim((string) preg_replace("/[ \t]+/", ' ', $value)), 0, 2000);
    }

    /** Spreadsheet apps must not run a cell as a formula. */
    public static function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) && ! preg_match('/^-?\d/', $value) ? "'".$value : $value;
    }

    /**
     * Delivers an mPDF document (protect it first with protectMpdf()).
     *
     * @param array<string, mixed> $meta
     * @param array<string, string|null> $ctx
     */
    public function finishMpdf(Mpdf $mpdf, array $ctx, string $fileName, array $meta = []): never
    {
        $fileName = self::fileName($fileName, 'pdf');
        if ($ctx['password'] === null) {
            $temp = $this->tempFile();
            $mpdf->Output($temp, Destination::FILE);
            $this->record($ctx, $fileName, null, null, $meta);
            throw new HttpResponseException($this->download($temp, $fileName, true));
        }
        $path = $this->storagePath($ctx['id'].'.pdf');
        $mpdf->Output($path, Destination::FILE);
        $this->record($ctx, $fileName, $path, (string) hash_file('sha256', $path), $meta);
        throw new HttpResponseException($this->ready($ctx, $fileName));
    }

    /**
     * Delivers a finished Excel / CSV file ($temp is removed).
     *
     * @param array<string, mixed> $meta
     * @param array<string, string|null> $ctx
     */
    public function finishFile(array $ctx, string $temp, string $fileName, array $meta = []): never
    {
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) ?: $ctx['format'];
        $fileName = self::fileName($fileName, $extension);
        if ($ctx['password'] === null) {
            $this->record($ctx, $fileName, null, (string) hash_file('sha256', $temp), $meta);
            throw new HttpResponseException($this->download($temp, $fileName, true));
        }
        if (! class_exists(ZipArchive::class) || ! defined('ZipArchive::EM_AES_256')) {
            @unlink($temp);
            throw new HttpResponseException(response('This server cannot create password-protected ZIP files (PHP zip with AES support is required). Ask your administrator, or export as PDF.', 500));
        }
        $zipName = preg_replace('/\.[a-z0-9]+$/i', '', $fileName).'.zip';
        $path = $this->storagePath($ctx['id'].'.zip');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true || ! $zip->addFile($temp, $fileName)
            || ! $zip->setEncryptionName($fileName, ZipArchive::EM_AES_256, $ctx['password']) || ! $zip->close()) {
            @unlink($temp);
            throw new HttpResponseException(response('The protected ZIP file could not be created.', 500));
        }
        @unlink($temp);
        $this->record($ctx, $zipName, $path, (string) hash_file('sha256', $path), $meta + ['inner_file' => $fileName]);
        throw new HttpResponseException($this->ready($ctx, $zipName, $fileName));
    }

    /** A new empty temporary file in the private exports folder. */
    public function tempFile(): string
    {
        foreach ([self::storageRoot().'/private/exports/tmp', sys_get_temp_dir()] as $directory) {
            if ((is_dir($directory) || @mkdir($directory, 0770, true)) && is_writable($directory)) {
                if ($file = @tempnam($directory, 'hrx')) {
                    return $file;
                }
            }
        }
        throw new RuntimeException('No writable folder for export files (storage/private/exports).');
    }

    /**
     * The download of a locked file from the "Export ready" page: only its creator, within 24 hours
     * (legacy include/export-download.php).
     */
    public function downloadLocked(string $id, string $userId): Response
    {
        $export = preg_match('/^EXP-\d{6}-[A-Z0-9]{4}$/', $id)
            ? Db::one('SELECT * FROM report_exports WHERE export_id = ? AND expires_at > ?', [$id, CarbonImmutable::now()->format('Y-m-d H:i:s')])
            : null;
        if (! $export || $export['exported_by'] !== $userId) {
            return response('This download link has expired or belongs to someone else. Export the report again.', 404);
        }
        $file = $export['file_path'] ? self::storageRoot().'/'.ltrim((string) $export['file_path'], '/\\') : '';
        if ($file === '' || ! is_file($file)) {
            return response('This file is no longer on the server. Export the report again.', 410);
        }
        Db::exec('UPDATE report_exports SET download_count = download_count + 1, last_downloaded_at = ? WHERE export_id = ?', [CarbonImmutable::now()->format('Y-m-d H:i:s'), $id]);
        $this->audit->log('export.'.$export['report_key'].'.download', ['export_id' => $id, 'file' => $export['file_name']], [
            'module' => 'export', 'description' => 'Downloaded '.$export['report_label'].' · '.$id,
        ]);

        return $this->download($file, (string) $export['file_name'], false);
    }

    /** Removes locked files whose 24 hours are over (the register rows stay). */
    public function cleanup(): void
    {
        try {
            $now = CarbonImmutable::now()->format('Y-m-d H:i:s');
            foreach (Db::all('SELECT export_id, file_path FROM report_exports WHERE file_path IS NOT NULL AND expires_at < ? LIMIT 200', [$now]) as $row) {
                $file = self::storageRoot().'/'.ltrim((string) $row['file_path'], '/\\');
                if (is_file($file)) {
                    @unlink($file);
                }
                Db::exec('UPDATE report_exports SET file_path = NULL WHERE export_id = ?', [$row['export_id']]);
            }
            // Stray files (left by an interrupted export) older than the download window.
            foreach (glob(self::storageRoot().'/private/exports/*/*') ?: [] as $file) {
                if (is_file($file) && filemtime($file) < time() - self::HOURS * 3600) {
                    @unlink($file);
                }
            }
        } catch (Throwable $error) {
            Log::warning('Export cleanup failed: '.$error->getMessage());
        }
    }

    /** The data folder (the legacy app_storage_path()): file_path in report_exports is relative to it. */
    public static function storageRoot(): string
    {
        return rtrim((string) config('filesystems.disks.data.root', storage_path()), '/\\');
    }

    public static function pdfTempDirectory(): string
    {
        $directory = storage_path('framework/cache/mpdf');
        if (! is_dir($directory) && ! mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('The PDF cache directory could not be created.');
        }

        return $directory;
    }

    private static function fileName(string $name, string $extension): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) preg_replace('/\.[A-Za-z0-9]+$/', '', $name)) ?: 'export';

        return substr($base, 0, 150).'.'.$extension;
    }

    private function storagePath(string $file): string
    {
        $directory = self::storageRoot().'/private/exports/'.CarbonImmutable::now()->format('Ym');
        if (! is_dir($directory) && ! @mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('The export folder storage/private/exports is not writable.');
        }

        return $directory.'/'.$file;
    }

    private function download(string $path, string $name, bool $deleteAfter): Response
    {
        $type = self::TYPES[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? 'application/octet-stream';

        return response()->download($path, str_replace('"', '', $name), [
            'Content-Type' => $type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend($deleteAfter);
    }

    /**
     * Saves the export register row and the audit trail entry.
     *
     * @param array<string, mixed> $meta
     * @param array<string, string|null> $ctx
     */
    private function record(array $ctx, string $fileName, ?string $path, ?string $sha256, array $meta): void
    {
        $root = self::storageRoot();
        $relative = $path ? ltrim(str_starts_with($path, $root) ? substr($path, strlen($root)) : $path, '/\\') : null;
        $now = CarbonImmutable::now();
        try {
            Query::table('report_exports')->insert([
                'export_id' => $ctx['id'], 'report_key' => $ctx['key'], 'report_label' => mb_substr($ctx['label'], 0, 150), 'format' => $ctx['format'],
                'protection' => $ctx['level'], 'password_encrypted' => $ctx['password'] !== null ? $this->crypto->encrypt($ctx['password']) : null,
                'file_name' => $fileName, 'file_path' => $relative, 'file_sha256' => $sha256, 'row_count' => $meta['rows'] ?? null,
                'filters' => ! empty($meta['filters']) ? json_encode($meta['filters'], JSON_UNESCAPED_UNICODE) : null,
                'page' => $meta['page'] ?? ltrim(request()->path(), '/'), 'exported_by' => $ctx['user_id'], 'exported_by_name' => mb_substr($ctx['by'], 0, 150),
                'ip_address' => request()->ip(), 'created_at' => $now->format('Y-m-d H:i:s'), 'expires_at' => $now->addHours(self::HOURS)->format('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $error) {
            if ($path) {
                @unlink($path);
            }
            Log::error('Export register failed: '.$error->getMessage());
            throw new HttpResponseException(response('The export could not be registered. Ask your administrator to import database/migrations/20261124_export_protection.sql.', 500));
        }
        $this->audit->log('export.'.$ctx['key'].'.'.$ctx['format'], [
            'export_id' => $ctx['id'], 'report' => $ctx['key'], 'format' => $ctx['format'], 'protection' => $ctx['level'],
            'rows' => $meta['rows'] ?? null, 'filters' => $meta['filters'] ?? [], 'file' => $fileName,
        ], [
            'module' => 'export',
            'description' => 'Exported '.$ctx['label'].' ('.strtoupper($ctx['format']).(isset($meta['rows']) ? ', '.$meta['rows'].' rows' : '')
                .', '.strtolower(self::LEVELS[$ctx['level'] ?? 'none'] ?? '').') · '.$ctx['id'],
        ]);
    }

    /**
     * The "Export ready" page: the one-time password (shown once) and the download button.
     *
     * @param array<string, string|null> $ctx
     */
    private function ready(array $ctx, string $fileName, ?string $innerFile = null): Response
    {
        return response()->view('exports.ready', [
            'ctx' => $ctx, 'fileName' => $fileName, 'inner' => $innerFile !== null ? strtoupper(pathinfo($innerFile, PATHINFO_EXTENSION)) : null,
            'download' => '/include/export-download.php?id='.rawurlencode($ctx['id']), 'hours' => self::HOURS,
        ])->withHeaders(['Cache-Control' => 'private, no-store', 'X-Frame-Options' => 'DENY']);
    }

    /** Where the step-up page returns to: this GET address (a posted export starts again from its page). */
    private function returnTo(Request $request): string
    {
        if ($request->isMethod('get')) {
            return $request->getRequestUri();
        }
        $referer = (string) $request->headers->get('referer', '');
        $path = $referer !== '' ? (string) parse_url($referer, PHP_URL_PATH) : '';

        return $path !== '' ? $path.(($q = parse_url($referer, PHP_URL_QUERY)) ? '?'.$q : '') : '/';
    }
}
