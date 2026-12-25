<?php

namespace App\Hr4\Payroll;

use App\Fin\Financials\HrVoucherSync;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * HR4 Payroll → Periods (legacy app/Hr4/Payroll/PayrollPeriodService.php): payroll runs and their steps
 * Open → Computed → Approved. Releasing is a payment, so it happens in FIN → Payments, which posts the payroll
 * journal entry and releases the payslips. Payslips are computed by PayrollCompute.
 *
 * Every rule that refuses an action throws RuntimeException with the message the person sees. Permission checks
 * (who may press which button) stay in the controller.
 */
class PayrollPeriodService
{
    public const REGULAR = 'Regular';

    public const THIRTEENTH_MONTH = '13th Month';

    public function __construct(
        private PayrollCompute $compute,
        private HrVoucherSync $vouchers,
        private Notifier $notifier,
        private AuditTrail $audit,
    ) {}

    /** @return array<string, mixed>|null */
    public function find(string $periodId): ?array
    {
        return Db::one('SELECT * FROM payroll_periods WHERE period_id = ?', [$periodId]);
    }

    /**
     * Every period, newest first, with its number of payslips ('slips') and total net pay ('net').
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return Db::all('SELECT pp.*, (SELECT COUNT(*) FROM payslips ps WHERE ps.period_id = pp.period_id) AS slips,
                               (SELECT COALESCE(SUM(net_pay), 0) FROM payslips ps WHERE ps.period_id = pp.period_id) AS net
                          FROM payroll_periods pp ORDER BY pp.start_date DESC');
    }

    /**
     * Create a regular period ($start to $end) or the 13th-month run of $year (all of that year). Dates are
     * Y-m-d strings, or null when the form value was not a valid date. Returns the new period's ID.
     */
    public function create(bool $thirteenth, int $year, ?string $start, ?string $end, ?string $payDate, string $name): string
    {
        if ($thirteenth) {
            $start = sprintf('%04d-01-01', $year);
            $end = sprintf('%04d-12-31', $year);
        }
        if ($thirteenth && ($year < 2000 || $year > (int) date('Y') + 1)) {
            throw new RuntimeException('Choose the year of the 13th-month pay.');
        }
        if (! $start || ! $end || ! $payDate || $end < $start) {
            throw new RuntimeException('Enter a valid start, end and pay date.');
        }
        if ($thirteenth && Db::val("SELECT 1 FROM payroll_periods WHERE run_type = '13th Month' AND YEAR(end_date) = ?", [$year])) {
            throw new RuntimeException("There is already a 13th-month run for $year.");
        }
        if (! $thirteenth && Db::val("SELECT 1 FROM payroll_periods WHERE run_type = 'Regular' AND start_date <= ? AND end_date >= ?", [$end, $start])) {
            throw new RuntimeException('This period overlaps an existing payroll period.');
        }
        $id = (string) Str::uuid();
        Db::exec(
            'INSERT INTO payroll_periods (period_id, name, run_type, start_date, end_date, pay_date) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $name ?: ($thirteenth ? "13th-month pay $year" : date('M j', (int) strtotime($start)).'–'.date('j, Y', (int) strtotime($end))),
                $thirteenth ? self::THIRTEENTH_MONTH : self::REGULAR, $start, $end, $payDate]
        );

        return $id;
    }

    /**
     * Compute (or recompute) every payslip of the period from HR3. Returns PayrollCompute::compute()'s totals.
     *
     * @param array<string, mixed> $period
     * @return array<mixed>
     */
    public function compute(array $period, ?string $userId): array
    {
        $totals = $this->compute->compute($period['period_id'], $userId);
        $this->audit->log('hr4.payroll.compute', ['period_id' => $period['period_id']] + $totals);

        return $totals;
    }

    /**
     * Names of the employees paid in this period who have no HR3 schedule, attendance or leave in it.
     *
     * @return list<mixed>
     */
    public function unscheduled(string $periodId): array
    {
        return $this->compute->unscheduled($periodId);
    }

    /**
     * Approve a computed payroll and create its FIN payment voucher. Refused while HR3 has not closed the
     * cut-off ($cutoffClosed, $cutoffText from CutoffService::payrollStatus()), when the approver computed it
     * themselves, and when employees without HR3 records were not confirmed as checked.
     *
     * @param array<string, mixed> $period
     */
    public function approve(array $period, string $approverId, bool $confirmedUnscheduled, bool $cutoffClosed, string $cutoffText): void
    {
        if ($period['status'] !== 'Computed') {
            throw new RuntimeException('Only a Computed payroll can be approved.');
        }
        if ($period['run_type'] === self::REGULAR && ! $cutoffClosed) {
            throw new RuntimeException('Payroll cannot be approved until HR3 closes the cut-off. '.$cutoffText);
        }
        if ((string) ($period['computed_by'] ?? '') === $approverId) {
            throw new RuntimeException('You computed this payroll, so another person must approve it.');
        }
        $unscheduled = $this->unscheduled($period['period_id']);
        if ($unscheduled && ! $confirmedUnscheduled) {
            throw new RuntimeException(count($unscheduled).' employee(s) have no HR3 schedule, attendance or leave in this period ('.implode(', ', array_slice($unscheduled, 0, 5))
                .(count($unscheduled) > 5 ? ', …' : '').'). Check them, or tick "I checked the employees without HR3 records" to approve anyway.');
        }
        Db::exec("UPDATE payroll_periods SET status = 'Approved', approved_by = ?, approved_at = NOW() WHERE period_id = ?", [$approverId, $period['period_id']]);
        $this->vouchers->sync(); // creates the FIN payment voucher for this payroll
        $voucherId = (string) Db::val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'payroll_periods' AND source_id = ?", [$period['period_id']]);
        $this->notifier->permission('disbursement.release', null, 'fin_vouchers', $voucherId, 'Payroll approved: ready to release', $period['name'].' was approved. Release it in FIN → Payments.');
        $this->audit->log('hr4.payroll.approve', ['period_id' => $period['period_id']]);
    }

    /**
     * Send an approved payroll back to Computed for corrections; its waiting FIN voucher is cancelled.
     *
     * @param array<string, mixed> $period
     */
    public function reopen(array $period): void
    {
        if ($period['status'] !== 'Approved') {
            throw new RuntimeException('Only an Approved payroll can be sent back.');
        }
        Db::exec("UPDATE payroll_periods SET status = 'Computed', approved_by = NULL, approved_at = NULL WHERE period_id = ?", [$period['period_id']]);
        $this->vouchers->sync(); // voids the waiting FIN voucher
    }

    /**
     * The period's payslips with employee name, code and department, by department and name.
     *
     * @return list<array<string, mixed>>
     */
    public function payslips(string $periodId): array
    {
        return Db::all("SELECT ps.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, d.name AS department_name
                          FROM payslips ps JOIN employees e ON e.employee_id = ps.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                         WHERE ps.period_id = ? ORDER BY d.name, name", [$periodId]);
    }

    /**
     * Totals of a list of payslips: employees, gross, statutory (employee share + tax), employer_share and net.
     *
     * @param list<array<string, mixed>> $payslips
     * @return array<string, float|int>
     */
    public function totals(array $payslips): array
    {
        $sum = static fn (string $key): float => array_sum(array_map('floatval', array_column($payslips, $key)));

        return [
            'employees' => count($payslips),
            'gross' => $sum('gross_pay'),
            'statutory' => $sum('sss') + $sum('philhealth') + $sum('pagibig') + $sum('withholding_tax'),
            'employer_share' => $sum('sss_er') + $sum('sss_ec') + $sum('philhealth_er') + $sum('pagibig_er'),
            'net' => $sum('net_pay'),
        ];
    }

    /**
     * Usernames of who computed, approved and released the period, by user ID.
     *
     * @param array<string, mixed> $period
     * @return array<mixed>
     */
    public function stepUsernames(array $period): array
    {
        $people = Db::all(
            'SELECT user_id, username FROM users WHERE user_id IN (?, ?, ?)',
            [(string) $period['computed_by'], (string) $period['approved_by'], (string) $period['released_by']]
        );

        return array_column($people, 'username', 'user_id');
    }

    /**
     * HR3 timesheets in the period that are still Pending (they are not paid).
     *
     * @param array<string, mixed> $period
     */
    public function pendingTimesheets(array $period): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM timesheet WHERE status = 'Pending' AND period_start BETWEEN ? AND ?", [$period['start_date'], $period['end_date']]);
    }

    /**
     * The service charge shared by this payroll (service_charge_pools), or null.
     *
     * @return array<string, mixed>|null
     */
    public function serviceChargePool(string $periodId): ?array
    {
        return Db::one('SELECT * FROM service_charge_pools WHERE period_id = ?', [$periodId]);
    }

    /**
     * The FIN payment voucher of this payroll (voucher_id, voucher_no), or null.
     *
     * @return array<string, mixed>|null
     */
    public function voucher(string $periodId): ?array
    {
        return Db::one("SELECT voucher_id, voucher_no FROM fin_vouchers WHERE source_type = 'payroll_periods' AND source_id = ?", [$periodId]);
    }

    /**
     * Dates for the "New period" form: the current half-month and a pay date 5 days after it.
     *
     * @return array<string, string>
     */
    public function suggestedDates(): array
    {
        $day = (int) date('j');
        $start = $day <= 15 ? date('Y-m-01') : date('Y-m-16');
        $end = $day <= 15 ? date('Y-m-15') : date('Y-m-t');

        return ['start' => $start, 'end' => $end, 'pay' => date('Y-m-d', (int) strtotime($end.' +5 days'))];
    }
}
