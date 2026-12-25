<?php

namespace Tests\Database;

use App\Hr4\Payroll\PayrollCompute;
use App\Hr4\Payroll\PayrollPeriodService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4PayrollPeriodsTest extends TestCase
{
    use Hr4Parity;

    /** Reads everything a compute writes, the same way on both sides (IDs and timestamps that differ by nature left out). */
    private const READ = <<<'SQL'
        SELECT pp.name AS period, CONCAT(e.first_name, ' ', e.last_name) AS employee, ps.monthly_salary, ps.regular_hours, ps.overtime_hours,
               ps.night_diff_hours, ps.holiday_hours, ps.rest_day_hours, ps.late_minutes, ps.undertime_hours, ps.unpaid_leave_days, ps.absent_days,
               ps.basic_pay, ps.overtime_pay, ps.night_diff_pay, ps.holiday_pay, ps.rest_day_pay, ps.leave_conversion_days, ps.leave_conversion_pay,
               ps.service_charge, ps.service_charge_days, ps.late_undertime_deduction, ps.unpaid_leave_deduction, ps.absence_deduction, ps.gross_pay,
               ps.sss, ps.philhealth, ps.pagibig, ps.sss_msc, ps.sss_er, ps.sss_ec, ps.philhealth_er, ps.pagibig_er, ps.withholding_tax,
               ps.tax_adjustment, ps.benefit_deductions, ps.loan_deductions, ps.total_deductions, ps.net_pay, ps.timesheet_count, ps.notes
          FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id JOIN employees e ON e.employee_id = ps.employee_id
         WHERE pp.period_id LIKE 'pp-pc-%' ORDER BY pp.start_date, pp.run_type, ps.employee_id
        SQL;

    private const OTHER = [
        "SELECT l.loan_no, d.period_id, d.amount, ps.employee_id FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
           LEFT JOIN payslips ps ON ps.payslip_id = d.payslip_id WHERE l.loan_no LIKE 'PC-%' ORDER BY l.loan_no, d.period_id",
        "SELECT absence_id, payroll_period_id, deducted_amount, penalty_applied FROM absences WHERE absence_id LIKE 'ab-pc-%' ORDER BY absence_id",
        "SELECT employee_id, converted_period_id FROM employee_leave_balance WHERE employee_id = 'emp-attendant' AND year = 2026",
        "SELECT period_id, collected, available, distributed, carried, covered_count, total_days, per_day FROM service_charge_pools WHERE period_id LIKE 'pp-pc-%' ORDER BY period_id",
        "SELECT period_id, status, computed_by, approved_by FROM payroll_periods WHERE period_id LIKE 'pp-pc-%' ORDER BY period_id",
    ];

    public function test_regular_year_end_and_13th_month_payslips_match_legacy_to_the_centavo(): void
    {
        $args = ['seed' => $this->rows(), 'read' => self::READ, 'other' => self::OTHER, 'order' => ['pp-pc-dec1', 'pp-pc-dec2', 'pp-pc-dec1', 'pp-pc-13th']];
        $script = <<<'PHP'
            foreach ($args['seed'] as [$sql, $params]) {
                hr_exec($sql, $params);
            }
            $out = ['totals' => [], 'unscheduled' => []];
            foreach ($args['order'] as $id) {
                $out['totals'][] = hr4_compute_period($id);
                $out['unscheduled'][] = hr4_unscheduled($id);
            }
            $out['payslips'] = hr_all($args['read']);
            foreach ($args['other'] as $sql) {
                $out['other'][] = hr_all($sql);
            }
            PHP;
        $expected = $this->legacy('demo.payroll', $script, $args, ['Hr4/hr4.php']);

        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $compute = app(PayrollCompute::class);
        $actual = ['totals' => [], 'unscheduled' => []];
        foreach ($args['order'] as $id) {
            $actual['totals'][] = $compute->compute($id, 'user-payroll');
            $actual['unscheduled'][] = $compute->unscheduled($id);
        }
        $actual['payslips'] = \App\Support\Db::all(self::READ);
        foreach (self::OTHER as $sql) {
            $actual['other'][] = \App\Support\Db::all($sql);
        }

        $this->assertSame(json_decode(json_encode($expected), true), json_decode(json_encode($actual), true));

        // The rows reach every rule.
        $rows = collect($actual['payslips']);
        $sum = fn (string $column, string $period) => $rows->where('period', $period)->sum(fn ($row) => (float) $row[$column]);
        foreach (['night_diff_pay', 'holiday_pay', 'rest_day_pay', 'overtime_pay', 'late_undertime_deduction', 'unpaid_leave_deduction', 'absence_deduction',
            'leave_conversion_pay', 'benefit_deductions', 'loan_deductions', 'withholding_tax'] as $column) {
            $this->assertGreaterThan(0, $sum($column, 'Parity Dec 1-15'), $column);
        }
        $this->assertGreaterThan(0, $actual['totals'][0]['unapproved_ot_hours']);
        $this->assertNotEmpty($actual['unscheduled'][0]);
        $adjustments = $rows->where('period', 'Parity Dec 16-31')->pluck('tax_adjustment')->map(fn ($v) => (float) $v);
        $this->assertTrue($adjustments->contains(fn ($v) => $v > 0) && $adjustments->contains(fn ($v) => $v < 0), 'year-end adjustment withholds and refunds');
        $this->assertGreaterThan(20, $rows->where('period', 'Parity 13th 2026')->count());
        $this->assertSame('Computed', $actual['other'][4][0]['status']);
    }

    public function test_page_create_compute_and_approval_rules_match_legacy(): void
    {
        $seed = $this->rows();
        $args = ['seed' => $seed];
        $script = <<<'PHP'
            foreach ($args['seed'] as [$sql, $params]) {
                hr_exec($sql, $params);
            }
            $s = new Atiera\Hr4\Payroll\PayrollPeriodService();
            $out = [];
            foreach ([[false, 0, '2026-12-10', '2026-12-20', '2026-12-25', ''], [false, 0, '2027-01-01', '2027-01-15', '2027-01-20', ''], [true, 2026, null, null, '2026-12-15', ''], [true, 1999, null, null, '1999-12-15', ''], [false, 0, null, '2027-02-15', '2027-02-20', '']] as $try) {
                try {
                    $id = $s->create(...$try);
                    $out[] = hr_one('SELECT name, run_type, start_date, end_date, pay_date, status FROM payroll_periods WHERE period_id = ?', [$id]);
                } catch (RuntimeException $e) {
                    $out[] = $e->getMessage();
                }
            }
            $period = $s->find('pp-pc-dec1');
            $s->compute($period);
            $period = $s->find('pp-pc-dec1');
            foreach ([[false, false, 'cut-off open'], [false, true, ''], [true, true, '']] as [$confirmed, $closed, $text]) {
                try {
                    $s->approve($period, 'user-finmanager', $confirmed, $closed, $text);
                    $out[] = 'approved';
                } catch (RuntimeException $e) {
                    $out[] = $e->getMessage();
                }
            }
            try {
                $s->approve($period, 'user-payroll', true, true, '');
            } catch (RuntimeException $e) {
                $out[] = $e->getMessage();
            }
            $out[] = $s->totals($s->payslips('pp-pc-dec1'));
            $out[] = array_map(fn ($p) => [$p['name'], $p['department_name']], $s->payslips('pp-pc-dec1'));
            $out[] = $s->pendingTimesheets($period);
            PHP;
        $expected = $this->legacy('demo.payroll', $script, $args, ['Hr4/hr4.php', 'Fin/fin.php']);

        foreach ($seed as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $s = app(PayrollPeriodService::class);
        $actual = [];
        foreach ([[false, 0, '2026-12-10', '2026-12-20', '2026-12-25', ''], [false, 0, '2027-01-01', '2027-01-15', '2027-01-20', ''], [true, 2026, null, null, '2026-12-15', ''], [true, 1999, null, null, '1999-12-15', ''], [false, 0, null, '2027-02-15', '2027-02-20', '']] as $try) {
            try {
                $id = $s->create(...$try);
                $actual[] = \App\Support\Db::one('SELECT name, run_type, start_date, end_date, pay_date, status FROM payroll_periods WHERE period_id = ?', [$id]);
            } catch (\RuntimeException $e) {
                $actual[] = $e->getMessage();
            }
        }
        $period = $s->find('pp-pc-dec1');
        $s->compute($period, 'user-payroll');
        $period = $s->find('pp-pc-dec1');
        foreach ([[false, false, 'cut-off open'], [false, true, ''], [true, true, '']] as [$confirmed, $closed, $text]) {
            try {
                $s->approve($period, 'user-finmanager', $confirmed, $closed, $text);
                $actual[] = 'approved';
            } catch (\RuntimeException $e) {
                $actual[] = $e->getMessage();
            }
        }
        try {
            $s->approve($period, 'user-payroll', true, true, '');
        } catch (\RuntimeException $e) {
            $actual[] = $e->getMessage();
        }
        $actual[] = $s->totals($s->payslips('pp-pc-dec1'));
        $actual[] = array_map(fn ($p) => [$p['name'], $p['department_name']], $s->payslips('pp-pc-dec1'));
        $actual[] = $s->pendingTimesheets($period);

        $this->assertSame(json_decode(json_encode($expected), true), json_decode(json_encode($actual), true));
        $this->assertSame('approved', $actual[7]);
        $this->assertSame('Approved', DB::table('payroll_periods')->where('period_id', 'pp-pc-dec1')->value('status'));
        $this->assertTrue(DB::table('fin_vouchers')->where('source_type', 'payroll_periods')->where('source_id', 'pp-pc-dec1')->exists());

        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/payroll/periods?id=pp-pc-dec1')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/periods')->where('period.status', 'Approved')
                ->where('period.computed_name', 'demo.payroll')->where('period.approved_name', 'demo.finmanager')
                ->where('voucher.voucher_id', fn ($id) => $id !== '')->has('payslips', count($actual[10])));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/payroll/periods')->assertForbidden();
    }

    /** December payrolls of 2026 with HR3 data for a few staff, as statements run the same way on both sides. */
    private function rows(): array
    {
        $shift = (string) DB::table('shifts')->value('shift_id');
        $outlet = (string) DB::table('rest_outlets')->value('outlet_id');
        $regular = (string) DB::table('holiday_types')->where('pay_rule', 'regular')->value('holiday_type_id');
        $special = (string) DB::table('holiday_types')->where('pay_rule', 'special')->value('holiday_type_id');
        $schedules = [
            ['es-pc-1', 'emp-server', '2026-12-01', 0], ['es-pc-2', 'emp-server', '2026-12-08', 0], ['es-pc-3', 'emp-cook', '2026-12-06', 1],
            ['es-pc-4', 'emp-cook', '2026-12-03', 0], ['es-pc-5', 'emp-employee', '2026-12-04', 0], ['es-pc-6', 'emp-server', '2026-12-05', 0],
            ['es-pc-7', 'emp-server', '2026-12-25', 1], ['es-pc-8', 'emp-cook', '2026-12-24', 0], ['es-pc-9', 'emp-driver', '2026-12-02', 0],
        ];
        // The demo seed gives some staff a shift today and tomorrow. In December 2026 those land on the dates below, and
        // employee_schedules allows one shift per person per day, so clear them first (rolled back on both sides).
        $seed = [["DELETE FROM employee_schedules WHERE work_date BETWEEN '2026-12-01' AND '2026-12-31'", []]];
        foreach ($schedules as [$id, $employee, $date, $rest]) {
            $seed[] = ["INSERT INTO employee_schedules (schedule_id, employee_id, shift_id, work_date, status, rest_day_work) VALUES (?, ?, ?, ?, 'scheduled', ?)", [$id, $employee, $shift, $date, $rest]];
        }
        foreach ([
            ['at-pc-1', 'es-pc-1', 'user-server', 'emp-server', '2026-12-01 22:00:00', '2026-12-02 07:00:00', null],
            ['at-pc-2', 'es-pc-2', 'user-server', 'emp-server', '2026-12-08 08:00:00', '2026-12-08 17:00:00', 8.0],
            ['at-pc-3', 'es-pc-3', 'user-cook', 'emp-cook', '2026-12-06 08:00:00', '2026-12-06 16:30:00', 8.0],
            ['at-pc-4', 'es-pc-4', 'user-cook', 'emp-cook', '2026-12-03 08:20:00', '2026-12-03 16:00:00', 6.67],
            ['at-pc-5', 'es-pc-7', 'user-server', 'emp-server', '2026-12-25 08:00:00', '2026-12-25 14:00:00', null],
            ['at-pc-6', 'es-pc-8', 'user-cook', null, '2026-12-24 21:00:00', '2026-12-25 05:00:00', 7.5],
            ['at-pc-7', 'es-pc-9', 'user-driver', 'emp-driver', '2026-12-02 08:00:00', null, null],
        ] as [$id, $schedule, $user, $employee, $in, $out, $hours]) {
            $seed[] = ['INSERT INTO attendance (attendance_id, schedule_id, user_id, employee_id, clock_in, clock_out, hours_worked) VALUES (?, ?, ?, ?, ?, ?, ?)', [$id, $schedule, $user, $employee, $in, $out, $hours]];
        }
        foreach ([
            ['ts-pc-1', 'user-server', 'emp-server', '2026-12-01', 9, 1, 0, 15, 'Approved'],
            ['ts-pc-2', 'user-server', 'emp-server', '2026-12-08', 8, 0, 0, 0, 'Approved'],
            ['ts-pc-3', 'user-cook', 'emp-cook', '2026-12-06', 8.5, 2, 0, 0, 'Approved'],
            ['ts-pc-4', 'user-cook', 'emp-cook', '2026-12-03', 6.67, 0, 1, 20, 'Approved'],
            ['ts-pc-5', 'user-cook', 'emp-cook', '2026-12-11', 4, 0, 0, 0, 'Pending'],
            ['ts-pc-6', 'user-server', 'emp-server', '2026-12-25', 6, 0, 2, 0, 'Approved'],
            ['ts-pc-7', 'user-cook', null, '2026-12-24', 7.5, 0, 0.5, 10, 'Approved'],
        ] as [$id, $user, $employee, $date, $total, $ot, $ut, $late, $status]) {
            $seed[] = ['INSERT INTO timesheet (timesheet_id, user_id, employee_id, period_start, period_end, total_hours, overtime_hours, undertime_hours, late_minutes, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $user, $employee, $date, $date, $total, $ot, $ut, $late, $status]];
        }

        return [
            ...$seed,
            ["INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, status) VALUES ('hol-pc-1', ?, 'Parity special day', '2026-12-08', 'Active'), ('hol-pc-2', ?, 'Parity Christmas', '2026-12-25', 'Active'), ('hol-pc-3', ?, 'Parity Christmas (special)', '2026-12-25', 'Active'), ('hol-pc-4', ?, 'Parity inactive', '2026-12-01', 'Inactive')", [$special, $regular, $special, $regular]],
            ["INSERT INTO overtime_requests (request_id, employee_id, work_date, start_at, end_at, hours, reason, status, requested_by) VALUES
                ('ot-pc-1', 'emp-server', '2026-12-01', '2026-12-02 06:00:00', '2026-12-02 07:00:00', 1, 'Parity', 'Approved', 'user-server'),
                ('ot-pc-2', 'emp-cook', '2026-12-06', '2026-12-06 16:00:00', '2026-12-06 17:00:00', 1, 'Parity', 'Approved', 'user-cook'),
                ('ot-pc-3', 'emp-cook', '2026-12-07', '2026-12-07 16:00:00', '2026-12-07 18:00:00', 2, 'Parity', 'Pending', 'user-cook')", []],
            ["INSERT INTO ob_requests (request_id, employee_id, work_date, start_at, end_at, hours, destination, purpose, status, requested_by) VALUES
                ('ob-pc-1', 'emp-cook', '2026-12-03', '2026-12-03 08:00:00', '2026-12-03 08:30:00', 0.5, 'Supplier', 'Parity', 'Approved', 'user-cook')", []],
            ["INSERT INTO leave_types (leave_type_id, leave_name, is_paid) VALUES (990, 'Parity unpaid leave', 0)", []],
            ["INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, half_day, total_days, counted_dates, status) VALUES
                ('emp-employee', 990, '2026-12-09', '2026-12-13', NULL, 3, '[\"2026-12-09\",\"2026-12-10\",\"2026-12-11\"]', 'Approved'),
                ('emp-cook', 990, '2026-12-11', '2026-12-11', 'AM', 0.5, '[\"2026-12-11\"]', 'Approved'),
                ('emp-driver', 990, '2026-12-14', '2026-12-17', NULL, 4, NULL, 'Approved'),
                ('emp-frontdesk', 2, '2026-12-02', '2026-12-02', 'PM', 0.5, '[\"2026-12-02\"]', 'Approved')", []],
            ["INSERT INTO absences (absence_id, schedule_id, employee_id, absence_date, absence_type, days, status) VALUES
                ('ab-pc-1', 'es-pc-5', 'emp-employee', '2026-12-04', 'Unexcused', 1, 'Recorded'),
                ('ab-pc-2', 'es-pc-6', 'emp-server', '2026-12-05', 'Unexcused', 0.5, 'Recorded'),
                ('ab-pc-3', 'es-pc-6', 'emp-server', '2026-12-07', 'Excused', 1, 'Recorded')", []],
            ["INSERT INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days, converted_days, closed_at) VALUES ('emp-attendant', 9, 2026, 5, 2, 2.5, '2026-12-10 09:00:00')", []],
            ["INSERT INTO benefit_plans (plan_id, name, type, employee_share, employer_share, is_active) VALUES ('bp-pc-1', 'Parity HMO', 'HMO', 450.25, 900, 1), ('bp-pc-2', 'Parity old plan', 'HMO', 300, 0, 0)", []],
            ["INSERT INTO benefit_enrollments (enrollment_id, plan_id, employee_id, status) VALUES ('be-pc-1', 'bp-pc-1', 'emp-server', 'Active'), ('be-pc-2', 'bp-pc-2', 'emp-server', 'Active'), ('be-pc-3', 'bp-pc-1', 'emp-cook', 'Pending')", []],
            ["INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, start_date, status, created_at) VALUES
                ('ln-pc-1', 'PC-1', 'emp-server', 'Cash advance', 3000, 1000, 3, '2026-11-01', 'Active', '2026-10-01 09:00:00'),
                ('ln-pc-2', 'PC-2', 'emp-server', 'SSS salary loan', 2000, 800, 3, '2026-11-01', 'Active', '2026-10-02 09:00:00'),
                ('ln-pc-3', 'PC-3', 'emp-employee', 'Salary loan', 20000, 9000, 3, '2026-11-01', 'Active', '2026-10-03 09:00:00'),
                ('ln-pc-4', 'PC-4', 'emp-cook', 'Cash advance', 1500, 1000, 2, '2027-01-01', 'Active', '2026-10-04 09:00:00')", []],
            ["INSERT INTO payroll_periods (period_id, name, run_type, start_date, end_date, pay_date, status) VALUES
                ('pp-pc-oct', 'Parity Oct 1-15', 'Regular', '2026-10-01', '2026-10-15', '2026-10-20', 'Released'),
                ('pp-pc-nov', 'Parity Nov 16-30', 'Regular', '2026-11-16', '2026-11-30', '2026-12-05', 'Released'),
                ('pp-pc-dec1', 'Parity Dec 1-15', 'Regular', '2026-12-01', '2026-12-15', '2026-12-20', 'Open'),
                ('pp-pc-dec2', 'Parity Dec 16-31', 'Regular', '2026-12-16', '2026-12-31', '2027-01-05', 'Open'),
                ('pp-pc-13th', 'Parity 13th 2026', '13th Month', '2026-01-01', '2026-12-31', '2026-12-15', 'Open')", []],
            ["INSERT INTO payslips (payslip_id, period_id, employee_id, monthly_salary, basic_pay, late_undertime_deduction, unpaid_leave_deduction, absence_deduction, gross_pay, sss, philhealth, pagibig, withholding_tax, tax_adjustment, service_charge, net_pay) VALUES
                ('ps-pc-1', 'pp-pc-nov', 'emp-server', 16500, 8250, 100, 0, 375, 7775, 412.5, 206.25, 165, 1500, 0, 0, 5491.25),
                ('ps-pc-2', 'pp-pc-nov', 'emp-finmanager', 52000, 26000, 0, 0, 0, 26000, 875, 650, 100, 9000, 0, 0, 15375),
                ('ps-pc-3', 'pp-pc-nov', 'emp-admin', 55000, 27500, 0, 0, 0, 27500, 875, 687.5, 100, 400, 0, 0, 25437.5),
                ('ps-pc-4', 'pp-pc-oct', 'emp-admin', 55000, 27500, 0, 0, 0, 327500, 875, 687.5, 100, 0, 0, 0, 325837.5)", []],
            ["INSERT INTO employee_loan_deductions (deduction_id, loan_id, payslip_id, period_id, amount) VALUES ('ld-pc-1', 'ln-pc-1', 'ps-pc-1', 'pp-pc-nov', 1000)", []],
            ["INSERT INTO rest_orders (order_id, order_no, outlet_id, opened_by, status, closed_at, service_charge_net) VALUES
                ('ord-pc-1', 'PC-PARITY-1', ?, 'user-admin', 'Paid', '2026-12-02 19:00:00', 1234.57), ('ord-pc-2', 'PC-PARITY-2', ?, 'user-admin', 'Paid', '2026-12-20 12:00:00', 500)", [$outlet, $outlet]],
        ];
    }
}
