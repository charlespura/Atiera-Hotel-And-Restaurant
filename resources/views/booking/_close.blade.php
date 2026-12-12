{{-- legacy booking_close(): the guest website's footer. --}}
@php
    $info = app(\App\Core1\Booking\BookingSite::class)->info();
    $time = static fn (string $t): string => date('g:i A', strtotime("2000-01-01 $t"));
@endphp
</main><footer class="site-footer"><div class="site-wrap site-footer-grid"><div><p class="site-footer-brand"><img src="{{ asset('picture/logo2.png') }}" alt="" width="18" height="23"> ATIÉRA</p><p>{{ $info['tagline'] }}</p></div><div><h2>Visit</h2><p>{{ $info['address'] }}</p><p>@if ($info['phone'] !== '')<a href="tel:{{ preg_replace('/[^0-9+]/', '', $info['phone']) }}">{{ $info['phone'] }}</a><br>@endif @if ($info['email'] !== '')<a href="mailto:{{ $info['email'] }}">{{ $info['email'] }}</a>@endif</p></div><div><h2>Stay</h2><p>Check-in {{ $time($info['checkin']) }} · Check-out {{ $time($info['checkout']) }}</p><p>Bookings are requests: nothing is charged online. We confirm by email and ask for a deposit of {{ $info['deposit_nights'] }} night(s).</p><p><a href="{{ url('/booking/lost-found.php') }}">Lost something? Tell us</a></p></div></div><div class="site-wrap site-footer-base"><span>© {{ date('Y') }} ATIÉRA Hotel &amp; Restaurant</span><span>Your details are handled under the Data Privacy Act of 2012 (RA 10173).</span></div></footer>
@stack('scripts')
</body>
</html>
