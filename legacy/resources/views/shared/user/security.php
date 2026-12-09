<?php
/**
 * shared/user/security.php, drawn by app/Http/Controllers/Shared/User/SecurityController.php.
 *
 * Values from the controller: $currentDevice, $devices, $forced, $isDemo, $managerPinSet, $newCodes, $otpauth, $passkeys, $ready, $recent, $recoveryLeft, $requiredRoles, $sessions, $settingUp, $thisSession, $twoFactorOn, $user.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head><?php hr_head('Sign-in & security'); ?></head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Sign-in & security'); ?>

<?php if (hr_can('pos.supervise') || hr_can('frontdesk.supervise')): ?>
<section class="hr-card" id="manager-pin">
  <div class="hr-card-title">Manager override PIN <small><?= $managerPinSet ? 'Set' : 'Not set' ?></small></div>
  <p class="hr-muted">Cashiers and front-desk staff can ask you to approve a void, discount or refund without signing in as you. Your PIN is saved as a one-way hash.</p>
  <form method="post" class="hr-inline-form" data-step-up="set a manager PIN"><?= hr_csrf_field() ?><input type="hidden" name="action" value="manager_pin_set">
    <label class="hr-field"><span>New six-digit PIN</span><input type="password" name="manager_pin" inputmode="numeric" autocomplete="new-password" maxlength="6" pattern="[0-9]{6}" required></label>
    <button class="ui-button ui-button-primary" type="submit">Save PIN</button>
  </form>
</section>
<?php endif; ?>

<?php if (!$ready): ?>
  <div class="hr-alert hr-alert-warning">Sign-in security is not installed yet. An administrator must import <code>database/migrations/20261207_login_security.sql</code>.</div>
<?php endif; ?>
<?php if ($forced): ?>
  <div class="hr-alert hr-alert-warning" role="alert"><strong>Set up two-factor authentication to continue.</strong>
    Your role (<?= hr_e(implode(', ', (array) $_SESSION['must_setup_2fa'])) ?>) controls accounts, pay or company money, so it must use an authenticator app.
    The rest of the system opens once it is on.</div>
<?php endif; ?>

<?php if ($newCodes): ?>
<section class="hr-card" id="recovery-codes">
  <div class="hr-card-title">Your recovery codes <small>Shown once. Each works one time if you lose your phone.</small></div>
  <ul id="recoveryCodesList" style="columns:2;font-family:ui-monospace,monospace;font-size:15px;line-height:1.9;margin:0 0 12px;padding-left:20px">
    <?php foreach ($newCodes as $code): ?><li><?= hr_e($code) ?></li><?php endforeach; ?>
  </ul>
  <div class="hr-actions">
    <button type="button" class="ui-button ui-button-secondary" data-recovery="copy"><i data-lucide="copy"></i>Copy</button>
    <button type="button" class="ui-button ui-button-secondary" data-recovery="download"><i data-lucide="download"></i>Download</button>
  </div>
  <p class="hr-muted">Keep them somewhere safe and private, away from your phone (a printed sheet or a password manager).</p>
</section>
<?php endif; ?>

<section class="hr-card" id="two-factor">
  <div class="hr-card-title">Two-factor authentication
    <small><?= $twoFactorOn ? 'On' : 'Off' ?><?= $requiredRoles ? ' · required for ' . hr_e(implode(', ', $requiredRoles)) : '' ?></small></div>
  <?php if ($twoFactorOn): ?>
    <p><span class="hr-badge hr-badge-success">On</span> Signing in with your password also asks for a code from your authenticator app.
       Recovery codes left: <strong><?= $recoveryLeft ?></strong> of 10.</p>
    <div class="hr-split hr-split-form">
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="2fa_recovery">
        <label class="hr-field"><span>Current authenticator code</span><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required></label>
        <button class="ui-button ui-button-secondary" type="submit">Make new recovery codes</button>
      </form>
      <?php if (!$requiredRoles): ?>
      <form method="post" class="hr-form" data-step-up="turn off two-factor authentication"><?= hr_csrf_field() ?><input type="hidden" name="action" value="2fa_disable">
        <label class="hr-field"><span>Current code or a recovery code</span><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6-digit code"></label>
        <label class="hr-field"><span>…or a recovery code</span><input name="recovery_code" autocomplete="off" placeholder="ab12cd34-ef56"></label>
        <button class="ui-button ui-button-danger" type="submit" data-ui-confirm="Turn off two-factor authentication?" data-ui-confirm-message="Your account will be protected by your password only, and your recovery codes are deleted." data-ui-confirm-accept="Turn off">Turn off 2FA</button>
      </form>
      <?php endif; ?>
    </div>
  <?php elseif ($settingUp): ?>
    <ol style="padding-left:20px;line-height:1.8">
      <li>Install an authenticator app (Google Authenticator, Microsoft Authenticator, Authy or 1Password).</li>
      <li>In the app, add an account and scan this QR code.</li>
      <li>Type the 6-digit code the app shows.</li>
    </ol>
    <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start">
      <div id="totpQr" data-otpauth="<?= hr_e($otpauth) ?>" style="background:#fff;padding:10px;border-radius:12px;border:1px solid var(--border);width:220px;height:220px"></div>
      <div style="flex:1;min-width:240px">
        <p class="hr-muted">Can't scan? Type this key in the app instead (time-based, 6 digits):</p>
        <p><code style="font-size:15px;letter-spacing:.08em;word-break:break-all"><?= hr_e(trim(chunk_split((string) $user['two_factor_secret'], 4, ' '))) ?></code></p>
        <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="2fa_confirm">
          <label class="hr-field"><span>6-digit code from the app</span><input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus></label>
          <button class="ui-button ui-button-primary" type="submit">Turn on 2FA</button>
        </form>
        <form method="post" class="hr-inline-form" style="margin-top:8px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="2fa_cancel"><button class="ui-action" type="submit">Cancel setup</button></form>
      </div>
    </div>
  <?php elseif ($isDemo): ?>
    <p class="hr-muted">This is a shared training account: everyone who tries the system signs in with it, so two-factor authentication
       stays off (one visitor's phone would lock out everyone else). Real staff accounts can turn it on here.</p>
  <?php else: ?>
    <p>Add a second step to your sign-in: after your password, a 6-digit code from an authenticator app on your phone.
       Someone who learns your password still cannot get in.</p>
    <form method="post"><?= hr_csrf_field() ?><input type="hidden" name="action" value="2fa_start">
      <button class="ui-button ui-button-primary" type="submit"<?= $ready ? '' : ' disabled' ?>><i data-lucide="shield-check"></i>Set up 2FA</button></form>
  <?php endif; ?>
</section>

<section class="hr-card" id="passkeys">
  <div class="hr-card-title">Passkeys <small>Sign in with Face ID, Touch ID, Windows Hello, your phone's screen lock or a security key: no password, no code</small></div>
  <?php if ($passkeys): ?>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Name</th><th>Added</th><th>Last used</th><th></th></tr></thead><tbody>
  <?php foreach ($passkeys as $passkey): ?>
    <tr>
      <td data-label="Name"><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="passkey_rename"><input type="hidden" name="passkey_id" value="<?= hr_e($passkey['passkey_id']) ?>">
        <input class="hr-input" name="name" value="<?= hr_e($passkey['name']) ?>" maxlength="80" aria-label="Passkey name"><button class="ui-action" type="submit">Rename</button></form></td>
      <td data-label="Added"><?= hr_e(hr_datetime($passkey['created_at'])) ?></td>
      <td data-label="Last used"><?= $passkey['last_used_at'] ? hr_e(hr_datetime($passkey['last_used_at'])) : 'Never' ?></td>
      <td data-label=""><form method="post" class="hr-inline-form" data-step-up="remove a passkey"><?= hr_csrf_field() ?><input type="hidden" name="action" value="passkey_delete"><input type="hidden" name="passkey_id" value="<?= hr_e($passkey['passkey_id']) ?>">
        <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove this passkey?" data-ui-confirm-message="It will no longer sign in to your account." data-ui-confirm-accept="Remove">Remove</button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?>
    <p class="hr-muted">No passkeys yet.</p>
  <?php endif; ?>
  <form id="passkeyAdd" class="hr-form" style="max-width:520px;margin-top:12px" hidden>
    <label class="hr-field"><span>Name for this passkey</span><input id="passkeyName" maxlength="80" value="<?= hr_e(app_auth_device_label()) ?>"></label>
    <label class="hr-field"><span>Your password (to confirm it's you)</span><input id="passkeyPassword" type="password" autocomplete="current-password" required></label>
    <button class="ui-button ui-button-primary" type="submit"<?= $ready ? '' : ' disabled' ?>><i data-lucide="key-round"></i>Add a passkey</button>
    <p id="passkeyStatus" class="hr-muted" role="status"></p>
  </form>
  <p id="passkeyUnsupported" class="hr-muted" hidden>This browser cannot create passkeys. Try Chrome, Safari or Edge on a phone or a computer with a fingerprint reader, face unlock or a security key.</p>
</section>

<section class="hr-card" id="sessions">
  <div class="hr-card-title">Where you're signed in <small>Active in the last <?= app_idle_minutes() ?> minutes</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Browser</th><th>IP address</th><th>Signed in</th><th>Last active</th><th></th></tr></thead><tbody>
  <?php foreach ($sessions as $session): $isThis = hash_equals($session['session_hash'], $thisSession); ?>
    <tr>
      <td data-label="Browser"><strong><?= hr_e($session['label']) ?></strong><?= $isThis ? ' <span class="hr-badge hr-badge-success">This browser</span>' : '' ?><br><small class="hr-muted">with <?= hr_e($session['method']) ?></small></td>
      <td data-label="IP address"><?= hr_e($session['ip_address']) ?></td>
      <td data-label="Signed in"><?= hr_e(hr_datetime($session['created_at'])) ?></td>
      <td data-label="Last active"><?= hr_e(hr_datetime($session['last_seen_at'])) ?></td>
      <td data-label=""><?php if (!$isThis): ?><form method="post" class="hr-inline-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="session_end"><input type="hidden" name="session" value="<?= hr_e($session['session_hash']) ?>">
        <button class="ui-action ui-action-delete" type="submit">Sign out</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$sessions): ?><?= hr_empty(5, 'No active sessions.') ?><?php endif; ?>
  </tbody></table></div>
  <?php if (count($sessions) > 1): ?>
  <form method="post" style="margin-top:12px" data-step-up="sign out other sessions"><?= hr_csrf_field() ?><input type="hidden" name="action" value="sessions_end_others">
    <button class="ui-button ui-button-secondary" type="submit" data-ui-confirm="Sign out all other sessions?" data-ui-confirm-message="Every other browser goes back to the sign-in page. This one stays signed in." data-ui-confirm-accept="Sign them out"><i data-lucide="log-out"></i>Sign out all other sessions</button></form>
  <?php endif; ?>
</section>

<section class="hr-card" id="devices">
  <div class="hr-card-title">Trusted browsers <small>They skip the email code for <?= APP_AUTH_DEVICE_DAYS ?> days. "Remembered" ones also keep you signed in.</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>Browser</th><th>IP address</th><th>Last used</th><th>Trusted until</th><th></th></tr></thead><tbody>
  <?php foreach ($devices as $device): $isThis = $currentDevice && $currentDevice['device_id'] === $device['device_id']; ?>
    <tr>
      <td data-label="Browser"><strong><?= hr_e($device['label']) ?></strong><?= $isThis ? ' <span class="hr-badge hr-badge-success">This browser</span>' : '' ?><?= $device['remembered'] ? ' <span class="hr-badge hr-badge-info">Remembered</span>' : '' ?></td>
      <td data-label="IP address"><?= hr_e($device['ip_address']) ?></td>
      <td data-label="Last used"><?= hr_e(hr_datetime($device['last_used_at'] ?: $device['created_at'])) ?></td>
      <td data-label="Trusted until"><?= hr_e(hr_date($device['trusted_until'])) ?></td>
      <td data-label=""><form method="post" class="hr-inline-form" data-step-up="remove a trusted browser"><?= hr_csrf_field() ?><input type="hidden" name="action" value="device_remove"><input type="hidden" name="device" value="<?= hr_e($device['device_id']) ?>">
        <button class="ui-action ui-action-delete" type="submit" data-ui-confirm="Remove this browser?" data-ui-confirm-message="It is signed out, forgets &quot;Remember me&quot; and needs an email code next time." data-ui-confirm-accept="Remove">Remove</button></form></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$devices): ?><?= hr_empty(5, 'No trusted browsers.') ?><?php endif; ?>
  </tbody></table></div>
</section>

<section class="hr-card" id="recent">
  <div class="hr-card-title">Recent sign-ins <small>The last 10 attempts on your account</small></div>
  <div class="ui-table-scroll"><table class="ui-table"><thead><tr><th>When</th><th>Browser</th><th>IP address</th><th>Result</th></tr></thead><tbody>
  <?php foreach ($recent as $login): ?>
    <tr>
      <td data-label="When"><?= hr_e(hr_datetime($login['login_time'])) ?></td>
      <td data-label="Browser"><?= hr_e(app_auth_device_label((string) $login['user_agent'])) ?></td>
      <td data-label="IP address"><?= hr_e($login['ip_address']) ?></td>
      <td data-label="Result"><?= $login['login_status'] === 'SUCCESS' ? '<span class="hr-badge hr-badge-success">Signed in</span>'
          : ($login['login_status'] === 'NOT_VERIFIED' ? '<span class="hr-badge hr-badge-warning">Email not verified</span>' : '<span class="hr-badge hr-badge-danger">Wrong password</span>') ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$recent): ?><?= hr_empty(4, 'No sign-ins yet.') ?><?php endif; ?>
  </tbody></table></div>
  <p class="hr-muted">Something you don't recognize? Sign out the other sessions above and <a class="hr-link" href="<?= hr_e(app_url('/shared/user/change-password.php')) ?>">change your password</a>.</p>
</section>

<script src="<?= hr_e(app_url('/assets/vendor/qrcode/qrcode-generator.js')) ?>"></script>
<script src="<?= hr_e(app_url('/assets/js/passkeys.js')) ?>?v=<?= filemtime(app_public_path('assets/js/passkeys.js')) ?>"></script>
<script>
(function () {
  // Authenticator QR, drawn here: the 2FA secret is never sent to another website.
  const qrBox = document.getElementById('totpQr');
  if (qrBox && window.qrcode) {
    const qr = qrcode(0, 'M');
    qr.addData(qrBox.dataset.otpauth);
    qr.make();
    qrBox.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 1, scalable: true, alt: 'Authenticator app QR code' });
    const svg = qrBox.querySelector('svg');
    if (svg) { svg.style.width = '100%'; svg.style.height = '100%'; }
  }

  // Recovery codes: copy or download, shown once.
  document.querySelectorAll('[data-recovery]').forEach(button => button.addEventListener('click', () => {
    const text = Array.from(document.querySelectorAll('#recoveryCodesList li')).map(li => li.textContent.trim()).join('\n');
    if (button.dataset.recovery === 'copy') {
      navigator.clipboard.writeText(text).then(() => { button.lastChild.textContent = 'Copied'; });
    } else {
      const link = document.createElement('a');
      link.href = URL.createObjectURL(new Blob(['ATIERA recovery codes (each works once)\n\n' + text + '\n'], { type: 'text/plain' }));
      link.download = 'atiera-recovery-codes.txt';
      link.click();
      URL.revokeObjectURL(link.href);
    }
  }));

  // Add a passkey (assets/js/passkeys.js, shared/user/passkey-register.php).
  const form = document.getElementById('passkeyAdd');
  if (!form) return;
  if (!window.AtieraPasskeys || !AtieraPasskeys.supported()) {
    document.getElementById('passkeyUnsupported').hidden = false;
    return;
  }
  form.hidden = false;
  const status = document.getElementById('passkeyStatus');
  const token = document.querySelector('meta[name="csrf-token"]').content;
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    status.textContent = 'Follow the prompt on your device…';
    try {
      const password = document.getElementById('passkeyPassword');
      await AtieraPasskeys.register(<?= json_encode(app_url('/shared/user/passkey-register.php')) ?>, token, document.getElementById('passkeyName').value, { password: password.value });
      password.value = '';
      status.textContent = 'Passkey added.';
      window.location.reload();
    } catch (error) {
      status.textContent = AtieraPasskeys.message(error);
      button.disabled = false;
    }
  });
})();
</script>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
