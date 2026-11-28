<?php
/**
 * Filesystem paths only: safe to load from views, commands, APIs and exports.
 * It is also the first file almost every entry point loads, so it applies the session cookie settings
 * (app/Support/session_security.php) before any session starts.
 */
require_once dirname(__DIR__) . '/app/Support/session_security.php';
if (!defined('HR3_ROOT')) {
    define('HR3_ROOT', dirname(__DIR__));
}
if (!defined('HR3_PUBLIC_ROOT')) {
    define('HR3_PUBLIC_ROOT', HR3_ROOT . '/public');
}

function hr3_path($relative = '')
{
    return HR3_ROOT . ($relative === '' ? '' : '/' . ltrim($relative, '/\\'));
}

function hr3_storage_path($relative = '')
{
    return hr3_path('storage' . ($relative === '' ? '' : '/' . ltrim($relative, '/\\')));
}

/** Browser files have a separate filesystem root from private application code. */
function hr3_public_path($relative = '')
{
    return HR3_PUBLIC_ROOT . ($relative === '' ? '' : '/' . ltrim($relative, '/\\'));
}

/** Keep PDF caches in storage, with a writable fallback for read-only deployments. */
function hr3_mpdf_temp_dir()
{
    $identity = function_exists('posix_geteuid') ? (string) posix_geteuid() : PHP_SAPI;
    $fallback = rtrim(sys_get_temp_dir(), '/\\') . '/hr3-mpdf-' . substr(sha1(HR3_ROOT . ':' . $identity), 0, 12);
    foreach ([hr3_storage_path('cache/mpdf'), $fallback] as $directory) {
        // mPDF writes into an "mpdf" subfolder: it must be writable too (it may belong to another user).
        $inner = $directory . '/mpdf';
        if ((is_dir($directory) || @mkdir($directory, 0770, true)) && is_writable($directory) && (!is_dir($inner) || is_writable($inner))) {
            return $directory;
        }
    }
    throw new RuntimeException('No writable PDF cache directory is available.');
}
