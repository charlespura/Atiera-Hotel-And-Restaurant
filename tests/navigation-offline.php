<?php

require __DIR__ . '/../app/Support/navigation.php';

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
expect_navigation(app_navigation_base_path(['DOCUMENT_ROOT' => $root], $root), '');
expect_navigation(app_navigation_base_path(['DOCUMENT_ROOT' => dirname($root)], $root), '/' . basename($root));
expect_navigation(app_navigation_base_path([
    'SCRIPT_NAME' => '/hr/user/profile.php', 'SCRIPT_FILENAME' => $root . '/public/user/profile.php',
], $root), '/hr');

foreach (['', '/AtieraHotelAndRestaurant', '/hr/project'] as $base) {
    $default = $base . '/timesheet/dashboard.php';
    foreach ([null, [], '', '/timesheet/dashboard.php'] as $requested) {
        expect_navigation(app_resolve_legacy_page($requested, $root, $base), $default);
    }
    expect_navigation(app_resolve_legacy_page('/employee/employee.php', $root, $base), $base . '/employee/employee.php');
    expect_navigation(app_resolve_legacy_page('/AtieraHotelAndRestaurant/user/profile.php?embed=1', $root, $base), $base . '/user/profile.php');
    expect_navigation(app_resolve_legacy_page('employee.php?department=HR3#people', $root, $base), $base . '/employee/employee.php?department=HR3#people');
    expect_navigation(app_resolve_legacy_page('/timeCheck/clockinPython?embed=1', $root, $base), $base . '/timeCheck/clockinPython.php');
    expect_navigation(app_resolve_legacy_page('/timeCheck/clockin?embed=1', $root, $base), $base . '/timeCheck/clockinPython.php');
    expect_navigation(app_resolve_legacy_page('/timeCheck/clock.php', $root, $base), $base . '/timeCheck/clockinPython.php');
    expect_navigation(app_resolve_legacy_page('/timeCheck/clockinPython.php', $root, $base), $base . '/timeCheck/clockinPython.php');
    expect_navigation(
        app_resolve_legacy_page('/claims/viewAssignClaim.php?filters[department]=HR3&filters[status][]=pending&filters[status][]=paid&search=A%26B&status=one&status=two&embed=1&%65mbed=0&embed[]=1#claims', $root, $base),
        $base . '/claims/viewAssignClaim.php?filters[department]=HR3&filters[status][]=pending&filters[status][]=paid&search=A%26B&status=one&status=two#claims'
    );
    expect_navigation(app_resolve_legacy_page('/user/profile.php?tab=personal&embedder=yes#contact details', $root, $base), $base . '/user/profile.php?tab=personal&embedder=yes#contact%20details');
    expect_navigation(app_resolve_legacy_page('/user/quick_signin.php?code=123456&embed=1#approve', $root, $base), $base . '/user/quick_signin.php?code=123456#approve');
    expect_navigation(app_resolve_legacy_page('/employee/employee.php?filter=../test', $root, $base), $base . '/employee/employee.php?filter=../test');

    foreach ([
        'https://attacker.example/employee/employee.php', '//attacker.example/employee/employee.php',
        'javascript:alert(1)', 'http:/attacker.example/employee/employee.php',
        '/AtieraHotelAndRestaurant/../employee/employee.php', '/employee/./employee.php', '/employee/../user/profile.php',
        '/employee/%2e%2e/user/profile.php', '/employee/%252e%252e/user/profile.php',
        '/employee%2femployee.php', '/employee\\employee.php', '/employee%5cemployee.php',
        '/employee%255cemployee.php', '/employee/employee.php%00',
        "/employee/employee.php\r\nX-Injected: yes", '/employee/employee.php?x=%0d%0aX-Injected:yes',
        '/employee/employee.php?x=%250aX-Injected:yes', '/employee/employee.php#%0aX-Injected:yes',
        '/employee/missing.php', '/wrong-module/employee.php', '/employee/employee.php/extra',
        '/employee/employee.php.jpg', '/picture/logo2.png', '/.env', '/config/config.php',
        '/dbconnection/mainDb.php', '/api/employeesApi.php', '/employee/syncEmployee.php',
        '/config/database/main.php', '/config/database/employee.php', '/app/Support/navigation.php',
        '/bootstrap/app.php', '/app/Http/Controllers/Auth/LoginController.php',
        '/employee/employeeNewhired.php', '/claims/claimsSummary.php', '/timeAndattendance/employeeAttendanceReport.php',
        '/employee/deleteEmployee.php', '/employee/updateEmployee.php', '/shift/save_schedule.php',
        '/claims/reveal_all_amounts.php', '/user/check_code_status.php', '/settings/cron_email_notifications.php',
        '/resources/views/partials/assets.php', '/include/markAllAsRead.php', '/shift/vendor/autoload.php',
        '/app-shell.php', '/profile.php/ignored',
    ] as $requested) {
        expect_navigation(app_resolve_legacy_page($requested, $root, $base), $default);
    }
}
expect_navigation(app_resolve_legacy_page('/hr/project/employee/employee.php?department=HR3', $root, '/hr/project'), '/hr/project/employee/employee.php?department=HR3');
expect_navigation(app_resolve_legacy_page('/user/profile.php', $root . '/missing-project', '/AtieraHotelAndRestaurant'), '/AtieraHotelAndRestaurant/timesheet/dashboard.php');
expect_navigation(app_resolve_legacy_page('/user/profile.php', $root, '//attacker.example'), '/user/profile.php');

// A report's HTML string or an API response does not make it a page document.
// Inspect PHP tokens, without executing modules or opening their connections.
foreach (app_navigation_pages() as $module => $pages) {
    foreach ($pages as $page) {
        // A page that only keeps the URL (public/payroll/*.php) draws its document through its controller's view.
        $source = file_get_contents($root . '/public/' . $module . '/' . $page . '.php');
        if (preg_match("~'(/app/Http/Controllers/[\\w/]+\\.php)'~", $source, $controller)
            && preg_match("~'(/resources/views/[\\w/-]+\\.php)'~", (string) file_get_contents($root . $controller[1]), $view)) {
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
