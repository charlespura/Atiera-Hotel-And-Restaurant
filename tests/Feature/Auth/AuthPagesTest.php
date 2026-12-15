<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

final class AuthPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_login_keeps_notices_and_does_not_load_the_staff_shell(): void
    {
        $this->get('/index.php?timeout=10')->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertInertia(fn ($page) => $page->component('auth/login')
                ->where('notice', 'You were signed out after 10 minutes without activity.')
                ->where('loginStep', null)->has('csrf')->missing('shell'));
    }

    public function test_pending_authenticator_step_survives_reload(): void
    {
        $this->withSession(['auth_pending' => ['step' => '2fa', 'started' => time(), 'user_id' => 'private']])
            ->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('auth/login')
            ->where('loginStep', '2fa')->missing('user_id'));
    }

    public function test_recovery_pages_and_invalid_links(): void
    {
        $this->get('/shared/user/forgot-password.php')->assertOk()->assertInertia(fn ($page) => $page
            ->component('auth/forgot-password')->where('showRequestForm', true)->where('showResetForm', false));
        $this->post('/shared/user/forgot-password.php', ['send_reset' => '1'])->assertOk()
            ->assertInertia(fn ($page) => $page->where('messageType', 'error')->where('showRequestForm', true));
        $this->get('/shared/user/reset-password.php')->assertOk()->assertInertia(fn ($page) => $page
            ->component('auth/reset-password')->where('linkValid', false)->missing('row'));
        $this->get('/shared/user/not-me.php')->assertOk()->assertInertia(fn ($page) => $page
            ->component('auth/not-me')->where('state', 'invalid')->where('details', null)->missing('alert'));
    }

    public function test_inertia_navigation_loads_the_auth_document(): void
    {
        $this->get('/shared/user/forgot-password.php', ['X-Inertia' => 'true'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', url('/shared/user/forgot-password.php'));
    }
}
