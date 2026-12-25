<?php

namespace App\Hr4\Payroll;

use App\Hr3\Timesheet\TimeRules;
use App\Hr4\Loans\LoanAccounts;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Payslip computation from legacy app/Hr4/hr4.php: hr4_compute_period(), hr4_compute_thirteenth_month(),
 * hr4_year_end_adjustment(), hr4_excused_hours() and hr4_unscheduled(). Every amount keeps the legacy order of
 * operations and rounding, so a recomputed payroll matches the old page to the centavo.
 *
 * Payroll inputs per employee and period (all read from HR3, nothing is typed twice): basic pay (half the monthly
 * salary, pro-rated for mid-period hires and exits), approved HR3 timesheets (overtime, late, undertime), unpaid
 * leave, unexcused absences, attendance (night differential, holiday and rest-day premiums), SIL conversion,
 * statutory contributions and tax, benefit enrollments, loan installments and the CORE2 service charge share.
 */
class PayrollCompute
{
    /** HR4_NO_HR3_RECORD: payslip note of an employee with no HR3 schedule, attendance or leave in the period. */
    public const NO_HR3_RECORD = 'HR3 check: no schedule, attendance or leave in this period.';

    public function __construct(
        private PayrollRules $rules,
        private ServiceChargeRules $serviceCharge,
        private LoanAccounts $loans,
    ) {}

    /**
     * hr4_unscheduled(): names of the employees of a computed period flagged by the HR3 check.
     *
     * @return list<mixed>
     */
    public function unscheduled(string $periodId): array
    {
        return array_column(Db::all("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id
                                      WHERE ps.period_id = ? AND ps.notes LIKE ? ORDER BY name", [$periodId, self::NO_HR3_RECORD.'%']), 'name');
    }

    /**
     * hr4_compute_period(): compute (or recompute) every payslip of an Open/Computed period. $userId is who
     * computed it. Returns count, gross, net, unapproved_ot_hours, unscheduled (employee IDs) and service_charge.
     *
     * @return array<mixed>
     */
    public function compute(string $periodId, ?string $userId): array
    {
        $period = Db::one("SELECT * FROM payroll_periods WHERE period_id = ? AND status IN ('Open', 'Computed')", [$periodId]);
        if (! $period) {
            throw new RuntimeException('Only an Open or Computed period can be computed.');
        }
        if (($period['run_type'] ?? 'Regular') === '13th Month') {
            return $this->thirteenthMonth($period, $userId);
        }
        $rules = $this->rules;
        $start = $period['start_date'];
        $end = $period['end_date'];
        $periodDays = PayrollRules::overlapDays($start, $end, $start, $end);
        $workDays = $rules->setting('work_days_per_month', 22);
        $hoursPerDay = $rules->setting('hours_per_day', 8);
        $otNeedsApproval = $rules->setting('overtime_requires_approval', 0) >= 1;
        $yearEnd = $rules->setting('year_end_adjustment', 1) >= 1 && substr($end, 5) === '12-31';

        // Holiday premiums follow each holiday type's pay rule (HR3 Holidays), not its name.
        $holidays = [];
        foreach (Db::all("SELECT h.holiday_date, t.pay_rule FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                           WHERE h.status = 'Active' AND h.holiday_date BETWEEN ? AND ? AND t.pay_rule IN ('regular', 'special')", [$start, $end]) as $row) {
            if ($row['pay_rule'] === 'regular') {
                $holidays[$row['holiday_date']] = 'regular';
            } else {
                $holidays[$row['holiday_date']] ??= 'special';
            }
        }

        $employees = Db::all(
            'SELECT employee_id, user_id, salary_amount, hire_date, end_date FROM employees
              WHERE status IN (1, 2) AND salary_amount > 0 AND (hire_date IS NULL OR hire_date <= ?) AND (end_date IS NULL OR end_date >= ?)',
            [$end, $start]
        );

        return Db::tx(function () use ($period, $periodId, $employees, $start, $end, $periodDays, $workDays, $hoursPerDay, $holidays, $otNeedsApproval, $yearEnd, $rules, $userId): array {
            Db::exec('DELETE FROM payslips WHERE period_id = ?', [$periodId]);
            $totals = ['count' => 0, 'gross' => 0.0, 'net' => 0.0, 'unapproved_ot_hours' => 0.0, 'unscheduled' => []];
            // RA 11360: 100% of the service charge available goes to covered staff, by days worked.
            $serviceCharges = $this->serviceCharge->distribution($period, $employees);
            foreach ($employees as $emp) {
                $employeeId = (string) $emp['employee_id'];
                $accountId = (string) $emp['user_id'];
                $monthly = (float) $emp['salary_amount'];
                $daily = $monthly / $workDays;
                $hourly = $daily / $hoursPerDay;
                $employedDays = PayrollRules::overlapDays($start, $end, $emp['hire_date'] ?: $start, $emp['end_date'] ?: $end);
                $basic = round($monthly / 2 * ($employedDays / $periodDays), 2);

                // By employee: history stays when the account changes.
                $ts = Db::one(
                    "SELECT COUNT(*) n, COALESCE(SUM(total_hours), 0) total, COALESCE(SUM(overtime_hours), 0) ot,
                            COALESCE(SUM(undertime_hours), 0) ut, COALESCE(SUM(late_minutes), 0) late
                       FROM timesheet WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND status = 'Approved' AND period_start BETWEEN ? AND ?",
                    [$employeeId, $accountId, $start, $end]
                );

                // Unpaid leave: only the work days the leave counts (rest days and holidays are not deducted).
                $unpaidDays = 0;
                foreach (Db::all(
                    "SELECT lr.start_date, lr.end_date, lr.half_day, lr.counted_dates FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                      WHERE lr.employee_id = ? AND lr.status = 'Approved' AND lt.is_paid = 0 AND lr.start_date <= ? AND lr.end_date >= ?",
                    [$employeeId, $end, $start]
                ) as $leave) {
                    $days = count(array_filter(TimeRules::leaveDates($leave), static fn ($d) => $d >= $start && $d <= $end));
                    $unpaidDays += $leave['half_day'] ? min($days, 1) * 0.5 : $days; // half-day leave = 0.5 day
                }

                // Unexcused absences (HR3): one day's pay each, half for a half day; saved on the absence.
                $absentDays = 0.0;
                if ($rules->setting('absence_deduction', 1) >= 1) {
                    Db::exec('UPDATE absences SET payroll_period_id = NULL, deducted_amount = 0, penalty_applied = 0 WHERE employee_id = ? AND payroll_period_id = ?', [$employeeId, $periodId]);
                    $absentDays = (float) Db::val("SELECT COALESCE(SUM(days), 0) FROM absences WHERE employee_id = ? AND status = 'Recorded' AND absence_type = 'Unexcused'
                                                    AND absence_date BETWEEN ? AND ? AND payroll_period_id IS NULL", [$employeeId, $start, $end]);
                }

                $nightHours = 0.0;
                $holidayPay = 0.0;
                $holidayHours = 0.0;
                $restDayHours = 0.0;
                $restDayPay = 0.0;
                foreach (Db::all(
                    "SELECT a.clock_in, a.clock_out, a.hours_worked, es.work_date, es.rest_day_work, t.total_hours AS paid_hours
                       FROM attendance a
                       LEFT JOIN employee_schedules es ON es.schedule_id = a.schedule_id
                       LEFT JOIN timesheet t ON t.period_start = es.work_date AND t.status = 'Approved'
                             AND (t.employee_id = es.employee_id OR (t.employee_id IS NULL AND t.user_id = a.user_id))
                      WHERE (a.employee_id = ? OR (a.employee_id IS NULL AND a.user_id = ?)) AND a.clock_out IS NOT NULL AND a.clock_in BETWEEN ? AND ?",
                    [$employeeId, $accountId, "$start 00:00:00", "$end 23:59:59"]
                ) as $att) {
                    $in = strtotime($att['clock_in']);
                    $out = strtotime($att['clock_out']);
                    $nightHours += PayrollRules::nightHours($in, $out);
                    $day = $att['work_date'] ?: date('Y-m-d', $in);
                    $type = $holidays[$day] ?? null;
                    $restDay = (int) ($att['rest_day_work'] ?? 0) === 1;
                    if (! $type && ! $restDay) {
                        continue;
                    }
                    // Paid hours from the approved timesheet (inside the shift, plus overtime); else the clock span.
                    $worked = $att['paid_hours'] !== null ? (float) $att['paid_hours'] : ($att['hours_worked'] !== null ? (float) $att['hours_worked'] : ($out - $in) / 3600);
                    if ($restDay) {
                        $premium = $type === 'regular' ? $rules->setting('regular_holiday_rest_day_premium', 1.6)
                            : ($type === 'special' ? $rules->setting('special_holiday_rest_day_premium', 0.5) : $rules->setting('rest_day_premium', 0.3));
                        $restDayHours += $worked;
                        $restDayPay += $worked * $hourly * $premium;
                    } else {
                        $holidayHours += $worked;
                        $holidayPay += $worked * $hourly * $rules->setting($type === 'regular' ? 'regular_holiday_premium' : 'special_holiday_premium', $type === 'regular' ? 1.0 : 0.3);
                    }
                }

                // Unused SIL converted to cash when the leave year was closed: paid once, in this payroll.
                $conversionDays = 0.0;
                foreach (Db::all('SELECT id, converted_days FROM employee_leave_balance WHERE employee_id = ? AND converted_days > 0
                                   AND (converted_period_id IS NULL OR converted_period_id = ?) AND closed_at <= ?', [$employeeId, $periodId, "$end 23:59:59"]) as $conversion) {
                    $conversionDays += (float) $conversion['converted_days'];
                    Db::exec('UPDATE employee_leave_balance SET converted_period_id = ? WHERE id = ?', [$periodId, $conversion['id']]);
                }

                // Overtime: worked hours come from approved timesheets; with approval required, only hours
                // covered by approved HR3 overtime requests are paid.
                $workedOt = (float) $ts['ot'];
                $paidOt = $workedOt;
                if ($otNeedsApproval) {
                    $approvedOt = (float) Db::val(
                        "SELECT COALESCE(SUM(hours), 0) FROM overtime_requests WHERE employee_id = ? AND status = 'Approved' AND work_date BETWEEN ? AND ?",
                        [$employeeId, $start, $end]
                    );
                    $paidOt = min($workedOt, $approvedOt);
                    $totals['unapproved_ot_hours'] += $workedOt - $paidOt;
                }
                $overtimePay = round($paidOt * $hourly * $rules->setting('overtime_multiplier', 1.25), 2);
                $nightPay = round($nightHours * $hourly * $rules->setting('night_diff_rate', 0.10), 2);
                $holidayPay = round($holidayPay, 2);
                $restDayPay = round($restDayPay, 2);
                $absenceDeduction = round($absentDays * $daily, 2);
                $conversionPay = round($conversionDays * $daily, 2);
                // Late and undertime, minus hours excused by approved official business and half-day leave.
                $excused = $this->excusedHours($employeeId, $accountId, $start, $end, $hoursPerDay);
                $lateUndertime = round(max(0, (float) $ts['late'] / 60 + (float) $ts['ut'] - $excused) * $hourly, 2);
                $unpaid = round($unpaidDays * $daily, 2);
                $serviceCharge = $serviceCharges['shares'][$employeeId] ?? ['amount' => 0.0, 'days' => 0];
                $gross = round(max(0, $basic + $overtimePay + $nightPay + $holidayPay + $restDayPay - $lateUndertime - $unpaid - $absenceDeduction)
                    + $serviceCharge['amount'] + $conversionPay, 2);
                if ($absentDays > 0) {
                    Db::exec(
                        "UPDATE absences SET payroll_period_id = ?, penalty_applied = 1, deducted_amount = ROUND(days * ?, 2)
                          WHERE employee_id = ? AND status = 'Recorded' AND absence_type = 'Unexcused' AND absence_date BETWEEN ? AND ? AND payroll_period_id IS NULL",
                        [$periodId, $daily, $employeeId, $start, $end]
                    );
                }

                $gov = $employedDays > 0 ? $rules->statutory($monthly) : ['sss' => 0, 'philhealth' => 0, 'pagibig' => 0];
                $employer = $employedDays > 0 ? $rules->employerShares($monthly) : ['msc' => 0, 'sss_er' => 0, 'sss_ec' => 0, 'philhealth_er' => 0, 'pagibig_er' => 0];
                $benefits = round((float) Db::val("SELECT COALESCE(SUM(p.employee_share), 0) FROM benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id
                                                    WHERE b.employee_id = ? AND b.status = 'Active' AND p.is_active = 1", [$employeeId]) / 2, 2);
                $taxable = $gross - $conversionPay - $gov['sss'] - $gov['philhealth'] - $gov['pagibig']; // converted SIL is de minimis
                $tax = $rules->withholdingTax($taxable);
                // Last regular payroll of December: settle the whole year's tax (withhold the shortfall or refund).
                [$taxAdjustment, $taxNote] = $yearEnd ? $this->yearEndAdjustment($employeeId, $period, $taxable, $tax) : [0.0, null];
                if ($taxAdjustment < 0) {
                    $taxAdjustment = max($taxAdjustment, -($tax + (float) Db::val(
                        "SELECT COALESCE(SUM(ps.withholding_tax + ps.tax_adjustment), 0) FROM payslips ps
                           JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE ps.employee_id = ? AND pp.run_type = 'Regular' AND pp.period_id <> ? AND YEAR(pp.end_date) = ?",
                        [$employeeId, $periodId, (int) substr($end, 0, 4)]
                    ))); // never refund more than was withheld
                }
                $deductions = round($gov['sss'] + $gov['philhealth'] + $gov['pagibig'] + $tax + $taxAdjustment + $benefits, 2);
                // Loan and cash advance installments, never more than the pay that is left.
                $loanLines = $this->loans->payrollDeductions($employeeId, $period, max(0, $gross - $deductions));
                $loans = round(array_sum($loanLines), 2);
                $deductions = round($deductions + $loans, 2);
                $net = round($gross - $deductions, 2);

                // HR3 check: someone employed in the period with no schedule and no clock-in at all is still paid the
                // monthly salary (absences exist only for scheduled days). Flag it; approval needs a confirmation.
                $hr3Check = null;
                if ($employedDays > 0 && $absentDays == 0 && $unpaidDays == 0
                    && ! Db::val("SELECT 1 FROM employee_schedules WHERE employee_id = ? AND work_date BETWEEN ? AND ? AND status = 'scheduled' AND shift_id IS NOT NULL LIMIT 1", [$employeeId, $start, $end])
                    && ! Db::val('SELECT 1 FROM attendance WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND clock_in BETWEEN ? AND ? LIMIT 1', [$employeeId, $accountId, "$start 00:00:00", "$end 23:59:59"])
                    && ! Db::val("SELECT 1 FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ? LIMIT 1", [$employeeId, $end, $start])) {
                    $hr3Check = self::NO_HR3_RECORD;
                    $totals['unscheduled'][] = $employeeId;
                }

                $payslipId = (string) Str::uuid();
                self::insertPayslip([
                    'payslip_id' => $payslipId, 'period_id' => $periodId, 'employee_id' => $employeeId, 'monthly_salary' => $monthly,
                    'regular_hours' => max(0, (float) $ts['total'] - $workedOt), 'overtime_hours' => $paidOt, 'night_diff_hours' => $nightHours,
                    'holiday_hours' => round($holidayHours, 2), 'late_minutes' => (int) $ts['late'], 'undertime_hours' => (float) $ts['ut'],
                    'unpaid_leave_days' => $unpaidDays, 'basic_pay' => $basic, 'overtime_pay' => $overtimePay, 'night_diff_pay' => $nightPay,
                    'holiday_pay' => $holidayPay, 'service_charge' => $serviceCharge['amount'], 'service_charge_days' => $serviceCharge['days'],
                    'rest_day_hours' => round($restDayHours, 2), 'rest_day_pay' => $restDayPay, 'absent_days' => $absentDays, 'absence_deduction' => $absenceDeduction,
                    'leave_conversion_days' => $conversionDays, 'leave_conversion_pay' => $conversionPay,
                    'late_undertime_deduction' => $lateUndertime, 'unpaid_leave_deduction' => $unpaid, 'gross_pay' => $gross,
                    'sss' => $gov['sss'], 'philhealth' => $gov['philhealth'], 'pagibig' => $gov['pagibig'],
                    'sss_msc' => $employer['msc'], 'sss_er' => $employer['sss_er'], 'sss_ec' => $employer['sss_ec'],
                    'philhealth_er' => $employer['philhealth_er'], 'pagibig_er' => $employer['pagibig_er'],
                    'withholding_tax' => $tax, 'tax_adjustment' => $taxAdjustment, 'benefit_deductions' => $benefits, 'loan_deductions' => $loans,
                    'total_deductions' => $deductions, 'net_pay' => $net, 'timesheet_count' => (int) $ts['n'], 'notes' => trim(($hr3Check ? $hr3Check.' ' : '').(string) $taxNote) ?: null,
                ]);
                foreach ($loanLines as $loanId => $amount) {
                    Db::exec(
                        'INSERT INTO employee_loan_deductions (deduction_id, loan_id, payslip_id, period_id, amount) VALUES (?, ?, ?, ?, ?)',
                        [(string) Str::uuid(), (string) $loanId, $payslipId, $periodId, $amount]
                    );
                }
                $totals['count']++;
                $totals['gross'] += $gross;
                $totals['net'] += $net;
            }
            $this->serviceCharge->savePool($serviceCharges['pool']);
            $totals['service_charge'] = $serviceCharges['pool']['distributed'];
            self::markComputed($periodId, $userId);

            return $totals;
        });
    }

    /**
     * hr4_compute_thirteenth_month(): 13th-month pay (PD 851), 1/12 of the basic pay earned in the calendar year.
     * Basic pay earned = released regular payslips of the year (basic pay minus late/undertime, unpaid leave and
     * absence deductions) + the monthly salary for every half-month no released regular payroll covers, minus
     * approved unpaid leave. Not subject to SSS, PhilHealth or Pag-IBIG; the excess over the tax-exempt ceiling is
     * noted for the year-end tax adjustment. Employees already separated get theirs in their final pay.
     *
     * @param array<string, mixed> $period
     * @return array<mixed>
     */
    public function thirteenthMonth(array $period, ?string $userId): array
    {
        $year = (int) substr($period['end_date'], 0, 4);
        $yearStart = "$year-01-01";
        $yearEnd = "$year-12-31";
        $workDays = $this->rules->setting('work_days_per_month', 22);
        $daily = static fn (float $monthly): float => $monthly / $workDays;
        $exempt = $this->rules->setting('thirteenth_month_tax_exempt', 90000);

        // Half-months (1-15, 16-end) and whether a released regular payroll covers them.
        $released = Db::all(
            "SELECT start_date, end_date FROM payroll_periods WHERE run_type = 'Regular' AND status = 'Released' AND start_date <= ? AND end_date >= ?",
            [$yearEnd, $yearStart]
        );
        $halves = [];
        for ($m = 1; $m <= 12; $m++) {
            $first = sprintf('%04d-%02d-01', $year, $m);
            foreach ([[$first, sprintf('%04d-%02d-15', $year, $m)], [sprintf('%04d-%02d-16', $year, $m), date('Y-m-t', (int) strtotime($first))]] as [$a, $b]) {
                $covered = false;
                foreach ($released as $r) {
                    $covered = $covered || ($r['start_date'] <= $b && $r['end_date'] >= $a);
                }
                $halves[] = [$a, $b, $covered];
            }
        }
        $employees = Db::all('SELECT employee_id, salary_amount, hire_date, end_date FROM employees
                               WHERE status IN (1, 2) AND salary_amount > 0 AND (hire_date IS NULL OR hire_date <= ?)', [$yearEnd]);

        return Db::tx(function () use ($period, $employees, $halves, $year, $yearStart, $yearEnd, $daily, $exempt, $userId): array {
            Db::exec('DELETE FROM payslips WHERE period_id = ?', [$period['period_id']]);
            $totals = ['count' => 0, 'gross' => 0.0, 'net' => 0.0, 'unapproved_ot_hours' => 0.0];
            foreach ($employees as $emp) {
                $monthly = (float) $emp['salary_amount'];
                $fromPayslips = (float) Db::val(
                    "SELECT COALESCE(SUM(ps.basic_pay - ps.late_undertime_deduction - ps.unpaid_leave_deduction - ps.absence_deduction), 0)
                       FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                      WHERE ps.employee_id = ? AND pp.run_type = 'Regular' AND pp.status = 'Released' AND pp.end_date BETWEEN ? AND ?",
                    [$emp['employee_id'], $yearStart, $yearEnd]
                );
                $unpaidLeave = Db::all(
                    "SELECT lr.start_date, lr.end_date, lr.half_day FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                      WHERE lr.employee_id = ? AND lr.status = 'Approved' AND lt.is_paid = 0 AND lr.start_date <= ? AND lr.end_date >= ?",
                    [$emp['employee_id'], $yearEnd, $yearStart]
                );
                $empStart = max($yearStart, $emp['hire_date'] ?: $yearStart);
                $empEnd = min($yearEnd, $emp['end_date'] ?: $yearEnd);
                $fill = 0.0;
                $fillHalves = 0;
                foreach ($halves as [$a, $b, $covered]) {
                    if ($covered || $b < $empStart || $a > $empEnd) {
                        continue;
                    }
                    $from = max($a, $empStart);
                    $to = min($b, $empEnd);
                    $fill += $monthly / 2 * PayrollRules::overlapDays($a, $b, $from, $to) / PayrollRules::overlapDays($a, $b, $a, $b);
                    foreach ($unpaidLeave as $leave) {
                        $days = PayrollRules::overlapDays($from, $to, $leave['start_date'], $leave['end_date']);
                        $fill -= ($leave['half_day'] ? min($days, 1) * 0.5 : $days) * $daily($monthly);
                    }
                    $fillHalves++;
                }
                $basic = round($fromPayslips + max(0, $fill), 2);
                $amount = round($basic / 12, 2);
                if ($amount <= 0) {
                    continue;
                }
                $excess = max(0, $amount - $exempt);
                $notes = sprintf(
                    'Basic pay earned in %d: %s (released payslips %s + salary fill-in %s for %d half-month(s)) ÷ 12. Not subject to SSS, PhilHealth or Pag-IBIG.%s',
                    $year,
                    Format::money($basic),
                    Format::money($fromPayslips),
                    Format::money(max(0, $fill)),
                    $fillHalves,
                    $excess > 0 ? ' '.Format::money($excess).' is above the '.Format::money($exempt).' tax-exempt ceiling: include it in the year-end tax adjustment.' : ' Tax-exempt (within the '.Format::money($exempt).' ceiling).'
                );
                Db::exec(
                    'INSERT INTO payslips (payslip_id, period_id, employee_id, monthly_salary, regular_hours, overtime_hours, night_diff_hours, holiday_hours,
                                           late_minutes, undertime_hours, unpaid_leave_days, basic_pay, overtime_pay, night_diff_pay, holiday_pay,
                                           late_undertime_deduction, unpaid_leave_deduction, gross_pay, sss, philhealth, pagibig, withholding_tax,
                                           benefit_deductions, total_deductions, net_pay, timesheet_count, notes)
                     VALUES (?, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0, ?, 0, 0, 0, 0, 0, ?, 0, 0, 0, 0, 0, 0, ?, 0, ?)',
                    [(string) Str::uuid(), $period['period_id'], $emp['employee_id'], $monthly, $amount, $amount, $amount, $notes]
                );
                $totals['count']++;
                $totals['gross'] += $amount;
                $totals['net'] += $amount;
            }
            self::markComputed($period['period_id'], $userId);

            return $totals;
        });
    }

    /**
     * hr4_year_end_adjustment(): in the last regular payroll of December, the tax due on the whole year's taxable
     * compensation minus what was withheld. Positive: withhold more now; negative: refund. Returns [adjustment, note].
     *
     * @param array<string, mixed> $period
     * @return array{float, string}
     */
    public function yearEndAdjustment(string $employeeId, array $period, float $taxableNow, float $taxNow): array
    {
        $year = (int) substr($period['end_date'], 0, 4);
        $other = Db::one("SELECT COALESCE(SUM(ps.gross_pay - ps.leave_conversion_pay - ps.sss - ps.philhealth - ps.pagibig), 0) AS taxable,
                                 COALESCE(SUM(ps.withholding_tax + ps.tax_adjustment), 0) AS withheld
                            FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                           WHERE ps.employee_id = ? AND pp.run_type = 'Regular' AND pp.period_id <> ? AND YEAR(pp.end_date) = ?
                             AND pp.status IN ('Computed', 'Approved', 'Released')", [$employeeId, $period['period_id'], $year]);
        $bonus = (float) Db::val(
            "SELECT COALESCE(SUM(ps.gross_pay), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
              WHERE ps.employee_id = ? AND pp.run_type = '13th Month' AND YEAR(pp.end_date) = ? AND pp.status IN ('Computed', 'Approved', 'Released')",
            [$employeeId, $year]
        );
        $taxableBonus = max(0, $bonus - $this->rules->setting('thirteenth_month_tax_exempt', 90000));
        $annualTaxable = round((float) $other['taxable'] + $taxableNow + $taxableBonus, 2);
        $due = $this->rules->annualTax($annualTaxable);
        $withheld = round((float) $other['withheld'] + $taxNow, 2);
        $adjustment = round($due - $withheld, 2);
        $note = sprintf(
            'Year-end tax %d: taxable %s, tax due %s, withheld %s → %s %s.',
            $year,
            Format::money($annualTaxable),
            Format::money($due),
            Format::money($withheld),
            $adjustment >= 0 ? 'withheld now' : 'refunded',
            Format::money(abs($adjustment))
        );

        return [$adjustment, $note];
    }

    /**
     * hr4_excused_hours(): late/undertime hours excused in a period, on each date with approved official business
     * (its hours) or approved half-day leave (half a working day), up to that day's late + undertime.
     */
    public function excusedHours(string $employeeId, string $userId, string $start, string $end, float $hoursPerDay): float
    {
        $excuse = [];
        foreach (Db::all(
            "SELECT work_date, SUM(hours) AS hours FROM ob_requests WHERE employee_id = ? AND status = 'Approved' AND work_date BETWEEN ? AND ? GROUP BY work_date",
            [$employeeId, $start, $end]
        ) as $row) {
            $excuse[$row['work_date']] = (float) $row['hours'];
        }
        foreach (Db::all(
            "SELECT start_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND half_day IS NOT NULL AND start_date BETWEEN ? AND ?",
            [$employeeId, $start, $end]
        ) as $row) {
            $excuse[$row['start_date']] = ($excuse[$row['start_date']] ?? 0) + $hoursPerDay / 2;
        }
        if (! $excuse) {
            return 0.0;
        }
        $dates = array_map('strval', array_keys($excuse));
        $marks = implode(', ', array_fill(0, count($dates), '?'));
        $total = 0.0;
        // The employee's timesheets (employee_id; older rows only have the account).
        foreach (Db::all(
            "SELECT period_start, SUM(late_minutes) / 60 + SUM(undertime_hours) AS short FROM timesheet
              WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND status = 'Approved' AND period_start IN ($marks) GROUP BY period_start",
            [$employeeId, $userId, ...$dates]
        ) as $row) {
            $total += min((float) $row['short'], $excuse[$row['period_start']]);
        }

        return round($total, 2);
    }

    /**
     * hr4_insert_payslip(): one payslip row from [column => value] (fixed column names in this class, never input).
     *
     * @param array<string, mixed> $row
     */
    private static function insertPayslip(array $row): void
    {
        Db::exec('INSERT INTO payslips ('.implode(', ', array_keys($row)).') VALUES ('.implode(', ', array_fill(0, count($row), '?')).')', array_values($row));
    }

    private static function markComputed(string $periodId, ?string $userId): void
    {
        Db::exec(
            "UPDATE payroll_periods SET status = 'Computed', computed_by = ?, computed_at = NOW(), approved_by = NULL, approved_at = NULL WHERE period_id = ?",
            [$userId, $periodId]
        );
    }
}
