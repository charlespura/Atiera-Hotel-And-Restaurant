<?php

namespace App\Hr4\Separation;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\HrVoucherSync;
use App\Fin\Financials\JournalPoster;
use App\Hr4\Loans\LoanAccounts;
use App\Hr4\Payroll\PayrollRules;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use App\Support\Target;
use Illuminate\Support\Str;

/**
 * HR4 Separation (legacy app/Hr4/Separation/SeparationService.php with the final pay helpers of app/Hr4/hr4.php):
 * record and approve a separation, sign each clearance area (HR3 and Logistics check for open items first), the
 * exit interview, final pay deductions, and completing it (final pay becomes a FIN payment voucher; the account
 * is deactivated).
 */
final class SeparationService
{
    public const AREAS = ['Department', 'HR3', 'IT', 'Logistics', 'Payroll', 'Finance'];

    public const MAIN_REASONS = ['Career growth', 'Compensation', 'Work schedule', 'Management', 'Personal', 'Relocation', 'Other'];

    public function __construct(
        private Access $access,
        private Notifier $notifier,
        private AuditTrail $audit,
        private LoanAccounts $loans,
        private PayrollRules $rules,
        private HrVoucherSync $vouchers,
        private JournalPoster $journal,
    ) {}

    /**
     * Who signs which clearance item: whoever approves separations signs any line; the department line is the
     * employee's department head (clearance at department scope); HR3, Payroll and Finance each have their own
     * separation.clearance.* permission, and Logistics is whoever manages assets.
     *
     * @param array<string, mixed> $employee
     */
    public function canSign(User $user, string $area, array $employee): bool
    {
        if (! $this->access->can($user, 'separation.clearance.sign', Target::of($employee))) {
            return false;
        }
        if ($this->access->can($user, 'separation.approve')) {
            return true;
        }

        return match ($area) {
            'Department' => $this->access->scope($user, 'separation.clearance.sign') === 'department'
                && $this->access->can($user, 'separation.clearance.sign', ['department_id' => $employee['department_id'], 'employee_id' => null]),
            'HR3' => $this->access->can($user, 'separation.clearance.hr3'),
            'Payroll' => $this->access->can($user, 'separation.clearance.payroll'),
            'Finance' => $this->access->can($user, 'separation.clearance.finance'),
            'Logistics' => $this->access->can($user, 'asset.manage'),
            default => false,
        };
    }

    /**
     * Names of the active separation types.
     *
     * @return list<mixed>
     */
    public function types(): array
    {
        return array_column(Db::all('SELECT name FROM hr_separation_types WHERE is_active = 1 ORDER BY name'), 'name');
    }

    /** The name of the active Resignation type ('' when none). */
    public function resignationType(): string
    {
        return (string) Db::val("SELECT name FROM hr_separation_types WHERE system_key = 'resignation' AND is_active = 1");
    }

    /** @return array<string, mixed>|null */
    public function find(string $separationId): ?array
    {
        return Db::one('SELECT * FROM separations WHERE separation_id = ?', [$separationId]);
    }

    /**
     * hr_employee(): the employee with the names the page and the certificate show.
     *
     * @return array<string, mixed>|null
     */
    public function employee(?string $employeeId): ?array
    {
        return $employeeId ? Db::one("SELECT e.*, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name, p.title AS position_title
                                       FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
                                       LEFT JOIN positions p ON p.position_id = e.position_id
                                      WHERE e.employee_id = ?", [$employeeId]) : null;
    }

    /** Records a separation (pending approval) and returns its id. */
    public function create(string $employeeId, string $type, ?string $lastDay, string $reason, string $userId): string
    {
        $target = $this->employee($employeeId);
        if (! $target || ! in_array($type, $this->types(), true) || ! $lastDay || $reason === '') {
            throw new RuleViolation(__('Choose the employee, type, last day and reason.'));
        }
        if (Db::val("SELECT 1 FROM separations WHERE employee_id = ? AND status IN ('Pending','Clearance')", [$target['employee_id']])) {
            throw new RuleViolation(__('This employee already has a separation in progress.'));
        }
        $id = (string) Str::uuid();
        Db::exec('INSERT INTO separations (separation_id, employee_id, type, reason, last_day, filed_by) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $target['employee_id'], $type, $reason, $lastDay, $userId]);

        return $id;
    }

    /**
     * Approves a pending separation: clearance items are created for each area and the signers are told.
     *
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $separation
     */
    public function approve(array $separation, array $employee, string $userId): void
    {
        if ($separation['status'] !== 'Pending') {
            throw new RuleViolation(__('Only a pending separation can be approved.'));
        }
        Db::tx(function () use ($separation, $userId): void {
            Db::exec("UPDATE separations SET status = 'Clearance', approved_by = ?, approved_at = ? WHERE separation_id = ?",
                [$userId, date('Y-m-d H:i:s'), $separation['separation_id']]);
            \Illuminate\Support\Facades\DB::table('clearance_items')->insertOrIgnore(array_map(
                static fn (string $area): array => ['separation_id' => $separation['separation_id'], 'area' => $area], self::AREAS,
            ));
        });
        $this->notifier->permission('separation.clearance.sign', $employee['department_id'], 'separations', $separation['separation_id'],
            'Clearance to sign', $employee['full_name'].' is leaving on '.Format::date($separation['last_day']).'. Sign your area on the Separation page.');
    }

    public function reject(string $separationId): void
    {
        if (! Db::exec("UPDATE separations SET status = 'Rejected' WHERE separation_id = ? AND status = 'Pending'", [$separationId])) {
            return;
        }
        // An employee who filed their own resignation hears the answer; HR's own records stay between HR.
        $row = Db::one('SELECT s.type, s.filed_by, e.user_id, e.department_id FROM separations s JOIN employees e ON e.employee_id = s.employee_id
                         WHERE s.separation_id = ?', [$separationId]);
        if ($row && ! empty($row['user_id']) && (string) $row['filed_by'] === (string) $row['user_id']) {
            $this->notifier->user('employee', (string) $row['user_id'], $row['department_id'], 'separations', $separationId,
                'Your '.strtolower((string) $row['type']).' was not approved', 'HR did not approve your '.strtolower((string) $row['type']).' request. Talk to HR if you have questions.');
        }
    }

    /**
     * Signs one clearance area; HR3 needs no open leave, timesheets or claims, Logistics no issued assets.
     *
     * @param array<string, mixed> $employee
     */
    public function sign(string $separationId, string $area, array $employee, string $remarks, string $userId): void
    {
        if ($area === 'HR3' && ($issues = $this->hr3Issues($employee))) {
            throw new RuleViolation(__('HR3 cannot clear yet: :value1.', ['value1' => implode(', ', $issues)]));
        }
        if ($area === 'Logistics' && ($assets = $this->openAssets($employee['employee_id']))) {
            throw new RuleViolation(__('Logistics cannot clear yet: still issued :value1. Record the return in LOG1 → Assets (or mark it lost and add a deduction).', ['value1' => implode(', ', array_map(static fn (array $a): string => $a['asset_tag'].' '.$a['name'], $assets))]));
        }
        Db::exec("UPDATE clearance_items SET status = 'Cleared', remarks = ?, signed_by = ?, signed_at = ? WHERE separation_id = ? AND area = ?",
            [$remarks !== '' ? $remarks : null, $userId, date('Y-m-d H:i:s'), $separationId, $area]);
    }

    /**
     * Saves the exit interview ($in: main_reason, rating_job, rating_manager, rating_pay, comments); ratings are kept within 1–5.
     *
     * @param array<string, string> $in
     */
    public function saveExitInterview(string $separationId, array $in, bool $wouldReturn): void
    {
        $rating = static fn (mixed $value): int => max(1, min(5, (int) $value));
        \Illuminate\Support\Facades\DB::table('exit_interviews')->upsert([[
            'separation_id' => $separationId,
            'main_reason' => ($in['main_reason'] ?? '') !== '' ? $in['main_reason'] : 'Other',
            'rating_job' => $rating($in['rating_job'] ?? 0),
            'rating_manager' => $rating($in['rating_manager'] ?? 0),
            'rating_pay' => $rating($in['rating_pay'] ?? 0),
            'would_return' => $wouldReturn ? 1 : 0,
            'comments' => ($in['comments'] ?? '') !== '' ? $in['comments'] : null,
        ]], ['separation_id'], ['main_reason', 'rating_job', 'rating_manager', 'rating_pay', 'would_return', 'comments']);
    }

    public function setDeductions(string $separationId, float $amount): void
    {
        Db::exec('UPDATE separations SET other_deductions = ? WHERE separation_id = ?', [max(0, $amount), $separationId]);
    }

    /**
     * Completes a separation once every clearance item is signed: final pay is computed and becomes a FIN payment
     * voucher, the employee is separated and their account deactivated. Returns the final pay total.
     *
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $separation
     */
    public function complete(array $separation, array $employee, string $userId): float
    {
        if ($separation['status'] !== 'Clearance') {
            throw new RuleViolation(__('Approve the separation and finish clearance first.'));
        }
        if ((int) Db::val("SELECT COUNT(*) FROM clearance_items WHERE separation_id = ? AND status <> 'Cleared'", [$separation['separation_id']]) > 0) {
            throw new RuleViolation(__('Every clearance item must be signed first.'));
        }
        $finalPay = $this->computeFinalPay($separation, $employee);
        $this->close($separation, $employee, $finalPay, $userId);
        if ($finalPay['total'] > 0) {
            $this->vouchers->sync(); // final pay becomes a FIN payment voucher
            $this->notifier->permission('disbursement.release', null, 'fin_vouchers',
                (string) Db::val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'separations' AND source_id = ?", [$separation['separation_id']]),
                'Final pay to release', $employee['full_name'].': '.Format::money($finalPay['total']).'. Release it in FIN → Payments.');
        }

        return $finalPay['total'];
    }

    /**
     * The separation's clearance items by area, with who signed them.
     *
     * @return array<array-key, array<string, mixed>>
     */
    public function items(string $separationId): array
    {
        return array_column(Db::all('SELECT c.*, u.username FROM clearance_items c LEFT JOIN users u ON u.user_id = c.signed_by WHERE c.separation_id = ?', [$separationId]), null, 'area');
    }

    /** @return array<string, mixed>|null */
    public function exitInterview(string $separationId): ?array
    {
        return Db::one('SELECT * FROM exit_interviews WHERE separation_id = ?', [$separationId]);
    }

    /**
     * Final pay: computed while the separation is open, as recorded once it is completed.
     *
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $separation
     * @return array<mixed>
     */
    public function finalPay(array $separation, array $employee): ?array
    {
        return $separation['status'] !== 'Completed'
            ? $this->computeFinalPay($separation, $employee)
            : json_decode((string) $separation['final_pay_breakdown'], true);
    }

    /**
     * The FIN voucher of a completed separation's final pay.
     *
     * @return array<string, mixed>|null
     */
    public function finalPayVoucher(string $separationId): ?array
    {
        return Db::one("SELECT voucher_no, status, released_at FROM fin_vouchers WHERE source_type = 'separations' AND source_id = ?", [$separationId]);
    }

    /**
     * Separations the viewer may see (all for company-wide approvers, else their clearance scope), open ones first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(User $user, bool $all): array
    {
        [$scopeSql, $scopeParams] = $all ? ['1 = 1', []] : $this->access->scopeWhere($user, 'separation.clearance.sign', 'e');

        return Db::all("SELECT s.*, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name,
                               (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id AND c.status = 'Cleared') AS cleared
                          FROM separations s JOIN employees e ON e.employee_id = s.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                         WHERE $scopeSql AND s.status <> 'Cancelled'
                         ORDER BY CASE s.status WHEN 'Pending' THEN 1 WHEN 'Clearance' THEN 2 WHEN 'Completed' THEN 3 WHEN 'Rejected' THEN 4 ELSE 0 END, s.last_day", $scopeParams);
    }

    /**
     * hr4_hr3_clearance_issues(): what HR3 must close before the HR3 clearance item can be signed.
     *
     * @param array<string, mixed> $employee
     * @return list<string>
     */
    public function hr3Issues(array $employee): array
    {
        $issues = [];
        $pendingLeave = (int) Db::val("SELECT COUNT(*) FROM leave_requests WHERE employee_id = ? AND status = 'Pending'", [$employee['employee_id']]);
        $pendingTimesheets = (int) Db::val("SELECT COUNT(*) FROM timesheet WHERE (employee_id = ? OR (employee_id IS NULL AND user_id = ?)) AND status = 'Pending'",
            [$employee['employee_id'], (string) $employee['user_id']]);
        $openClaims = (int) Db::val("SELECT COUNT(*) FROM claims WHERE employee_id = ? AND status IN ('Initiated', 'Submitted', 'Endorsed', 'Approved')", [$employee['employee_id']]);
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

    /**
     * log_employee_open_assets(): LOG1 assets still issued to the employee.
     *
     * @return list<array<string, mixed>>
     */
    public function openAssets(string $employeeId): array
    {
        return Db::all("SELECT asset_tag, name FROM assets WHERE employee_id = ? AND status <> 'Disposed' ORDER BY asset_tag", [$employeeId]);
    }

    /**
     * hr4_final_pay(): unpaid salary to the last day, convertible leave, pro-rated 13th month, minus deductions and
     * company loans still owed.
     *
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $separation
     * @return array<string, mixed>
     */
    public function computeFinalPay(array $separation, array $employee): array
    {
        $monthly = (float) $employee['salary_amount'];
        $daily = $monthly / $this->rules->setting('work_days_per_month', 22);
        $lastDay = (string) $separation['last_day'];
        $hire = $employee['hire_date'] ? (string) $employee['hire_date'] : '';
        $lastPaid = Db::val("SELECT MAX(pp.end_date) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                              WHERE ps.employee_id = ? AND pp.status = 'Released' AND pp.run_type = 'Regular'", [$employee['employee_id']]);
        $from = $lastPaid ? date('Y-m-d', (int) strtotime($lastPaid.' +1 day')) : ($hire ?: $lastDay);
        $from = max($from, $hire ?: $from);
        $unpaidDays = $from <= $lastDay ? PayrollRules::overlapDays($from, $lastDay, $from, $lastDay) : 0;
        $finalSalary = round($unpaidDays * $monthly * 12 / 365, 2);

        $year = (int) substr($lastDay, 0, 4);
        $leaveDays = (float) Db::val("SELECT COALESCE(SUM(CASE WHEN b.total_days > b.used_days THEN b.total_days - b.used_days ELSE 0 END), 0)
                                        FROM employee_leave_balance b JOIN leave_types t ON t.leave_type_id = b.leave_type_id
                                       WHERE b.employee_id = ? AND t.is_paid = 1 AND b.year = ? AND b.closed_at IS NULL
                                         AND (t.leave_name LIKE '%Vacation%' OR t.leave_name LIKE '%Service Incentive%')", [$employee['employee_id'], $year]);
        $leavePay = round($leaveDays * $daily, 2);

        $inYear = [$employee['employee_id'], $year.'-01-01', $year.'-12-31'];
        $basicThisYear = (float) Db::val("SELECT COALESCE(SUM(ps.basic_pay), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                           WHERE ps.employee_id = ? AND pp.status = 'Released' AND pp.run_type = 'Regular' AND pp.end_date BETWEEN ? AND ?", $inYear);
        // Minus any 13th-month pay already released this year (a December run before the last day).
        $thirteenthPaid = (float) Db::val("SELECT COALESCE(SUM(ps.gross_pay), 0) FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                                            WHERE ps.employee_id = ? AND pp.status = 'Released' AND pp.run_type = '13th Month' AND pp.end_date BETWEEN ? AND ?", $inYear);
        $thirteenth = round(max(0, ($basicThisYear + $finalSalary) / 12 - $thirteenthPaid), 2);
        $other = (float) $separation['other_deductions'];
        $beforeLoans = round(max(0, $finalSalary + $leavePay + $thirteenth - $other), 2);
        // Active company loans still owed come off the final pay (as far as it goes).
        $loanBalance = round(array_sum(array_column($this->loans->openCompanyBalances($employee['employee_id']), 'balance')), 2);
        $loanDeduction = round(min($loanBalance, $beforeLoans), 2);

        return [
            'unpaid_days' => $unpaidDays, 'salary_from' => $from, 'final_salary' => $finalSalary,
            'leave_days' => $leaveDays, 'leave_pay' => $leavePay,
            'basic_this_year' => $basicThisYear, 'thirteenth_month' => $thirteenth,
            'other_deductions' => $other, 'loan_balance' => $loanBalance, 'loan_deduction' => $loanDeduction,
            'total' => round($beforeLoans - $loanDeduction, 2),
        ];
    }

    /**
     * hr4_complete_separation(): the employee is Terminated, the account deactivated and future shifts removed.
     *
     * @param array<string, mixed> $finalPay
     * @param array<string, mixed> $employee
     * @param array<string, mixed> $separation
     */
    private function close(array $separation, array $employee, array $finalPay, string $userId): void
    {
        Db::tx(function () use ($separation, $employee, $finalPay, $userId): void {
            Db::exec("UPDATE separations SET status = 'Completed', final_pay_amount = ?, final_pay_breakdown = ?, completed_by = ?, completed_at = ? WHERE separation_id = ?",
                [$finalPay['total'], json_encode($finalPay), $userId, date('Y-m-d H:i:s'), $separation['separation_id']]);
            Db::exec('UPDATE employees SET status = 4, end_date = ? WHERE employee_id = ?', [$separation['last_day'], $employee['employee_id']]);
            if ($employee['user_id']) {
                Db::exec('UPDATE users SET is_active = 0 WHERE user_id = ?', [$employee['user_id']]);
            }
            Db::exec('DELETE FROM employee_schedules WHERE employee_id = ? AND work_date > ?', [$employee['employee_id'], $separation['last_day']]);
            $this->loans->settleFinalPay($separation['separation_id'], $employee['employee_id'], (float) ($finalPay['loan_deduction'] ?? 0));
            Db::exec("INSERT INTO employee_job_history (history_id, employee_id, change_type, from_department_id, from_position_id, from_salary, effective_date, remarks, changed_by)
                      VALUES (?, ?, 'Separation', ?, ?, ?, ?, ?, ?)", [
                (string) Str::uuid(), $employee['employee_id'], $employee['department_id'], $employee['position_id'], $employee['salary_amount'],
                $separation['last_day'], $separation['type'].': '.mb_substr((string) $separation['reason'], 0, 400), $userId,
            ]);
        });
        // Final pay that went entirely to loans has no FIN payment, so the settlement is booked here
        // (otherwise FIN posts it when it releases the final pay).
        $loanSettled = round((float) ($finalPay['loan_deduction'] ?? 0), 2);
        if ((float) $finalPay['total'] <= 0 && $loanSettled > 0) {
            $this->journal->post('Final pay', $separation['separation_id'], date('Y-m-d'),
                'Final pay of '.trim(($employee['first_name'] ?? '').' '.($employee['last_name'] ?? '')).' used for loans owed',
                [JournalPoster::debit('5100', $loanSettled, $employee['department_id'] ?? null, 'Final pay'), JournalPoster::credit('1120', $loanSettled, null, 'Loans settled from final pay')],
                'Posted', $userId);
        }
        $this->audit->log('hr4.separation.complete', ['separation_id' => $separation['separation_id'], 'employee_id' => $employee['employee_id'], 'final_pay' => $finalPay['total']],
            ['target_user_id' => $employee['user_id']]);
    }
}
