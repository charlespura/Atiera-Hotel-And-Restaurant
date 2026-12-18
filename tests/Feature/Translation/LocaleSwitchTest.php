<?php

namespace Tests\Feature\Translation;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\Locale;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * The English / Filipino switch: POST /locale keeps the choice (account, session, cookie), only goes back to this
 * site, and the SetLocale middleware speaks the saved language on the next page.
 */
final class LocaleSwitchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Hr4Schema::access();
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 8)->default('en');
        });
        // A small page that says which language the request got.
        Route::middleware('web')->get('/_test/locale', fn () => app()->getLocale());
    }

    public function test_a_guest_switch_is_kept_in_the_session_and_a_cookie(): void
    {
        $response = $this->from('/index.php')->post('/locale', ['locale' => 'fil']);

        $response->assertRedirect('/index.php');
        $response->assertSessionHas(Locale::COOKIE, 'fil');
        $response->assertCookie(Locale::COOKIE, 'fil');
        $this->get('/_test/locale')->assertSeeText('fil');
    }

    public function test_the_cookie_remembers_the_language_after_the_session_ends(): void
    {
        $this->withCookie(Locale::COOKIE, 'fil')->get('/_test/locale')->assertSeeText('fil');
    }

    public function test_a_signed_in_switch_is_saved_on_the_account(): void
    {
        $this->actingAs(Hr4Schema::user('u-locale'));

        $this->from('/shared/dashboard')->post('/locale', ['locale' => 'fil'])->assertRedirect('/shared/dashboard');

        $this->assertSame('fil', DB::table('users')->where('user_id', 'u-locale')->value('locale'));
    }

    public function test_the_account_language_wins_over_this_browser(): void
    {
        Hr4Schema::user('u-saved');
        DB::table('users')->where('user_id', 'u-saved')->update(['locale' => 'fil']);
        $this->actingAs(User::findOrFail('u-saved'));

        $this->withSession([Locale::COOKIE => 'en'])->get('/_test/locale')->assertSeeText('fil');
    }

    public function test_only_english_and_filipino_are_accepted(): void
    {
        $this->from('/index.php')->post('/locale', ['locale' => 'de'])->assertSessionHasErrors('locale');
        $this->from('/index.php')->post('/locale', [])->assertSessionHasErrors('locale');
        $this->withSession([Locale::COOKIE => 'de'])->get('/_test/locale')->assertSeeText('en');
    }

    public function test_it_never_sends_people_to_another_site(): void
    {
        $this->from('https://example.org/phish')->post('/locale', ['locale' => 'fil'])->assertRedirect('/');
    }

    public function test_language_switch_rejects_unsafe_return_addresses(): void
    {
        foreach (['javascript:alert(1)', '//example.org/phish', '/\\\\example.org/phish', 'https://localhost:9999/phish'] as $referer) {
            $this->from($referer)->post('/locale', ['locale' => 'fil'])->assertRedirect('/');
        }
    }

    public function test_the_pages_get_the_language(): void
    {
        $request = Request::create('/shared/dashboard');
        $request->setLaravelSession($this->app['session.store']);
        $request->session()->put(Locale::COOKIE, 'fil');
        (new SetLocale)->handle($request, fn () => response(''));

        $this->assertSame('fil', app()->getLocale());
        $this->assertSame('fil', app(HandleInertiaRequests::class)->share($request)['locale']);
        $this->assertSame('fil-PH', Locale::intl());
    }
}
