<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\PaymentSlips;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The numbered slip of a deposit or payment, from the front desk and from the reservation. */
final class PaymentSlipsController
{
    public function __construct(private PaymentSlips $slips) {}

    /** The button opens this in a new tab. */
    public function print(Request $request, string $item): RedirectResponse
    {
        $print = $this->slips->print($item, (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core1.payment-slips.show', ['item' => $item, 'print' => $print]);
    }

    /** The PDF of one printed copy. */
    public function show(string $item, string $print): Response
    {
        $paper = $this->slips->paper($item, $print);

        return response($this->slips->pdf($paper), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9-]+/', '-', $paper['slip_no']).'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
