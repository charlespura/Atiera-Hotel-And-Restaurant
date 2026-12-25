<?php

namespace Tests\Database;

use App\Hr2\Ess\PayslipService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr2EssPayslipsTest extends TestCase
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

    public function test_released_payslips_match_legacy_and_page_checks_access(): void
    {
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'tests/support/database-test.php';
            require 'app/Hr4/hr4.php';
            $me = db_as($argv[1]);
            $home = new Atiera\Hr2\Ess\HomeService();
            $list = $home->releasedPayslips($me['employee_id']);
            $detail = null;
            if ($list) {
                $detail = hr4_payslip($list[0]['payslip_id']);
                $detail['loan_lines'] = (float) ($detail['loan_deductions'] ?? 0) > 0 ? loan_payslip_lines($list[0]['payslip_id']) : [];
            }
            echo json_encode([$list, $detail], JSON_THROW_ON_ERROR);
            PHP,
            $employee->username,
        ], OldCode::root(), [
            'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$legacyList, $legacyDetail] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $service = app(PayslipService::class);
        $this->assertEquals($legacyList, $service->released((string) $employee->employee?->employee_id));
        if ($legacyList) {
            $this->assertEquals($legacyDetail, $service->find($legacyList[0]['payslip_id']));
            $this->actingAs($employee)->get('/hr2/ess/payslips?id='.rawurlencode($legacyList[0]['payslip_id']))
                ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/payslips')
                    ->where('payslip.payslip_id', $legacyList[0]['payslip_id'])
                    ->where('payslip.period_status', 'Released'));
        } else {
            $this->actingAs($employee)->get('/hr2/ess/payslips')->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/payslips')->has('list', 0));
        }
        $outsider = (new User)->forceFill(['user_id' => 'hr2-payslip-no-permission', 'username' => 'No payslip permission', 'is_active' => true]);
        $this->actingAs($outsider)->get('/hr2/ess/payslips')->assertForbidden();
    }

    public function test_an_unknown_payslip_opens_the_list_for_someone_who_may_see_every_payslip(): void
    {
        $payroll = User::whereIn('user_id', DB::table('user_roles as ur')->join('role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('permissions as p', 'p.permission_id', '=', 'rp.permission_id')->where('p.name', 'payslip.view')->where('rp.scope', 'all')->select('ur.user_id'))
            ->where('is_active', 1)->firstOrFail();

        $this->assertNull(app(PayslipService::class)->find('no-such-payslip'));
        $this->actingAs($payroll)->get('/hr2/ess/payslips?id=no-such-payslip')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr2/ess/payslips')->where('payslip', null));
    }
}
