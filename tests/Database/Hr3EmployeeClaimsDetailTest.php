<?php

namespace Tests\Database;

use App\Hr3\Claims\ClaimService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3EmployeeClaimsDetailTest extends TestCase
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

    private function legacy(string $script, array $env = [], array $args = []): mixed
    {
        $mysql = config('database.connections.mysql');
        $process = new Process([PHP_BINARY, '-r', "require 'app/System/hr.php'; require_once 'app/System/audit.php'; ".$script, ...$args], OldCode::root(), array_merge([
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'].':'.$mysql['port'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'], 'HR3_AUDIT_DISABLED' => '1',
        ], $env));
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_employee_histories_counts_and_page_permissions_match_legacy(): void
    {
        $users = [];
        foreach (['demo.employee', 'demo.manager', 'demo.admin'] as $name) {
            $users[$name] = User::where('username', $name)->firstOrFail();
        }
        $ownerId = app(Access::class)->for($users['demo.employee'])['employee_id'];
        $departmentId = app(Access::class)->for($users['demo.employee'])['department_id'];
        $otherId = DB::table('employees')->where('department_id', '<>', $departmentId)->value('employee_id');
        $this->assertNotNull($otherId);
        $targets = [$ownerId, $otherId];
        $prefix = 'detail-'.bin2hex(random_bytes(5));
        $claimRows = [];
        foreach (['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'] as $index => $status) {
            $claimRows[] = ['claim_id' => $prefix.$index, 'employee_id' => $ownerId, 'reference_id' => $prefix.$index,
                'status' => $status, 'currency_code' => 'PHP', 'remarks' => 'Detail migration parity', 'total_amount' => ($index + 1) * 10,
                'created_at' => date('Y-m-d H:i:s', strtotime('-'.($index + 1).' days'))];
        }
        $expected = $this->legacy(<<<'PHP'
            $service = new Atiera\Hr3\Claims\ClaimService();
            $out = [];
            hr_db()->begin_transaction();
            try {
            foreach (json_decode(getenv('DETAIL_CLAIMS'), true, flags: JSON_THROW_ON_ERROR) as $row) {
                hr_exec('INSERT INTO claims (claim_id, employee_id, reference_id, status, currency_code, remarks, total_amount, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', array_values($row));
            }
            foreach (json_decode(getenv('DETAIL_TARGETS'), true, flags: JSON_THROW_ON_ERROR) as $id) {
                $employee = $service->employee($id);
                $out[$id] = ['employee' => array_intersect_key($employee, array_flip(['employee_id','first_name','last_name','department_name','position_title','department_id'])), 'claims' => $service->allClaimsOf($id)];
            }
            echo json_encode($out, JSON_THROW_ON_ERROR);
            } finally { hr_db()->rollback(); }
            PHP, ['DETAIL_TARGETS' => json_encode($targets, JSON_THROW_ON_ERROR), 'DETAIL_CLAIMS' => json_encode($claimRows, JSON_THROW_ON_ERROR)]);
        $this->assertGreaterThanOrEqual(7, count($expected[$ownerId]['claims']));
        DB::table('claims')->insert($claimRows);
        $service = app(ClaimService::class);
        foreach ($targets as $id) {
            $this->assertEquals($expected[$id]['claims'], $service->allClaimsOf($id));
            $this->assertEquals($expected[$id]['employee'], array_intersect_key($service->employee($id), array_flip(['employee_id', 'first_name', 'last_name', 'department_name', 'position_title', 'department_id'])));
        }
        foreach ($users as $user) {
            $this->actingAs($user)->withSession(['step_up_until' => time() + 300, 'claims.amounts_revealed' => true]);
            foreach ($targets as $id) {
                $employee = $expected[$id]['employee'];
                $response = $this->get('/hr3/claims/employee-claims-detail?employee_id='.$id);
                if (! app(Access::class)->can($user, 'claims.view', $employee)) {
                    $response->assertForbidden();

                    continue;
                }
                $visible = $employee;
                unset($visible['department_id']);
                $response->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('hr3/claims/employee-claims-detail')
                    ->where('employee', $visible)->where('claims', $expected[$id]['claims'])
                    ->where('counts', array_count_values(array_column($expected[$id]['claims'], 'status')))
                    ->where('total_amount', fn ($value) => (float) $value === (float) array_sum(array_column($expected[$id]['claims'], 'total_amount'))));
            }
        }
    }
}
