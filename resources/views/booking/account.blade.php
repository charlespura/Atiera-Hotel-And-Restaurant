{{-- legacy public/booking/account.php --}}
@php
    $accountUrl = url('/booking/account.php');
    $homeUrl = url('/booking/index.php');
@endphp
@extends('booking.layout', ['title' => $title, 'description' => 'Optional guest account for checking your ATIERA room and restaurant bookings.'])
@section('content')
@if ($view === 'dashboard')
  <section class="site-wrap site-panel" style="max-width: 920px; margin: 48px auto 80px">
    <p class="site-eyebrow">My booking</p>
    <h1>Hello, {{ $customer['first_name'] }}.</h1>
    <p class="site-muted">Room and table requests made with <strong>{{ $customer['email'] }}</strong> appear here.</p>
    <form method="post" style="margin: 18px 0 30px">@csrf<input type="hidden" name="action" value="logout"><button class="ui-button ui-button-secondary site-btn" type="submit">Sign out</button></form>
    @if (! $rows)
      <div class="site-result"><strong>No bookings yet</strong><span>When you request a room or table with this account, its status will appear here.</span></div>
      <p><a class="ui-button ui-button-primary site-btn" href="{{ $homeUrl }}#stay">Find a room</a></p>
    @else
      <h2>Your reservations</h2>
      @foreach ($rows as $row)
          @php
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
          @endphp
        <div class="site-result">
          <small>{{ $row['kind'] }} request · {{ $row['ref'] }}</small>
          <strong>{{ $row['place'] }}</strong>
          @if ($row['kind'] === 'Room')
            <span>{{ \App\Support\Format::date($row['arrival'], 'D, M j, Y') }} to {{ \App\Support\Format::date($row['departure'], 'D, M j, Y') }} · ₱{{ number_format((float) $row['stay_total'], 2) }}</span>
          @else
            <span>{{ date('D, M j, Y · g:i A', strtotime($row['reserved_at'])) }} · {{ (int) $row['party_size'] }} guest(s)</span>
            @if ($status === 'Cancelled' && ! empty($row['review_note']))<small>{{ $row['review_note'] }}</small>@endif
          @endif
          <span class="site-chip {{ $chip }}">{{ $label }}</span>
        </div>
      @endforeach
    @endif
    <p class="site-muted site-small">Need to look up a guest booking made with another email? <a href="{{ $homeUrl . '?status=1' }}">Use its reference number and email</a>.</p>
  </section>

@elseif ($view === 'verify')
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">One last step</p><h1>Verify your email</h1>
    <p class="site-muted">Confirm that you own this email address before viewing bookings linked to it.</p>
    <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="verify"><input type="hidden" name="token" value="{{ $verifyToken }}">
      <button class="ui-button ui-button-primary site-btn" type="submit">Verify email and continue</button>
    </form>
  </section>

@elseif ($view === 'verify-invalid' || $view === 'reset-invalid')
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Link expired</p><h1>This link can’t be used</h1>
    <p class="site-muted">Sign in to request another verification email, or request a new password reset link.</p>
    <p class="site-actions"><a class="ui-button ui-button-primary site-btn" href="{{ $accountUrl }}">Sign in</a><a class="ui-button ui-button-secondary site-btn" href="{{ $accountUrl . '?action=forgot' }}">Reset password</a></p>
  </section>

@elseif ($view === 'verify-pending')
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Check your email</p><h1>Confirm your address to continue</h1>
    <p class="site-muted">Open the verification link we sent. It expires after 24 hours. If you already verified, sign in below.</p>
    <p><a class="ui-button ui-button-primary site-btn" href="{{ $accountUrl }}">Go to sign in</a></p>
  </section>

@elseif ($view === 'forgot')
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Guest account</p><h1>Reset your password</h1>
    <p class="site-muted">Enter your account email. If it belongs to a verified account, we’ll send a reset link.</p>
    <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="forgot">
      <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Send reset link</button>
    </form>
    <p class="site-muted site-small"><a href="{{ $accountUrl }}">Back to sign in</a></p>
  </section>

@elseif ($view === 'reset')
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Guest account</p><h1>Choose a new password</h1>
    <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="reset"><input type="hidden" name="token" value="{{ $resetToken }}">
      <label class="site-field"><span>New password</span><input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
      <label class="site-field"><span>Confirm password</span><input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label>
      <button class="ui-button ui-button-primary site-btn" type="submit">Save password</button>
    </form>
  </section>

@else
  <section class="site-wrap site-panel site-narrow">
    @if ($view === 'register')
      <p class="site-eyebrow">Optional guest account</p><h1>Create your account</h1>
      <p class="site-muted">See your room and restaurant requests together. You can still book without an account.</p>
      <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="register">
        <div class="site-row">
          <label class="site-field"><span>First name</span><input name="first_name" required maxlength="80" autocomplete="given-name"></label>
          <label class="site-field"><span>Last name</span><input name="last_name" required maxlength="80" autocomplete="family-name"></label>
        </div>
        <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
        <label class="site-field"><span>Mobile (optional)</span><input name="phone" {!! \App\Core1\Booking\BookingSite::mobileAttrs() !!}><small class="site-muted">{{ \App\Core1\Booking\BookingSite::MOBILE_HINT }}</small></label>
        <label class="site-field"><span>Password</span><input type="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password"></label>
        <label class="site-field"><span>Confirm password</span><input type="password" name="password_confirm" required minlength="8" maxlength="72" autocomplete="new-password"></label>
        <label class="site-check"><input type="checkbox" name="consent" value="1" required> <span>I agree that ATIERA uses my account and booking details to manage my reservations.</span></label>
        <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Create account</button>
      </form>
      <p class="site-muted site-small">Already have an account? <a href="{{ $accountUrl }}">Sign in</a>.</p>
    @else
      <p class="site-eyebrow">Welcome back</p><h1>Sign in to see your bookings</h1>
      <p class="site-muted">Use your verified email address to view room and table request updates.</p>
      <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="login">
        <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
        <label class="site-field"><span>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
        <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Sign in</button>
      </form>
      <p class="site-muted site-small"><a href="{{ $accountUrl . '?action=forgot' }}">Forgot password?</a> · New here? <a href="{{ $accountUrl . '?tab=register' }}">Create an account</a>.</p>
      <p class="site-muted site-small">Booked as a guest? <a href="{{ $homeUrl . '?status=1' }}">Check one booking with its reference and email</a>.</p>
    @endif
  </section>
@endif

@endsection
