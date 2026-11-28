<?php
// Fixture for tests/e2e/login-security-*.cjs (LOCAL database only; refuses to run otherwise).
// Usage: php login-security-fixture.php setup|cleanup|sql|totp|code|alert|dbuser|dbuser_drop|env ...
$_SERVER['HTTP_HOST'] = 'localhost';
putenv('HR3_AUDIT_DISABLED=1');
require dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/app/Support/env.php';
if (!hr3_is_local_env()) { fwrite(STDERR, "refusing: not local\n"); exit(1); }
include HR3_ROOT . '/config/database/main.php';
$main = $conn;
include HR3_ROOT . '/config/database/employee.php';
$emp = $conn;
$cmd = $argv[1] ?? '';

function uuid(): string { return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4)); }

if ($cmd === 'setup') {
    $out = [];
    $dept = $emp->query('SELECT department_id FROM departments LIMIT 1')->fetch_row()[0];
    foreach (['zz_sec_emp' => 'Employee', 'zz_sec_fin' => 'Finance Manager', 'demo.zz_sec' => 'Finance Manager'] as $name => $role) {
        $uid = uuid();
        $hash = password_hash('Test-Pass-123', PASSWORD_DEFAULT);
        $st = $main->prepare("INSERT INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at) VALUES (?, ?, ?, ?, 1, 1, NOW())");
        $email = $name . '@example.invalid';
        $st->bind_param('ssss', $uid, $name, $email, $hash); $st->execute();
        $rid = $main->query("SELECT role_id FROM roles WHERE name = '" . $main->real_escape_string($role) . "'")->fetch_row()[0];
        $st = $main->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)'); $st->bind_param('ss', $uid, $rid); $st->execute();
        $eid = uuid(); $code = 'ZZ-' . strtoupper(preg_replace('/\W/', '', substr($name, -6)));
        $st = $emp->prepare('INSERT INTO employees (employee_id, employee_code, first_name, last_name, user_id, department_id) VALUES (?, ?, ?, ?, ?, ?)');
        $first = 'Zz'; $last = ucfirst(preg_replace('/\W/', '', substr($name, -6)));
        $st->bind_param('ssssss', $eid, $code, $first, $last, $uid, $dept); $st->execute();
        $out[$name] = ['user_id' => $uid, 'employee_id' => $eid];
    }
    echo json_encode($out);
} elseif ($cmd === 'cleanup') {
    $ids = [];
    $r = $main->query("SELECT user_id FROM users WHERE username LIKE 'zz\\_sec\\_%' OR username = 'demo.zz_sec'");
    while ($row = $r->fetch_row()) $ids[] = $row[0];
    foreach ($ids as $id) {
        $q = $main->real_escape_string($id);
        $main->query("DELETE FROM notifications WHERE recipient_id = '$q'");
        $main->query("DELETE FROM login_attempts WHERE user_id = '$q'");
        $main->query("DELETE FROM quick_login_codes WHERE user_id = '$q'");
        $main->query("DELETE FROM qr_login_tokens WHERE user_id = '$q'");
        $main->query("DELETE FROM user_roles WHERE user_id = '$q'");
        $emp->query("DELETE FROM employees WHERE user_id = '$q'");
        $main->query("DELETE FROM users WHERE user_id = '$q'");
    }
    $main->query("DELETE FROM login_attempts WHERE ip_address LIKE '10.99.%' OR username_attempted LIKE 'zz\\_sec\\_%' OR username_attempted = 'nobody-zz'");
    $main->query("DELETE FROM quick_login_codes WHERE requester_ip LIKE '10.99.%'");
    $main->query("DELETE FROM qr_login_tokens WHERE requester_ip LIKE '10.99.%'");
    echo json_encode(['removed_users' => count($ids)]);
} elseif ($cmd === 'sql') {
    // php fixture.php sql "<query>"  → JSON rows (SELECT) or affected rows
    $res = $main->query($argv[2]);
    echo json_encode($res === true ? ['affected' => $main->affected_rows] : $res->fetch_all(MYSQLI_ASSOC));
} elseif ($cmd === 'totp') {
    // php fixture.php totp <secret> <offsetSteps>
    require_once HR3_ROOT . '/lib/google-authenticator/PHPGangsta/GoogleAuthenticator.php';
    echo (new PHPGangsta_GoogleAuthenticator())->getCode($argv[2], intdiv(time(), 30) + (int) ($argv[3] ?? 0));
} elseif ($cmd === 'code') {
    // php fixture.php code <user_id> <code>: put a known email code in place (the real one went to a dead mail server)
    $st = $main->prepare('UPDATE users SET login_verification_code = ?, login_verification_expires_at = NOW() + INTERVAL 10 MINUTE, login_verification_attempts = 0 WHERE user_id = ?');
    $h = password_hash($argv[3], PASSWORD_DEFAULT); $st->bind_param('ss', $h, $argv[2]); $st->execute();
    echo json_encode(['ok' => $st->affected_rows]);
} elseif ($cmd === 'alert') {
    // php fixture.php alert <user_id>: a login alert with a known key
    $id = bin2hex(random_bytes(16)); $key = bin2hex(random_bytes(32)); $hash = hash('sha256', $key);
    $st = $main->prepare("INSERT INTO login_alerts (alert_id, user_id, token_hash, method, label, ip_address, expires_at) VALUES (?, ?, ?, 'password', 'Test browser', '10.99.9.9', NOW() + INTERVAL 7 DAY)");
    $st->bind_param('sss', $id, $argv[2], $hash); $st->execute();
    echo json_encode(['alert' => $id, 'key' => $key]);
} elseif ($cmd === 'dbuser') {
    // A temporary local MySQL user for the production-mode run (the local root password is empty, and an empty
    // setting falls back to .env's production value). Dropped again by 'dbuser_drop'.
    $pass = bin2hex(random_bytes(12));
    $main->query("DROP USER IF EXISTS 'hr3_e2e'@'localhost'");
    $main->query("CREATE USER 'hr3_e2e'@'localhost' IDENTIFIED BY '$pass'");
    foreach ([hr3_env('LOCAL_MAIN_DB_NAME'), hr3_env('LOCAL_EMP_DB_NAME')] as $name) {
        $main->query('GRANT ALL PRIVILEGES ON `' . str_replace('`', '', $name) . "`.* TO 'hr3_e2e'@'localhost'");
    }
    echo json_encode(['user' => 'hr3_e2e', 'pass' => $pass]);
} elseif ($cmd === 'dbuser_drop') {
    $main->query("DROP USER IF EXISTS 'hr3_e2e'@'localhost'");
    echo json_encode(['dropped' => true]);
} elseif ($cmd === 'env') {
    // DB settings for the production-mode run (printed only to the harness, never logged)
    echo json_encode(['host' => hr3_env('LOCAL_MAIN_DB_HOST'), 'user' => hr3_env('LOCAL_MAIN_DB_USER'), 'pass' => hr3_env('LOCAL_MAIN_DB_PASS'), 'name' => hr3_env('LOCAL_MAIN_DB_NAME'),
        'ehost' => hr3_env('LOCAL_EMP_DB_HOST'), 'euser' => hr3_env('LOCAL_EMP_DB_USER'), 'epass' => hr3_env('LOCAL_EMP_DB_PASS'), 'ename' => hr3_env('LOCAL_EMP_DB_NAME')]);
}
