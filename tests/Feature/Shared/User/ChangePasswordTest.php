<?php

namespace Tests\Feature\Shared\User;

use App\Models\User;
use App\Shared\User\PasswordService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ChangePasswordTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::table('users', function (Blueprint $t) {
            $t->string('password_hash')->nullable();
            $t->string('email')->nullable();
            $t->boolean('must_change_password')->default(false);
            $t->dateTime('temp_password_expires')->nullable();
        });
        Schema::create('user_sessions', function (Blueprint $t) {
            $t->string('session_hash')->primary();
            $t->string('user_id');
            $t->dateTime('ended_at')->nullable();
            $t->string('end_reason')->nullable();
        });
        Schema::create('user_devices', function (Blueprint $t) {
            $t->string('device_id')->primary();
            $t->string('user_id');
            $t->string('remember_hash')->nullable();
            $t->string('remember_prev_hash')->nullable();
            $t->dateTime('remember_until')->nullable();
        });
    }

    private function person(string $id, string $password): void
    {
        Hr4Schema::user($id);
        DB::table('users')->where('user_id', $id)->update(['password_hash' => password_hash($password, PASSWORD_BCRYPT), 'email' => $id.'@example.test']);
        DB::table('user_sessions')->insert([
            ['session_hash' => $id.'-this', 'user_id' => $id, 'ended_at' => null, 'end_reason' => null],
            ['session_hash' => $id.'-other', 'user_id' => $id, 'ended_at' => null, 'end_reason' => null],
        ]);
        DB::table('user_devices')->insert(['device_id' => $id.'-phone', 'user_id' => $id, 'remember_hash' => 'h', 'remember_prev_hash' => 'p', 'remember_until' => '2027-01-01 00:00:00']);
    }

    public function test_page_opens_for_anyone_signed_in_and_the_old_address_redirects(): void
    {
        $this->person('u-staff', 'Old-password1');
        $this->actingAs(User::findOrFail('u-staff'));
        $this->get('/shared/user/change-password')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('shared/user/change-password')->where('mustChange', false)->where('signOut', false));
        $this->get('/shared/user/change-password.php?first=1')->assertStatus(308)->assertRedirect('/shared/user/change-password?first=1');

        auth()->logout();
        $this->get('/shared/user/change-password')->assertRedirect();
    }

    public function test_checks_keep_the_legacy_messages_and_order(): void
    {
        $this->person('u-staff', 'Old-password1');
        $this->actingAs(User::findOrFail('u-staff'));
        $post = fn (string $current, string $new, string $confirm) => $this->post('/shared/user/change-password', [
            'current_password' => $current, 'new_password' => $new, 'confirm_password' => $confirm,
        ])->assertRedirect('/shared/user/change-password');

        $post('', 'New-password1', 'New-password1')->assertSessionHas('danger', ' All fields are required');
        $post('Old-password1', 'New-password1', '0')->assertSessionHas('danger', ' All fields are required');
        $post('Old-password1', 'New-password1', 'New-password2')->assertSessionHas('danger', ' New password and confirmation do not match');
        $post('Old-password1', 'short', 'short')->assertSessionHas('danger', ' Password must be at least 8 characters long');
        $post('Wrong-password', 'New-password1', 'New-password1')->assertSessionHas('danger', ' Current password is incorrect');
        $post('Old-password1', 'Old-password1', 'Old-password1')->assertSessionHas('danger', ' Choose a new password that is different from the current one');

        $this->assertTrue(password_verify('Old-password1', (string) DB::table('users')->where('user_id', 'u-staff')->value('password_hash')));
        $this->assertSame(0, DB::table('user_sessions')->whereNotNull('ended_at')->count());
    }

    public function test_a_change_signs_out_the_other_sessions_and_this_one_after_five_seconds(): void
    {
        $this->person('u-staff', 'Old-password1');
        $this->person('u-other', 'Other-password1');
        $this->actingAs(User::findOrFail('u-staff'));

        $this->post('/shared/user/change-password', ['current_password' => 'Old-password1', 'new_password' => 'New-password1', 'confirm_password' => 'New-password1'])
            ->assertRedirect('/shared/user/change-password')
            ->assertSessionHas('success', 'Password changed successfully. Your other sessions were signed out. You will be logged out in 5 seconds.');
        $hash = (string) DB::table('users')->where('user_id', 'u-staff')->value('password_hash');
        $this->assertTrue(password_verify('New-password1', $hash));
        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertSame(['password_changed', 'password_changed'], DB::table('user_sessions')->where('user_id', 'u-staff')->orderBy('session_hash')->pluck('end_reason')->all());
        $this->assertNull(DB::table('user_devices')->where('user_id', 'u-staff')->value('remember_hash'));
        $this->assertSame(0, DB::table('user_sessions')->where('user_id', 'u-other')->whereNotNull('ended_at')->count());
        $this->assertSame('h', DB::table('user_devices')->where('user_id', 'u-other')->value('remember_hash'));

        $this->get('/shared/user/change-password')->assertInertia(fn (AssertableInertia $page) => $page->where('signOut', true));
    }

    public function test_a_one_time_password_is_replaced_and_this_session_is_kept(): void
    {
        $this->person('u-new', 'One-time-pass1');
        DB::table('users')->where('user_id', 'u-new')->update(['must_change_password' => 1, 'temp_password_expires' => '2026-12-13 00:00:00']);

        $result = app(PasswordService::class)->change('u-new', 'One-time-pass1', 'My-own-password1', 'My-own-password1', true, 'u-new-this');

        $this->assertSame('success', $result[1]);
        $row = DB::table('users')->where('user_id', 'u-new')->first();
        $this->assertSame(0, (int) $row->must_change_password);
        $this->assertNull($row->temp_password_expires);
        $this->assertNull(DB::table('user_sessions')->where('session_hash', 'u-new-this')->value('ended_at'));
        $this->assertSame('password_changed', DB::table('user_sessions')->where('session_hash', 'u-new-other')->value('end_reason'));
    }
}
