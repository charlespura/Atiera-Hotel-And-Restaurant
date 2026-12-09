<?php

/**
 * Public guest website (/booking/): guests are NOT staff users. Separate session name, no sidebar, no RBAC,
 * and its own look (public/assets/css/site.css, "Hearth": charcoal and gold like the ATIERA flame, with a
 * warm ivory light version). Only the shared theme script is loaded from the staff app.
 */
require_once __DIR__ . '/site.php';
if (session_status() === PHP_SESSION_NONE) {
    session_name('ATIERA_BOOKING');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    session_start();
}

/** Simple rate limit per session: $max attempts per $seconds for $key. */
function booking_rate_limited(string $key, int $max = 5, int $seconds = 600): bool
{
    // Per browser session (the visitor's own count) and per IP address in the database (app/System/rate-limit.php):
    // a script that drops its cookie gets a new session every time, but not a new address. Many guests can share
    // one address (hotel Wi-Fi), so the address may make four times as many attempts.
    require_once dirname(__DIR__, 2) . '/System/rate-limit.php';
    $now = time();
    $hits = array_filter($_SESSION['rate'][$key] ?? [], static fn ($t) => $t > $now - $seconds);
    $hits[] = $now;
    $_SESSION['rate'][$key] = $hits;
    return count($hits) > $max || app_rate_limited('booking_' . $key, $max * 4, $seconds);
}

const BOOKING_MOBILE_HINT = 'Philippine mobile (09171234567 or +639171234567), or + and the country code for a number abroad.';

/**
 * Guest mobile number in international format, or null when it is not valid.
 * Philippine mobiles: 09XXXXXXXXX or +639XXXXXXXXX, both saved as +639XXXXXXXXX.
 * Numbers abroad: + and 8 to 15 digits (E.164). Spaces, dashes, dots and brackets are ignored.
 */
function booking_mobile_normalize(string $phone): ?string
{
    $phone = preg_replace('/[\s\-().]/', '', $phone);
    if (preg_match('/^09\d{9}$/D', $phone)) {
        return '+63' . substr($phone, 1);
    }
    if (str_starts_with($phone, '+63')) {
        return preg_match('/^\+639\d{9}$/D', $phone) ? $phone : null;
    }
    return preg_match('/^\+[1-9]\d{7,14}$/D', $phone) ? $phone : null;
}

/** Attributes shared by every guest mobile field; the server re-checks with booking_mobile_normalize(). */
function booking_mobile_attrs(): string
{
    return 'type="tel" maxlength="16" pattern="09[0-9]{9}|\+639[0-9]{9}|\+(?!63)[1-9][0-9]{7,14}"'
        . ' title="' . hr_e(BOOKING_MOBILE_HINT) . '" placeholder="09171234567" autocomplete="tel" inputmode="tel" data-mobile';
}

/** A verified guest account in the public booking session. Signed-in sessions expire after 30 minutes idle. */
function booking_customer(): ?array
{
    $id = $_SESSION['booking_customer_id'] ?? null;
    if (!is_string($id) || $id === '') {
        return null;
    }

    if (time() - (int) ($_SESSION['booking_customer_last_activity'] ?? time()) > 1800) {
        unset($_SESSION['booking_customer_id'], $_SESSION['booking_customer_last_activity']);
        session_regenerate_id(true);
        hr_flash('info', 'You were signed out after 30 minutes without activity. Sign in again to continue.');
        return null;
    }

    $customer = hr_one('SELECT customer_id, email, first_name, last_name, phone, email_verified_at FROM booking_customers WHERE customer_id = ?', [$id]);
    if (!$customer || empty($customer['email_verified_at'])) {
        unset($_SESSION['booking_customer_id'], $_SESSION['booking_customer_last_activity']);
        return null;
    }
    $_SESSION['booking_customer_last_activity'] = time();
    return $customer;
}

/** Send a single-use email verification link for a guest account. */
function booking_customer_send_verification(array $customer): void
{
    $token = bin2hex(random_bytes(32));
    hr_exec(
        'UPDATE booking_customers SET verify_token_hash = ?, verify_expires_at = DATE_ADD(NOW(), INTERVAL 1 DAY) WHERE customer_id = ?',
        [hash('sha256', $token), $customer['customer_id']]
    );
    $url = hr_absolute_url('/booking/account.php?action=verify&token=' . $token);
    booking_customer_send_link(
        $customer['email'],
        'Verify your ATIERA guest account',
        'Hi ' . $customer['first_name'] . ', confirm your email address to finish creating your guest account. If you did not create this account, ignore this email.',
        'Verify email',
        $url
    );
}

/** Send account links; only local development may show a link on screen if mail cannot be sent. */
function booking_customer_send_link(string $to, string $subject, string $intro, string $buttonLabel, string $url): bool
{
    if (hr_is_local()) {
        error_log("Local guest account email to $to ($subject): $url");
        hr_flash('dev', "Local development: use this link for $to:", $url);
        return true;
    }
    $html = '<p>' . hr_e($intro) . '</p><p><a href="' . hr_e($url) . '" style="display:inline-block;padding:10px 18px;background:#315b99;color:#fff;border-radius:8px;text-decoration:none">'
        . hr_e($buttonLabel) . '</a></p><p style="color:#68758b;font-size:13px">' . hr_e($url) . '</p>';
    if (hr_send_mail($to, $subject, $html)) {
        return true;
    }
    error_log("Guest account email could not be sent to $to ($subject).");
    hr_flash('warning', 'We could not send that email right now. Please contact ATIERA for help.');
    return false;
}

/** URL of a file in public/ with a version stamp, so browsers pick up changes. */
function booking_asset(string $path): string
{
    $file = APP_PUBLIC_ROOT . '/' . ltrim($path, '/');
    return app_url('/' . ltrim($path, '/')) . '?v=' . (is_file($file) ? filemtime($file) : 1);
}

function booking_head(string $title, string $description = ''): void
{
    $description = $description !== '' ? $description : 'Book a room or a table at ATIERA Hotel & Restaurant. See free rooms and the price for your whole stay, VAT included.';
    echo '<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . hr_e($title) . ' · ATIÉRA Hotel &amp; Restaurant</title>';
    echo '<meta name="description" content="' . hr_e($description) . '">';
    echo '<meta name="theme-color" content="#16110c">';
    echo '<link rel="icon" type="image/png" href="' . hr_e(app_url('/picture/logo2.png')) . '">';
    echo '<link rel="preload" href="' . hr_e(app_url('/assets/site/fonts/fraunces.woff2')) . '" as="font" type="font/woff2" crossorigin>';
    echo '<script src="' . hr_e(booking_asset('assets/js/theme.js')) . '"></script>';
    echo '<link rel="stylesheet" href="' . hr_e(booking_asset('assets/css/components.css')) . '">';
    echo '<link rel="stylesheet" href="' . hr_e(booking_asset('assets/css/site.css')) . '">';
    echo '<script src="' . hr_e(booking_asset('assets/js/site.js')) . '" defer></script>';
}

function booking_open(): void
{
    $home = app_url('/booking/index.php');
    $links = ['#stay' => 'Stay', '#dine' => 'Dine', '#events' => 'Events', '#visit' => 'Find us'];
    echo '<a class="site-skip" href="#main">Skip to content</a>';
    echo '<header class="site-header"><div class="site-wrap site-header-inner">';
    echo '<a class="site-brand" href="' . hr_e($home) . '"><img src="' . hr_e(app_url('/picture/logo2.png')) . '" alt="" width="22" height="28">'
        . '<span class="site-brand-word">ATIÉRA</span><span class="site-brand-sub">Hotel &amp; Restaurant</span></a>';
    echo '<button class="ui-icon-button site-menu-button" type="button" aria-expanded="false" aria-controls="site-nav" data-site-menu><span></span><span class="sr-only">Menu</span></button>';
    echo '<nav class="site-nav" id="site-nav" aria-label="Main">';
    foreach ($links as $anchor => $label) {
        echo '<a href="' . hr_e($home . $anchor) . '">' . $label . '</a>';
    }
    echo '<a class="ui-button ui-button-primary site-nav-pill" href="' . hr_e(app_url('/booking/account.php')) . '">My booking</a>';
    echo '<button type="button" class="ui-icon-button site-theme" data-theme-toggle aria-pressed="false" title="Light or dark">'
        . '<svg class="site-theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>'
        . '<svg class="site-theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>'
        . '<span class="sr-only" data-theme-label>Dark mode</span></button>';
    echo '</nav></div></header><main id="main" class="site-main">';
    if (!empty($_SESSION['hr_flash'])) {
        echo '<div class="site-wrap site-flashes">';
        hr_render_flashes();
        echo '</div>';
    }
}

function booking_close(): void
{
    $info = site_info();
    $time = static fn (string $t): string => date('g:i A', strtotime("2000-01-01 $t"));
    echo '</main><footer class="site-footer"><div class="site-wrap site-footer-grid">';
    echo '<div><p class="site-footer-brand"><img src="' . hr_e(app_url('/picture/logo2.png')) . '" alt="" width="18" height="23"> ATIÉRA</p><p>' . hr_e($info['tagline']) . '</p></div>';
    echo '<div><h2>Visit</h2><p>' . hr_e($info['address']) . '</p><p>'
        . ($info['phone'] !== '' ? '<a href="tel:' . hr_e(preg_replace('/[^0-9+]/', '', $info['phone'])) . '">' . hr_e($info['phone']) . '</a><br>' : '')
        . ($info['email'] !== '' ? '<a href="mailto:' . hr_e($info['email']) . '">' . hr_e($info['email']) . '</a>' : '') . '</p></div>';
    echo '<div><h2>Stay</h2><p>Check-in ' . hr_e($time($info['checkin'])) . ' · Check-out ' . hr_e($time($info['checkout'])) . '</p>'
        . '<p>Bookings are requests: nothing is charged online. We confirm by email and ask for a deposit of ' . $info['deposit_nights'] . ' night(s).</p>'
        . '<p><a href="' . hr_e(app_url('/booking/lost-found.php')) . '">Lost something? Tell us</a></p></div>';
    echo '</div><div class="site-wrap site-footer-base"><span>© ' . date('Y') . ' ATIÉRA Hotel &amp; Restaurant</span>'
        . '<span>Your details are handled under the Data Privacy Act of 2012 (RA 10173).</span></div></footer>';
}
