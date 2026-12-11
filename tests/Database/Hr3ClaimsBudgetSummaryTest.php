<?php

namespace Tests\Database;

use App\Hr3\Claims\ClaimService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3ClaimsBudgetSummaryTest extends TestCase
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
        $process = new Process([PHP_BINARY, '-r', "require 'app/System/hr.php'; require_once 'app/System/audit.php'; ".$script, ...$args], base_path('legacy'), array_merge([
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'].':'.$mysql['port'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'], 'HR3_AUDIT_DISABLED' => '1',
        ], $env));
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_budget_report_and_page_match_legacy_for_department_and_company_approvers(): void
    {
        $department = 'TST'.bin2hex(random_bytes(5));
        $expected = $this->legacy(<<<'PHP'
            $department = getenv('BUDGET_DEPARTMENT');
            hr_db()->begin_transaction();
            try {
                hr_exec("INSERT INTO department_budget_summary (department_code, period, currency, total_budget, allocated, spent) VALUES (?, 'monthly', 'PHP', 1000, 500, 950)", [$department]);
                $rows = (new Atiera\Hr3\Claims\ClaimService())->budgets();
                foreach ($rows as &$row) { unset($row['id'], $row['updated_at']); } unset($row);
                echo json_encode($rows, JSON_THROW_ON_ERROR);
            } finally { hr_db()->rollback(); }
            PHP, ['BUDGET_DEPARTMENT' => $department]);
        DB::table('department_budget_summary')->insert(['department_code' => $department, 'period' => 'monthly', 'currency' => 'PHP', 'total_budget' => 1000, 'allocated' => 500, 'spent' => 950]);
        $actual = app(ClaimService::class)->budgets();
        foreach ($actual as &$row) {
            unset($row['id'], $row['updated_at']);
        } unset($row);
        $this->assertEquals($expected, $actual);
        $stats = ['lines' => count($expected), 'departments' => count(array_unique(array_column($expected, 'department_code'))),
            'overSpent' => count(array_filter($expected, fn ($r) => (float) $r['total_budget'] > 0 && (float) $r['spent'] / (float) $r['total_budget'] > 0.9))];
        foreach (['demo.manager', 'demo.admin'] as $username) {
            $this->actingAs(User::where('username', $username)->firstOrFail())->withSession(['step_up_until' => time() + 300, 'claims.amounts_revealed' => true])
                ->get('/hr3/claims/claims-view')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('hr3/claims/claims-view')->where('stats', $stats)->has('budgetRows', count($expected)));
        }
    }

    public function test_budget_json_mutations_write_the_same_rows_as_the_original_endpoint_sql(): void
    {
        $department = 'TST'.bin2hex(random_bytes(5));
        $expected = $this->legacy(<<<'PHP'
            $d = getenv('BUDGET_DEPARTMENT');
            $sql = 'INSERT INTO department_budget_summary (department_code, period, currency, total_budget, allocated, spent) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE currency = VALUES(currency), total_budget = VALUES(total_budget), allocated = VALUES(allocated), spent = VALUES(spent)';
            $read = static fn () => hr_all("SELECT period, currency, total_budget, allocated, spent FROM department_budget_summary WHERE department_code = ? ORDER BY FIELD(period,'monthly','quarterly','semi-annually','annually','yearly')", [$d]);
            hr_db()->begin_transaction();
            try {
                hr_exec($sql, [$d, 'yearly', 'USD', 1000, 200, 50]); $out = [$read()];
                hr_exec($sql, [$d, 'yearly', 'PHP', 900, 100, 80]); $out[] = $read();
                hr_exec('UPDATE department_budget_summary SET spent = ? WHERE department_code = ? AND period = ?', [-10, $d, 'yearly']); $out[] = $read();
                hr_exec($sql, [$d, 'monthly', 'USD', 500, 0, 600]); $out[] = $read();
                hr_exec('DELETE FROM department_budget_summary WHERE department_code = ? AND period = ?', [$d, 'yearly']); $out[] = $read();
                echo json_encode($out, JSON_THROW_ON_ERROR);
            } finally { hr_db()->rollback(); }
            PHP, ['BUDGET_DEPARTMENT' => $department]);
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->withSession(['step_up_until' => time() + 300, 'claims.amounts_revealed' => true]);
        $endpoint = '/hr3/claims/claims-summary.php';
        $service = app(ClaimService::class);
        $read = static function () use ($service, $department) {
            $rows = $service->budgetPeriods($department);
            foreach ($rows as &$row) {
                unset($row['updated_at']);
            } unset($row);
            return $rows;
        };
        $body = ['department_code' => $department, 'period' => 'yearly', 'currency' => 'USD', 'total_budget' => 1000, 'allocated' => 200, 'spent' => 50];
        $this->postJson($endpoint, $body)->assertOk()->assertJsonPath('action', 'created_or_updated');
        $actual = [$read()];
        $this->postJson($endpoint, array_merge($body, ['currency' => 'PHP', 'total_budget' => 900, 'allocated' => 100, 'spent' => 80]))->assertOk();
        $actual[] = $read();
        $this->putJson($endpoint, ['department_code' => $department, 'period' => 'yearly', 'spent' => -10, 'currency' => 'EUR'])->assertOk()->assertJsonPath('action', 'updated');
        $actual[] = $read();
        $this->postJson($endpoint, array_merge($body, ['period' => 'monthly', 'total_budget' => 500, 'allocated' => 0, 'spent' => 600]))->assertOk();
        $actual[] = $read();
        $this->getJson($endpoint.'?department_code='.$department)->assertOk()->assertJsonPath('currency', 'USD')->assertJsonPath('periods.0.period', 'monthly')->assertJsonPath('periods.0.remaining', -100);
        $this->deleteJson($endpoint.'?department_code='.$department.'&period=yearly')->assertOk()->assertJsonPath('action', 'deleted');
        $actual[] = $read();
        $this->assertEquals($expected, $actual);
    }
}
