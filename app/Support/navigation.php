<?php
/** Native-page navigation and the former shell's bookmark compatibility. */

function hr3_navigation_base_path(array $server, ?string $siteRoot = null): string
{
    $root = realpath($siteRoot ?? dirname(__DIR__, 2));
    $documentRoot = $server['DOCUMENT_ROOT'] ?? '';
    $documentRoot = is_string($documentRoot) && $documentRoot !== '' ? realpath($documentRoot) : false;
    $fallback = $root && basename($root) === 'public_html' ? '/public_html' : '';
    if ($root && $documentRoot) {
        if ($root === $documentRoot) {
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
    if ($root && $file && strpos($file, $root . DIRECTORY_SEPARATOR) === 0) {
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($root)));
        if (substr($script, -strlen($relative)) === $relative) {
            return substr($script, 0, -strlen($relative));
        }
    }

    $directory = dirname($script);
    $modules = ['shift', 'leave', 'claims', 'timesheet', 'timeAndattendance', 'timeCheck', 'employee', 'settings', 'user', 'include'];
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
function hr3_navigation_pages(): array
{
    return [
        'employee' => ['employee', 'addemployee', 'departmentType', 'viewPersonalDetails', 'positionType'],
        'shift' => ['assignShift', 'viewShift', 'noShift', 'reqShift', 'shiftAutoBalance', 'addShift', 'reqType', 'statusType', 'holiday'],
        'leave' => ['assignLeave', 'leave', 'leaveBalance', 'employeeLeaveBalance', 'leaveType'],
        'claims' => ['viewAssignClaim', 'claims', 'claimsView', 'employee_claims_list', 'employee_claims_detail', 'eventType', 'expensesType'],
        'timesheet' => ['dashboard', 'dashboard2', 'employee_dashboard', 'timesheet', 'timesheetReport', 'timesheet15day', 'manageAllowedLocation'],
        'timeAndattendance' => ['time', 'timeAnomaly', 'absenceManagement', 'cctvMonitoring'],
        'timeCheck' => ['clockin', 'clock', 'setOfficeLocation'],
        'settings' => ['notificationManagement', 'notificationPreferences', 'viewNotification', 'emailNotification', 'email_dashboard', 'discord_management_notification', 'system_health', 'module_name', 'syncToCloud'],
        'user' => ['userProfile', 'userLog', 'createUser', 'roleType', 'changePassword', 'pdfReportPassword', 'setting', 'profile', 'privacyPolicy', 'terms', 'quick_signin'],
        'include' => ['systemHelp', 'downloadApp'],
    ];
}

/** Reject header controls and backslashes even when nested URL encoding is used. */
function hr3_navigation_has_unsafe_characters(string $value): bool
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
function hr3_resolve_legacy_page($requested, string $siteRoot, string $basePath): string
{
    // The base comes from server routing, but keep this helper safe in isolation.
    if ($basePath !== '' && !preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+$~D', $basePath)) {
        $basePath = '';
    }
    $fallback = $basePath . '/timesheet/dashboard.php';
    if (!is_string($requested) || $requested === '' || strlen($requested) > 16384 || hr3_navigation_has_unsafe_characters($requested)) {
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
    foreach (array_unique([$basePath, '/public_html']) as $prefix) {
        if ($prefix !== '' && strpos($path, $prefix . '/') === 0) {
            $path = substr($path, strlen($prefix));
            break;
        }
    }

    // Older bookmarks used both spellings for the standalone clock-in screen.
    if ($path === '/timeCheck/clockin') {
        $path .= '.php';
    }
    $allowed = [];
    foreach (hr3_navigation_pages() as $module => $pages) {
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
