<?php

/**
 * Shared helpers for the department database tests (tests/database/*-flow-database.php): they run a department's
 * real services with the demo accounts, inside one transaction that is rolled back at the end, so nothing they do
 * stays in the database. Run against the demo data (CI loads every seed), or locally against a copy:
 *
 *   ATIERA_DB_TEST=1 php tests/database/<name>-flow-database.php
 *
 * hr_tx() and erp_tx() join an open transaction (app/System/db.php), so the services' own transactions stay inside
 * the test's. Notifications, audit rows and document numbers are rolled back too.
 */
if (PHP_SAPI !== 'cli' || getenv('ATIERA_DB_TEST') !== '1') {
    fwrite(STDERR, "Set ATIERA_DB_TEST=1 (and point .env or LOCAL_DB_NAME at the demo database or a copy).\n");
    exit(1);
}
putenv('HR3_AUDIT_DISABLED=1');
require_once dirname(__DIR__, 2) . '/app/System/hr.php';

final class DbTestRollback extends Exception
{
}

/** One check: counted, and printed when it fails. */
function db_check(bool $pass, string $message): void
{
    $GLOBALS['db_test_checks'] = ($GLOBALS['db_test_checks'] ?? 0) + 1;
    if (!$pass) {
        $GLOBALS['db_test_failed'] = ($GLOBALS['db_test_failed'] ?? 0) + 1;
        fwrite(STDERR, "FAIL $message\n");
    }
}

/** True when $fn is refused with a message for the user (a rule), not a database or programming error. */
function db_refuses(callable $fn): bool
{
    try {
        $fn();
    } catch (mysqli_sql_exception $error) {
        throw $error;
    } catch (RuntimeException $error) {
        return true;
    }
    return false;
}

/** Signs in as a demo account (session, roles, permissions) and returns hr_me() with the name. */
function db_as(string $username): array
{
    $user = hr_one('SELECT u.user_id, e.employee_id, e.department_id, CONCAT(e.first_name, \' \', e.last_name) AS name
                      FROM users u LEFT JOIN employees e ON e.user_id = u.user_id WHERE u.username = ?', [$username]);
    if (!$user) {
        fwrite(STDERR, "Missing demo account $username: load the demo seeds first.\n");
        exit(1);
    }
    $_SESSION = ['user_id' => $user['user_id'], 'employee_id' => $user['employee_id'], 'department_id' => $user['department_id'], 'user_name' => $user['name']];
    $access = hr_load_access(hr_db(), $user['user_id']);
    $_SESSION += ['rbac_loaded' => true, 'role_list' => $access['roles'], 'permissions' => $access['permissions']];
    return hr_me() + ['name' => $user['name'], 'username' => $username];
}

/** Every journal entry created since $since balances (debits = credits). */
function db_journal_balanced(string $since): bool
{
    return (int) hr_val('SELECT COUNT(*) FROM (SELECT l.entry_id FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id
                                              WHERE j.created_at >= ? GROUP BY l.entry_id HAVING ABS(SUM(l.debit) - SUM(l.credit)) > 0.005) x', [$since]) === 0;
}

/** Runs the test inside one transaction, rolls everything back, prints the result and exits. */
function db_test_run(string $title, callable $test): never
{
    $db = hr_db();
    try {
        hr_tx(static function () use ($test) {
            $test();
            throw new DbTestRollback();
        });
    } catch (DbTestRollback $done) {
        // rolled back on purpose
    } catch (Throwable $error) {
        $GLOBALS['db_test_failed'] = ($GLOBALS['db_test_failed'] ?? 0) + 1;
        fwrite(STDERR, 'ERROR ' . get_class($error) . ': ' . $error->getMessage() . ' at ' . $error->getFile() . ':' . $error->getLine() . "\n");
    }
    $checks = $GLOBALS['db_test_checks'] ?? 0;
    $failed = $GLOBALS['db_test_failed'] ?? 0;
    echo "$title: $checks checks, $failed failed\n";
    exit($failed || !$checks ? 1 : 0);
}
