{{-- legacy public/booking/lost-found.php --}}
@extends('booking.layout', ['title' => 'Lost something?', 'description' => 'Report an item you lost at ATIERA Hotel & Restaurant, or check the status of your report.'])
@php
    $self = url('/booking/lost-found.php');
    $statusText = [
        'Open' => ['We are still looking', 'Our team checks every item found in the hotel and restaurant against your report. We will email you if we find it.'],
        'Matched' => ['We think we found it', 'Check your email for your claim code. Bring it with a valid ID to the front desk, or reply to the email to have it sent by courier (cash on delivery).'],
        'Resolved' => ['Returned', 'Your item was picked up or sent to you. Thank you for staying with us.'],
        'Not found' => ['Not found', 'We are sorry: we could not find your item. If you remember more details, contact the front desk and we will look again.'],
    ];
@endphp
@section('content')
@if ($view === 'done')
  <section class="site-wrap site-done">
    <h1>We received your report</h1>
    @if ($ref)
      <div class="site-ticket"><span>Your reference number</span><strong>{{ $ref }}</strong></div>
      <p class="site-muted">We sent it to your email too. Our Lost &amp; Found team checks every item we find and will email you if we find yours.</p>
    @else
      <p class="site-muted">Our Lost &amp; Found team will email you if we find your item.</p>
    @endif
    <div class="site-actions"><a class="ui-button ui-button-secondary site-btn" href="{{ $self.'?view=status' }}">Check the status</a>
      <a class="ui-button ui-button-primary site-btn" href="{{ url('/booking/index.php') }}">Back to the home page</a></div>
  </section>
@elseif ($view === 'status')
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Lost &amp; Found</p><h1>Check your report</h1>
    @if ($status)
      @php [$headline, $text] = $statusText[$status['status']] ?? [$status['status'], '']; @endphp
      <div class="site-result"><strong>{{ $headline }}</strong><span>{{ $status['ref_no'] }} · {{ $status['description'] }}</span><span class="site-muted">{{ $text }}</span></div>
    @endif
    <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="status">
      <label class="site-field"><span>Reference number</span><input name="ref_no" required maxlength="20" placeholder="LQ-{{ date('Y') }}-0001" autocapitalize="characters"></label>
      <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email"></label>
      <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Check status</button>
    </form>
    <p class="site-muted site-small">No reference number? <a href="{{ $self }}">Report a lost item</a>.</p>
  </section>
@else
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Lost &amp; Found</p><h1>Lost something?</h1>
    <p class="site-muted">Tell us what you lost during your stay or visit. Items we find are kept for 180 days. We never ask for payment to return an item; if it is sent by courier, you pay the courier on delivery.</p>
    <form method="post" class="site-form">@csrf<input type="hidden" name="action" value="report">
      <label class="site-honey" aria-hidden="true"><span>Website</span><input name="website" tabindex="-1" autocomplete="off"></label>
      <label class="site-field"><span>Your name</span><input name="guest_name" required maxlength="128" autocomplete="name" value="{{ $form['guest_name'] }}"></label>
      <div class="site-row">
        <label class="site-field"><span>Email address</span><input type="email" name="email" required maxlength="128" autocomplete="email" value="{{ $form['email'] }}"></label>
        <label class="site-field"><span>Mobile (optional)</span><input name="phone" {!! \App\Core1\Booking\BookingSite::mobileAttrs() !!} value="{{ $form['phone'] }}"></label>
      </div>
      <div class="site-row">
        <label class="site-field"><span>What kind of item</span><select name="category"><option value="">Not sure</option>@foreach ($categories as $category)<option value="{{ $category }}"{{ (string) $form['category'] === $category ? ' selected' : '' }}>{{ $category }}</option>@endforeach</select></label>
        <label class="site-field"><span>Day you lost it</span><input type="date" name="lost_on" max="{{ date('Y-m-d') }}" min="{{ date('Y-m-d', strtotime('-1 year')) }}" value="{{ $form['lost_on'] }}"></label>
      </div>
      <label class="site-field"><span>Describe it</span><textarea name="description" rows="3" required maxlength="500" placeholder="Colour, brand, size, anything special about it">{{ $form['description'] }}</textarea></label>
      <div class="site-row">
        <label class="site-field"><span>Where you think you lost it</span><input name="lost_place" maxlength="160" placeholder="Room 305, restaurant, pool" value="{{ $form['lost_place'] }}"></label>
        <label class="site-field"><span>Booking number (optional)</span><input name="res_no" maxlength="20" value="{{ $form['res_no'] }}"></label>
      </div>
      <p class="site-muted site-small">We use these details only to find and return your item (Data Privacy Act of 2012).</p>
      <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Send report</button>
    </form>
    <p class="site-muted site-small">Already reported it? <a href="{{ $self.'?view=status' }}">Check the status</a>.@if ($info['phone'] !== '') Urgent (passport, medicine)? Call <a href="tel:{{ preg_replace('/[^0-9+]/', '', $info['phone']) }}">{{ $info['phone'] }}</a>.@endif</p>
  </section>
@endif
@endsection
