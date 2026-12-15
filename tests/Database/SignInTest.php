<?php

namespace Tests\Database;

use App\Models\User;
use App\Support\Auth\LoginSecurity;
use App\Support\Db;
use App\Support\FieldCrypto;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Sign-in on the real tables (login_attempts, user_sessions, user_devices, …), rolled back after each test. */
final class SignInTest extends TestCase
{
    use Hr4Parity { setUp as setUpParity; }

    private string $ip;

    private string $userId;

    private string|false $auditDisabled = false;

    protected function setUp(): void
    {
        $this->setUpParity();
        // CI turns the audit trail off for the legacy checks (HR3_AUDIT_DISABLED=1); sign-in must write auth.login, so it is on here.
        $this->auditDisabled = getenv('HR3_AUDIT_DISABLED');
        putenv('HR3_AUDIT_DISABLED');
        config(['database.connections.audit.database' => 'atiera_db_test']);
        // The audit trail writes on its own connection; here it shares the test's transaction, so it does not wait on its locks.
        \Illuminate\Support\Facades\DB::connection('audit')->setPdo(\Illuminate\Support\Facades\DB::connection()->getPdo());
        Mail::fake();
        $this->ip = '10.9.'.random_int(0, 250).'.'.random_int(1, 250);
        $this->withServerVariables(['REMOTE_ADDR' => $this->ip]);
        $this->userId = (string) Db::val("SELECT user_id FROM users WHERE username = 'demo.employee'");
        Db::exec('UPDATE users SET password_hash = ?, is_active = 1, is_verified = 1, two_factor_enabled = 0, two_factor_secret = NULL, consent_accepted_at = NOW(), must_change_password = 0 WHERE user_id = ?',
            [password_hash('Correct-Horse-9', PASSWORD_BCRYPT), $this->userId]);
        Db::exec('DELETE FROM user_devices WHERE user_id = ?', [$this->userId]);
    }

    protected function tearDown(): void
    {
        putenv($this->auditDisabled === false ? 'HR3_AUDIT_DISABLED' : 'HR3_AUDIT_DISABLED='.$this->auditDisabled);
        parent::tearDown();
    }

    /** Send this session's cookie back, as a browser does (the test client starts a new session otherwise). */
    private function keepSession(): void
    {
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    private function signIn(string $password = 'Correct-Horse-9')
    {
        return $this->post('/index.php', ['action' => 'login', 'username' => 'demo.employee', 'password' => $password]);
    }

    public function test_the_sign_in_form_posts_through_the_front_controller(): void
    {
        // The page's form posts to "index.php". A real server runs public/index.php for that address, so Laravel
        // sees the path as "/"; the test client keeps "/index.php" unless it is given the same script name.
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('auth/login')->where('loginStep', null));

        $this->withServerVariables(['SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => public_path('index.php'), 'PHP_SELF' => '/index.php'])
            ->post('/index.php', ['action' => 'login', 'username' => 'demo.employee', 'password' => 'Correct-Horse-9', 'terms' => 'on'])
            ->assertOk()->assertInertia(fn ($page) => $page->component('auth/login')->where('loginStep', 'email'));
        $this->assertSame('/', request()->getPathInfo());

        $this->keepSession();
        Db::exec('UPDATE users SET login_verification_code = ?, login_verification_attempts = 0 WHERE user_id = ?', [password_hash('123456', PASSWORD_DEFAULT), $this->userId]);
        $response = $this->post('/index.php', ['action' => 'verify_device', 'verification_code' => '123456'])->assertStatus(303);
        $this->assertSame('/shared/dashboard', parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertAuthenticatedAs(User::find($this->userId));
    }

    public function test_password_then_email_code_on_a_new_browser(): void
    {
        $this->get('/index.php')->assertOk()->assertInertia(fn ($page) => $page->component('auth/login')->where('loginStep', null));

        $this->signIn('wrong')->assertOk()->assertSee('Invalid username or password.');
        $this->assertGuest();
        $this->assertSame(1, (int) Db::val("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempt_status = 'FAILED'", [$this->ip]));

        $this->signIn()->assertOk()->assertInertia(fn ($page) => $page->component('auth/login')->where('loginStep', 'email'));
        $this->assertGuest();
        $this->post('/index.php', ['action' => 'verify_device', 'verification_code' => '000000'])->assertSee('That code is not right.');

        Db::exec('UPDATE users SET login_verification_code = ?, login_verification_attempts = 0 WHERE user_id = ?', [password_hash('123456', PASSWORD_DEFAULT), $this->userId]);
        $this->post('/index.php', ['action' => 'verify_device', 'verification_code' => '123456'])->assertRedirect('/shared/dashboard');
        $this->assertAuthenticatedAs(User::find($this->userId));
        $this->keepSession();
        $hash = hash('sha256', session()->getId());
        $this->assertDatabaseHas('user_sessions', ['session_hash' => $hash, 'user_id' => $this->userId, 'method' => 'email code', 'ended_at' => null]);
        $this->assertDatabaseHas('user_devices', ['user_id' => $this->userId, 'revoked_at' => null]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'auth.login', 'target_user_id' => $this->userId]);

        $this->get('/shared/user/security')->assertOk();
        $this->post('/logout.php')->assertRedirect('/index.php');
        $this->assertGuest();
        $this->assertNotNull(Db::val('SELECT ended_at FROM user_sessions WHERE session_hash = ?', [$hash]));
    }

    public function test_authenticator_code_and_a_session_ended_elsewhere(): void
    {
        $secret = LoginSecurity::newSecret();
        Db::exec('UPDATE users SET two_factor_enabled = 1, two_factor_secret = ?, two_factor_last_step = NULL WHERE user_id = ?', [app(FieldCrypto::class)->encrypt($secret), $this->userId]);
        $this->signIn()->assertOk()->assertInertia(fn ($page) => $page->component('auth/login')->where('loginStep', '2fa'));
        $this->post('/index.php', ['action' => 'verify_2fa', '2fa_code' => '000000'])->assertSee('That code did not work.');
        $code = (new Google2FA)->getCurrentOtp($secret);
        $this->post('/index.php', ['action' => 'verify_2fa', '2fa_code' => $code])->assertRedirect('/shared/dashboard');
        $this->assertAuthenticated();
        $this->keepSession();

        // Signed out from another browser: the next page goes back to the sign-in page.
        Db::exec("UPDATE user_sessions SET ended_at = NOW(), end_reason = 'signed_out_remotely' WHERE session_hash = ?", [hash('sha256', session()->getId())]);
        $this->get('/shared/user/security')->assertRedirect('/index.php?signedout=1');
        $this->assertGuest();
    }

    public function test_quick_sign_in_code_approved_from_another_account(): void
    {
        $code = $this->postJson('/shared/user/generate-quick-code.php')->assertOk()->json();
        $this->assertTrue($code['success']);
        $this->getJson('/shared/user/check-code-status.php?id='.$code['id'])->assertJson(['success' => true, 'approved' => false]);

        $this->actingAs(User::find($this->userId));
        $this->post('/shared/user/quick-signin', ['action' => 'lookup_code', 'code' => strtolower($code['code'])])->assertRedirect();
        $this->get('/shared/user/quick-signin')->assertOk()->assertInertia(fn ($page) => $page->component('shared/user/quick-signin')->where('pending.type', 'code'));
        $this->post('/shared/user/quick-signin', ['action' => 'approve'])->assertSessionHas('success');
        Auth::logout();

        $status = $this->getJson('/shared/user/check-code-status.php?id='.$code['id'])->assertJson(['approved' => true])->json();
        $this->get('/shared/user/quick-login-redirect.php?token='.$status['token'])->assertRedirect('/shared/dashboard');
        $this->assertAuthenticated();
        $this->get('/shared/user/quick-login-redirect.php?token='.$status['token'])->assertRedirect('/index.php?link=expired');
    }

    public function test_two_factor_setup_on_the_security_page(): void
    {
        $this->actingAs(User::find($this->userId));
        Db::exec("UPDATE users SET username = 'staff.signin.test' WHERE user_id = ?", [$this->userId]); // demo accounts cannot turn 2FA on
        $this->post('/shared/user/security', ['action' => '2fa_start'])->assertRedirect();
        $secret = app(FieldCrypto::class)->decrypt((string) Db::val('SELECT two_factor_secret FROM users WHERE user_id = ?', [$this->userId]));
        $this->assertSame(32, strlen((string) $secret));
        $this->get('/shared/user/security')->assertInertia(fn ($page) => $page->component('shared/user/security')->where('twoFactor.settingUp', true));
        $this->post('/shared/user/security', ['action' => '2fa_confirm', 'code' => (new Google2FA)->getCurrentOtp($secret)])->assertSessionHas('success');
        $this->assertSame(1, (int) Db::val('SELECT two_factor_enabled FROM users WHERE user_id = ?', [$this->userId]));
        $this->assertSame(10, (int) Db::val('SELECT COUNT(*) FROM user_recovery_codes WHERE user_id = ? AND used = 0', [$this->userId]));
    }
}
