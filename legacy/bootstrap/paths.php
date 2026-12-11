<?php

/**
 * Filesystem paths only: safe to load from views, commands, APIs and exports.
 * It is also the first file almost every entry point loads, so it applies the session cookie settings
 * (app/System/session-security.php) before any session starts.
 */
require_once dirname(__DIR__) . '/app/System/session-security.php';
if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
if (!defined('APP_PUBLIC_ROOT')) {
    define('APP_PUBLIC_ROOT', APP_ROOT . '/public');
}
// Old names, kept so scripts written before the shared core was split from HR3 still work.
if (!defined('HR3_ROOT')) {
    define('HR3_ROOT', APP_ROOT);
}
if (!defined('HR3_PUBLIC_ROOT')) {
    define('HR3_PUBLIC_ROOT', APP_PUBLIC_ROOT);
}

// The app's namespaced classes load on first use, with no Composer step: Atiera\Hr4\Payroll\PayrollPeriodService is
// app/Hr4/Payroll/PayrollPeriodService.php (docs/architecture.md, "Modules split into controller, service and view").
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Atiera\\')) {
        $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen('Atiera\\'))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

/**
 * Every module folder sits inside its department's folder, the same way in all four places:
 *   public/hr3/leave/            the page addresses
 *   app/Http/Controllers/Hr3/Leave/  the controllers
 *   app/Hr3/Leave/               the services (namespace Atiera\Hr3\Leave)
 *   resources/views/hr3/leave/   the views
 * department folder => its module folders under public/. "shared" holds the modules every department uses.
 */
function app_department_modules(): array
{
    return [
        'hr1' => ['recruitment', 'applicants', 'onboarding', 'performance', 'recognition'],
        'hr2' => ['competency', 'learning', 'training', 'succession', 'ess'],
        'hr3' => ['shift', 'staffing', 'time-attendance', 'time-check', 'leave', 'overtime', 'timesheet', 'claims'],
        'hr4' => ['payroll', 'loans', 'compensation', 'benefits', 'diagnostics', 'separation', 'analytics'],
        'adm' => ['administrative'],
        'core1' => ['hotel'],
        'core2' => ['restaurant'],
        'log1' => ['logistics'],
        'log2' => ['fleet'],
        'fin' => ['financials'],
        'shared' => ['employee', 'announcements', 'approvals', 'helpdesk', 'executive', 'rbac', 'settings', 'user'],
    ];
}

/** The department folder of a module folder ("leave" => "hr3"), or null when the module is not in one. */
function app_module_department(string $module): ?string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (app_department_modules() as $department => $modules) {
            foreach ($modules as $name) {
                $map[$name] = $department;
            }
        }
        // Folder names from before the kebab-case rename (old bookmarks): app/Http/redirects.php sends them on.
        $map += ['timeAndattendance' => 'hr3', 'timeCheck' => 'hr3'];
    }
    return $map[$module] ?? null;
}

/**
 * An old page path from before the department folders ("/leave/x.php" or "leave/x.php") in its new place
 * ("/hr3/leave/x.php"). Any other path comes back unchanged.
 */
function app_department_path(string $path): string
{
    if (preg_match('~^(/?)([A-Za-z]+)(/.*)$~', $path, $m) && ($department = app_module_department($m[2])) !== null) {
        return $m[1] . $department . '/' . $m[2] . $m[3];
    }
    return $path;
}

/** Page address under the site => its controller under app/Http/Controllers/ (app/Http/routes.php). */
function app_routes(): array
{
    static $routes = null;
    return $routes ??= require APP_ROOT . '/app/Http/routes.php';
}

/**
 * Does the page at $path ("/hr3/leave/assign-leave.php" or without the first slash, no ?query) exist? Either a routed
 * page (app/Http/routes.php) or a real file under public/.
 */
function app_page_exists(string $path): bool
{
    $path = ltrim((string) parse_url($path, PHP_URL_PATH), '/');
    return $path !== '' && (isset(app_routes()[$path]) || is_file(APP_PUBLIC_ROOT . '/' . $path));
}

/**
 * The page this request runs, as its path under public/ ("hr3/leave/assign-leave.php", "index.php"), or '' when it is
 * not a page under public/ (command line). Routed pages have no file: public/router.php names them in APP_ROUTE.
 * The audit trail, the page gate, the form token check and the sign-in checks all use this one answer.
 */
function app_current_page(): string
{
    if (defined('APP_ROUTE')) {
        return APP_ROUTE;
    }
    $public = realpath(APP_PUBLIC_ROOT);
    $file = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if (!$public || !$file || strpos($file, $public . DIRECTORY_SEPARATOR) !== 0) {
        return '';
    }
    return str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($public) + 1));
}

if (!function_exists('app_path')) {
    function app_path($relative = '')
    {
        return APP_ROOT . ($relative === '' ? '' : '/' . ltrim($relative, '/\\'));
    }
}

function app_storage_path($relative = '')
{
    return app_path('storage' . ($relative === '' ? '' : '/' . ltrim($relative, '/\\')));
}

/** Browser files have a separate filesystem root from private application code. */
function app_public_path($relative = '')
{
    return APP_PUBLIC_ROOT . ($relative === '' ? '' : '/' . ltrim($relative, '/\\'));
}

/** Keep PDF caches in storage, with a writable fallback for read-only deployments. */
function app_mpdf_temp_dir()
{
    $identity = function_exists('posix_geteuid') ? (string) posix_geteuid() : PHP_SAPI;
    $fallback = rtrim(sys_get_temp_dir(), '/\\') . '/hr3-mpdf-' . substr(sha1(APP_ROOT . ':' . $identity), 0, 12);
    foreach ([app_storage_path('cache/mpdf'), $fallback] as $directory) {
        // mPDF writes into an "mpdf" subfolder: it must be writable too (it may belong to another user).
        $inner = $directory . '/mpdf';
        if ((is_dir($directory) || @mkdir($directory, 0770, true)) && is_writable($directory) && (!is_dir($inner) || is_writable($inner))) {
            return $directory;
        }
    }
    throw new RuntimeException('No writable PDF cache directory is available.');
}
