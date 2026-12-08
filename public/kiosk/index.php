<?php
/**
 * Self-service kiosk (docs/kiosk.md): a full-screen touch page for the lobby or the restaurant.
 * Open /kiosk/?k=<device_key> once on the kiosk (the link is in CORE2 → QR orders → Kiosks); the screen remembers
 * the key. Guests order food (pay at the counter) or request a room (confirmed at the front desk), by touch or
 * with the AI helper. The page is drawn by assets/js/kiosk.js from api.php.
 */
require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once dirname(__DIR__, 2) . '/app/Core1/Hotel/guest-kiosk.php';

$asset = static function (string $path): string {
    $file = APP_PUBLIC_ROOT . '/' . $path;
    return app_url('/' . $path) . '?v=' . (is_file($file) ? filemtime($file) : 1);
};
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14100c">
<title>ATIÉRA · Self-service</title>
<link rel="icon" type="image/png" href="<?= hr_e(app_url('/picture/logo2.png')) ?>">
<link rel="stylesheet" href="<?= hr_e($asset('assets/css/components.css')) ?>">
<link rel="stylesheet" href="<?= hr_e($asset('assets/css/kiosk.css')) ?>">
<script src="<?= hr_e($asset('assets/vendor/qrcode/qrcode-generator.js')) ?>" defer></script>
<script src="<?= hr_e($asset('assets/js/kiosk.js')) ?>" defer></script>
</head>
<body class="kiosk" data-api="<?= hr_e(app_url('/kiosk/api.php')) ?>" data-logo="<?= hr_e(app_url('/picture/logo2.png')) ?>" data-brand="<?= hr_e($asset('picture/logo.png')) ?>">
  <div class="k-app" id="kiosk" aria-live="polite">
    <div class="k-loading"><img src="<?= hr_e(app_url('/picture/logo2.png')) ?>" alt="" width="44" height="56"><p>Starting…</p></div>
  </div>
  <noscript><p class="k-noscript">This kiosk needs JavaScript. Please ask our staff.</p></noscript>
</body>
</html>
