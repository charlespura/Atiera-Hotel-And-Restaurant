<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr3EmployeeLeaveBalancesTest extends TestCase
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

    public function test_leave_view_users_see_only_their_scope_and_old_addresses_redirect(): void
    {
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $base = '/hr3/leave/employee-leave-balance';

        $this->actingAs($manager)->get($base.'?year='.now()->format('Y'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/employee-leave-balance')->where('year', (int) now()->format('Y'))->where('canManageBalance', false)->has('people'));
        $this->actingAs($employee)->get($base)->assertForbidden();
        $this->actingAs($admin)->get($base.'.php?year='.now()->format('Y'))->assertRedirect($base.'?year='.now()->format('Y'));
        $this->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManageBalance', true));
    }

    public function test_hr_can_update_and_delete_an_unused_open_balance(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $balance = DB::table('employee_leave_balance')->whereNull('closed_at')->orderBy('id')->first();
        $this->assertNotNull($balance, 'The seeded database has an open leave balance.');
        $base = '/hr3/leave/employee-leave-balance';
        $this->actingAs($admin)->post($base, [
            'action' => 'update', 'balance_id' => $balance->id, 'total_days' => $balance->total_days,
            'year' => $balance->year, 'employee' => $balance->employee_id,
        ])->assertSessionHas('success', 'Leave balance updated.');
        $this->assertDatabaseHas('employee_leave_balance', ['id' => $balance->id, 'total_days' => $balance->total_days]);

        $unused = DB::table('employee_leave_balance')->whereNull('closed_at')->where('used_days', 0)->orderBy('id')->first();
        if ($unused) {
            $this->post($base, ['action' => 'delete', 'balance_id' => $unused->id, 'year' => $unused->year, 'employee' => $unused->employee_id])
                ->assertSessionHas('success', 'Leave balance deleted.');
            $this->assertDatabaseMissing('employee_leave_balance', ['id' => $unused->id]);
        }
    }

    public function test_year_outside_the_supported_window_falls_back_to_this_year(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($admin)->get('/hr3/leave/employee-leave-balance?year=1900')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/employee-leave-balance')->where('year', (int) now()->format('Y')));
    }
}
