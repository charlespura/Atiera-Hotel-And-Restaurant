<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Tests\TestCase;

/**
 * Plain links inside the React app are followed as Inertia visits. A link to a page that is not a React page (Blade,
 * a file) must open as a full page (409 + X-Inertia-Location), not in Inertia's box over the old page.
 */
final class NonInertiaPageVisitTest extends TestCase
{
    private function inertiaRequest(string $method = 'GET'): Request
    {
        $request = Request::create('/executive/live-office?x=1', $method, server: ['HTTP_X_INERTIA' => 'true']);
        $request->headers->set('X-Inertia-Version', (string) app(HandleInertiaRequests::class)->version($request));
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);

        return $request;
    }

    public function test_blade_page_reached_by_an_inertia_visit_is_a_full_page_visit(): void
    {
        $response = app(HandleInertiaRequests::class)->handle($this->inertiaRequest(), fn () => response('<html>Blade</html>'));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertStringEndsWith('/executive/live-office?x=1', (string) $response->headers->get('X-Inertia-Location'));
    }

    public function test_inertia_page_is_left_alone(): void
    {
        $request = $this->inertiaRequest();
        $response = app(HandleInertiaRequests::class)->handle($request, fn () => Inertia::render('technology')->toResponse($request));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertTrue($response->headers->has('X-Inertia'));
    }

    public function test_post_answers_are_left_alone(): void
    {
        $response = app(HandleInertiaRequests::class)->handle($this->inertiaRequest('POST'), fn () => response('done'));

        $this->assertSame(200, $response->getStatusCode());
    }
}
