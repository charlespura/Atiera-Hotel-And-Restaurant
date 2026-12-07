<?php

/**
 * Sign-in accounts for employees (/shared/user/create-user.php, /shared/user/user-profile.php, Add employee).
 *
 * Flow: pick an employee without an account → roles (suggested from their department and position) →
 * sign-in (invite link by email, or a one-time password when there is no email) → create.
 *  - Invite: a password_resets link valid UA_INVITE_HOURS; the person sets their own password on
 *    shared/user/reset-password.php, which also marks the email as verified.
 *  - One-time password: shown once to the creator; it expires after UA_OTP_HOURS and must be changed
 *    at first sign-in (users.must_change_password, enforced in bootstrap/app.php).
 * Who may create accounts: user.invite. 'all' (Admin, Super Admin) for every department;
 * 'department' (Manager) only for their own department and only roles in ua_open_roles().
 */

require_once APP_ROOT . '/app/Support/system/hr.php';

const UA_INVITE_HOURS = 48;
const UA_OTP_HOURS = 72;

/** Roles only a Super Admin gives. */
const UA_SUPER_ONLY_ROLES = ['Super Admin', 'Admin'];

/** Department code (departments.code) → the system area its people work in. */
function ua_department_area(string $code): string
{
    $code = strtoupper(trim($code));
    $map = [
        'HR1' => 'HR1', 'HR2' => 'HR2', 'HR3' => 'HR3', 'HR4' => 'HR4', 'HR' => 'HR',
        'FIN' => 'FIN', 'FINA' => 'FIN',
        'CORE' => 'CORE2', 'FNB' => 'CORE2', 'KIT' => 'CORE2',
        'FRO' => 'CORE1', 'HSK' => 'CORE1',
        'LOG' => 'LOG', 'LOGI' => 'LOG1', 'LOGI1' => 'LOG2',
        'ADM' => 'ADM', 'EXE' => 'EXE',
    ];
    return $map[$code] ?? $code;
}

/**
 * Suggested role names for a department and position, best match first. "Employee" (own profile and
 * requests) is always included. Words in the position title pick the closest role within the area.
 */
function ua_suggested_roles(string $departmentCode, string $positionTitle): array
{
    $area = ua_department_area($departmentCode);
    $title = strtolower($positionTitle);
    $byArea = [
        'HR1' => ['Recruiter', 'Interviewer'],
        'HR2' => ['Training Officer'],
        'HR3' => ['HR3 Admin'],
        'HR4' => ['Payroll Officer'],
        'HR' => ['Recruiter', 'HR3 Admin', 'Payroll Officer', 'Training Officer'],
        'FIN' => ['Accountant', 'Finance', 'Finance Manager'],
        'CORE2' => ['Restaurant Server', 'Kitchen Staff', 'Restaurant Supervisor', 'Banquet Coordinator'],
        'CORE1' => ['Front Desk Officer', 'Room Attendant', 'Housekeeping Supervisor'],
        'LOG1' => ['Inventory Officer', 'Procurement Officer'],
        'LOG2' => ['Driver', 'Fleet Dispatcher'],
        'LOG' => ['Procurement Officer', 'Inventory Officer', 'Fleet Dispatcher', 'Driver'],
        'ADM' => ['Administrative Officer'],
        'EXE' => ['General Manager'],
    ];
    // Position words → role, checked in order; the first hit goes to the top.
    $byTitle = [
        'general manager' => 'General Manager',
        'payroll' => 'Payroll Officer',
        'assistant' => 'Finance', 'accountant' => 'Accountant', 'budget' => 'Accountant', 'financ' => 'Finance Manager',
        'chef' => 'Kitchen Staff', 'cook' => 'Kitchen Staff', 'kitchen' => 'Kitchen Staff', 'kot' => 'Kitchen Staff', 'steward' => 'Kitchen Staff',
        'server' => 'Restaurant Server', 'hostess' => 'Restaurant Server', 'cashier' => 'Restaurant Server', 'reservation' => 'Restaurant Server',
        'restaurant manager' => 'Restaurant Supervisor', 'restaurant supervisor' => 'Restaurant Supervisor',
        'event' => 'Banquet Coordinator', 'banquet' => 'Banquet Coordinator',
        'front desk' => 'Front Desk Officer', 'room attendant' => 'Room Attendant', 'housekeeping' => 'Housekeeping Supervisor',
        'driver' => 'Driver', 'dispatch' => 'Fleet Dispatcher', 'fleet' => 'Fleet Dispatcher',
        'procurement' => 'Procurement Officer', 'warehouse' => 'Inventory Officer', 'storekeeper' => 'Inventory Officer', 'asset' => 'Inventory Officer',
        'trainer' => 'Training Officer', 'training' => 'Training Officer',
        'recruit' => 'Recruiter', 'administrative' => 'Administrative Officer', 'record' => 'Administrative Officer',
    ];
    $suggested = [];
    foreach ($byTitle as $word => $role) {
        if (str_contains($title, $word) && in_array($role, $byArea[$area] ?? [$role], true)) {
            $suggested[] = $role;
            break;
        }
    }
    if (preg_match('/\b(manager|supervisor|head)\b/', $title)) {
        $suggested[] = 'Manager'; // approves for their department
    }
    foreach ($byArea[$area] ?? [] as $role) {
        $suggested[] = $role;
    }
    $suggested[] = 'Employee';
    return array_values(array_unique($suggested));
}

/** The creator's reach: 'all', 'department' (own department only) or null (cannot create accounts). */
function ua_creator_scope(): ?string
{
    if (hr_scope_at_least('user.invite', 'all') || hr_scope_at_least('user.manage', 'all')) {
        return 'all';
    }
    return hr_scope_at_least('user.invite', 'department') ? 'department' : null;
}

function ua_is_super_admin(): bool
{
    return in_array('Super Admin', (array) ($_SESSION['role_list'] ?? []), true);
}

/**
 * Why this person may not do $action ('edit', 'invite', 'otp', 'disable', 'enable', 'delete') to the account
 * $targetId, or null when they may. Pure, so tests run it without a database; ua_manage_block_reason() feeds it.
 *  - Nobody deletes, resets or turns off their own account here (an admin could lock everyone out by mistake).
 *  - Only a Super Admin acts on an account that holds Admin or Super Admin: the same rule as giving those roles
 *    (UA_SUPER_ONLY_ROLES, /shared/rbac/assignments.php), so an Admin cannot lock out, reset or delete the people above them.
 */
function ua_account_block_reason(string $action, string $targetId, array $targetRoleNames, string $myId, bool $iAmSuperAdmin): ?string
{
    $self = $targetId !== '' && $targetId === $myId;
    if ($self) {
        if ($action === 'delete') {
            return 'You cannot delete your own account.';
        }
        // Editing your own name, phone or photo is fine; a new password goes through Change password.
        return $action === 'edit' ? null : 'Use Change password or Sign-in & security for your own account.';
    }
    if (!$iAmSuperAdmin && array_intersect($targetRoleNames, UA_SUPER_ONLY_ROLES)) {
        return 'Only a Super Admin can change an Admin or Super Admin account.';
    }
    return null;
}

/** Role names of one account. */
function ua_user_role_names(string $userId): array
{
    return array_column(hr_all('SELECT r.name FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ?', [$userId]), 'name');
}

/** ua_account_block_reason() for the signed-in person. */
function ua_manage_block_reason(string $action, string $targetId): ?string
{
    return ua_account_block_reason($action, $targetId, ua_user_role_names($targetId), (string) ($_SESSION['user_id'] ?? ''), ua_is_super_admin());
}

/** Roles that control accounts, settings or money: those with security.2fa.required, plus a few named ones. */
function ua_sensitive_role_names(): array
{
    static $names = null;
    if ($names === null) {
        $names = array_column(hr_all("SELECT DISTINCT r.name FROM roles r JOIN role_permissions rp ON rp.role_id = r.role_id
                                       JOIN permissions p ON p.permission_id = rp.permission_id
                                      WHERE p.name IN ('security.2fa.required', 'user.manage', 'rbac.manage', 'system.settings.manage', 'role.assign')"), 'name');
        $names = array_values(array_unique(array_merge($names, UA_SUPER_ONLY_ROLES, ['General Manager', 'Manager'])));
    }
    return $names;
}

/** Roles that need an authenticator app (security.2fa.required). */
function ua_two_factor_role_names(): array
{
    static $names = null;
    return $names ??= array_column(hr_all("SELECT DISTINCT r.name FROM roles r JOIN role_permissions rp ON rp.role_id = r.role_id
                                            JOIN permissions p ON p.permission_id = rp.permission_id WHERE p.name = 'security.2fa.required'"), 'name');
}

/** Why the signed-in person may not give this role, or null when they may. */
function ua_role_block_reason(string $roleName): ?string
{
    if (in_array($roleName, UA_SUPER_ONLY_ROLES, true) && !ua_is_super_admin()) {
        return 'Only a Super Admin can give this role.';
    }
    if (ua_creator_scope() !== 'all' && in_array($roleName, ua_sensitive_role_names(), true)) {
        return 'Ask an administrator: this role controls accounts, settings or money.';
    }
    return null;
}

/** Every role with its description and the rules that apply to it. */
function ua_roles(): array
{
    $twoFactor = ua_two_factor_role_names();
    $roles = [];
    foreach (hr_all('SELECT role_id, name, description FROM roles ORDER BY name') as $role) {
        $role['needs_2fa'] = in_array($role['name'], $twoFactor, true);
        $role['blocked'] = ua_role_block_reason($role['name']);
        $roles[$role['role_id']] = $role;
    }
    return $roles;
}

/** Employees without an account that this person may create one for, with department and position. */
function ua_employees_without_account(): array
{
    $scope = ua_creator_scope();
    if ($scope === null) {
        return [];
    }
    $where = "e.user_id IS NULL AND COALESCE(e.status, 1) <> 4";
    $params = [];
    if ($scope === 'department') {
        $where .= ' AND e.department_id = ?';
        $params[] = (string) ($_SESSION['department_id'] ?? '');
    }
    return hr_all("SELECT e.employee_id, e.employee_code, e.first_name, e.last_name, e.personal_email, e.department_id,
                          COALESCE(d.code, '') AS department_code, COALESCE(d.name, '') AS department_name, COALESCE(p.title, '') AS position_title
                     FROM employees e
                     LEFT JOIN departments d ON d.department_id = e.department_id
                     LEFT JOIN positions p ON p.position_id = e.position_id
                    WHERE $where
                    ORDER BY d.code, e.last_name, e.first_name", $params);
}

/** first.last, made unique. */
function ua_suggest_username(string $first, string $last): string
{
    $base = strtolower(preg_replace('/[^a-z0-9.]/i', '', trim($first) . '.' . trim($last))) ?: 'employee';
    $base = trim($base, '.') ?: 'employee';
    $username = $base;
    for ($i = 2; hr_val('SELECT 1 FROM users WHERE username = ?', [$username]); $i++) {
        $username = $base . $i;
    }
    return $username;
}

/** Easy to read aloud and type: no 0/O or 1/l. Example: Kp7m-Rw3t-9Hza */
function ua_generate_one_time_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $groups = [];
    for ($g = 0; $g < 3; $g++) {
        $part = '';
        for ($i = 0; $i < 4; $i++) {
            $part .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $groups[] = $part;
    }
    return implode('-', $groups);
}

/**
 * Create one account. $input: employee_id, username, email, role_ids (array), method ('invite' | 'otp').
 * Returns ['user_id', 'username', 'name', 'email', 'method', 'invite_url'|null, 'password'|null, 'emailed' bool].
 * Throws RuntimeException with a message for the person when something is not allowed.
 */
function ua_create_account(array $input): array
{
    $scope = ua_creator_scope();
    if ($scope === null) {
        throw new RuntimeException('You do not have permission to create accounts.');
    }
    $employee = hr_one(
        "SELECT e.*, d.code AS department_code FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE e.employee_id = ?",
        [(string) ($input['employee_id'] ?? '')]
    );
    if (!$employee) {
        throw new RuntimeException('Choose an employee from the list.');
    }
    $name = trim($employee['first_name'] . ' ' . $employee['last_name']);
    if (!empty($employee['user_id'])) {
        throw new RuntimeException($name . ' already has an account.');
    }
    if ((int) ($employee['status'] ?? 1) === 4) {
        throw new RuntimeException($name . ' is no longer employed.');
    }
    if ($scope === 'department' && (string) $employee['department_id'] !== (string) ($_SESSION['department_id'] ?? '')) {
        throw new RuntimeException('You can only create accounts for your own department.');
    }

    $username = strtolower(trim((string) ($input['username'] ?? '')));
    if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,31}$/', $username)) {
        throw new RuntimeException('Username: 3 to 32 letters, numbers, dots, dashes or underscores.');
    }
    if (hr_val('SELECT 1 FROM users WHERE username = ?', [$username])) {
        throw new RuntimeException('The username ' . $username . ' is taken. Try ' . ua_suggest_username($employee['first_name'], $employee['last_name']) . '.');
    }
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Enter a valid email address, or leave it empty to give a one-time password.');
    }
    if ($email !== '' && hr_val('SELECT 1 FROM users WHERE email = ?', [$email])) {
        throw new RuntimeException('Another account already uses ' . $email . '.');
    }
    $method = ($input['method'] ?? 'invite') === 'otp' || $email === '' ? 'otp' : 'invite';

    $roles = ua_roles();
    $roleIds = array_values(array_unique(array_filter(array_map('strval', (array) ($input['role_ids'] ?? [])))));
    if (!$roleIds) {
        throw new RuntimeException('Choose at least one role.');
    }
    foreach ($roleIds as $roleId) {
        if (!isset($roles[$roleId])) {
            throw new RuntimeException('One of the roles no longer exists. Reload the page.');
        }
        if ($roles[$roleId]['blocked']) {
            throw new RuntimeException($roles[$roleId]['name'] . ': ' . $roles[$roleId]['blocked']);
        }
    }

    $userId = hr_uuid();
    $creator = $_SESSION['user_id'] ?? null;
    hr_tx(function () use ($userId, $username, $email, $employee, $roleIds, $creator) {
        // The password is unusable until the invite link or the one-time password sets one.
        hr_exec(
            'INSERT INTO users (user_id, username, email, password_hash, is_active, is_verified, created_at, created_by)
                 VALUES (?, ?, ?, ?, 1, 0, NOW(), ?)',
            [$userId, $username, $email !== '' ? $email : null, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $creator]
        );
        hr_exec(
            'INSERT INTO user_profiles (user_id, first_name, last_name, phone) VALUES (?, ?, ?, ?)',
            [$userId, $employee['first_name'], $employee['last_name'], $employee['phone'] ?: null]
        );
        foreach ($roleIds as $roleId) {
            hr_exec('INSERT INTO user_roles (user_id, role_id, assigned_by) VALUES (?, ?, ?)', [$userId, $roleId, $creator]);
        }
        // Two people may create an account for the same employee at once: both pass the check above, but only
        // one can link it. The other is undone whole, so no login is left without an employee.
        if (hr_exec('UPDATE employees SET user_id = ? WHERE employee_id = ? AND user_id IS NULL', [$userId, $employee['employee_id']]) !== 1) {
            throw new RuntimeException(trim($employee['first_name'] . ' ' . $employee['last_name']) . ' already has an account.');
        }
    });

    $roleNames = array_map(static fn (string $id): string => $roles[$id]['name'], $roleIds);
    app_audit('user.create', [
        'description' => 'Created account ' . $username . ' for ' . $name . ' (' . implode(', ', $roleNames) . ') with ' . ($method === 'otp' ? 'a one-time password' : 'an emailed invite'),
        'target_user_id' => $userId,
        'details' => ['employee_id' => $employee['employee_id'], 'roles' => $roleNames, 'method' => $method],
    ]);
    foreach ($roleNames as $roleName) {
        app_audit('rbac.role.add', ['role' => $roleName, 'username' => $username, 'target_user_id' => $userId]);
    }
    hr_notify_permission(
        'user.invite',
        $employee['department_id'],
        'users',
        $userId,
        'New account in your department',
        $name . ' now has a sign-in account (' . implode(', ', $roleNames) . ').',
        ['scope' => 'department']
    );

    $result = ['user_id' => $userId, 'username' => $username, 'name' => $name, 'email' => $email, 'method' => $method,
        'roles' => $roleNames, 'invite_url' => null, 'password' => null, 'emailed' => false];
    if ($method === 'invite') {
        [$result['invite_url'], $result['emailed']] = ua_send_invite($userId);
    } else {
        $result['password'] = ua_issue_one_time_password($userId);
    }
    return $result;
}

/** A fresh invite link (older ones stop working). Returns [url, emailed]. */
function ua_send_invite(string $userId): array
{
    $user = hr_one('SELECT u.user_id, u.username, u.email, u.is_active, p.first_name FROM users u LEFT JOIN user_profiles p ON p.user_id = u.user_id WHERE u.user_id = ?', [$userId]);
    if (!$user || !(int) $user['is_active']) {
        throw new RuntimeException('This account is turned off. Turn it on first.');
    }
    if (empty($user['email'])) {
        throw new RuntimeException('This account has no email. Give a one-time password instead.');
    }
    $token = bin2hex(random_bytes(32));
    hr_tx(function () use ($userId, $token) {
        hr_exec('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
        hr_exec('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . UA_INVITE_HOURS . ' HOUR))', [$userId, hash('sha256', $token)]); // only the hash is kept
        hr_exec('UPDATE users SET invited_at = NOW(), must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?', [$userId]);
    });
    $url = hr_absolute_url('/shared/user/reset-password.php?token=' . $token . '&invite=1');
    $emailed = !hr_is_local() && hr_send_mail(
        $user['email'],
        'Your ATIERA staff account',
        '<p>Hi ' . hr_e($user['first_name'] ?: $user['username']) . ',</p>'
        . '<p>An account was made for you in the ATIERA staff portal. Your username is <strong>' . hr_e($user['username']) . '</strong>.</p>'
        . '<p><a href="' . hr_e($url) . '" style="display:inline-block;padding:10px 18px;background:#315b99;color:#fff;border-radius:8px;text-decoration:none">Set my password</a></p>'
        . '<p style="color:#68758b;font-size:13px">The link works once and expires in ' . UA_INVITE_HOURS . ' hours. If it expires, ask HR to send a new one.<br>' . hr_e($url) . '</p>'
    );
    if (!$emailed) {
        error_log('Invite email not sent to ' . $user['email'] . ': ' . $url);
    }
    app_audit('user.invite.sent', ['description' => 'Sent a sign-in invite to ' . $user['username'], 'target_user_id' => $userId]);
    return [$url, $emailed];
}

/** A new one-time password (shown once). Pending invites stop working and other sessions end. */
function ua_issue_one_time_password(string $userId): string
{
    $user = hr_one('SELECT user_id, username, is_active FROM users WHERE user_id = ?', [$userId]);
    if (!$user || !(int) $user['is_active']) {
        throw new RuntimeException('This account is turned off. Turn it on first.');
    }
    $password = ua_generate_one_time_password();
    hr_tx(function () use ($userId, $password) {
        hr_exec('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
        // Handed over in person, so the person is known: no email check is needed to sign in.
        hr_exec(
            'UPDATE users SET password_hash = ?, must_change_password = 1, is_verified = 1, invited_at = NOW(),
                                  temp_password_expires = DATE_ADD(NOW(), INTERVAL ' . UA_OTP_HOURS . ' HOUR) WHERE user_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $userId]
        );
    });
    require_once APP_ROOT . '/app/Support/system/login-security.php';
    app_auth_after_password_change(hr_db(), $userId, false);
    app_audit('user.password.one_time', ['description' => 'Gave ' . $user['username'] . ' a one-time password', 'target_user_id' => $userId]);
    return $password;
}

/** Turn an account off (sign-in and clock-in stop, sessions end) or back on. */
function ua_set_active(string $userId, bool $active, string $why = ''): void
{
    hr_exec('UPDATE users SET is_active = ? WHERE user_id = ?', [$active ? 1 : 0, $userId]);
    if (!$active) {
        hr_exec('DELETE FROM password_resets WHERE user_id = ?', [$userId]);
        require_once APP_ROOT . '/app/Support/system/login-security.php';
        app_auth_after_password_change(hr_db(), $userId, false);
    }
    $username = (string) hr_val('SELECT username FROM users WHERE user_id = ?', [$userId]);
    app_audit($active ? 'user.enable' : 'user.disable', [
        'description' => ($active ? 'Turned on' : 'Turned off') . ' the account ' . $username . ($why !== '' ? ' (' . $why . ')' : ''),
        'target_user_id' => $userId,
    ]);
}

/** After HR changes an employee's status: Terminated turns their account off. */
function ua_follow_employee_status(string $employeeId, $status): void
{
    if ((int) $status !== 4) {
        return;
    }
    $userId = hr_val('SELECT u.user_id FROM employees e JOIN users u ON u.user_id = e.user_id WHERE e.employee_id = ? AND u.is_active = 1', [$employeeId]);
    if ($userId) {
        ua_set_active((string) $userId, false, 'employee marked Terminated');
    }
}

/**
 * Account status for lists: [label, badge tone, detail].
 * $row needs is_active, last_login, must_change_password, temp_password_expires, invite_expires, locked_until.
 */
function ua_status(array $row): array
{
    if (!(int) ($row['is_active'] ?? 1)) {
        return ['Disabled', 'neutral', 'Cannot sign in'];
    }
    if (!empty($row['locked_until']) && strtotime($row['locked_until']) > time()) {
        return ['Locked', 'danger', 'Too many wrong passwords until ' . date('g:i A', strtotime($row['locked_until']))];
    }
    if ((int) ($row['must_change_password'] ?? 0)) {
        $expired = !empty($row['temp_password_expires']) && strtotime($row['temp_password_expires']) < time();
        return $expired ? ['Password expired', 'warning', 'The one-time password expired. Give a new one.']
            : ['One-time password', 'info', 'Must set their own password at first sign-in'];
    }
    if (empty($row['last_login'])) {
        if (!empty($row['invite_expires']) && strtotime($row['invite_expires']) >= time()) {
            return ['Invited', 'info', 'Invite link valid until ' . date('M j, g:i A', strtotime($row['invite_expires']))];
        }
        return ['Invite expired', 'warning', 'Has never signed in. Resend the invite.'];
    }
    return ['Active', 'success', 'Last sign-in ' . date('M j, Y', strtotime($row['last_login']))];
}

/** SQL columns ua_status() reads (users alias u). */
function ua_status_columns(): string
{
    return "u.is_active, u.last_login, u.must_change_password, u.temp_password_expires,
            (SELECT MAX(pr.expires_at) FROM password_resets pr WHERE pr.user_id = u.user_id) AS invite_expires,
            (SELECT MAX(la.lock_expires_at) FROM login_attempts la WHERE la.user_id = u.user_id AND la.lock_scope = 'account') AS locked_until";
}
