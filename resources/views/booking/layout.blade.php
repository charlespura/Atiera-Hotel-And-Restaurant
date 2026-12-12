{{-- The guest website shell (legacy booking_head(), booking_open(), booking_close() in app/Core1/Hotel/booking.php). --}}
@include('booking._open')
@yield('content')
@include('booking._close')
