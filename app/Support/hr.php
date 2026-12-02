<?php
/**
 * Shared helpers for the HR1 / HR2 / HR4 modules: database, forms, uploads,
 * audit log, notifications, email and the page shell.
 *
 * Protected pages:  require bootstrap/app.php first, then this file.
 * Careers pages:    require app/Support/careers.php (it loads this file).
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/navigation.php';
require_once HR3_ROOT . '/app/Support/rbac.php';
require_once HR3_ROOT . '/app/Support/crypto.php';
require_once HR3_ROOT . '/app/Support/env.php';
require_once HR3_ROOT . '/app/Support/notification_writer.php';

date_default_timezone_set('Asia/Manila');

/* ======================================================================
 * Database: every department's tables live in one database (atiera_db,
 * config/database/connection.php), so queries use plain table names.
 * ==================================================================== */

function hr_db(): mysqli
{
    static $db = null;
    if ($db instanceof mysqli) {
        return $db;
    }
    $hr3DbConfigOnly = true;
    $config = require HR3_ROOT . '/config/database/connection.php';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+08:00'"); // Philippine time, like PHP (Asia/Manila), on any server
    return $db;
}

function hr_q(string $sql, array $params = []): mysqli_stmt
{
    $stmt = hr_db()->prepare($sql);
    if ($params) {
        $types = '';
        $values = [];
        foreach ($params as $value) {
            if (is_bool($value)) {
                $value = (int) $value;
            }
            $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
            $values[] = $value;
        }
        $stmt->bind_param($types, ...$values);
    }
    $stmt->execute();
    return $stmt;
}

function hr_all(string $sql, array $params = []): array
{
    $stmt = hr_q($sql, $params);
    $result = $stmt->get_result();
    $rows = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
    $stmt->close();
    return $rows;
}

function hr_one(string $sql, array $params = []): ?array
{
    $rows = hr_all($sql, $params);
    return $rows[0] ?? null;
}

function hr_val(string $sql, array $params = [])
{
    $row = hr_one($sql, $params);
    return $row ? reset($row) : null;
}

function hr_exec(string $sql, array $params = []): int
{
    $stmt = hr_q($sql, $params);
    $affected = $stmt->affected_rows;
    $stmt->close();
    return $affected;
}

/** Run $fn inside one transaction; roll back and rethrow on any error. */
function hr_tx(callable $fn)
{
    $db = hr_db();
    $db->begin_transaction();
    try {
        $result = $fn($db);
        $db->commit();
        return $result;
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
}

function hr_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function hr_setting(string $key, float $default = 0.0): float
{
    static $settings = null;
    if ($settings === null) {
        $settings = [];
        foreach (hr_all('SELECT setting_key, value FROM payroll_settings') as $row) {
            $settings[$row['setting_key']] = (float) $row['value'];
        }
    }
    return $settings[$key] ?? $default;
}

/* ======================================================================
 * Requests, forms and messages
 * ==================================================================== */

function hr_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function hr_is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed string from POST (or GET when not posting). */
function hr_in(string $key, string $default = ''): string
{
    $source = hr_is_post() ? $_POST : $_GET;
    $value = $source[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function hr_get(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function hr_num(string $key, float $default = 0.0): float
{
    $value = hr_in($key, '');
    return is_numeric($value) ? (float) $value : $default;
}

function hr_date_in(string $key): ?string
{
    $value = hr_in($key);
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value ? $value : null;
}

function hr_csrf_token(): string
{
    if (empty($_SESSION['hr_csrf'])) {
        $_SESSION['hr_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['hr_csrf'];
}

function hr_csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . hr_e(hr_csrf_token()) . '">';
}

/** Stop a POST that does not carry this session's form token. */
function hr_csrf_check(): void
{
    $sent = $_POST['_token'] ?? '';
    if (!is_string($sent) || !hash_equals(hr_csrf_token(), $sent)) {
        http_response_code(400);
        exit('This form expired. Go back, refresh the page and try again.');
    }
}

/** $type: success | info | warning | danger | dev (local-only link). */
function hr_flash(string $type, string $message, ?string $link = null): void
{
    $_SESSION['hr_flash'][] = ['type' => $type, 'message' => $message, 'link' => $link];
}

function hr_render_flashes(): void
{
    $messages = $_SESSION['hr_flash'] ?? [];
    unset($_SESSION['hr_flash']);
    foreach ($messages as $flash) {
        $type = in_array($flash['type'], ['success', 'info', 'warning', 'danger', 'dev'], true) ? $flash['type'] : 'info';
        echo '<div class="hr-alert hr-alert-' . $type . '" role="' . ($type === 'danger' ? 'alert' : 'status') . '">'
            . ($type === 'dev' ? '<strong>Local dev mode:</strong> ' : '') . hr_e($flash['message']);
        if (!empty($flash['link'])) {
            echo ' <a href="' . hr_e($flash['link']) . '" data-native-navigation>' . hr_e($flash['link']) . '</a>';
        }
        echo '</div>';
    }
}

function hr_redirect(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

/** Current page URL (without query) plus the given query values. */
function hr_self(array $query = []): string
{
    $path = strtok($_SERVER['REQUEST_URI'] ?? '', '?') ?: '';
    return $path . ($query ? '?' . http_build_query($query) : '');
}

/** Local development mode, from APP_ENV in .env (never from the Host header). */
function hr_is_local(): bool
{
    return hr3_is_local_env();
}

/** Absolute URL for links sent by email: BASE_URL from .env, never the request's Host header (see hr3_app_origin()). */
function hr_absolute_url(string $path): string
{
    return hr3_app_origin() . hr3_url($path);
}

/* ======================================================================
 * Formatting
 * ==================================================================== */

function hr_money($amount): string
{
    return '₱' . number_format((float) $amount, 2);
}

function hr_date(?string $value, string $format = 'M j, Y'): string
{
    if (!$value || str_starts_with($value, '0000')) {
        return '—';
    }
    $time = strtotime($value);
    return $time ? date($format, $time) : '—';
}

function hr_datetime(?string $value): string
{
    return hr_date($value, 'M j, Y g:i A');
}

const HR_BADGE_TONES = [
    'success' => ['Approved', 'Active', 'Verified', 'Completed', 'Hired', 'Accepted', 'Released', 'Published', 'Cleared', 'Present', 'Ready now', 'Done', 'Regularize', 'Hire', 'Ready', 'Acknowledged', 'Inside',
                  'Accredited', 'Received', 'Paid', 'Posted', 'Matched', 'In use', 'Within budget', 'Good', 'Billed / Closed'],
    'warning' => ['Pending', 'Submitted', 'Due', 'Pending Approval', 'Screening', 'Scheduled', 'Computed', 'Clearance', 'Enrolled', 'Invited', 'Assessment', 'Hold', 'Medium', '1-2 years', 'Required', 'Conflict', 'Expected', 'Filed late', 'Self-review', 'Manager review',
                  'Budget check', 'Pending approval', 'Partially received', 'Partially issued', 'Partially paid', 'Unpaid', 'In progress', 'Under repair', 'Low stock', 'Fair',
                  'For Approval'],
    'danger'  => ['Rejected', 'Declined', 'Terminated', 'Failed', 'Absent', 'Cancelled', 'Expired', 'No-show', 'Withdrawn', 'Returned', 'High', 'Reject', 'Do not regularize', 'Overdue',
                  'Blacklisted', 'Urgent', 'Over budget', 'Out of stock', 'Poor', 'Lost'],
    'info'    => ['New', 'Shortlisted', 'Interview', 'Offer', 'Sent', 'Open', 'Draft', 'Low', '3+ years', 'Goal setting', 'Issued', 'Ordered', 'In storage', 'Repair', 'Preventive',
                  'Approved - Pending Confirmation', 'Confirmed / Endorsed'],
    'purple'  => ['Filled', 'Closed', 'Waived', 'Archived', 'Left', 'Disposed', 'Inactive', 'Void'],
];

function hr_badge(?string $status): string
{
    $status = (string) $status;
    $tone = 'neutral';
    foreach (HR_BADGE_TONES as $name => $values) {
        if (in_array($status, $values, true)) {
            $tone = $name;
            break;
        }
    }
    return '<span class="hr-badge hr-badge-' . $tone . '">' . hr_e($status === '' ? '—' : $status) . '</span>';
}

/** <option> tags for a plain list of values (value = label). */
function hr_options(array $values, $selected = null, bool $blank = false, string $blankLabel = 'Select…'): string
{
    return hr_options_map(array_combine(array_values($values), array_values($values)) ?: [], $selected, $blank, $blankLabel);
}

/** <option> tags for [value => label] (keys may be numeric IDs). */
function hr_options_map(array $values, $selected = null, bool $blank = false, string $blankLabel = 'Select…'): string
{
    $html = $blank ? '<option value="">' . hr_e($blankLabel) . '</option>' : '';
    foreach ($values as $value => $label) {
        $html .= '<option value="' . hr_e($value) . '"' . ((string) $selected === (string) $value ? ' selected' : '') . '>' . hr_e($label) . '</option>';
    }
    return $html;
}

/* ======================================================================
 * People and scope
 * ==================================================================== */

function hr_me(): array
{
    return [
        'user_id' => $_SESSION['user_id'] ?? null,
        'employee_id' => $_SESSION['employee_id'] ?? null,
        'department_id' => $_SESSION['department_id'] ?? null,
        'name' => $_SESSION['user_name'] ?? 'User',
    ];
}

/** One employee with department, position, contract and status names. */
function hr_employee(?string $employeeId): ?array
{
    if (!$employeeId) {
        return null;
    }
    return hr_one(
        "SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name,
                p.title AS position_title, p.grade AS position_grade, c.name AS contract_name, s.name AS status_name,
                u.email AS user_email, u.is_active AS user_active
           FROM employees e
           LEFT JOIN departments d ON d.department_id = e.department_id
           LEFT JOIN positions p ON p.position_id = e.position_id
           LEFT JOIN contract_types c ON c.contract_type_id = e.contract_type_id
           LEFT JOIN employee_statuses s ON s.status_id = e.status
           LEFT JOIN users u ON u.user_id = e.user_id
          WHERE e.employee_id = ?",
        [$employeeId]
    );
}

/** Record owner info for hr_can() checks. */
function hr_target(?array $row, array $assigned = []): array
{
    return [
        'employee_id' => $row['employee_id'] ?? null,
        'department_id' => $row['department_id'] ?? null,
        'assigned_employee_ids' => $assigned,
    ];
}

/**
 * SQL condition limiting rows to what the user's scope for $permission allows.
 * $alias must expose employee_id and department_id columns.
 */
function hr_scope_filter(string $permission, string $alias = 'e'): array
{
    $me = $_SESSION['employee_id'] ?? '';
    switch (hr_scope($permission)) {
        case 'all':
            return ['1 = 1', []];
        case 'department':
            return ["({$alias}.department_id = ? OR {$alias}.employee_id = ?)", [$_SESSION['department_id'] ?? '', $me]];
        case 'own':
            return ["{$alias}.employee_id = ?", [$me]];
        default:
            return ['1 = 0', []];
    }
}

/** Employees the user may pick for $permission (active ones by default). */
function hr_employee_list(?string $permission = null, bool $activeOnly = true): array
{
    [$where, $params] = $permission ? hr_scope_filter($permission) : ['1 = 1', []];
    return hr_all(
        "SELECT e.employee_id, e.employee_code, e.department_id, e.user_id, e.salary_amount,
                CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name, p.title AS position_title
           FROM employees e
           LEFT JOIN departments d ON d.department_id = e.department_id
           LEFT JOIN positions p ON p.position_id = e.position_id
          WHERE $where" . ($activeOnly ? ' AND e.status IN (1, 2)' : '') . '
          ORDER BY e.first_name, e.last_name',
        $params
    );
}

function hr_employee_options(?string $permission = null, $selected = null, bool $activeOnly = true): string
{
    $html = '<option value="">Select employee…</option>';
    foreach (hr_employee_list($permission, $activeOnly) as $row) {
        $label = $row['full_name'] . ' · ' . ($row['department_name'] ?? 'No department');
        $html .= '<option value="' . hr_e($row['employee_id']) . '"' . ((string) $selected === $row['employee_id'] ? ' selected' : '') . '>' . hr_e($label) . '</option>';
    }
    return $html;
}

function hr_department_options($selected = null, bool $blank = true): string
{
    $rows = hr_all('SELECT department_id, name FROM departments ORDER BY name');
    return hr_options_map(array_column($rows, 'name', 'department_id'), $selected, $blank, 'Select department…');
}

function hr_position_options($selected = null, bool $blank = true): string
{
    $rows = hr_all("SELECT p.position_id, CONCAT(p.title, IFNULL(CONCAT(' · ', d.name), '')) AS label
                      FROM positions p LEFT JOIN departments d ON d.department_id = p.department_id
                     ORDER BY p.title");
    return hr_options_map(array_column($rows, 'label', 'position_id'), $selected, $blank, 'Select position…');
}

function hr_contract_type_id(string $name): ?string
{
    return hr_val('SELECT contract_type_id FROM contract_types WHERE name = ? LIMIT 1', [$name]);
}

/* ======================================================================
 * Audit log and the shared ATIERA notification center
 * ==================================================================== */

/**
 * Named audit entry for the HR1/HR2/HR4 pages (see app/Support/audit.php).
 * $options: description, before, after, status (see hr3_audit()).
 */
function hr_audit(string $action, array $details = [], ?string $targetUserId = null, array $options = []): void
{
    require_once HR3_ROOT . '/app/Support/audit.php';
    hr3_audit($action, ['details' => $details, 'target_user_id' => $targetUserId] + $options);
}

/**
 * Show a message in one person's header bell. $role must be 'employee' (with $recipientUserId): notifications
 * are personal; to reach the people who approve or do something, use hr_notify_permission().
 * $needsAction: work waiting for this person; it shows in the bell even if they turned the bell off for the department.
 */
function hr_notify(string $role, ?string $recipientUserId, ?string $departmentId, string $source, string $sourceId, string $title, string $message, bool $alerts = true, bool $needsAction = false): void
{
    try {
        app_notification_write(hr_db(), $role, $recipientUserId, $departmentId, $source, $sourceId, $title, $message, $alerts, $needsAction);
    } catch (Throwable $error) {
        error_log('Notification write failed: ' . $error->getMessage());
    }
}

/**
 * RBAC notification: one personal bell notification for every active user whose permission
 * covers the event: scope "all", or scope "department" when the event is in their department.
 * The person who caused the event is not notified. Returns how many people were notified.
 *
 * Options:
 *   'scope'  => 'department'  only people whose permission is limited to that department (the
 *                             department head), not everyone with company-wide access.
 *   'alerts' => false         bell only: no email or Discord alert.
 *   'once'   => true          skip people who already have this notification (same type and ID),
 *                             so a reminder job can run more than once a day safely.
 *   'action' => false         news, not work waiting for them (default: work, which always shows in the bell
 *                             even if the person turned the bell off for that department).
 */
function hr_notify_permission(string $permission, ?string $departmentId, string $source, string $sourceId, string $title, string $message, array $options = []): int
{
    try {
        $rows = hr_all(
            "SELECT ur.user_id, rp.scope, e.department_id
               FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.permission_id = rp.permission_id AND p.name = ?
               JOIN users u ON u.user_id = ur.user_id AND u.is_active = 1
               LEFT JOIN employees e ON e.user_id = ur.user_id",
            [$permission]
        );
        $onlyScope = $options['scope'] ?? null;
        $recipients = [];
        foreach ($rows as $row) {
            $covers = $row['scope'] === 'all'
                || ($row['scope'] === 'department' && $departmentId !== null && $row['department_id'] === $departmentId);
            if ($covers && ($onlyScope === null || $row['scope'] === $onlyScope) && $row['user_id'] !== ($_SESSION['user_id'] ?? null)) {
                $recipients[$row['user_id']] = true;
            }
        }
        if (!empty($options['once']) && $recipients) {
            $already = hr_all(
                "SELECT DISTINCT recipient_id FROM notifications WHERE source_table = ? AND source_id = ? AND recipient_role = 'employee'",
                [substr($source, 0, 50), substr($sourceId, 0, 100)]
            );
            foreach ($already as $row) {
                unset($recipients[$row['recipient_id']]);
            }
        }
        $alerts = (bool) ($options['alerts'] ?? true);
        $needsAction = (bool) ($options['action'] ?? true);
        foreach (array_slice(array_keys($recipients), 0, 200) as $userId) {
            hr_notify('employee', $userId, $departmentId, $source, $sourceId, $title, $message, $alerts, $needsAction);
        }
        return count($recipients);
    } catch (Throwable $error) {
        error_log('HR permission notification failed: ' . $error->getMessage());
        return 0;
    }
}

/* ======================================================================
 * Email. On localhost nothing is sent: the link is shown on screen instead,
 * the same way the login page's "LOCAL DEV MODE" works.
 * ==================================================================== */

function hr_send_link_email(string $to, string $subject, string $intro, string $buttonLabel, string $url): void
{
    $sent = false;
    if (!hr_is_local()) {
        $sent = hr_send_mail($to, $subject,
            '<p>' . hr_e($intro) . '</p><p><a href="' . hr_e($url) . '" style="display:inline-block;padding:10px 18px;background:#315b99;color:#fff;border-radius:8px;text-decoration:none">'
            . hr_e($buttonLabel) . '</a></p><p style="color:#68758b;font-size:13px">' . hr_e($url) . '</p>');
    }
    if (!$sent) {
        error_log("HR email not sent to $to ($subject): $url");
        hr_flash('dev', "Email to $to was not sent. Use this link instead:", $url);
    }
}

function hr_send_mail(string $to, string $subject, string $html): bool
{
    return hr_send_mail_to([$to], [], $subject, $html);
}

/**
 * Send one email to several people. $attachments: [absolute file path => file name shown in the email].
 * Returns false (and logs why) when mail is not configured or sending fails.
 */
function hr_send_mail_to(array $to, array $cc, string $subject, string $html, array $attachments = []): bool
{
    try {
        require_once HR3_ROOT . '/vendor/autoload.php';
        if (class_exists('Dotenv\\Dotenv')) {
            Dotenv\Dotenv::createImmutable(HR3_ROOT)->safeLoad();
        }
        $host = $_ENV['MAIL_HOST'] ?? getenv('MAIL_HOST');
        $user = $_ENV['MAIL_USERNAME'] ?? getenv('MAIL_USERNAME');
        $pass = $_ENV['MAIL_PASSWORD'] ?? getenv('MAIL_PASSWORD');
        if (!$host || !$user || !$pass) {
            return false;
        }
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) (($_ENV['MAIL_PORT'] ?? getenv('MAIL_PORT')) ?: 587);
        $mail->CharSet = 'UTF-8';
        $mail->setFrom($user, ($_ENV['MAIL_FROM_NAME'] ?? getenv('MAIL_FROM_NAME')) ?: 'ATIERA HR');
        foreach ($to as $address) {
            $mail->addAddress($address);
        }
        foreach ($cc as $address) {
            $mail->addCC($address);
        }
        foreach ($attachments as $path => $name) {
            $mail->addAttachment($path, $name);
        }
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->send();
        return true;
    } catch (Throwable $error) {
        error_log('HR mail failed: ' . $error->getMessage());
        return false;
    }
}

/* ======================================================================
 * Private uploads: storage/private/hr/<folder>/<year>/<random>.<ext>
 * Never under public/. Served only through permission-checked handlers.
 * ==================================================================== */

const HR_UPLOAD_TYPES = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

function hr_private_path(string $relative = ''): string
{
    return HR3_ROOT . '/storage/private/hr' . ($relative === '' ? '' : '/' . ltrim($relative, '/'));
}

/** Validate and store one uploaded file. Returns its relative path. Throws RuntimeException with a user-facing message. */
function hr_store_upload($file, string $folder, array $allowedExtensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'], int $maxBytes = 5242880): string
{
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Please choose a file to upload.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('The upload failed. Please try again.');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('The file is larger than ' . round($maxBytes / 1048576) . ' MB.');
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true) || !isset(HR_UPLOAD_TYPES[$extension])) {
        throw new RuntimeException('Allowed file types: ' . strtoupper(implode(', ', $allowedExtensions)) . '.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, HR_UPLOAD_TYPES[$extension], true)) {
        throw new RuntimeException('The file content does not match its type. Please upload a real ' . strtoupper($extension) . ' file.');
    }
    $folder = preg_replace('/[^a-z]/', '', $folder);
    $relative = $folder . '/' . date('Y') . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
    $target = hr_private_path($relative);
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('Upload storage is not writable. Ask the administrator to check storage/private/hr.');
    }
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save the file. Please try again.');
    }
    return $relative;
}

/** Stream a stored private file. Call only after a permission check. */
function hr_send_private_file(string $relative, string $downloadName): void
{
    if (!preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.(pdf|docx?|jpe?g|png)$~', $relative)) {
        http_response_code(404);
        exit('File not found.');
    }
    $path = hr_private_path($relative);
    if (!is_file($path)) {
        http_response_code(404);
        exit('File not found.');
    }
    $extension = pathinfo($relative, PATHINFO_EXTENSION);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    $inline = in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true);
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) . '.' . $extension;
    while (ob_get_level() > 0) {
        ob_end_clean(); // the page-response buffer is for HTML documents only
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* ======================================================================
 * Page shell for protected module pages.
 * Each page keeps its own <!DOCTYPE html>, <html>, <head> and <body> tags;
 * these helpers fill in the shared parts.
 * ==================================================================== */

/**
 * Module tab bars: module => [label, [[path, label, lucide icon, permissions[], external?], ...]].
 * A tab shows when the user has ANY of its permissions.
 */
function hr_module_tabs_config(): array
{
    return [
        'recruitment' => ['Recruitment', [
            ['/recruitment/requisitions.php', 'Requisitions', 'file-plus', ['recruitment.requisition.create', 'recruitment.requisition.approve']],
            ['/recruitment/postings.php', 'Job postings', 'briefcase', ['recruitment.job.manage']],
            ['/careers/index.php', 'Careers page', 'external-link', ['recruitment.job.manage'], true],
        ]],
        'applicants' => ['Applicants', [
            ['/applicants/pipeline.php', 'Pipeline', 'layers', ['recruitment.application.view']],
            ['/applicants/interviews.php', 'Interviews', 'calendar-check', ['recruitment.interview.schedule', 'recruitment.interview.feedback']],
            ['/applicants/offers.php', 'Offers', 'file-check', ['recruitment.offer.create', 'recruitment.offer.approve']],
        ]],
        'onboarding' => ['Onboarding', [
            ['/onboarding/tasks.php', 'Tasks', 'list-checks', ['onboarding.task.view']],
            ['/onboarding/requirements.php', 'Requirements', 'file-text', ['onboarding.document.verify']],
            ['/onboarding/templates.php', 'Templates', 'settings', ['onboarding.template.manage']],
        ]],
        'performance' => ['Performance', [
            ['/performance/appraisals.php', 'Appraisals', 'clipboard-check', ['performance.review', 'performance.manage']],
            ['/performance/myAppraisal.php', 'My appraisal', 'user-check', ['performance.self']],
            ['/performance/probation.php', 'Probation reviews', 'award', ['probation.review.submit', 'probation.review.approve']],
        ]],
        'recognition' => ['Recognition', [
            ['/recognition/wall.php', 'Recognition wall', 'star', ['recognition.post']],
        ]],
        'competency' => ['Competencies', [
            ['/competency/library.php', 'Library and requirements', 'target', ['competency.manage', 'competency.assess']],
            ['/competency/assessments.php', 'Assessments and gaps', 'list-checks', ['competency.assess']],
        ]],
        'learning' => ['Learning', [
            ['/learning/courses.php', 'Courses', 'book-open', ['learning.course.enroll', 'learning.course.manage']],
            ['/learning/myLearning.php', 'My learning', 'graduation-cap', ['learning.course.enroll']],
        ]],
        'training' => ['Training', [
            ['/training/sessions.php', 'Sessions', 'calendar', ['training.session.manage', 'training.attendance.mark']],
        ]],
        'succession' => ['Succession', [
            ['/succession/plans.php', 'Succession plans', 'trending-up', ['succession.plan.view']],
        ]],
        'ess' => ['Self-Service', [
            ['/ess/home.php', 'Home', 'home', ['ess.profile.update']],
            ['/ess/profileRequests.php', 'Profile requests', 'user', ['ess.profile.update', 'ess.request.approve']],
            ['/ess/documents.php', 'Documents', 'file-text', ['document.request', 'document.manage']],
            ['/ess/payslips.php', 'My payslips', 'wallet', ['payslip.view']],
            ['/loans/myLoans.php', 'My loans', 'hand-coins', ['loan.request']],
            ['/benefits/myBenefits.php', 'My benefits', 'heart', ['benefits.enroll']],
            ['/diagnostics/requests.php', 'Check-ups', 'stethoscope', ['diagnostic.request']],
            ['/performance/myAppraisal.php', 'My appraisal', 'clipboard-check', ['performance.self']],
            ['/employee/governmentIds.php', 'Government IDs', 'shield', ['employee.sensitive.view']],
            ['/ess/resign.php', 'Resignation', 'log-out', ['separation.request']],
        ]],
        // HR3 Workforce, in the order of the flow: plan and publish the roster → clock → exceptions and requests →
        // cut-off → payroll. Every page shows them through hr_shell_open() / hr_module_tabs().
        'shift' => ['Shift and schedule', [
            ['/staffing/planner.php', 'Staffing planner', 'trending-up', ['schedule.manage'], false, ['scope' => 'department']],
            ['/shift/assignShift.php', 'Roster', 'calendar-range', ['schedule.manage'], false, ['scope' => 'department']],
            ['/shift/assignShift.php', 'My schedule', 'calendar-range', ['schedule.view'], false, ['unless' => ['schedule.manage', 'department']]],
            ['/shift/shiftAutoBalance.php', 'Auto-balance', 'scale', ['schedule.manage'], false, ['scope' => 'department']],
            ['/shift/publish.php', 'Publish roster', 'send', ['schedule.manage'], false, ['scope' => 'department']],
            ['/shift/viewShift.php', 'Calendar', 'calendar', ['schedule.manage'], false, ['scope' => 'department']],
            ['/shift/reqShift.php', 'Shift requests', 'repeat', ['schedule.request', 'schedule.manage']],
            ['/shift/addShift.php', 'Shifts', 'plus-circle', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
            ['/shift/reqType.php', 'Request types', 'list-checks', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
            ['/shift/statusType.php', 'Status types', 'badge-check', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
            ['/shift/holiday.php', 'Holidays', 'calendar-heart', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
        ]],
        'attendance' => ['Time and attendance', [
            ['/timeAndattendance/time.php', 'Attendance log', 'clock', ['attendance.view']],
            ['/timeAndattendance/exceptions.php', 'Exceptions', 'triangle-alert', ['attendance.view']],
            ['/timeAndattendance/corrections.php', 'Corrections', 'pencil-line', ['attendance.correction.request', 'attendance.correction.approve']],
            ['/timeAndattendance/absenceManagement.php', 'Absences', 'user-x', ['attendance.view'], false, ['scope' => 'all']],
            ['/timeAndattendance/rules.php', 'Attendance rules', 'sliders-horizontal', ['attendance.correction.approve'], false, ['scope' => 'all', 'configure' => true]],
            ['/timeCheck/setOfficeLocation.php', 'Office location and kiosks', 'map-pin', ['user.manage'], false, ['scope' => 'all', 'configure' => true]],
            ['/timeCheck/clockinPython.php', 'Open the clock-in kiosk', 'scan-face', ['user.manage'], true, ['scope' => 'all', 'configure' => true]],
        ]],
        'leave' => ['Leave management', [
            ['/leave/assignLeave.php', 'Leave requests', 'calendar-plus', ['leave.request', 'leave.approve']],
            ['/leave/calendar.php', 'Leave calendar', 'calendar-days', ['leave.view', 'leave.approve'], false, ['scope' => 'department']],
            ['/leave/leaveBalance.php', 'Credits and leave year', 'scale', ['leave.balance.manage'], false, ['scope' => 'all']],
            ['/leave/leaveBalance.php', 'My balance', 'pie-chart', ['leave.view'], false, ['unless' => ['leave.balance.manage', 'all']]],
            ['/leave/employeeLeaveBalance.php', 'Staff balances', 'users', ['leave.view'], false, ['scope' => 'department']],
            ['/leave/leaveType.php', 'Leave types', 'tag', ['leave.approve'], false, ['scope' => 'department', 'configure' => true]],
            ['/leave/blackouts.php', 'Blackout dates', 'calendar-off', ['leave.approve'], false, ['scope' => 'all', 'configure' => true]],
        ]],
        'overtime' => ['Overtime & OB', [
            ['/overtime/requests.php', 'Overtime requests', 'timer', ['overtime.request', 'overtime.approve']],
            ['/overtime/officialBusiness.php', 'Official business', 'map-pin', ['ob.request', 'ob.approve']],
        ]],
        'timesheet' => ['Timesheet and cut-off', [
            ['/timesheet/timesheet.php', 'Timesheet', 'clock', ['timesheet.view']],
            ['/timesheet/timesheet15day.php', 'Cut-off review', 'calendar-days', ['timesheet.approve'], false, ['scope' => 'department']],
            ['/timesheet/cutoff.php', 'Close the cut-off', 'lock', ['timesheet.approve', 'payroll.run'], false, ['scope' => 'department']],
            ['/timesheet/timesheetReport.php', 'Report', 'bar-chart-2', ['timesheet.view'], false, ['scope' => 'department']],
        ]],
        'claims' => ['Claims and reimbursement', [
            ['/claims/viewAssignClaim.php', 'Claims to review', 'folder-open', ['claims.approve'], false, ['scope' => 'department']],
            ['/claims/viewAssignClaim.php', 'My claims', 'folder-open', ['claims.view'], false, ['unless' => ['claims.approve', 'department']]],
            ['/claims/claims.php?reset=1', 'File a claim', 'file-plus', ['claims.submit', 'claims.approve']],
            ['/claims/claimsView.php', 'Budget summary', 'pie-chart', ['claims.approve'], false, ['scope' => 'department']],
            ['/claims/eventType.php', 'Event types', 'calendar', ['claims.approve'], false, ['scope' => 'department', 'configure' => true]],
            ['/claims/expensesType.php', 'Expense types', 'credit-card', ['claims.approve'], false, ['scope' => 'department', 'configure' => true]],
        ]],
        'administrative' => ['Administrative', [
            ['/administrative/facilities.php', 'Facilities', 'building-2', ['facility.reserve', 'facility.manage']],
            ['/administrative/records.php', 'Documents and records', 'archive', ['records.view', 'records.manage']],
            ['/administrative/legal.php', 'Legal', 'scale', ['legal.view', 'legal.manage']],
            ['/administrative/visitors.php', 'Visitors', 'id-card', ['visitor.register', 'visitor.manage']],
        ]],
        'logistics' => ['Logistics 1', [
            ['/logistics/requests.php', 'Purchase requests', 'clipboard-list', ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order']],
            ['/logistics/orders.php', 'Purchase orders', 'shopping-cart', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
            ['/logistics/suppliers.php', 'Suppliers', 'store', ['supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view']],
            ['/logistics/inventory.php', 'Inventory', 'package', ['inventory.view', 'inventory.request', 'inventory.manage']],
            ['/logistics/assets.php', 'Assets and maintenance', 'wrench', ['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage']],
            ['/logistics/documents.php', 'Documents', 'folder-open', ['logistics.documents.view']],
        ]],
        'hotel' => ['Hotel', [
            ['/hotel/frontdesk.php', 'Front desk', 'concierge-bell', ['frontdesk.manage']],
            ['/hotel/reservations.php', 'Reservations', 'calendar-check', ['reservation.manage']],
            ['/hotel/rooms.php', 'Rooms and rates', 'bed-double', ['room.view', 'room.manage']],
            ['/hotel/housekeeping.php', 'Housekeeping', 'sparkles', ['housekeeping.view', 'housekeeping.manage']],
            ['/hotel/guests.php', 'Guests and feedback', 'users', ['guest.manage']],
            ['/hotel/website.php', 'Website', 'globe', ['room.manage']],
            ['/booking/index.php', 'Guest website', 'external-link', ['reservation.manage', 'room.manage'], true],
        ]],
        'restaurant' => ['Restaurant', [
            ['/restaurant/pos.php', 'POS', 'monitor', ['pos.use', 'pos.supervise']],
            ['/restaurant/kitchen.php', 'Kitchen display', 'chef-hat', ['kitchen.view']],
            ['/restaurant/qr.php', 'QR orders', 'qr-code', ['pos.use', 'table.manage', 'pos.supervise']],
            ['/restaurant/tables.php', 'Tables', 'armchair', ['table.manage']],
            ['/restaurant/menu.php', 'Menu and recipes', 'utensils', ['menu.manage']],
            ['/restaurant/banquets.php', 'Banquets and events', 'party-popper', ['banquet.manage']],
        ]],
        'fleet' => ['Fleet', [
            ['/fleet/trips.php', 'Trips', 'route', ['trip.request', 'trip.dispatch', 'trip.drive']],
            ['/fleet/vehicles.php', 'Vehicles and drivers', 'car', ['vehicle.manage']],
            ['/fleet/costs.php', 'Fuel and costs', 'fuel', ['fuel.manage', 'fleet.reports']],
        ]],
        'financials' => ['Financials', [
            ['/financials/payables.php', 'Payables and payments', 'banknote', ['payables.manage', 'disbursement.approve', 'disbursement.release']],
            ['/financials/receivables.php', 'Receivables', 'receipt', ['receivables.manage']],
            ['/financials/ledger.php', 'General ledger', 'book-open', ['ledger.view', 'ledger.post']],
            ['/financials/budgets.php', 'Budgets', 'piggy-bank', ['budget.view', 'budget.manage']],
            ['/financials/reports.php', 'Reports', 'landmark', ['fin.reports.view']],
        ]],
        'announcements' => ['Announcements', [
            ['/announcements/board.php', 'Announcements and policies', 'megaphone', ['ess.profile.update', 'announcement.manage']],
        ]],
        'payroll' => ['Payroll', [
            ['/payroll/periods.php', 'Payroll periods', 'wallet', ['payroll.run', 'payroll.approve', 'payroll.release']],
            ['/payroll/contributions.php', 'Rates and tax table', 'percent', ['payroll.run', 'payroll.approve']],
            ['/payroll/serviceCharge.php', 'Service charge', 'heart-handshake', ['payroll.run', 'payroll.approve']],
            ['/payroll/remittances.php', 'Remittances', 'landmark', ['payroll.run', 'payroll.approve', 'fin.reports.view']],
        ]],
        'loans' => ['Loans', [
            ['/loans/requests.php', 'Loans and cash advances', 'hand-coins', ['loan.approve', 'loan.manage']],
            ['/loans/myLoans.php', 'My loans', 'wallet', ['loan.request']],
        ]],
        'compensation' => ['Compensation', [
            ['/compensation/grades.php', 'Salary grades', 'layers', ['compensation.manage', 'compensation.approve']],
            ['/compensation/adjustments.php', 'Salary adjustments', 'trending-up', ['compensation.manage', 'compensation.approve']],
        ]],
        'benefits' => ['Benefits', [
            ['/benefits/plans.php', 'Plans and enrollments', 'heart', ['benefits.manage']],
            ['/benefits/myBenefits.php', 'My benefits', 'user', ['benefits.enroll']],
            ['/diagnostics/requests.php', 'Diagnostic scheduling', 'stethoscope', ['diagnostic.approve', 'diagnostic.bill']],
        ]],
        'diagnostics' => ['Diagnostic Scheduling', [
            ['/diagnostics/requests.php', 'Schedule requests', 'list', ['diagnostic.request', 'diagnostic.approve', 'diagnostic.bill']],
            ['/diagnostics/new.php', 'New scheduling form', 'calendar-plus', ['diagnostic.request']],
            ['/diagnostics/setup.php', 'Clinic setup', 'map-pin', ['diagnostic.setup']],
            ['/diagnostics/reports.php', 'Reports & billing', 'receipt', ['diagnostic.bill']],
        ]],
        'separation' => ['Separation', [
            ['/separation/requests.php', 'Separation requests', 'log-out', ['separation.clearance.sign', 'separation.approve']],
        ]],
        'analytics' => ['HR Analytics', [
            ['/analytics/overview.php', 'Overview', 'activity', ['analytics.view']],
        ]],
        'rbac' => ['Roles & Permissions', [
            ['/rbac/roles.php', 'Roles', 'shield', ['role.assign', 'rbac.manage']],
            ['/rbac/matrix.php', 'Permission matrix', 'key', ['role.assign', 'rbac.manage']],
            ['/rbac/assignments.php', 'User roles', 'users', ['role.assign', 'rbac.manage']],
            ['/rbac/auditTrail.php', 'Audit trail', 'scroll-text', ['audit.view']],
        ]],
        // HR4 201 file. Configure (departments, positions) is for people who edit every employee.
        'employee' => ['Employee', [
            ['/employee/employee.php', 'Employee masterlist', 'users', ['employee.view'], false, ['scope' => 'department']],
            ['/employee/addemployee.php', 'Add employee', 'user-plus', ['employee.edit'], false, ['scope' => 'all']],
            ['/employee/jobHistory.php', '201 file & job history', 'folder-open', ['employee.view'], false, ['scope' => 'department']],
            ['/employee/governmentIds.php', 'Government IDs', 'shield', ['employee.sensitive.view']],
            ['/employee/departmentType.php', 'Departments', 'building', ['employee.edit'], false, ['scope' => 'all', 'configure' => true]],
            ['/employee/positionType.php', 'Positions', 'briefcase', ['employee.edit'], false, ['scope' => 'all', 'configure' => true]],
        ]],
        // User accounts: HR3 approvers (department) and account managers (all), as hr_admin_menu_scope() decides.
        'users' => ['User management', [
            ['/user/userProfile.php', 'User accounts', 'user', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own']],
            ['/user/userLog.php', 'User log', 'history', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own']],
            ['/rbac/auditTrail.php', 'Audit trail', 'scroll-text', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own']],
            ['/user/roleType.php', 'Role types', 'shield', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all', 'configure' => true]],
        ]],
        // System settings: export protection for approvers, the rest for account managers, session timeout for Super Admin.
        'settings' => ['Settings', [
            ['/user/pdfReportPassword.php', 'Export protection', 'file-lock', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() !== 'own' || hr_can('system.settings.manage')]],
            ['/settings/notificationManagement.php', 'Notifications', 'bell', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/settings/emailNotification.php', 'Email settings', 'mail', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/settings/system_health.php', 'Monitoring & maintenance', 'activity', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/settings/discord_management_notification.php', 'Discord', 'message-square', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/settings/module_name.php', 'System status', 'layout-grid', [], false, ['if' => static fn (): bool => hr_admin_menu_scope() === 'all']],
            ['/settings/sessionTimeout.php', 'Session timeout', 'timer', [], false, ['if' => static fn (): bool => hr_can('system.settings.manage')]],
        ]],
    ];
}

function hr_module_tabs(string $module): void
{
    $config = hr_module_tabs_config()[$module] ?? null;
    if (!$config) {
        return;
    }
    $links = '';
    $menu = '';
    foreach ($config[1] as $tab) {
        [$path, $label, $icon, $permissions] = $tab;
        $external = $tab[4] ?? false;
        $options = $tab[5] ?? [];
        if (!hr_module_tab_visible($permissions, $options) || !is_file(hr3_public_path((string) parse_url($path, PHP_URL_PATH)))) {
            continue;
        }
        $link = '<a href="' . hr_e(hr3_url($path)) . '" class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group"'
            . ($external ? ' target="_blank" rel="noopener"' : '') . '>'
            . '<i data-lucide="' . hr_e($icon) . '" class="w-4 h-4"></i><span>' . hr_e($label) . '</span></a>';
        if (!empty($options['configure'])) {
            $menu .= $link;
        } else {
            $links .= $link;
        }
    }
    if ($menu !== '') {
        $id = 'configure-' . preg_replace('/[^a-z0-9]+/i', '-', $module);
        $links .= '<div class="module-nav-dropdown relative"><button type="button" data-module-nav-toggle aria-controls="' . $id . '" aria-expanded="false"'
            . ' class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group"><i data-lucide="settings" class="w-4 h-4"></i><span>Configure</span>'
            . '<i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i></button>'
            . '<div id="' . $id . '" class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-56 z-50">' . $menu . '</div></div>';
    }
    if ($links !== '') {
        echo '<nav class="module-nav flex flex-wrap relative" aria-label="' . hr_e($config[0]) . ' navigation">' . $links . '</nav>';
    }
}

/**
 * Is a tab shown? The user needs ANY of its permissions, at least at $options['scope'] (own by default). With
 * $options['unless'] = [permission, scope], it is hidden from people who have that permission at that scope (a
 * staff tab like "My schedule" beside the manager's "Roster" for the same page).
 */
/**
 * The page a sidebar link should open. When $path is a module tab this person cannot open (e.g. Recruitment →
 * Requisitions for a Recruiter, who may only manage job postings), it returns the first tab of that module they
 * can open, so the sidebar never leads to "Access denied". Pages that are not module tabs are returned unchanged.
 */
function hr_module_landing(string $path): string
{
    foreach (hr_module_tabs_config() as $config) {
        $tabs = $config[1];
        $paths = array_column($tabs, 0);
        if (!in_array($path, $paths, true)) {
            continue;
        }
        foreach ($tabs as $tab) {
            if ($tab[0] === $path && hr_module_tab_visible($tab[3], $tab[5] ?? [])) {
                return $path;
            }
        }
        foreach ($tabs as $tab) {
            if (empty($tab[4]) && empty(($tab[5] ?? [])['configure']) && hr_module_tab_visible($tab[3], $tab[5] ?? [])
                && is_file(hr3_public_path((string) parse_url($tab[0], PHP_URL_PATH)))) {
                return $tab[0];
            }
        }
        return $path;
    }
    return $path;
}

function hr_module_tab_visible(array $permissions, array $options = []): bool
{
    if (isset($options['if'])) {
        return (bool) ($options['if'])(); // a rule that is not one permission (e.g. hr_admin_menu_scope())
    }
    $minimum = $options['scope'] ?? 'own';
    $visible = false;
    foreach ($permissions as $permission) {
        if (hr_scope_at_least($permission, $minimum)) {
            $visible = true;
            break;
        }
    }
    if ($visible && isset($options['unless'])) {
        [$permission, $scope] = $options['unless'];
        $visible = !hr_scope_at_least($permission, $scope);
    }
    return $visible;
}

/** Contents of <head>. */
function hr_head(string $title): void
{
    echo '<meta charset="UTF-8">' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . "\n";
    echo '<title>' . hr_e($title) . ' | ATIERA</title>' . "\n";
    echo '<link rel="icon" type="image/png" href="' . hr_e(hr3_url('/picture/logo2.png')) . '">' . "\n";
    echo '<script src="https://unpkg.com/lucide@latest"></script>' . "\n";
    include HR3_ROOT . '/resources/views/partials/assets.php';
    $css = HR3_PUBLIC_ROOT . '/assets/css/hr-modules.css';
    echo '<link rel="stylesheet" href="' . hr_e(hr3_url('/assets/css/hr-modules.css')) . '?v=' . (is_file($css) ? filemtime($css) : 1) . '">' . "\n";
}

/** Sidebar, page heading, account header, module tabs and messages. */
function hr_shell_open(string $heading, ?string $module = null): void
{
    // The shared header's shortcut helpers read $KEYBOARD_SHORTCUTS with `global`. Loading the
    // config here (inside a function) would hide it, so publish it to the global scope first.
    if (!isset($GLOBALS['KEYBOARD_SHORTCUTS'])) {
        require_once HR3_ROOT . '/config/keyboard-shortcuts.php';
        if (isset($KEYBOARD_SHORTCUTS)) {
            $GLOBALS['KEYBOARD_SHORTCUTS'] = $KEYBOARD_SHORTCUTS;
        }
    }
    include HR3_ROOT . '/resources/views/layouts/sidebar.php';
    echo '<div class="flex-1 flex flex-col overflow-y-auto">';
    echo '<main class="p-6 space-y-4 hr-page">';
    echo '<div class="flex items-center justify-between border-b">';
    echo '<h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">' . hr_e($heading) . '</h2>';
    include HR3_ROOT . '/resources/views/layouts/header.php';
    echo '</div>';
    if ($module) {
        hr_module_tabs($module);
    }
    hr_render_flashes();
}

function hr_shell_close(): void
{
    echo '</main></div>';
    echo '<script>if (window.lucide) { lucide.createIcons(); }</script>';
}

/** Empty-table row. */
function hr_empty(int $columns, string $message): string
{
    return '<tr><td colspan="' . $columns . '" class="hr-empty">' . hr_e($message) . '</td></tr>';
}
