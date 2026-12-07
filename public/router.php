<?php

/**
 * One entry point for every page. There is no file per page under public/: .htaccess sends any .php address that is
 * not a real file here, and this file
 *   1. finds the page: the address after the site's folder ("/AtieraHotelAndRestaurant/hr3/leave/assign-leave.php"
 *      gives "hr3/leave/assign-leave.php");
 *   2. sends an old address that moved to its new one (app/Http/redirects.php), keeping the ?query;
 *   3. runs the page's controller (app/Http/routes.php). Department pages sign the user in first (bootstrap/app.php);
 *      site pages (logout, chat endpoints, ...) run app/Support/system/audit-request.php and check sign-in themselves.
 *   Anything else is a 404.
 *
 * Files that do their own work (downloads, JSON endpoints, the clock-in kiosk, cron jobs, sign-in steps) and
 * public/index.php are real files: Apache serves them directly, without this router.
 *
 * The request is made to look exactly like the old page file (SCRIPT_NAME, SCRIPT_FILENAME, PHP_SELF) and APP_ROUTE
 * names the page, so the page gate, audit trail, form token check and links all see "hr3/leave/assign-leave.php"
 * (app_current_page() in bootstrap/paths.php).
 */

require_once __DIR__ . '/../bootstrap/paths.php';

$appRequestPath = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH));
// The site's folder: where this router is, without /public when the project folder itself is served (XAMPP).
$appScriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/router.php'))), '/');
$appBases = array_unique([$appScriptDir, preg_replace('~/public$~', '', $appScriptDir)]);
$appBase = $appRoute = null;
foreach ($appBases as $appCandidate) {
    if (strpos($appRequestPath, $appCandidate . '/') === 0) {
        $appRoute = substr($appRequestPath, strlen($appCandidate) + 1);
        $appBase = $appCandidate;
        break;
    }
}
$appValid = is_string($appRoute) && preg_match('~^(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.php$~D', $appRoute);

$appRedirects = require APP_ROOT . '/app/Http/redirects.php';
if ($appValid && isset($appRedirects[$appRoute])) {
    $appTarget = $appBase . '/' . $appRedirects[$appRoute];
    $appQuery = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($appQuery !== '') {
        $appTarget .= (strpos($appTarget, '?') === false ? '?' : '&') . $appQuery;
    }
    header('Location: ' . $appTarget, true, 308);
    exit;
}

$appController = $appValid ? (app_routes()[$appRoute] ?? null) : null;
if ($appController === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The requested page was not found.';
    exit;
}

define('APP_ROUTE', $appRoute);
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $appBase . '/' . $appRoute;
$_SERVER['SCRIPT_FILENAME'] = APP_PUBLIC_ROOT . '/' . $appRoute;
$appControllerFile = APP_ROOT . '/app/Http/Controllers/' . $appController;
$appSignIn = isset(app_department_modules()[strstr($appRoute, '/', true) ?: '']);
unset($appRequestPath, $appScriptDir, $appBases, $appBase, $appRoute, $appCandidate, $appValid, $appRedirects, $appController);

if ($appSignIn) {
    // Department page: sign in and check the session, as every page file did.
    unset($appSignIn);
    require_once APP_ROOT . '/bootstrap/app.php';
} else {
    // Site page: idle timeout, form token and audit trail; the controller checks sign-in itself.
    unset($appSignIn);
    require_once APP_ROOT . '/app/Support/system/audit-request.php';
}
require $appControllerFile;
