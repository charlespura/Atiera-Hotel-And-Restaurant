<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class StandalonePage
{
    /**
     * A full-screen React page with its own document (kiosk, time clock, Live Office), without the staff shell or its
     * shared data. The root view holds what must be in the head or body before React starts.
     *
     * @param  array<string, mixed>  $props
     */
    public static function render(string $component, string $rootView, array $props = []): Response
    {
        Inertia::flushShared();

        return Inertia::render($component, $props)->rootView($rootView)->toResponse(request());
    }
}
