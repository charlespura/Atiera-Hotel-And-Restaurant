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
    return 'Employee';
}

/**
 * How far this user reaches with one permission: 'all', 'department' or 'own' (also when not granted).
 * Pages that show one list three ways (everyone / my department / only me) branch on this, naming the
 * permission that decides it, e.g. hr_view_scope('leave.approve') === 'department'.
 * Department scope without a known department falls back to 'own', like hr_can() denies it.
 * Role names are never checked: access comes from permissions only (RBAC → Matrix).
 */
function hr_view_scope(string $permission): string
{
    $scope = hr_scope($permission);
    if ($scope === 'department' && (string) ($_SESSION['department_id'] ?? '') === '') {
        return 'own';
    }
    return $scope ?? 'own';
}

/**
 * User accounts and settings menus: 'all' = manages user accounts company-wide (user.manage),
 * 'department' = a department approver (hr_hr3_scope() 'department'), else 'own'. A company-wide HR role without
 * user.manage (HR3 Admin) gets 'own' here: it runs HR, not the system's accounts and settings.
 */
function hr_admin_menu_scope(): string
{
    if (hr_scope_at_least('user.manage', 'all')) {
        return 'all';
    }
    return hr_hr3_scope() === 'department' ? 'department' : 'own';
}

/**
 * Shared HR3 menus, help and search: 'all' = approves leave AND manages schedules company-wide (HR admin),
 * 'department' = either one for at least a department, else 'own'.
 */
function hr_hr3_scope(): string
{
    $leave = hr_view_scope('leave.approve');
    $schedule = hr_view_scope('schedule.manage');
    if ($leave === 'all' && $schedule === 'all') {
        return 'all';
    }
    return $leave !== 'own' || $schedule !== 'own' ? 'department' : 'own';
}

/** Effective permissions for a user without a web session (cron, CLI), e.g. to check claims.pay. */
function app_permissions_for_user(mysqli $mainConn, string $userId): array
{
    try {
        return hr_load_access($mainConn, $userId)['permissions'];
    } catch (Throwable $error) {
        return [];
    }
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
    $_SESSION['role_list']     = $access['roles']; // names for display only (header, audit); never for access
    $_SESSION['permissions']   = $access['permissions'];
    $_SESSION['department_id'] = $access['department_id'];
    if (empty($_SESSION['employee_id']) && $access['employee_id']) {
        $_SESSION['employee_id'] = $access['employee_id'];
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
    $home = function_exists('app_url') ? app_url('/timesheet/dashboard.php') : '/';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Access denied</title>'
        . '<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f5f7fb;color:#18202f}'
        . '@media (prefers-color-scheme:dark){body{background:#0f1520;color:#e7ecf3}}main{max-width:420px;padding:24px;text-align:center}'
        . 'a{color:#3b6fd4}</style></head><body><main><h1>403 · Access denied</h1><p>'
        . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><p><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8')
        . '">Back to dashboard</a></p></main></body></html>';
    exit;
}
