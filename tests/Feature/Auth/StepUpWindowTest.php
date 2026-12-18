<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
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
        $request->headers->set('X-Step-Up-Visit', 'visit-123');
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
        $this->assertSame('visit-123', $request->session()->get('step_up_prompt')['visit']);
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

    private function signIn(): void
    {
        Hr4Schema::access();
        Schema::table('users', function (Blueprint $table) {
            $table->string('password_hash')->nullable();
            $table->dateTime('stepup_locked_until')->nullable();
        });
        Schema::create('security_stepup_attempts', function (Blueprint $table) {
            $table->string('user_id');
            $table->dateTime('attempted_at');
        });
        $this->actingAs(Hr4Schema::user('tester'));
        DB::table('users')->where('user_id', 'tester')->update(['password_hash' => password_hash('correct', PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    public function test_modal_confirmation_returns_inline_errors_and_reuses_the_five_minute_session(): void
    {
        $this->signIn();
        $url = '/shared/user/step-up';
        $this->getJson($url.'?check=action')->assertExactJson(['required' => true]);
        $this->getJson($url.'?check=timesheet_report')->assertExactJson(['required' => false]);
        $this->getJson($url.'?check=audit_trail')->assertExactJson(['required' => true]);
        $this->postJson($url, ['modal' => true, 'password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('password')->assertSessionMissing('step_up_until');
        $start = time();
        $this->postJson($url, ['modal' => true, 'password' => 'correct'])->assertExactJson(['confirmed' => true])
            ->assertSessionHas('step_up_until', fn ($until) => $until >= $start + 300 && $until <= time() + 300);
        $this->assertDatabaseCount('security_stepup_attempts', 0);
        $this->getJson($url.'?check=action')->assertExactJson(['required' => false]);
        $this->withSession(['step_up_until' => time() - 1])->getJson($url.'?check=action')->assertExactJson(['required' => true]);
    }

    public function test_modal_respects_lockout_after_five_wrong_passwords(): void
    {
        $this->signIn();
        foreach (['wrong', 'wrong', 'wrong', 'wrong', 'wrong', 'correct'] as $password) {
            $this->postJson('/shared/user/step-up', ['modal' => true, 'password' => $password])
                ->assertUnprocessable()->assertJsonValidationErrors('password')->assertSessionMissing('step_up_until');
        }
        $this->assertDatabaseCount('security_stepup_attempts', 5);
    }
}
