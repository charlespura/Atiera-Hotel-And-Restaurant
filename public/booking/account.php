<?php
/** Optional guest account: verified email login and a private view of matching room and table requests. */
require_once __DIR__ . '/../../app/Support/system/audit-request.php';
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/booking.php';
header('Cache-Control: no-store, private');
header('Referrer-Policy: same-origin');

$accountUrl = app_url('/booking/account.php');
$homeUrl = app_url('/booking/index.php');
$action = hr_in('action');
$customer = booking_customer();

if (hr_is_post()) {
    hr_csrf_check();

    if ($action === 'register') {
        if (booking_rate_limited('customer_register', 5, 900)) {
            hr_flash('danger', 'Too many attempts. Please wait a few minutes.');
            hr_redirect($accountUrl . '?tab=register');
        }
        $first = mb_substr(trim(hr_in('first_name')), 0, 80);
        $last = mb_substr(trim(hr_in('last_name')), 0, 80);
        $email = mb_strtolower(trim(hr_in('email')));
        $phoneInput = trim(hr_in('phone'));
        $phone = $phoneInput === '' ? null : booking_mobile_normalize($phoneInput);
        $password = (string) ($_POST['password'] ?? '');
        $errors = [];
        if ($first === '' || $last === '') {
            $errors[] = 'Enter your first and last name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 128) {
            $errors[] = 'Enter a valid email address.';
        }
        if ($phoneInput !== '' && $phone === null) {
            $errors[] = 'Enter a mobile number such as 09171234567 or +639171234567 (+ and the country code if abroad), or leave it blank.';
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            $errors[] = 'Use a password between 8 and 72 bytes.';
        }
        if ($password !== (string) ($_POST['password_confirm'] ?? '')) {
            $errors[] = 'The two passwords do not match.';
        }
        if (empty($_POST['consent'])) {
            $errors[] = 'Please agree to how ATIERA uses your account and booking details.';
        }
        if (!$errors && hr_val('SELECT 1 FROM booking_customers WHERE email = ?', [$email])) {
            $errors[] = 'An account may already use that email. Sign in or reset its password.';
        }
        if ($errors) {
            foreach ($errors as $error) {
                hr_flash('danger', $error);
            }
            hr_redirect($accountUrl . '?tab=register');
        }

        $id = hr_uuid();
        try {
            hr_exec(
                'INSERT INTO booking_customers (customer_id, email, password_hash, first_name, last_name, phone, consent_accepted_at)
                     VALUES (?, ?, ?, ?, ?, ?, NOW())',
                [$id, $email, password_hash($password, PASSWORD_DEFAULT), $first, $last, $phone]
            );
        } catch (mysqli_sql_exception $error) {
            if ((int) $error->getCode() !== 1062) {
                throw $error;
            }
            hr_flash('danger', 'An account may already use that email. Sign in or reset its password.');
            hr_redirect($accountUrl . '?tab=register');
        }
        booking_customer_send_verification(['customer_id' => $id, 'email' => $email, 'first_name' => $first]);
        hr_flash('success', 'Your account is ready. Confirm your email address to open your booking dashboard.');
        hr_redirect($accountUrl . '?action=verify-pending');
    }

    if ($action === 'login') {
        if (booking_rate_limited('customer_login', 8, 600)) {
            hr_flash('danger', 'Too many sign-in attempts. Please wait a few minutes.');
            hr_redirect($accountUrl);
        }
        $email = mb_strtolower(trim(hr_in('email')));
        $account = hr_one('SELECT * FROM booking_customers WHERE email = ?', [$email]);
        if (!$account || !password_verify((string) ($_POST['password'] ?? ''), $account['password_hash'])) {
            hr_flash('danger', 'Email or password is incorrect.');
            hr_redirect($accountUrl);
        }
        if (empty($account['email_verified_at'])) {
            booking_customer_send_verification($account);
            hr_flash('warning', 'Confirm your email address before opening your booking dashboard. We sent a new verification link.');
            hr_redirect($accountUrl . '?action=verify-pending');
        }
        session_regenerate_id(true);
        $_SESSION['booking_customer_id'] = $account['customer_id'];
        $_SESSION['booking_customer_last_activity'] = time();
        hr_redirect($accountUrl);
    }

    if ($action === 'logout') {
        unset($_SESSION['booking_customer_id'], $_SESSION['booking_customer_last_activity']);
        session_regenerate_id(true);
        hr_flash('info', 'You are signed out. You can still book as a guest.');
        hr_redirect($accountUrl);
    }

    if ($action === 'verify') {
        $token = hr_in('token');
        $account = hr_one('SELECT customer_id FROM booking_customers WHERE verify_token_hash = ? AND verify_expires_at > NOW()', [hash('sha256', $token)]);
        if (!$account || hr_exec(
            'UPDATE booking_customers SET email_verified_at = NOW(), verify_token_hash = NULL, verify_expires_at = NULL
                                   WHERE customer_id = ? AND verify_token_hash = ? AND verify_expires_at > NOW()',
            [$account['customer_id'], hash('sha256', $token)]
        ) !== 1) {
            hr_flash('danger', 'This verification link is invalid or expired. Sign in to request another one.');
            hr_redirect($accountUrl);
        }
        session_regenerate_id(true);
        $_SESSION['booking_customer_id'] = $account['customer_id'];
        $_SESSION['booking_customer_last_activity'] = time();
        hr_flash('success', 'Your email is verified. Your bookings are ready to view.');
        hr_redirect($accountUrl);
    }

    if ($action === 'forgot') {
        if (booking_rate_limited('customer_forgot', 3, 900)) {
            hr_flash('danger', 'Too many reset requests. Please wait a few minutes.');
            hr_redirect($accountUrl . '?action=forgot');
        }
        $email = mb_strtolower(trim(hr_in('email')));
        $account = filter_var($email, FILTER_VALIDATE_EMAIL)
            ? hr_one('SELECT * FROM booking_customers WHERE email = ?', [$email])
            : null;
        // Unverified accounts get a reset link too: whoever set their password may not own the email
        // (someone could sign up with another person's address), so the owner chooses a new one here.
        if ($account) {
            $token = bin2hex(random_bytes(32));
            hr_exec(
                'UPDATE booking_customers SET reset_token_hash = ?, reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE customer_id = ?',
                [hash('sha256', $token), $account['customer_id']]
            );
            booking_customer_send_link(
                $email,
                'Reset your ATIERA guest account password',
                'Use this link within one hour to choose a new password. If you did not ask for this, ignore this email.',
                'Reset password',
                hr_absolute_url('/booking/account.php?action=reset&token=' . $token)
            );
        }
        hr_flash('success', 'If an account uses that email, we sent a password reset link. It works for one hour.');
        hr_redirect($accountUrl . '?action=forgot');
    }

    if ($action === 'reset') {
        $token = hr_in('token');
        $hash = hash('sha256', $token);
        $account = hr_one('SELECT customer_id FROM booking_customers WHERE reset_token_hash = ? AND reset_expires_at > NOW()', [$hash]);
        $password = (string) ($_POST['password'] ?? '');
        if (!$account) {
            hr_flash('danger', 'This reset link is invalid or expired. Request a new one.');
            hr_redirect($accountUrl . '?action=forgot');
        }
        if (strlen($password) < 8 || strlen($password) > 72 || $password !== (string) ($_POST['password_confirm'] ?? '')) {
            hr_flash('danger', strlen($password) < 8 || strlen($password) > 72 ? 'Use a password between 8 and 72 bytes.' : 'The two passwords do not match.');
            hr_redirect($accountUrl . '?action=reset&token=' . rawurlencode($token));
        }
        // The emailed link proves the guest owns the address, so it also verifies an unverified account.
        if (hr_exec(
            'UPDATE booking_customers SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                            email_verified_at = COALESCE(email_verified_at, NOW()), verify_token_hash = NULL, verify_expires_at = NULL
                      WHERE customer_id = ? AND reset_token_hash = ? AND reset_expires_at > NOW()',
            [password_hash($password, PASSWORD_DEFAULT), $account['customer_id'], $hash]
        ) !== 1) {
            hr_flash('danger', 'This reset link is invalid or expired. Request a new one.');
            hr_redirect($accountUrl . '?action=forgot');
        }
        session_regenerate_id(true);
        $_SESSION['booking_customer_id'] = $account['customer_id'];
        $_SESSION['booking_customer_last_activity'] = time();
        hr_flash('success', 'Your password was changed and you are signed in.');
        hr_redirect($accountUrl);
    }
}

$view = 'login';
$verifyToken = '';
$resetToken = '';
$resetValid = false;
if ($customer) {
    $view = 'dashboard';
} elseif ($action === 'verify-pending') {
    $view = 'verify-pending';
} elseif ($action === 'verify') {
    $verifyToken = hr_get('token');
    $view = $verifyToken !== '' && hr_val('SELECT 1 FROM booking_customers WHERE verify_token_hash = ? AND verify_expires_at > NOW()', [hash('sha256', $verifyToken)]) ? 'verify' : 'verify-invalid';
} elseif ($action === 'forgot') {
    $view = 'forgot';
} elseif ($action === 'reset') {
    $resetToken = hr_get('token');
    $resetValid = $resetToken !== '' && (bool) hr_val('SELECT 1 FROM booking_customers WHERE reset_token_hash = ? AND reset_expires_at > NOW()', [hash('sha256', $resetToken)]);
    $view = $resetValid ? 'reset' : 'reset-invalid';
} elseif (hr_get('tab') === 'register') {
    $view = 'register';
}

$rows = [];
if ($view === 'dashboard' && $customer) {
    foreach (hr_all("SELECT r.res_no AS ref, r.status, r.arrival, r.departure, r.stay_total, r.created_at, t.name AS place
                      FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id
                      JOIN hotel_room_types t ON t.type_id = r.type_id WHERE g.email = ?", [$customer['email']]) as $row) {
        $row['kind'] = 'Room';
        $row['when'] = $row['arrival'];
        $row['sort_time'] = strtotime($row['arrival']);
        $row['end_time'] = strtotime($row['departure']); // a stay in progress still counts as upcoming
        $rows[] = $row;
    }
    foreach (hr_all("SELECT b.booking_no AS ref, b.status, b.reserved_at, b.party_size, b.review_note, b.created_at, o.name AS place
                      FROM rest_table_bookings b JOIN rest_outlets o ON o.outlet_id = b.outlet_id WHERE b.email = ?", [$customer['email']]) as $row) {
        $row['kind'] = 'Table';
        $row['when'] = $row['reserved_at'];
        $row['sort_time'] = strtotime($row['reserved_at']);
        $row['end_time'] = $row['sort_time'];
        $rows[] = $row;
    }
    $todayStart = strtotime(date('Y-m-d'));
    usort($rows, static function (array $a, array $b) use ($todayStart): int {
        $aPast = $a['end_time'] < $todayStart;
        $bPast = $b['end_time'] < $todayStart;
        if ($aPast !== $bPast) {
            return $aPast <=> $bPast;
        }
        return $aPast ? $b['sort_time'] <=> $a['sort_time'] : $a['sort_time'] <=> $b['sort_time'];
    });
}

$titles = ['dashboard' => 'My bookings', 'register' => 'Create an account', 'verify-pending' => 'Verify your email', 'verify' => 'Verify your email', 'verify-invalid' => 'Verification link expired',
    'forgot' => 'Reset password', 'reset' => 'Choose a new password', 'reset-invalid' => 'Reset link expired', 'login' => 'Sign in'];
?>
<!DOCTYPE html>
<html lang="en">
<head><?php booking_head($titles[$view], 'Optional guest account for checking your ATIERA room and restaurant bookings.'); ?></head>
<body class="site">
<?php booking_open(); ?>

<?php if ($view === 'dashboard'): ?>
  <section class="site-wrap site-panel" style="max-width: 920px; margin: 48px auto 80px">
    <p class="site-eyebrow">My booking</p>
    <h1>Hello, <?= hr_e($customer['first_name']) ?>.</h1>
    <p class="site-muted">Room and table requests made with <strong><?= hr_e($customer['email']) ?></strong> appear here.</p>
    <form method="post" style="margin: 18px 0 30px"><?= hr_csrf_field() ?><input type="hidden" name="action" value="logout"><button class="ui-button ui-button-secondary site-btn" type="submit">Sign out</button></form>
    <?php if (!$rows): ?>
      <div class="site-result"><strong>No bookings yet</strong><span>When you request a room or table with this account, its status will appear here.</span></div>
      <p><a class="ui-button ui-button-primary site-btn" href="<?= hr_e($homeUrl) ?>#stay">Find a room</a></p>
    <?php else: ?>
      <h2>Your reservations</h2>
      <?php foreach ($rows as $row):
          $status = $row['status'];
          $label = match ($status) {
              'Request', 'Requested' => 'Waiting for confirmation',
              'Confirmed', 'Booked' => 'Confirmed',
              'Checked in' => 'In house',
              'Checked out', 'Seated' => 'Completed',
              'Cancelled' => $row['kind'] === 'Table' ? 'Not available' : 'Cancelled',
              default => $status,
          };
          $chip = in_array($status, ['Cancelled', 'No-show'], true) ? 'site-chip-off' : (in_array($status, ['Request', 'Requested'], true) ? 'site-chip-warn' : 'site-chip-ok');
          ?>
        <div class="site-result">
          <small><?= hr_e($row['kind']) ?> request · <?= hr_e($row['ref']) ?></small>
          <strong><?= hr_e($row['place']) ?></strong>
          <?php if ($row['kind'] === 'Room'): ?>
            <span><?= hr_date($row['arrival'], 'D, M j, Y') ?> to <?= hr_date($row['departure'], 'D, M j, Y') ?> · ₱<?= number_format((float) $row['stay_total'], 2) ?></span>
          <?php else: ?>
            <span><?= date('D, M j, Y · g:i A', strtotime($row['reserved_at'])) ?> · <?= (int) $row['party_size'] ?> guest(s)</span>
            <?php if ($status === 'Cancelled' && !empty($row['review_note'])): ?><small><?= hr_e($row['review_note']) ?></small><?php endif; ?>
          <?php endif; ?>
          <span class="site-chip <?= $chip ?>"><?= hr_e($label) ?></span>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
    <p class="site-muted site-small">Need to look up a guest booking made with another email? <a href="<?= hr_e($homeUrl . '?status=1') ?>">Use its reference number and email</a>.</p>
  </section>

<?php elseif ($view === 'verify'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">One last step</p><h1>Verify your email</h1>
    <p class="site-muted">Confirm that you own this email address before viewing bookings linked to it.</p>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="verify"><input type="hidden" name="token" value="<?= hr_e($verifyToken) ?>">
      <button class="ui-button ui-button-primary site-btn" type="submit">Verify email and continue</button>
    </form>
  </section>

<?php elseif ($view === 'verify-invalid' || $view === 'reset-invalid'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Link expired</p><h1>This link can’t be used</h1>
    <p class="site-muted">Sign in to request another verification email, or request a new password reset link.</p>
    <p class="site-actions"><a class="ui-button ui-button-primary site-btn" href="<?= hr_e($accountUrl) ?>">Sign in</a><a class="ui-button ui-button-secondary site-btn" href="<?= hr_e($accountUrl . '?action=forgot') ?>">Reset password</a></p>
  </section>

<?php elseif ($view === 'verify-pending'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Check your email</p><h1>Confirm your address to continue</h1>
    <p class="site-muted">Open the verification link we sent. It expires after 24 hours. If you already verified, sign in below.</p>
    <p><a class="ui-button ui-button-primary site-btn" href="<?= hr_e($accountUrl) ?>">Go to sign in</a></p>
  </section>

<?php elseif ($view === 'forgot'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Guest account</p><h1>Reset your password</h1>
    <p class="site-muted">Enter your account email. If it belongs to a verified account, we’ll send a reset link.</p>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="forgot">
      <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Send reset link</button>
    </form>
    <p class="site-muted site-small"><a href="<?= hr_e($accountUrl) ?>">Back to sign in</a></p>
  </section>

<?php elseif ($view === 'reset'): ?>
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Guest account</p><h1>Choose a new password</h1>
    <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="token" value="<?= hr_e($resetToken) ?>">
      <label class="site-field"><span>New password</span><input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
      <label class="site-field"><span>Confirm password</span><input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Save password</button>
    </form>
  </section>

<?php else: ?>
  <section class="site-wrap site-panel site-narrow">
    <?php if ($view === 'register'): ?>
      <p class="site-eyebrow">Optional guest account</p><h1>Create your account</h1>
      <p class="site-muted">See your room and restaurant requests together. You can still book without an account.</p>
      <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="register">
        <div class="site-row">
          <label class="site-field"><span>First name</span><input name="first_name" required maxlength="80" autocomplete="given-name"></label>
          <label class="site-field"><span>Last name</span><input name="last_name" required maxlength="80" autocomplete="family-name"></label>
        </div>
        <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
        <label class="site-field"><span>Mobile (optional)</span><input name="phone" <?= booking_mobile_attrs() ?>><small class="site-muted"><?= hr_e(BOOKING_MOBILE_HINT) ?></small></label>
        <label class="site-field"><span>Password</span><input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
        <label class="site-field"><span>Confirm password</span><input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label>
        <label class="site-check"><input type="checkbox" name="consent" value="1" required> <span>I agree that ATIERA uses my account and booking details to manage my reservations.</span></label>
        <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Create account</button>
      </form>
      <p class="site-muted site-small">Already have an account? <a href="<?= hr_e($accountUrl) ?>">Sign in</a>.</p>
    <?php else: ?>
      <p class="site-eyebrow">Welcome back</p><h1>Sign in to see your bookings</h1>
      <p class="site-muted">Use your verified email address to view room and table request updates.</p>
      <form method="post" class="site-form"><?= hr_csrf_field() ?><input type="hidden" name="action" value="login">
        <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
        <label class="site-field"><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
        <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Sign in</button>
      </form>
      <p class="site-muted site-small"><a href="<?= hr_e($accountUrl . '?action=forgot') ?>">Forgot password?</a> · New here? <a href="<?= hr_e($accountUrl . '?tab=register') ?>">Create an account</a>.</p>
      <p class="site-muted site-small">Booked as a guest? <a href="<?= hr_e($homeUrl . '?status=1') ?>">Check one booking with its reference and email</a>.</p>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php booking_close(); ?>
</body>
</html>
