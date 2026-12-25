<?php

namespace App\Hr4\Loans;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\HrVoucherSync;
use App\Models\User;
use App\Support\Access;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * HR4 Loans and cash advances (legacy app/Hr4/Loans/LoanService.php and the request rules of loans.php).
 *   Employee (loan.request)         asks for a company loan and can cancel it while it is pending
 *   HR head (loan.approve)          approves or rejects company loan requests; an approved loan
 *                                   becomes a FIN payment voucher (Finance pays it out)
 *   Payroll officer (loan.manage)   enters government loans from the agency billing, sees every loan,
 *                                   stops deductions with a note
 * Nobody approves their own loan.
 */
final class LoanService
{
    public const SHOW = ['open', 'closed', 'all'];

    /** What a loan has paid so far: released payroll deductions and final pay. */
    private const PAID_SQL = "(SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
              WHERE d.loan_id = l.loan_id AND (d.separation_id IS NOT NULL OR pp.status = 'Released'))";

    public function __construct(
        private AuditTrail $audit,
        private Notifier $notifier,
        private BudgetGuard $numbers,
        private LoanAccounts $accounts,
        private HrVoucherSync $vouchers,
        private Access $access,
    ) {}

    /**
     * Active loan types offered in HR4 and Self-Service ($category: Company or Government), by name.
     *
     * @return list<array<string, mixed>>
     */
    public function types(?string $category = null): array
    {
        $where = ['is_active = 1'];
        $params = [];
        if (in_array($category, ['Company', 'Government'], true)) {
            $where[] = 'category = ?';
            $params[] = $category;
        }

        return Db::all('SELECT * FROM hr_loan_types WHERE '.implode(' AND ', $where).' ORDER BY name', $params);
    }

    public function isCompany(string $type): bool
    {
        $info = $this->accounts->typeInfo($type);

        return $info ? $info['category'] === 'Company' : in_array($type, ['Cash advance', 'Salary loan'], true);
    }

    /** A payroll setting as legacy hr_setting() reads it (payroll_settings only). */
    private function setting(string $key, float $default): float
    {
        $value = Db::val('SELECT value FROM payroll_settings WHERE setting_key = ?', [$key]);

        return $value === null ? $default : (float) $value;
    }

    /**
     * Company loan limits for one employee: most they may borrow and over how many payrolls.
     *
     * @param array<string, mixed> $employee
     * @return array<string, float|int>
     */
    public function limits(array $employee): array
    {
        return [
            'max_amount' => round((float) ($employee['salary_amount'] ?? 0) * $this->setting('loan_max_salary_months', 1), 2),
            'max_installments' => max(1, (int) $this->setting('loan_max_installments', 12)),
        ];
    }

    /** Installment so that $installments payrolls repay $amount (rounded up to the centavo; the last one is smaller). */
    public static function installment(float $amount, int $installments): float
    {
        return $installments > 0 ? ceil(round($amount * 100 / $installments, 6)) / 100 : $amount;
    }

    /**
     * The installment schedule still ahead: [[payroll number, amount, balance after]].
     *
     * @param array<string, mixed> $loan
     * @return list<array{int, float, float}>
     */
    public static function schedule(array $loan, float $balance): array
    {
        $rows = [];
        $installment = (float) $loan['installment'];
        for ($i = 1; $balance >= 0.01 && $i <= 60; $i++) {
            $amount = round(min($installment, $balance), 2);
            $balance = round($balance - $amount, 2);
            $rows[] = [$i, $amount, $balance];
        }

        return $rows;
    }

    /**
     * Why a company loan request cannot be accepted, or null when it can.
     *
     * @param array<string, mixed>|null $employee
     */
    public function requestError(?array $employee, string $type, float $amount, int $installments): ?string
    {
        if (! $employee) {
            return 'Your account is not linked to an employee record. Please contact HR.';
        }
        $typeInfo = $this->accounts->typeInfo($type);
        if (! $typeInfo || ! (int) $typeInfo['is_active'] || $typeInfo['category'] !== 'Company') {
            return 'Choose an active company loan type. Government loans are entered by Payroll from the agency billing.';
        }
        $limits = $this->limits($employee);
        if ($limits['max_amount'] <= 0) {
            return 'Your salary is not set yet, so a loan cannot be worked out. Please contact HR.';
        }
        if ($amount < 500) {
            return 'The smallest amount is '.Format::money(500).'.';
        }
        if ($amount > $limits['max_amount']) {
            return 'You can borrow up to '.Format::money($limits['max_amount']).' ('.rtrim(rtrim(number_format($this->setting('loan_max_salary_months', 1), 2), '0'), '.').' month(s) of salary).';
        }
        if ($installments < 1 || $installments > $limits['max_installments']) {
            return 'Choose between 1 and '.$limits['max_installments'].' payrolls to pay it back.';
        }
        if (Db::val('SELECT 1 FROM employee_loans l '.LoanAccounts::TYPE_JOIN.'
                 WHERE l.employee_id = ? AND '.LoanAccounts::CATEGORY_SQL." = 'Company' AND l.status IN ('Pending', 'Approved', 'Active')", [$employee['employee_id']])) {
            return 'You already have a company loan that is waiting or not yet paid. Pay it off first.';
        }

        return null;
    }

    /**
     * The employee asks for a company loan; HR is told. Returns the success message; throws when the request is refused.
     *
     * @param array<string, mixed>|null $employee
     * @param array<string, string|null> $me
     */
    public function request(?array $employee, array $me, string $type, float $amount, int $installments, string $reason): string
    {
        $reason = mb_substr($reason, 0, 500);
        $error = $this->requestError($employee, $type, $amount, $installments) ?? ($reason === '' ? 'Tell HR briefly what the money is for.' : null);
        if ($error) {
            throw new RuleViolation($error);
        }
        $id = (string) Str::uuid();
        $number = $this->numbers->nextNumber('LN');
        $installment = self::installment($amount, $installments);
        Db::exec(
            'INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reason, status, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $number, $employee['employee_id'], $type, $amount, $installment, $installments, $reason, 'Pending', $me['user_id']]
        );
        $this->audit->log('hr4.loan.request', ['loan_id' => $id, 'loan_no' => $number, 'type' => $type, 'amount' => $amount, 'installments' => $installments]);
        $this->notifier->permission(
            'loan.approve',
            $employee['department_id'],
            'employee_loans',
            $id,
            'Loan request',
            $employee['full_name'].' asks for a '.strtolower($type).' of '.Format::money($amount).' over '.$installments.' payroll(s).'
        );

        return $type.' request '.$number.' sent to HR. When it is approved, Finance pays it out and each payroll deducts '.Format::money($installment).'.';
    }

    /** The employee cancels their own pending request; false when it is not theirs or not pending. */
    public function cancelOwn(string $loanId, string $employeeId): bool
    {
        return (bool) Db::exec(
            "UPDATE employee_loans SET status = 'Cancelled', closed_at = NOW() WHERE loan_id = ? AND employee_id = ? AND status = 'Pending'",
            [$loanId, $employeeId]
        );
    }

    /**
     * The employee's loans, open ones first, each with what is paid and the balance; and the total still owed on active loans.
     *
     * @return array{list<array<string, mixed>>, float}
     */
    public function mine(string $employeeId): array
    {
        $loans = Db::all('SELECT l.*, '.self::PAID_SQL." AS paid
                           FROM employee_loans l WHERE l.employee_id = ?
                          ORDER BY CASE l.status WHEN 'Active' THEN 3 WHEN 'Approved' THEN 2 WHEN 'Pending' THEN 1 ELSE 0 END DESC, l.created_at DESC", [$employeeId]);
        $owed = 0.0;
        foreach ($loans as &$loan) {
            $loan['balance'] = round(max(0, (float) $loan['principal'] - (float) $loan['paid']), 2);
            if ($loan['status'] === 'Active') {
                $owed += $loan['balance'];
            }
        }
        unset($loan);

        return [$loans, $owed];
    }

    /**
     * A loan with its employee's department, user and name.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $loanId): ?array
    {
        return Db::one("SELECT l.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                         FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id WHERE l.loan_id = ?", [$loanId]);
    }

    /**
     * Approves or rejects a pending request ($action: approve or reject; a rejection needs a note). The caller has
     * checked loan.approve for this loan. An approved loan becomes a FIN payment voucher. Returns the message.
     *
     * @param array<string, mixed> $loan
     * @param array<string, string|null> $me
     */
    public function decide(array $loan, string $action, string $note, array $me): string
    {
        if ($loan['employee_id'] === $me['employee_id']) {
            throw new RuleViolation(__('You cannot approve your own loan.'));
        }
        if ($action === 'reject' && $note === '') {
            throw new RuleViolation(__('Add a short note so the employee knows why it was rejected.'));
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        Db::exec('UPDATE employee_loans SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, closed_at = '.($status === 'Rejected' ? 'NOW()' : 'NULL')."
                  WHERE loan_id = ? AND status = 'Pending'", [$status, $me['user_id'], $note ?: null, $loan['loan_id']]);
        $this->audit->log('hr4.loan.'.$action, ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no'], 'amount' => (float) $loan['principal']], ['target_user_id' => $loan['user_id']]);
        if ($loan['user_id']) {
            $this->notifier->user(
                'employee',
                $loan['user_id'],
                null,
                'employee_loans',
                $loan['loan_id'],
                $loan['loan_type'].' '.strtolower($status),
                $loan['loan_no'].' ('.Format::money($loan['principal']).') was '.strtolower($status).($action === 'approve' ? '. Finance will pay it out.' : ": $note")
            );
        }
        if ($action === 'approve') {
            $this->vouchers->sync(); // the FIN payment voucher
            $voucherId = (string) Db::val("SELECT voucher_id FROM fin_vouchers WHERE source_type = 'employee_loans' AND source_id = ?", [$loan['loan_id']]);
            $this->notifier->permission(
                'disbursement.release',
                null,
                'fin_vouchers',
                $voucherId,
                'Loan approved: ready to pay out',
                $loan['loan_type'].' '.$loan['loan_no'].' of '.Format::money($loan['principal']).' to '.$loan['name'].'. Release it in FIN → Payments.'
            );
        }

        return $loan['name']."'s ".strtolower($loan['loan_type']).' '.strtolower($status).'.'.($action === 'approve' ? ' It now waits in FIN → Payments.' : '');
    }

    /**
     * Cancels an approved loan that Finance has not paid out; its FIN voucher is voided.
     *
     * @param array<string, mixed> $loan
     */
    public function cancel(array $loan, string $note): void
    {
        Db::exec(
            "UPDATE employee_loans SET status = 'Cancelled', closed_at = NOW(), review_note = ? WHERE loan_id = ? AND status = 'Approved' AND released_at IS NULL",
            [$note ?: 'Cancelled by HR before it was paid out.', $loan['loan_id']]
        );
        $this->vouchers->sync(); // voids the waiting voucher
        $this->audit->log('hr4.loan.cancel', ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no']], ['target_user_id' => $loan['user_id']]);
    }

    /**
     * Stops the deductions of an active loan; the employee is told why.
     *
     * @param array<string, mixed> $loan
     */
    public function stop(array $loan, string $note): void
    {
        Db::exec("UPDATE employee_loans SET status = 'Stopped', closed_at = NOW(), review_note = ? WHERE loan_id = ? AND status = 'Active'", [$note, $loan['loan_id']]);
        $this->audit->log('hr4.loan.stop', ['loan_id' => $loan['loan_id'], 'loan_no' => $loan['loan_no'], 'balance' => $this->accounts->balance($loan), 'note' => $note], ['target_user_id' => $loan['user_id']]);
        if ($loan['user_id']) {
            $this->notifier->user('employee', $loan['user_id'], null, 'employee_loans', $loan['loan_id'], 'Loan deductions stopped', $loan['loan_no'].': '.$note);
        }
    }

    /**
     * Payroll enters a government loan from the agency billing ($in: employee_id, loan_type, monthly, months,
     * start, reference); it is active at once and the employee is told. Returns the message; throws when refused.
     *
     * @param list<mixed> $governmentLoanTypes
     * @param array<string, mixed> $in
     * @param array<string, string|null> $me
     */
    public function addGovernment(User $user, array $in, array $governmentLoanTypes, array $me): string
    {
        $employee = Lookups::employee($in['employee_id']);
        $type = $in['loan_type'];
        $monthly = round($in['monthly'], 2);
        $months = (int) $in['months'];
        $start = $in['start'];
        $reference = mb_substr($in['reference'], 0, 40);
        $error = null;
        if (! $employee || ! $this->access->can($user, 'loan.manage', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])) {
            $error = 'Choose an employee.';
        } elseif (! in_array($type, $governmentLoanTypes, true)) {
            $error = 'Choose an active government loan type.';
        } elseif ($monthly <= 0 || $months < 1 || $months > 60) {
            $error = 'Enter the monthly amortization and the months still to pay (1 to 60) from the agency billing.';
        } elseif ($reference === '') {
            $error = 'Enter the agency loan number so the remittance report can list it.';
        } elseif (! $start) {
            $error = 'Choose the date of the first payroll that deducts it.';
        } elseif (Db::val("SELECT 1 FROM employee_loans WHERE employee_id = ? AND reference_no = ? AND status IN ('Active', 'Pending', 'Approved')", [$employee['employee_id'], $reference])) {
            $error = 'This loan number is already active for this employee.';
        }
        if ($error) {
            throw new RuleViolation($error);
        }
        $id = (string) Str::uuid();
        $number = $this->numbers->nextNumber('LN');
        Db::exec(
            'INSERT INTO employee_loans (loan_id, loan_no, employee_id, loan_type, principal, installment, installments, reference_no, start_date, status, requested_by, reviewed_by, reviewed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
            [$id, $number, $employee['employee_id'], $type, round($monthly * $months, 2), round($monthly / 2, 2), $months * 2, $reference, $start, 'Active', $me['user_id'], $me['user_id']]
        );
        $this->audit->log('hr4.loan.add_government', ['loan_id' => $id, 'loan_no' => $number, 'type' => $type, 'monthly' => $monthly, 'months' => $months], ['target_user_id' => $employee['user_id']]);
        if ($employee['user_id']) {
            $this->notifier->user(
                'employee',
                $employee['user_id'],
                null,
                'employee_loans',
                $id,
                $type.' added to payroll',
                'Payroll deducts '.Format::money($monthly / 2).' each payday ('.Format::money($monthly).' a month) for loan '.$reference.' from '.Format::date($start).'.'
            );
        }

        return $type.' '.$reference.' added for '.$employee['full_name'].': '.Format::money($monthly / 2).' per payroll.';
    }

    /**
     * Loans matching $condition inside a scope filter, with what is paid and the employee.
     *
     * @param array<int, string> $params
     * @return list<array<string, mixed>>
     */
    private function select(string $condition, string $where, array $params, string $order): array
    {
        return Db::all(
            'SELECT l.*, '.self::PAID_SQL." AS paid, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, e.salary_amount, e.user_id, d.name AS department_name
               FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE $condition AND $where ORDER BY $order",
            $params
        );
    }

    /**
     * Pending requests and approved loans not yet paid out, in the user's loan.approve scope: [queue, approved].
     *
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    public function approvalQueues(User $user): array
    {
        [$where, $params] = $this->access->scopeWhere($user, 'loan.approve', 'e');

        return [
            $this->select("l.status = 'Pending'", $where, $params, 'l.created_at'),
            $this->select("l.status = 'Approved' AND l.released_at IS NULL", $where, $params, 'l.reviewed_at'),
        ];
    }

    /**
     * Every loan in the user's scope of $permission: open (active), closed or all.
     *
     * @return list<array<string, mixed>>
     */
    public function list(User $user, string $permission, string $show): array
    {
        [$where, $params] = $this->access->scopeWhere($user, $permission, 'e');
        $statusSql = ['open' => "l.status IN ('Active')", 'closed' => "l.status IN ('Paid', 'Stopped', 'Rejected', 'Cancelled')", 'all' => '1 = 1'][$show];

        return $this->select($statusSql, $where, $params, "l.status = 'Active' DESC, l.created_at DESC");
    }

    /**
     * What active loans still owe, company-wide: ['company' => ..., 'government' => ...].
     *
     * @return array<string, float>
     */
    public function outstanding(): array
    {
        $outstanding = ['company' => 0.0, 'government' => 0.0];
        foreach (Db::all('SELECT l.loan_type, l.principal, '.self::PAID_SQL." AS paid FROM employee_loans l WHERE l.status = 'Active'") as $row) {
            $outstanding[$this->isCompany($row['loan_type']) ? 'company' : 'government'] += max(0, (float) $row['principal'] - (float) $row['paid']);
        }

        return $outstanding;
    }
}
