<?php
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../../app/Support/system/navigation.php';
session_start();
require_once __DIR__ . '/../../../app/Support/system/db.php';

/*
 * Set or reset a staff password from a one-time link.
 * Used by "Forgot password" and by the set-password link a new hire gets after HR1 Hire.
 */
$token = $_GET['token'] ?? '';
$message = '';
$messageType = '';
$linkValid = false;
$done = false;
$user_id = null;

if ($token !== '') {
    $row = hr_one("SELECT r.user_id, r.expires_at, u.username, u.is_active FROM password_resets r JOIN users u ON u.user_id = r.user_id WHERE r.token=?", [hash('sha256', (string) $token)]); // the database keeps only the hash
    if ($row && strtotime($row['expires_at']) >= time() && (int) $row['is_active']) {
        $linkValid = true;
        $user_id = $row['user_id'];
    }
}

if ($linkValid && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (!$newPassword || !$confirmPassword) {
        $message = "All fields are required.";
        $messageType = "error";
    } elseif ($newPassword !== $confirmPassword) {
        $message = "Passwords do not match.";
        $messageType = "error";
    } elseif (strlen($newPassword) < 8) {
        $message = "Password must be at least 8 characters long.";
        $messageType = "error";
    } else {
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);

        hr_exec("UPDATE users SET password_hash=? WHERE user_id=?", [$hash, (string) $user_id]);
        // The link was emailed, so the address is proven; a one-time password from HR is replaced too
        // (account invites: app/Support/shared/user-accounts.php).
        try {
            hr_exec("UPDATE users SET is_verified = 1, must_change_password = 0, temp_password_expires = NULL WHERE user_id = ?", [(string) $user_id]);
        } catch (Throwable $columnError) {
            hr_exec("UPDATE users SET is_verified = 1 WHERE user_id = ?", [(string) $user_id]); // before migration 20270103
        }

        // Whoever knew the old password is signed out everywhere, and "Remember me" stops (app/Support/system/login-security.php).
        require_once __DIR__ . '/../../../app/Support/system/login-security.php';
        app_auth_after_password_change(hr_db(), $user_id, false);

        // The link works once.
        hr_exec("DELETE FROM password_resets WHERE token=?", [hash('sha256', (string) $token)]);

        $message = "Your password has been saved. You can now sign in.";
        $messageType = "success";
        $done = true;
    }
}

$theme = ($_COOKIE['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
$inputClass = 'ui-input w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 text-black dark:text-white bg-white dark:bg-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth <?= $theme === 'dark' ? 'dark' : '' ?>">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>ATIERA — Set Password</title>
<link rel="icon" href="<?= app_url() ?>/picture/logo2.png">
<style>
  :root{ --gold:#d4af37; --ink:#0f172a; --card-bg:rgba(255,255,255,.95); --card-border:rgba(226,232,240,.9); }
  body{
    min-height:100svh; margin:0; color:var(--ink);
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(255,255,255,.18) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.08) 0, transparent 40%),
      linear-gradient(140deg, rgba(15,28,73,1) 50%, rgba(255,255,255,1) 50%);
  }
  html.dark body{
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(212,175,55,.08) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.12) 0, transparent 40%),
      linear-gradient(140deg, rgba(7,12,38,1) 50%, rgba(11,21,56,1) 50%);
    color:#e5e7eb;
  }
  .bg-watermark{ position:fixed; inset:0; z-index:-1; display:grid; place-items:center; pointer-events:none; }
  .bg-watermark img{ width:min(820px,70vw); max-height:68vh; object-fit:contain; opacity:.35; }
  html.dark .bg-watermark img{ opacity:.55; }
  .card{
    background:var(--card-bg); -webkit-backdrop-filter:blur(12px); backdrop-filter:blur(12px);
    border:1px solid var(--card-border); border-radius:18px; box-shadow:0 16px 48px rgba(2,6,23,.18);
  }
  html.dark .card{ background:rgba(17,24,39,.92); border-color:rgba(71,85,105,.55); box-shadow:0 16px 48px rgba(0,0,0,.5); }
  html.dark input:-webkit-autofill{ -webkit-box-shadow:0 0 0 1000px #0b1220 inset !important; -webkit-text-fill-color:#e5e7eb !important; }
  .pw-toggle{ font-size:.8rem; font-weight:600; }
  .pw-input{ padding-right:4rem !important; }
  .pw-rules{ list-style:none; padding-left:0; margin:0; }
  .pw-rules li + li{ margin-top:.25rem; }
  .pw-help{ min-height:1rem; }
</style>
<?php include __DIR__ . '/../../../resources/views/partials/assets.php'; ?>
</head>

<body class="grid md:grid-cols-2 gap-0 place-items-center p-6 md:p-10">

<div class="bg-watermark" aria-hidden="true">
  <img src="<?= app_url() ?>/picture/logo.png" alt="">
</div>

<section class="hidden md:flex w-full h-full items-center justify-center">
  <div class="max-w-lg text-white px-6">
    <img src="<?= app_url() ?>/picture/logo.png" alt="ATIERA" class="w-56 mb-6 drop-shadow-xl select-none" draggable="false">
    <h1 class="text-4xl font-extrabold leading-tight tracking-tight">
      ATIERA <span style="color:var(--gold)">HOTEL &amp; RESTAURANT</span>
    </h1>
    <p class="mt-4 text-white/90 text-lg">Secure • Fast • Intuitive</p>
  </div>
</section>

<main class="w-full max-w-md mx-auto">
<div class="card p-6 sm:p-8">

  <div class="flex items-center justify-between mb-2">
    <h1 class="text-xl font-bold text-slate-700 dark:text-slate-200 mb-0"><?= isset($_GET['invite']) ? 'Welcome to ATIERA' : 'Set your password' ?></h1>
    <button type="button" data-theme-toggle class="ui-button ui-button-secondary" aria-pressed="false" title="Toggle dark mode"><span data-theme-label>Dark mode</span></button>
  </div>

  <?php if ($linkValid && !$done && isset($_GET['invite'])): ?>
    <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Your username is <strong><?= htmlspecialchars((string) $row['username']) ?></strong>. Choose a password to finish setting up your account.</p>
  <?php endif; ?>
  <?php if (!$linkValid && !$done): ?>
    <div class="bg-red-100 dark:bg-red-900/30 border-red-300 dark:border-red-700 text-red-700 dark:text-red-300 p-3 rounded-xl mb-4 border" role="alert">
      This link has expired, was already used, or is not valid.
    </div>
    <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Request a new link with your registered email, or ask HR to send you a new one.</p>
    <a href="<?= app_url() ?>/shared/user/forgot-password.php" class="ui-button ui-button-primary w-full">Request a new link</a>

  <?php elseif ($done): ?>
    <div class="bg-green-100 dark:bg-green-900/30 border-green-300 dark:border-green-700 text-green-700 dark:text-green-300 p-3 rounded-xl mb-4 border" role="status">
      <?= htmlspecialchars($message) ?>
    </div>
    <a href="<?= app_url() ?>/index.php" class="ui-button ui-button-primary w-full">Go to sign in</a>

  <?php else: ?>
    <p class="text-sm text-gray-600 dark:text-gray-400 mb-5">Choose a password for your ATIERA staff account. Fields marked <span class="text-red-500">*</span> are required.</p>

    <?php if ($message): ?>
      <div class="bg-red-100 dark:bg-red-900/30 border-red-300 dark:border-red-700 text-red-700 dark:text-red-300 p-3 rounded-xl mb-4 border" role="alert">
        <?= htmlspecialchars($message) ?>
      </div>
    <?php endif; ?>

    <form method="POST" id="resetForm" novalidate>
      <label for="password" class="block text-gray-900 dark:text-gray-300 font-semibold mb-2">New password <span class="text-red-500" aria-hidden="true">*</span></label>
      <div class="relative mb-4">
        <input type="password" id="password" name="new_password" autocomplete="new-password" minlength="8" required
               aria-describedby="password-rules" class="<?= $inputClass ?> pw-input" placeholder="At least 8 characters">
        <button type="button" class="ui-field-action pw-toggle" data-pw-toggle="password" aria-label="Show password">Show</button>
      </div>

      <label for="confirm_password" class="block text-gray-900 dark:text-gray-300 font-semibold mb-2">Confirm password <span class="text-red-500" aria-hidden="true">*</span></label>
      <div class="relative mb-1">
        <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required
               aria-describedby="confirm-help" class="<?= $inputClass ?> pw-input" placeholder="Type it again">
        <button type="button" class="ui-field-action pw-toggle" data-pw-toggle="confirm_password" aria-label="Show password">Show</button>
      </div>
      <p id="confirm-help" class="text-xs pw-help mb-4 text-gray-500 dark:text-gray-400" aria-live="polite"></p>

      <div id="password-rules" class="ui-form-tip rounded-xl border p-4 mb-5">
        <p class="font-semibold mb-2 text-sm">Password requirements</p>
        <ul class="text-sm pw-rules">
          <li data-rule="length">○ At least 8 characters</li>
          <li data-rule="case">○ Uppercase and lowercase letters (recommended)</li>
          <li data-rule="number">○ At least one number (recommended)</li>
        </ul>
      </div>

      <button type="submit" class="ui-button ui-button-primary w-full">Save password</button>
    </form>
  <?php endif; ?>

  <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
    <a href="<?= app_url() ?>/index.php" class="block w-full text-center py-2 text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 font-medium">← Back to sign in</a>
  </div>
  <p class="text-xs text-center text-slate-500 dark:text-slate-400 mt-4">© <?= date('Y') ?> ATIERA Hotel &amp; Restaurant</p>
</div>
</main>

<script>
(function () {
  var pw = document.getElementById('password');
  var confirmInput = document.getElementById('confirm_password');
  var help = document.getElementById('confirm-help');
  if (!pw || !confirmInput) return;

  document.querySelectorAll('[data-pw-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      var input = document.getElementById(button.getAttribute('data-pw-toggle'));
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.textContent = show ? 'Hide' : 'Show';
      button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  var rules = {
    length: function (v) { return v.length >= 8; },
    'case': function (v) { return /[a-z]/.test(v) && /[A-Z]/.test(v); },
    number: function (v) { return /\d/.test(v); }
  };
  function check() {
    var value = pw.value;
    Object.keys(rules).forEach(function (key) {
      var item = document.querySelector('[data-rule="' + key + '"]');
      var ok = rules[key](value);
      item.textContent = (ok ? '✓ ' : '○ ') + item.textContent.replace(/^[✓○] /, '');
      item.style.color = ok ? '#16a34a' : '';
    });
    if (!confirmInput.value) { help.textContent = ''; confirmInput.removeAttribute('aria-invalid'); return; }
    var match = confirmInput.value === value;
    help.textContent = match ? 'Passwords match.' : 'Passwords do not match.';
    help.style.color = match ? '#16a34a' : '#dc2626';
    if (match) confirmInput.removeAttribute('aria-invalid'); else confirmInput.setAttribute('aria-invalid', 'true');
  }
  pw.addEventListener('input', check);
  confirmInput.addEventListener('input', check);

  document.getElementById('resetForm').addEventListener('submit', function (event) {
    check();
    if (pw.value.length < 8) { event.preventDefault(); pw.focus(); help.textContent = 'The password needs at least 8 characters.'; help.style.color = '#dc2626'; }
    else if (pw.value !== confirmInput.value) { event.preventDefault(); confirmInput.focus(); }
  });
})();
</script>
</body>
</html>
