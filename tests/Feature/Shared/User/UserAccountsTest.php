<?php

namespace Tests\Feature\Shared\User;

use App\Shared\User\UserAccountService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class UserAccountsTest extends TestCase
{
    private string $base = '/shared/user/user-profile';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::table('users', function (Blueprint $t) {
            $t->string('email')->nullable();
            $t->string('password_hash')->nullable();
            $t->string('reference_image')->nullable();
            $t->boolean('is_verified')->default(false);
            $t->string('verification_token')->nullable();
            $t->dateTime('verification_expires')->nullable();
            $t->dateTime('last_login')->nullable();
            $t->boolean('must_change_password')->default(false);
            $t->dateTime('temp_password_expires')->nullable();
            $t->dateTime('invited_at')->nullable();
            $t->dateTime('created_at')->nullable();
        });
        Schema::create('user_profiles', function (Blueprint $t) {
            $t->string('user_id')->primary();
            foreach (['first_name', 'last_name', 'phone', 'address', 'timezone', 'locale'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::table('employees', fn (Blueprint $t) => $t->string('phone')->nullable());
        Schema::create('password_resets', function (Blueprint $t) {
            $t->string('user_id');
            $t->string('token');
            $t->dateTime('expires_at');
        });
        Schema::create('login_attempts', function (Blueprint $t) {
            $t->increments('attempt_id');
            $t->string('user_id')->nullable();
            $t->string('lock_scope')->nullable();
            $t->dateTime('lock_expires_at')->nullable();
        });
        PrivacyTest::table();
        $this->root = sys_get_temp_dir().'/atiera-faces-'.bin2hex(random_bytes(4));
        config(['filesystems.disks.private_files.root' => $this->root]);
        DB::table('roles')->insert([['role_id' => 'r-admin', 'name' => 'Admin'], ['role_id' => 'r-emp', 'name' => 'Employee']]);
        DB::table('users')->insert([
            ['user_id' => 'u-ana', 'username' => 'ana', 'email' => 'ana@example.test', 'is_verified' => 1, 'last_login' => '2026-12-10 08:00:00', 'created_at' => '2026-12-01 08:00:00'],
            ['user_id' => 'u-new', 'username' => 'new', 'email' => 'new@example.test', 'is_verified' => 0, 'last_login' => null, 'created_at' => '2026-01-01 08:00:00'],
            ['user_id' => 'u-boss', 'username' => 'boss', 'email' => null, 'is_verified' => 1, 'last_login' => '2026-10-01 08:00:00', 'created_at' => '2025-01-01 08:00:00'],
        ]);
        DB::table('user_roles')->insert([['role_id' => 'r-emp', 'user_id' => 'u-ana'], ['role_id' => 'r-admin', 'user_id' => 'u-boss']]);
        DB::table('user_profiles')->insert(['user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'timezone' => 'Asia/Manila', 'locale' => 'fil_PH']);
        DB::table('password_resets')->insert(['user_id' => 'u-new', 'token' => 'x', 'expires_at' => '2026-12-13 09:00:00']);
        DB::table('employees')->insert(['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz']);
        $this->travelTo('2026-12-12 10:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_status_follows_the_legacy_rules(): void
    {
        $now = CarbonImmutable::parse('2026-12-12 10:00:00');
        $this->assertSame('Disabled', UserAccountService::status(['is_active' => 0], $now)[0]);
        $this->assertSame(['Locked', 'danger', 'Too many wrong passwords until 10:30 AM'], UserAccountService::status(['is_active' => 1, 'locked_until' => '2026-12-12 10:30:00'], $now));
        $this->assertSame('Password expired', UserAccountService::status(['must_change_password' => 1, 'temp_password_expires' => '2026-12-12 09:00:00'], $now)[0]);
        $this->assertSame('One-time password', UserAccountService::status(['must_change_password' => 1, 'temp_password_expires' => '2026-12-13 09:00:00'], $now)[0]);
        $this->assertSame(['Invited', 'info', 'Invite link valid until Dec 13, 9:00 AM'], UserAccountService::status(['invite_expires' => '2026-12-13 09:00:00'], $now));
        $this->assertSame('Invite expired', UserAccountService::status([], $now)[0]);
        $this->assertSame(['Active', 'success', 'Last sign-in Dec 10, 2026'], UserAccountService::status(['last_login' => '2026-12-10 08:00:00'], $now));
        $this->assertSame('You cannot delete your own account.', UserAccountService::blockReason('delete', 'u1', [], 'u1', true));
        $this->assertNull(UserAccountService::blockReason('edit', 'u1', [], 'u1', false));
        $this->assertSame('Use Change password or Sign-in & security for your own account.', UserAccountService::blockReason('otp', 'u1', [], 'u1', true));
        $this->assertSame('Only a Super Admin can change an Admin or Super Admin account.', UserAccountService::blockReason('edit', 'u2', ['Admin'], 'u1', false));
        $this->assertNull(UserAccountService::blockReason('delete', 'u2', ['Admin'], 'u1', true));
    }

    public function test_an_admin_sees_every_account_and_acts_on_them(): void
    {
        $this->actingAs(Hr4Schema::user('u-me', ['user.manage' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/user-profile')
            ->where('canManage', true)->where('canInvite', true)->has('rows', 4)
            ->where('totals.users', 4)->where('totals.verified', 2)->where('totals.active', 1)->where('totals.recent', 1)->where('totals.employees', 1)
            ->where('rows.0.username', 'ana')->where('rows.0.roles', 'Employee')->where('rows.0.status', 'Active')->where('rows.0.can.edit', true)->where('rows.0.can.invite', false)
            ->where('rows.1.username', 'boss')->where('rows.1.can.edit', false)->where('rows.1.blocked', 'Only a Super Admin can change an Admin or Super Admin account.')
            ->where('rows.2.username', 'new')->where('rows.2.status', 'Invited')->where('rows.2.can.invite', true)
            ->where('rows.3.username', 'u-me')->where('rows.3.can.delete', false)->where('rows.3.can.otp', false)->where('rows.3.can.edit', true));

        $this->post($this->base, ['action' => 'delete', 'user_id' => 'u-boss'])->assertSessionHas('danger', 'Only a Super Admin can change an Admin or Super Admin account.');
        $this->post($this->base, ['action' => 'delete', 'user_id' => 'u-me'])->assertSessionHas('danger', 'You cannot delete your own account.');
        $this->post($this->base, ['action' => 'delete', 'user_id' => 'gone'])->assertSessionHas('danger', 'That account no longer exists.');
        $this->post($this->base, ['action' => 'nope', 'user_id' => 'u-ana'])->assertSessionHasErrors('action');
        $this->withSession(['step_up_until' => 0])->post($this->base, ['action' => 'disable', 'user_id' => 'u-ana'])->assertRedirectContains('/shared/user/step-up');

        $this->withSession(['step_up_until' => time() + 600]);
        $this->post($this->base, ['action' => 'disable', 'user_id' => 'u-ana'])->assertSessionHas('success', 'Turned off ana. They were signed out everywhere.');
        $this->assertDatabaseHas('users', ['user_id' => 'u-ana', 'is_active' => 0]);
        $this->post($this->base, ['action' => 'enable', 'user_id' => 'u-ana'])->assertSessionHas('success', 'Turned on ana.');
        $this->post($this->base, ['action' => 'otp', 'user_id' => 'u-new'])->assertRedirect($this->base)->assertSessionHas('one_time_password.username', 'new');
        $this->assertDatabaseHas('users', ['user_id' => 'u-new', 'must_change_password' => 1]);
        $this->post($this->base, ['action' => 'invite', 'user_id' => 'u-ana'])->assertSessionHas('success', 'A new invite was emailed to ana.');
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.invite.sent', 'target_user_id' => 'u-ana']);

        $this->post($this->base, ['action' => 'update', 'user_id' => 'u-ana', 'phone' => '123'])->assertSessionHasErrors(['phone' => 'Enter an 11-digit phone number, such as 09171234567.']);
        $this->post($this->base, ['action' => 'update', 'user_id' => 'u-ana', 'timezone' => 'Mars/Base'])->assertSessionHasErrors('timezone');
        $this->post($this->base, ['action' => 'update', 'user_id' => 'u-ana', 'reference_image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('reference_image');
        // No clock-in face photo without the person's own yes (Data privacy).
        $this->post($this->base, ['action' => 'update', 'user_id' => 'u-ana', 'first_name' => 'Anna', 'reference_image' => UploadedFile::fake()->image('face.jpg', 40, 40)])
            ->assertSessionHasErrors('reference_image');
        $this->assertNull(DB::table('users')->where('user_id', 'u-ana')->value('reference_image'));
        PrivacyTest::agree('u-ana');
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('rows.0.face', 'given')->where('rows.2.face', null));
        $this->post($this->base, ['action' => 'update', 'user_id' => 'u-ana', 'first_name' => 'Anna', 'last_name' => 'Cruz', 'phone' => '09171234567',
            'address' => 'Makati', 'timezone' => 'Asia/Manila', 'locale' => 'en', 'reference_image' => UploadedFile::fake()->image('face.jpg', 40, 40)])
            ->assertRedirect($this->base)->assertSessionHas('success', "Saved ana's details.");
        $this->assertDatabaseHas('user_profiles', ['user_id' => 'u-ana', 'first_name' => 'Anna', 'phone' => '09171234567', 'locale' => 'en']);
        $this->assertDatabaseHas('employees', ['employee_id' => 'e-ana', 'phone' => '09171234567']);
        $stored = (string) DB::table('users')->where('user_id', 'u-ana')->value('reference_image');
        $this->assertMatchesRegularExpression('~^private:faces/[a-f0-9]{32}\.jpg$~', $stored);
        $this->assertFileExists($this->root.'/'.substr($stored, 8));
        $this->post($this->base, ['action' => 'update', 'user_id' => 'u-new', 'first_name' => 'Nico', 'locale' => 'en'])->assertSessionHas('success');
        $this->assertDatabaseHas('user_profiles', ['user_id' => 'u-new', 'first_name' => 'Nico', 'timezone' => null]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.profile.update', 'target_user_id' => 'u-new']);

        $this->post($this->base, ['action' => 'delete', 'user_id' => 'u-ana'])->assertSessionHas('success', 'Deleted the account ana.');
        $this->assertDatabaseMissing('users', ['user_id' => 'u-ana']);
        $this->assertDatabaseMissing('user_profiles', ['user_id' => 'u-ana']);
        $this->assertDatabaseHas('employees', ['employee_id' => 'e-ana', 'user_id' => null]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'user.delete', 'target_user_id' => 'u-ana']);
    }

    public function test_managers_only_view_and_staff_cannot_open_it(): void
    {
        DB::table('employees')->insert(['employee_id' => 'e-mgr', 'user_id' => 'u-mgr', 'department_id' => 'd1', 'first_name' => 'M', 'last_name' => 'G']);
        $this->actingAs(Hr4Schema::user('u-mgr', ['leave.approve' => 'department']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false)->where('canInvite', false)->where('rows.0.can', null));
        $this->post($this->base, ['action' => 'disable', 'user_id' => 'u-ana'])->assertForbidden();
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }
}
