{{-- The slip of one deposit or payment (App\Core1\Hotel\PaymentSlips), in the look of the stay's bill. mPDF reads simple tables and CSS only. --}}
@php
    use App\Support\Format;
@endphp
<style>
    body { font-family: dejavusanscondensed; }
    h1 { font-family: dejavuserif; font-size: 15pt; margin: 0; }
    .head { text-align: center; }
    .head p { margin: 2px 0 0; color: #444; font-size: 9pt; }
    .title { text-align: center; font-size: 13pt; font-weight: bold; margin: 10px 0 3px; text-transform: uppercase; letter-spacing: 1px; }
    .mark { text-align: center; font-size: 9.5pt; font-weight: bold; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .facts { border-top: 0.3mm solid #222; margin-top: 8px; }
    .facts td { padding: 5px 0; vertical-align: top; border-bottom: 0.1mm solid #ddd; }
    .label { color: #555; width: 17%; }
    .fact { width: 33%; font-weight: bold; }
    .grand { margin-top: 12px; }
    .grand td { font-size: 15pt; font-weight: bold; border-top: 0.3mm solid #222; border-bottom: 0.3mm solid #222; padding: 8px 0; }
    .money { text-align: right; white-space: nowrap; }
    .note { margin-top: 10px; font-size: 8.5pt; color: #333; text-align: center; }
</style>

<div class="head">
    <h1>{{ $hotel['name'] }}</h1>
    @if ($hotel['address'] !== '')<p>{{ $hotel['address'] }}</p>@endif
    @if ($hotel['tin'] !== '')<p>{{ __('TIN: :number', ['number' => $hotel['tin']]) }}</p>@endif
</div>
<div class="title">{{ __('Payment slip') }}</div>
<div class="mark">{{ $slip_no }}@if ($copy > 1) · {{ __('Reprint · copy :number', ['number' => $copy]) }}@endif</div>

<table class="facts">
    <tr>
        <td class="label">{{ __('Guest') }}</td><td class="fact">{{ $stay['guest_name'] }}</td>
        <td class="label">{{ __('Date') }}</td><td class="fact">{{ Format::date($date) }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('Reservation') }}</td><td class="fact">{{ $stay['res_no'] }}</td>
        <td class="label">{{ __('Payment for') }}</td><td class="fact">{{ $kind === 'Deposit' ? __('Deposit') : __('Hotel stay') }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('Stay') }}</td><td class="fact">{{ Format::date($stay['arrival']) }} – {{ Format::date($stay['departure']) }}</td>
        <td class="label">{{ __('Room') }}</td><td class="fact">{{ $stay['room_no'] ? $stay['room_no'].' · ' : '' }}{{ $stay['type_name'] }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('Paid by') }}</td><td class="fact">{{ __($method !== '' ? $method : 'Cash') }}{{ $reference !== '' ? ' · '.$reference : '' }}</td>
        <td class="label">{{ __('Received by') }}</td><td class="fact">{{ $received_by }}</td>
    </tr>
</table>
<table class="grand">
    <tr><td>{{ __('Amount received') }}</td><td class="money">{{ Format::money($amount) }}</td></tr>
</table>
<div class="note">{{ $kind === 'Deposit' ? __('This deposit is taken off your bill.') : __('This payment is on your bill.') }}</div>
