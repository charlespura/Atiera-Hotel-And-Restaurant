<?php

namespace Tests\Database;

use App\Hr4\Payroll\RemittanceService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4RemittancesTest extends TestCase
{
    use Hr4Parity;

    private const TABS = ['sss', 'sss_loans', 'philhealth', 'pagibig', 'pagibig_loans', 'other_loans', 'bir', 'alphalist'];

    public function test_every_report_matches_legacy_with_full_and_masked_ids(): void
    {
        $args = $this->rows() + ['tabs' => self::TABS, 'months' => ['2026-10', '2026-09', 'bad']];
        $script = <<<'PHP'
            foreach ($args['seed'] as [$sql, $params]) {
                hr_exec($sql, $params);
            }
            $service = new Atiera\Hr4\Payroll\RemittanceService();
            $out = [];
            foreach ($args['months'] as $month) {
                [$from, $to] = rem_month_bounds($month);
                $out[$month] = ['unreleased' => $service->unreleased($from, $to)];
                foreach ($args['tabs'] as $tab) {
                    $out[$month][$tab] = $service->report($tab, $from, $to, (int) substr($from, 0, 4));
                }
            }
            $out['employer'] = $service->employer();
            PHP;
        $requires = ['Hr4/Payroll/remittances.php', 'Fin/fin.php'];
        $full = $this->legacy('demo.admin', $script, $args, $requires);
        $masked = $this->legacy('demo.employee', $script, $args, $requires);

        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $service = app(RemittanceService::class);
        foreach ([true => $full, false => $masked] as $fullIds => $expected) {
            $actual = [];
            foreach ($args['months'] as $month) {
                [$from, $to] = RemittanceService::monthBounds($month);
                $actual[$month] = ['unreleased' => $service->unreleased($from, $to)];
                foreach (self::TABS as $tab) {
                    $actual[$month][$tab] = $service->report($tab, $from, $to, (int) substr($from, 0, 4), (bool) $fullIds);
                }
            }
            $actual['employer'] = $service->employer();
            $this->assertSame(json_decode(json_encode($expected), true), json_decode(json_encode($actual), true));
        }

        // The rows reach every report, so each query is compared on real figures.
        $october = $full['2026-10'];
        $this->assertCount(2, $october['sss']['rows']);
        $this->assertSame(['SSS-PAR-1'], array_column($october['sss_loans']['rows'], 'reference_no'));
        $this->assertSame(['LN-PAR-2'], array_column($october['pagibig_loans']['rows'], 'loan_no'));
        $this->assertSame(['GSIS'], array_column($october['other_loans']['rows'], 'agency'));
        $this->assertGreaterThan(0, $october['bir']['bir']['lines'][11][2] ?? $october['bir']['rows'][0]['tax']);
        $this->assertSame([['name' => 'Parity Oct draft', 'status' => 'Computed', 'run_type' => 'Regular']], $october['unreleased']);
        $this->assertNotEmpty($october['alphalist']['rows']);
        $this->assertNotSame(json_encode($full['2026-10']['sss']), json_encode($masked['2026-10']['sss']));
    }

    public function test_the_page_shows_the_report_and_saving_employer_details_matches_legacy(): void
    {
        $args = $this->rows() + ['employer' => ['employer_name' => 'Parity Hotel', 'employer_tin' => '000-111-222-000', 'employer_rdo' => str_repeat('r', 300), 'stray' => 'x']];
        $expected = $this->legacy('demo.admin', '(new Atiera\Hr4\Payroll\RemittanceService())->saveEmployer($args["employer"]); $out = hr_all("SELECT setting_key, value FROM erp_settings WHERE setting_key LIKE \'employer%\' ORDER BY setting_key");', $args, ['Hr4/Payroll/remittances.php', 'Fin/fin.php']);

        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $report = app(RemittanceService::class)->report('bir', '2026-10-01', '2026-10-31', 2026, true);
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/payroll/remittances?tab=bir&month=2026-10')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/remittances')->where('canEdit', true)->where('showFullIds', true)
                ->where('rows', json_decode(json_encode($report['rows']), true))->where('lines', json_decode(json_encode($report['bir']['lines']), true)));

        $this->post('/hr4/payroll/remittances?tab=bir&month=2026-10', ['action' => 'employer'] + $args['employer'])
            ->assertRedirect('/hr4/payroll/remittances?tab=bir&month=2026-10')->assertSessionHas('success');
        $this->assertSame($expected, \App\Support\Db::all("SELECT setting_key, value FROM erp_settings WHERE setting_key LIKE 'employer%' ORDER BY setting_key"));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/payroll/remittances')->assertForbidden();
    }

    /** Released October payrolls (regular and 13th month), an unreleased one, government IDs and loan deductions. */
    private function rows(): array
    {
        [$a, $b, $c] = DB::table('employees')->orderBy('employee_id')->limit(3)->pluck('employee_id')->all();
        $slip = 'INSERT INTO payslips (payslip_id, period_id, employee_id, monthly_salary, sss_msc, gross_pay, basic_pay, sss, sss_er, sss_ec, philhealth, philhealth_er, pagibig, pagibig_er, withholding_tax, tax_adjustment, leave_conversion_pay) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        return ['seed' => [
            ["INSERT INTO payroll_periods (period_id, name, run_type, start_date, end_date, pay_date, status) VALUES
                ('pp-rem-1', 'Parity Oct 1-15', 'Regular', '2026-10-01', '2026-10-15', '2026-10-15', 'Released'),
                ('pp-rem-2', 'Parity Oct 16-31', 'Regular', '2026-10-16', '2026-10-31', '2026-10-31', 'Released'),
                ('pp-rem-3', 'Parity Oct draft', 'Regular', '2026-10-20', '2026-10-30', '2026-10-30', 'Computed'),
                ('pp-rem-4', 'Parity 13th', '13th Month', '2026-10-01', '2026-10-31', '2026-10-31', 'Released'),
                ('pp-rem-5', 'Parity Sep 16-30', 'Regular', '2026-09-16', '2026-09-30', '2026-09-30', 'Released')", []],
            [$slip, ['ps-rem-1', 'pp-rem-1', $a, 32000, 30000, 16000, 16000, 750, 1500, 15, 400, 400, 100, 100, 512.35, 0, 0]],
            [$slip, ['ps-rem-2', 'pp-rem-2', $a, 32000, 30000, 16000, 16000, 750, 1500, 15, 400, 400, 100, 100, 512.35, -20.5, 1250]],
            [$slip, ['ps-rem-3', 'pp-rem-1', $b, 12000, 12000, 6000, 6000, 300, 600, 5, 150, 150, 60, 60, 0, 0, 0]],
            [$slip, ['ps-rem-4', 'pp-rem-4', $a, 0, 0, 96000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
            [$slip, ['ps-rem-5', 'pp-rem-5', $c, 18000, 18000, 9000, 9000, 450, 900, 10, 225, 225, 100, 100, 0, 0, 0]],
            [$slip, ['ps-rem-6', 'pp-rem-3', $c, 18000, 18000, 9000, 9000, 450, 900, 10, 225, 225, 100, 100, 0, 0, 0]],
            ['INSERT INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE sss_no = VALUES(sss_no), philhealth_no = VALUES(philhealth_no), pagibig_no = VALUES(pagibig_no), tin = VALUES(tin)', [$a, '34-5555555-1', '12-000000001-9', '1210-0000-0001', '111-222-333-000']],
            ["INSERT INTO hr_loan_types (loan_type_id, name, category, agency, account_code) VALUES ('lt-rem-gsis', 'Parity GSIS loan', 'Government', 'GSIS', '2115')", []],
            ["INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reference_no, status) VALUES
                ('ln-rem-1', 'LN-PAR-1', ?, 'SSS salary loan', 20000, 900, 24, 'SSS-PAR-1', 'Active'),
                ('ln-rem-2', 'LN-PAR-2', ?, 'Pag-IBIG legacy loan', 10000, 450, 24, NULL, 'Active'),
                ('ln-rem-3', 'LN-PAR-3', ?, 'Parity GSIS loan', 5000, 200, 25, NULL, 'Active'),
                ('ln-rem-4', 'LN-PAR-4', ?, 'Cash advance', 3000, 500, 6, NULL, 'Active')", [$a, $b, $b, $a]],
            ["INSERT INTO employee_loan_deductions (deduction_id, loan_id, payslip_id, period_id, amount) VALUES
                ('ld-rem-1', 'ln-rem-1', 'ps-rem-1', 'pp-rem-1', 450), ('ld-rem-2', 'ln-rem-1', 'ps-rem-2', 'pp-rem-2', 450),
                ('ld-rem-3', 'ln-rem-2', 'ps-rem-3', 'pp-rem-1', 225), ('ld-rem-4', 'ln-rem-3', 'ps-rem-3', 'pp-rem-1', 100),
                ('ld-rem-5', 'ln-rem-4', 'ps-rem-1', 'pp-rem-1', 500), ('ld-rem-6', 'ln-rem-1', 'ps-rem-6', 'pp-rem-3', 450)", []],
        ]];
    }
}
