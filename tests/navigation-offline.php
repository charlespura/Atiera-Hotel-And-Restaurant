<?php

require __DIR__ . '/../app/Support/system/navigation.php';

// Resolution checks only inspect filenames. No destination page or DB is loaded.
$root = dirname(__DIR__);
$checks = 0;
function expect_navigation($actual, $expected): void
{
    global $checks;
    $checks++;
    if ($actual !== $expected) {
        throw new LogicException('Navigation check ' . $checks . ': ' . var_export($actual, true) . ' did not match ' . var_export($expected, true));
    }
}

expect_navigation(app_navigation_base_path(['SCRIPT_NAME' => '/AtieraHotelAndRestaurant/app-shell.php'], $root), '/AtieraHotelAndRestaurant');
expect_navigation(app_navigation_base_path(['SCRIPT_NAME' => '/app-shell.php'], $root), '');
expect_navigation(app_navigation_base_path(['SCRIPT_NAME' => '/tools/hr3/user/profile.php'], $root), '/tools/hr3');
expect_navigation(app_navigation_base_path(['SCRIPT_NAME' => '/tools/hr3/shared/user/profile.php'], $root), '/tools/hr3');
expect_navigation(app_navigation_base_path(['SCRIPT_NAME' => '/tools/hr3/leave/assign-leave.php'], $root), '/tools');
expect_navigation(app_navigation_base_path(['DOCUMENT_ROOT' => $root], $root), '');
expect_navigation(app_navigation_base_path(['DOCUMENT_ROOT' => dirname($root)], $root), '/' . basename($root));
expect_navigation(app_navigation_base_path([
    'SCRIPT_NAME' => '/hr/user/profile.php', 'SCRIPT_FILENAME' => $root . '/public/shared/user/profile.php',
], $root), '/hr');

foreach (['', '/AtieraHotelAndRestaurant', '/hr/project'] as $base) {
    $default = $base . '/hr3/timesheet/dashboard.php';
    foreach ([null, [], '', '/hr3/timesheet/dashboard.php'] as $requested) {
        expect_navigation(app_resolve_legacy_page($requested, $root, $base), $default);
    }
    expect_navigation(app_resolve_legacy_page('/shared/employee/employee.php', $root, $base), $base . '/shared/employee/employee.php');
    expect_navigation(app_resolve_legacy_page('/AtieraHotelAndRestaurant/shared/user/profile.php?embed=1', $root, $base), $base . '/shared/user/profile.php');
    expect_navigation(app_resolve_legacy_page('employee.php?department=HR3#people', $root, $base), $base . '/shared/employee/employee.php?department=HR3#people');
    expect_navigation(app_resolve_legacy_page('/hr3/time-check/clockinPython?embed=1', $root, $base), $base . '/hr3/time-check/clockin-python.php');
    expect_navigation(app_resolve_legacy_page('/hr3/time-check/clockin?embed=1', $root, $base), $base . '/hr3/time-check/clockin-python.php');
    expect_navigation(app_resolve_legacy_page('/hr3/time-check/clock.php', $root, $base), $base . '/hr3/time-check/clockin-python.php');
    expect_navigation(app_resolve_legacy_page('/hr3/time-check/clockin-python.php', $root, $base), $base . '/hr3/time-check/clockin-python.php');
    expect_navigation(
        app_resolve_legacy_page('/hr3/claims/view-assign-claim.php?filters[department]=HR3&filters[status][]=pending&filters[status][]=paid&search=A%26B&status=one&status=two&embed=1&%65mbed=0&embed[]=1#claims', $root, $base),
        $base . '/hr3/claims/view-assign-claim.php?filters[department]=HR3&filters[status][]=pending&filters[status][]=paid&search=A%26B&status=one&status=two#claims'
    );
    expect_navigation(app_resolve_legacy_page('/shared/user/profile.php?tab=personal&embedder=yes#contact details', $root, $base), $base . '/shared/user/profile.php?tab=personal&embedder=yes#contact%20details');
    expect_navigation(app_resolve_legacy_page('/shared/user/quick-signin.php?code=123456&embed=1#approve', $root, $base), $base . '/shared/user/quick-signin.php?code=123456#approve');
    expect_navigation(app_resolve_legacy_page('/shared/employee/employee.php?filter=../test', $root, $base), $base . '/shared/employee/employee.php?filter=../test');

    foreach ([
        'https://attacker.example/employee/employee.php', '//attacker.example/employee/employee.php',
        'javascript:alert(1)', 'http:/attacker.example/employee/employee.php',
        '/AtieraHotelAndRestaurant/../employee/employee.php', '/shared/employee/./employee.php', '/shared/employee/../user/profile.php',
        '/shared/employee/%2e%2e/user/profile.php', '/shared/employee/%252e%252e/user/profile.php',
        '/employee%2femployee.php', '/employee\\employee.php', '/employee%5cemployee.php',
        '/employee%255cemployee.php', '/shared/employee/employee.php%00',
        "/shared/employee/employee.php\r\nX-Injected: yes", '/shared/employee/employee.php?x=%0d%0aX-Injected:yes',
        '/shared/employee/employee.php?x=%250aX-Injected:yes', '/shared/employee/employee.php#%0aX-Injected:yes',
        '/shared/employee/missing.php', '/wrong-module/employee.php', '/shared/employee/employee.php/extra',
        '/shared/employee/employee.php.jpg', '/picture/logo2.png', '/.env', '/config/config.php',
        '/dbconnection/mainDb.php', '/api/employeesApi.php', '/shared/employee/syncEmployee.php',
        '/config/database/main.php', '/config/database/employee.php', '/app/Support/system/navigation.php',
        '/bootstrap/app.php', '/app/Http/Controllers/Auth/LoginController.php',
        '/shared/employee/employeeNewhired.php', '/hr3/claims/claims-summary.php', '/hr3/time-attendance/employee-attendance-report.php',
        '/shared/employee/delete-employee.php', '/shared/employee/update-employee.php', '/hr3/shift/save_schedule.php',
        '/hr3/claims/reveal_all_amounts.php', '/shared/user/check-code-status.php', '/shared/settings/cron_email_notifications.php',
        '/resources/views/partials/assets.php', '/include/mark-all-as-read.php', '/hr3/shift/vendor/autoload.php',
        '/app-shell.php', '/profile.php/ignored',
    ] as $requested) {
        expect_navigation(app_resolve_legacy_page($requested, $root, $base), $default);
    }
}
// A bookmark from before the department folders opens the page in its new folder.
expect_navigation(app_resolve_legacy_page('/hr/project/employee/employee.php?department=HR3', $root, '/hr/project'), '/hr/project/shared/employee/employee.php?department=HR3');
expect_navigation(app_resolve_legacy_page('/AtieraHotelAndRestaurant/leave/assign-leave.php?id=4', $root, '/AtieraHotelAndRestaurant'), '/AtieraHotelAndRestaurant/hr3/leave/assign-leave.php?id=4');
expect_navigation(app_resolve_legacy_page('/timeCheck/clockin.php', $root, ''), '/hr3/time-check/clockin-python.php');
expect_navigation(app_resolve_legacy_page('/shared/user/profile.php', $root . '/missing-project', '/AtieraHotelAndRestaurant'), '/AtieraHotelAndRestaurant/hr3/timesheet/dashboard.php');
expect_navigation(app_resolve_legacy_page('/shared/user/profile.php', $root, '//attacker.example'), '/shared/user/profile.php');

// A report's HTML string or an API response does not make it a page document.
// Inspect PHP tokens, without executing modules or opening their connections.
$routes = require $root . '/app/Http/routes.php';
foreach (app_navigation_pages() as $module => $pages) {
    foreach ($pages as $page) {
        // A routed page (app/Http/routes.php, run by public/router.php) draws its document through its controller's view.
        $route = $routes[$module . '/' . $page . '.php'] ?? null;
        $source = $route === null ? file_get_contents($root . '/public/' . $module . '/' . $page . '.php') : '';
        $controller = $route !== null ? [1 => '/app/Http/Controllers/' . $route]
            : (preg_match("~'(/app/Http/Controllers/[\\w/]+\\.php)'~", $source, $found) ? $found : null);
        if ($controller && preg_match("~'(/resources/views/[\\w/-]+\\.php)'~", (string) file_get_contents($root . $controller[1]), $view)) {
            $source = file_get_contents($root . $view[1]);
        }
        $inlineHtml = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && $token[0] === T_INLINE_HTML) {
                $inlineHtml .= $token[1];
            }
        }
        expect_navigation((bool) preg_match('/<!DOCTYPE\s+html|<html[\s>]/i', $inlineHtml), true);
    }
}

foreach (get_included_files() as $included) {
    if (strpos($included, DIRECTORY_SEPARATOR . 'dbconnection' . DIRECTORY_SEPARATOR) !== false ||
        strpos($included, DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR) !== false) {
        throw new LogicException('Navigation resolution must not open a database connection.');
    }
}
echo 'Offline navigation checks passed: ' . $checks . ".\n";
