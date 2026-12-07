<?php

/** Manager username + PIN checks for one cashier/front-desk override request. */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

function hr_user_has_manager_permission(string $userId, string $permission): bool
{
    return (bool) hr_val(
        'SELECT 1 FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id
          JOIN users u ON u.user_id = ur.user_id WHERE ur.user_id = ? AND u.is_active = 1 AND p.name = ? AND rp.scope <> \'own\' LIMIT 1',
        [$userId, $permission]
    );
}

/** Validate another active manager and their hashed six-digit PIN. */
function hr_manager_override_require(string $permission): array
{
    $requesterId = (string) ($_SESSION['user_id'] ?? '');
    $username = trim((string) ($_POST['manager_username'] ?? ''));
    $pin = (string) ($_POST['manager_pin'] ?? '');
    if ($username === '' || !preg_match('/^\d{6}$/', $pin)) {
        throw new RuntimeException('A manager must enter their username and six-digit PIN to approve this action.');
    }
    $manager = hr_one('SELECT user_id, username, manager_pin_hash, manager_pin_locked_until FROM users WHERE username = ? AND is_active = 1 LIMIT 1', [$username]);
    if (!$manager || $manager['user_id'] === $requesterId || !hr_user_has_manager_permission((string) $manager['user_id'], $permission)) {
        throw new RuntimeException('That account is not a different active manager with permission to approve this action.');
    }
    $managerId = (string) $manager['user_id'];
    if (!empty($manager['manager_pin_locked_until']) && strtotime((string) $manager['manager_pin_locked_until']) > time()) {
        throw new RuntimeException('That manager PIN is temporarily locked for 15 minutes.');
    }
    if (empty($manager['manager_pin_hash']) || !password_verify($pin, (string) $manager['manager_pin_hash'])) {
        hr_exec('INSERT INTO manager_pin_attempts (manager_user_id) VALUES (?)', [$managerId]);
        hr_exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ? AND attempted_at < NOW() - INTERVAL 1 DAY', [$managerId]);
        $failures = (int) hr_val('SELECT COUNT(*) FROM manager_pin_attempts WHERE manager_user_id = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE', [$managerId]);
        if ($failures >= 5) {
            hr_exec('UPDATE users SET manager_pin_locked_until = NOW() + INTERVAL 15 MINUTE WHERE user_id = ?', [$managerId]);
            if (function_exists('security_alert_emit')) {
                security_alert_emit(
                    'manager_pin_failing',
                    'High',
                    $requesterId,
                    ['summary' => 'Manager PIN blocked after wrong attempts', 'message' => $manager['username'] . ' reached five failed manager PIN checks.', 'manager' => $manager['username'], 'dedupe' => $managerId],
                    $managerId
                );
            }
        }
        app_audit('security.manager_pin.failed', ['status' => 'failed', 'description' => 'Failed manager override PIN check', 'target_user_id' => $managerId]);
        throw new RuntimeException(empty($manager['manager_pin_hash']) ? 'That manager has not set a PIN yet.' : 'The manager PIN is not correct.');
    }
    hr_exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ?', [$managerId]);
    hr_exec('UPDATE users SET manager_pin_locked_until = NULL WHERE user_id = ?', [$managerId]);
    return ['user_id' => $managerId, 'username' => (string) $manager['username']];
}

/** The signed-in manager sets their own PIN; plaintext is never stored. */
function hr_manager_pin_set(string $userId, string $pin): void
{
    if (!preg_match('/^\d{6}$/', $pin)) {
        throw new RuntimeException('Choose exactly six digits for your manager PIN.');
    }
    // Easy PINs (000000, 123456, 654321, 121212…) are the first ones anyone standing at the till would try.
    $digits = array_map('intval', str_split($pin));
    $steps = array_unique(array_map(static fn ($i) => $digits[$i + 1] - $digits[$i], range(0, 4)));
    if (count(array_unique($digits)) <= 2 || (count($steps) === 1 && in_array(reset($steps), [1, -1], true))) {
        throw new RuntimeException('That PIN is too easy to guess. Avoid repeated digits and runs like 123456.');
    }
    hr_exec('UPDATE users SET manager_pin_hash = ?, manager_pin_locked_until = NULL WHERE user_id = ?', [password_hash($pin, PASSWORD_DEFAULT), $userId]);
    hr_exec('DELETE FROM manager_pin_attempts WHERE manager_user_id = ?', [$userId]);
    app_audit('security.manager_pin.changed', ['description' => 'Set or changed a manager override PIN']);
}
