<?php

/**
 * Pages decide access from permissions only (app/Support/system/rbac.php): hr_view_scope(), hr_admin_menu_scope(),
 * hr_hr3_scope() and the page rules (app/Support/system/page-access.php). No role name or 'Admin' / 'Manager' word.
 *
 * Without a database: fixed permission sets. With HR3_RBAC_DB_TEST=1: the real roles seeded in the local database
 * (read only) must reach exactly what the old per-module role word gave them, so removing it changed nobody's access.
 */
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/app/Support/system/rbac.php';
require APP_ROOT . '/app/Support/system/page-access.php';

$checks = 0;
$check = static function (bool $pass, string $message) use (&$checks): void {
    $checks++;
    if (!$pass) {
        throw new LogicException($message);
    }
};
$as = static function (array $permissions, ?string $department = 'd'): void {
    $_SESSION = ['rbac_loaded' => true, 'permissions' => $permissions, 'department_id' => $department];
};

// Scope of one permission.
$as(['leave.approve' => 'all']);
$check(hr_view_scope('leave.approve') === 'all', 'all scope');
$as(['leave.approve' => 'department']);
$check(hr_view_scope('leave.approve') === 'department', 'department scope');
$as(['leave.approve' => 'department'], null);
$check(hr_view_scope('leave.approve') === 'own', 'department scope without a department = own records');
$as(['leave.view' => 'all']);
$check(hr_view_scope('leave.approve') === 'own', 'viewing never grants approve buttons');
$as([]);
$check(hr_view_scope('claims.approve') === 'own', 'no permissions = own');

// User accounts / settings menus and the shared HR3 menus.
$as(['leave.approve' => 'all', 'schedule.manage' => 'all']);
$check(hr_admin_menu_scope() === 'own', 'company-wide HR without user.manage gets no user/settings menus (as before)');
$check(hr_hr3_scope() === 'all', 'company-wide leave + schedules = HR admin');
$as(['user.manage' => 'all']);
$check(hr_admin_menu_scope() === 'all', 'user.manage = user and settings admin');
$check(hr_hr3_scope() === 'own', 'user.manage alone is not HR');
$as(['schedule.manage' => 'department']);
$check(hr_admin_menu_scope() === 'department' && hr_hr3_scope() === 'department', 'department scheduler');

// Page rules, including "any of".
$as(['leave.approve' => 'department']);
$check(hr_page_rule_allows(['any' => [['user.manage', 'all'], ['leave.approve', 'department']]]), 'any-of rule: one is enough');
$check(hr_page_rule_allows(['admin_menu' => true]), 'a department approver opens the admins-and-managers pages');
$as(['leave.approve' => 'all', 'schedule.manage' => 'all']);
$check(!hr_page_rule_allows(['admin_menu' => true]), 'HR3 Admin does not (as before)');
$as(['leave.approve' => 'department']);
$check(!hr_page_rule_allows(['user.manage', 'all']), 'single rule');
$check(hr_url_allowed('/x/public/hr3/leave/leave-type.php') && !hr_url_allowed('/x/public/shared/settings/system-health.php'), 'urls follow the page rules');
$check(hr_url_allowed('/x/public/hr3/timesheet/dashboard.php'), 'a page without a rule is open to signed-in people');

// Role names are gone as an access source.
$_SESSION = ['roles' => 'Admin', 'role_list' => ['Super Admin']];
$check(hr_view_scope('leave.approve') === 'own' && !hr_can('user.manage'), 'a role name without permissions opens nothing');
$check(!function_exists('hr_has_role') && !function_exists('hr3_role') && !function_exists('hr3_module_role'), 'role-name helpers are removed');

if (getenv('HR3_RBAC_DB_TEST') === '1') {
    $_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    ob_start();
    require_once APP_ROOT . '/app/Support/system/db.php';
    $main = hr_db();
    ob_end_clean();
    // What each page area showed before, per seeded role (the old 'Admin' / 'Manager' / 'Employee' word).
    $areas = [
        'leave' => static fn () => hr_view_scope('leave.approve'), 'shift' => static fn () => hr_view_scope('schedule.manage'),
        'claims' => static fn () => hr_view_scope('claims.approve'), 'timesheet' => static fn () => hr_view_scope('timesheet.approve'),
        'attendance' => static fn () => hr_view_scope('attendance.view'), 'employee' => static fn () => hr_view_scope('employee.view'),
        'user' => 'hr_admin_menu_scope', 'settings' => 'hr_admin_menu_scope', 'hr3' => 'hr_hr3_scope',
    ];
    $word = ['Admin' => 'all', 'Manager' => 'department', 'Employee' => 'own'];
    $every = static fn (string $w) => array_fill_keys(array_keys($areas), $w);
    $expected = [
        'Admin' => $every('Admin'), 'Manager' => $every('Manager'), 'Employee' => $every('Employee'), 'Super Admin' => $every('Admin'),
        'HR3 Admin' => ['leave' => 'Admin', 'shift' => 'Admin', 'claims' => 'Employee', 'timesheet' => 'Admin', 'attendance' => 'Admin',
            'employee' => 'Admin', 'user' => 'Employee', 'settings' => 'Employee', 'hr3' => 'Admin'],
        'Finance' => array_merge($every('Employee'), ['claims' => 'Admin']),
        'Payroll Officer' => array_merge($every('Employee'), ['attendance' => 'Admin', 'employee' => 'Admin']),
        'Recruiter' => $every('Employee'),
    ];
    foreach ($expected as $roleName => $modules) {
        $stmt = $main->prepare('SELECT p.name, rp.scope FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id JOIN permissions p ON p.permission_id = rp.permission_id WHERE r.name = ?');
        $stmt->bind_param('s', $roleName);
        $stmt->execute();
        $as(array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'scope', 'name'), 'dept-1');
        $stmt->close();
        foreach ($modules as $area => $old) {
            $now = ($areas[$area])();
            $check($now === $word[$old], "$roleName in $area should be {$word[$old]} (was $old), got $now");
        }
    }
    // The permissions that replaced role-name checks are held by exactly the roles that passed those checks.
    $holders = static function (string $permission) use ($main): array {
        $stmt = $main->prepare('SELECT r.name FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id JOIN permissions p ON p.permission_id = rp.permission_id WHERE p.name = ? ORDER BY r.name');
        $stmt->bind_param('s', $permission);
        $stmt->execute();
        $names = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'name');
        $stmt->close();
        return $names;
    };
    $check($holders('security.2fa.required') === ['Accountant', 'Admin', 'Finance', 'Finance Manager', 'HR3 Admin', 'Payroll Officer', 'Super Admin'], '2FA roles');
    $check($holders('system.settings.manage') === ['Super Admin'], 'session timeout: Super Admin');
    $check($holders('report.password.manage') === ['Admin', 'Super Admin'], 'PDF password: Admin, Super Admin');
    $check($holders('separation.clearance.hr3') === ['HR3 Admin'] && $holders('separation.clearance.payroll') === ['Payroll Officer']
        && $holders('separation.clearance.finance') === ['Finance'], 'separation desks');
    $check(array_diff(['Admin', 'Super Admin'], $holders('audit.view')) === [], 'audit trail: Admin and Super Admin keep it');
    $main->close();
}

echo $checks . " permission scope checks passed.\n";
