<?php

declare(strict_types=1);

namespace App\Http\Controllers\Booking;

use App\Core1\Booking\BookingSite;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class BookingPage
{
    /**
     * Guest website pages use their own document (no staff shell). Every page gets `site`: the hotel details for the
     * footer, the messages to show once, and the signed-in guest account (if any) for the header.
     *
     * @param  array<string, mixed>  $props
     * @param  bool  $withSite  false for the standalone document check, which has no header or footer
     */
    public static function render(string $name, array $props = [], bool $withSite = true): Response
    {
        if ($withSite) {
            $site = app(BookingSite::class);
            $info = $site->info();
            $time = static fn (string $t): string => date('g:i A', (int) strtotime("2000-01-01 $t"));
            $props['site'] = [
                'info' => $info + ['checkin_text' => $time($info['checkin']), 'checkout_text' => $time($info['checkout'])],
                'flashes' => $site->takeFlashes(),
                'year' => date('Y'),
            ];
        }

        Inertia::flushShared();
        $response = Inertia::render('booking/'.$name, $props + ['csrf' => csrf_token()])->rootView('booking.root')->toResponse(request());
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
