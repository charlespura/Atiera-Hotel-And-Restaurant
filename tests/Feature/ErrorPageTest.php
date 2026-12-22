<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/** The friendly error page (App\Support\ErrorPage): same status code, plain words, and nothing internal shown. */
final class ErrorPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.debug' => false]);
        Hr4Schema::access();
        Route::middleware('web')->group(function (): void {
            Route::any('/_test/error/{status}', fn (string $status) => abort((int) $status, $status === '403' ? 'You can plan only your own department.' : 'SQLSTATE secret'));
            Route::any('/_test/crash', fn () => throw new RuntimeException('SQLSTATE secret'));
        });
    }

    /** @return array<string, string> */
    private function inertia(): array
    {
        return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')), 'referer' => url('/shared/dashboard')];
    }

    public function test_each_error_keeps_its_status_and_hides_internal_messages(): void
    {
        foreach ([404, 419, 429, 500, 503] as $status) {
            $this->get("/_test/error/$status")->assertStatus($status)->assertDontSee('SQLSTATE')
                ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/error')->where('status', $status)->where('message', null)->where('home', '/'));
        }
        $this->get('/_test/crash')->assertStatus(500)->assertDontSee('SQLSTATE')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/error'));
        $this->get('/_test/error/403')->assertForbidden()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('message', 'You can plan only your own department.'));
    }

    public function test_an_unknown_address_keeps_the_menu_for_staff_and_the_right_home_for_guests(): void
    {
        $this->get('/booking/nothing-here')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page->where('home', '/booking')->where('shell', null));
        $this->actingAs(Hr4Schema::user('u-ana'));
        $this->get('/hr9/nothing-here')->assertNotFound()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/error')->where('home', '/shared/dashboard')->has('shell.sections'));
    }

    public function test_a_failed_action_goes_back_to_its_page_with_a_message(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $this->post('/_test/error/403', [], $this->inertia())->assertRedirect('/shared/dashboard')->assertSessionHas('danger', 'You can plan only your own department.');
        $this->delete('/_test/error/404', [], $this->inertia())->assertStatus(303)->assertSessionHas('danger', 'That record no longer exists. Open the page again to see the latest list.');
        $this->post('/_test/crash', [], $this->inertia())->assertSessionHas('danger', 'Something went wrong. Check whether your change was saved, then try again. Tell IT if it keeps happening.');
    }

    public function test_api_answers_and_files_are_left_alone(): void
    {
        $this->getJson('/_test/error/404')->assertNotFound()->assertJsonStructure(['message']);
        $this->assertStringNotContainsString('shared/error', (string) $this->get('/_test/error/404', ['Accept' => 'image/webp,*/*'])->assertNotFound()->getContent());
    }
}
