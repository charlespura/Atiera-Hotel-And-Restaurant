<?php

/**
 * Filesystem paths only: safe to load from views, commands, APIs and exports.
 * It is also the first file almost every entry point loads, so it applies the session cookie settings
 * (app/Support/session_security.php) before any session starts.
 */
require_once dirname(__DIR__) . '/app/Support/session_security.php';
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

// The app's namespaced classes load on first use, with no Composer step: Atiera\Payroll\PayrollPeriodService is
// app/Payroll/PayrollPeriodService.php (docs/architecture.md, "Modules split into controller, service and view").
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Atiera\\')) {
        $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen('Atiera\\'))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

function app_path($relative = '')
{
    return APP_ROOT . ($relative === '' ? '' : '/' . ltrim($relative, '/\\'));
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
