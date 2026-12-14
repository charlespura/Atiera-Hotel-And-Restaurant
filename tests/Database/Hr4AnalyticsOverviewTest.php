<?php

namespace Tests\Database;

use App\Hr4\Analytics\OverviewService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4AnalyticsOverviewTest extends TestCase
{
    use Hr4Parity;

    public function test_figures_and_charts_match_legacy_for_every_period_and_department_limit(): void
    {
        $args = $this->rows();
        $script = <<<'PHP'
            foreach ($args['seed'] as [$sql, $params]) {
                hr_exec($sql, $params);
            }
            $service = new Atiera\Hr4\Analytics\OverviewService();
            $out = [];
            foreach ([30, 90, 365] as $days) {
                foreach ([false, true] as $deptOnly) {
                    $figures = $service->figures($deptOnly, $args['dept'], $days);
                    $out[] = ['figures' => $figures, 'charts' => Atiera\Hr4\Analytics\OverviewService::charts($figures)];
                }
            }
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $service = app(OverviewService::class);
        $actual = [];
        foreach ([30, 90, 365] as $days) {
            foreach ([false, true] as $deptOnly) {
                $figures = $service->figures($deptOnly, $args['dept'], $days);
                $actual[] = ['figures' => $figures, 'charts' => OverviewService::charts($figures)];
            }
        }
        $this->assertSame(self::ties(json_decode(json_encode($expected), true)), self::ties(json_decode(json_encode(self::legacyPayroll($actual)), true)));

        // The added rows reach every section, so each query is compared on real data.
        $all = $actual[0]['figures'];
        $this->assertGreaterThan(0, $all['headcount']);
        $this->assertGreaterThan(0, $all['separated']);
        $this->assertSame(['Interview' => 1, 'Hired' => 1], array_intersect_key(array_map('intval', $all['stageCounts']), ['Interview' => 0, 'Hired' => 0]));
        $this->assertNotNull($all['timeToHire']);
        $this->assertEquals(50, $all['acceptance']);
        $this->assertGreaterThan(0, $all['attendance30']);
        $this->assertNotEquals($actual[0]['figures']['headcount'], $actual[1]['figures']['headcount']);
    }

    public function test_payroll_chart_totals_follow_the_department_scope(): void
    {
        $args = $this->rows();
        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $service = app(OverviewService::class);
        $company = array_column(OverviewService::charts($service->figures(false, '', 90))['payroll'], null, 'id');
        $department = array_column(OverviewService::charts($service->figures(true, $args['dept'], 90))['payroll'], null, 'id');
        $this->assertSame(['id' => 'pp-parity-1', 'label' => 'Parity A', 'gross' => 13000.0, 'net' => 12000.0, 'deductions' => 1000.0], $company['pp-parity-1']);
        $this->assertSame(['id' => 'pp-parity-1', 'label' => 'Parity A', 'gross' => 12345.67, 'net' => 11456.78, 'deductions' => 888.89], $department['pp-parity-1']);
        $this->assertArrayNotHasKey('pp-parity-2', $department);
    }

    /** Compare the gross payroll totals using the legacy chart's shape. */
    private static function legacyPayroll(array $runs): array
    {
        foreach ($runs as &$run) {
            $run['figures']['payroll'] = array_map(static fn (array $row): array => ['label' => $row['label'], 'n' => $row['gross_pay']], $run['figures']['payroll']);
            $periods = $run['charts']['payroll'];
            $run['charts']['payroll'] = ['type' => 'line', 'labels' => array_column($periods, 'label'), 'values' => array_column($periods, 'gross'), 'unit' => 'PHP gross'];
        }

        return $runs;
    }

    /**
     * Departments with the same headcount come in no fixed order (the legacy query sorts by count only, and MySQL
     * may return ties either way), so ties are put in name order on both sides before comparing.
     */
    private static function ties(array $runs): array
    {
        foreach ($runs as &$run) {
            usort($run['figures']['byDept'], static fn (array $a, array $b): int => [(int) $b['n'], $a['label']] <=> [(int) $a['n'], $b['label']]);
            $run['charts']['departments']['labels'] = array_column($run['figures']['byDept'], 'label');
            $run['charts']['departments']['values'] = array_map('intval', array_column($run['figures']['byDept'], 'n'));
        }

        return $runs;
    }

    private static function sameDepartments(array $actual, array $expected): bool
    {
        sort($actual);
        sort($expected);

        return $actual === $expected;
    }

    /** Rows for each section (payroll, recruitment, separation, attendance), as statements run the same way on both sides. */
    private function rows(): array
    {
        $schedule = DB::selectOne('SELECT s.schedule_id, e.employee_id, e.user_id, e.department_id FROM employee_schedules s
            JOIN employees e ON e.employee_id = s.employee_id WHERE e.department_id IS NOT NULL LIMIT 1');
        $other = (string) DB::table('employees')->where('department_id', '<>', $schedule->department_id)->whereIn('status', [1, 2])->value('employee_id');
        $posting = (string) DB::table('job_postings')->value('posting_id');
        $position = (string) DB::table('positions')->value('position_id');
        $contract = (string) DB::table('contract_types')->value('contract_type_id');
        $admin = (string) DB::table('users')->where('username', 'demo.admin')->value('user_id');
        $this->assertNotSame('', $other.$posting.$position.$contract);

        return ['dept' => (string) $schedule->department_id, 'seed' => [
            ["INSERT INTO payroll_periods (period_id, name, start_date, end_date, pay_date, status) VALUES ('pp-parity-1', 'Parity A', CURDATE() - INTERVAL 40 DAY, CURDATE() - INTERVAL 30 DAY, CURDATE() - INTERVAL 29 DAY, 'Released'), ('pp-parity-2', 'Parity B', CURDATE() - INTERVAL 14 DAY, CURDATE() + INTERVAL 500 DAY, CURDATE(), 'Released')", []],
            ["INSERT INTO payslips (payslip_id, period_id, employee_id, gross_pay, net_pay, total_deductions) VALUES
                ('ps-parity-1', 'pp-parity-1', ?, 12345.67, 11456.78, 888.89),
                ('ps-parity-extra', 'pp-parity-1', ?, 654.33, 543.22, 111.11),
                ('ps-parity-2', 'pp-parity-2', ?, 1000.10, 900.10, 100.00)", [$schedule->employee_id, $other, $other]],
            ["INSERT INTO applicants (applicant_id, email, password_hash, first_name, last_name, consent_accepted_at) VALUES ('apl-parity-1', 'parity1@example.test', 'x', 'Pat', 'One', NOW()), ('apl-parity-2', 'parity2@example.test', 'x', 'Pat', 'Two', NOW())", []],
            ["INSERT INTO applications (application_id, reference_no, posting_id, applicant_id, resume_path, stage, created_at) VALUES ('app-parity-1', 'PARITY-1', ?, 'apl-parity-1', 'x.pdf', 'Interview', NOW()), ('app-parity-2', 'PARITY-2', ?, 'apl-parity-2', 'y.pdf', 'Hired', NOW() - INTERVAL 10 DAY)", [$posting, $posting]],
            ["INSERT INTO application_stage_history (id, application_id, to_stage, changed_at) VALUES ('ash-parity-1', 'app-parity-2', 'Hired', NOW())", []],
            ["INSERT INTO job_offers (offer_id, application_id, position_id, contract_type_id, salary_amount, start_date, expires_at, created_by, status, created_at) VALUES ('jo-parity-1', 'app-parity-2', ?, ?, 20000, CURDATE(), CURDATE(), ?, 'Accepted', NOW()), ('jo-parity-2', 'app-parity-1', ?, ?, 20000, CURDATE(), CURDATE(), ?, 'Declined', NOW())", [$position, $contract, $admin, $position, $contract, $admin]],
            ["INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in) VALUES ('att-parity-1', ?, ?, NOW())", [$schedule->schedule_id, $schedule->user_id]],
            ["INSERT INTO separations (separation_id, employee_id, type, reason, last_day, status, filed_by, completed_at) VALUES ('sep-parity-1', ?, 'Resignation', 'Parity', CURDATE(), 'Completed', ?, NOW())", [$other, $admin]],
        ]];
    }

    public function test_the_page_shows_the_legacy_figures_to_an_hr_admin(): void
    {
        $expected = $this->legacy('demo.admin', '$f = (new Atiera\Hr4\Analytics\OverviewService())->figures(false, "", 90); $out = [$f, Atiera\Hr4\Analytics\OverviewService::charts($f)];');
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/analytics/overview')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/analytics/overview')->where('deptOnly', false)
                ->where('figures.headcount', $expected[0]['headcount'])->where('figures.applications', array_sum($expected[0]['stageCounts']))
                ->where('charts.stages.values', $expected[1]['stages']['values'])
                ->where('charts.departments.labels', fn ($labels) => self::sameDepartments((array) collect($labels)->all(), $expected[1]['departments']['labels'])));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/analytics/overview')->assertForbidden();
    }
}
