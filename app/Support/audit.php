<?php
/**
 * Audit trail: who did what, where and when, for every change a user makes.
 *
 * Two layers write to the main database table user_audit_logs:
 *  1. Named entries. Code calls hr3_audit('leave.request.approve', [...]) after a successful
 *     action (hr_audit() in app/Support/hr.php forwards here). These carry a readable
 *     description and, where useful, before/after values.
 *  2. The request safety net. hr3_audit_watch_request() (loaded by bootstrap/app.php and by
 *     app/Support/audit_request.php in endpoints without the bootstrap) records every form,
 *     AJAX or API call that changes something, even on pages without a named entry. It is
 *     skipped when the same request already wrote a named entry, so nothing is logged twice.
 *
 * Passwords, tokens, codes and similar fields are never stored. Government and bank numbers
 * keep only their last 4 characters. Writing the log can never break the page: every error
 * is caught and sent to the PHP error log.
 *
 * Optional .env setting: AUDIT_RETENTION_DAYS (default 365, 0 keeps entries forever).
 * The automated tests set the process variable HR3_AUDIT_DISABLED=1 (tests/test.env), so
 * test runs never add entries to a real database.
 */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/env.php';

/** Field names whose values are never stored. */
const HR3_AUDIT_SECRET_FIELDS = '~pass(word|wd|code|phrase)?($|_)|password|pwd|secret|token|otp|csrf|nonce|signature|api_?key|private_?key|credential|recaptcha|captcha|verification_code|recovery_code|auth_code|security_code|login_code|quick_code|two_factor|2fa|cvv|card_number|face_(token|image|descriptor)|remember|(^|_)pin($|_)|^code$~i';

/** Field names whose values keep only their last 4 characters. */
const HR3_AUDIT_MASKED_FIELDS = '~(^|_)(sss|tin|philhealth|pagibig|pag_ibig|hdmf|gsis|umid)(_|$)|bank|account_n(o|umber)|passport~i';

/**
 * Action groups for filters and badges. Each pattern is used by PHP and stored in
 * user_audit_logs.action_group, checked against the action's last part first.
 */
function hr3_audit_groups(): array
{
    return [
        'login'   => ['Login', '(^|[._])(login|signin|sign_in|qr_login|quick_login|quick_signin)'],
        'logout'  => ['Logout', '(^|[._])(logout|signout|sign_out|session_timeout)'],
        'reject'  => ['Reject / cancel', '(^|[._])(reject|decline|deny|disapprove|cancel|return)'],
        'approve' => ['Approve', '(^|[._])(approve|accept|release|confirm|endorse|regularize|hire)'],
        'delete'  => ['Delete', '(^|[._])(delete|remove|archive|dispose|revoke|unassign|deactivate|terminate|clear)'],
        'create'  => ['Create', '(^|[._])(create|add|insert|new|store|upload|enroll|register|post|assign|generate|file|apply|request|import|book|reserve|clock|time_?in|time_?out|check_?in|check_?out|invite|schedule)'],
        'update'  => ['Update', '(^|[._])(update|edit|save|change|set|toggle|mark|reset|sync|move|adjust|rate|review|sign|complete|activate|enable|disable|lock|unlock|verify|acknowledge|transfer|promote|close|open|restore|attach|score|grade|compute|run|process|send|submit)'],
    ];
}

function hr3_audit_group(string $action): string
{
    $parts = explode('.', $action);
    $last = (string) end($parts);
    foreach ([$last, $action] as $subject) {
        foreach (hr3_audit_groups() as $key => [, $pattern]) {
            if (preg_match('~' . $pattern . '~i', $subject)) {
                return $key;
            }
        }
    }
    return 'other';
}

/** Readable module names for the audit page. Unknown modules show their folder name. */
function hr3_audit_module_labels(): array
{
    return [
        'auth' => 'Login & account', 'security' => 'Security', 'user' => 'User management', 'rbac' => 'Roles & permissions',
        'employee' => 'Employees', 'leave' => 'Leave', 'claims' => 'Claims', 'shift' => 'Shift & schedule',
        'timesheet' => 'Timesheet', 'timeAndattendance' => 'Time & attendance', 'timeCheck' => 'Clock in / out',
        'overtime' => 'Overtime & OB', 'recruitment' => 'Recruitment', 'applicants' => 'Applicants',
        'careers' => 'Careers portal', 'onboarding' => 'Onboarding', 'performance' => 'Performance',
        'recognition' => 'Recognition', 'competency' => 'Competencies', 'learning' => 'Learning',
        'training' => 'Training', 'succession' => 'Succession', 'ess' => 'Self-service', 'payroll' => 'Payroll',
        'compensation' => 'Compensation', 'benefits' => 'Benefits', 'diagnostics' => 'Diagnostic scheduling', 'separation' => 'Separation',
        'analytics' => 'HR analytics', 'announcements' => 'Announcements', 'administrative' => 'Administrative',
        'logistics' => 'LOG1 Logistics', 'financials' => 'FIN Financials', 'log1' => 'LOG1 Logistics', 'fin' => 'FIN Financials',
        'hotel' => 'CORE1 Hotel', 'core1' => 'CORE1 Hotel', 'restaurant' => 'CORE2 Restaurant', 'core2' => 'CORE2 Restaurant', 'fleet' => 'LOG2 Fleet', 'log2' => 'LOG2 Fleet', 'booking' => 'Booking page', 'staffing' => 'Staffing planner',
        'settings' => 'Settings', 'system' => 'System', 'api' => 'External API', 'mobileAppApi' => 'Mobile app',
        'chatbot' => 'Chatbot', 'export' => 'Exports (PDF / Excel)', 'syncOnlineToLocal' => 'Data sync', 'verify' => 'Document verification',
    ];
}

function hr3_audit_module_label(?string $module): string
{
    $module = (string) $module;
    return hr3_audit_module_labels()[$module] ?? ($module === '' ? 'Other' : ucfirst($module));
}

/** "leaveType" / "save_schedule" -> "Leave type" / "Save schedule". */
function hr3_audit_humanize(string $value): string
{
    $value = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $value);
    $value = trim(preg_replace('/[\s_.\-]+/', ' ', (string) $value));
    return $value === '' ? '' : ucfirst(strtolower($value));
}

/* ======================================================================
 * The current request: page, module, client
 * ==================================================================== */

/** The script path under public/, e.g. "leave/leaveType.php". */
function hr3_audit_page(): string
{
    static $page = null;
    if ($page !== null) {
        return $page;
    }
    $page = '';
    $public = realpath(HR3_PUBLIC_ROOT);
    $file = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($public && $file && strpos($file, $public . DIRECTORY_SEPARATOR) === 0) {
        $page = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($public) + 1));
    } elseif (PHP_SAPI === 'cli') {
        $page = 'cli/' . basename((string) ($_SERVER['argv'][0] ?? 'command'));
    }
    return $page;
}

function hr3_audit_page_module(string $page): string
{
    if ($page === '' || strpos($page, 'cli/') === 0) {
        return 'system';
    }
    if (in_array($page, ['index.php', 'logout.php'], true)) {
        return 'auth';
    }
    if (strpos($page, '/') === false) {
        return in_array($page, ['chatbot.php', 'save_chat_history.php', 'get_chat_history.php'], true) ? 'chatbot' : 'system';
    }
    if (preg_match('~^include/export[A-Z]~', $page)) {
        return 'export';
    }
    $module = strstr($page, '/', true);
    if (in_array($module, ['api', 'mobileAppApi', 'syncOnlineToLocal'], true)) {
        // File API and mobile calls under the module they change; actor_type and page still show the channel.
        $file = strtolower(basename($page, '.php'));
        foreach ([
            'auth' => 'auth|verifymobile', 'leave' => 'leave', 'claims' => 'claim', 'timesheet' => 'timesheet',
            'timeAndattendance' => 'attendance|geolocation|timetable', 'shift' => 'shift|schedule',
            'employee' => 'employee|department|position', 'user' => 'profile', 'settings' => 'notification|discord',
        ] as $target => $pattern) {
            if (preg_match('~' . $pattern . '~', $file)) {
                return $target;
            }
        }
        return $module;
    }
    return $module === 'include' || $module === 'config' ? 'system' : $module;
}

function hr3_audit_ip(): ?string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return $ip === '' ? null : substr($ip, 0, 45);
}

function hr3_audit_request_id(): string
{
    static $id = null;
    return $id ??= bin2hex(random_bytes(8));
}

/* ======================================================================
 * Who is acting
 * ==================================================================== */

/** The signed-in person, or the mobile app / outside system / scheduled job making the call. */
function hr3_audit_actor(?array $session = null): array
{
    $session = $session ?? (isset($_SESSION) && is_array($_SESSION) ? $_SESSION : []);
    $page = hr3_audit_page();
    if (!empty($session['user_id'])) {
        $role = $session['role_list'] ?? null;
        if (is_array($role) && $role) {
            require_once HR3_ROOT . '/app/Support/rbac.php';
            $role = hr_display_role($role);
        } else {
            $role = $session['roles'] ?? null;
        }
        $name = trim((string) ($session['user_name'] ?? ''));
        if ($name === '') {
            $name = (string) (hr3_audit_user_lookup((string) $session['user_id'])['name'] ?? '');
        }
        return [
            'user_id' => (string) $session['user_id'],
            'type' => strpos($page, 'mobileAppApi/') === 0 ? 'mobile' : 'user',
            'name' => $name !== '' ? $name : ($session['username'] ?? null),
            'role' => is_string($role) ? $role : null,
        ];
    }
    if (!empty($session['applicant_id'])) {
        return ['user_id' => null, 'type' => 'applicant', 'name' => 'Applicant #' . substr((string) $session['applicant_id'], 0, 8), 'role' => 'Applicant'];
    }
    if (PHP_SAPI === 'cli' || preg_match('~(^|/)(cron|process_[a-z_]*cron)[^/]*\.php$~i', $page)) {
        return ['user_id' => null, 'type' => 'system', 'name' => 'System (scheduled job)', 'role' => null];
    }
    if (strpos($page, 'mobileAppApi/') === 0) {
        // The mobile app sends the account's user_id with each call.
        $claimed = $_POST['user_id'] ?? $_GET['user_id'] ?? (hr3_audit_json_body()['user_id'] ?? null);
        if (is_string($claimed) && preg_match('/^[A-Za-z0-9-]{8,64}$/', $claimed)) {
            $who = hr3_audit_user_lookup($claimed);
            if ($who) {
                return ['user_id' => $claimed, 'type' => 'mobile', 'name' => $who['name'], 'role' => null];
            }
        }
        return ['user_id' => null, 'type' => 'mobile', 'name' => 'Mobile app (not signed in)', 'role' => null];
    }
    if (strpos($page, 'api/') === 0) {
        $origin = parse_url((string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        return ['user_id' => null, 'type' => 'external', 'name' => 'Outside system' . ($origin ? ' (' . $origin . ')' : ''), 'role' => null];
    }
    return ['user_id' => null, 'type' => 'guest', 'name' => 'Not signed in', 'role' => null];
}

/** ['name' => ...] for an existing account, or null. */
function hr3_audit_user_lookup(string $userId): ?array
{
    static $cache = [];
    if (array_key_exists($userId, $cache)) {
        return $cache[$userId];
    }
    $cache[$userId] = null;
    $db = hr3_audit_db();
    if (!$db) {
        return null;
    }
    try {
        $employeeDb = hr3_audit_employee_db_name();
        $sql = "SELECT u.username, TRIM(CONCAT(IFNULL(e.first_name, ''), ' ', IFNULL(e.last_name, ''))) AS full_name
                  FROM users u LEFT JOIN `$employeeDb`.employees e ON e.user_id = u.user_id
                 WHERE u.user_id = ? LIMIT 1";
        $stmt = $db->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('s', $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $cache[$userId] = ['name' => $row['full_name'] !== '' ? $row['full_name'] : $row['username']];
            }
        }
    } catch (Throwable $error) {
        error_log('Audit user lookup failed: ' . $error->getMessage());
    }
    return $cache[$userId];
}

/** "Juan Dela Cruz" for an employee ID (for readable descriptions), or the ID itself. */
function hr3_audit_employee_name($employeeId): string
{
    static $cache = [];
    $employeeId = (string) $employeeId;
    if ($employeeId === '') {
        return 'unknown employee';
    }
    if (isset($cache[$employeeId])) {
        return $cache[$employeeId];
    }
    $cache[$employeeId] = $employeeId;
    $db = hr3_audit_db();
    if ($db) {
        $mode = (new mysqli_driver())->report_mode;
        mysqli_report(MYSQLI_REPORT_OFF);
        $employeeDb = hr3_audit_employee_db_name();
        $stmt = $db->prepare("SELECT TRIM(CONCAT(first_name, ' ', last_name)) FROM `$employeeDb`.employees WHERE employee_id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('s', $employeeId);
            if ($stmt->execute()) {
                $stmt->bind_result($name);
                if ($stmt->fetch() && trim((string) $name) !== '') {
                    $cache[$employeeId] = trim((string) $name);
                }
            }
            $stmt->close();
        }
        mysqli_report($mode);
    }
    return $cache[$employeeId];
}

function hr3_audit_employee_db_name(): string
{
    static $name = null;
    if ($name === null) {
        $hr3DbConfigOnly = true;
        $config = require HR3_ROOT . '/config/database/employee.php';
        $name = preg_replace('/[^A-Za-z0-9_]/', '', $config['db'] ?? 'hr3_employeedbhr3');
    }
    return $name;
}

/* ======================================================================
 * Cleaning request data before it is stored
 * ==================================================================== */

function hr3_audit_clean($value, string $key = '', int $depth = 0)
{
    if ($key !== '' && preg_match(HR3_AUDIT_SECRET_FIELDS, $key)) {
        return ($value === null || $value === '') ? $value : '[hidden]';
    }
    if (is_array($value)) {
        if ($depth >= 4) {
            return '[nested data]';
        }
        $clean = [];
        $count = 0;
        foreach ($value as $childKey => $child) {
            if (++$count > 60) {
                $clean['…'] = (count($value) - 60) . ' more';
                break;
            }
            $clean[$childKey] = hr3_audit_clean($child, is_string($childKey) ? $childKey : $key, $depth + 1);
        }
        return $clean;
    }
    if (is_object($value)) {
        return hr3_audit_clean((array) $value, $key, $depth);
    }
    if (is_string($value)) {
        if (preg_match('~^data:[a-z]+/[a-z0-9.+-]+;base64,~i', $value) || (strlen($value) > 2000 && preg_match('~^[A-Za-z0-9+/=\s]+$~', $value))) {
            return '[file data, ' . number_format(strlen($value)) . ' characters]';
        }
        if ($key !== '' && preg_match(HR3_AUDIT_MASKED_FIELDS, $key) && $value !== '') {
            $plain = preg_replace('/[^A-Za-z0-9]/', '', $value);
            return strlen($plain) <= 4 ? '••••' : '••••' . substr($plain, -4);
        }
        if (!mb_check_encoding($value, 'UTF-8')) {
            return '[binary data]';
        }
        return mb_strlen($value) > 500 ? mb_substr($value, 0, 500) . '…' : $value;
    }
    return $value;
}

/** A JSON request body (APIs and AJAX calls that do not send form fields). */
function hr3_audit_json_body(): array
{
    static $body = null;
    if ($body !== null) {
        return $body;
    }
    $body = [];
    $type = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
    if (stripos($type, 'json') === false || PHP_SAPI === 'cli') {
        return $body;
    }
    $raw = @file_get_contents('php://input', false, null, 0, 65536);
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $body = $decoded;
        }
    }
    return $body;
}

/** Changed fields between two records: ['field' => ['from' => ..., 'to' => ...]]. */
function hr3_audit_diff(array $before, array $after): array
{
    $changes = [];
    foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
        $old = $before[$field] ?? null;
        $new = $after[$field] ?? null;
        if (is_scalar($old) && is_scalar($new) ? (string) $old === (string) $new : $old == $new) {
            continue;
        }
        if (preg_match('~(^|_)(updated_at|created_at|modified_at|last_activity|sync_status)$~', (string) $field)) {
            continue;
        }
        $changes[$field] = ['from' => hr3_audit_clean($old, (string) $field), 'to' => hr3_audit_clean($new, (string) $field)];
    }
    return $changes;
}

/* ======================================================================
 * Writing entries
 * ==================================================================== */

/** A separate connection, so audit writes never disturb a page's own queries or transactions. */
function hr3_audit_db(): ?mysqli
{
    static $db = false;
    if ($db !== false) {
        return $db;
    }
    $db = null;
    try {
        $hr3DbConfigOnly = true;
        $config = require HR3_ROOT . '/config/database/main.php';
        $connection = @new mysqli($config['host'], $config['user'], $config['pass'], $config['db']);
        if ($connection->connect_errno) {
            error_log('Audit log connection failed: ' . $connection->connect_error);
            return null;
        }
        $connection->set_charset('utf8mb4');
        @$connection->query("SET time_zone = '+08:00'");
        $db = $connection;
    } catch (Throwable $error) {
        error_log('Audit log connection failed: ' . $error->getMessage());
    }
    return $db;
}

/**
 * Record one action.
 *
 * $options: description, details (array), target_user_id, module, status ('success'|'failed'),
 *           before / after (arrays: only changed fields are stored), actor (array from hr3_audit_actor()).
 */
function hr3_audit(string $action, array $options = []): bool
{
    $GLOBALS['hr3_audit_named'] = ($GLOBALS['hr3_audit_named'] ?? 0) + 1;
    if (getenv('HR3_AUDIT_DISABLED') === '1') {
        return false;
    }
    try {
        $action = substr(preg_replace('/[^A-Za-z0-9_.\-]/', '_', $action), 0, 128);
        $details = hr3_audit_clean($options['details'] ?? []);
        if (!is_array($details)) {
            $details = ['value' => $details];
        }
        if (isset($options['before']) || isset($options['after'])) {
            $changes = hr3_audit_diff((array) ($options['before'] ?? []), (array) ($options['after'] ?? []));
            if ($changes) {
                $details['changes'] = $changes;
            }
        }
        $actor = $options['actor'] ?? hr3_audit_actor();
        $page = hr3_audit_page();
        $module = $options['module'] ?? null;
        if (!$module) {
            $prefix = strstr($action, '.', true);
            $module = $prefix !== false && $prefix !== '' ? $prefix : hr3_audit_page_module($page);
        }
        $status = ($options['status'] ?? 'success') === 'failed' ? 'failed' : 'success';
        $description = trim((string) ($options['description'] ?? ''));
        if ($description === '') {
            $description = hr3_audit_describe($action, $details);
        }
        $details['request_id'] = hr3_audit_request_id();
        return hr3_audit_insert([
            'audit_id' => hr3_audit_uuid(),
            'actor_user_id' => $actor['user_id'] ?? null,
            'target_user_id' => $options['target_user_id'] ?? null,
            'action' => $action,
            'action_group' => hr3_audit_group($action),
            'module' => substr((string) $module, 0, 64),
            'description' => mb_substr($description, 0, 255),
            'status' => $status,
            'actor_type' => $actor['type'] ?? 'user',
            'actor_name' => isset($actor['name']) ? mb_substr((string) $actor['name'], 0, 150) : null,
            'actor_role' => isset($actor['role']) ? mb_substr((string) $actor['role'], 0, 100) : null,
            'method' => substr((string) ($_SERVER['REQUEST_METHOD'] ?? (PHP_SAPI === 'cli' ? 'CLI' : '')), 0, 8) ?: null,
            'page' => $page !== '' ? substr($page, 0, 255) : null,
            'ip_address' => hr3_audit_ip(),
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            'details' => $details,
        ]);
    } catch (Throwable $error) {
        error_log('Audit log failed: ' . $error->getMessage());
        return false;
    }
}

/** A plain sentence when the caller did not give one: "Role create: name Cashier". */
function hr3_audit_describe(string $action, array $details): string
{
    $parts = explode('.', $action);
    if (count($parts) > 1) {
        array_shift($parts);
    }
    $text = hr3_audit_humanize(implode(' ', $parts));
    $facts = [];
    foreach (['name', 'title', 'employee', 'employee_name', 'status', 'from', 'to', 'type', 'amount', 'date', 'reference'] as $key) {
        if (isset($details[$key]) && is_scalar($details[$key]) && (string) $details[$key] !== '') {
            $facts[] = str_replace('_', ' ', $key) . ' ' . $details[$key];
        }
        if (count($facts) >= 3) {
            break;
        }
    }
    return $text . ($facts ? ': ' . implode(', ', $facts) : '');
}

function hr3_audit_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function hr3_audit_insert(array $row): bool
{
    static $extendedTable = true;
    $db = hr3_audit_db();
    if (!$db) {
        error_log('Audit entry not saved (no database): ' . $row['action']);
        return false;
    }
    // Errors are handled here; the page's own mysqli report mode is restored afterwards.
    $mode = (new mysqli_driver())->report_mode;
    mysqli_report(MYSQLI_REPORT_OFF);
    try {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $details = json_encode($row['details'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($extendedTable) {
                $stmt = $db->prepare('INSERT INTO user_audit_logs
                    (audit_id, actor_user_id, target_user_id, action, action_group, module, description, status, actor_type,
                     actor_name, actor_role, method, page, ip_address, user_agent, details, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
                if ($stmt) {
                    $stmt->bind_param('ssssssssssssssss', $row['audit_id'], $row['actor_user_id'], $row['target_user_id'], $row['action'],
                        $row['action_group'], $row['module'], $row['description'], $row['status'], $row['actor_type'], $row['actor_name'],
                        $row['actor_role'], $row['method'], $row['page'], $row['ip_address'], $row['user_agent'], $details);
                }
            } else {
                // Before database/migrations/20261124_audit_trail.sql is imported: extra fields go into details.
                $legacy = $row['details'] + ['_audit' => array_intersect_key($row, array_flip(['action_group', 'module', 'description', 'status', 'actor_type', 'actor_name', 'actor_role', 'method', 'page', 'ip_address', 'user_agent']))];
                $details = json_encode($legacy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                $stmt = $db->prepare('INSERT INTO user_audit_logs (audit_id, actor_user_id, target_user_id, action, details, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
                if ($stmt) {
                    $stmt->bind_param('sssss', $row['audit_id'], $row['actor_user_id'], $row['target_user_id'], $row['action'], $details);
                }
            }
            if (!$stmt) {
                if ($extendedTable && $db->errno === 1054) { // unknown column: migration not imported yet
                    $extendedTable = false;
                    continue;
                }
                error_log('Audit log failed: ' . $db->error);
                return false;
            }
            if ($stmt->execute()) {
                $stmt->close();
                hr3_audit_prune($db);
                return true;
            }
            $errno = $stmt->errno;
            $error = $stmt->error;
            $stmt->close();
            if ($errno === 1452) { // the actor or target account does not exist (anymore)
                $row['details']['actor_user_id'] = $row['actor_user_id'];
                $row['details']['target_user_id'] = $row['target_user_id'];
                $row['actor_user_id'] = null;
                $row['target_user_id'] = null;
                continue;
            }
            error_log('Audit log failed: ' . $error);
            return false;
        }
        return false;
    } finally {
        mysqli_report($mode);
    }
}

/** Now and then, remove entries older than AUDIT_RETENTION_DAYS (default 365; 0 = keep forever). */
function hr3_audit_prune(mysqli $db): void
{
    $days = (int) hr3_env('AUDIT_RETENTION_DAYS', '365');
    if ($days <= 0 || random_int(1, 500) !== 1) {
        return;
    }
    $days = max(30, $days);
    @$db->query('DELETE FROM user_audit_logs WHERE created_at < (NOW() - INTERVAL ' . $days . ' DAY) LIMIT 1000');
}

/* ======================================================================
 * Request safety net: every change, even on pages without a named entry
 * ==================================================================== */

/** Words in an action that mean "this changes something". */
const HR3_AUDIT_WRITE_WORDS = '~(^|_)(approve|reject|decline|deny|cancel|submit|create|add|insert|new|update|edit|modify|delete|remove|assign|unassign|save|store|pay|bulk|upload|import|sync|reset|change|set|toggle|mark|clock|time_?in|time_?out|register|enroll|post|send|archive|restore|revoke|grant|confirm|verify|disconnect|trigger|release|lock|unlock|activate|deactivate|move|transfer|close|apply|request|acknowledge|accept|complete|sign|rate|review|comment|attach|book|reserve|file|generate|process|run|compute|finalize|return|hire|terminate|disburse|balance_update|resend)(d|ed|led)?(_|$)~i';

/** Words in an action that mean "this only reads". */
const HR3_AUDIT_READ_WORDS = '~^(get|view|fetch|list|search|check|download|load|count|show|preview|export|print|report|filter|find|lookup|read|stats|poll|ping|heartbeat|status|calendar|summary)(_|$)~i';

/** Endpoints that only read or poll, or that keep their own log (chat messages). */
const HR3_AUDIT_SKIP_PAGES = '~^(config/(heartbeat|heartbeatApi|mobile_heartbeat)\.php|api/chatbot\.php|chatbot\.php|save_chat_history\.php|get_chat_history\.php|include/(search|search_index|getNotifications|markAsRead|markAllAsRead|updateFullscreenPref|check_nfc_status)\.php|mobileAppApi/mobile_getServerTimeApi\.php|mobileAppApi/get_(departments|positions)\.php|user/check_(code|qr_login)_status\.php)$~';

/** Start watching this request. Safe to call more than once. */
function hr3_audit_watch_request(): void
{
    static $watching = false;
    if ($watching || PHP_SAPI === 'cli') {
        return;
    }
    $watching = true;
    $GLOBALS['hr3_audit_start_session'] = (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : [];
    register_shutdown_function('hr3_audit_finish_request');
}

/** The verb to log for this request, or null when it does not change anything. */
function hr3_audit_request_verb(string $method, string $page, array $get, array $post): ?string
{
    if ($page === '' || preg_match(HR3_AUDIT_SKIP_PAGES, $page)) {
        return null;
    }
    $method = strtoupper($method);
    if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        return null;
    }
    $normalize = static function ($value): string {
        $value = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', (string) $value);
        return substr(trim(strtolower(preg_replace('/[^A-Za-z0-9]+/', '_', $value)), '_'), 0, 48);
    };
    $action = $post['action'] ?? $get['action'] ?? null;
    if (is_scalar($action) && trim((string) $action) !== '') {
        $verb = $normalize($action);
        // Chat messages and answer ratings; changes confirmed in the chat are logged by the chatbot itself.
        if (preg_match('~^api/chatbot(Api)?\.php$~', $page) && in_array($verb, ['chatbot', 'confirm_hr_action', 'feedback'], true)) {
            return null;
        }
        if ($verb === '' || preg_match(HR3_AUDIT_READ_WORDS, $verb)) {
            return null;
        }
        if ($method === 'GET' && !preg_match(HR3_AUDIT_WRITE_WORDS, $verb)) {
            return null;
        }
        return $verb;
    }
    $keys = $method === 'GET' ? array_keys($get) : array_keys($post);
    foreach ($keys as $key) {
        $verb = $normalize($key);
        // A submit button's name ("update_leave", "delete"), not a data field ("new", "file", "new_password").
        if (preg_match(HR3_AUDIT_SECRET_FIELDS, (string) $key)
            || (strpos($verb, '_') === false && !preg_match('~^(approve|reject|cancel|delete|remove|update|save|submit|add|create|edit|assign|unassign|upload|confirm|archive|restore|toggle|sync|reset|import|enroll|register|verify|activate|deactivate|disconnect|trigger)(d|ed|led)?$~', $verb))) {
            continue;
        }
        if ($method === 'GET'
            ? preg_match('~^(delete|remove|approve|reject|cancel|confirm|reset|disconnect|trigger|archive|restore|toggle|mark|deactivate|activate)(d|ed|led)?(_|$)~', $verb)
            : (preg_match(HR3_AUDIT_WRITE_WORDS, $verb) && !preg_match(HR3_AUDIT_READ_WORDS, $verb))) {
            return $verb;
        }
    }
    if ($method === 'GET') {
        return null;
    }
    if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true)) {
        return strtolower($method);
    }
    $file = basename($page, '.php');
    if (preg_match('~^(get|fetch|ajax|search|check|load|list|count|filter|lookup)([_A-Z]|$)~', $file)) {
        return null;
    }
    if (preg_match('~^(add|create|update|edit|delete|remove|approve|reject|assign|save|sync|upload|reset|change|set|verify|generate|send|process)(?=[_A-Z]|$)~', $file, $match)) {
        return $match[1];
    }
    return 'submit';
}

/** Shutdown handler: write one entry when the request changed something and nothing named was written. */
function hr3_audit_finish_request(): void
{
    try {
        if (!empty($GLOBALS['hr3_audit_named'])) {
            return;
        }
        $page = hr3_audit_page();
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $post = $_POST ?: hr3_audit_json_body();
        $verb = hr3_audit_request_verb($method, $page, $_GET, is_array($post) ? $post : []);
        if ($verb === null) {
            return;
        }
        $session = (isset($_SESSION) && is_array($_SESSION) && !empty($_SESSION)) ? $_SESSION : ($GLOBALS['hr3_audit_start_session'] ?? []);
        $actor = hr3_audit_actor($session);

        $code = http_response_code();
        $fatal = error_get_last();
        $failed = ($code !== false && $code >= 400)
            || ($fatal && in_array($fatal['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true));
        // The sign-in page reports wrong codes and similar problems in $errors.
        $pageErrors = ($page === 'index.php' && isset($GLOBALS['errors']) && is_array($GLOBALS['errors'])) ? array_values($GLOBALS['errors']) : [];
        if ($pageErrors) {
            $failed = true;
        }
        // HR1/HR2/HR4 pages report the outcome with hr_flash(): use its message, and its error type.
        $startFlashes = count((array) ($GLOBALS['hr3_audit_start_session']['hr_flash'] ?? []));
        $newFlashes = array_slice(array_values((array) ($_SESSION['hr_flash'] ?? [])), $startFlashes);
        $flashMessage = '';
        foreach ($newFlashes as $flash) {
            $text = trim(strip_tags((string) ($flash['message'] ?? '')));
            if (in_array($flash['type'] ?? '', ['error', 'danger'], true) && !$pageErrors) {
                $failed = true;
                $pageErrors = [$text];
            } elseif ($text !== '') {
                $flashMessage = $text;
            }
        }
        // Older pages set $messageType = 'error' (also used just for a red message, so "success" texts are not failures).
        $legacyType = $GLOBALS['messageType'] ?? null;
        $legacyMessage = is_scalar($GLOBALS['message'] ?? null) ? strip_tags((string) $GLOBALS['message']) : '';
        if (!$pageErrors && $legacyType === 'error' && $legacyMessage !== '' && stripos($legacyMessage, 'success') === false) {
            $failed = true;
            $pageErrors = [$legacyMessage];
        }

        $module = hr3_audit_page_module($page);
        $file = $page === 'index.php' ? 'signInPage' : basename($page, '.php');
        $details = ['verb' => $verb];
        if ($_GET) {
            $details['query'] = $_GET;
        }
        if ($post) {
            $details['fields'] = $post;
        }
        if (!empty($_FILES)) {
            $details['files'] = hr3_audit_files_summary($_FILES);
        }
        if ($code !== false) {
            $details['http_status'] = $code;
        }
        if ($pageErrors) {
            $details['error'] = mb_substr(strip_tags((string) $pageErrors[0]), 0, 300);
        } elseif ($failed && $fatal) {
            $details['error'] = mb_substr((string) $fatal['message'], 0, 300);
        }
        $record = hr3_audit_record_hint(array_merge($_GET, is_array($post) ? $post : []));
        $description = hr3_audit_humanize($verb) . ' · ' . hr3_audit_humanize($file) . ($record !== '' ? ' (' . $record . ')' : '');
        if ($failed) {
            $description .= $code === 403 ? ' — not allowed' : ' — failed' . ($pageErrors ? ': ' . $pageErrors[0] : '');
        } elseif ($flashMessage !== '') {
            $description = hr3_audit_humanize($file) . ': ' . $flashMessage;
        }
        hr3_audit($module . '.' . $file . '.' . $verb, [
            'module' => $module,
            'description' => $description,
            'details' => $details,
            'status' => $failed ? 'failed' : 'success',
            'actor' => $actor,
        ]);
    } catch (Throwable $error) {
        error_log('Audit request log failed: ' . $error->getMessage());
    }
}

/** "claim 4f2a…, employee 7c1d…": the first record IDs in the submitted data. */
function hr3_audit_record_hint(array $data): string
{
    $hints = [];
    foreach ($data as $key => $value) {
        if (!is_string($key) || !is_scalar($value) || (string) $value === '' || $key === 'user_id') {
            continue;
        }
        if (preg_match('~^(.*?)_?id$~i', $key, $match) && $match[1] !== '' && !preg_match(HR3_AUDIT_SECRET_FIELDS, $key)) {
            $value = (string) $value;
            $hints[] = str_replace('_', ' ', $match[1]) . ' ' . (strlen($value) > 10 ? substr($value, 0, 8) . '…' : $value);
        }
        if (count($hints) >= 2) {
            break;
        }
    }
    return implode(', ', $hints);
}

function hr3_audit_files_summary(array $files): array
{
    $summary = [];
    foreach ($files as $field => $file) {
        if (!is_array($file) || !isset($file['name'])) {
            continue;
        }
        $names = (array) $file['name'];
        $sizes = (array) ($file['size'] ?? []);
        foreach ($names as $index => $name) {
            if ($name === '' || $name === null || is_array($name)) {
                continue;
            }
            $summary[] = ['field' => $field, 'name' => mb_substr((string) $name, 0, 120), 'bytes' => (int) ($sizes[$index] ?? 0)];
            if (count($summary) >= 20) {
                return $summary;
            }
        }
    }
    return $summary;
}
