<?php

namespace Tests\Feature\Auth;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * The "Still there?" box (resources/js/components/shell/idle-warning.tsx) needs the person's session timeout on every
 * page, "Stay signed in" (keepalive.php) answers with it, and its sign-out after the timeout names the minutes.
 */
final class IdleWarningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('system_settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('setting_value');
            $t->string('updated_by')->nullable();
        });
        DB::table('system_settings')->insert(['setting_key' => 'session_idle_minutes', 'setting_value' => '25']);
    }

    public function test_every_page_shares_the_session_timeout_in_seconds(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['system.settings.manage' => 'all']));
        $this->get('/shared/settings/session-timeout')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('idleSeconds', 25 * 60));
    }

    public function test_roles_that_must_use_2fa_never_get_more_than_15_minutes(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['system.settings.manage' => 'all', 'security.2fa.required' => 'all']));
        $this->get('/shared/settings/session-timeout')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('idleSeconds', 15 * 60));
    }

    public function test_stay_signed_in_answers_with_the_current_timeout(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->postJson('/shared/user/keepalive.php')->assertOk()->assertJson(['success' => true, 'idle_seconds' => 25 * 60]);
    }

    public function test_a_page_that_refreshes_itself_does_not_keep_the_person_signed_in(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['system.settings.manage' => 'all']));
        $earlier = time() - 600;

        $this->withSession(['last_activity' => $earlier])->get('/shared/settings/session-timeout', ['X-Background-Refresh' => '1'])
            ->assertOk()->assertSessionHas('last_activity', $earlier);

        $this->withSession(['last_activity' => $earlier])->get('/shared/settings/session-timeout')->assertOk();
        self::assertGreaterThan($earlier, session('last_activity'));
    }

    public function test_the_timeout_sign_out_names_the_minutes_on_the_sign_in_page(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->post('/logout.php', ['timeout' => '25'])->assertRedirect('/index.php?timeout=25');

        $this->actingAs(Hr4Schema::user('u-staff2'));
        $this->post('/logout.php', ['timeout' => '1'])->assertRedirect('/index.php?timeout=1');

        $this->actingAs(Hr4Schema::user('u-staff3'));
        $this->post('/logout.php', ['timeout' => '999'])->assertRedirect('/index.php?timeout=1');
    }
}
