<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr3LeaveBlackoutsTest extends TestCase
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

    public function test_only_company_wide_leave_approvers_can_manage_blackouts(): void
    {
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $base = '/hr3/leave/blackouts';

        $this->actingAs($manager)->get($base)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/blackouts')->has('rows')->has('departments')->has('types'));
        $this->get($base.'.php?tab=recent')->assertRedirect($base.'?tab=recent');
    }

    public function test_hr_can_add_remove_blackouts_and_save_leave_type_exemptions(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $base = '/hr3/leave/blackouts';
        $name = 'Migration test blackout '.bin2hex(random_bytes(4));
        $start = now()->addDays(40)->toDateString();
        $end = now()->addDays(44)->toDateString();

        $this->actingAs($admin)->post($base, ['action' => 'add', 'name' => $name, 'start_date' => $start, 'end_date' => $end, 'department_id' => ''])
            ->assertSessionHas('success');
        $id = (int) DB::table('leave_blackouts')->where('name', $name)->value('blackout_id');
        $this->assertGreaterThan(0, $id);
        $this->assertDatabaseHas('leave_blackouts', ['blackout_id' => $id, 'start_date' => $start, 'end_date' => $end, 'department_id' => null]);

        $typeId = (int) DB::table('leave_types')->value('leave_type_id');
        $this->post($base, ['action' => 'exempt', 'exempt' => [(string) $typeId]])->assertSessionHas('success');
        $this->assertDatabaseHas('leave_types', ['leave_type_id' => $typeId, 'ignores_blackout' => 1]);
        $this->post($base, ['action' => 'delete', 'blackout_id' => $id])->assertSessionHas('info');
        $this->assertDatabaseMissing('leave_blackouts', ['blackout_id' => $id]);
    }

    public function test_invalid_blackout_ranges_are_rejected(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($admin)->post('/hr3/leave/blackouts', [
            'action' => 'add', 'name' => 'Too long', 'start_date' => now()->addDays(50)->toDateString(),
            'end_date' => now()->addDays(90)->toDateString(), 'department_id' => '',
        ])->assertSessionHas('danger', 'A blackout can be at most 31 days.');
    }
}
