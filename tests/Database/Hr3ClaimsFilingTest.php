<?php

namespace Tests\Database;

use App\Fin\Financials\HrVoucherSync;
use App\Fin\Financials\VoucherRelease;
use App\Hr3\Claims\ClaimService;
use App\Hr3\Claims\ClaimWorkflow;
use App\Hr3\Claims\ExpenseTypeService;
use App\Models\User;
use App\Support\Access;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3ClaimsFilingTest extends TestCase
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

    private function withoutFieldErrors(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_key_exists('ok', $value)) {
            unset($value['errors']);
        }

        return array_map(fn (mixed $item): mixed => $this->withoutFieldErrors($item), $value);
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

    public function test_filing_reads_match_legacy_and_demo_users_can_open_the_page(): void
    {
        $owner = User::where('username', 'demo.employee')->firstOrFail();
        $employeeId = app(Access::class)->for($owner)['employee_id'];
        $expected = $this->legacy(<<<'PHP'
            $s = new Atiera\Hr3\Claims\ClaimService();
            $e = getenv('TEST_EMPLOYEE');
            echo json_encode([$s->claimsOf($e), $s->activeEvents(), $s->activeCurrencies(), $s->activeExpenseTypes()], JSON_THROW_ON_ERROR);
            PHP, ['TEST_EMPLOYEE' => $employeeId]);
        $data = app(ClaimService::class);
        $this->assertEquals($expected, [$data->claimsOf($employeeId), $data->activeEvents(), $data->activeCurrencies(), $data->activeExpenseTypes()]);
        foreach (['demo.employee', 'demo.manager', 'demo.admin'] as $name) {
            $this->actingAs(User::where('username', $name)->firstOrFail())->withSession(['step_up_until' => time() + 300])->get('/hr3/claims/claims')->assertOk()
                ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/claims/claims')->where('locked', false)->missing('filters')->missing('budgets'));
        }
    }

    public function test_workflow_matches_legacy_and_the_fin_payment_handoff_still_works(): void
    {
        $people = [];
        foreach (['owner' => 'demo.employee', 'manager' => 'demo.manager', 'finance' => 'demo.admin'] as $key => $name) {
            $user = User::where('username', $name)->firstOrFail();
            $access = app(Access::class)->for($user);
            $people[$key] = ['user_id' => $user->user_id, 'employee_id' => $access['employee_id'], 'department_id' => $access['department_id'], 'permissions' => $access['permissions']];
        }
        $name = 'Claim filing migration '.bin2hex(random_bytes(5));
        $fixture = base_path('tests/Fixtures/hr3-claims-scenario.php');
        $expected = $this->legacy(<<<'PHP'
            require 'app/Hr3/Claims/claims.php';
            $people = json_decode(getenv('TEST_PEOPLE'), true, flags: JSON_THROW_ON_ERROR);
            $actor = static function ($key) use ($people) { $_SESSION = $people[$key]; };
            $workflow = new class {
                public function __call($name, $args) { return $name(...$args); }
            };
            $scenario = require $argv[1];
            hr_db()->begin_transaction();
            try { echo json_encode($scenario($workflow, new Atiera\Hr3\Claims\ExpenseTypeService(), $actor, $people, getenv('TEST_NAME')), JSON_THROW_ON_ERROR); }
            finally { $GLOBALS['hr3_later'] = []; hr_db()->rollback(); }
            PHP, ['TEST_PEOPLE' => json_encode($people, JSON_THROW_ON_ERROR), 'TEST_NAME' => $name], [$fixture]);
        $actor = function ($key) use ($people) {
            $this->actingAs(User::findOrFail($people[$key]['user_id']));
        };
        $scenario = require $fixture;
        // Laravel's results also carry field errors for the form; legacy had only ok and message.
        $this->assertEquals($expected, $this->withoutFieldErrors($scenario(app(ClaimWorkflow::class), app(ExpenseTypeService::class), $actor, $people, $name)));
        $claimId = DB::table('claim_expenses as x')->join('claim_expense_types as t', 't.expense_type_id', '=', 'x.expense_type_id')->where('t.expense_name', $name)->value('x.claim_id');
        app(HrVoucherSync::class)->sync();
        $voucher = (array) DB::table('fin_vouchers')->where('source_type', 'claims')->where('source_id', $claimId)->sole();
        $this->assertSame('Approved', $voucher['status']);
        $this->assertSame(17.23, (float) $voucher['net_amount']);
        $this->assertSame($people['owner']['user_id'], $voucher['prepared_by']);
        $this->assertSame($people['finance']['user_id'], $voucher['approved_by']);
        app(VoucherRelease::class)->release($voucher, 'Cash', 'CLAIM-TEST', '1010', 'user-finance', 'Finance');
        $this->assertDatabaseHas('claims', ['claim_id' => $claimId, 'status' => 'Paid']);
        $this->assertDatabaseHas('fin_vouchers', ['voucher_id' => $voucher['voucher_id'], 'status' => 'Released']);
        $entry = DB::table('fin_journal')->where('source', 'Claim')->where('source_id', $claimId)->sole();
        $lines = DB::table('fin_journal_lines')->where('entry_id', $entry->entry_id);
        $this->assertSame(17.23, (float) (clone $lines)->sum('debit'));
        $this->assertSame(17.23, (float) (clone $lines)->sum('credit'));
    }
}
