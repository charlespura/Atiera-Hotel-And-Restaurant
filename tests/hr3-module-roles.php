<?php
/**
 * Old HR3 pages get their 'Admin' / 'Manager' / 'Employee' string from RBAC permissions
 * per module (hr3_module_role() in app/Support/rbac.php).
 *
 * Without a database: fixed permission sets. With HR3_RBAC_DB_TEST=1: the real roles
 * seeded in the local main database (read only).
 */
define('HR3_ROOT', dirname(__DIR__));
require HR3_ROOT . '/app/Support/rbac.php';

$checks = 0;
$check = static function (bool $pass, string $message) use (&$checks): void { $checks++; if (!$pass) throw new LogicException($message); };

// Scope rules.
$check(hr3_module_role('leave', ['leave.approve' => 'all'], 'd') === 'Admin', 'all scope = Admin');
$check(hr3_module_role('leave', ['leave.approve' => 'department'], 'd') === 'Manager', 'department scope = Manager');
$check(hr3_module_role('leave', ['leave.approve' => 'department'], null) === 'Employee', 'department scope without a department = own records');
$check(hr3_module_role('leave', ['leave.view' => 'all'], 'd') === 'Employee', 'viewing never grants approve buttons');
$check(hr3_module_role('claims', ['leave.approve' => 'all', 'schedule.manage' => 'all'], 'd') === 'Employee', 'other modules\' keys do not open claims');
$check(hr3_module_role('user', ['leave.approve' => 'all', 'schedule.manage' => 'all'], 'd') === 'Employee', 'all-department HR roles without user.manage get no user/settings access');
$check(hr3_module_role('user', ['leave.approve' => 'department'], 'd') === 'Manager', 'department managers keep user/settings Manager');
$check(hr3_module_role('settings', ['user.manage' => 'all'], 'd') === 'Admin', 'user.manage = settings Admin');
$check(hr3_module_role('hr3', [], 'd') === 'Employee', 'no permissions = Employee');

// Page module by path.
foreach (['leave/leave.php' => 'leave', 'shift/viewShift.php' => 'shift', 'claims/claims.php' => 'claims', 'timesheet/timesheet.php' => 'timesheet',
    'timesheet/dashboard.php' => 'attendance', 'timeAndattendance/time.php' => 'attendance', 'employee/employee.php' => 'employee',
    'user/createUser.php' => 'user', 'settings/email_dashboard.php' => 'settings', 'include/systemHelp.php' => 'hr3',
    'recruitment/postings.php' => null, 'index.php' => null] as $path => $module) {
    $check(hr3_page_module($path) === $module, 'page module ' . $path);
}

// Session lookup and fallback without RBAC.
$_SESSION = ['rbac_loaded' => true, 'hr3_roles' => ['claims' => 'Manager'], 'roles' => 'Employee'];
$check(hr3_role('claims') === 'Manager', 'session role per module');
$_SESSION = ['roles' => 'Admin'];
$check(hr3_role('claims') === 'Admin', 'without RBAC the old role name is used');

if (getenv('HR3_RBAC_DB_TEST') === '1') {
    $_SERVER['SERVER_NAME'] = $_SERVER['HTTP_HOST'] = 'localhost';
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    ob_start();
    require HR3_ROOT . '/config/database/main.php';
    ob_end_clean();
    $main = $conn;
    $expected = [
        // The four old roles keep their old meaning in every module.
        'Admin' => array_fill_keys(HR3_MODULES, 'Admin'),
        'Manager' => array_fill_keys(HR3_MODULES, 'Manager'),
        'Employee' => array_fill_keys(HR3_MODULES, 'Employee'),
        // New roles get exactly what their keys allow.
        'Super Admin' => array_fill_keys(HR3_MODULES, 'Admin'),
        'HR3 Admin' => ['leave' => 'Admin', 'shift' => 'Admin', 'claims' => 'Employee', 'timesheet' => 'Admin', 'attendance' => 'Admin',
            'employee' => 'Admin', 'user' => 'Employee', 'settings' => 'Employee', 'hr3' => 'Admin'],
        'Finance' => array_merge(array_fill_keys(HR3_MODULES, 'Employee'), ['claims' => 'Admin']),
        'Payroll Officer' => array_merge(array_fill_keys(HR3_MODULES, 'Employee'), ['attendance' => 'Admin', 'employee' => 'Admin']),
        'Recruiter' => array_fill_keys(HR3_MODULES, 'Employee'),
    ];
    foreach ($expected as $roleName => $modules) {
        $stmt = $main->prepare('SELECT p.name, rp.scope FROM role_permissions rp JOIN roles r ON r.role_id = rp.role_id JOIN permissions p ON p.permission_id = rp.permission_id WHERE r.name = ?');
        $stmt->bind_param('s', $roleName);
        $stmt->execute();
        $permissions = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'scope', 'name');
        $stmt->close();
        $actual = hr3_module_roles($permissions, 'dept-1');
        foreach ($modules as $module => $role) {
            $check($actual[$module] === $role, "$roleName in $module should be $role, got {$actual[$module]}");
        }
    }
    $main->close();
}

echo $checks . " HR3 module role checks passed.\n";
