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

    $dept = $mainConn->prepare('SELECT employee_id, department_id FROM employees WHERE user_id = ? LIMIT 1');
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
const HR_DISPLAY_ROLE_ORDER = ['Super Admin', 'Admin', 'HR3 Admin', 'Payroll Officer', 'Finance Manager', 'Accountant', 'Finance', 'Administrative Officer',
    'Procurement Officer', 'Inventory Officer', 'Front Desk Officer', 'Housekeeping Supervisor', 'Restaurant Supervisor', 'Banquet Coordinator', 'Fleet Dispatcher',
    'Recruiter', 'Training Officer', 'Manager', 'Restaurant Server', 'Kitchen Staff', 'Room Attendant', 'Driver', 'Interviewer'];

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

/**
 * Old HR3 code compares one role string with 'Admin', 'Manager' or 'Employee'.
 * These helpers decide that string per module from the user's permissions (keys),
 * not from role names, so every role (Super Admin, HR3 Admin, custom roles) gets
 * the view its permissions allow:
 *
 *   permission scope "all"         -> 'Admin'    (all departments, approve/edit buttons)
 *   permission scope "department"  -> 'Manager'  (own department, approve/edit buttons)
 *   own or none                    -> 'Employee' (own records)
 *
 * The four old roles keep exactly their old behavior, because their permissions
 * were seeded to match it.
 */
const HR3_MODULE_PERMISSION = [
    'leave' => 'leave.approve',
    'shift' => 'schedule.manage',
    'claims' => 'claims.approve',
    'timesheet' => 'timesheet.approve',
    'attendance' => 'attendance.view',
    'employee' => 'employee.view',
];

/** All modules the old HR3 pages belong to ('hr3' = shared menus, help, dashboards). */
const HR3_MODULES = ['leave', 'shift', 'claims', 'timesheet', 'attendance', 'employee', 'user', 'settings', 'hr3'];

function hr3_module_role(string $module, array $permissions, ?string $departmentId): string
{
    $scope = static function (string $permission) use ($permissions, $departmentId): ?string {
        $value = $permissions[$permission] ?? null;
        // Department scope needs a known department; otherwise only own records.
        return $value === 'department' && ($departmentId === null || $departmentId === '') ? 'own' : $value;
    };
    $byScope = static fn(?string $value): string => $value === 'all' ? 'Admin' : ($value === 'department' ? 'Manager' : 'Employee');
    if (isset(HR3_MODULE_PERMISSION[$module])) {
        return $byScope($scope(HR3_MODULE_PERMISSION[$module]));
    }
    // Shared HR3 menus: HR admin = approves leave and manages schedules for all departments.
    $leave = $scope('leave.approve');
    $schedule = $scope('schedule.manage');
    $general = $leave === 'all' && $schedule === 'all' ? 'Admin'
        : (in_array($leave, ['department', 'all'], true) || in_array($schedule, ['department', 'all'], true) ? 'Manager' : 'Employee');
    if ($module === 'user' || $module === 'settings') {
        // User accounts and system settings: 'Admin' = manages user accounts; 'Manager' = a
        // department approver (like the old Manager role). All-department HR roles without
        // user.manage (e.g. HR3 Admin) get no access here, as before.
        return $scope('user.manage') === 'all' ? 'Admin' : ($general === 'Manager' ? 'Manager' : 'Employee');
    }
    return $general;
}

function hr3_module_roles(array $permissions, ?string $departmentId): array
{
    $roles = [];
    foreach (HR3_MODULES as $module) {
        $roles[$module] = hr3_module_role($module, $permissions, $departmentId);
    }
    return $roles;
}

/** The old-page role for one module in this session (falls back to the role name without RBAC). */
function hr3_role(string $module): string
{
    if (!empty($_SESSION['rbac_loaded']) && isset($_SESSION['hr3_roles'][$module])) {
        return (string) $_SESSION['hr3_roles'][$module];
    }
    return (string) ($_SESSION['roles'] ?? 'Employee');
}

/** Same, for endpoints that do not use the web session (mobile app APIs). */
function hr3_role_for_user(mysqli $mainConn, string $userId, string $module): string
{
    try {
        $access = hr_load_access($mainConn, $userId);
    } catch (Throwable $error) {
        error_log('RBAC load for API failed: ' . get_class($error));
        return 'Employee';
    }
    return hr3_module_role($module, $access['permissions'], $access['department_id']);
}

/** Effective permissions for an API user (no session), e.g. to check claims.pay. */
function hr3_permissions_for_user(mysqli $mainConn, string $userId): array
{
    try {
        return hr_load_access($mainConn, $userId)['permissions'];
    } catch (Throwable $error) {
        return [];
    }
}

/** Which module an old HR3 page belongs to, by its path under public/ (null = not an old HR3 page). */
function hr3_page_module(string $relativePath): ?string
{
    $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
    if (preg_match('~^timesheet/dashboard2?\.php$~', $relativePath)) {
        return 'attendance'; // the main dashboard shows attendance for the team
    }
    $folder = strpos($relativePath, '/') === false ? '' : substr($relativePath, 0, strpos($relativePath, '/'));
    $map = ['leave' => 'leave', 'shift' => 'shift', 'claims' => 'claims', 'timesheet' => 'timesheet',
        'timeAndattendance' => 'attendance', 'timeCheck' => 'attendance', 'employee' => 'employee',
        'user' => 'user', 'settings' => 'settings', 'include' => 'hr3'];
    return $map[$folder] ?? null;
}

function hr_refresh_session_access(mysqli $mainConn): void
{
    if (empty($_SESSION['user_id'])) {
        return;
    }
    $access = hr_load_access($mainConn, (string) $_SESSION['user_id']);
    // Backup approver (approval_delegations): while the approver is away, their approval permissions are added.
    [$access['permissions'], $_SESSION['covering']] = hr_merge_delegated_approvals($mainConn, (string) $_SESSION['user_id'], $access['permissions'], $access['department_id']);
    $_SESSION['rbac_loaded']   = true; // RBAC tables exist and this session's access is loaded
    $_SESSION['role_list']     = $access['roles'];
    $_SESSION['permissions']   = $access['permissions'];
    $_SESSION['department_id'] = $access['department_id'];
    $_SESSION['hr3_roles']     = hr3_module_roles($access['permissions'], $access['department_id']);
    if (empty($_SESSION['employee_id']) && $access['employee_id']) {
        $_SESSION['employee_id'] = $access['employee_id'];
    }
    if ($access['roles']) {
        // Old pages compare this string with 'Admin', 'Manager', 'Finance' or 'Employee'.
        $_SESSION['roles'] = hr_primary_role($access['roles']);
    }
}

/**
 * Permissions that decide something waiting in the "My approvals" inbox (app/Support/approvals.php).
 * Only these pass to a backup approver.
 */
const HR_APPROVAL_PERMISSIONS = [
    'leave.approve', 'overtime.approve', 'ob.approve', 'claims.approve', 'timesheet.approve', 'schedule.manage', 'attendance.correction.approve',
    'recruitment.requisition.approve', 'recruitment.offer.approve', 'probation.review.approve', 'performance.review', 'performance.manage',
    'ess.request.approve', 'document.manage', 'compensation.approve', 'benefits.manage', 'separation.approve', 'diagnostic.approve',
    'loan.approve', 'payroll.approve', 'facility.manage', 'purchase.approve', 'budget.check', 'purchase.po.approve', 'inventory.manage',
    'disbursement.approve', 'disbursement.release', 'ledger.approve', 'reservation.manage', 'table.manage', 'trip.dispatch',
];

/**
 * A backup approver covers for each approver who named them (approval_delegations) while that approver is on
 * approved leave today, or between the delegation's own dates. The backup then holds the approver's approval
 * permissions with the approver's scope: company-wide ones always; department ones only when the backup works in
 * the same department (department scope means "my department", so it would otherwise cover the wrong one).
 * Returns [merged permissions, [[name, until], ...] of the approvers being covered].
 */
function hr_merge_delegated_approvals(mysqli $db, string $userId, array $permissions, ?string $departmentId): array
{
    try {
        $stmt = $db->prepare(
            "SELECT d.approver_user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.department_id,
                    COALESCE((SELECT MAX(lr.end_date) FROM leave_requests lr WHERE lr.employee_id = e.employee_id AND lr.status = 'Approved'
                               AND CURDATE() BETWEEN lr.start_date AND lr.end_date),
                             IF(d.starts_on IS NOT NULL AND CURDATE() BETWEEN d.starts_on AND COALESCE(d.ends_on, d.starts_on), COALESCE(d.ends_on, d.starts_on), NULL)) AS until
               FROM approval_delegations d
               JOIN users u ON u.user_id = d.approver_user_id AND u.is_active = 1
               JOIN employees e ON e.user_id = d.approver_user_id
              WHERE d.backup_user_id = ?"
        );
        $stmt->bind_param('s', $userId);
        $stmt->execute();
        $approvers = array_filter($stmt->get_result()->fetch_all(MYSQLI_ASSOC), static fn (array $row): bool => $row['until'] !== null);
        $stmt->close();
    } catch (Throwable $error) {
        return [$permissions, []]; // table not installed yet (20261213_approvals_inbox.sql)
    }
    $covering = [];
    foreach ($approvers as $approver) {
        $granted = hr_load_access($db, (string) $approver['approver_user_id'])['permissions'];
        foreach (array_intersect_key($granted, array_flip(HR_APPROVAL_PERMISSIONS)) as $permission => $scope) {
            if ($scope === 'department' && (string) $approver['department_id'] !== (string) $departmentId) {
                continue;
            }
            $current = $permissions[$permission] ?? null;
            if ($scope !== 'own' && ($current === null || HR_SCOPE_RANK[$scope] > HR_SCOPE_RANK[$current])) {
                $permissions[$permission] = $scope;
            }
        }
        $covering[] = [(string) $approver['name'], (string) $approver['until']];
    }
    return [$permissions, $covering];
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
