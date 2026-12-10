<?php

namespace Tests\Database;

use App\Hr3\Claims\ExpenseTypeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr3ClaimExpenseTypesTest extends TestCase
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

    public function test_expense_type_data_and_demo_permissions_match_legacy(): void
    {
        $expected = $this->legacy(<<<'PHP'
            $service = new Atiera\Hr3\Claims\ExpenseTypeService();
            echo json_encode($service->all(), JSON_THROW_ON_ERROR);
            PHP);
        $this->assertEquals($expected, app(ExpenseTypeService::class)->all());
        $this->assertNotEmpty($expected);
        $base = '/hr3/claims/expenses-type';
        $this->actingAs(User::where('username', 'demo.manager')->firstOrFail())->get($base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/claims/expenses-type')->where('canEdit', false)->where('expenses', $expected));
        $this->post($base, ['action' => 'delete', 'expense_type_id' => $expected[0]['expense_type_id']])->assertForbidden();
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get($base)->assertForbidden();
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get($base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true));
    }

    public function test_expense_type_mutations_write_the_same_values_as_legacy(): void
    {
        $name = 'Migration type '.bin2hex(random_bytes(5));
        $scenario = <<<'PHP'
            $row = $service::clean(['expense_name' => getenv('TEST_NAME'), 'description' => 'Parity check', 'max_amount' => '125.50', 'is_active' => '1', 'receipt_required' => '1']);
            $out = [$service->save('', $row)];
            $type = array_values(array_filter($service->all(), static fn ($t) => $t['expense_name'] === getenv('TEST_NAME')))[0];
            $normalize = static function ($t) { unset($t['expense_type_id'], $t['created_at']); return $t; };
            $out[] = $normalize($service->find($type['expense_type_id']));
            $row['max_amount'] = null; $row['receipt_required'] = 0; $row['is_active'] = 0;
            $out[] = $service->save($type['expense_type_id'], $row);
            $out[] = $normalize($service->find($type['expense_type_id']));
            $out[] = $service->delete($type['expense_type_id']);
            $out[] = $service->find($type['expense_type_id']);
            echo json_encode($out, JSON_THROW_ON_ERROR);
            PHP;
        $expected = $this->legacy('$service = new Atiera\\Hr3\\Claims\\ExpenseTypeService(); hr_db()->begin_transaction(); try {'.$scenario.'} finally { hr_db()->rollback(); }', ['TEST_NAME' => $name]);
        $service = app(ExpenseTypeService::class);
        $row = ExpenseTypeService::clean(['expense_name' => $name, 'description' => 'Parity check', 'max_amount' => '125.50', 'is_active' => '1', 'receipt_required' => '1']);
        $out = [$service->save('', $row)];
        $type = (array) DB::table('claim_expense_types')->where('expense_name', $name)->first();
        $normalize = static function ($type) {
            unset($type['expense_type_id'], $type['created_at']);
            return $type;
        };
        $out[] = $normalize($service->find($type['expense_type_id']));
        $row['max_amount'] = null;
        $row['receipt_required'] = 0;
        $row['is_active'] = 0;
        $out[] = $service->save($type['expense_type_id'], $row);
        $out[] = $normalize($service->find($type['expense_type_id']));
        $out[] = $service->delete($type['expense_type_id']);
        $out[] = $service->find($type['expense_type_id']);
        $this->assertEquals($expected, $out);
    }
}
