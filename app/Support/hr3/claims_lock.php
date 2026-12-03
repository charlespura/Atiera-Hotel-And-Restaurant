<?php
/**
 * HR3 claims lock: the claims pages (claims.php, viewAssignClaim.php, employee_claims_detail.php, claimsView.php)
 * open only after the person proves it is them again, with their password or by tapping their NFC tag
 * (include/nfc.php makes a one-time token; include/check_nfc_status.php tells the waiting page). A check lasts
 * five minutes. Amounts stay hidden until the person enters their password again ("Show amounts"); they stay
 * shown for the rest of the session or until "Hide amounts".
 *
 * hr3c_lock() runs the checks, hr3c_lock_render() draws the verification card in the page shell,
 * hr3c_amounts_post() handles Show / Hide amounts, hr3c_amount() prints an amount or its mask.
 */

const HR3C_LOCK_SECONDS = 300;

/**
 * Has the signed-in person verified within the last five minutes? Handles the password form (verify_password,
 * user_password) and the NFC token in the address (?token=). Returns ['open' => bool, 'password_error' => ?string,
 * 'nfc_error' => ?string].
 */
function hr3c_lock(): array
{
    $userId = (string) ($_SESSION['user_id'] ?? '');
    $state = ['open' => false, 'password_error' => null, 'nfc_error' => null];

    // An NFC check from the last five minutes.
    if (isset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'])) {
        if (time() - $_SESSION['nfc_verified_at'] <= HR3C_LOCK_SECONDS) {
            if (hr_one('SELECT used FROM nfc_tokens WHERE token = ? AND user_id = ?', [(string) $_SESSION['nfc_token'], $userId])) {
                $state['open'] = true;
            }
        } else {
            unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
        }
    }

    // A password check from the last five minutes.
    if (!$state['open'] && isset($_SESSION['password_verified_at'])) {
        if (time() - $_SESSION['password_verified_at'] <= HR3C_LOCK_SECONDS) {
            $state['open'] = true;
        } else {
            unset($_SESSION['password_verified_at']);
        }
    }

    if (!$state['open'] && isset($_POST['verify_password'])) {
        $password = (string) ($_POST['user_password'] ?? '');
        if ($password === '') {
            $state['password_error'] = 'Please enter your password.';
        } else {
            $user = hr_one('SELECT password_hash FROM users WHERE user_id = ?', [$userId]);
            if ($user && password_verify($password, $user['password_hash'])) {
                $_SESSION['password_verified_at'] = time();
                $_SESSION['verification_method'] = 'password';
                $state['open'] = true;
            } else {
                $state['password_error'] = 'Incorrect password. Please try again.';
            }
        }
    }

    $token = (string) ($_GET['token'] ?? '');
    if (!$state['open'] && $token !== '') {
        $row = hr_one('SELECT used, user_id FROM nfc_tokens WHERE token = ?', [$token]);
        if (!$row) {
            $state['nfc_error'] = 'Invalid NFC token. Please tap your NFC tag again or use password.';
        } elseif ((int) $row['used'] === 1) {
            // The token of this session's own tap, opened again within the five minutes.
            if (($_SESSION['nfc_token'] ?? null) === $token && isset($_SESSION['nfc_verified_at']) && time() - $_SESSION['nfc_verified_at'] <= HR3C_LOCK_SECONDS) {
                $state['open'] = true;
                $_SESSION['nfc_verified_page'] = true;
            } else {
                $state['nfc_error'] = 'This NFC token has already been used. Please tap your NFC tag again or use password.';
            }
        } elseif ((string) $row['user_id'] !== $userId) {
            $state['nfc_error'] = 'This NFC token belongs to another user.';
        } else {
            if (!isset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'])) {
                $_SESSION['nfc_token'] = $token;
                $_SESSION['nfc_verified_at'] = time();
            }
            if ($_SESSION['nfc_token'] !== $token) {
                $state['nfc_error'] = 'Session mismatch. Please tap your NFC tag again.';
            } elseif (time() - $_SESSION['nfc_verified_at'] > HR3C_LOCK_SECONDS) {
                unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
                $state['nfc_error'] = 'NFC session expired. Please tap your NFC tag again.';
            } else {
                // The token works once: nobody else can open the page with it.
                hr_exec('UPDATE nfc_tokens SET used = 1, used_at = NOW() WHERE token = ?', [$token]);
                $_SESSION['nfc_verified_page'] = true;
                $_SESSION['verification_method'] = 'nfc';
                $state['open'] = true;
            }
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
    $statusUrl = app_url('/include/check_nfc_status.php');
    ?>
<div class="hr-split">
  <section class="hr-card">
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

  <aside class="hr-card">
    <div class="hr-card-title">Or tap your NFC tag</div>
    <?php if ($state['nfc_error']): ?><div class="hr-alert hr-alert-danger"><?= hr_e($state['nfc_error']) ?></div><?php endif; ?>
    <ol class="hr-timeline">
      <li>Press "Wait for my tap".</li>
      <li>Tap your NFC tag on this device.</li>
      <li>The page opens by itself once the tap is verified.</li>
    </ol>
    <div class="hr-actions">
      <button class="ui-button ui-button-secondary" type="button" id="nfcWait">Wait for my tap</button>
    </div>
    <p class="hr-muted" id="nfcStatus" role="status" aria-live="polite"></p>
  </aside>
</div>
<script>
(() => {
  const button = document.getElementById('nfcWait');
  const status = document.getElementById('nfcStatus');
  let timer = null;
  button.addEventListener('click', () => {
    clearInterval(timer);
    let tries = 0;
    const maxTries = 20;
    status.textContent = 'Waiting for your NFC tag...';
    timer = setInterval(() => {
      if (tries >= maxTries) {
        clearInterval(timer);
        status.textContent = 'No tap was verified. Press "Wait for my tap" to try again.';
        return;
      }
      tries++;
      status.textContent = `Checking for your NFC tag (${tries}/${maxTries})...`;
      fetch(<?= json_encode($statusUrl) ?> + '?t=' + Date.now(), { credentials: 'same-origin' })
        .then(response => response.json())
        .then(data => {
          if (data.valid) {
            clearInterval(timer);
            status.textContent = 'NFC verified. Opening...';
            setTimeout(() => window.location.reload(), 500);
          }
        })
        .catch(() => {});
    }, 3000);
  });
})();
</script>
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
    $user = hr_one('SELECT password_hash FROM users WHERE user_id = ?', [(string) ($_SESSION['user_id'] ?? '')]);
    $password = (string) ($_POST['money_password'] ?? '');
    if ($password !== '' && $user && password_verify($password, $user['password_hash'])) {
        $_SESSION['amounts_revealed'] = true;
        app_audit('claims.amounts.reveal', ['description' => 'Showed claim amounts']);
        hr_flash('success', 'Amounts are shown until you hide them or sign out.');
    } else {
        hr_flash('danger', 'Incorrect password. Amounts stay hidden.');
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
