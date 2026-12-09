<?php

/** Native-page navigation and the former shell's bookmark compatibility. */

require_once dirname(__DIR__, 2) . '/bootstrap/paths.php'; // app_department_path()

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
    $relative = null;
    if (defined('APP_ROUTE') && $siteRoot === null) {
        $relative = '/' . APP_ROUTE; // a routed page has no file (public/router.php)
    } elseif ($publicRoot && $file && strpos($file, $publicRoot . DIRECTORY_SEPARATOR) === 0) {
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($publicRoot)));
    }
    if ($relative !== null) {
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
    $modules = ['shift', 'leave', 'claims', 'timesheet', 'time-attendance', 'time-check', 'timeAndattendance', 'timeCheck', 'employee', 'settings', 'user', 'include',
        'careers', 'recruitment', 'applicants', 'onboarding', 'performance', 'recognition', 'competency', 'learning', 'training',
        'succession', 'ess', 'overtime', 'announcements', 'verify', 'administrative', 'logistics', 'financials', 'hotel', 'restaurant', 'fleet', 'booking', 'staffing', 'payroll', 'compensation', 'benefits', 'diagnostics', 'separation', 'analytics', 'rbac', 'executive'];
    $module = basename($directory);
    if (in_array($module, $modules, true) || app_module_department($module) !== null) {
        $directory = dirname($directory);
        // Module folders sit in their department's folder (/hr3/leave/): drop that folder as well.
        if (app_module_department($module) !== null && basename($directory) === app_module_department($module)) {
            $directory = dirname($directory);
        }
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
        'shared/employee' => ['employee', 'addemployee', 'department-type', 'view-personal-details', 'position-type', 'contract-type', 'job-history', 'government-ids'],
        // HR1 Talent Acquisition (the public careers/ portal is intentionally not listed)
        'hr1/recruitment' => ['requisitions', 'postings'],
        'hr1/applicants' => ['pipeline', 'application', 'interviews', 'offers'],
        'hr1/onboarding' => ['tasks', 'requirements', 'templates'],
        'hr1/performance' => ['probation', 'appraisals', 'my-appraisal'],
        'hr1/recognition' => ['wall'],
        // HR2 Talent Development
        'hr2/competency' => ['library', 'assessments'],
        'hr2/learning' => ['courses', 'course', 'my-learning'],
        'hr2/training' => ['sessions'],
        'hr2/succession' => ['plans'],
        'hr2/ess' => ['home', 'profile-requests', 'documents', 'payslips', 'resign'],
        // HR4 Compensation and HCM
        'hr4/payroll' => ['periods', 'contributions', 'service-charge', 'remittances'],
        'hr4/loans' => ['requests', 'my-loans', 'types'],
        'hr4/compensation' => ['grades', 'adjustments'],
        'hr4/benefits' => ['plans', 'my-benefits', 'types'],
        'hr4/diagnostics' => ['requests', 'new', 'setup', 'reports'],
        'hr4/separation' => ['requests', 'types'],
        'hr4/analytics' => ['overview'],
        // Roles and permissions
        'shared/rbac' => ['roles', 'matrix', 'assignments', 'audit-trail'],
        'hr3/shift' => ['assign-shift', 'view-shift', 'no-shift', 'req-shift', 'shift-auto-balance', 'publish', 'add-shift', 'status-type', 'holiday', 'pdfreport'],
        'hr3/leave' => ['assign-leave', 'calendar', 'leave-balance', 'employee-leave-balance', 'leave-type', 'blackouts'],
        'hr3/claims' => ['view-assign-claim', 'claims', 'claims-view', 'employee-claims-list', 'employee-claims-detail', 'expenses-type'],
        'hr3/timesheet' => ['dashboard', 'timesheet', 'timesheet-report', 'timesheet15day', 'cutoff'],
        'hr3/time-attendance' => ['time', 'exceptions', 'corrections', 'absence-management', 'rules'],
        'hr3/overtime' => ['requests', 'official-business'],
        'shared/announcements' => ['board'],
        'shared/approvals' => ['inbox'],
        'shared/helpdesk' => ['my-tickets', 'new', 'queue', 'ticket', 'admin', 'dashboard'],
        'shared/executive' => ['dashboard', 'live-office'],
        // ADM Administrative department
        'adm/administrative' => ['facilities', 'records', 'legal', 'visitors'],
        // LOG1 Logistics 1 and FIN Financials
        'log1/logistics' => ['suppliers', 'requests', 'orders', 'inventory', 'assets', 'documents'],
        'fin/financials' => ['payables', 'receivables', 'ledger', 'budgets', 'reports'],
        // CORE1 Hotel, CORE2 Restaurant, LOG2 Fleet (the public booking/ pages are intentionally not listed)
        'core1/hotel' => ['rooms', 'reservations', 'frontdesk', 'housekeeping', 'lost-found', 'guests', 'website'],
        'core2/restaurant' => ['pos', 'kitchen', 'qr', 'tables', 'menu', 'banquets'],
        'log2/fleet' => ['trips', 'vehicles', 'costs'],
        'hr3/staffing' => ['planner'],
        'hr3/time-check' => ['clockin-python', 'set-office-location'], // clockin.php and clock.php only redirect to clockin-python.php (app/Http/redirects.php)
        'shared/settings' => ['notification-management', 'notification-preferences', 'view-notification', 'email-notification', 'email-dashboard', 'discord-management-notification', 'system-health', 'module-name', 'session-timeout', 'chatbot-review', 'approval-rules', 'configurable-types', 'security-alerts'],
        'shared/user' => ['user-profile', 'user-log', 'create-user', 'role-type', 'change-password', 'pdf-report-password', 'setting', 'profile', 'privacy-policy', 'terms', 'quick-signin', 'security'],
        'include' => ['system-help'],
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
    $fallback = $basePath . '/hr3/timesheet/dashboard.php';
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
    if (in_array($path, ['/timeCheck/clockin', '/timeCheck/clockin.php', '/timeCheck/clock', '/timeCheck/clock.php', '/timeCheck/clockinPython', '/hr3/time-check/clockin', '/hr3/time-check/clockin.php', '/hr3/time-check/clock', '/hr3/time-check/clock.php', '/hr3/time-check/clockinPython'], true)) {
        $path = '/hr3/time-check/clockin-python.php';
    }
    // Bookmarks from before the department folders: /leave/x.php is now /hr3/leave/x.php. Then pages renamed since
    // (kebab-case: /hr3/leave/assignLeave.php is /hr3/leave/assign-leave.php) follow app/Http/redirects.php.
    $path = app_department_path($path);
    static $redirects = null;
    $redirects ??= is_file(APP_ROOT . '/app/Http/redirects.php') ? (array) require APP_ROOT . '/app/Http/redirects.php' : [];
    $renamed = $redirects[ltrim($path, '/')] ?? null;
    if (is_string($renamed) && strpos($renamed, '?') === false) {
        $path = '/' . $renamed;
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

    // A routed page (that site's app/Http/routes.php, no file) or a real file under its public/.
    $site = realpath($siteRoot);
    static $routeLists = [];
    $routesFile = $site ? $site . '/app/Http/routes.php' : '';
    if ($routesFile !== '' && !isset($routeLists[$routesFile])) {
        $routeLists[$routesFile] = is_file($routesFile) ? (array) require $routesFile : [];
    }
    if (!isset($routeLists[$routesFile][ltrim($path, '/')])) {
        $root = $site && is_dir($site . '/public') ? realpath($site . '/public') : $site;
        $file = $root ? realpath($root . $path) : false;
        if (!$root || !$file || $file !== $root . $path || !is_file($file)) {
            return $fallback;
        }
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
