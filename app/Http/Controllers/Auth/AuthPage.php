<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class AuthPage
{
    /**
     * Auth screens use their own document, without the staff shell or its shared data.
     *
     * @param  array<string, mixed>  $props
     */
    public static function render(string $name, array $props = []): Response
    {
        Inertia::flushShared();
        $response = Inertia::render('auth/'.$name, $props + ['csrf' => csrf_token()])
            ->rootView('auth.root')->toResponse(request());

        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
