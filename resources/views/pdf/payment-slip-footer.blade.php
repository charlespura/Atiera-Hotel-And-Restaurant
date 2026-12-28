<table width="100%" style="font-family: dejavusanscondensed; border-top: 0.2mm solid #999; font-size: 7.5pt; color: #555;">
    <tr>
        <td style="padding-top: 4px;">{{ __('This is not an official invoice.') }}</td>
        <td style="padding-top: 4px; text-align: right;">{{ $slip_no }} · {{ __('Printed') }} {{ App\Support\Format::date($printed_at, 'M j, Y g:i A') }} · {{ $printed_by }}</td>
    </tr>
</table>
