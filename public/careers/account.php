<?php
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Hr1/Recruitment/careers.php';

$careersBase = app_url('/careers/');
$next = hr_in('next');
// Only return to a careers page on this site (prevents open redirects).
if (!preg_match('~^' . preg_quote($careersBase, '~') . '[A-Za-z0-9_-]+\.php(\?[A-Za-z0-9_=&%.-]*)?$~', $next)) {
    $next = app_url('/careers/my-applications.php');
}

function careers_send_verification(array $applicant): void
{
    $token = bin2hex(random_bytes(32));
    hr_exec(
        'UPDATE applicants SET verify_token_hash = ?, verify_expires_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE applicant_id = ?',
        [hash('sha256', $token), $applicant['applicant_id']]
    );
    $url = hr_absolute_url('/careers/account.php?action=verify&token=' . $token);
    hr_send_link_email(
        $applicant['email'],
        'Verify your ATIERA Careers account',
        'Hi ' . $applicant['first_name'] . ', please confirm your email address to finish creating your account.',
        'Verify email',
        $url
    );
}

$action = hr_in('action');

// Idle timer ping (see careers_idle_timer). careers.php already refreshed the activity time.
if ($action === 'keepalive' && !hr_is_post()) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['signedIn' => !empty($_SESSION['applicant_id'])]);
    exit;
}

if (hr_is_post()) {
    hr_csrf_check();

    if ($action === 'register') {
        $email = strtolower(hr_in('email'));
        $password = (string) ($_POST['password'] ?? '');
        $errors = [];
        if (careers_rate_limited('register', 5)) {
            $errors[] = 'Too many attempts. Please wait a few minutes.';
        }
        if (hr_in('first_name') === '' || hr_in('last_name') === '') {
            $errors[] = 'Enter your first and last name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        if (strlen($password) < 8) {
            $errors[] = 'Use a password with at least 8 characters.';
        }
        if ($password !== ($_POST['password_confirm'] ?? '')) {
            $errors[] = 'The two passwords do not match.';
        }
        if (empty($_POST['consent'])) {
            $errors[] = 'Please accept the privacy consent to continue.';
        }
        if (!$errors && hr_val('SELECT 1 FROM applicants WHERE email = ?', [$email])) {
            $errors[] = 'An account with this email already exists. Sign in instead.';
        }
        if ($errors) {
            foreach ($errors as $error) {
                hr_flash('danger', $error);
            }
            hr_redirect(app_url('/careers/account.php?tab=register'));
        }
        $id = hr_uuid();
        hr_exec(
            'INSERT INTO applicants (applicant_id, email, password_hash, first_name, middle_name, last_name, phone, consent_accepted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())',
            [$id, $email, password_hash($password, PASSWORD_DEFAULT), hr_in('first_name'), hr_in('middle_name') ?: null, hr_in('last_name'), hr_in('phone') ?: null]
        );
        careers_send_verification(['applicant_id' => $id, 'email' => $email, 'first_name' => hr_in('first_name')]);
        hr_flash('success', 'Account created. Check your email for the verification link.');
        hr_redirect(app_url('/careers/account.php?action=verify-pending'));
    }

    if ($action === 'login') {
        if (careers_rate_limited('login', 8)) {
            hr_flash('danger', 'Too many sign-in attempts. Please wait a few minutes.');
            hr_redirect(app_url('/careers/account.php'));
        }
        $applicant = hr_one('SELECT * FROM applicants WHERE email = ?', [strtolower(hr_in('email'))]);
        if (!$applicant || !password_verify((string) ($_POST['password'] ?? ''), $applicant['password_hash'])) {
            hr_flash('danger', 'Email or password is incorrect.');
            hr_redirect(app_url('/careers/account.php?next=' . rawurlencode($next)));
        }
        session_regenerate_id(true);
        $_SESSION['applicant_id'] = $applicant['applicant_id'];
        if (!$applicant['email_verified_at']) {
            hr_redirect(app_url('/careers/account.php?action=verify-pending'));
        }
        hr_redirect($next);
    }

    if ($action === 'resend') {
        $applicant = careers_applicant();
        if ($applicant && !$applicant['email_verified_at'] && !careers_rate_limited('resend', 3)) {
            careers_send_verification($applicant);
            hr_flash('success', 'A new verification link was sent.');
        }
        hr_redirect(app_url('/careers/account.php?action=verify-pending'));
    }

    if ($action === 'forgot') {
        // Same answer whether or not the email exists, so the form cannot be used to find accounts.
        if (careers_rate_limited('forgot', 3)) {
            hr_flash('danger', 'Too many reset requests. Please wait a few minutes.');
            hr_redirect(app_url('/careers/account.php?action=forgot'));
        }
        $applicant = hr_one('SELECT * FROM applicants WHERE email = ?', [strtolower(hr_in('email'))]);
        if ($applicant) {
            $token = bin2hex(random_bytes(32));
            hr_exec(
                'UPDATE applicants SET reset_token_hash = ?, reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE applicant_id = ?',
                [hash('sha256', $token), $applicant['applicant_id']]
            );
            hr_send_link_email(
                $applicant['email'],
                'Reset your ATIERA Careers password',
                'Hi ' . $applicant['first_name'] . ', use this link within 1 hour to choose a new password. If you did not ask for this, ignore this email.',
                'Choose a new password',
                hr_absolute_url('/careers/account.php?action=reset&token=' . $token)
            );
        }
        hr_flash('success', 'If an account uses that email, we sent a link to reset the password. It works for 1 hour.');
        hr_redirect(app_url('/careers/account.php'));
    }

    if ($action === 'reset') {
        $applicant = hr_one('SELECT * FROM applicants WHERE reset_token_hash = ? AND reset_expires_at > NOW()', [hash('sha256', hr_in('token'))]);
        if (!$applicant) {
            hr_flash('danger', 'This reset link is invalid or expired. Ask for a new one.');
            hr_redirect(app_url('/careers/account.php?action=forgot'));
        }
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 8 || $password !== ($_POST['password_confirm'] ?? '')) {
            hr_flash('danger', strlen($password) < 8 ? 'Use a password with at least 8 characters.' : 'The two passwords do not match.');
            hr_redirect(app_url('/careers/account.php?action=reset&token=' . rawurlencode(hr_in('token'))));
        }
        // The link proves the applicant owns the email, so it also counts as email verification.
        hr_exec(
            'UPDATE applicants SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                        email_verified_at = COALESCE(email_verified_at, NOW()) WHERE applicant_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $applicant['applicant_id']]
        );
        session_regenerate_id(true);
        $_SESSION['applicant_id'] = $applicant['applicant_id'];
        hr_flash('success', 'Your password was changed and you are signed in.');
        hr_redirect(app_url('/careers/my-applications.php'));
    }

    if ($action === 'logout') {
        // Already signed out (session timed out on the server): careers.php has shown the message.
        $wasSignedIn = !empty($_SESSION['applicant_id']);
        unset($_SESSION['applicant_id'], $_SESSION['careers_last_activity']);
        session_regenerate_id(true);
        if ($wasSignedIn) {
            hr_flash('info', hr_in('reason') === 'idle'
                ? 'You were signed out after ' . intdiv(CAREERS_IDLE_SECONDS, 60) . ' minutes without activity. Sign in again to continue.'
                : 'You are signed out.');
        }
        // After an idle sign-out, signing in again returns to the page the applicant was on.
        hr_redirect(hr_in('reason') === 'idle'
            ? app_url('/careers/account.php?next=' . rawurlencode($next))
            : app_url('/careers/index.php'));
    }
}

if ($action === 'verify') {
    $hash = hash('sha256', hr_get('token'));
    $applicant = hr_one('SELECT * FROM applicants WHERE verify_token_hash = ? AND verify_expires_at > NOW()', [$hash]);
    if (!$applicant) {
        hr_flash('danger', 'This verification link is invalid or expired. Sign in to get a new one.');
        hr_redirect(app_url('/careers/account.php'));
    }
    hr_exec('UPDATE applicants SET email_verified_at = NOW(), verify_token_hash = NULL, verify_expires_at = NULL WHERE applicant_id = ?', [$applicant['applicant_id']]);
    session_regenerate_id(true);
    $_SESSION['applicant_id'] = $applicant['applicant_id'];
    hr_flash('success', 'Email verified. You can now apply for jobs.');
    hr_redirect(app_url('/careers/index.php'));
}

$applicant = careers_applicant();
if ($applicant && $applicant['email_verified_at'] && !in_array($action, ['verify-pending', 'reset'], true)) {
    hr_redirect($next);
}
$tab = hr_get('tab') === 'register' ? 'register' : 'login';
$resetToken = $action === 'reset' ? hr_get('token') : '';
$resetValid = $resetToken !== '' && hr_val('SELECT 1 FROM applicants WHERE reset_token_hash = ? AND reset_expires_at > NOW()', [hash('sha256', $resetToken)]);
?>
<!DOCTYPE html>
<html lang="en">
<head><?php careers_head($action === 'forgot' ? 'Forgot password' : ($action === 'reset' ? 'Reset password' : ($tab === 'register' ? 'Create an account' : 'Sign in'))); ?></head>
<body class="careers-body">
<?php careers_open(); ?>

<?php if ($action === 'forgot'): ?>
  <div class="hr-card careers-narrow" style="max-width:480px">
    <h1 class="hr-card-title">Forgot your password?</h1>
    <p class="hr-muted" style="margin-top:0">Enter the email you registered with. We'll send a link to choose a new password.</p>
    <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="forgot">
      <label class="hr-field"><span>Email</span><input type="email" name="email" required autocomplete="email"></label>
      <div><button class="ui-button ui-button-primary" type="submit">Send reset link</button></div>
      <p class="hr-muted" style="margin:0"><a class="hr-link" href="<?= hr_e(app_url('/careers/account.php')) ?>">Back to sign in</a></p>
    </form>
  </div>
<?php elseif ($action === 'reset'): ?>
  <div class="hr-card careers-narrow" style="max-width:480px">
    <h1 class="hr-card-title">Choose a new password</h1>
    <?php if ($resetValid): ?>
      <form method="post" class="hr-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="token" value="<?= hr_e($resetToken) ?>">
        <label class="hr-field"><span>New password</span><input type="password" name="password" minlength="8" required autocomplete="new-password"><small class="hr-muted">At least 8 characters.</small></label>
        <label class="hr-field"><span>Confirm new password</span><input type="password" name="password_confirm" minlength="8" required autocomplete="new-password"></label>
        <div><button class="ui-button ui-button-primary" type="submit">Save password</button></div>
      </form>
    <?php else: ?>
      <p>This reset link is invalid or has expired.</p>
      <a class="ui-button ui-button-secondary" href="<?= hr_e(app_url('/careers/account.php?action=forgot')) ?>">Send a new link</a>
    <?php endif; ?>
  </div>
<?php elseif ($action === 'verify-pending' && $applicant && !$applicant['email_verified_at']): ?>
  <div class="hr-card careers-narrow" style="max-width:560px;text-align:center">
    <i data-lucide="mail-check" style="width:40px;height:40px;color:var(--accent)"></i>
    <h1 class="hr-card-title" style="justify-content:center;margin-top:10px">Verify your email</h1>
    <p>We sent a verification link to <strong><?= hr_e($applicant['email']) ?></strong>. Open it to activate your account, then come back to apply.</p>
    <form method="post" class="hr-actions" style="margin-top:14px;justify-content:center">
      <?= hr_csrf_field() ?><input type="hidden" name="action" value="resend">
      <button class="ui-button ui-button-secondary" type="submit">Send a new link</button>
    </form>
  </div>
<?php else: $tabUrl = static fn (string $t) => app_url('/careers/account.php') . '?' . http_build_query(array_filter(['tab' => $t === 'register' ? 'register' : '', 'next' => hr_in('next')])); ?>
  <div class="cj-auth">
    <aside class="cj-auth-side">
      <h1>Your career at ATIERA starts here</h1>
      <p>One free account lets you apply for any open job and follow every step.</p>
      <ul>
        <li><i data-lucide="send"></i>Apply in minutes with your resume</li>
        <li><i data-lucide="list-checks"></i>See your status from screening to first day</li>
        <li><i data-lucide="calendar-check"></i>Get interview schedules and job offers online</li>
        <li><i data-lucide="file-up"></i>Upload your requirements when you're hired</li>
      </ul>
    </aside>
    <section class="cj-auth-main">
      <nav class="cj-tabs" aria-label="Account">
        <a href="<?= hr_e($tabUrl('login')) ?>"<?= $tab === 'login' ? ' aria-current="page"' : '' ?>>Sign in</a>
        <a href="<?= hr_e($tabUrl('register')) ?>"<?= $tab === 'register' ? ' aria-current="page"' : '' ?>>Create account</a>
      </nav>
      <?php if ($tab === 'login'): ?>
        <h2 class="hr-card-title">Welcome back</h2>
        <form method="post" class="hr-form">
          <?= hr_csrf_field() ?><input type="hidden" name="action" value="login"><input type="hidden" name="next" value="<?= hr_e($next) ?>">
          <label class="hr-field"><span>Email</span><input type="email" name="email" required autocomplete="email"></label>
          <label class="hr-field"><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
          <div><button class="ui-button ui-button-primary" type="submit">Sign in</button></div>
          <p class="hr-muted" style="margin:0"><a class="hr-link" href="<?= hr_e(app_url('/careers/account.php?action=forgot')) ?>">Forgot password?</a> · New here? <a class="hr-link" href="<?= hr_e($tabUrl('register')) ?>">Create a free account</a></p>
        </form>
      <?php else: ?>
        <h2 class="hr-card-title">Create an applicant account</h2>
        <form method="post" class="hr-form">
          <p class="careers-required-note">Fields marked <b>*</b> are required.</p>
          <?= hr_csrf_field() ?><input type="hidden" name="action" value="register">
          <div class="hr-form-row">
            <label class="hr-field"><span>First name</span><input name="first_name" required maxlength="64" autocomplete="given-name"></label>
            <label class="hr-field"><span>Last name</span><input name="last_name" required maxlength="64" autocomplete="family-name"></label>
          </div>
          <label class="hr-field"><span>Middle name (optional)</span><input name="middle_name" maxlength="64" autocomplete="additional-name"></label>
          <div class="hr-form-row">
            <label class="hr-field"><span>Email</span><input type="email" name="email" required autocomplete="email"></label>
            <label class="hr-field"><span>Mobile number (optional)</span><input name="phone" maxlength="32" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX"></label>
          </div>
          <div class="hr-form-row">
            <label class="hr-field"><span>Password</span><input type="password" name="password" minlength="8" required autocomplete="new-password"><small class="hr-muted">At least 8 characters.</small></label>
            <label class="hr-field"><span>Confirm password</span><input type="password" name="password_confirm" minlength="8" required autocomplete="new-password"></label>
          </div>
          <label class="hr-check"><input type="checkbox" name="consent" value="1" required>
            <span>I agree that ATIERA may process my personal data for recruitment under the Data Privacy Act of 2012 (RA 10173).
              Applications that are not hired are deleted after 1 year.</span></label>
          <div><button class="ui-button ui-button-primary" type="submit">Create account</button></div>
          <p class="hr-muted" style="margin:0">Already have an account? <a class="hr-link" href="<?= hr_e($tabUrl('login')) ?>">Sign in</a></p>
        </form>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<?php careers_close(); ?>
<script>if (window.lucide) { lucide.createIcons(); }</script>
</body>
</html>
