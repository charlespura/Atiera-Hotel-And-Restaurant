<?php

/**
 * HR4 Diagnostic Scheduling: annual physical exam / executive check-up requests.
 *
 *   1 Submitted            the employee files the request (/hr4/diagnostics/new.php)          → For Approval
 *   2 Approved & Referred  HR approves; the referral slip PDF is made and emailed to the clinic  → Approved - Pending Confirmation
 *                          (HR may instead return it with remarks → Returned; the employee edits and resubmits, or cancels)
 *   3 Endorsed             the clinic confirms: HR confirms the endorsement, reschedules the date
 *                          or moves it to another clinic (the slip is regenerated and re-sent)       → Confirmed / Endorsed
 *   4 Check-up Completed   the employee enters the actual check-up date and uploads the routing slip → Completed
 *   5 HR Billed            HR encodes the clinic's statement of account (SOA)                        → Billed / Closed
 *
 * Tables: diag_branches, diag_packages, diag_requests, diag_request_events; settings live
 * in erp_settings (diag_*). Migration: database/migrations/20261208_diagnostic_scheduling.sql.
 * Guide: docs/diagnostic-scheduling.md.
 */
require_once dirname(__DIR__, 2) . '/Support/system/hr.php';

const DIAG_FOR_APPROVAL = 'For Approval';
const DIAG_PENDING = 'Approved - Pending Confirmation';
const DIAG_ENDORSED = 'Confirmed / Endorsed';
const DIAG_COMPLETED = 'Completed';
const DIAG_BILLED = 'Billed / Closed';
const DIAG_RETURNED = 'Returned';
const DIAG_CANCELLED = 'Cancelled';

/** Statuses in process order (the status filter lists them like this). */
const DIAG_STATUSES = [DIAG_FOR_APPROVAL, DIAG_PENDING, DIAG_ENDORSED, DIAG_COMPLETED, DIAG_BILLED, DIAG_RETURNED, DIAG_CANCELLED];

/** Requests still in progress: an employee may have only one of these at a time. */
const DIAG_OPEN_STATUSES = [DIAG_FOR_APPROVAL, DIAG_PENDING, DIAG_ENDORSED, DIAG_RETURNED];

/** The progress tracker on the request page. */
const DIAG_STEPS = ['Submitted', 'Approved & Referred', 'Endorsed', 'Check-up Completed', 'HR Billed'];

/** Routing slips: the clinic's signed form, usually a scan or a phone photo. */
const DIAG_ROUTING_TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

/** Which tracker step a status has reached (1–5). Returned and Cancelled stay on step 1. */
function diag_step(string $status): int
{
    return match ($status) {
        DIAG_PENDING => 2,
        DIAG_ENDORSED => 3,
        DIAG_COMPLETED => 4,
        DIAG_BILLED => 5,
        default => 1,
    };
}

/** What a status means, in one line (shown under the status filter and in the guide). */
function diag_status_help(string $status): string
{
    return match ($status) {
        DIAG_FOR_APPROVAL => 'Waiting for HR to review it.',
        DIAG_PENDING => 'Approved; the referral slip was sent and the clinic has not confirmed yet.',
        DIAG_ENDORSED => 'The clinic confirmed the schedule. The employee goes for the check-up.',
        DIAG_COMPLETED => 'Check-up done and routing slip uploaded. Waiting for the clinic\'s billing.',
        DIAG_BILLED => 'HR encoded the clinic\'s statement of account. Closed.',
        DIAG_RETURNED => 'Sent back to the employee with remarks or a new proposed date.',
        DIAG_CANCELLED => 'The employee cancelled a returned request.',
        default => '',
    };
}

/* ======================================================================
 * Settings (erp_settings, keys diag_*)
 * ==================================================================== */

function diag_setting(string $key, string $default = ''): string
{
    $value = hr_val('SELECT value FROM erp_settings WHERE setting_key = ?', ['diag_' . $key]);
    return $value === null ? $default : (string) $value;
}

function diag_save_setting(string $key, string $value, string $description = ''): void
{
    hr_exec(
        'INSERT INTO erp_settings (setting_key, value, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)',
        ['diag_' . $key, mb_substr($value, 0, 255), $description]
    );
}

/** Valid addresses from a comma- or semicolon-separated list. */
function diag_email_list(string $value): array
{
    $emails = [];
    foreach (preg_split('/[,;\s]+/', $value) ?: [] as $email) {
        $email = strtolower(trim($email));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $emails[$email] = $email;
        }
    }
    return array_values($emails);
}

/* ======================================================================
 * Rules: Ref #, patient details, package and signatory
 * ==================================================================== */

/**
 * Ref #: DS (Diagnostic Scheduling) + YYMMDD + department code + 7-digit running number, e.g. DS261129HR0000001.
 * The department code is the last part of the department's code ("DEMO-FRO" → "FRO"), letters and digits only.
 */
function diag_ref_no(int $seq, ?string $departmentCode, ?string $date = null): string
{
    $parts = explode('-', strtoupper((string) $departmentCode));
    $code = substr(preg_replace('/[^A-Z0-9]/', '', (string) end($parts)), 0, 5);
    return 'DS' . date('ymd', $date ? strtotime($date) : time()) . ($code !== '' ? $code : 'GEN') . str_pad((string) $seq, 7, '0', STR_PAD_LEFT);
}

/** "Dela Cruz, Juan A." (last name, first name, middle initial). */
function diag_patient_name(array $employee): string
{
    $middle = trim((string) ($employee['middle_name'] ?? ''));
    return trim((string) $employee['last_name']) . ', ' . trim((string) $employee['first_name'])
        . ($middle !== '' ? ' ' . mb_strtoupper(mb_substr($middle, 0, 1)) . '.' : '');
}

/** Whole years between the date of birth and $on (today by default). */
function diag_age(?string $dob, ?string $on = null): ?int
{
    if (!$dob || str_starts_with($dob, '0000')) {
        return null;
    }
    try {
        $age = (new DateTime($dob))->diff(new DateTime($on ?? 'today'))->y;
    } catch (Exception $error) {
        return null;
    }
    return $age > 0 && $age < 120 ? $age : null;
}

/**
 * Package tier from the position: managers and up get the Manager package, supervisors the Supervisor
 * package, everyone else the Staff package. Uses the salary grade (SG-4 and up = manager, SG-3 = supervisor)
 * and the job title, and takes the higher of the two.
 */
function diag_tier(?string $grade, ?string $title): string
{
    $rank = 0;
    if (preg_match('/(\d+)/', (string) $grade, $match)) {
        $number = (int) $match[1];
        $rank = $number >= 4 ? 2 : ($number === 3 ? 1 : 0);
    }
    $title = (string) $title;
    if (preg_match('/\b(manager|director|head|chief|president|executive|general manager)\b/i', $title)) {
        $rank = max($rank, 2);
    } elseif (preg_match('/\b(supervisor|sous chef|captain|team leader|lead)\b/i', $title)) {
        $rank = max($rank, 1);
    }
    return ['Staff', 'Supervisor', 'Manager'][$rank];
}

/** Active package for a tier (falls back to the Staff package, then any active one). */
function diag_package_for_tier(string $tier): ?array
{
    return hr_one("SELECT * FROM diag_packages WHERE is_active = 1 ORDER BY tier = ? DESC, tier = 'Staff' DESC, code LIMIT 1", [$tier]);
}

function diag_packages(bool $activeOnly = true): array
{
    return hr_all('SELECT * FROM diag_packages' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY code');
}

/** Tests of a package, one per line. */
function diag_tests(?string $tests): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $tests) ?: [])));
}

/**
 * Everything the scheduling form fills in from the employee profile, plus what is missing.
 * Returns null when the account has no employee record.
 */
function diag_profile(?string $employeeId): ?array
{
    $employee = hr_employee($employeeId);
    if (!$employee) {
        return null;
    }
    $department = $employee['department_id'] ? hr_one('SELECT code, name FROM departments WHERE department_id = ?', [$employee['department_id']]) : null;
    $profile = [
        'employee_id' => $employee['employee_id'],
        'user_id' => $employee['user_id'],
        'department_id' => $employee['department_id'],
        'department_code' => $department['code'] ?? null,
        'patient_name' => diag_patient_name($employee),
        'age' => diag_age($employee['dob'] ?? null),
        'gender' => (string) ($employee['gender'] ?? ''),
        'position_title' => (string) ($employee['position_title'] ?? ''),
        'position_grade' => (string) ($employee['position_grade'] ?? ''),
        'cost_center' => (string) ($department['name'] ?? ''),
        'mobile' => (string) ($employee['phone'] ?? ''),
        'email' => (string) (($employee['user_email'] ?? '') ?: ($employee['personal_email'] ?? '')),
    ];
    $profile['tier'] = diag_tier($profile['position_grade'], $profile['position_title']);
    $missing = [];
    foreach (['age' => 'date of birth', 'gender' => 'gender', 'position_title' => 'position', 'cost_center' => 'department'] as $field => $label) {
        if ($profile[$field] === null || $profile[$field] === '') {
            $missing[] = $label;
        }
    }
    $profile['missing'] = $missing;
    return $profile;
}

/**
 * Who signs the referral slip: the HR Manager set in Setup. When the HR Manager is the patient, the
 * alternate signatory (the General Manager) signs instead. Returns name, title and the signature image path.
 */
function diag_signatory(array $request): array
{
    $signatoryId = diag_setting('signatory_employee');
    $employee = $signatoryId !== '' ? hr_employee($signatoryId) : null;
    if ($employee && $employee['employee_id'] !== $request['employee_id']) {
        return [
            'name' => trim($employee['first_name'] . ' ' . $employee['last_name']),
            'title' => (string) ($employee['position_title'] ?: 'HR Manager'),
            'signature' => diag_setting('signatory_signature'),
            'alternate' => false,
        ];
    }
    return [
        'name' => diag_setting('alt_signatory_name', 'General Manager'),
        'title' => diag_setting('alt_signatory_title', 'General Manager'),
        'signature' => diag_setting('alt_signature'),
        'alternate' => (bool) $employee,
    ];
}

/* ======================================================================
 * Reading requests and access
 * ==================================================================== */

const DIAG_REQUEST_SELECT = "SELECT r.*, b.code AS branch_code, b.name AS branch_name, b.email AS branch_email, b.address AS branch_address,
            b.contact_no AS branch_contact, p.code AS package_code, p.name AS package_name, p.tests AS package_tests,
            e.user_id, d.code AS department_code
       FROM diag_requests r
       JOIN diag_branches b ON b.branch_id = r.branch_id
       JOIN employees e ON e.employee_id = r.employee_id
       LEFT JOIN diag_packages p ON p.package_id = r.package_id
       LEFT JOIN departments d ON d.department_id = r.department_id";

function diag_request(?string $requestId): ?array
{
    return $requestId ? hr_one(DIAG_REQUEST_SELECT . ' WHERE r.request_id = ?', [$requestId]) : null;
}

function diag_request_by_ref(string $ref): ?array
{
    return hr_one(DIAG_REQUEST_SELECT . ' WHERE r.ref_no = ?', [strtoupper($ref)]);
}

/** The employee's own request, or one their approver / billing permission covers. */
function diag_can_view(array $request): bool
{
    $target = hr_target($request);
    return ($request['employee_id'] === ($_SESSION['employee_id'] ?? null) && hr_can('diagnostic.request'))
        || hr_can('diagnostic.approve', $target) || hr_can('diagnostic.bill', $target);
}

function diag_is_mine(array $request): bool
{
    return !empty($_SESSION['employee_id']) && $request['employee_id'] === $_SESSION['employee_id'];
}

/** SQL condition for the requests list: own requests plus what the approve / bill scopes cover. Alias r. */
function diag_list_scope(): array
{
    $conditions = ['r.employee_id = ?'];
    $params = [$_SESSION['employee_id'] ?? ''];
    foreach (['diagnostic.approve', 'diagnostic.bill'] as $permission) {
        if (hr_can($permission)) {
            [$where, $more] = hr_scope_filter($permission, 'r');
            $conditions[] = $where;
            array_push($params, ...$more);
        }
    }
    return ['(' . implode(' OR ', $conditions) . ')', $params];
}

function diag_events(string $requestId): array
{
    return hr_all("SELECT ev.*, COALESCE(NULLIF(TRIM(CONCAT(e.first_name, ' ', e.last_name)), ''), u.username) AS actor
                     FROM diag_request_events ev
                     LEFT JOIN employees e ON e.user_id = ev.actor_id
                     LEFT JOIN users u ON u.user_id = ev.actor_id
                    WHERE ev.request_id = ? ORDER BY ev.created_at, ev.event_id", [$requestId]);
}

/** One history line, and the "Latest remarks / audit note" when $latest is true. */
function diag_log(string $requestId, string $action, ?string $note, bool $latest = true): void
{
    $note = $note !== null ? mb_substr($note, 0, 500) : null;
    hr_exec(
        'INSERT INTO diag_request_events (event_id, request_id, action, note, actor_id) VALUES (?, ?, ?, ?, ?)',
        [hr_uuid(), $requestId, $action, $note, $_SESSION['user_id'] ?? null]
    );
    if ($latest && $note !== null && $note !== '') {
        hr_exec('UPDATE diag_requests SET latest_note = ? WHERE request_id = ?', [$note, $requestId]);
    }
}

/** Bell (and email, per the person's preferences) message to the employee who filed the request. */
function diag_notify_patient(array $request, string $title, string $message, bool $needsAction = false): void
{
    if (!empty($request['user_id'])) {
        hr_notify('employee', $request['user_id'], null, 'diag_requests', $request['request_id'], $title, $message, true, $needsAction);
    }
}

/** Link to a stored file of a request (referral slip or routing slip), checked by public/hr4/diagnostics/file.php. */
function diag_file_url(array $request, string $which): string
{
    return app_url('/hr4/diagnostics/file.php') . '?' . http_build_query(['id' => $request['request_id'], 'f' => $which]);
}

/* ======================================================================
 * Referral slip (PDF) and the email to the clinic
 * ==================================================================== */

/** Absolute path of a stored signature image, or null. */
function diag_signature_path(string $relative): ?string
{
    if (!preg_match('~^diagnostics/\d{4}/[a-f0-9]{32}\.(jpe?g|png)$~', $relative)) {
        return null;
    }
    $path = hr_private_path($relative);
    return is_file($path) ? $path : null;
}

/** HTML of the referral slip (also used for the on-screen preview test). */
function diag_referral_html(array $request, array $signatory): string
{
    $e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $logo = app_public_path('/picture/logo2.png');
    $signature = diag_signature_path((string) $signatory['signature']);
    $tests = '';
    foreach (diag_tests($request['package_tests'] ?? '') as $test) {
        $tests .= '<li>' . $e($test) . '</li>';
    }
    $billTo = diag_setting('bill_to', 'ATIERA Hotel & Restaurant');
    return '<style>
        body { font-family: dejavusans, sans-serif; color: #111; font-size: 9.5pt; }
        .head { text-align: center; border-bottom: 2px solid #1f3a63; padding-bottom: 6px; margin-bottom: 10px; }
        .head h1 { font-size: 13pt; margin: 2px 0 0; letter-spacing: 1px; }
        .head p { margin: 0; font-size: 9pt; color: #1f3a63; font-weight: bold; letter-spacing: 2px; }
        table.info { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.info td { padding: 3px 2px; vertical-align: bottom; }
        .line { border-bottom: 1px solid #333; font-weight: bold; }
        .label { color: #444; white-space: nowrap; padding-left: 6px; }
        .package { margin: 6px 0 4px; font-weight: bold; font-size: 10.5pt; }
        ul { margin: 0 0 6px 0; padding-left: 16px; }
        li { margin: 1px 0; }
        .note { font-size: 8.5pt; color: #333; border: 1px solid #ccc; padding: 6px; margin-top: 8px; }
        .sign { margin-top: 14px; text-align: right; }
        .sign img { height: 38px; }
        .sign-line { border-top: 1px solid #333; width: 55%; margin-left: 45%; padding-top: 3px; }
        .small { font-size: 7.5pt; color: #666; }
      </style>
      <div class="head">' . (is_file($logo) ? '<img src="' . $e($logo) . '" style="height:34px"><br>' : '')
        . '<h1>' . $e(strtoupper($billTo)) . '</h1><p>DIAGNOSTIC CHECK-UP REFERRAL SLIP</p></div>
      <table class="info">
        <tr><td class="label" width="16%">Ref #</td><td class="line" width="44%">' . $e($request['ref_no']) . '</td><td class="label" width="12%">Date</td><td class="line" width="28%">' . $e(date('M j, Y', strtotime($request['schedule_date']))) . '</td></tr>
        <tr><td class="label">Branch</td><td class="line" colspan="3">' . $e($request['branch_name']) . '</td></tr>
        <tr><td class="label">Name</td><td class="line">' . $e($request['patient_name']) . '</td><td class="label">Age</td><td class="line">' . (int) $request['age'] . '</td></tr>
        <tr><td class="label">Gender</td><td class="line">' . $e($request['gender']) . '</td><td class="label">Position</td><td class="line">' . $e($request['position_title']) . '</td></tr>
        <tr><td class="label">Cost center</td><td class="line" colspan="3">' . $e($request['cost_center']) . '</td></tr>
      </table>
      <div class="package">[X] ' . $e(strtoupper((string) $request['package_name'])) . '</div>
      <ul>' . $tests . '</ul>
      <div class="note">Kindly bill to <strong>' . $e($billTo) . '</strong>, quoting Ref # ' . $e($request['ref_no'])
        . '. The employee presents this slip and a company ID. Please return the signed routing slip to the employee after the check-up.</div>
      <div class="sign">Referred by:<br>' . ($signature ? '<img src="' . $e($signature) . '">' : '<br><br>')
        . '<div class="sign-line"><strong>' . $e($signatory['name']) . '</strong><br>' . $e($signatory['title']) . '<br><span class="small">Signature / ' . $e(date('M j, Y')) . '</span></div></div>
      <p class="small">Issued by ATIERA HR on ' . $e(date('M j, Y g:i A')) . '. Questions: ' . $e(implode(', ', diag_email_list(diag_setting('cc_emails')))) . '</p>';
}

/**
 * Make the referral slip PDF for a request (with its current clinic, date and package) and store it privately.
 * Returns [relative path, signatory]. Throws RuntimeException when the PDF cannot be made.
 */
function diag_make_referral(array $request): array
{
    $signatory = diag_signatory($request);
    try {
        require_once APP_ROOT . '/vendor/autoload.php';
        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8', 'format' => 'A5', 'default_font_size' => 9,
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 10, 'margin_bottom' => 10,
            'tempDir' => app_mpdf_temp_dir(),
        ]);
        $mpdf->SetTitle('Referral slip ' . $request['ref_no']);
        $mpdf->SetAuthor('ATIERA HR');
        $mpdf->WriteHTML(diag_referral_html($request, $signatory));
        $relative = 'diagnostics/' . date('Y') . '/' . bin2hex(random_bytes(16)) . '.pdf';
        $target = hr_private_path($relative);
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new RuntimeException('storage/private/hr is not writable');
        }
        $mpdf->Output($target, \Mpdf\Output\Destination::FILE);
    } catch (Throwable $error) {
        error_log('Referral slip failed for ' . ($request['ref_no'] ?? '?') . ': ' . $error->getMessage());
        throw new RuntimeException('The referral slip could not be made. Please try again, or ask the administrator to check storage/private/hr.');
    }
    return [$relative, $signatory];
}

/** Recipients of the referral email: the clinic branch (+ the clinic's corporate inbox), CC HR and the employee. */
function diag_recipients(array $request): array
{
    $to = diag_email_list($request['branch_email'] . ',' . diag_setting('clinic_inbox'));
    $cc = array_values(array_diff(diag_email_list(diag_setting('cc_emails') . ',' . $request['email']), $to));
    return [$to, $cc];
}

/**
 * Email the referral slip to the clinic. $why: 'new' (just approved), 'date' (rescheduled), 'branch' (moved here).
 * On localhost nothing is sent: a "Local dev mode" message links to the slip instead. Returns [sent, to, cc].
 */
function diag_email_referral(array $request, string $relative, string $why = 'new'): array
{
    [$to, $cc] = diag_recipients($request);
    $billTo = diag_setting('bill_to', 'ATIERA Hotel & Restaurant');
    $signatory = diag_signatory($request);
    $e = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    $intro = match ($why) {
        'date' => 'The check-up schedule below has been moved to a new date. The updated referral slip is attached and replaces the earlier one.',
        'branch' => 'The check-up below has been transferred to your branch. Please see the attached referral slip.',
        default => 'Please see the attached referral slip under <strong>' . $e($request['package_name']) . '</strong> for your reference.',
    };
    $subject = 'For ' . $request['package_name'] . ' - ' . mb_strtoupper($request['patient_name']) . ' (' . $billTo . ') · ' . $request['ref_no'];
    $html = '<p>Good day.</p><p>' . $intro . '</p>
        <table style="border-collapse:collapse;font-size:14px">
          <tr><td style="padding:3px 12px 3px 0;color:#555">Ref #</td><td><strong>' . $e($request['ref_no']) . '</strong></td></tr>
          <tr><td style="padding:3px 12px 3px 0;color:#555">Employee</td><td>' . $e($request['patient_name']) . ' · ' . $e($request['position_title']) . '</td></tr>
          <tr><td style="padding:3px 12px 3px 0;color:#555">Schedule</td><td>' . $e(date('l, F j, Y', strtotime($request['schedule_date']))) . '</td></tr>
          <tr><td style="padding:3px 12px 3px 0;color:#555">Branch</td><td>' . $e($request['branch_name']) . '</td></tr>
        </table>
        <p>You can contact ' . $e($request['patient_name']) . ' at ' . $e($request['mobile']) . '.</p>
        <p>Kindly bill to <strong><u>' . $e(strtoupper($billTo)) . '</u></strong> and quote the Ref # on your statement of account.</p>
        <p>Thank you.</p><p>Warm regards,<br><strong>' . $e($signatory['name']) . '</strong><br>' . $e($signatory['title']) . '<br>' . $e($billTo) . '</p>';
    $sent = false;
    if ($to && !hr_is_local()) {
        $sent = hr_send_mail_to($to, $cc, $subject, $html, [hr_private_path($relative) => 'REF-' . $request['ref_no'] . '.pdf']);
    }
    if (!$sent) {
        error_log('Diagnostic referral email not sent for ' . $request['ref_no'] . ' to ' . implode(', ', $to));
        hr_flash(
            'dev',
            'Email to ' . (implode(', ', $to) ?: 'the clinic') . ' was not sent' . (hr_is_local() ? ' (local mode)' : '') . '. Open the referral slip instead:',
            diag_file_url($request, 'referral')
        );
    }
    return [$sent, $to, $cc];
}
