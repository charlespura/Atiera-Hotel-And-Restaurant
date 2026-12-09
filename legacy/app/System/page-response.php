<?php

/** Prepare authenticated UI documents for the same-document page lifecycle. */
function app_prepare_page_response(string $html): string
{
    $requestPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (preg_match('~/(?:quick-signin|security|clockin|clockin-python|clock)\.php$~i', $requestPath)) {
        return $html;
    }
    // A token or action may already have been consumed by the PHP controller.
    // Leave its first response native so startup never repeats that request.
    foreach (array_keys($_GET) as $key) {
        if (preg_match('~^(?:delete(?:_id)?|remove|action|ajax(?:_filter)?|download(?:_pdf)?|view_pdf|export|disconnect|trigger|diagnose|token|reset|confirm|logout|approve|reject)(?:\[|$)~i', (string) $key)) {
            return $html;
        }
    }
    if ((defined('APP_NATIVE_PAGE_RESPONSE') && APP_NATIVE_PAGE_RESPONSE) ||
        strpos($html, '<!-- hr-persistent-shell:start -->') === false ||
        stripos($html, '<html') === false || stripos($html, '<head') === false ||
        preg_match('~<script\b[^>]*\btype\s*=\s*[\'"]module[\'"]~i', $html)) {
        return $html;
    }
    $routes = [];
    $base = app_navigation_base_path($_SERVER, APP_ROOT);
    foreach (app_navigation_pages() as $module => $pages) {
        foreach ($pages as $page) {
            $routes[] = $base . '/' . $module . '/' . $page . '.php';
        }
    }
    // navigation.js reloads a page outside these routes natively. Sending it native now avoids
    // that second load, which ran the page twice and lost its one-time flash messages.
    if (!in_array($requestPath, $routes, true)) {
        return $html;
    }
    $assets = require APP_ROOT . '/config/assets.php';
    $shared = static function (string $attributes) use ($assets): bool {
        if (!preg_match('~\b(?:src|href)\s*=\s*([\'"])(.*?)\1~is', $attributes, $match)) {
            return false;
        }
        $path = (string) parse_url(html_entity_decode($match[2], ENT_QUOTES, 'UTF-8'), PHP_URL_PATH);
        foreach ($assets as $asset) {
            if (substr($path, -strlen('/' . $asset)) === '/' . $asset) {
                return true;
            }
        }
        return false;
    };
    $parts = preg_split('~(<!-- hr-persistent-shell:(?:start|end) -->)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $persistent = false;
    foreach ($parts as &$part) {
        if ($part === '<!-- hr-persistent-shell:start -->') {
            $persistent = true;
            continue;
        }
        if ($part === '<!-- hr-persistent-shell:end -->') {
            $persistent = false;
            continue;
        }
        if ($persistent) {
            continue;
        }
        $part = preg_replace_callback('~<script\b([^>]*)>(.*?)</script\s*>~is', static function ($match) use ($shared) {
            $attributes = $match[1];
            if ($shared($attributes) || preg_match('~\btype\s*=\s*([\'"])(?!text/javascript\1|application/javascript\1)[^\'"]+\1~i', $attributes)) {
                return $match[0];
            }
            $attributes = preg_replace('~\s+type\s*=\s*([\'"]).*?\1~is', '', $attributes);
            $attributes = preg_replace('~\bsrc(\s*=)~i', 'data-hr-src$1', $attributes);
            return '<script type="application/x-hr-page"' . $attributes . '>' . $match[2] . '</script>';
        }, $part);
        $part = preg_replace('~<style\b(?![^>]*data-hr-page-style)~i', '<style data-hr-page-style', $part);
        $part = preg_replace_callback('~<link\b([^>]*)>~is', static function ($match) use ($shared) {
            if ($shared($match[1]) || !preg_match('~\brel\s*=\s*([\'"])stylesheet\1~i', $match[1])) {
                return $match[0];
            }
            return '<link data-hr-page-style' . $match[1] . '>';
        }, $part);
    }
    unset($part);
    $html = implode('', $parts);
    $html = preg_replace('~<body\b~i', '<body data-hr-navigation', $html, 1);
    $options = json_encode(['routes' => $routes], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return preg_replace('~</head\s*>~i', '<script type="application/json" id="hr-navigation-options">' . $options . '</script></head>', $html, 1);
}

function app_start_page_response(): void
{
    static $started = false;
    if ($started) {
        return;
    }
    $started = true;
    define('APP_NATIVE_PAGE_RESPONSE', ($_COOKIE['hr_native_navigation'] ?? '') === '1');
    if (APP_NATIVE_PAGE_RESPONSE) {
        setcookie('hr_native_navigation', '', time() - 3600, '/');
    }
    ob_start('app_prepare_page_response');
}
