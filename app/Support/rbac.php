<?php
/**
 * Role-based access control: user → roles → permissions, each with a scope.
 *
 *   own        records that belong to me or are assigned to me
 *   department records in my department (denied when my department is unknown)
 *   all        every record
 *
 * A user's effective scope for a permission is the widest one across all of their roles.
 * Loaded on every protected request by bootstrap/app.php (one small query), so role
 * changes apply on the next click without signing out.
 */

const HR_SCOPE_RANK = ['own' => 1, 'department' => 2, 'all' => 3];

/** Roles that the existing HR3 pages compare against $_SESSION['roles'], highest first. */
const HR_LEGACY_ROLES = ['Admin', 'Manager', 'Finance', 'Employee'];

/** Effective access for one user: role names, widest scope per permission, department. */
function hr_load_access(mysqli $mainConn, string $userId): array
{
    $stmt = $mainConn->prepare(
        'SELECT r.name AS role_name, p.name AS permission, rp.scope
           FROM user_roles ur
           JOIN roles r ON r.role_id = ur.role_id
           LEFT JOIN role_permissions rp ON rp.role_id = ur.role_id
           LEFT JOIN permissions p ON p.permission_id = rp.permission_id
          WHERE ur.user_id = ?'
    );
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    $roles = [];
    $permissions = [];
    while ($row = $result->fetch_assoc()) {
        $roles[$row['role_name']] = true;
        if ($row['permission'] === null || !isset(HR_SCOPE_RANK[$row['scope']])) {
            continue;
        }
        $current = $permissions[$row['permission']] ?? null;
        if ($current === null || HR_SCOPE_RANK[$row['scope']] > HR_SCOPE_RANK[$current]) {
            $permissions[$row['permission']] = $row['scope'];
        }
    }
    $stmt->close();

    $employeeDb = hr_rbac_employee_db_name();
    $dept = $mainConn->prepare("SELECT employee_id, department_id FROM `$employeeDb`.employees WHERE user_id = ? LIMIT 1");
    $dept->bind_param('s', $userId);
    $dept->execute();
    $employee = $dept->get_result()->fetch_assoc() ?: [];
    $dept->close();

    return [
        'roles' => array_keys($roles),
        'permissions' => $permissions,
        'employee_id' => $employee['employee_id'] ?? null,
        'department_id' => $employee['department_id'] ?? null,
    ];
}

function hr_rbac_employee_db_name(): string
{
    static $name = null;
    if ($name === null) {
        $hr3DbConfigOnly = true;
        $config = require HR3_ROOT . '/config/database/employee.php';
        $name = preg_replace('/[^A-Za-z0-9_]/', '', $config['db'] ?? 'hr3_employeedbhr3');
    }
    return $name;
}

/** The single role string old HR3 pages read. Deterministic even with several roles. */
function hr_primary_role(array $roles): string
{
    foreach (HR_LEGACY_ROLES as $legacy) {
        if (in_array($legacy, $roles, true)) {
            return $legacy;
        }
    }
    return 'Employee';
}

/** Most specific role first; "Employee" only when the user has nothing else. */
const HR_DISPLAY_ROLE_ORDER = ['Super Admin', 'Admin', 'HR3 Admin', 'Payroll Officer', 'Finance', 'Administrative Officer', 'Recruiter', 'Training Officer', 'Manager', 'Interviewer'];

/** The role name to show in the header and sidebar (users can hold several roles). */
function hr_display_role(?array $roles = null): string
{
    $roles = $roles ?? ($_SESSION['role_list'] ?? []);
    foreach (HR_DISPLAY_ROLE_ORDER as $role) {
        if (in_array($role, $roles, true)) {
            return $role;
        }
    }
    foreach ($roles as $role) {
        if ($role !== 'Employee') {
            return $role; // a custom role created on the Roles page
        }
    }
    return $roles ? 'Employee' : (string) ($_SESSION['roles'] ?? 'Employee');
}

function hr_refresh_session_access(mysqli $mainConn): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }
    $access = hr_load_access($mainConn, (string) $_SESSION['user_id']);
    $_SESSION['rbac_loaded']   = true; // RBAC tables exist and this session's access is loaded
    $_SESSION['role_list']     = $access['roles'];
    $_SESSION['permissions']   = $access['permissions'];
    $_SESSION['department_id'] = $access['department_id'];
    if (empty($_SESSION['employee_id']) && $access['employee_id']) {
        $_SESSION['employee_id'] = $access['employee_id'];
    }
    if ($access['roles']) {
        // Old pages compare this string with 'Admin', 'Manager', 'Finance' or 'Employee'.
        $_SESSION['roles'] = hr_primary_role($access['roles']);
    }
}

/** null = no access, otherwise 'own' | 'department' | 'all'. */
function hr_scope(string $permission): ?string
{
    return $_SESSION['permissions'][$permission] ?? null;
}

function hr_scope_at_least(string $permission, string $minimum): bool
{
    $scope = hr_scope($permission);
    return $scope !== null && HR_SCOPE_RANK[$scope] >= HR_SCOPE_RANK[$minimum];
}

function hr_has_role(string ...$roles): bool
{
    return (bool) array_intersect($roles, $_SESSION['role_list'] ?? []);
}

/**
 * Without $target: may this user use the feature at all? (menus, page entry)
 * With $target: may this user act on THIS record? Always pass it for record actions.
 * $target keys: employee_id, department_id, optional assigned_employee_ids (array).
 */
function hr_can(string $permission, ?array $target = null): bool
{
    $scope = hr_scope($permission);
    if ($scope === null) {
        return false;
    }
    if ($target === null || $scope === 'all') {
        return true;
    }
    if ($scope === 'department') {
        $mine = $_SESSION['department_id'] ?? null;
        if ($mine !== null && $mine !== '' && ($target['department_id'] ?? null) === $mine) {
            return true;
        }
        // Department scope still includes the user's own records.
    }
    $me = $_SESSION['employee_id'] ?? null;
    return $me !== null && $me !== '' && (
        ($target['employee_id'] ?? null) === $me ||
        in_array($me, $target['assigned_employee_ids'] ?? [], true)
    );
}

function hr_can_any(string ...$permissions): bool
{
    foreach ($permissions as $permission) {
        if (hr_can($permission)) {
            return true;
        }
    }
    return false;
}

/** Stop with HTTP 403 unless the user may use $permission (on $target, when given). */
function hr_require(string $permission, ?array $target = null): void
{
    if (!hr_can($permission, $target)) {
        hr_forbidden();
    }
}

function hr_require_any(string ...$permissions): void
{
    if (!hr_can_any(...$permissions)) {
        hr_forbidden();
    }
}

function hr_forbidden(string $message = 'You do not have permission to open this page or do this action.'): void
{
    http_response_code(403);
    $home = function_exists('hr3_url') ? hr3_url('/timesheet/dashboard.php') : '/';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Access denied</title>'
        . '<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f5f7fb;color:#18202f}'
        . '@media (prefers-color-scheme:dark){body{background:#0f1520;color:#e7ecf3}}main{max-width:420px;padding:24px;text-align:center}'
        . 'a{color:#3b6fd4}</style></head><body><main><h1>403 · Access denied</h1><p>'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><p><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8')
        . '">Back to dashboard</a></p></main></body></html>';
    exit;
}
