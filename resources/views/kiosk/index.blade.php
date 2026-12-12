{{-- legacy public/kiosk/index.php: the self-service kiosk page (assets/js/kiosk.js draws it from api.php). --}}
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14100c">
<title>ATIÉRA · Self-service</title>
<link rel="icon" type="image/png" href="{{ asset('picture/logo2.png') }}">
<link rel="stylesheet" href="{{ \App\Core1\Booking\BookingSite::asset('assets/css/components.css') }}">
<link rel="stylesheet" href="{{ \App\Core1\Booking\BookingSite::asset('assets/css/kiosk.css') }}">
<script src="{{ \App\Core1\Booking\BookingSite::asset('assets/vendor/qrcode/qrcode-generator.js') }}" defer></script>
<script src="{{ \App\Core1\Booking\BookingSite::asset('assets/js/kiosk.js') }}" defer></script>
</head>
<body class="kiosk" data-api="{{ url('/kiosk/api.php') }}" data-logo="{{ asset('picture/logo2.png') }}" data-brand="{{ \App\Core1\Booking\BookingSite::asset('picture/logo.png') }}">
  <div class="k-app" id="kiosk" aria-live="polite">
    <div class="k-loading"><img src="{{ asset('picture/logo2.png') }}" alt="" width="44" height="56"><p>Starting…</p></div>
  </div>
  <noscript><p class="k-noscript">This kiosk needs JavaScript. Please ask our staff.</p></noscript>
</body>
</html>
