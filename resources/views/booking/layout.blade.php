{{-- The guest website shell (legacy booking_head(), booking_open(), booking_close() in app/Core1/Hotel/booking.php). --}}
@php
    $site = app(\App\Core1\Booking\BookingSite::class);
    $info = $site->info();
    $flashes = $site->takeFlashes();
    $home = url('/booking/index.php');
    $time = static fn (string $t): string => date('g:i A', strtotime("2000-01-01 $t"));
    $description = ($description ?? '') !== '' ? $description : 'Book a room or a table at ATIERA Hotel & Restaurant. See free rooms and the price for your whole stay, VAT included.';
@endphp
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>{{ $title }} · ATIÉRA Hotel &amp; Restaurant</title><meta name="description" content="{{ $description }}"><meta name="theme-color" content="#16110c"><link rel="icon" type="image/png" href="{{ asset('picture/logo2.png') }}"><link rel="preload" href="{{ asset('assets/site/fonts/fraunces.woff2') }}" as="font" type="font/woff2" crossorigin><script src="{{ $site::asset('assets/js/theme.js') }}"></script><link rel="stylesheet" href="{{ $site::asset('assets/css/components.css') }}"><link rel="stylesheet" href="{{ $site::asset('assets/css/site.css') }}"><script src="{{ $site::asset('assets/js/site.js') }}" defer></script>@stack('head')</head>
<body class="site">
<a class="site-skip" href="#main">Skip to content</a><header class="site-header"><div class="site-wrap site-header-inner"><a class="site-brand" href="{{ $home }}"><img src="{{ asset('picture/logo2.png') }}" alt="" width="22" height="28"><span class="site-brand-word">ATIÉRA</span><span class="site-brand-sub">Hotel &amp; Restaurant</span></a><button class="ui-icon-button site-menu-button" type="button" aria-expanded="false" aria-controls="site-nav" data-site-menu><span></span><span class="sr-only">Menu</span></button><nav class="site-nav" id="site-nav" aria-label="Main">@foreach (['#stay' => 'Stay', '#dine' => 'Dine', '#events' => 'Events', '#visit' => 'Find us'] as $anchor => $label)<a href="{{ $home.$anchor }}">{{ $label }}</a>@endforeach<a class="ui-button ui-button-primary site-nav-pill" href="{{ url('/booking/account.php') }}">My booking</a><button type="button" class="ui-icon-button site-theme" data-theme-toggle aria-pressed="false" title="Light or dark"><svg class="site-theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg><svg class="site-theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg><span class="sr-only" data-theme-label>Dark mode</span></button></nav></div></header><main id="main" class="site-main">
@if ($flashes)
<div class="site-wrap site-flashes">@foreach ($flashes as $flash)<div class="hr-alert hr-alert-{{ $flash['type'] }}" role="{{ $flash['type'] === 'danger' ? 'alert' : 'status' }}">@if ($flash['type'] === 'dev')<strong>Local dev mode:</strong> @endif{{ $flash['message'] }}@if (! empty($flash['link'])) <a href="{{ $flash['link'] }}" data-native-navigation>{{ $flash['link'] }}</a>@endif</div>@endforeach</div>
@endif
@yield('content')
</main><footer class="site-footer"><div class="site-wrap site-footer-grid"><div><p class="site-footer-brand"><img src="{{ asset('picture/logo2.png') }}" alt="" width="18" height="23"> ATIÉRA</p><p>{{ $info['tagline'] }}</p></div><div><h2>Visit</h2><p>{{ $info['address'] }}</p><p>@if ($info['phone'] !== '')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $info['phone']) }}">{{ $info['phone'] }}</a><br>@endif @if ($info['email'] !== '')<a href="mailto:{{ $info['email'] }}">{{ $info['email'] }}</a>@endif</p></div><div><h2>Stay</h2><p>Check-in {{ $time($info['checkin']) }} · Check-out {{ $time($info['checkout']) }}</p><p>Bookings are requests: nothing is charged online. We confirm by email and ask for a deposit of {{ $info['deposit_nights'] }} night(s).</p><p><a href="{{ url('/booking/lost-found.php') }}">Lost something? Tell us</a></p></div></div><div class="site-wrap site-footer-base"><span>© {{ date('Y') }} ATIÉRA Hotel &amp; Restaurant</span><span>Your details are handled under the Data Privacy Act of 2012 (RA 10173).</span></div></footer>
@stack('scripts')
</body>
</html>
