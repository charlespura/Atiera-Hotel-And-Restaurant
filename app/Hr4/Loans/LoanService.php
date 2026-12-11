<?php

namespace App\Hr4\Loans;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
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
    /** What a loan has paid so far: released payroll deductions and final pay. */
    private const PAID_SQL = "(SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
              WHERE d.loan_id = l.loan_id AND (d.separation_id IS NOT NULL OR pp.status = 'Released'))";

    public function __construct(
        private AuditTrail $audit,
        private Notifier $notifier,
        private BudgetGuard $numbers,
        private LoanAccounts $accounts,
    ) {}

    /** Active loan types offered in HR4 and Self-Service ($category: Company or Government), by name. */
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

    /** Company loan limits for one employee: most they may borrow and over how many payrolls. */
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

    /** The installment schedule still ahead: [[payroll number, amount, balance after]]. */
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

    /** Why a company loan request cannot be accepted, or null when it can. */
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

    /** The employee asks for a company loan; HR is told. Returns the success message; throws when the request is refused. */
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

    /** The employee's loans, open ones first, each with what is paid and the balance; and the total still owed on active loans. */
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
}
