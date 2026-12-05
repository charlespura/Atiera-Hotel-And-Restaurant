<?php
/**
 * Report exports (PDF, Excel, CSV) with a one-time password per file.
 *
 * Every export gets an ID (EXP-YYMMDD-XXXX) that is printed on the file with the name of the
 * person who made it. What happens next depends on the report's protection level, set by an
 * admin on Settings > Export protection (public/user/pdfReportPassword.php):
 *
 *   none      the file downloads straight away (still watermarked and logged)
 *   password  a new random password locks this one file; the "Export ready" page shows it once
 *   confirm   as "password", and the person first re-enters their own login password
 *
 * PDF files are locked with the PDF password itself. Excel and CSV files cannot hold a password
 * that opens them, so they are delivered inside a ZIP locked with AES-256.
 * The password is stored encrypted (HR_DATA_KEY) in report_exports, so an admin can look it up.
 * Locked files stay on the server for 24 hours (storage/private/exports), then are deleted.
 *
 * Usage, from any table page: see hr_export_table(). Pages listed in hr_export_reports() also get
 * PDF / Excel buttons above their tables (public/assets/js/table-export.js).
 * See docs/report-exports.md.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/navigation.php';
require_once APP_ROOT . '/app/Support/env.php';
require_once APP_ROOT . '/app/Support/crypto.php';
require_once APP_ROOT . '/app/Support/audit.php';

date_default_timezone_set('Asia/Manila');

const HR_EXPORT_LEVELS = [
    'none' => 'No password',
    'password' => 'One-time password',
    'confirm' => 'One-time password + confirm identity',
];
const HR_EXPORT_HOURS = 24;

/**
 * Reports that can be exported: key => [label, module, default level, pages with PDF/Excel buttons].
 * The default applies until an admin changes it. Add a page here to give its tables export buttons.
 */
function hr_export_reports(): array
{
    return [
        // HR1: talent acquisition
        'requisitions' => ['Manpower requisitions', 'HR1', 'none', ['recruitment/requisitions.php']],
        'job_postings' => ['Job postings', 'HR1', 'none', ['recruitment/postings.php']],
        'interviews' => ['Interview schedule and scores', 'HR1', 'password', ['applicants/interviews.php']],
        'job_offers' => ['Job offers', 'HR1', 'password', ['applicants/offers.php']],
        'onboarding' => ['Onboarding tasks', 'HR1', 'none', ['onboarding/tasks.php']],
        'pre_employment' => ['Pre-employment requirements', 'HR1', 'password', ['onboarding/requirements.php']],
        'appraisals' => ['Performance appraisals', 'HR1', 'password', ['performance/appraisals.php']],
        'probation' => ['Probation reviews', 'HR1', 'password', ['performance/probation.php']],
        // HR2: talent development
        'competencies' => ['Competency library and gaps', 'HR2', 'none', ['competency/library.php', 'competency/assessments.php']],
        'training_sessions' => ['Training sessions and attendance', 'HR2', 'none', ['training/sessions.php']],
        'succession' => ['Succession plans', 'HR2', 'password', ['succession/plans.php']],
        // HR3: workforce operations
        'attendance_log' => ['Attendance log, exceptions, corrections and absences', 'HR3', 'password', ['timeAndattendance/time.php', 'timeAndattendance/exceptions.php',
            'timeAndattendance/corrections.php', 'timeAndattendance/absenceManagement.php']],
        'attendance_report' => ['Attendance reports (PDF / Excel / CSV buttons)', 'HR3', 'password', []],
        'timesheet_report' => ['Timesheet reports and cut-off checklist', 'HR3', 'password', ['timesheet/timesheet.php', 'timesheet/timesheetReport.php', 'timesheet/cutoff.php']],
        'leave' => ['Leave requests and balances', 'HR3', 'password', ['leave/assignLeave.php', 'leave/leaveBalance.php', 'leave/employeeLeaveBalance.php', 'leave/blackouts.php']],
        'claims' => ['Claims', 'HR3', 'password', ['claims/claimsView.php', 'claims/claims.php']],
        'shifts' => ['Shift schedules and requests', 'HR3', 'none', ['shift/viewShift.php', 'shift/reqShift.php', 'shift/noShift.php', 'shift/publish.php']],
        'shift_report' => ['Shift and schedule reports', 'HR3', 'password', []],
        'overtime' => ['Overtime and official business', 'HR3', 'none', ['overtime/requests.php', 'overtime/officialBusiness.php']],
        // HR4: compensation and HCM
        'employees' => ['Employee masterlist and job history', 'HR4', 'password', ['employee/employee.php', 'employee/jobHistory.php']],
        'payroll' => ['Payroll register', 'HR4', 'confirm', ['payroll/periods.php']],
        'remittances' => ['Government remittances (SSS, PhilHealth, Pag-IBIG, BIR 1601-C, alphalist)', 'HR4', 'confirm', ['payroll/remittances.php']],
        'loans' => ['Loans and cash advances', 'HR4', 'password', ['loans/requests.php']],
        'service_charge' => ['Service charge sharing', 'HR4', 'password', ['payroll/serviceCharge.php']],
        'compensation' => ['Salary grades and adjustments', 'HR4', 'confirm', ['compensation/grades.php', 'compensation/adjustments.php']],
        'benefits' => ['Benefit plans and enrollments', 'HR4', 'password', ['benefits/plans.php']],
        'diagnostics' => ['Diagnostic scheduling and SOA ledger (CSV / Excel buttons)', 'HR4', 'password', []],
        'separation' => ['Separations and clearance', 'HR4', 'password', ['separation/requests.php']],
        'analytics' => ['HR analytics', 'HR4', 'none', ['analytics/overview.php']],
        'payslips' => ['My payslips', 'ESS', 'password', ['ess/payslips.php']],
        // Administrative
        'facilities' => ['Facility reservations', 'ADM', 'none', ['administrative/facilities.php']],
        'records' => ['Documents and records register', 'ADM', 'password', ['administrative/records.php']],
        'legal' => ['Contracts, permits and cases', 'ADM', 'password', ['administrative/legal.php']],
        'visitors' => ['Visitor log', 'ADM', 'password', ['administrative/visitors.php']],
        // LOG1 Logistics 1
        'suppliers' => ['Supplier list', 'LOG1', 'none', ['logistics/suppliers.php']],
        'purchase_requests' => ['Purchase requests', 'LOG1', 'none', ['logistics/requests.php']],
        'purchase_orders' => ['Purchase orders and receiving', 'LOG1', 'none', ['logistics/orders.php']],
        'inventory' => ['Stock levels and movements', 'LOG1', 'none', ['logistics/inventory.php']],
        'assets' => ['Asset register and work orders', 'LOG1', 'none', ['logistics/assets.php']],
        'logistics_documents' => ['Logistics documents', 'LOG1', 'none', ['logistics/documents.php']],
        // CORE1 Hotel, CORE2 Restaurant, LOG2 Fleet
        'reservations' => ['Reservations and availability', 'CORE1', 'password', ['hotel/reservations.php']],
        'frontdesk' => ['Arrivals, in-house guests and departures', 'CORE1', 'password', ['hotel/frontdesk.php']],
        'rooms' => ['Room status and rates', 'CORE1', 'none', ['hotel/rooms.php']],
        'housekeeping' => ['Housekeeping tasks', 'CORE1', 'none', ['hotel/housekeeping.php']],
        'guests' => ['Guest list and feedback', 'CORE1', 'password', ['hotel/guests.php']],
        'restaurant_sales' => ['Restaurant orders and sales', 'CORE2', 'none', ['restaurant/pos.php']],
        'menu' => ['Menu, prices and food cost', 'CORE2', 'none', ['restaurant/menu.php']],
        'table_bookings' => ['Table bookings', 'CORE2', 'none', ['restaurant/tables.php']],
        'banquets' => ['Banquets and events', 'CORE2', 'none', ['restaurant/banquets.php']],
        'trips' => ['Vehicle trips', 'LOG2', 'none', ['fleet/trips.php']],
        'vehicles' => ['Vehicles and drivers', 'LOG2', 'none', ['fleet/vehicles.php']],
        'fleet_costs' => ['Fuel and transport costs', 'LOG2', 'none', ['fleet/costs.php']],
        // FIN Financials
        'payables' => ['Supplier bills and payments', 'FIN', 'password', ['financials/payables.php']],
        'receivables' => ['Invoices, collections and customers', 'FIN', 'password', ['financials/receivables.php']],
        'ledger' => ['Journal and general ledger', 'FIN', 'password', ['financials/ledger.php']],
        'budgets' => ['Budgets', 'FIN', 'password', ['financials/budgets.php']],
        'financial_reports' => ['Financial statements and tax reports', 'FIN', 'confirm', ['financials/reports.php']],
        // System
        'executive_dashboard' => ['Owner / GM dashboard tables', 'SYS', 'password', ['executive/dashboard.php']],
        'user_accounts' => ['User accounts and roles', 'SYS', 'password', ['rbac/assignments.php', 'user/userProfile.php']],
        'sign_in_log' => ['Sign-in log', 'SYS', 'password', ['user/userLog.php']],
        'audit_trail' => ['Audit trail', 'SYS', 'confirm', []],
    ];
}

/** [key, definition] for a page under public/, or null when it has no export buttons. */
function hr_export_report_for_page(string $page): ?array
{
    foreach (hr_export_reports() as $key => $report) {
        if (in_array($page, $report[3], true)) {
            return [$key, $report];
        }
    }
    return null;
}

/* ======================================================================
 * Database (main database, own connection)
 * ==================================================================== */

function hr_export_db(): mysqli
{
    static $db = null;
    if ($db instanceof mysqli) {
        return $db;
    }
    require_once APP_ROOT . '/app/Support/db.php';
    $config = hr_db_config(); // its own connection, so an export never disturbs the page's hr_db()
    $mode = (new mysqli_driver())->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $db = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
        $db->set_charset('utf8mb4');
        $db->query("SET time_zone = '+08:00'");
    } finally {
        mysqli_report($mode);
    }
    return $db;
}

/** Run a prepared statement; throws on errors. Returns rows for SELECT, affected rows otherwise. */
function hr_export_sql(string $sql, array $params = [])
{
    $mode = (new mysqli_driver())->report_mode;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $stmt = hr_export_db()->prepare($sql);
        if ($params) {
            $stmt->bind_param(str_repeat('s', count($params)), ...array_map(static fn ($v) => $v === null ? null : (string) $v, $params));
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $out = $result ? $result->fetch_all(MYSQLI_ASSOC) : $stmt->affected_rows;
        $stmt->close();
        return $out;
    } finally {
        mysqli_report($mode);
    }
}

/** The protection level for a report: the admin's choice, or the default. */
function hr_export_level(string $key): string
{
    $default = hr_export_reports()[$key][2] ?? 'password';
    try {
        $rows = hr_export_sql('SELECT protection FROM report_export_settings WHERE report_key = ?', [$key]);
        $level = $rows[0]['protection'] ?? $default;
    } catch (Throwable $error) {
        $level = $default; // migration not imported yet
    }
    return isset(HR_EXPORT_LEVELS[$level]) ? $level : $default;
}

/** Session form token for export requests (the same token the HR forms use). */
function hr_export_token(): string
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (empty($_SESSION['hr_csrf'])) {
        $_SESSION['hr_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hr_csrf'];
}

/* ======================================================================
 * Starting an export
 * ==================================================================== */

/**
 * Start an export: checks sign-in, asks the person to confirm who they are when the report
 * needs it (this may show a page and stop), and creates the export ID and one-time password.
 */
function hr_export_begin(string $key, string $format, ?string $label = null): array
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (empty($_SESSION['user_id'])) {
        http_response_code(403);
        exit('Sign in to export reports.');
    }
    $format = strtolower($format) === 'excel' ? 'xlsx' : strtolower($format);
    if (!in_array($format, ['pdf', 'xlsx', 'csv'], true)) {
        http_response_code(400);
        exit('Unknown export format.');
    }
    if (random_int(1, 20) === 1) {
        hr_export_cleanup();
    }
    $level = hr_export_level($key);
    if ($level === 'confirm') {
        hr_export_require_identity($label ?? (hr_export_reports()[$key][0] ?? 'Report'));
    }
    $actor = app_audit_actor();
    return [
        'id' => 'EXP-' . date('ymd') . '-' . hr_export_random(4),
        'key' => $key,
        'label' => $label ?? (hr_export_reports()[$key][0] ?? 'Report'),
        'format' => $format,
        'level' => $level,
        'password' => $level === 'none' ? null : hr_export_random(12, true),
        'user_id' => (string) $_SESSION['user_id'],
        'by' => $actor['name'] ?: ($_SESSION['username'] ?? 'Unknown'),
        'role' => $actor['role'],
        'at' => date('M j, Y g:i A'),
    ];
}

/** Random text without look-alike characters (0/O, 1/I/L). Grouped as XXXX-XXXX-XXXX when asked. */
function hr_export_random(int $length, bool $grouped = false): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $text = '';
    for ($i = 0; $i < $length; $i++) {
        $text .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $grouped ? implode('-', str_split($text, 4)) : $text;
}

/**
 * "Confirm it's you": the person re-enters their login password (valid for 10 minutes).
 * The form posts the original request again, so it works for links and for form exports.
 */
function hr_export_require_identity(string $label): void
{
    $confirmedAt = (int) ($_SESSION['hr_export_confirmed_at'] ?? 0);
    if ($confirmedAt > time() - 600) {
        unset($_POST['_export_password']);
        return;
    }
    $error = '';
    if (isset($_POST['_export_password'])) {
        $attempts = array_filter((array) ($_SESSION['hr_export_confirm_failures'] ?? []), static fn ($t) => $t > time() - 900);
        if (count($attempts) >= 5) {
            $error = 'Too many wrong passwords. Wait 15 minutes and try again.';
        } else {
            $rows = hr_export_sql('SELECT password_hash FROM users WHERE user_id = ? AND is_active = 1', [$_SESSION['user_id']]);
            if ($rows && password_verify((string) $_POST['_export_password'], (string) $rows[0]['password_hash'])) {
                $_SESSION['hr_export_confirmed_at'] = time();
                unset($_SESSION['hr_export_confirm_failures'], $_POST['_export_password']);
                app_audit('export.identity.confirm', ['module' => 'export', 'description' => 'Confirmed identity to export ' . $label]);
                return;
            }
            $attempts[] = time();
            $_SESSION['hr_export_confirm_failures'] = array_values($attempts);
            app_audit('export.identity.failed', ['module' => 'export', 'status' => 'failed', 'description' => 'Wrong password while confirming identity to export ' . $label]);
            $error = 'That password is not correct.';
        }
    }
    $hidden = '';
    $fields = $_POST;
    unset($fields['_export_password']);
    $flatten = static function (array $data, string $prefix = '') use (&$flatten, &$hidden): void {
        foreach ($data as $name => $value) {
            $field = $prefix === '' ? (string) $name : $prefix . '[' . $name . ']';
            if (is_array($value)) {
                $flatten($value, $field);
            } else {
                $hidden .= '<input type="hidden" name="' . htmlspecialchars($field, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $value, ENT_QUOTES) . '">';
            }
        }
    };
    $flatten($fields);
    $action = htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? ''), ENT_QUOTES);
    $GLOBALS['hr3_audit_named'] = ($GLOBALS['hr3_audit_named'] ?? 0) + 1; // showing the form changes nothing
    hr_export_page('Confirm it\'s you', '
      <h1>Confirm it\'s you</h1>
      <p><strong>' . htmlspecialchars($label) . '</strong> contains sensitive data. Enter your login password to continue.
         You will not be asked again for 10 minutes.</p>
      ' . ($error !== '' ? '<p class="export-error" role="alert">' . htmlspecialchars($error) . '</p>' : '') . '
      <form method="post" action="' . $action . '">' . $hidden . '
        <label class="hr-field"><span>Your login password</span>
          <input type="password" name="_export_password" autocomplete="current-password" required autofocus></label>
        <div class="export-actions"><button class="ui-button ui-button-primary" type="submit">Continue</button>
          <button class="ui-button ui-button-secondary" type="button" onclick="window.close(); history.back();">Cancel</button></div>
      </form>');
    exit;
}

/* ======================================================================
 * Building files
 * ==================================================================== */

/** A new mPDF document with the export watermark (and password, when the report has one). */
function hr_export_mpdf(array $ctx, bool $landscape = false): \Mpdf\Mpdf
{
    require_once APP_ROOT . '/vendor/autoload.php';
    $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8', 'format' => $landscape ? 'A4-L' : 'A4', 'default_font_size' => 9,
        'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 14,
        'tempDir' => app_mpdf_temp_dir(),
    ]);
    hr_export_protect_mpdf($mpdf, $ctx);
    return $mpdf;
}

/**
 * Watermark and lock an mPDF document. Call it before WriteHTML(), so every page gets the
 * watermark (also used by the older report pages that create their own mPDF object).
 */
function hr_export_protect_mpdf(\Mpdf\Mpdf $mpdf, array $ctx): void
{
    $mpdf->SetTitle($ctx['label']);
    $mpdf->SetAuthor($ctx['by']);
    $mpdf->SetCreator('ATIERA Hotel & Restaurant');
    $mpdf->SetSubject('Confidential · ' . $ctx['id']);
    $mpdf->SetWatermarkText('CONFIDENTIAL · ' . $ctx['id'] . ' · ' . $ctx['by'], 0.07);
    $mpdf->watermark_font = 'dejavusans';
    $mpdf->showWatermarkText = true;
    if ($ctx['password'] !== null) {
        // Anyone with the password can open, read and print; the owner password stays unknown.
        $mpdf->SetProtection(['print', 'print-highres', 'copy'], $ctx['password'], bin2hex(random_bytes(16)), 128);
    }
}

/**
 * Export a table as PDF, Excel or CSV and deliver it. Never returns.
 * $columns: list of header labels. $rows: list of row arrays (same order). Cell text may contain new lines.
 * $meta: subtitle (string), filters (label => value), rows_note (string), page (string).
 */
function hr_export_table(array $ctx, string $title, array $columns, array $rows, array $meta = []): void
{
    $columns = array_values(array_map(static fn ($c) => hr_export_text($c), $columns));
    $rows = array_map(static fn ($row) => array_map(static fn ($c) => hr_export_text($c), array_values((array) $row)), $rows);
    $filters = array_filter((array) ($meta['filters'] ?? []), static fn ($v) => is_scalar($v) && trim((string) $v) !== '');
    $filterText = implode(' · ', array_map(static fn ($k, $v) => $k . ': ' . $v, array_keys($filters), $filters));
    $byLine = 'Exported by ' . $ctx['by'] . ($ctx['role'] ? ' (' . $ctx['role'] . ')' : '') . ' on ' . $ctx['at'] . ' · ' . $ctx['id'] . ' · ' . count($rows) . ' rows';
    $fileBase = preg_replace('/[^A-Za-z0-9]+/', '_', $title) . '_' . date('Y-m-d') . '_' . $ctx['id'];
    $meta['rows'] = count($rows);
    $meta['filters'] = $filters;

    if ($ctx['format'] === 'pdf') {
        $mpdf = hr_export_mpdf($ctx, count($columns) > 6);
        $mpdf->SetHTMLFooter('<table width="100%" style="font-size:7.5pt;color:#666"><tr><td>Confidential · ' . htmlspecialchars($ctx['id']) . ' · ' . htmlspecialchars($ctx['by']) . '</td><td align="right">Page {PAGENO} of {nbpg}</td></tr></table>');
        $html = '<style>body{font-family:dejavusans,sans-serif;color:#111}h1{font-size:14pt;margin:0 0 2px}.meta{color:#555;font-size:8pt;margin:0 0 8px}
            table.data{width:100%;border-collapse:collapse;font-size:8pt}table.data th{background:#1f3a63;color:#fff;text-align:left;padding:4px 5px}
            table.data td{border-bottom:1px solid #ddd;padding:4px 5px;vertical-align:top}table.data tr:nth-child(even) td{background:#f5f7fa}</style>'
            . '<h1>' . htmlspecialchars($title) . '</h1>'
            . (!empty($meta['subtitle']) ? '<p class="meta">' . htmlspecialchars((string) $meta['subtitle']) . '</p>' : '')
            . '<p class="meta">' . htmlspecialchars($byLine) . ($filterText !== '' ? '<br>Filters: ' . htmlspecialchars($filterText) : '') . '</p>'
            . '<table class="data" repeat_header="1"><thead><tr>';
        foreach ($columns as $column) {
            $html .= '<th>' . htmlspecialchars($column) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($columns as $index => $unused) {
                $html .= '<td>' . nl2br(htmlspecialchars($row[$index] ?? '')) . '</td>';
            }
            $html .= '</tr>';
        }
        if (!$rows) {
            $html .= '<tr><td colspan="' . max(1, count($columns)) . '">No rows.</td></tr>';
        }
        $html .= '</tbody></table>';
        $mpdf->WriteHTML($html);
        hr_export_finish_mpdf($mpdf, $ctx, $fileBase . '.pdf', $meta);
    }

    $temp = hr_export_temp_file();
    if ($ctx['format'] === 'csv') {
        $out = fopen($temp, 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$title], ',', '"', '');
        fputcsv($out, [$byLine], ',', '"', '');
        if ($filterText !== '') {
            fputcsv($out, ['Filters: ' . $filterText], ',', '"', '');
        }
        fputcsv($out, [], ',', '"', '');
        fputcsv($out, $columns, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map('hr_export_safe_cell', $row), ',', '"', '');
        }
        fclose($out);
        hr_export_finish_file($ctx, $temp, $fileBase . '.csv', $meta);
    }

    require_once APP_ROOT . '/vendor/autoload.php';
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $book->getProperties()->setCreator($ctx['by'])->setTitle($title)->setSubject('Confidential · ' . $ctx['id'])->setCompany('ATIERA');
    $sheet = $book->getActiveSheet();
    $sheet->setTitle(mb_substr(preg_replace('~[\\\\/?*\[\]:]~', ' ', $title), 0, 31));
    $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(max(1, count($columns)));
    $sheet->setCellValueExplicit('A1', $title, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
    $sheet->setCellValueExplicit('A2', $byLine . ' · CONFIDENTIAL', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    $sheet->getStyle('A2')->getFont()->setItalic(true)->getColor()->setRGB('666666');
    $headerRow = 4;
    if ($filterText !== '') {
        $sheet->setCellValueExplicit('A3', 'Filters: ' . $filterText, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $headerRow = 5;
    }
    foreach ($columns as $index => $column) {
        $sheet->setCellValueExplicit([$index + 1, $headerRow], $column, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    }
    $sheet->getStyle("A{$headerRow}:{$last}{$headerRow}")->applyFromArray([
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3A63']],
    ]);
    $line = $headerRow;
    foreach ($rows as $row) {
        $line++;
        foreach ($columns as $index => $unused) {
            $value = $row[$index] ?? '';
            $plain = str_replace(',', '', $value);
            if ($value !== '' && preg_match('/^-?\d{1,15}(\.\d+)?$/', $plain) && !preg_match('/^0\d/', $plain)) {
                $sheet->setCellValueExplicit([$index + 1, $line], (float) $plain, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
            } else {
                $sheet->setCellValueExplicit([$index + 1, $line], $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }
    }
    if ($line > $headerRow) {
        $sheet->getStyle("A" . ($headerRow + 1) . ":{$last}{$line}")->getAlignment()->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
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
    $sheet->freezePane('A' . ($headerRow + 1));
    $sheet->getHeaderFooter()->setOddFooter('&LConfidential · ' . $ctx['id'] . ' · ' . $ctx['by'] . '&RPage &P of &N');
    $sheet->getPageSetup()->setOrientation(count($columns) > 6 ? \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE : \PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT);
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($temp);
    hr_export_finish_file($ctx, $temp, $fileBase . '.xlsx', $meta);
}

/** Mark a workbook built by an older report page: confidential footer and properties on every sheet. */
function hr_export_mark_spreadsheet(\PhpOffice\PhpSpreadsheet\Spreadsheet $book, array $ctx): void
{
    $book->getProperties()->setCreator($ctx['by'])->setLastModifiedBy($ctx['by'])->setSubject('Confidential · ' . $ctx['id'])->setCompany('ATIERA');
    foreach ($book->getAllSheets() as $sheet) {
        $sheet->getHeaderFooter()->setOddFooter('&LConfidential · ' . $ctx['id'] . ' · ' . $ctx['by'] . '&RPage &P of &N');
    }
}

function hr_export_text($value): string
{
    $value = is_scalar($value) ? (string) $value : '';
    $value = preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '';
    return mb_substr(trim(preg_replace("/[ \t]+/", ' ', $value)), 0, 2000);
}

/** Spreadsheet apps must not run a cell as a formula. */
function hr_export_safe_cell(string $value): string
{
    return preg_match('/^[=+\-@\t\r]/', $value) && !preg_match('/^-?\d/', $value) ? "'" . $value : $value;
}

/* ======================================================================
 * Delivering files
 * ==================================================================== */

/** Deliver an mPDF document (protect it first with hr_export_protect_mpdf()). Never returns. */
function hr_export_finish_mpdf(\Mpdf\Mpdf $mpdf, array $ctx, string $fileName, array $meta = []): void
{
    $fileName = hr_export_file_name($fileName, 'pdf');
    if ($ctx['password'] === null) {
        hr_export_record($ctx, $fileName, null, null, $meta);
        hr_export_clear_buffers();
        $mpdf->Output($fileName, \Mpdf\Output\Destination::DOWNLOAD);
        exit;
    }
    $path = hr_export_storage_path($ctx['id'] . '.pdf');
    $mpdf->Output($path, \Mpdf\Output\Destination::FILE);
    hr_export_record($ctx, $fileName, $path, hash_file('sha256', $path), $meta);
    hr_export_ready($ctx, $fileName);
}

/** Deliver a finished Excel/CSV file (a temporary path that this function removes). Never returns. */
function hr_export_finish_file(array $ctx, string $temp, string $fileName, array $meta = []): void
{
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) ?: $ctx['format'];
    $fileName = hr_export_file_name($fileName, $extension);
    if ($ctx['password'] === null) {
        hr_export_record($ctx, $fileName, null, hash_file('sha256', $temp), $meta);
        hr_export_send($temp, $fileName);
        @unlink($temp);
        exit;
    }
    if (!class_exists('ZipArchive') || !defined('ZipArchive::EM_AES_256')) {
        @unlink($temp);
        http_response_code(500);
        exit('This server cannot create password-protected ZIP files (PHP zip with AES support is required). Ask your administrator, or export as PDF.');
    }
    $zipName = preg_replace('/\.[a-z0-9]+$/i', '', $fileName) . '.zip';
    $path = hr_export_storage_path($ctx['id'] . '.zip');
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true || !$zip->addFile($temp, $fileName)
        || !$zip->setEncryptionName($fileName, ZipArchive::EM_AES_256, $ctx['password']) || !$zip->close()) {
        @unlink($temp);
        http_response_code(500);
        exit('The protected ZIP file could not be created.');
    }
    @unlink($temp);
    hr_export_record($ctx, $zipName, $path, hash_file('sha256', $path), $meta + ['inner_file' => $fileName]);
    hr_export_ready($ctx, $zipName, $fileName);
}

function hr_export_file_name(string $name, string $extension): string
{
    $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', preg_replace('/\.[A-Za-z0-9]+$/', '', $name)) ?: 'export';
    return substr($base, 0, 150) . '.' . $extension;
}

/** A new empty temporary file inside storage/ (the web server's system temp folder may not be writable). */
function hr_export_temp_file(): string
{
    foreach ([app_storage_path('private/exports/tmp'), sys_get_temp_dir()] as $directory) {
        if ((is_dir($directory) || @mkdir($directory, 0770, true)) && is_writable($directory)) {
            $file = @tempnam($directory, 'hrx');
            if ($file) {
                return $file;
            }
        }
    }
    throw new RuntimeException('No writable folder for export files (storage/private/exports).');
}

function hr_export_storage_path(string $file): string
{
    $directory = app_storage_path('private/exports/' . date('Ym'));
    if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
        throw new RuntimeException('The export folder storage/private/exports is not writable.');
    }
    return $directory . '/' . $file;
}

function hr_export_clear_buffers(): void
{
    while (ob_get_level() > 0) {
        ob_end_clean(); // the page-response buffer is for HTML documents only
    }
}

function hr_export_send(string $path, string $downloadName): void
{
    hr_export_clear_buffers();
    $types = ['pdf' => 'application/pdf', 'zip' => 'application/zip', 'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($downloadName, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $downloadName) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
}

/** Save the export register row and the audit trail entry. */
function hr_export_record(array $ctx, string $fileName, ?string $path, ?string $sha256, array $meta): void
{
    $relative = $path ? ltrim(str_replace(app_storage_path(''), '', $path), '/\\') : null;
    try {
        hr_export_sql('INSERT INTO report_exports (export_id, report_key, report_label, format, protection, password_encrypted, file_name, file_path,
                file_sha256, row_count, filters, page, exported_by, exported_by_name, ip_address, created_at, expires_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW() + INTERVAL ' . HR_EXPORT_HOURS . ' HOUR)', [
            $ctx['id'], $ctx['key'], mb_substr($ctx['label'], 0, 150), $ctx['format'], $ctx['level'],
            $ctx['password'] !== null ? hr_encrypt($ctx['password']) : null, $fileName, $relative, $sha256,
            $meta['rows'] ?? null, !empty($meta['filters']) ? json_encode($meta['filters'], JSON_UNESCAPED_UNICODE) : null,
            $meta['page'] ?? app_audit_page(), $ctx['user_id'], mb_substr($ctx['by'], 0, 150), app_audit_ip(),
        ]);
    } catch (Throwable $error) {
        if ($path) {
            @unlink($path);
        }
        error_log('Export register failed: ' . $error->getMessage());
        http_response_code(500);
        exit('The export could not be registered. Ask your administrator to import database/migrations/20261124_export_protection.sql.');
    }
    app_audit('export.' . $ctx['key'] . '.' . $ctx['format'], [
        'module' => 'export',
        'description' => 'Exported ' . $ctx['label'] . ' (' . strtoupper($ctx['format']) . (isset($meta['rows']) ? ', ' . $meta['rows'] . ' rows' : '')
            . ', ' . strtolower(HR_EXPORT_LEVELS[$ctx['level']]) . ') · ' . $ctx['id'],
        'details' => ['export_id' => $ctx['id'], 'report' => $ctx['key'], 'format' => $ctx['format'], 'protection' => $ctx['level'],
            'rows' => $meta['rows'] ?? null, 'filters' => $meta['filters'] ?? [], 'file' => $fileName],
    ]);
}

/** The "Export ready" page: the one-time password (shown once) and the download button. Never returns. */
function hr_export_ready(array $ctx, string $fileName, ?string $innerFile = null): void
{
    $download = app_url('/include/exportDownload.php') . '?id=' . rawurlencode($ctx['id']);
    $zipHelp = $innerFile !== null
        ? '<p class="export-note">The ' . htmlspecialchars(strtoupper(pathinfo($innerFile, PATHINFO_EXTENSION))) . ' file is inside a ZIP locked with AES-256.
           Open it with <strong>7-Zip</strong> or <strong>WinRAR</strong> (Windows), or <strong>The Unarchiver</strong> or <strong>Keka</strong> (Mac).
           The built-in Windows and Mac ZIP tools cannot open AES-locked files.</p>'
        : '<p class="export-note">Any PDF reader asks for this password when the file is opened.</p>';
    hr_export_page('Export ready', '
      <h1>Your export is ready</h1>
      <dl class="hr-kv">
        <dt>Report</dt><dd>' . htmlspecialchars($ctx['label']) . '</dd>
        <dt>Export ID</dt><dd><code>' . htmlspecialchars($ctx['id']) . '</code></dd>
        <dt>File</dt><dd>' . htmlspecialchars($fileName) . '</dd>
      </dl>
      <div class="export-password">
        <span>One-time password for this file</span>
        <strong id="export-password">' . htmlspecialchars($ctx['password']) . '</strong>
        <button class="ui-button ui-button-secondary" type="button" id="copy-password">Copy password</button>
      </div>
      <p class="export-warning">This password is shown only once and opens only this file. Send the file and the password
         <strong>separately</strong> (for example, the file by email and the password by chat or text message).
         If it is lost, an admin can look it up under Settings › Export protection.</p>
      ' . $zipHelp . '
      <div class="export-actions"><a class="ui-button ui-button-primary" href="' . htmlspecialchars($download) . '">Download file</a>
        <button class="ui-button ui-button-secondary" type="button" onclick="window.close(); history.back();">Close</button></div>
      <p class="export-note">The download link works for ' . HR_EXPORT_HOURS . ' hours, only for you.</p>
      <script>document.getElementById("copy-password").addEventListener("click", function () {
        var text = document.getElementById("export-password").textContent, button = this;
        (navigator.clipboard ? navigator.clipboard.writeText(text) : Promise.reject()).then(function () { button.textContent = "Copied"; },
          function () { var r = document.createRange(); r.selectNodeContents(document.getElementById("export-password")); getSelection().removeAllRanges(); getSelection().addRange(r); });
      });</script>');
    exit;
}

/** A small standalone page in the app's theme. */
function hr_export_page(string $title, string $body): void
{
    hr_export_clear_buffers();
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: private, no-store');
    header('X-Frame-Options: DENY');
    $css = app_url('/assets/css/hr-modules.css');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . htmlspecialchars($title) . ' | ATIERA</title>';
    include APP_ROOT . '/resources/views/partials/assets.php';
    echo '<link rel="stylesheet" href="' . htmlspecialchars($css) . '">';
    echo '<style>body{background:var(--app-bg,#f3f6fa);color:var(--text);font-family:inherit;display:flex;justify-content:center;padding:48px 16px}
        .export-box{max-width:560px;width:100%;background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:28px}
        .export-box h1{font-size:22px;font-weight:700;margin:0 0 12px}.export-box p{margin:12px 0;line-height:1.5}
        .export-password{margin:18px 0;padding:16px;border-radius:12px;background:var(--accent-soft);border:1px solid var(--accent);display:grid;gap:10px;justify-items:start}
        .export-password span{font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--muted)}
        .export-password strong{font-family:ui-monospace,Menlo,Consolas,monospace;font-size:26px;letter-spacing:.08em;color:var(--text)}
        .export-warning{padding:12px;border-radius:10px;background:var(--surface-muted)}.export-note{font-size:13px;color:var(--muted)}
        .export-error{color:#b91c1c;font-weight:600}.export-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}
        .export-box .hr-field{display:grid;gap:6px}.export-box input[type=password]{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:8px;background:var(--surface);color:var(--text)}</style>';
    echo '</head><body><main class="export-box">' . $body . '</main></body></html>';
}

/** Remove locked files whose 24 hours are over (the register rows are kept). */
function hr_export_cleanup(): void
{
    try {
        foreach (hr_export_sql('SELECT export_id, file_path FROM report_exports WHERE file_path IS NOT NULL AND expires_at < NOW() LIMIT 200') as $row) {
            $file = app_storage_path((string) $row['file_path']);
            if (is_file($file)) {
                @unlink($file);
            }
            hr_export_sql('UPDATE report_exports SET file_path = NULL WHERE export_id = ?', [$row['export_id']]);
        }
        // Stray files (left by an interrupted export) older than the download window.
        foreach (glob(app_storage_path('private/exports/*/*')) ?: [] as $file) {
            if (is_file($file) && filemtime($file) < time() - HR_EXPORT_HOURS * 3600) {
                @unlink($file);
            }
        }
    } catch (Throwable $error) {
        error_log('Export cleanup failed: ' . $error->getMessage());
    }
}
