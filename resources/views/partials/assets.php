<?php

require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/navigation.php';
/**
 * Shared presentation assets. Include once inside <head>, before page styles.
 * The script runs immediately to apply the saved theme before the first paint.
 */
if (defined('HR_THEME_ASSETS_EMITTED')) {
    return;
}
define('HR_THEME_ASSETS_EMITTED', true);

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}

$_hrThemeRoot = APP_PUBLIC_ROOT;
$_hrThemeBase = app_navigation_base_path($_SERVER, APP_ROOT);
$_hrPwaManifestFile = $_hrThemeRoot . '/manifest.webmanifest';
$_hrPwaManifestUrl = $_hrThemeBase . '/manifest.webmanifest';
if (is_file($_hrPwaManifestFile)) {
    $_hrPwaManifestUrl .= '?v=' . filemtime($_hrPwaManifestFile);
}
$_hrPwaIconFile = $_hrThemeRoot . '/assets/pwa/apple-touch-icon.png';
$_hrPwaIconUrl = $_hrThemeBase . '/assets/pwa/apple-touch-icon.png';
if (is_file($_hrPwaIconFile)) {
    $_hrPwaIconUrl .= '?v=' . filemtime($_hrPwaIconFile);
}
$_hrPwaScriptFile = $_hrThemeRoot . '/assets/js/pwa.js';
$_hrPwaScriptUrl = $_hrThemeBase . '/assets/js/pwa.js';
if (is_file($_hrPwaScriptFile)) {
    $_hrPwaScriptUrl .= '?v=' . filemtime($_hrPwaScriptFile);
}

echo '<meta name="theme-color" content="#16110c">' . "\n";
echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
// "default", not "black-translucent": pages do not use viewport-fit=cover, so a translucent bar would cover the top of the page.
echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";
echo '<meta name="apple-mobile-web-app-title" content="ATIERA">' . "\n";
echo '<link rel="manifest" href="' . htmlspecialchars($_hrPwaManifestUrl, ENT_QUOTES, 'UTF-8') . '">' . "\n";
echo '<link rel="apple-touch-icon" href="' . htmlspecialchars($_hrPwaIconUrl, ENT_QUOTES, 'UTF-8') . '">' . "\n";
echo '<script src="' . htmlspecialchars($_hrPwaScriptUrl, ENT_QUOTES, 'UTF-8') . '" defer></script>' . "\n";
// This session's form token, which assets/js/csrf.js adds to every POST (app/Support/system/csrf-guard.php checks it).
if (session_status() === PHP_SESSION_ACTIVE) {
    require_once APP_ROOT . '/app/Support/system/form-token.php';
    echo '<meta name="csrf-token" content="' . htmlspecialchars(app_form_token(), ENT_QUOTES, 'UTF-8') . '">' . "\n";
}

foreach ((require APP_ROOT . '/config/assets.php') as $_hrThemeAsset) {
    $_hrThemeFile = $_hrThemeRoot . '/' . $_hrThemeAsset;
    $_hrThemeUrl = $_hrThemeBase . '/' . $_hrThemeAsset;
    if (is_file($_hrThemeFile)) {
        $_hrThemeUrl .= '?v=' . filemtime($_hrThemeFile);
    }
    $_hrThemeUrl = htmlspecialchars($_hrThemeUrl, ENT_QUOTES, 'UTF-8');
    if (substr($_hrThemeAsset, -3) === '.js') {
        // theme.js (no flash of the wrong theme), csrf.js (before any page script sends a request) and
        // the vendored libraries (jQuery, DataTables: older pages call $() inline) run at once.
        $_hrThemeNow = in_array($_hrThemeAsset, ['assets/js/theme.js', 'assets/js/csrf.js'], true)
            || strpos($_hrThemeAsset, 'assets/vendor/') === 0;
        echo '<script src="' . $_hrThemeUrl . '"' . ($_hrThemeNow ? '' : ' defer') . '></script>' . "\n";
    } else {
        echo '<link rel="stylesheet" href="' . $_hrThemeUrl . '">' . "\n";
    }
}
unset(
    $_hrThemeRoot,
    $_hrThemeBase,
    $_hrThemeAsset,
    $_hrThemeFile,
    $_hrThemeUrl,
    $_hrThemeNow,
    $_hrPwaManifestFile,
    $_hrPwaManifestUrl,
    $_hrPwaIconFile,
    $_hrPwaIconUrl,
    $_hrPwaScriptFile,
    $_hrPwaScriptUrl
);
