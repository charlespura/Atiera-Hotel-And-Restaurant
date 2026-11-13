<?php
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/navigation.php';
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

$_hrThemeRoot = HR3_PUBLIC_ROOT;
$_hrThemeBase = hr3_navigation_base_path($_SERVER, HR3_ROOT);

foreach ((require HR3_ROOT . '/config/assets.php') as $_hrThemeAsset) {
    $_hrThemeFile = $_hrThemeRoot . '/' . $_hrThemeAsset;
    $_hrThemeUrl = $_hrThemeBase . '/' . $_hrThemeAsset;
    if (is_file($_hrThemeFile)) {
        $_hrThemeUrl .= '?v=' . filemtime($_hrThemeFile);
    }
    $_hrThemeUrl = htmlspecialchars($_hrThemeUrl, ENT_QUOTES, 'UTF-8');
    if (substr($_hrThemeAsset, -3) === '.js') {
        echo '<script src="' . $_hrThemeUrl . '"' . ($_hrThemeAsset !== 'assets/js/theme.js' ? ' defer' : '') . '></script>' . "\n";
    } else {
        echo '<link rel="stylesheet" href="' . $_hrThemeUrl . '">' . "\n";
    }
}
unset($_hrThemeRoot, $_hrThemeBase, $_hrThemeAsset, $_hrThemeFile, $_hrThemeUrl);
