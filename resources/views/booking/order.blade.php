{{-- legacy public/booking/order.php --}}
@use('App\Core1\Booking\BookingSite')
@use('App\Core2\Restaurant\QrGuestService')
@use('App\Support\Format')
@php
    $self = static fn (array $query): string => url('/booking/order.php').'?'.http_build_query($query);
    $scPercent = rtrim(rtrim(number_format($scRate * 100, 2), '0'), '.');
@endphp
@extends('booking.layout', ['title' => $target ? 'Order · '.$target['label'] : 'Order', 'description' => 'Order food and drinks from your table or room at ATIERA Hotel & Restaurant.'])
@if ($status && $status['step'] >= 0 && $status['step'] < 3)
@push('head')<meta http-equiv="refresh" content="20">@endpush
@endif
@section('content')
@if (! $target || ! $enabled)
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Order</p>
    <h1>{{ $target ? 'Ordering is paused' : 'This QR code is not valid' }}</h1>
    <p class="site-muted">{{ $target ? 'Ordering by QR code is turned off right now. Please call our staff or the front desk.' : 'The code may be old or damaged. Please ask our staff for help, or call the front desk.' }}</p>
  </section>
@elseif ($mine)
  <section class="site-wrap site-panel site-narrow site-qr-status">
    <p class="site-eyebrow">{{ $target['label'] }} · {{ $target['outlet']['name'] }}</p>
    <h1>{{ $status['label'] }}</h1>
    <div class="site-ticket"><span>Your order</span><strong>{{ $mine['ref_no'] }}</strong><small>Sent {{ date('g:i A', strtotime($mine['created_at'])) }}</small></div>
    @if ($status['step'] >= 0)
      <ol class="site-qr-progress" aria-label="Order progress">
        @foreach ($steps as $i => $name)<li class="{{ $i < $status['step'] ? 'is-done' : ($i === $status['step'] ? 'is-now' : '') }}"@if ($i === $status['step']) aria-current="step"@endif>{{ $name }}</li>@endforeach
      </ol>
    @elseif ($mine['reject_reason'])
      <p class="site-qr-reason"><strong>From the restaurant:</strong> {{ $mine['reject_reason'] }}</p>
    @endif
    <ul class="site-qr-lines">
      @foreach ($status['lines'] as $l)
        @php $void = ($l['kitchen_status'] ?? '') === 'Void'; @endphp
        <li class="{{ $void ? 'is-void' : '' }}"><span class="site-qr-line-dish">@if (isset($l['menu_item_id'], $photos[$l['menu_item_id']]))<img src="{{ $photos[$l['menu_item_id']] }}" alt="" loading="lazy">@endif<span><b>{{ (int) $l['qty'] }}×</b> {{ $l['name'] }}@if ($l['notes'])<br><small class="site-muted">{{ $l['notes'] }}</small>@endif @if ($void)<br><small class="site-muted">Not available, removed by the restaurant</small>@endif</span></span>
          <span>{{ Format::money((float) $l['qty'] * (float) $l['unit_price']) }}</span></li>
      @endforeach
    </ul>
    <p class="site-muted site-small">
      {{ $type === 'Room service' ? 'Charged to your room bill; you settle it at check-out.' : 'Pay your server when you are done.' }}
      Prices include VAT{{ $scRate > 0 ? '; a '.$scPercent.'% service charge for our staff is added to the bill' : '' }}.
      {{ $status['step'] >= 0 && $status['step'] < 3 ? 'This page updates by itself.' : '' }}
    </p>
    <p class="site-actions">
      <a class="ui-button ui-button-primary site-btn" href="{{ $self(['k' => $key]) }}">Order more</a>
      @if ($mine['status'] === 'Pending')
        <form method="post">@csrf<input type="hidden" name="k" value="{{ $key }}"><input type="hidden" name="o" value="{{ $token }}">
          <button class="ui-button ui-button-secondary site-btn" name="action" value="cancel" type="submit">Cancel this order</button></form>
      @endif
    </p>
  </section>
@elseif ($target['kind'] === 'room' && ! $stayId)
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">In-room dining · {{ $target['label'] }}</p>
    <h1>Order to your room</h1>
    <p class="site-muted">To keep your room bill safe, please enter the last name the room is booked under.</p>
    <form method="post" class="site-form">@csrf<input type="hidden" name="k" value="{{ $key }}"><input type="hidden" name="action" value="verify">
      <label class="site-field"><span>Last name</span><input name="last_name" required maxlength="80" autocomplete="family-name" autofocus></label>
      <button class="ui-button ui-button-primary site-btn site-btn-wide" type="submit">Continue to the menu</button>
    </form>
  </section>
@else
  <section class="site-wrap site-qr">
    <div class="site-qr-head">
      <p class="site-eyebrow">{{ $type === 'Room service' ? 'In-room dining' : 'Order from your table' }} · {{ $target['label'] }}</p>
      <h1>{{ $target['outlet']['name'] }}</h1>
      <p class="site-muted">{{ BookingSite::hours($target['outlet']) }}@if (! $open) · <strong>closed right now</strong>@endif</p>
    </div>
    @if ($recent)
      <div class="site-qr-mine"><span class="site-muted site-small">Your orders:</span>
        @foreach ($recent as $r)
          @php $s = $qr->guestStatus($r); @endphp
          <a class="site-chip site-chip-{{ $s['tone'] }}" href="{{ $self(['k' => $key, 'o' => $r['guest_token']]) }}">{{ $r['ref_no'] }} · {{ strtok($s['label'], '·') }}</a>
        @endforeach
      </div>
    @endif
    @if (! $open)
      <p class="site-empty">We are not taking orders here right now. Please come back during opening hours or ask our staff.</p>
    @elseif (! $menu)
      <p class="site-empty">The menu is not available right now. Please ask our staff.</p>
    @else
      <form method="post" class="site-qr-form" data-qr-form data-sc-rate="{{ (string) $scRate }}">@csrf
        <input type="hidden" name="k" value="{{ $key }}"><input type="hidden" name="action" value="order">
        <label class="site-honey" aria-hidden="true">Leave empty <input name="website" tabindex="-1" autocomplete="off"></label>
        <nav class="site-qr-cats" aria-label="Menu sections">
          @foreach (array_keys($menu) as $i => $cat)<a href="#cat-{{ $i }}">{{ $cat }}</a>@endforeach
        </nav>
        @foreach (array_values($menu) as $c => $items)
          <h2 class="site-qr-cat" id="cat-{{ $c }}">{{ $items[0]['category'] }}</h2>
          <ul class="site-qr-items">
          @foreach ($items as $item)
            @php $id = $item['menu_item_id']; $photo = $photos[$id] ?? null; @endphp
            <li class="site-qr-item{{ $photo ? ' has-photo' : '' }}" data-price="{{ (string) (float) $item['price'] }}">
              @if ($photo)<img class="site-qr-photo" src="{{ $photo }}" alt="{{ $item['name'] }}" loading="lazy">@endif
              <div class="site-qr-item-text"><strong>{{ $item['name'] }}</strong>
                @if ($item['description'])<small class="site-muted">{{ $item['description'] }}</small>@endif
                <span class="site-qr-price">{{ Format::money($item['price']) }}</span>
                <details class="site-qr-note"><summary>Add a note</summary><input name="notes[{{ $id }}]" maxlength="255" placeholder="No onions, less ice…" aria-label="Note for {{ $item['name'] }}"></details>
              </div>
              <div class="site-qty">
                <button type="button" data-step="-1" aria-label="One less {{ $item['name'] }}">−</button>
                <input type="number" name="qty[{{ $id }}]" value="0" min="0" max="{{ QrGuestService::MAX_QTY }}" inputmode="numeric" aria-label="How many {{ $item['name'] }}">
                <button type="button" data-step="1" aria-label="One more {{ $item['name'] }}">+</button>
              </div>
            </li>
          @endforeach
          </ul>
        @endforeach
        <div class="site-panel site-qr-details">
          @if ($type === 'Dine-in')<label class="site-field"><span>Your name (optional)</span><input name="guest_name" maxlength="120" autocomplete="given-name"></label>@endif
          <label class="site-field"><span>Anything else? (optional)</span><input name="note" maxlength="255" placeholder="{{ $type === 'Room service' ? 'Extra cutlery, deliver after 8 PM…' : 'Bring the drinks first…' }}"></label>
          <p class="site-muted site-small">Prices include VAT{{ $scRate > 0 ? ', and a '.$scPercent.'% service charge for our staff is added' : '' }}.
            {{ $type === 'Room service' ? 'Your order is charged to your room bill.' : 'You pay your server at the end.' }} Our staff confirms your order before the kitchen starts.</p>
        </div>
        <div class="site-qr-bar">
          <span><b data-qr-count>0</b> item(s) · <b data-qr-total>{{ Format::money(0) }}</b></span>
          <button class="ui-button ui-button-primary site-btn" type="submit" data-qr-send disabled>Send order</button>
        </div>
      </form>
    @endif
  </section>
  <script>
  (function () {
    var form = document.querySelector('[data-qr-form]');
    if (!form) return;
    var rate = parseFloat(form.dataset.scRate) || 0;
    var money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    function update() {
      var count = 0, sum = 0;
      form.querySelectorAll('.site-qr-item').forEach(function (item) {
        var input = item.querySelector('input[type=number]');
        var n = Math.max(0, Math.min({{ QrGuestService::MAX_QTY }}, parseInt(input.value, 10) || 0));
        if (String(n) !== input.value) input.value = n;
        item.classList.toggle('is-picked', n > 0);
        count += n;
        sum += n * parseFloat(item.dataset.price);
      });
      sum = Math.round(sum * 100) / 100;
      form.querySelector('[data-qr-count]').textContent = count;
      form.querySelector('[data-qr-total]').textContent = money.format(sum + Math.round(sum * rate * 100) / 100);
      form.querySelector('[data-qr-send]').disabled = count === 0;
    }
    form.addEventListener('click', function (e) {
      var b = e.target.closest('[data-step]');
      if (!b) return;
      var input = b.parentElement.querySelector('input');
      input.value = (parseInt(input.value, 10) || 0) + parseInt(b.dataset.step, 10);
      update();
    });
    form.addEventListener('input', update);
    form.addEventListener('submit', function () { form.querySelector('[data-qr-send]').disabled = true; });
    update();
  })();
  </script>
@endif
@endsection
