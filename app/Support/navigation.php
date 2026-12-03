<?php
/** Native-page navigation and the former shell's bookmark compatibility. */

/** A browser URL, separate from the project's private filesystem paths. */
function app_url(string $path = ''): string
{
    $base = app_navigation_base_path($_SERVER);
    return $base . ($path === '' ? '' : '/' . ltrim($path, '/'));
}

function app_navigation_base_path(array $server, ?string $siteRoot = null): string
{
    $root = realpath($siteRoot ?? dirname(__DIR__, 2));
    $publicRoot = $root && is_dir($root . '/public') ? realpath($root . '/public') : $root;
    $documentRoot = $server['DOCUMENT_ROOT'] ?? '';
    $documentRoot = is_string($documentRoot) && $documentRoot !== '' ? realpath($documentRoot) : false;
    $fallback = $root && in_array(basename($root), ['AtieraHotelAndRestaurant', 'AtieraHr3'], true) ? '/' . basename($root) : '';
    if ($root && $documentRoot) {
        if ($root === $documentRoot || $publicRoot === $documentRoot) {
            $fallback = '';
        } elseif (strpos($root, $documentRoot . DIRECTORY_SEPARATOR) === 0) {
            $fallback = str_replace(DIRECTORY_SEPARATOR, '/', substr($root, strlen($documentRoot)));
        }
    }
    $script = $server['SCRIPT_NAME'] ?? '';
    if (!is_string($script) || !preg_match('~^/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+\.php$~D', $script)) {
        return $fallback;
    }

    $filename = $server['SCRIPT_FILENAME'] ?? '';
    $file = is_string($filename) ? realpath($filename) : false;
    if ($publicRoot && $file && strpos($file, $publicRoot . DIRECTORY_SEPARATOR) === 0) {
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($publicRoot)));
        // REQUEST_URI retains the browser URL after the root compatibility rewrite.
        $requestPath = explode('?', $server['REQUEST_URI'] ?? '', 2)[0];
        if ($relative === '/index.php' && substr($requestPath, -1) === '/') {
            $requestPath .= 'index.php';
        }
        foreach ([$requestPath, $script] as $candidate) {
            if (is_string($candidate) && preg_match('~^/(?:[A-Za-z0-9_.-]+/)*[A-Za-z0-9_.-]+\.php$~D', $candidate) &&
                substr($candidate, -strlen($relative)) === $relative) {
                return substr($candidate, 0, -strlen($relative));
            }
        }
    }

    $directory = dirname($script);
    $modules = ['shift', 'leave', 'claims', 'timesheet', 'timeAndattendance', 'timeCheck', 'employee', 'settings', 'user', 'include',
        'careers', 'recruitment', 'applicants', 'onboarding', 'performance', 'recognition', 'competency', 'learning', 'training',
        'succession', 'ess', 'overtime', 'announcements', 'verify', 'administrative', 'logistics', 'financials', 'hotel', 'restaurant', 'fleet', 'booking', 'staffing', 'payroll', 'compensation', 'benefits', 'diagnostics', 'separation', 'analytics', 'rbac', 'executive'];
    if (in_array(basename($directory), $modules, true)) {
        $directory = dirname($directory);
    }
    return $directory === '/' ? '' : $directory;
}

/**
 * Only actual UI documents are legacy redirect targets. Do not add AJAX, API,
 * mutation-only, cron, download, or layout partial endpoints to this list.
 * Authentication and permissions remain the destination page's responsibility.
 */
function app_navigation_pages(): array
{
    return [
        'employee' => ['employee', 'addemployee', 'departmentType', 'viewPersonalDetails', 'positionType', 'jobHistory', 'governmentIds'],
        // HR1 Talent Acquisition (the public careers/ portal is intentionally not listed)
        'recruitment' => ['requisitions', 'postings'],
        'applicants' => ['pipeline', 'application', 'interviews', 'offers'],
        'onboarding' => ['tasks', 'requirements', 'templates'],
        'performance' => ['probation', 'appraisals', 'myAppraisal'],
        'recognition' => ['wall'],
        // HR2 Talent Development
        'competency' => ['library', 'assessments'],
        'learning' => ['courses', 'course', 'myLearning'],
        'training' => ['sessions'],
        'succession' => ['plans'],
        'ess' => ['home', 'profileRequests', 'documents', 'payslips', 'resign'],
        // HR4 Compensation and HCM
        'payroll' => ['periods', 'contributions', 'serviceCharge', 'remittances'],
        'loans' => ['requests', 'myLoans'],
        'compensation' => ['grades', 'adjustments'],
        'benefits' => ['plans', 'myBenefits'],
        'diagnostics' => ['requests', 'new', 'setup', 'reports'],
        'separation' => ['requests'],
        'analytics' => ['overview'],
        // Roles and permissions
        'rbac' => ['roles', 'matrix', 'assignments', 'auditTrail'],
        'shift' => ['assignShift', 'viewShift', 'noShift', 'reqShift', 'shiftAutoBalance', 'publish', 'addShift', 'reqType', 'statusType', 'holiday'],
        'leave' => ['assignLeave', 'leave', 'calendar', 'leaveBalance', 'employeeLeaveBalance', 'leaveType', 'blackouts'],
        'claims' => ['viewAssignClaim', 'claims', 'claimsView', 'employee_claims_list', 'employee_claims_detail', 'eventType', 'expensesType'],
        'timesheet' => ['dashboard', 'dashboard2', 'employee_dashboard', 'timesheet', 'timesheetReport', 'timesheet15day', 'cutoff', 'manageAllowedLocation'],
        'timeAndattendance' => ['time', 'exceptions', 'corrections', 'absenceManagement', 'rules'],
        'overtime' => ['requests', 'officialBusiness'],
        'announcements' => ['board'],
        'approvals' => ['inbox'],
        'executive' => ['dashboard', 'liveOffice'],
        // ADM Administrative department
        'administrative' => ['facilities', 'records', 'legal', 'visitors'],
        // LOG1 Logistics 1 and FIN Financials
        'logistics' => ['suppliers', 'requests', 'orders', 'inventory', 'assets', 'documents'],
        'financials' => ['payables', 'receivables', 'ledger', 'budgets', 'reports'],
        // CORE1 Hotel, CORE2 Restaurant, LOG2 Fleet (the public booking/ pages are intentionally not listed)
        'hotel' => ['rooms', 'reservations', 'frontdesk', 'housekeeping', 'guests', 'website'],
        'restaurant' => ['pos', 'kitchen', 'qr', 'tables', 'menu', 'banquets'],
        'fleet' => ['trips', 'vehicles', 'costs'],
        'staffing' => ['planner'],
        'timeCheck' => ['clockinPython', 'setOfficeLocation'], // clockin.php and clock.php only redirect to clockinPython.php
        'settings' => ['notificationManagement', 'notificationPreferences', 'viewNotification', 'emailNotification', 'email_dashboard', 'discord_management_notification', 'system_health', 'module_name', 'sessionTimeout', 'chatbotReview'],
        'user' => ['userProfile', 'userLog', 'createUser', 'roleType', 'changePassword', 'pdfReportPassword', 'setting', 'profile', 'privacyPolicy', 'terms', 'quick_signin', 'security'],
        'include' => ['systemHelp', 'downloadApp'],
    ];
}

/** Reject header controls and backslashes even when nested URL encoding is used. */
function app_navigation_has_unsafe_characters(string $value): bool
{
    for ($depth = 0; $depth < 8; $depth++) {
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $value)) {
            return true;
        }
        $decoded = rawurldecode($value);
        if ($decoded === $value) {
            break;
        }
        $value = $decoded;
    }
    return false;
}

/**
 * Resolve an old app-shell.php?page= bookmark without opening any target file.
 * Query bytes (including duplicate keys and nested filters) are preserved;
 * the obsolete embed flag is removed. Invalid requests use the dashboard.
 */
function app_resolve_legacy_page($requested, string $siteRoot, string $basePath): string
{
    // The base comes from server routing, but keep this helper safe in isolation.
    if ($basePath !== '' && !preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $basePath)) {
        $basePath = '';
    }
    $fallback = $basePath . '/timesheet/dashboard.php';
    if (!is_string($requested) || $requested === '' || strlen($requested) > 16384 || app_navigation_has_unsafe_characters($requested)) {
        return $fallback;
    }

    $fragmentParts = explode('#', $requested, 2);
    $urlParts = explode('?', $fragmentParts[0], 2);
    $path = $urlParts[0];
    if (!preg_match('~^/?[A-Za-z0-9_./-]+$~D', $path) || strpos($path, '//') !== false) {
        return $fallback;
    }
    foreach (explode('/', trim($path, '/')) as $segment) {
        if ($segment === '.' || $segment === '..') {
            return $fallback;
        }
    }

    $path = '/' . ltrim($path, '/');
    // '/AtieraHr3' is the project's former folder name; keep old bookmarks working.
    foreach (array_unique([$basePath, '/AtieraHotelAndRestaurant', '/AtieraHr3']) as $prefix) {
        if ($prefix !== '' && strpos($path, $prefix . '/') === 0) {
            $path = substr($path, strlen($prefix));
            break;
        }
    }

    // Older bookmarks of the clock-in screen (with or without .php, and the retired Face++ pages clockin / clock)
    // open the Python kiosk.
    if (in_array($path, ['/timeCheck/clockin', '/timeCheck/clockin.php', '/timeCheck/clock', '/timeCheck/clock.php', '/timeCheck/clockinPython'], true)) {
        $path = '/timeCheck/clockinPython.php';
    }
    $allowed = [];
    foreach (app_navigation_pages() as $module => $pages) {
        foreach ($pages as $page) {
            $allowed[] = '/' . $module . '/' . $page . '.php';
        }
    }
    if (substr_count($path, '/') === 1) {
        $matches = array_values(array_filter($allowed, static function ($candidate) use ($path) {
            return basename($candidate) === substr($path, 1);
        }));
        if (count($matches) !== 1) {
            return $fallback;
        }
        $path = $matches[0];
    }
    if (!in_array($path, $allowed, true)) {
        return $fallback;
    }

    $root = realpath($siteRoot);
    if ($root && is_dir($root . '/public')) {
        $root = realpath($root . '/public');
    }
    $file = $root ? realpath($root . $path) : false;
    if (!$root || !$file || $file !== $root . $path || !is_file($file)) {
        return $fallback;
    }

    $query = [];
    foreach (explode('&', $urlParts[1] ?? '') as $part) {
        $key = urldecode(explode('=', $part, 2)[0]);
        if ($part !== '' && !preg_match('/^embed(?:\[|$)/D', $key)) {
            $query[] = $part;
        }
    }
    $destination = $basePath . $path;
    if ($query) {
        $destination .= '?' . implode('&', $query);
    }
    if (isset($fragmentParts[1]) && $fragmentParts[1] !== '') {
        $destination .= '#' . $fragmentParts[1];
    }
    return str_replace(' ', '%20', $destination);
}
