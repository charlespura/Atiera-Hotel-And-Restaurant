<?php

/** Best-effort security alert rules and recipient delivery, fed by app_audit(). */
require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Shared/Notifications/notification-writer.php';

function security_alert_emit(string $rule, string $severity, ?string $actorId, array $details = [], ?string $targetId = null, int $dedupeSeconds = 1800): ?string
{
    try {
        $db = app_audit_db();
        if (!$db) {
            return null;
        }
        $rule = substr(preg_replace('/[^a-z0-9_]/i', '_', $rule), 0, 64);
        $severity = $severity === 'High' ? 'High' : 'Medium';
        $dedupeKey = hash('sha256', $rule . '|' . ($details['dedupe'] ?? $targetId ?? $actorId ?? 'global'));
        $since = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->modify('-' . max(0, min(86400, $dedupeSeconds)) . ' seconds')->format('Y-m-d H:i:s');
        $stmt = $db->prepare('SELECT alert_id FROM security_alerts WHERE rule_key = ? AND dedupe_key = ? AND created_at > ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('sss', $rule, $dedupeKey, $since);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($existing) {
            return (string) $existing['alert_id'];
        }

        $alertId = app_audit_uuid();
        $summary = substr((string) ($details['summary'] ?? ucwords(str_replace('_', ' ', $rule))), 0, 255);
        $safeDetails = $details;
        unset($safeDetails['dedupe'], $safeDetails['summary']);
        $json = json_encode($safeDetails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        $stmt = $db->prepare('INSERT INTO security_alerts (alert_id, rule_key, severity, actor_user_id, target_user_id, summary, details, dedupe_key, created_at)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ssssssss', $alertId, $rule, $severity, $actorId, $targetId, $summary, $json, $dedupeKey);
        if (!$stmt->execute()) {
            $stmt->close();
            return null;
        }
        $stmt->close();

        $title = $severity . ': ' . $summary;
        $message = substr((string) ($safeDetails['message'] ?? $summary), 0, 2000);
        $recipients = $db->query("SELECT DISTINCT u.user_id FROM users u JOIN user_roles ur ON ur.user_id = u.user_id
                                  JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id
                                  WHERE u.is_active = 1 AND p.name = 'security.alerts.receive' AND rp.scope <> 'own' LIMIT 200");
        if ($recipients) {
            while ($recipient = $recipients->fetch_assoc()) {
                if ($actorId !== null && hash_equals($actorId, (string) $recipient['user_id'])) {
                    continue;
                }
                app_notification_write($db, 'employee', (string) $recipient['user_id'], null, 'security_alerts', $alertId, $title, $message, true, false);
            }
            $recipients->free();
        }
        return $alertId;
    } catch (Throwable $error) {
        error_log('Security alert failed (' . $rule . '): ' . $error->getMessage());
        return null;
    }
}

/** Run only the inexpensive checks relevant to the audit action that just succeeded. */
function security_alerts_on_audit(string $action, array $details, array $actor, ?string $targetId = null): void
{
    try {
        $actorId = isset($actor['user_id']) ? (string) $actor['user_id'] : null;
        $lower = strtolower($action);
        $summary = trim((string) ($details['summary'] ?? ''));
        $base = ['action' => $action, 'summary' => $summary !== '' ? $summary : app_audit_describe($action, $details), 'details' => $details];

        // The failed attempt that starts a lock is logged as auth.login.failed with details.lock = 'account' or 'ip';
        // auth.login.locked is only a later attempt while the lock is on. One alert per account (or IP) per 30 minutes.
        if ($lower === 'auth.login.locked' || ($lower === 'auth.login.failed' && !empty($details['lock']))) {
            $lockKey = ($details['lock'] ?? '') === 'ip' ? 'ip:' . (app_audit_ip() ?? '') : 'user:' . ($targetId ?? strtolower((string) ($details['username'] ?? '')));
            security_alert_emit('account_locked', 'Medium', $actorId, $base + ['message' => $base['summary'], 'dedupe' => $lockKey], $targetId);
        }
        if ($lower === 'auth.login.failed' && function_exists('app_audit_db')) {
            $db = app_audit_db();
            $ip = app_audit_ip();
            if ($db && $ip) {
                $stmt = $db->prepare("SELECT COUNT(DISTINCT COALESCE(NULLIF(user_id, ''), username_attempted)) AS accounts
                                        FROM login_attempts WHERE ip_address = ? AND attempt_status = 'FAILED' AND attempt_time > NOW() - INTERVAL 10 MINUTE");
                if ($stmt) {
                    $stmt->bind_param('s', $ip);
                    $stmt->execute();
                    $count = (int) ($stmt->get_result()->fetch_assoc()['accounts'] ?? 0);
                    $stmt->close();
                    if ($count >= 10) {
                        security_alert_emit(
                            'password_spraying',
                            'High',
                            $actorId,
                            ['summary' => 'Password spraying from one IP', 'message' => "$count accounts received failed sign-in attempts from one IP in 10 minutes.", 'ip' => $ip, 'accounts' => $count, 'dedupe' => $ip]
                        );
                    }
                }
            }
        }
        if (in_array($lower, ['rbac.role.add', 'rbac.role.assign'], true)
            && in_array((string) ($details['role'] ?? ''), ['Super Admin', 'Admin', 'Finance', 'Finance Manager', 'Accountant', 'Payroll Officer'], true)) {
            security_alert_emit('powerful_role_granted', 'High', $actorId, $base + ['message' => $base['summary']], $targetId);
        }
        if (in_array($lower, ['auth.2fa.disabled', 'auth.2fa.reset', 'user.2fa.reset'], true) && $targetId && $actorId !== $targetId) {
            security_alert_emit('two_factor_removed', 'High', $actorId, $base + ['message' => $base['summary']], $targetId);
        }
        // A user account turned back on (not a setting such as auth.2fa.enabled).
        if (preg_match('~^(user|users|account)\.(reactivate|reactivated|enable|enabled|activate|activated)$~', $lower)) {
            security_alert_emit('account_reactivated', 'Medium', $actorId, $base + ['message' => $base['summary']], $targetId);
        }
        if ($lower === 'system.backup.download') {
            security_alert_emit('backup_downloaded', 'Medium', $actorId, $base + ['message' => $base['summary']], null);
        }
        if (strpos($lower, 'export.') === 0 && (int) ($details['rows'] ?? 0) > 1000) {
            security_alert_emit('large_personal_data_export', 'Medium', $actorId, $base + ['message' => $base['summary'], 'rows' => (int) $details['rows']], null);
        }
        if (in_array($lower, ['hr4.employee.bank.change.request', 'hr4.employee.bank.change.confirm'], true)) {
            security_alert_emit('bank_account_change', 'Medium', $actorId, $base + ['message' => $base['summary']], $targetId);
        }
        $manilaHour = (int) (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('G');
        if (in_array($lower, ['payroll.period.approve', 'payroll.approve', 'hr4.payroll.approve', 'hr4.payroll.release', 'fin.voucher.release'], true) && ($manilaHour >= 22 || $manilaHour < 6)) {
            security_alert_emit('after_hours_money_action', 'Medium', $actorId, $base + ['message' => $base['summary']], $targetId);
        }
        if (in_array($lower, ['core2.order.void', 'core2.order.void_line', 'core1.folio.refund'], true) && $actorId) {
            $db = app_audit_db();
            if ($db) {
                $stmt = $db->prepare("SELECT COUNT(*) AS n FROM user_audit_logs WHERE actor_user_id = ? AND created_at > NOW() - INTERVAL 1 DAY
                                      AND action IN ('core2.order.void', 'core2.order.void_line', 'core1.folio.refund')");
                if ($stmt) {
                    $stmt->bind_param('s', $actorId);
                    $stmt->execute();
                    $count = (int) ($stmt->get_result()->fetch_assoc()['n'] ?? 0);
                    $stmt->close();
                    if ($count >= 5) {
                        security_alert_emit(
                            'many_voids_refunds',
                            'Medium',
                            $actorId,
                            ['summary' => 'Many voids or refunds in one day', 'message' => "$count voids or refunds were recorded for one cashier or clerk in 24 hours.", 'count' => $count, 'dedupe' => $actorId . ':' . date('Y-m-d')],
                            null,
                            86400
                        );
                    }
                }
            }
        }
        if ($lower === 'attendance.correction.file' && ($db = app_audit_db())) {
            security_alerts_attendance_corrections($db, $actorId, $details, $targetId);
        }
    } catch (Throwable $error) {
        error_log('Security alert rule check failed: ' . $error->getMessage());
    }
}

/**
 * The cut-off (1–15 or 16–end of month) a work date falls in, as [start, end], or null. Pure: tests/unit/hr3-workforce-flow.test.cjs.
 */
function security_alert_cutoff(string $date): ?array
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
        return null;
    }
    $month = substr($date, 0, 8);
    return (int) substr($date, 8, 2) <= 15 ? [$month . '01', $month . '15'] : [$month . '16', date('Y-m-t', strtotime($date))];
}

/**
 * Many attendance corrections (app/Hr3/TimeAttendance/exceptions.php, hr3_correction_file()): one employee filing more than
 * SECURITY_ALERT_CORRECTION_LIMIT in one cut-off, or one approver entering more than that for other people in 7 days.
 */
const SECURITY_ALERT_CORRECTION_LIMIT = 5;

function security_alerts_attendance_corrections(mysqli $db, ?string $actorId, array $details, ?string $targetId): void
{
    $count = static function (string $sql, string $types, array $params) use ($db): int {
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $n = (int) ($stmt->get_result()->fetch_assoc()['n'] ?? 0);
        $stmt->close();
        return $n;
    };
    $limit = SECURITY_ALERT_CORRECTION_LIMIT;
    if (($details['source'] ?? '') === 'HR entry') {
        if (!$actorId) {
            return;
        }
        $n = $count("SELECT COUNT(*) AS n FROM attendance_corrections WHERE source = 'HR entry' AND requested_by = ? AND created_at > NOW() - INTERVAL 7 DAY", 's', [$actorId]);
        if ($n > $limit) {
            security_alert_emit('many_hr_attendance_entries', 'Medium', $actorId, ['summary' => 'Many attendance corrections entered for others',
                'message' => "One person entered $n attendance corrections for other employees in 7 days (more than $limit).", 'count' => $n,
                'dedupe' => $actorId . ':' . date('Y-m-d')], null, 86400);
        }
        return;
    }
    $employeeId = (string) ($details['employee_id'] ?? '');
    $cutoff = security_alert_cutoff((string) ($details['work_date'] ?? ''));
    if ($employeeId === '' || !$cutoff) {
        return;
    }
    $n = $count("SELECT COUNT(*) AS n FROM attendance_corrections WHERE employee_id = ? AND source = 'Employee' AND work_date BETWEEN ? AND ?", 'sss', [$employeeId, ...$cutoff]);
    if ($n > $limit) {
        security_alert_emit('many_attendance_corrections', 'Medium', $actorId, ['summary' => 'Many attendance corrections by one employee',
            'message' => "One employee filed $n attendance corrections in the cut-off from {$cutoff[0]} to {$cutoff[1]} (more than $limit).", 'count' => $n,
            'employee_id' => $employeeId, 'dedupe' => $employeeId . ':' . $cutoff[0] . ':' . date('Y-m-d')], $targetId, 86400);
    }
}
