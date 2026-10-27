<?php
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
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

// Support both the existing /public_html installation and a document root
// pointed directly at this project without changing any module URLs.
$_hrThemeRoot = realpath(HR3_ROOT);
$_hrThemeDocumentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$_hrThemeBase = '/public_html';
if ($_hrThemeRoot && $_hrThemeDocumentRoot && (
    $_hrThemeRoot === $_hrThemeDocumentRoot ||
    strpos($_hrThemeRoot, rtrim($_hrThemeDocumentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0
)) {
    $_hrThemeBase = str_replace(DIRECTORY_SEPARATOR, '/', substr($_hrThemeRoot, strlen(rtrim($_hrThemeDocumentRoot, DIRECTORY_SEPARATOR))));
}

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
unset($_hrThemeRoot, $_hrThemeDocumentRoot, $_hrThemeBase, $_hrThemeAsset, $_hrThemeFile, $_hrThemeUrl);
