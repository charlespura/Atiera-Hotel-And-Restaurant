{{-- The A4 bill of a stay (App\Core1\Hotel\StayBill). mPDF reads simple tables and CSS only. --}}
@php
    use App\Core1\Hotel\StayBill;
    use App\Support\Format;

    $soFar = $paper === StayBill::SO_FAR;
    $guests = (int) $stay['adults'] + (int) $stay['children'];
    $minus = static fn (float $amount): string => ($amount < 0 ? '−' : '').Format::money(abs($amount));
    $printed = Format::date($printed_at, 'M j, Y g:i A');
@endphp
<style>
    body { font-family: dejavusanscondensed; }
    h1 { font-family: dejavuserif; font-size: 16pt; margin: 0; }
    .head { text-align: center; }
    .head p { margin: 2px 0 0; color: #444; font-size: 9pt; }
    .title { text-align: center; font-size: 13pt; font-weight: bold; margin: 14px 0 4px; text-transform: uppercase; letter-spacing: 1px; }
    .mark { text-align: center; font-size: 9.5pt; font-weight: bold; margin: 0 0 8px; }
    table { width: 100%; border-collapse: collapse; }
    .facts { border-top: 0.3mm solid #222; border-bottom: 0.3mm solid #222; margin-top: 8px; }
    .facts td { padding: 4px 0; vertical-align: top; }
    .label { color: #555; width: 17%; }
    .fact { width: 33%; font-weight: bold; }
    .rows { margin-top: 14px; }
    .rows th { text-align: left; font-size: 8.5pt; color: #555; border-bottom: 0.2mm solid #888; padding: 4px 0; }
    .rows td { padding: 5px 0; border-bottom: 0.1mm solid #ddd; vertical-align: top; }
    .rows .date { width: 19%; }
    .rows .money, .sums .money { text-align: right; width: 24%; white-space: nowrap; }
    .rows th.money { text-align: right; }
    .sums { margin-top: 6px; page-break-inside: avoid; }
    .sums td { padding: 4px 0; }
    .grand td { font-size: 13pt; font-weight: bold; border-top: 0.3mm solid #222; padding-top: 7px; }
    .note { margin-top: 14px; font-size: 8.5pt; color: #333; }
</style>

<div class="head">
    <h1>{{ $hotel['name'] }}</h1>
    @if ($hotel['address'] !== '')<p>{{ $hotel['address'] }}</p>@endif
    @if ($hotel['tin'] !== '')<p>{{ __('TIN: :number', ['number' => $hotel['tin']]) }}</p>@endif
</div>
<div class="title">{{ __($paper) }}</div>
@if (! $soFar && $copy > 1)
    <div class="mark">{{ __('Reprint · copy :number', ['number' => $copy]) }}</div>
@endif

<table class="facts">
    <tr>
        <td class="label">{{ __('Guest') }}</td><td class="fact">{{ $stay['guest_name'] }}</td>
        <td class="label">{{ __('Reservation') }}</td><td class="fact">{{ $stay['res_no'] }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('Room') }}</td><td class="fact">{{ $stay['room_no'] }} · {{ $stay['type_name'] }}</td>
        <td class="label">{{ __('Guests') }}</td><td class="fact">{{ $guests }}</td>
    </tr>
    <tr>
        <td class="label">{{ __('Arrival') }}</td><td class="fact">{{ Format::date($stay['arrival']) }}</td>
        <td class="label">{{ __('Departure') }}</td><td class="fact">{{ Format::date($stay['departure']) }} ({{ trans_choice(':count night|:count nights', $nights) }})</td>
    </tr>
    <tr>
        <td class="label">{{ $emailed ? __('Emailed') : __('Printed') }}</td><td class="fact">{{ $printed }}</td>
        <td class="label">{{ $emailed ? '' : __('Printed by') }}</td><td class="fact">{{ $printed_by }}</td>
    </tr>
    @foreach ($people as $person)
        <tr>
            <td class="label">{{ __($person['kind']) }}</td><td class="fact">{{ $person['full_name'] }}</td>
            <td class="label">{{ __('ID number') }}</td><td class="fact">{{ $person['id_no'] }}</td>
        </tr>
    @endforeach
</table>

<table class="rows">
    <thead><tr><th class="date">{{ __('Date') }}</th><th>{{ __('Charges') }}</th><th class="money">{{ __('Amount') }}</th></tr></thead>
    <tbody>
        @forelse ($bill['charges'] as $row)
            <tr><td class="date">{{ Format::date($row['date']) }}</td><td>{{ $row['text'] }}</td><td class="money">{{ $minus($row['amount']) }}</td></tr>
        @empty
            <tr><td colspan="3">{{ __('No charges yet.') }}</td></tr>
        @endforelse
        @foreach ($bill['off'] as $row)
            <tr><td></td><td>{{ $row['text'] }}</td><td class="money">{{ $minus($row['amount']) }}</td></tr>
        @endforeach
    </tbody>
</table>
<table class="sums">
    <tr><td><strong>{{ $soFar ? __('Charges so far') : __('Total charges') }}</strong></td><td class="money"><strong>{{ $minus($bill['charged']) }}</strong></td></tr>
    <tr><td>{{ __('VAT in the total') }}</td><td class="money">{{ $minus($bill['vat']) }}</td></tr>
</table>

@if ($bill['payments'] !== [])
    <table class="rows">
        <thead><tr><th class="date">{{ __('Date') }}</th><th>{{ __('Payments') }}</th><th class="money">{{ __('Amount') }}</th></tr></thead>
        <tbody>
            @foreach ($bill['payments'] as $row)
                <tr><td class="date">{{ Format::date($row['date']) }}</td><td>{{ $row['text'] }}</td><td class="money">{{ $minus($row['amount']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif
<table class="sums">
    <tr><td><strong>{{ __('Total payments') }}</strong></td><td class="money"><strong>{{ $minus($bill['paid']) }}</strong></td></tr>
    @if ($soFar)
        <tr><td>{{ __('Balance now') }}</td><td class="money">{{ $minus($bill['balance']) }}</td></tr>
        @if ($bill['nights'] > 0)
            <tr><td>{{ trans_choice(':count night not charged yet|:count nights not charged yet', $bill['nights']) }}</td><td class="money">{{ $minus($bill['nights_amount']) }}</td></tr>
        @endif
        @foreach ($bill['transfers'] as $trip)
            <tr><td>{{ __(':transfer on :date, not finished yet', ['transfer' => $trip['text'], 'date' => Format::date($trip['date'], 'M j, g:i A')]) }}</td><td class="money">{{ $minus($trip['amount']) }}</td></tr>
        @endforeach
        <tr class="grand"><td>{{ __('To pay if leaving on :date', ['date' => Format::date($printed_at)]) }}</td><td class="money">{{ $minus($bill['due']) }}</td></tr>
    @else
        <tr class="grand"><td>{{ __('Balance') }}</td><td class="money">{{ $minus($bill['balance']) }}</td></tr>
    @endif
</table>

<div class="note" style="text-align: center;">
    {{ $soFar ? __('This bill can still change until check-out.') : __('Thank you for staying with us!') }}
</div>
