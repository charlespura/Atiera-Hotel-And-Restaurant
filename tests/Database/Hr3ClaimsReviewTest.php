<?php

namespace Tests\Database;

use App\Hr3\Claims\ClaimService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3ClaimsReviewTest extends TestCase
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

    public function test_review_reads_and_every_filter_match_the_legacy_service_for_each_scope(): void
    {
        $defaults = array_fill_keys(['employee_name', 'reference_id', 'department_id', 'event_type', 'status', 'from_date', 'to_date', 'amount_range', 'claim_age', 'currency'], '');
        $defaults['current_only'] = false;
        $variants = [[], ['employee_name' => 'Demo'], ['reference_id' => 'CL'], ['status' => 'Submitted'], ['status' => 'Endorsed'], ['currency' => 'USD'],
            ['from_date' => date('Y-01-01'), 'to_date' => date('Y-m-d')], ['event_type' => 'Training'], ['department_id' => 'dept-hr3'], ['current_only' => true]];
        foreach (array_keys(ClaimService::AMOUNT_RANGES) as $range) {
            $variants[] = ['amount_range' => $range];
        }
        foreach (array_keys(ClaimService::CLAIM_AGES) as $age) {
            $variants[] = ['claim_age' => $age];
        }
        $filters = array_map(fn ($variant) => array_replace($defaults, $variant), $variants);
        foreach (['demo.employee', 'demo.manager', 'demo.admin'] as $name) {
            $user = User::where('username', $name)->firstOrFail();
            $me = app(Access::class)->for($user);
            $scope = app(Access::class)->scope($user, 'claims.approve') ?? 'own';
            if ($scope === 'department' && empty($me['department_id'])) {
                $scope = 'own';
            }
            $meta = ['employee_id' => $me['employee_id'], 'department_id' => $me['department_id'], 'permissions' => $me['permissions']];
            $expected = $this->legacy(<<<'PHP'
                $service = new Atiera\Hr3\Claims\ClaimService();
                $_SESSION = json_decode(getenv('REVIEW_ACTOR'), true, flags: JSON_THROW_ON_ERROR);
                $scope = hr_view_scope('claims.approve');
                $id = $_SESSION['employee_id'];
                $dept = $scope === 'department' && $id !== '' ? $service->departmentOf($id) : null;
                [$sql, $args] = $service::scopeSql($scope, $dept ?: null, $id);
                $filters = json_decode(getenv('REVIEW_FILTERS'), true, flags: JSON_THROW_ON_ERROR);
                echo json_encode([$scope === 'own' ? null : $service->metrics($sql, $args),
                    array_map(fn ($f) => $service->byEmployee($sql, $args, $f), $filters),
                    $scope === 'all' ? $service->departments() : [], $service->activeEventNames(), $service->activeCurrencyCodes()], JSON_THROW_ON_ERROR);
                PHP, ['REVIEW_ACTOR' => json_encode($meta, JSON_THROW_ON_ERROR), 'REVIEW_FILTERS' => json_encode($filters, JSON_THROW_ON_ERROR)]);
            $service = app(ClaimService::class);
            $dept = $scope === 'department' && $me['employee_id'] !== '' ? $service->departmentOf($me['employee_id']) : null;
            [$sql, $args] = $service::scopeSql($scope, $dept ?: null, $me['employee_id']);
            $actual = [$scope === 'own' ? null : $service->metrics($sql, $args),
                array_map(fn ($filter) => $service->byEmployee($sql, $args, $filter), $filters),
                $scope === 'all' ? $service->departments() : [], $service->activeEventNames(), $service->activeCurrencyCodes()];
            $this->assertEquals($expected, $actual, $name.' must see the same scoped review data as legacy.');
            $this->actingAs($user)->withSession(['step_up_until' => time() + 300, 'claims.amounts_revealed' => true])->get('/hr3/claims/view-assign-claim')->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/claims/view-assign-claim')
                    ->where('scope', $scope)->where('employees', $actual[1][0])->where('metrics', json_decode((string) json_encode($actual[0]), true)));
        }
    }
}
