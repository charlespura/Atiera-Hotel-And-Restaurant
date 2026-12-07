<?php

/** Short-lived identity confirmation for high-impact staff actions. */
require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/system/security-alerts.php';

const HR_STEP_UP_SECONDS = 300;

function hr_step_up_confirmed(): bool
{
    return !empty($_SESSION['step_up_until']) && (int) $_SESSION['step_up_until'] >= time();
}

function hr_step_up_until(): int
{
    return hr_step_up_confirmed() ? (int) $_SESSION['step_up_until'] : 0;
}

/** A five-failure lock starts when the fifth failure happens and lasts a full 15 minutes. */
function hr_step_up_user_blocked(string $userId): bool
{
    return $userId !== '' && (bool) hr_val('SELECT stepup_locked_until IS NOT NULL AND stepup_locked_until > NOW() FROM users WHERE user_id = ?', [$userId]);
}

function hr_step_up_record_failure(string $userId, string $description): int
{
    hr_exec('INSERT INTO security_stepup_attempts (user_id) VALUES (?)', [$userId]);
    hr_exec('DELETE FROM security_stepup_attempts WHERE user_id = ? AND attempted_at < NOW() - INTERVAL 1 DAY', [$userId]);
    $count = (int) hr_val('SELECT COUNT(*) FROM security_stepup_attempts WHERE user_id = ? AND attempted_at > NOW() - INTERVAL 15 MINUTE', [$userId]);
    if ($count >= 5) {
        $alreadyLocked = hr_step_up_user_blocked($userId);
        if (!$alreadyLocked) {
            hr_exec('UPDATE users SET stepup_locked_until = NOW() + INTERVAL 15 MINUTE WHERE user_id = ?', [$userId]);
            security_alert_emit('step_up_failing', 'High', $userId, ['failed_attempts' => $count]);
        }
    }
    app_audit('security.step_up.failed', ['module' => 'security', 'status' => 'failed', 'description' => $description]);
    return $count;
}

/** Server-side authorization check. Client-side prompts only improve the flow. */
function hr_step_up_require(string $action): void
{
    if (!hr_step_up_confirmed()) {
        throw new RuntimeException('Confirm your identity before you ' . rtrim($action, '.') . '.');
    }
}

/** Verify the signed-in account password and record bad attempts across sessions. */
function hr_step_up_verify_password(string $password, string $purpose = 'a sensitive action'): array
{
    $purpose = mb_substr(trim(preg_replace('/\s+/', ' ', $purpose)) ?: 'a sensitive action', 0, 120);
    $userId = (string) ($_SESSION['user_id'] ?? '');
    if ($userId === '') {
        return ['ok' => false, 'message' => 'Sign in again before confirming your identity.'];
    }
    if (hr_step_up_user_blocked($userId)) {
        return ['ok' => false, 'blocked' => true, 'message' => 'Too many wrong passwords. Step-up is blocked for 15 minutes.'];
    }
    $row = hr_one('SELECT password_hash, is_active FROM users WHERE user_id = ? LIMIT 1', [$userId]);
    if (!$row || !(int) $row['is_active'] || !password_verify($password, (string) $row['password_hash'])) {
        $count = hr_step_up_record_failure($userId, 'Failed to confirm identity to ' . $purpose);
        return ['ok' => false, 'blocked' => $count >= 5, 'message' => $count >= 5 ? 'Too many wrong passwords. Step-up is blocked for 15 minutes.' : 'That password is not correct.'];
    }
    hr_exec('DELETE FROM security_stepup_attempts WHERE user_id = ?', [$userId]);
    hr_exec('UPDATE users SET stepup_locked_until = NULL WHERE user_id = ?', [$userId]);
    $_SESSION['step_up_until'] = time() + HR_STEP_UP_SECONDS;
    app_audit('security.step_up.confirmed', ['module' => 'security', 'description' => 'Confirmed identity to ' . $purpose]);
    return ['ok' => true, 'expires_at' => $_SESSION['step_up_until']];
}

function hr_step_up_confirm_passkey(mysqli $db, array $input, string $purpose = 'a sensitive action'): array
{
    $purpose = mb_substr(trim(preg_replace('/\s+/', ' ', $purpose)) ?: 'a sensitive action', 0, 120);
    $userId = (string) ($_SESSION['user_id'] ?? '');
    if ($userId === '') {
        return ['ok' => false, 'message' => 'Sign in again before confirming your identity.'];
    }
    if (hr_step_up_user_blocked($userId)) {
        return ['ok' => false, 'blocked' => true, 'message' => 'Too many failed confirmations. Step-up is blocked for 15 minutes.'];
    }
    try {
        require_once APP_ROOT . '/app/Support/system/passkeys.php';
        $verifiedUser = app_passkey_login_finish($db, $input);
        if (!hash_equals($userId, $verifiedUser)) {
            $count = hr_step_up_record_failure($userId, 'A different account passkey was used to ' . $purpose);
            return ['ok' => false, 'blocked' => $count >= 5, 'message' => $count >= 5 ? 'Too many failed confirmations. Step-up is blocked for 15 minutes.' : 'That passkey belongs to a different account.'];
        }
        hr_exec('DELETE FROM security_stepup_attempts WHERE user_id = ?', [$userId]);
        hr_exec('UPDATE users SET stepup_locked_until = NULL WHERE user_id = ?', [$userId]);
        $_SESSION['step_up_until'] = time() + HR_STEP_UP_SECONDS;
        app_audit('security.step_up.confirmed', ['module' => 'security', 'description' => 'Confirmed identity with a passkey to ' . $purpose]);
        return ['ok' => true, 'expires_at' => $_SESSION['step_up_until']];
    } catch (Throwable $error) {
        try {
            hr_step_up_record_failure($userId, 'Failed passkey confirmation to ' . $purpose);
        } catch (Throwable $recordError) {
            error_log('Could not record failed step-up passkey attempt: ' . $recordError->getMessage());
        }
        return ['ok' => false, 'message' => 'Passkey confirmation failed. Please try again or use your password.'];
    }
}
