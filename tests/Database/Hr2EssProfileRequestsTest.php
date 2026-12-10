<?php

namespace Tests\Database;

use App\Hr2\Ess\ProfileRequestService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr2EssProfileRequestsTest extends TestCase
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

    public function test_profile_request_lists_match_legacy_and_route_is_protected(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'tests/support/database-test.php';
            require 'app/Shared/User/profile.php';
            $me = db_as($argv[1]);
            $requests = new Atiera\Hr2\Ess\ProfileRequestService();
            [$where, $params] = hr_scope_filter('ess.request.approve', 'e');
            echo json_encode([$requests->mine($me['employee_id']), $requests->queue($me['employee_id'], $where, $params)], JSON_THROW_ON_ERROR);
            PHP,
            $employee->username,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$mine, $queue] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $profiles = app(ProfileRequestService::class);
        $this->assertEquals($mine, $profiles->mine((string) $employee->employee?->employee_id));
        [$where, $params] = app(Access::class)->scopeWhere($employee, 'ess.request.approve', 'e');
        $this->assertEquals($queue, $profiles->queue((string) $employee->employee?->employee_id, $where, $params));
        $this->actingAs($employee)->get('/hr2/ess/profile-requests')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/profile-requests')
                ->where('labels.phone', 'Mobile number')->where('canRequest', true)->where('mine', $mine));
        $outsider = (new User)->forceFill(['user_id' => 'hr2-profile-no-permission', 'username' => 'No profile permission', 'is_active' => true]);
        $this->actingAs($outsider)->get('/hr2/ess/profile-requests')->assertForbidden();
    }

    public function test_employee_can_submit_a_phone_change_and_only_one_may_be_pending(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $value = $employee->employee?->phone === '09170000000' ? '09170000001' : '09170000000';
        $this->actingAs($employee)->post('/hr2/ess/profile-requests', [
            'action' => 'request', 'field_name' => 'phone', 'new_value' => $value, 'reason' => 'My number changed',
        ])->assertRedirect();
        $row = DB::table('ess_change_requests')->where('employee_id', $employee->employee?->employee_id)->where('field_name', 'phone')->where('new_value', $value)->latest('created_at')->first();
        $this->assertNotNull($row);
        $this->assertSame('Pending', $row->status);
        $this->actingAs($employee)->post('/hr2/ess/profile-requests', [
            'action' => 'request', 'field_name' => 'phone', 'new_value' => '09170000002',
        ])->assertRedirect()->assertSessionHas('warning', 'You already have a pending request for this detail.');
        $this->assertSame(1, DB::table('ess_change_requests')->where('employee_id', $employee->employee?->employee_id)->where('field_name', 'phone')->where('status', 'Pending')->count());
    }
}
