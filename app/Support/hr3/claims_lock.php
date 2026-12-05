<?php
/**
 * HR3 claims lock: the claims pages (claims.php, viewAssignClaim.php, employee_claims_detail.php, claimsView.php)
 * open only after the person proves it is them again with their password. A check lasts five minutes. Amounts stay
 * hidden until the person enters their password again ("Show amounts"); they stay shown for the rest of the session
 * or until "Hide amounts".
 *
 * The old "tap your NFC tag" option was removed on 2026-12-05: the tag only held a link (include/nfc.php), and
 * opening that link unlocked the claims pages without any password, so anyone at a signed-in computer could do it.
 *
 * Wrong passwords are limited (HR3C_PASSWORD_TRIES per HR3C_PASSWORD_WINDOW seconds) so someone at an unlocked
 * computer cannot keep guessing. The count lives in the session: guessing needs the victim's signed-in session.
 *
 * hr3c_lock() runs the check, hr3c_lock_render() draws the verification card in the page shell,
 * hr3c_amounts_post() handles Show / Hide amounts, hr3c_amount() prints an amount or its mask.
 */

const HR3C_LOCK_SECONDS = 300;
const HR3C_PASSWORD_TRIES = 5;
const HR3C_PASSWORD_WINDOW = 900;

/** Seconds until another password may be tried (0 = may try now). */
function hr3c_password_wait(): int
{
    $now = time();
    $fails = array_values(array_filter((array) ($_SESSION['hr3c_password_fails'] ?? []), static fn ($t) => (int) $t > $now - HR3C_PASSWORD_WINDOW));
    $_SESSION['hr3c_password_fails'] = $fails;
    return count($fails) >= HR3C_PASSWORD_TRIES ? max(1, (int) $fails[0] + HR3C_PASSWORD_WINDOW - $now) : 0;
}

/**
 * Checks the signed-in person's password, with the wrong-password limit. Returns null when it is right, else the
 * message to show.
 */
function hr3c_check_password(string $password): ?string
{
    if ($wait = hr3c_password_wait()) {
        return 'Too many wrong passwords. Try again in ' . (int) ceil($wait / 60) . ' minute(s).';
    }
    if ($password === '') {
        return 'Please enter your password.';
    }
    $user = hr_one('SELECT password_hash FROM users WHERE user_id = ?', [(string) ($_SESSION['user_id'] ?? '')]);
    if ($user && password_verify($password, (string) $user['password_hash'])) {
        $_SESSION['hr3c_password_fails'] = [];
        return null;
    }
    $_SESSION['hr3c_password_fails'][] = time();
    if (function_exists('app_audit')) {
        app_audit('claims.password.failed', ['description' => 'Wrong password on the claims check', 'status' => 'failed']);
    }
    return 'Incorrect password. Please try again.';
}

/**
 * Has the signed-in person checked their password within the last five minutes? Handles the password form
 * (verify_password, user_password). Returns ['open' => bool, 'password_error' => ?string].
 */
function hr3c_lock(): array
{
    $state = ['open' => false, 'password_error' => null];
    // Sessions from before the NFC option was removed.
    unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'], $_SESSION['nfc_verified_page']);

    if (isset($_SESSION['password_verified_at'])) {
        if (time() - (int) $_SESSION['password_verified_at'] <= HR3C_LOCK_SECONDS) {
            $state['open'] = true;
        } else {
            unset($_SESSION['password_verified_at']);
        }
    }

    if (!$state['open'] && isset($_POST['verify_password'])) {
        $error = hr3c_check_password((string) ($_POST['user_password'] ?? ''));
        if ($error === null) {
            $_SESSION['password_verified_at'] = time();
            $_SESSION['verification_method'] = 'password';
            $state['open'] = true;
        } else {
            $state['password_error'] = $error;
        }
    }

    if (!$state['open']) {
        unset($_SESSION['verification_method']);
    }
    return $state;
}

/** The verification card shown in place of a locked claims page (inside hr_shell_open()). */
function hr3c_lock_render(array $state): void
{
    ?>
<section class="hr-card" style="max-width:560px">
  <div class="hr-card-title">Verify it's you <small>Claims show money, so confirm your identity first</small></div>
  <?php if ($state['password_error']): ?><div class="hr-alert hr-alert-danger"><?= hr_e($state['password_error']) ?></div><?php endif; ?>
  <form method="post" class="hr-form" id="passwordForm" aria-label="Verify your account">
    <?= hr_csrf_field() ?>
    <input type="hidden" name="verify_password" value="1">
    <input type="text" name="username" autocomplete="username" value="<?= hr_e((string) ($_SESSION['username'] ?? '')) ?>" class="sr-only" tabindex="-1" aria-hidden="true">
    <label class="hr-field"><span>Your password</span><input type="password" name="user_password" id="userPassword" required autocomplete="current-password" autofocus></label>
    <div class="hr-actions">
      <button class="ui-button ui-button-primary" type="submit">Verify</button>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/timesheet/dashboard.php')) ?>">Back to dashboard</a>
    </div>
    <p class="hr-muted">The check lasts five minutes. <a class="hr-link" href="<?= hr_e(app_url('/user/forgotPassword.php')) ?>">Forgot your password?</a></p>
  </form>
</section>
    <?php
}

function hr3c_amounts_revealed(): bool
{
    return ($_SESSION['amounts_revealed'] ?? null) === true;
}

/**
 * Show amounts (with the password again) or hide them. A POST with amounts=reveal|hide; returns true when it
 * handled one (the page then redirects back to itself).
 */
function hr3c_amounts_post(): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['amounts'])) {
        return false;
    }
    if ($_POST['amounts'] === 'hide') {
        unset($_SESSION['amounts_revealed']);
        hr_flash('info', 'Amounts are hidden.');
        return true;
    }
    $error = hr3c_check_password((string) ($_POST['money_password'] ?? ''));
    if ($error === null) {
        $_SESSION['amounts_revealed'] = true;
        app_audit('claims.amounts.reveal', ['description' => 'Showed claim amounts']);
        hr_flash('success', 'Amounts are shown until you hide them or sign out.');
    } else {
        hr_flash('danger', $error . ' Amounts stay hidden.');
    }
    return true;
}

/** The Show / Hide amounts control (a small form), for a card title or the filters row. */
function hr3c_amounts_control(): string
{
    $form = '<form method="post" class="hr-inline-form" aria-label="Claim amounts">' . hr_csrf_field();
    if (hr3c_amounts_revealed()) {
        return $form . '<input type="hidden" name="amounts" value="hide"><button class="ui-button ui-button-secondary" type="submit">Hide amounts</button></form>';
    }
    return $form . '<input type="hidden" name="amounts" value="reveal">'
        . '<input type="text" name="username" autocomplete="username" value="' . hr_e((string) ($_SESSION['username'] ?? '')) . '" class="sr-only" tabindex="-1" aria-hidden="true">'
        . '<input type="password" name="money_password" class="hr-input" required placeholder="Password to show amounts" aria-label="Password to show amounts" autocomplete="current-password">'
        . '<button class="ui-button ui-button-secondary" type="submit">Show amounts</button></form>';
}

/** An amount, or a mask while amounts are hidden. $currency: shown after the number ('' for none). */
function hr3c_amount($value, string $currency = ''): string
{
    if (!hr3c_amounts_revealed()) {
        return '<span class="hr-muted" title="Hidden: use Show amounts">••••</span>';
    }
    return hr_e(number_format((float) $value, 2) . ($currency !== '' ? ' ' . $currency : ''));
}
