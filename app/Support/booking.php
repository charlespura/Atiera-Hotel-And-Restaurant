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
    $now = time();
    $hits = array_filter($_SESSION['rate'][$key] ?? [], static fn ($t) => $t > $now - $seconds);
    $hits[] = $now;
    $_SESSION['rate'][$key] = $hits;
    return count($hits) > $max;
}

/** URL of a file in public/ with a version stamp, so browsers pick up changes. */
function booking_asset(string $path): string
{
    $file = HR3_PUBLIC_ROOT . '/' . ltrim($path, '/');
    return hr3_url('/' . ltrim($path, '/')) . '?v=' . (is_file($file) ? filemtime($file) : 1);
}

function booking_head(string $title, string $description = ''): void
{
    $description = $description !== '' ? $description : 'Book a room or a table at ATIERA Hotel & Restaurant. See free rooms and the price for your whole stay, VAT included.';
    echo '<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>' . hr_e($title) . ' · ATIÉRA Hotel &amp; Restaurant</title>';
    echo '<meta name="description" content="' . hr_e($description) . '">';
    echo '<meta name="theme-color" content="#16110c">';
    echo '<link rel="icon" type="image/png" href="' . hr_e(hr3_url('/picture/logo2.png')) . '">';
    echo '<link rel="preload" href="' . hr_e(hr3_url('/assets/site/fonts/fraunces.woff2')) . '" as="font" type="font/woff2" crossorigin>';
    echo '<script src="' . hr_e(booking_asset('assets/js/theme.js')) . '"></script>';
    echo '<link rel="stylesheet" href="' . hr_e(booking_asset('assets/css/site.css')) . '">';
    echo '<script src="' . hr_e(booking_asset('assets/js/site.js')) . '" defer></script>';
}

function booking_open(): void
{
    $home = hr3_url('/booking/index.php');
    $links = ['#stay' => 'Stay', '#dine' => 'Dine', '#events' => 'Events', '#visit' => 'Find us'];
    echo '<a class="site-skip" href="#main">Skip to content</a>';
    echo '<header class="site-header"><div class="site-wrap site-header-inner">';
    echo '<a class="site-brand" href="' . hr_e($home) . '"><img src="' . hr_e(hr3_url('/picture/logo2.png')) . '" alt="" width="22" height="28">'
        . '<span class="site-brand-word">ATIÉRA</span><span class="site-brand-sub">Hotel &amp; Restaurant</span></a>';
    echo '<button class="site-menu-button" type="button" aria-expanded="false" aria-controls="site-nav" data-site-menu><span></span><span class="sr-only">Menu</span></button>';
    echo '<nav class="site-nav" id="site-nav" aria-label="Main">';
    foreach ($links as $anchor => $label) {
        echo '<a href="' . hr_e($home . $anchor) . '">' . $label . '</a>';
    }
    echo '<a class="site-nav-pill" href="' . hr_e($home . '?status=1') . '">My booking</a>';
    echo '<button type="button" class="site-theme" data-theme-toggle aria-pressed="false" title="Light or dark">'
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
    echo '<div><p class="site-footer-brand"><img src="' . hr_e(hr3_url('/picture/logo2.png')) . '" alt="" width="18" height="23"> ATIÉRA</p><p>' . hr_e($info['tagline']) . '</p></div>';
    echo '<div><h2>Visit</h2><p>' . hr_e($info['address']) . '</p><p>'
        . ($info['phone'] !== '' ? '<a href="tel:' . hr_e(preg_replace('/[^0-9+]/', '', $info['phone'])) . '">' . hr_e($info['phone']) . '</a><br>' : '')
        . ($info['email'] !== '' ? '<a href="mailto:' . hr_e($info['email']) . '">' . hr_e($info['email']) . '</a>' : '') . '</p></div>';
    echo '<div><h2>Stay</h2><p>Check-in ' . hr_e($time($info['checkin'])) . ' · Check-out ' . hr_e($time($info['checkout'])) . '</p>'
        . '<p>Bookings are requests: nothing is charged online. We confirm by email and ask for a deposit of ' . $info['deposit_nights'] . ' night(s).</p></div>';
    echo '</div><div class="site-wrap site-footer-base"><span>© ' . date('Y') . ' ATIÉRA Hotel &amp; Restaurant</span>'
        . '<span>Your details are handled under the Data Privacy Act of 2012 (RA 10173).</span>'
        . '<a href="' . hr_e(hr3_url('/')) . '">Staff sign in</a></div></footer>';
}
