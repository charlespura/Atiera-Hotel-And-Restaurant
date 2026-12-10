<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr3LeaveCalendarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }
        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    public function test_calendar_is_scoped_for_managers_and_selectable_for_hr(): void
    {
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $month = now()->format('Y-m');
        $departmentId = (string) DB::table('employees')->where('user_id', $manager->user_id)->value('department_id');
        $base = '/hr3/leave/calendar';

        $this->actingAs($manager)->get($base.'?month='.$month)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/calendar')->where('all', false)->where('month', $month)->where('departmentId', $departmentId)->has('byDate'));
        $this->actingAs($employee)->get($base)->assertForbidden();
        $this->actingAs($admin)->get($base.'?month='.$month.'&department='.urlencode($departmentId))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/calendar')->where('all', true)->where('departmentId', $departmentId)->has('departments'));
        $this->get($base.'.php?month='.$month)->assertRedirect($base.'?month='.$month);
    }

    public function test_invalid_month_falls_back_to_the_current_month(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($admin)->get('/hr3/leave/calendar?month=2026-19')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/calendar')->where('month', now()->format('Y-m')));
    }
}
