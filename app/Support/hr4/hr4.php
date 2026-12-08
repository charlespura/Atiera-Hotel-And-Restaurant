<?php

/**
 * HR4: payroll computed from HR3 data, payslips, final pay and offboarding.
 *
 * Payroll inputs per employee and period (all read from HR3, nothing is typed twice):
 *   basic pay        employees.salary_amount / 2 (semi-monthly), pro-rated for mid-period hires/exits
 *   overtime, late,  APPROVED rows in hr3 timesheet whose period_start falls in the payroll period
 *   undertime        (overtime: when payroll setting overtime_requires_approval = 1, only up to the hours of
 *                    APPROVED overtime_requests dated in the period; the rest is reported, not paid)
 *   unpaid leave     APPROVED leave_requests of unpaid leave types (leave_types.is_paid = 0), the work days
 *                    they count (rest days and holidays are not deducted)
 *   absences         unexcused HR3 absences (status Recorded): one day's pay each, half for a half day
 *                    (payroll setting absence_deduction); the payroll that deducted them is saved on the absence
 *   night diff,      attendance clock-in/out: hours between 10 PM and 6 AM; hours worked on
 *   holiday pay      holidays by their type's pay rule (holiday_types.pay_rule: regular +100%, special +30%)
 *   rest-day pay     hours worked on a rest day (employee_schedules.rest_day_work): +30%; on a special holiday
 *                    that is also a rest day +50%; on a regular holiday that is also a rest day +160%
 *   leave conversion unused Service Incentive Leave converted to cash when HR3 closed the leave year
 *                    (employee_leave_balance.converted_days), paid once; de minimis, so not taxed
 *   deductions       SSS, PhilHealth, Pag-IBIG, BIR withholding tax (payroll_settings, tax_brackets),
 *                    active HR4 benefit enrollments (employee share) and loan installments (app/Support/hr4/loans.php)
 *   employer share   SSS (with EC), PhilHealth and Pag-IBIG paid by ATIERA on top (hr4_employer_shares)
 *   service charge   share of the CORE2 service charge by days worked, for covered staff (app/Support/hr4/service-charge.php)
 * This is a teaching implementation: verify rates and rules with an accountant before real use.
 */
require_once dirname(__DIR__) . '/system/hr.php';
require_once dirname(__DIR__) . '/hr4/loans.php';
require_once dirname(__DIR__) . '/hr4/service-charge.php';

function hr4_overlap_days(string $aStart, string $aEnd, string $bStart, string $bEnd): int
{
    $start = max(strtotime($aStart), strtotime($bStart));
    $end = min(strtotime($aEnd), strtotime($bEnd));
    return $end >= $start ? (int) round(($end - $start) / 86400) + 1 : 0;
}

/** Hours of [in, out] that fall between 22:00 and 06:00. */
function hr4_night_hours(int $in, int $out): float
{
    $hours = 0.0;
    for ($day = strtotime(date('Y-m-d', $in) . ' -1 day'); $day <= $out; $day += 86400) {
        $windowStart = strtotime(date('Y-m-d', $day) . ' 22:00:00');
        $windowEnd = $windowStart + 8 * 3600;
        $hours += max(0, min($out, $windowEnd) - max($in, $windowStart)) / 3600;
    }
    return round($hours, 2);
}

/** Employee share of SSS, PhilHealth and Pag-IBIG for ONE semi-monthly payslip. */
function hr4_statutory(float $monthly): array
{
    $msc = min(hr_setting('sss_msc_max', 35000), max(hr_setting('sss_msc_min', 5000), round($monthly / 500) * 500));
    $philhealthBase = min(hr_setting('philhealth_ceiling', 100000), max(hr_setting('philhealth_floor', 10000), $monthly));
    $pagibigBase = min(hr_setting('pagibig_max_base', 10000), $monthly);
    return [
        'sss' => round($msc * hr_setting('sss_employee_rate', 0.05) / 2, 2),
        'philhealth' => round($philhealthBase * hr_setting('philhealth_employee_rate', 0.025) / 2, 2),
        'pagibig' => round($pagibigBase * hr_setting('pagibig_employee_rate', 0.02) / 2, 2),
    ];
}

/**
 * Employer share of SSS (with EC), PhilHealth and Pag-IBIG for ONE semi-monthly payslip, and the SSS monthly
 * salary credit (msc) used. Same bases as hr4_statutory(). Paid by ATIERA on top of the salary, never deducted.
 */
function hr4_employer_shares(float $monthly): array
{
    $msc = min(hr_setting('sss_msc_max', 35000), max(hr_setting('sss_msc_min', 5000), round($monthly / 500) * 500));
    $philhealthBase = min(hr_setting('philhealth_ceiling', 100000), max(hr_setting('philhealth_floor', 10000), $monthly));
    $pagibigBase = min(hr_setting('pagibig_max_base', 10000), $monthly);
    $ec = $msc >= hr_setting('sss_ec_threshold', 15000) ? hr_setting('sss_ec_high', 30) : hr_setting('sss_ec_low', 10);
    return [
        'msc' => (float) $msc,
        'sss_er' => round($msc * hr_setting('sss_employer_rate', 0.10) / 2, 2),
        'sss_ec' => round($ec / 2, 2),
        'philhealth_er' => round($philhealthBase * hr_setting('philhealth_employer_rate', 0.025) / 2, 2),
        'pagibig_er' => round($pagibigBase * hr_setting('pagibig_employer_rate', 0.02) / 2, 2),
    ];
}

/** BIR semi-monthly withholding tax for a taxable amount. */
function hr4_withholding_tax(float $taxable): float
{
    $bracket = hr_one('SELECT * FROM tax_brackets WHERE lower_bound <= ? ORDER BY lower_bound DESC LIMIT 1', [max(0, $taxable)]);
    if (!$bracket) {
        return 0.0;
    }
    return round(max(0, (float) $bracket['base_tax'] + ($taxable - (float) $bracket['lower_bound']) * (float) $bracket['rate']), 2);
}

/** BIR annual income tax (TRAIN table in annual_tax_brackets) on a year's taxable compensation. */
function hr4_annual_tax(float $taxable): float
{
    $bracket = hr_one('SELECT * FROM annual_tax_brackets WHERE lower_bound <= ? ORDER BY lower_bound DESC LIMIT 1', [max(0, $taxable)]);
    if (!$bracket) {
        return 0.0;
    }
    return round(max(0, (float) $bracket['base_tax'] + ($taxable - (float) $bracket['lower_bound']) * (float) $bracket['rate']), 2);
}

/**
 * Year-end tax adjustment for one employee in the last regular payroll of December:
 * the tax due on the whole year's taxable compensation minus what was withheld (other payrolls of the year
 * plus this one). Positive: withhold more now; negative: refund. Returns [adjustment, note for the payslip].
 *   taxable for the year = every regular payroll of the year (gross - employee SSS, PhilHealth, Pag-IBIG)
 *                          + 13th-month pay above the tax-exempt ceiling
 */
function hr4_year_end_adjustment(string $employeeId, array $period, float $taxableNow, float $taxNow): array
{
    $year = (int) substr($period['end_date'], 0, 4);
    $other = hr_one("SELECT COALESCE(SUM(ps.gross_pay - ps.leave_conversion_pay - ps.sss - ps.philhealth - ps.pagibig), 0) AS taxable,
                            COALESCE(SUM(ps.withholding_tax + ps.tax_adjustment), 0) AS withheld
                       FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                      WHERE ps.employee_id = ? AND pp.run_type = 'Regular' AND pp.period_id <> ? AND YEAR(pp.end_date) = ?
                        AND pp.status IN ('Computed', 'Approved', 'Released')", [$employeeId, $period['period_id'], $year]);
    $bonus = (float) hr_val(
        "SELECT COALESCE(SUM(ps.gross_pay), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                              WHERE ps.employee_id = ? AND pp.run_type = '13th Month' AND YEAR(pp.end_date) = ? AND pp.status IN ('Computed', 'Approved', 'Released')",
        [$employeeId, $year]
    );
    $taxableBonus = max(0, $bonus - hr_setting('thirteenth_month_tax_exempt', 90000));
    $annualTaxable = round((float) $other['taxable'] + $taxableNow + $taxableBonus, 2);
    $due = hr4_annual_tax($annualTaxable);
    $withheld = round((float) $other['withheld'] + $taxNow, 2);
    $adjustment = round($due - $withheld, 2);
    $note = sprintf(
        'Year-end tax %d: taxable %s, tax due %s, withheld %s → %s %s.',
        $year,
        hr_money($annualTaxable),
        hr_money($due),
        hr_money($withheld),
        $adjustment >= 0 ? 'withheld now' : 'refunded',
        hr_money(abs($adjustment))
    );
    return [$adjustment, $note];
}

/** Insert one payslip row from [column => value] (the column names are fixed strings in this file, never input). */
function hr4_insert_payslip(array $row): void
{
    hr_exec('INSERT INTO payslips (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

/**
 * Hours of late/undertime that are excused in a period: on each date with approved official business
 * (its hours) or approved half-day leave (half a working day), up to that day's late + undertime
 * from approved HR3 timesheets.
 */
function hr4_excused_hours(string $employeeId, string $userId, string $start, string $end, float $hoursPerDay): float
{
    $excuse = [];
    foreach (hr_all(
        "SELECT work_date, SUM(hours) AS hours FROM ob_requests WHERE employee_id = ? AND status = 'Approved' AND work_date BETWEEN ? AND ? GROUP BY work_date",
        [$employeeId, $start, $end]
    ) as $row) {
        $excuse[$row['work_date']] = (float) $row['hours'];
    }
    foreach (hr_all(
        "SELECT start_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND half_day IS NOT NULL AND start_date BETWEEN ? AND ?",
        [$employeeId, $start, $end]
    ) as $row) {
        $excuse[$row['start_date']] = ($excuse[$row['start_date']] ?? 0) + $hoursPerDay / 2;
    }
    if (!$excuse) {
        return 0.0;
    }
    $dates = array_keys($excuse);
    $marks = implode(', ', array_fill(0, count($dates), '?'));
    $total = 0.0;
    // The employee's timesheets (employee_id; older rows only have the account).
    foreach (hr_all(
        "SELECT period_start, SUM(late_minutes) / 60 + SUM(undertime_hours) AS short FROM timesheet
                      WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND status = 'Approved' AND period_start IN ($marks) GROUP BY period_start",
        [$employeeId, $userId, ...$dates]
    ) as $row) {
        $total += min((float) $row['short'], $excuse[$row['period_start']]);
    }
    return round($total, 2);
}

/** Payslip note of an employee with no HR3 schedule, attendance or leave in the period (checked before approval). */
const HR4_NO_HR3_RECORD = 'HR3 check: no schedule, attendance or leave in this period.';

/** Employees of a computed period flagged by the HR3 check: [employee name, ...]. */
function hr4_unscheduled(string $periodId): array
{
    return array_column(hr_all("SELECT CONCAT(e.first_name, ' ', e.last_name) AS name FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id
                                 WHERE ps.period_id = ? AND ps.notes LIKE ? ORDER BY name", [$periodId, HR4_NO_HR3_RECORD . '%']), 'name');
}

/** Compute (or recompute) every payslip of an Open/Computed period. */
function hr4_compute_period(string $periodId): array
{
    $period = hr_one("SELECT * FROM payroll_periods WHERE period_id = ? AND status IN ('Open', 'Computed')", [$periodId]);
    if (!$period) {
        throw new RuntimeException('Only an Open or Computed period can be computed.');
    }
    if (($period['run_type'] ?? 'Regular') === '13th Month') {
        return hr4_compute_thirteenth_month($period);
    }
    $start = $period['start_date'];
    $end = $period['end_date'];
    $periodDays = hr4_overlap_days($start, $end, $start, $end);
    $workDays = hr_setting('work_days_per_month', 22);
    $hoursPerDay = hr_setting('hours_per_day', 8);
    $otNeedsApproval = hr_setting('overtime_requires_approval', 0) >= 1;
    $yearEnd = hr_setting('year_end_adjustment', 1) >= 1 && substr($end, 5) === '12-31';

    // Holiday premiums follow each holiday type's pay rule (HR3 Holidays), not its name: Maundy Thursday,
    // Good Friday and the two Eids are regular holidays.
    $holidays = [];
    foreach (hr_all("SELECT h.holiday_date, t.pay_rule FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                      WHERE h.status = 'Active' AND h.holiday_date BETWEEN ? AND ? AND t.pay_rule IN ('regular', 'special')", [$start, $end]) as $row) {
        if ($row['pay_rule'] === 'regular') {
            $holidays[$row['holiday_date']] = 'regular';
        } else {
            $holidays[$row['holiday_date']] ??= 'special';
        }
    }
    require_once dirname(__DIR__) . '/hr3/time.php';

    $employees = hr_all(
        'SELECT employee_id, user_id, salary_amount, hire_date, end_date FROM employees
          WHERE status IN (1, 2) AND salary_amount > 0 AND (hire_date IS NULL OR hire_date <= ?) AND (end_date IS NULL OR end_date >= ?)',
        [$end, $start]
    );

    return hr_tx(function () use ($period, $periodId, $employees, $start, $end, $periodDays, $workDays, $hoursPerDay, $holidays, $otNeedsApproval, $yearEnd) {
        hr_exec('DELETE FROM payslips WHERE period_id = ?', [$periodId]);
        $totals = ['count' => 0, 'gross' => 0.0, 'net' => 0.0, 'unapproved_ot_hours' => 0.0, 'unscheduled' => []];
        // RA 11360: 100% of the service charge available goes to covered staff, by days worked.
        $serviceCharges = sc_distribution($period, $employees);
        foreach ($employees as $emp) {
            $monthly = (float) $emp['salary_amount'];
            $daily = $monthly / $workDays;
            $hourly = $daily / $hoursPerDay;
            $employedDays = hr4_overlap_days($start, $end, $emp['hire_date'] ?: $start, $emp['end_date'] ?: $end);
            $basic = round($monthly / 2 * ($employedDays / $periodDays), 2);

            $ts = hr_one(
                "SELECT COUNT(*) n, COALESCE(SUM(total_hours), 0) total, COALESCE(SUM(overtime_hours), 0) ot,
                                 COALESCE(SUM(undertime_hours), 0) ut, COALESCE(SUM(late_minutes), 0) late
                            FROM timesheet WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND status = 'Approved' AND period_start BETWEEN ? AND ?",
                [$emp['employee_id'], (string) $emp['user_id'], $start, $end]
            ); // by employee: history stays when the account changes

            // Unpaid leave: only the work days the leave counts (rest days and holidays are not deducted).
            $unpaidDays = 0;
            foreach (hr_all(
                "SELECT lr.start_date, lr.end_date, lr.half_day, lr.counted_dates FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                              WHERE lr.employee_id = ? AND lr.status = 'Approved' AND lt.is_paid = 0 AND lr.start_date <= ? AND lr.end_date >= ?",
                [$emp['employee_id'], $end, $start]
            ) as $leave) {
                $days = count(array_filter(hr3_leave_dates_of($leave), static fn ($d) => $d >= $start && $d <= $end));
                $unpaidDays += $leave['half_day'] ? min($days, 1) * 0.5 : $days; // half-day leave = 0.5 day
            }

            // Unexcused absences (HR3): one day's pay each, half for a half day; saved on the absence.
            $absentDays = 0.0;
            if (hr_setting('absence_deduction', 1) >= 1) {
                hr_exec("UPDATE absences SET payroll_period_id = NULL, deducted_amount = 0, penalty_applied = 0 WHERE employee_id = ? AND payroll_period_id = ?", [$emp['employee_id'], $periodId]);
                $absentDays = (float) hr_val("SELECT COALESCE(SUM(days), 0) FROM absences WHERE employee_id = ? AND status = 'Recorded' AND absence_type = 'Unexcused'
                                                AND absence_date BETWEEN ? AND ? AND payroll_period_id IS NULL", [$emp['employee_id'], $start, $end]);
            }

            $nightHours = 0.0;
            $holidayPay = 0.0;
            $holidayHours = 0.0;
            $restDayHours = 0.0;
            $restDayPay = 0.0;
            foreach (hr_all(
                "SELECT a.clock_in, a.clock_out, a.hours_worked, es.work_date, es.rest_day_work, t.total_hours AS paid_hours
                               FROM attendance a
                               LEFT JOIN employee_schedules es ON es.schedule_id = a.schedule_id
                               LEFT JOIN timesheet t ON t.period_start = es.work_date AND t.status = 'Approved'
                                     AND (t.employee_id = es.employee_id OR (t.employee_id IS NULL AND t.user_id = a.user_id))
                              WHERE (a.employee_id = ? OR (a.employee_id IS NULL AND a.user_id = ?)) AND a.clock_out IS NOT NULL AND a.clock_in BETWEEN ? AND ?",
                [$emp['employee_id'], (string) $emp['user_id'], "$start 00:00:00", "$end 23:59:59"]
            ) as $att) {
                $in = strtotime($att['clock_in']);
                $out = strtotime($att['clock_out']);
                $nightHours += hr4_night_hours($in, $out);
                $day = $att['work_date'] ?: date('Y-m-d', $in);
                $type = $holidays[$day] ?? null;
                $restDay = (int) ($att['rest_day_work'] ?? 0) === 1;
                if (!$type && !$restDay) {
                    continue;
                }
                // Paid hours from the approved timesheet (inside the shift, plus overtime); else the clock span.
                $worked = $att['paid_hours'] !== null ? (float) $att['paid_hours'] : ($att['hours_worked'] !== null ? (float) $att['hours_worked'] : ($out - $in) / 3600);
                if ($restDay) {
                    $premium = $type === 'regular' ? hr_setting('regular_holiday_rest_day_premium', 1.6)
                        : ($type === 'special' ? hr_setting('special_holiday_rest_day_premium', 0.5) : hr_setting('rest_day_premium', 0.3));
                    $restDayHours += $worked;
                    $restDayPay += $worked * $hourly * $premium;
                } else {
                    $holidayHours += $worked;
                    $holidayPay += $worked * $hourly * hr_setting($type === 'regular' ? 'regular_holiday_premium' : 'special_holiday_premium', $type === 'regular' ? 1.0 : 0.3);
                }
            }

            // Unused SIL converted to cash when the leave year was closed: paid once, in this payroll.
            $conversionDays = 0.0;
            foreach (hr_all("SELECT id, converted_days FROM employee_leave_balance WHERE employee_id = ? AND converted_days > 0
                               AND (converted_period_id IS NULL OR converted_period_id = ?) AND closed_at <= ?", [$emp['employee_id'], $periodId, "$end 23:59:59"]) as $conversion) {
                $conversionDays += (float) $conversion['converted_days'];
                hr_exec('UPDATE employee_leave_balance SET converted_period_id = ? WHERE id = ?', [$periodId, $conversion['id']]);
            }

            // Overtime: worked hours come from approved timesheets; with approval required, only hours
            // covered by approved HR3 overtime requests are paid.
            $workedOt = (float) $ts['ot'];
            $paidOt = $workedOt;
            if ($otNeedsApproval) {
                $approvedOt = (float) hr_val(
                    "SELECT COALESCE(SUM(hours), 0) FROM overtime_requests
                                               WHERE employee_id = ? AND status = 'Approved' AND work_date BETWEEN ? AND ?",
                    [$emp['employee_id'], $start, $end]
                );
                $paidOt = min($workedOt, $approvedOt);
                $totals['unapproved_ot_hours'] += $workedOt - $paidOt;
            }
            $overtimePay = round($paidOt * $hourly * hr_setting('overtime_multiplier', 1.25), 2);
            $nightPay = round($nightHours * $hourly * hr_setting('night_diff_rate', 0.10), 2);
            $holidayPay = round($holidayPay, 2);
            $restDayPay = round($restDayPay, 2);
            $absenceDeduction = round($absentDays * $daily, 2);
            $conversionPay = round($conversionDays * $daily, 2);
            // Late and undertime, minus hours excused by approved official business and half-day leave.
            $excused = hr4_excused_hours($emp['employee_id'], (string) $emp['user_id'], $start, $end, $hoursPerDay);
            $lateUndertime = round(max(0, (float) $ts['late'] / 60 + (float) $ts['ut'] - $excused) * $hourly, 2);
            $unpaid = round($unpaidDays * $daily, 2);
            $serviceCharge = $serviceCharges['shares'][$emp['employee_id']] ?? ['amount' => 0.0, 'days' => 0];
            $gross = round(max(0, $basic + $overtimePay + $nightPay + $holidayPay + $restDayPay - $lateUndertime - $unpaid - $absenceDeduction)
                + $serviceCharge['amount'] + $conversionPay, 2);
            if ($absentDays > 0) {
                hr_exec(
                    "UPDATE absences SET payroll_period_id = ?, penalty_applied = 1, deducted_amount = ROUND(days * ?, 2)
                          WHERE employee_id = ? AND status = 'Recorded' AND absence_type = 'Unexcused' AND absence_date BETWEEN ? AND ? AND payroll_period_id IS NULL",
                    [$periodId, $daily, $emp['employee_id'], $start, $end]
                );
            }

            $gov = $employedDays > 0 ? hr4_statutory($monthly) : ['sss' => 0, 'philhealth' => 0, 'pagibig' => 0];
            $employer = $employedDays > 0 ? hr4_employer_shares($monthly) : ['msc' => 0, 'sss_er' => 0, 'sss_ec' => 0, 'philhealth_er' => 0, 'pagibig_er' => 0];
            $benefits = round((float) hr_val("SELECT COALESCE(SUM(p.employee_share), 0) FROM benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id
                                               WHERE b.employee_id = ? AND b.status = 'Active' AND p.is_active = 1", [$emp['employee_id']]) / 2, 2);
            $taxable = $gross - $conversionPay - $gov['sss'] - $gov['philhealth'] - $gov['pagibig']; // converted SIL is de minimis
            $tax = hr4_withholding_tax($taxable);
            // Last regular payroll of December: settle the whole year's tax (withhold the shortfall or refund).
            [$taxAdjustment, $taxNote] = $yearEnd ? hr4_year_end_adjustment($emp['employee_id'], $period, $taxable, $tax) : [0.0, null];
            if ($taxAdjustment < 0) {
                $taxAdjustment = max($taxAdjustment, -($tax + (float) hr_val(
                    "SELECT COALESCE(SUM(ps.withholding_tax + ps.tax_adjustment), 0) FROM payslips ps
                    JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE ps.employee_id = ? AND pp.run_type = 'Regular' AND pp.period_id <> ? AND YEAR(pp.end_date) = ?",
                    [$emp['employee_id'], $periodId, (int) substr($end, 0, 4)]
                ))); // never refund more than was withheld
            }
            $deductions = round($gov['sss'] + $gov['philhealth'] + $gov['pagibig'] + $tax + $taxAdjustment + $benefits, 2);
            // Loan and cash advance installments (app/Support/hr4/loans.php), never more than the pay that is left.
            $loanLines = loan_payroll_deductions($emp['employee_id'], $period, max(0, $gross - $deductions));
            $loans = round(array_sum($loanLines), 2);
            $deductions = round($deductions + $loans, 2);
            $net = round($gross - $deductions, 2);

            // HR3 check: someone employed in the period with no schedule and no clock-in at all is still paid the
            // monthly salary (absences exist only for scheduled days). Flag it; approval needs a confirmation.
            $hr3Check = null;
            if ($employedDays > 0 && $absentDays == 0 && $unpaidDays == 0
                && !hr_val("SELECT 1 FROM employee_schedules WHERE employee_id = ? AND work_date BETWEEN ? AND ? AND status = 'scheduled' AND shift_id IS NOT NULL LIMIT 1", [$emp['employee_id'], $start, $end])
                && !hr_val('SELECT 1 FROM attendance WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND clock_in BETWEEN ? AND ? LIMIT 1', [$emp['employee_id'], (string) $emp['user_id'], "$start 00:00:00", "$end 23:59:59"])
                && !hr_val("SELECT 1 FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ? LIMIT 1", [$emp['employee_id'], $end, $start])) {
                $hr3Check = HR4_NO_HR3_RECORD;
                $totals['unscheduled'][] = $emp['employee_id'];
            }

            $payslipId = hr_uuid();
            hr4_insert_payslip([
                'payslip_id' => $payslipId, 'period_id' => $periodId, 'employee_id' => $emp['employee_id'], 'monthly_salary' => $monthly,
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
                'total_deductions' => $deductions, 'net_pay' => $net, 'timesheet_count' => (int) $ts['n'], 'notes' => trim(($hr3Check ? $hr3Check . ' ' : '') . (string) $taxNote) ?: null,
            ]);
            foreach ($loanLines as $loanId => $amount) {
                hr_exec(
                    'INSERT INTO employee_loan_deductions (deduction_id, loan_id, payslip_id, period_id, amount) VALUES (?, ?, ?, ?, ?)',
                    [hr_uuid(), $loanId, $payslipId, $periodId, $amount]
                );
            }
            $totals['count']++;
            $totals['gross'] += $gross;
            $totals['net'] += $net;
        }
        sc_save_pool($serviceCharges['pool']);
        $totals['service_charge'] = $serviceCharges['pool']['distributed'];
        hr_exec(
            "UPDATE payroll_periods SET status = 'Computed', computed_by = ?, computed_at = NOW(), approved_by = NULL, approved_at = NULL WHERE period_id = ?",
            [$_SESSION['user_id'] ?? null, $periodId]
        );
        return $totals;
    });
}

/** Payslip as printable HTML. */
/**
 * 13th-month pay (PD 851): 1/12 of the basic pay earned in the calendar year.
 *   Basic pay earned = RELEASED regular payslips of the year (basic pay minus late/undertime and unpaid
 *   leave deductions) + for every half-month that no released regular payroll covers, the monthly
 *   salary for the days employed minus approved unpaid leave (salary fill-in).
 *   Not subject to SSS, PhilHealth or Pag-IBIG. Tax-exempt up to the TRAIN ceiling (payroll setting
 *   thirteenth_month_tax_exempt, 90,000); any excess is noted for the year-end tax adjustment, not withheld.
 * Employees already separated are not included: their pro-rated 13th month is in their final pay.
 */
function hr4_compute_thirteenth_month(array $period): array
{
    $year = (int) substr($period['end_date'], 0, 4);
    $yearStart = "$year-01-01";
    $yearEnd = "$year-12-31";
    $daily = static fn (float $monthly) => $monthly / hr_setting('work_days_per_month', 22);
    $exempt = hr_setting('thirteenth_month_tax_exempt', 90000);

    // Half-months (1-15, 16-end) and whether a released regular payroll covers them.
    $released = hr_all(
        "SELECT start_date, end_date FROM payroll_periods WHERE run_type = 'Regular' AND status = 'Released' AND start_date <= ? AND end_date >= ?",
        [$yearEnd, $yearStart]
    );
    $halves = [];
    for ($m = 1; $m <= 12; $m++) {
        $first = sprintf('%04d-%02d-01', $year, $m);
        foreach ([[$first, sprintf('%04d-%02d-15', $year, $m)], [sprintf('%04d-%02d-16', $year, $m), date('Y-m-t', strtotime($first))]] as [$a, $b]) {
            $covered = false;
            foreach ($released as $r) {
                $covered = $covered || ($r['start_date'] <= $b && $r['end_date'] >= $a);
            }
            $halves[] = [$a, $b, $covered];
        }
    }
    $employees = hr_all('SELECT employee_id, salary_amount, hire_date, end_date FROM employees
                          WHERE status IN (1, 2) AND salary_amount > 0 AND (hire_date IS NULL OR hire_date <= ?)', [$yearEnd]);

    return hr_tx(function () use ($period, $employees, $halves, $year, $yearStart, $yearEnd, $daily, $exempt) {
        hr_exec('DELETE FROM payslips WHERE period_id = ?', [$period['period_id']]);
        $totals = ['count' => 0, 'gross' => 0.0, 'net' => 0.0, 'unapproved_ot_hours' => 0.0];
        foreach ($employees as $emp) {
            $monthly = (float) $emp['salary_amount'];
            $fromPayslips = (float) hr_val(
                "SELECT COALESCE(SUM(ps.basic_pay - ps.late_undertime_deduction - ps.unpaid_leave_deduction - ps.absence_deduction), 0)
                                              FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                             WHERE ps.employee_id = ? AND pp.run_type = 'Regular' AND pp.status = 'Released' AND pp.end_date BETWEEN ? AND ?",
                [$emp['employee_id'], $yearStart, $yearEnd]
            );
            $unpaidLeave = hr_all(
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
                $fill += $monthly / 2 * hr4_overlap_days($a, $b, $from, $to) / hr4_overlap_days($a, $b, $a, $b);
                foreach ($unpaidLeave as $leave) {
                    $days = hr4_overlap_days($from, $to, $leave['start_date'], $leave['end_date']);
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
                hr_money($basic),
                hr_money($fromPayslips),
                hr_money(max(0, $fill)),
                $fillHalves,
                $excess > 0 ? ' ' . hr_money($excess) . ' is above the ' . hr_money($exempt) . ' tax-exempt ceiling: include it in the year-end tax adjustment.' : ' Tax-exempt (within the ' . hr_money($exempt) . ' ceiling).'
            );
            hr_exec(
                'INSERT INTO payslips (payslip_id, period_id, employee_id, monthly_salary, regular_hours, overtime_hours, night_diff_hours, holiday_hours,
                                           late_minutes, undertime_hours, unpaid_leave_days, basic_pay, overtime_pay, night_diff_pay, holiday_pay,
                                           late_undertime_deduction, unpaid_leave_deduction, gross_pay, sss, philhealth, pagibig, withholding_tax,
                                           benefit_deductions, total_deductions, net_pay, timesheet_count, notes)
                     VALUES (?, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0, ?, 0, 0, 0, 0, 0, ?, 0, 0, 0, 0, 0, 0, ?, 0, ?)',
                [hr_uuid(), $period['period_id'], $emp['employee_id'], $monthly, $amount, $amount, $amount, $notes]
            );
            $totals['count']++;
            $totals['gross'] += $amount;
            $totals['net'] += $amount;
        }
        hr_exec(
            "UPDATE payroll_periods SET status = 'Computed', computed_by = ?, computed_at = NOW(), approved_by = NULL, approved_at = NULL WHERE period_id = ?",
            [$_SESSION['user_id'] ?? null, $period['period_id']]
        );
        return $totals;
    });
}

function hr4_payslip_html(array $p): string
{
    if (($p['run_type'] ?? 'Regular') === '13th Month') {
        return '<div class="hr-doc" data-ui-table-ignore>'
            . '<table><tr><td><strong style="font-size:18px">ATIERA Hotel &amp; Restaurant</strong><br>13th-month pay · ' . hr_e($p['period_name']) . '</td>'
            . '<td class="hr-num">Pay date: ' . hr_date($p['pay_date']) . '</td></tr></table>'
            . '<p style="margin:14px 0"><strong>' . hr_e($p['employee_name']) . '</strong> · ' . hr_e($p['employee_code']) . ' · ' . hr_e($p['position_title'] ?? '') . ' · ' . hr_e($p['department_name'] ?? '') . '</p>'
            . '<table><tr><th colspan="2">Earnings</th></tr><tr><td>13th-month pay</td><td class="hr-num">' . hr_money($p['gross_pay']) . '</td></tr>'
            . '<tr><th>Gross pay</th><th class="hr-num">' . hr_money($p['gross_pay']) . '</th></tr></table>'
            . '<p style="font-size:13px;color:#555;margin-top:12px">' . hr_e((string) $p['notes']) . '</p>'
            . '<p style="font-size:20px;text-align:right;margin-top:16px"><strong>Net pay ' . hr_money($p['net_pay']) . '</strong></p></div>';
    }
    $row = static fn ($label, $value, $note = '') => '<tr><td>' . hr_e($label) . ($note !== '' ? ' <small style="color:#777">' . hr_e($note) . '</small>' : '') . '</td><td class="hr-num">' . hr_money($value) . '</td></tr>';
    $earnings = $row('Basic pay', $p['basic_pay'], 'semi-monthly')
        . ($p['overtime_pay'] > 0 ? $row('Overtime', $p['overtime_pay'], $p['overtime_hours'] . ' h') : '')
        . ($p['night_diff_pay'] > 0 ? $row('Night differential', $p['night_diff_pay'], $p['night_diff_hours'] . ' h') : '')
        . ($p['holiday_pay'] > 0 ? $row('Holiday premium', $p['holiday_pay'], $p['holiday_hours'] . ' h') : '')
        . ((float) ($p['rest_day_pay'] ?? 0) > 0 ? $row('Rest-day premium', $p['rest_day_pay'], $p['rest_day_hours'] . ' h') : '')
        . ((float) ($p['leave_conversion_pay'] ?? 0) > 0 ? $row('Unused SIL converted to cash', $p['leave_conversion_pay'], rtrim(rtrim((string) $p['leave_conversion_days'], '0'), '.') . ' day(s), not taxed') : '')
        . ((float) ($p['service_charge'] ?? 0) > 0 ? $row('Service charge share', $p['service_charge'], rtrim(rtrim((string) $p['service_charge_days'], '0'), '.') . ' day(s) worked') : '')
        . ($p['late_undertime_deduction'] > 0 ? $row('Less: late / undertime', -$p['late_undertime_deduction'], $p['late_minutes'] . ' min late, ' . $p['undertime_hours'] . ' h undertime') : '')
        . ($p['unpaid_leave_deduction'] > 0 ? $row('Less: unpaid leave', -$p['unpaid_leave_deduction'], $p['unpaid_leave_days'] . ' day(s)') : '')
        . ((float) ($p['absence_deduction'] ?? 0) > 0 ? $row('Less: unexcused absences', -$p['absence_deduction'], rtrim(rtrim((string) $p['absent_days'], '0'), '.') . ' day(s)') : '');
    $deductions = $row('SSS', $p['sss']) . $row('PhilHealth', $p['philhealth']) . $row('Pag-IBIG', $p['pagibig'])
        . $row('Withholding tax', $p['withholding_tax'])
        . ((float) ($p['tax_adjustment'] ?? 0) != 0 ? $row((float) $p['tax_adjustment'] > 0 ? 'Year-end tax adjustment' : 'Year-end tax refund', $p['tax_adjustment'], 'annual tax settled') : '')
        . ($p['benefit_deductions'] > 0 ? $row('HMO / benefits', $p['benefit_deductions']) : '');
    foreach ((array) ($p['loan_lines'] ?? []) as $loan) {
        $deductions .= $row($loan['loan_type'], $loan['amount'], $loan['loan_no'] . ($loan['reference_no'] ? ' · ' . $loan['reference_no'] : ''));
    }
    $employerTotal = (float) ($p['sss_er'] ?? 0) + (float) ($p['sss_ec'] ?? 0) + (float) ($p['philhealth_er'] ?? 0) + (float) ($p['pagibig_er'] ?? 0);
    $employer = $employerTotal > 0
        ? '<p style="font-size:13px;color:#555;margin-top:12px">Paid by ATIERA for you, not deducted: SSS ' . hr_money((float) $p['sss_er'] + (float) $p['sss_ec'])
          . ' (incl. EC ' . hr_money($p['sss_ec']) . '), PhilHealth ' . hr_money($p['philhealth_er']) . ', Pag-IBIG ' . hr_money($p['pagibig_er'])
          . ' · total ' . hr_money($employerTotal) . '.</p>'
        : '';
    return '<div class="hr-doc" data-ui-table-ignore>'
        . '<table><tr><td><strong style="font-size:18px">ATIERA Hotel &amp; Restaurant</strong><br>Payslip · ' . hr_e($p['period_name']) . '</td>'
        . '<td class="hr-num">Pay date: ' . hr_date($p['pay_date']) . '<br>' . hr_date($p['start_date']) . ' – ' . hr_date($p['end_date']) . '</td></tr></table>'
        . '<p style="margin:14px 0"><strong>' . hr_e($p['employee_name']) . '</strong> · ' . hr_e($p['employee_code']) . ' · ' . hr_e($p['position_title'] ?? '') . ' · ' . hr_e($p['department_name'] ?? '') . '<br>'
        . 'Monthly salary ' . hr_money($p['monthly_salary']) . ' · ' . (int) $p['timesheet_count'] . ' approved HR3 timesheet(s)</p>'
        . '<table><tr><th colspan="2">Earnings</th></tr>' . $earnings . '<tr><th>Gross pay</th><th class="hr-num">' . hr_money($p['gross_pay']) . '</th></tr></table><br>'
        . '<table><tr><th colspan="2">Deductions</th></tr>' . $deductions . '<tr><th>Total deductions</th><th class="hr-num">' . hr_money($p['total_deductions']) . '</th></tr></table>'
        . '<p style="font-size:20px;text-align:right;margin-top:16px"><strong>Net pay ' . hr_money($p['net_pay']) . '</strong></p>' . $employer
        . (!empty($p['notes']) ? '<p style="font-size:13px;color:#555;margin-top:6px">' . hr_e((string) $p['notes']) . '</p>' : '') . '</div>';
}

function hr4_payslip(string $payslipId): ?array
{
    $payslip = hr_one(
        "SELECT ps.*, pp.name AS period_name, pp.run_type, pp.start_date, pp.end_date, pp.pay_date, pp.status AS period_status,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name, e.employee_code, e.department_id, e.user_id,
                d.name AS department_name, p.title AS position_title
           FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id JOIN employees e ON e.employee_id = ps.employee_id
           LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
          WHERE ps.payslip_id = ?",
        [$payslipId]
    );
    if ($payslip && (float) ($payslip['loan_deductions'] ?? 0) > 0) {
        $payslip['loan_lines'] = loan_payslip_lines($payslipId);
    }
    return $payslip;
}

/** Final pay estimate: unpaid salary to last day, convertible leave, pro-rated 13th month, minus deductions and company loans still owed. */
function hr4_final_pay(array $separation, array $employee): array
{
    $monthly = (float) $employee['salary_amount'];
    $daily = $monthly / hr_setting('work_days_per_month', 22);
    $lastPaid = hr_val("SELECT MAX(pp.end_date) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                         WHERE ps.employee_id = ? AND pp.status = 'Released' AND pp.run_type = 'Regular'", [$employee['employee_id']]);
    $from = $lastPaid ? date('Y-m-d', strtotime($lastPaid . ' +1 day')) : ($employee['hire_date'] ?: $separation['last_day']);
    $from = max($from, $employee['hire_date'] ?: $from);
    $unpaidDays = $from <= $separation['last_day'] ? hr4_overlap_days($from, $separation['last_day'], $from, $separation['last_day']) : 0;
    $finalSalary = round($unpaidDays * $monthly * 12 / 365, 2);

    $leaveDays = (float) hr_val(
        "SELECT COALESCE(SUM(GREATEST(b.total_days - b.used_days, 0)), 0) FROM employee_leave_balance b
                                   JOIN leave_types t ON t.leave_type_id = b.leave_type_id
                                  WHERE b.employee_id = ? AND t.is_paid = 1 AND b.year = ? AND b.closed_at IS NULL
                                    AND (t.leave_name LIKE '%Vacation%' OR t.leave_name LIKE '%Service Incentive%')",
        [$employee['employee_id'], (int) substr((string) $separation['last_day'], 0, 4)]
    );
    $leavePay = round($leaveDays * $daily, 2);

    $year = substr($separation['last_day'], 0, 4);
    $basicThisYear = (float) hr_val("SELECT COALESCE(SUM(ps.basic_pay), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                      WHERE ps.employee_id = ? AND pp.status = 'Released' AND pp.run_type = 'Regular' AND YEAR(pp.end_date) = ?", [$employee['employee_id'], (int) $year]);
    // Minus any 13th-month pay already released this year (a December run before the last day).
    $thirteenthPaid = (float) hr_val("SELECT COALESCE(SUM(ps.gross_pay), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                       WHERE ps.employee_id = ? AND pp.status = 'Released' AND pp.run_type = '13th Month' AND YEAR(pp.end_date) = ?", [$employee['employee_id'], (int) $year]);
    $thirteenth = round(max(0, ($basicThisYear + $finalSalary) / 12 - $thirteenthPaid), 2);
    $other = (float) $separation['other_deductions'];
    $beforeLoans = round(max(0, $finalSalary + $leavePay + $thirteenth - $other), 2);
    // Active company loan types still owed come off the final pay (as far as it goes).
    $loanBalance = round(array_sum(array_column(loan_open_company_balances($employee['employee_id']), 'balance')), 2);
    $loanDeduction = round(min($loanBalance, $beforeLoans), 2);
    $total = round($beforeLoans - $loanDeduction, 2);
    return [
        'unpaid_days' => $unpaidDays, 'salary_from' => $from, 'final_salary' => $finalSalary,
        'leave_days' => $leaveDays, 'leave_pay' => $leavePay,
        'basic_this_year' => $basicThisYear, 'thirteenth_month' => $thirteenth,
        'other_deductions' => $other, 'loan_balance' => $loanBalance, 'loan_deduction' => $loanDeduction, 'total' => $total,
    ];
}

/** Things HR3 must close before the HR3 clearance item can be signed. */
function hr4_hr3_clearance_issues(array $employee): array
{
    $issues = [];
    $pendingLeave = (int) hr_val("SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND status = 'Pending'", [$employee['employee_id']]);
    $pendingTimesheets = (int) hr_val(
        "SELECT COUNT(*) FROM timesheet WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND status = 'Pending'",
        [$employee['employee_id'], (string) $employee['user_id']]
    );
    $openClaims = (int) hr_val("SELECT COUNT(*) FROM claims WHERE employee_id = ? AND status IN ('Initiated', 'Submitted', 'Endorsed', 'Approved')", [$employee['employee_id']]);
    if ($pendingLeave) {
        $issues[] = "$pendingLeave pending leave request(s)";
    }
    if ($pendingTimesheets) {
        $issues[] = "$pendingTimesheets timesheet(s) not yet approved";
    }
    if ($openClaims) {
        $issues[] = "$openClaims claim(s) not yet paid or closed";
    }
    return $issues;
}

/** Close the employment: status Terminated, account deactivated (blocks HR3 login and clock-in), future shifts removed. */
function hr4_complete_separation(array $separation, array $employee, array $finalPay): void
{
    hr_tx(function () use ($separation, $employee, $finalPay) {
        hr_exec(
            "UPDATE separations SET status = 'Completed', final_pay_amount = ?, final_pay_breakdown = ?, completed_by = ?, completed_at = NOW() WHERE separation_id = ?",
            [$finalPay['total'], json_encode($finalPay), $_SESSION['user_id'] ?? null, $separation['separation_id']]
        );
        hr_exec('UPDATE employees SET status = 4, end_date = ? WHERE employee_id = ?', [$separation['last_day'], $employee['employee_id']]);
        if ($employee['user_id']) {
            hr_exec("UPDATE users SET is_active = 0 WHERE user_id = ?", [$employee['user_id']]);
        }
        hr_exec("DELETE FROM employee_schedules WHERE employee_id = ? AND work_date > ?", [$employee['employee_id'], $separation['last_day']]);
        loan_settle_final_pay($separation['separation_id'], $employee['employee_id'], (float) ($finalPay['loan_deduction'] ?? 0));
        hr_exec(
            "INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, from_position_id, from_salary, effective_date, remarks, changed_by)
                 VALUES (?, ?, 'Separation', ?, ?, ?, ?, ?, ?)",
            [hr_uuid(), $employee['employee_id'], $employee['department_id'], $employee['position_id'], $employee['salary_amount'], $separation['last_day'],
             $separation['type'] . ': ' . mb_substr($separation['reason'], 0, 400), $_SESSION['user_id'] ?? null]
        );
    });
    // Final pay that went entirely to loans has no FIN payment, so the settlement is booked here
    // (otherwise FIN posts it when it releases the final pay).
    $loanSettled = round((float) ($finalPay['loan_deduction'] ?? 0), 2);
    if ((float) $finalPay['total'] <= 0 && $loanSettled > 0) {
        require_once dirname(__DIR__, 2) . '/Fin/fin.php';
        fin_post(
            'Final pay',
            $separation['separation_id'],
            date('Y-m-d'),
            'Final pay of ' . trim(($employee['first_name'] ?? '') . ' ' . ($employee['last_name'] ?? '')) . ' used for loans owed',
            [fin_dr('5100', $loanSettled, $employee['department_id'] ?? null, 'Final pay'), fin_cr('1120', $loanSettled, null, 'Loans settled from final pay')],
            'Posted',
            $_SESSION['user_id'] ?? null
        );
    }
    hr_audit('hr4.separation.complete', ['separation_id' => $separation['separation_id'], 'employee_id' => $employee['employee_id'], 'final_pay' => $finalPay['total']], $employee['user_id']);
}
