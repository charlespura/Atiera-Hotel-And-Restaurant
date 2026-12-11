<?php

namespace Tests\Database;

use App\Hr4\Loans\LoanService;
use App\Models\User;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4MyLoansTest extends TestCase
{
    use Hr4Parity;

    private const CASES = [
        ['Cash advance', 100.0, 1, 'x'],
        ['Cash advance', 999999.0, 1, 'x'],
        ['Cash advance', 1000.0, 99, 'x'],
        ['SSS salary loan', 1000.0, 1, 'x'],
        ['Cash advance', 1000.0, 1, ''],
    ];

    public function test_limits_requests_refusals_and_cancel_match_legacy(): void
    {
        $script = <<<'PHP'
            $service = new Atiera\Hr4\Loans\LoanService(); $me = hr_me(); $employee = hr_employee($me['employee_id']);
            $strip = static fn (array $rows) => array_map(static function ($r) { unset($r['loan_id'], $r['created_at']); return $r; }, $rows);
            $out = ['limits' => loan_limits($employee), 'types' => array_column(loan_types('Company'), 'name'), 'errors' => []];
            foreach ($args['cases'] as [$type, $amount, $n, $reason]) {
                try { $service->request($employee, $me, $type, $amount, $n, $reason); } catch (Throwable $e) { $out['errors'][] = $e->getMessage(); }
            }
            $out['sent'] = $service->request($employee, $me, 'Cash advance', 1234.5, 4, 'Parity');
            try { $service->request($employee, $me, 'Cash advance', 1000, 1, 'Again'); } catch (Throwable $e) { $out['errors'][] = $e->getMessage(); }
            [$loans, $owed] = $service->mine($me['employee_id']);
            $out['mine'] = [$strip($loans), $owed];
            $out['told'] = (int) hr_val("SELECT COUNT(*) FROM notifications WHERE source_table = 'employee_loans' AND source_id = ?", [$loans[0]['loan_id']]);
            $out['cancel'] = [$service->cancelOwn($loans[0]['loan_id'], 'someone-else'), $service->cancelOwn($loans[0]['loan_id'], $me['employee_id']), $service->cancelOwn($loans[0]['loan_id'], $me['employee_id'])];
            $out['after'] = $strip($service->mine($me['employee_id'])[0]);
            foreach ($out['after'] as &$r) { $r['closed_at'] = $r['closed_at'] !== null; } unset($r);
            PHP;
        $expected = $this->legacy('demo.employee', $script, ['cases' => self::CASES], ['Hr4/Loans/loans.php', 'Fin/fin.php']);

        $user = User::where('username', 'demo.employee')->firstOrFail();
        $this->actingAs($user);
        $me = Me::of($user);
        $employee = Lookups::employee($me['employee_id']);
        $service = app(LoanService::class);
        $strip = static fn (array $rows) => array_map(static function ($r) {
            unset($r['loan_id'], $r['created_at']);

            return $r;
        }, $rows);
        $out = ['limits' => $service->limits($employee), 'types' => array_column($service->types('Company'), 'name'), 'errors' => []];
        foreach (self::CASES as [$type, $amount, $n, $reason]) {
            try {
                $service->request($employee, $me, $type, $amount, $n, $reason);
            } catch (\Throwable $e) {
                $out['errors'][] = $e->getMessage();
            }
        }
        $out['sent'] = $service->request($employee, $me, 'Cash advance', 1234.5, 4, 'Parity');
        try {
            $service->request($employee, $me, 'Cash advance', 1000, 1, 'Again');
        } catch (\Throwable $e) {
            $out['errors'][] = $e->getMessage();
        }
        [$loans, $owed] = $service->mine($me['employee_id']);
        $out['mine'] = [$strip($loans), $owed];
        $out['told'] = DB::table('notifications')->where('source_table', 'employee_loans')->where('source_id', $loans[0]['loan_id'])->count();
        $out['cancel'] = [$service->cancelOwn($loans[0]['loan_id'], 'someone-else'), $service->cancelOwn($loans[0]['loan_id'], $me['employee_id']), $service->cancelOwn($loans[0]['loan_id'], $me['employee_id'])];
        $out['after'] = $strip($service->mine($me['employee_id'])[0]);
        foreach ($out['after'] as &$r) {
            $r['closed_at'] = $r['closed_at'] !== null;
        }
        unset($r);

        $this->assertCount(6, $expected['errors']);
        $this->assertGreaterThan(0, $expected['told']);
        $this->assertEquals($expected, $out);
        DB::rollBack();
        DB::beginTransaction();
        $this->get('/hr4/loans/my-loans')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/loans/my-loans')
            ->where('limits', $expected['limits'])->where('companyLoanTypes', $expected['types'])->where('hasEmployee', true));
    }
}
