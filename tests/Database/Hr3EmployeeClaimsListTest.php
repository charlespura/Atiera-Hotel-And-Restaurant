<?php

namespace Tests\Database;

use App\Hr3\Claims\ClaimService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3EmployeeClaimsListTest extends TestCase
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

    public function test_employee_list_matches_legacy_for_demo_scopes_including_zero_claim_and_inactive_staff(): void
    {
        $users = [];
        foreach (['demo.employee', 'demo.manager', 'demo.admin'] as $name) {
            $users[$name] = User::where('username', $name)->firstOrFail();
        }
        $me = app(Access::class)->for($users['demo.employee']);
        $otherDept = DB::table('departments')->where('department_id', '<>', $me['department_id'])->value('department_id');
        $prefix = 'list-'.bin2hex(random_bytes(5));
        $employees = [];
        foreach ([['leave', $me['department_id'], 2], ['retired', $me['department_id'], 4], ['nodept', null, 1], ['other', $otherDept, 1]] as [$key, $dept, $status]) {
            $employees[] = ['employee_id' => $prefix.$key, 'employee_code' => $prefix.$key, 'first_name' => 'List', 'last_name' => $key, 'department_id' => $dept, 'status' => $status];
        }
        $claims = [];
        foreach (['Initiated', 'Submitted', 'Endorsed', 'Approved', 'Paid', 'Rejected', 'Cancelled'] as $index => $status) {
            $claims[] = ['claim_id' => $prefix.$index, 'reference_id' => $prefix.$index, 'employee_id' => $me['employee_id'], 'status' => $status, 'total_amount' => ($index + 1) * 10];
        }
        $claims[] = ['claim_id' => $prefix.'retired', 'reference_id' => $prefix.'retired', 'employee_id' => $prefix.'retired', 'status' => 'Approved', 'total_amount' => 999];
        $claims[] = ['claim_id' => $prefix.'other', 'reference_id' => $prefix.'other', 'employee_id' => $prefix.'other', 'status' => 'Approved', 'total_amount' => 1500];
        $actors = [];
        foreach ($users as $name => $user) {
            $actors[$name] = app(Access::class)->for($user);
        }
        $expected = $this->legacy(<<<'PHP'
            $service = new Atiera\Hr3\Claims\ClaimService();
            hr_db()->begin_transaction();
            try {
                foreach (json_decode(getenv('LIST_EMPLOYEES'), true, flags: JSON_THROW_ON_ERROR) as $row) {
                    hr_exec('INSERT INTO employees (employee_id, employee_code, first_name, last_name, department_id, status) VALUES (?, ?, ?, ?, ?, ?)', array_values($row));
                }
                foreach (json_decode(getenv('LIST_CLAIMS'), true, flags: JSON_THROW_ON_ERROR) as $row) {
                    hr_exec('INSERT INTO claims (claim_id, reference_id, employee_id, status, total_amount) VALUES (?, ?, ?, ?, ?)', array_values($row));
                }
                $out = [];
                foreach (json_decode(getenv('LIST_ACTORS'), true, flags: JSON_THROW_ON_ERROR) as $name => $actor) {
                    $_SESSION = $actor;
                    $out[$name] = $service->employeesWithClaims(hr_view_scope('claims.approve'), $actor['employee_id']);
                }
                echo json_encode($out, JSON_THROW_ON_ERROR);
            } finally { hr_db()->rollback(); }
            PHP, ['LIST_EMPLOYEES' => json_encode($employees, JSON_THROW_ON_ERROR), 'LIST_CLAIMS' => json_encode($claims, JSON_THROW_ON_ERROR), 'LIST_ACTORS' => json_encode($actors, JSON_THROW_ON_ERROR)]);
        DB::table('employees')->insert($employees);
        DB::table('claims')->insert($claims);
        $service = app(ClaimService::class);
        foreach ($users as $name => $user) {
            $scope = $actors[$name]['permissions']['claims.approve'] ?? 'own';
            if ($scope === 'department' && empty($actors[$name]['department_id'])) {
                $scope = 'own';
            }
            $actual = $service->employeesWithClaims($scope, $actors[$name]['employee_id']);
            $this->assertEquals($expected[$name], $actual);
            $this->actingAs($user)->get('/hr3/claims/employee-claims-list')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->component('hr3/claims/employee-claims-list')->where('employees', $actual)->missing('locked'));
        }
        $rows = array_column($expected['demo.admin'], null, 'employee_id');
        $this->assertArrayNotHasKey($prefix.'retired', $rows);
        $this->assertSame(0, (int) $rows[$prefix.'leave']['total_claims']);
        $this->assertSame(0.0, (float) $rows[$prefix.'nodept']['total_amount']);
        $this->assertGreaterThanOrEqual(7, (int) $rows[$me['employee_id']]['total_claims']);
    }
}
