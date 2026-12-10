<?php

namespace Tests\Database;

use App\Hr3\Leave\LeaveTypeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3LeaveTypesTest extends TestCase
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

    public function test_leave_types_match_legacy_and_permissions_separate_viewing_from_management(): void
    {
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'app/Hr3/Leave/leave.php';
            $service = new Atiera\Hr3\Leave\LeaveTypeService();
            $types = $service->all();
            echo json_encode([$types, array_map([$service, 'rulesText'], $types)], JSON_THROW_ON_ERROR);
            PHP,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$legacyTypes, $legacyRules] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertEquals($legacyTypes, app(LeaveTypeService::class)->all());
        $this->assertSame($legacyRules, array_map([LeaveTypeService::class, 'rulesText'], $legacyTypes));

        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $base = '/hr3/leave/leave-type';
        $this->actingAs($manager)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/leave-type')->where('canManage', false)->where('types', $legacyTypes));
        $this->post($base, ['action' => 'delete', 'leave_type_id' => 1])->assertForbidden();
        $this->actingAs($employee)->get($base)->assertForbidden();
        $this->actingAs($admin)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/leave/leave-type')->where('canManage', true)->where('types', $legacyTypes));
        $this->get($base.'.php?edit=new')->assertRedirect($base.'?edit=new');
    }

    public function test_hr_can_create_update_and_delete_a_leave_type(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $base = '/hr3/leave/leave-type';
        $name = 'Migration test leave '.bin2hex(random_bytes(4));
        $data = [
            'action' => 'save', 'leave_name' => $name, 'description' => 'Created for migration verification.',
            'max_days_per_year' => '8', 'gender' => 'Both', 'is_paid' => '1', 'balance_rule' => 'yearly',
            'count_rule' => 'work_days', 'min_service_months' => '6', 'max_events' => '', 'carry_over_max' => '2.5',
            'attachment_after_days' => '3', 'notice_days' => '4', 'convertible' => '1',
        ];
        $this->actingAs($admin)->post($base, $data)->assertSessionHas('success');
        $id = (int) DB::table('leave_types')->where('leave_name', $name)->value('leave_type_id');
        $this->assertGreaterThan(0, $id);
        $this->assertDatabaseHas('leave_types', ['leave_type_id' => $id, 'carry_over_max' => 2.5, 'convertible' => 1]);

        $this->post($base, array_merge($data, ['leave_type_id' => (string) $id, 'leave_name' => $name.' updated', 'convertible' => '']))
            ->assertSessionHas('success', 'Leave type updated.');
        $this->assertDatabaseHas('leave_types', ['leave_type_id' => $id, 'leave_name' => $name.' updated', 'convertible' => 0]);
        $this->post($base, ['action' => 'delete', 'leave_type_id' => $id])->assertSessionHas('success', 'Leave type deleted.');
        $this->assertDatabaseMissing('leave_types', ['leave_type_id' => $id]);
    }
}
