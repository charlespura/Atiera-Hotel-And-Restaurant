<?php

/**
 * User log: every sign-in (who, roles, time, address, browser, result); the table loads one page at a time.
 * (/shared/user/user-log.php through public/router.php, which signs the user in first; access is checked in app/Support/system/page-access.php.)
 * The page is resources/views/shared/user/user-log.php.
 */
require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

/* Rows for the sign-in table: server-side DataTables (app/Support/system/datatables.php), one page at a time. */
require_once APP_ROOT . '/app/Support/system/datatables.php';
if (hr_dt_requested()) {
    $roles = "(SELECT GROUP_CONCAT(r.name ORDER BY r.name SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = l.user_id)";
    hr_dt_send(hr_dt_query(
        "l.user_id, u.username, p.first_name, p.last_name, $roles AS role_name, l.login_time, l.logout_time, l.ip_address, l.user_agent, l.login_status",
        'user_logins l LEFT JOIN users u ON u.user_id = l.user_id LEFT JOIN user_profiles p ON p.user_id = l.user_id',
        '',
        [],
        [
            ['order' => 'u.username', 'search' => "CONCAT_WS(' ', l.user_id, u.username, p.first_name, p.last_name)"],
            ['order' => 'role_name', 'search' => $roles],
            ['order' => 'l.login_time', 'search' => null],
            ['order' => 'l.logout_time', 'search' => null],
            ['order' => 'l.ip_address', 'search' => 'l.ip_address'],
            ['order' => 'l.user_agent', 'search' => 'l.user_agent'],
            ['order' => 'l.login_status', 'search' => 'l.login_status'],
        ],
        'l.login_time DESC',
        static fn (array $row): array => [
            '<div>User ID: <span class="font-semibold">' . hr_e($row['user_id']) . '</span></div>'
                . '<div>Full Name: <span class="font-semibold">' . hr_e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''))) . '</span></div>'
                . '<div>Username: <span class="font-semibold">' . hr_e($row['username'] ?? '') . '</span></div>',
            hr_e($row['role_name'] ?? ''),
            hr_e($row['login_time']),
            hr_e($row['logout_time'] ?? '-'),
            hr_e($row['ip_address']),
            '<span class="text-gray-600">' . hr_e($row['user_agent']) . '</span>',
            '<span class="font-semibold ' . ($row['login_status'] === 'SUCCESS' ? 'text-green-600' : 'text-red-600') . '">' . hr_e($row['login_status']) . '</span>',
        ],
        'user_logins l'
    ));
}

require APP_ROOT . '/resources/views/shared/user/user-log.php';
