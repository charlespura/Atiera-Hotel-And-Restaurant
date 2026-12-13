<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * A click inside the React app that needs a fresh password check stays on its page: the frame shows "Confirm it is
 * you" as a window (stepUp prop) instead of opening the step-up page.
 */
final class StepUpWindowTest extends TestCase
{
    private function inertiaPost(string $referer): Request
    {
        $request = Request::create('/fin/financials/payables/approve', 'POST', server: ['HTTP_X_INERTIA' => 'true', 'HTTP_REFERER' => $referer]);
        $request->headers->set('X-Inertia-Version', (string) app(HandleInertiaRequests::class)->version($request));
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request);

        return $request;
    }

    public function test_step_up_redirect_goes_back_with_the_window_prompt(): void
    {
        $request = $this->inertiaPost('http://localhost/fin/financials/payables?tab=x');
        $response = app(HandleInertiaRequests::class)->handle($request,
            fn () => redirect('/shared/user/step-up?purpose=approve+this+payment&intended=%2Ffin%2Ffinancials%2Fpayables'));

        $this->assertTrue($response->isRedirect());
        $this->assertSame('http://localhost/fin/financials/payables?tab=x', $response->headers->get('Location'));
        $this->assertSame('approve this payment', $request->session()->get('step_up_prompt')['purpose'] ?? null);
    }

    public function test_another_site_as_referer_falls_back_to_the_intended_page(): void
    {
        $request = $this->inertiaPost('https://evil.example/x');
        $response = app(HandleInertiaRequests::class)->handle($request,
            fn () => redirect('/shared/user/step-up?purpose=x&intended=%2Ffin%2Ffinancials%2Fpayables'));

        $this->assertStringEndsWith('/fin/financials/payables', (string) $response->headers->get('Location'));
    }

    public function test_full_page_requests_still_open_the_step_up_page(): void
    {
        $request = Request::create('/fin/financials/payables/approve', 'POST');
        $request->setLaravelSession($this->app['session.store']);
        $response = app(HandleInertiaRequests::class)->handle($request, fn () => redirect('/shared/user/step-up?purpose=x'));

        $this->assertStringContainsString('/shared/user/step-up', (string) $response->headers->get('Location'));
    }
}
