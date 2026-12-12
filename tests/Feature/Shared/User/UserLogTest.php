<?php

namespace Tests\Feature\Shared\User;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class UserLogTest extends TestCase
{
    private string $base = '/shared/user/user-log';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('user_profiles', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
        });
        Schema::create('user_logins', function (Blueprint $t) {
            $t->increments('log_id');
            $t->string('user_id')->nullable();
            $t->dateTime('login_time');
            $t->dateTime('logout_time')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->string('login_status')->default('SUCCESS');
        });
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_admins_see_the_activity_and_the_sign_ins(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        DB::table('users')->insert(['user_id' => 'u-ana', 'username' => 'ana.reyes']);
        DB::table('user_profiles')->insert(['user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Reyes']);
        DB::table('roles')->insert([['role_id' => 'r-emp', 'name' => 'Employee'], ['role_id' => 'r-cash', 'name' => 'Cashier']]);
        DB::table('user_roles')->insert([['role_id' => 'r-emp', 'user_id' => 'u-ana'], ['role_id' => 'r-cash', 'user_id' => 'u-ana']]);
        DB::table('user_logins')->insert([
            ['user_id' => 'u-ana', 'login_time' => '2026-12-12 08:00:00', 'logout_time' => '2026-12-12 09:00:00', 'ip_address' => '10.0.0.5', 'user_agent' => 'Firefox', 'login_status' => 'SUCCESS'],
            ['user_id' => 'u-ana', 'login_time' => '2026-12-11 08:00:00', 'logout_time' => null, 'ip_address' => '10.0.0.5', 'user_agent' => 'Firefox', 'login_status' => 'FAILED'],
            ['user_id' => 'u-ana', 'login_time' => '2026-12-11 07:00:00', 'logout_time' => null, 'ip_address' => '10.0.0.9', 'user_agent' => 'Safari', 'login_status' => 'SUCCESS'],
            ['user_id' => null, 'login_time' => '2026-11-13 08:00:00', 'logout_time' => null, 'ip_address' => '1.2.3.4', 'user_agent' => 'curl', 'login_status' => 'FAILED'],
            ['user_id' => null, 'login_time' => '2026-11-12 23:00:00', 'logout_time' => null, 'ip_address' => '1.2.3.4', 'user_agent' => 'curl', 'login_status' => 'FAILED'],
            ['user_id' => null, 'login_time' => '2026-12-12 09:30:00', 'logout_time' => null, 'ip_address' => '1.2.3.4', 'user_agent' => 'curl', 'login_status' => 'NOT_VERIFIED'],
        ]);

        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/user-log')
            ->has('activity.days', 30)->where('activity.days.0.date', '2026-11-13')->where('activity.days.0.failed', 1)
            ->where('activity.days.29.date', '2026-12-12')->where('activity.days.29.success', 1)->where('activity.days.28.failed', 1)
            ->where('activity.success', 2)->where('activity.failed', 2)->where('activity.success_rate', '50.00')->where('activity.failure_rate', '50.00')
            ->where('total', 6)->has('rows', 6)
            ->where('rows.0.login_status', 'NOT_VERIFIED')->where('rows.1.full_name', 'Ana Reyes')->where('rows.1.roles', 'Cashier, Employee')
            ->where('rows.1.username', 'ana.reyes')->where('rows.5.login_time', '2026-11-12 23:00:00'));

        $this->get($this->base.'?q=ana+cash')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 3));
        $this->get($this->base.'?q=Reyes&status=FAILED')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 1)->where('rows.0.login_time', '2026-12-11 08:00:00'));
        $this->get($this->base.'?sort=ip&dir=asc&status=weird&page=9')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters.status', '')->where('page', 1)->where('rows.0.ip_address', '1.2.3.4')->where('rows.5.ip_address', '10.0.0.9'));
    }

    public function test_nobody_tried_shows_the_legacy_rates(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activity.success_rate', '100.00')->where('activity.failure_rate', '0.00')->where('total', 0)->where('pages', 1));
    }

    public function test_managers_open_it_and_staff_cannot(): void
    {
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-mgr', 'department_id' => 'd1', 'first_name' => 'M', 'last_name' => 'G']);
        $this->actingAs(Hr4Schema::user('u-mgr', ['leave.approve' => 'department']));
        $this->get($this->base)->assertOk();
        $this->actingAs(Hr4Schema::user('u-staff', ['leave.request' => 'own']));
        $this->get($this->base)->assertForbidden();
        $this->get($this->base.'.php?q=x')->assertRedirect($this->base.'?q=x')->assertStatus(308);
    }
}
