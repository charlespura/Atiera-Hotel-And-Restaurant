<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Tests\TestCase;

/**
 * A click inside the React app after the session ended must open the sign-in page as a full page. A plain redirect
 * makes Inertia show the Blade sign-in HTML in a box over the old page.
 */
final class SignedOutInertiaVisitTest extends TestCase
{
    private function inertiaRequest(): Request
    {
        $request = Request::create('/hr1/recruitment/postings', 'GET', server: ['HTTP_X_INERTIA' => 'true']);
        $request->headers->set('X-Inertia-Version', (string) app(HandleInertiaRequests::class)->version($request));
        $request->setLaravelSession($this->app['session.store']);
        $this->app->instance('request', $request); // Inertia::location() reads the current request

        return $request;
    }

    /** Not signed in at all (the session expired): Authenticate's redirect. */
    public function test_inertia_click_as_guest_is_a_full_page_visit(): void
    {
        $response = $this->get('/hr1/recruitment/postings', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) Inertia::getVersion(),
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertStatus(409);
        $this->assertSame('/index.php', parse_url((string) $response->headers->get('X-Inertia-Location'), PHP_URL_PATH));
    }

    public function test_normal_page_load_as_guest_still_redirects(): void
    {
        $this->get('/hr1/recruitment/postings')->assertRedirect('/index.php');
    }

    /** The idle timeout (EnsureSessionIsValid) redirects to /index.php?timeout=N inside HandleInertiaRequests. */
    public function test_idle_timeout_redirect_becomes_a_full_page_visit(): void
    {
        $response = app(HandleInertiaRequests::class)->handle($this->inertiaRequest(), fn () => redirect('/index.php?timeout=15'));

        $this->assertSame(409, $response->getStatusCode());
        $this->assertStringEndsWith('/index.php?timeout=15', (string) $response->headers->get('X-Inertia-Location'));
    }

    public function test_other_redirects_are_left_alone(): void
    {
        $response = app(HandleInertiaRequests::class)->handle($this->inertiaRequest(), fn () => redirect('/shared/user/change-password?first=1'));

        $this->assertSame(302, $response->getStatusCode());
    }
}
