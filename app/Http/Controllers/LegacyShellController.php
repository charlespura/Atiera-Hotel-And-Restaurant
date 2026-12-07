<?php

// Compatibility for saved app-shell URLs; modules now render native PHP pages.
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
$siteRoot = APP_ROOT;
require_once $siteRoot . '/app/Support/system/navigation.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    // A 302 would turn a submitted form into a GET and silently discard its data.
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Open the module page directly before submitting this form.';
    exit;
}

$destination = app_resolve_legacy_page(
    $_GET['page'] ?? '/hr3/timesheet/dashboard.php',
    $siteRoot,
    app_navigation_base_path($_SERVER, $siteRoot)
);
header('Location: ' . $destination, true, 302);
exit;
