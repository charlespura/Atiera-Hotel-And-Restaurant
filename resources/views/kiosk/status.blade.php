{{-- legacy public/kiosk/status.php: a kiosk food order on the guest's own phone (no login). --}}
@extends('booking.layout', ['title' => $order ? 'Order '.$order['ref_no'] : 'Order', 'description' => 'Follow your kiosk order at ATIERA Hotel & Restaurant.'])
@push('head')@if ($status && $status['step'] >= 0 && $status['step'] < 3)<meta http-equiv="refresh" content="20">@endif
<meta name="robots" content="noindex">@endpush
@section('content')
@if (! $order)
  <section class="site-wrap site-panel site-narrow">
    <p class="site-eyebrow">Kiosk order</p>
    <h1>Order not found</h1>
    <p class="site-muted">The link may be incomplete. Please ask our staff, and show them your order number.</p>
  </section>
@else
  <section class="site-wrap site-panel site-narrow site-qr-status">
    <p class="site-eyebrow">{{ $order['order_type'] }} · {{ $order['outlet'] }}</p>
    <h1>{{ $status['label'] }}</h1>
    <div class="site-ticket"><span>Your order</span><strong>{{ $order['ref_no'] }}</strong><small>{{ (string) $order['guest_name'] }} · sent {{ date('g:i A', strtotime($order['created_at'])) }}</small></div>
    @if ($status['step'] >= 0)
      <ol class="site-qr-progress" aria-label="Order progress">
        @foreach ($steps as $i => $name)<li class="{{ $i < $status['step'] ? 'is-done' : ($i === $status['step'] ? 'is-now' : '') }}"@if ($i === $status['step']) aria-current="step"@endif>{{ $name }}</li>@endforeach
      </ol>
    @elseif ($order['reject_reason'])
      <p class="site-qr-reason"><strong>From the restaurant:</strong> {{ $order['reject_reason'] }}</p>
    @endif
    <ul class="site-qr-lines">
      @foreach ($status['lines'] as $l)
        @php $void = ($l['kitchen_status'] ?? '') === 'Void'; @endphp
        <li class="{{ $void ? 'is-void' : '' }}"><span><b>{{ (int) $l['qty'] }}×</b> {{ $l['name'] }}@if ($l['notes'])<br><small class="site-muted">{{ $l['notes'] }}</small>@endif</span>
          <span>{{ \App\Support\Format::money((float) $l['qty'] * (float) $l['unit_price']) }}</span></li>
      @endforeach
    </ul>
    <p class="site-muted site-small">Please pay at the counter and show your order number. Prices include VAT.
      {{ $status['step'] >= 0 && $status['step'] < 3 ? 'This page updates by itself.' : '' }}</p>
  </section>
@endif
@endsection
