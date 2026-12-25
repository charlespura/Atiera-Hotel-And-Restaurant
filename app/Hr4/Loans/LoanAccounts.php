<?php

namespace App\Hr4\Loans;

use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/**
 * HR4 loan rules FIN needs when it pays payroll, loans and final pay (legacy app/Hr4/Loans/loans.php).
 * A loan type missing from hr_loan_types keeps the rules used before types were configurable.
 */
final class LoanAccounts
{
    public const TYPE_JOIN = 'LEFT JOIN hr_loan_types t ON t.name = l.loan_type';

    public const CATEGORY_SQL = "COALESCE(t.category, CASE WHEN l.loan_type IN ('Cash advance', 'Salary loan') THEN 'Company' ELSE 'Government' END)";

    /** The agency of a government loan (LOAN_AGENCY_SQL): its type's agency, else guessed from the name. */
    public const AGENCY_SQL = "COALESCE(t.agency, CASE WHEN l.loan_type LIKE 'SSS %' THEN 'SSS' WHEN l.loan_type LIKE 'Pag-IBIG %' THEN 'Pag-IBIG' ELSE 'Other' END)";

    public const ACCOUNT_SQL = "COALESCE(t.account_code, CASE WHEN l.loan_type IN ('Cash advance', 'Salary loan') THEN '1120' WHEN l.loan_type LIKE 'SSS %' THEN '2115' ELSE '2135' END)";

    /** @var array<string, array<string, mixed>|null> */
    private array $types = [];

    public function __construct(private Notifier $notifier) {}

    /** @return array<mixed>|null */
    public function typeInfo(string $type): ?array
    {
        if (! array_key_exists($type, $this->types)) {
            $this->types[$type] = Db::one('SELECT * FROM hr_loan_types WHERE name = ?', [$type]);
        }

        return $this->types[$type];
    }

    /** The account a deduction for this loan type is credited to; an unknown name never stops posting. */
    public function account(string $type): string
    {
        $info = $this->typeInfo($type);
        if ($info) {
            return (string) $info['account_code'];
        }
        if (in_array($type, ['Cash advance', 'Salary loan'], true)) {
            return '1120';
        }

        return strncmp($type, 'SSS ', 4) === 0 ? '2115' : '2135';
    }

    /**
     * loan_payroll_deductions(): this payroll's installment of each active loan of the employee, company loans
     * last, never more than the pay that is left ($available). Returns [loan_id => amount].
     *
     * @param array<string, mixed> $period
     * @return array<array-key, float>
     */
    public function payrollDeductions(string $employeeId, array $period, float $available): array
    {
        $loans = Db::all('SELECT l.* FROM employee_loans l '.self::TYPE_JOIN."
                           WHERE l.employee_id = ? AND l.status = 'Active' AND (l.start_date IS NULL OR l.start_date <= ?)
                           ORDER BY ".self::CATEGORY_SQL." = 'Company', l.created_at", [$employeeId, $period['end_date']]);
        $deductions = [];
        foreach ($loans as $loan) {
            // Every other payroll's deduction counts, released or not, so two open periods never take the same installment.
            $taken = (float) Db::val(
                'SELECT COALESCE(SUM(amount), 0) FROM employee_loan_deductions WHERE loan_id = ? AND (period_id IS NULL OR period_id <> ?)',
                [$loan['loan_id'], $period['period_id']]
            );
            $amount = round(min((float) $loan['installment'], (float) $loan['principal'] - $taken, $available), 2);
            if ($amount >= 0.01) {
                $deductions[$loan['loan_id']] = $amount;
                $available -= $amount;
            }
        }

        return $deductions;
    }

    /** Deductions of released payrolls and from final pay. */
    public function paid(string $loanId): float
    {
        return round((float) Db::val("SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d
                                        LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
                                       WHERE d.loan_id = ? AND (d.separation_id IS NOT NULL OR pp.status = 'Released')", [$loanId]), 2);
    }

    /** @param array<string, mixed> $loan */
    public function balance(array $loan): float
    {
        return round(max(0, (float) $loan['principal'] - $this->paid($loan['loan_id'])), 2);
    }

    /**
     * loan_open_company_balances(): company loans a leaving employee still owes, each with its 'balance', oldest first.
     *
     * @return list<array<string, mixed>>
     */
    public function openCompanyBalances(string $employeeId): array
    {
        $loans = [];
        foreach (Db::all('SELECT l.* FROM employee_loans l '.self::TYPE_JOIN."
                           WHERE l.employee_id = ? AND l.status = 'Active' AND ".self::CATEGORY_SQL." = 'Company' ORDER BY l.created_at", [$employeeId]) as $loan) {
            $loan['balance'] = $this->balance($loan);
            if ($loan['balance'] >= 0.01) {
                $loans[] = $loan;
            }
        }

        return $loans;
    }

    /**
     * loan_settle_final_pay(): final pay is completed, so $amount (the final pay's loan deduction) comes off the open
     * company loans, which close; government loans stop (their balance is settled with the agency) and loans not yet
     * released are cancelled.
     */
    public function settleFinalPay(string $separationId, string $employeeId, float $amount): void
    {
        $now = date('Y-m-d H:i:s');
        foreach ($this->openCompanyBalances($employeeId) as $loan) {
            $take = round(min($loan['balance'], $amount), 2);
            if ($take >= 0.01) {
                Db::exec('INSERT INTO employee_loan_deductions (deduction_id, loan_id, separation_id, amount) VALUES (?, ?, ?, ?)',
                    [(string) Str::uuid(), $loan['loan_id'], $separationId, $take]);
                $amount -= $take;
            }
            $left = round($loan['balance'] - $take, 2);
            Db::exec('UPDATE employee_loans SET status = ?, closed_at = ?, review_note = ? WHERE loan_id = ?', [
                $left < 0.01 ? 'Paid' : 'Stopped', $now,
                $left < 0.01 ? 'Settled from final pay.' : 'Final pay covered '.Format::money($take).'; '.Format::money($left).' is still owed to the company.',
                $loan['loan_id'],
            ]);
        }
        foreach (Db::all('SELECT l.loan_id FROM employee_loans l '.self::TYPE_JOIN."
                           WHERE l.employee_id = ? AND l.status = 'Active' AND ".self::CATEGORY_SQL." = 'Government'", [$employeeId]) as $loan) {
            Db::exec("UPDATE employee_loans SET status = 'Stopped', closed_at = ?, review_note = 'Employee separated: settle the remaining balance with the agency.' WHERE loan_id = ?",
                [$now, $loan['loan_id']]);
        }
        Db::exec("UPDATE employee_loans SET status = 'Cancelled', review_note = 'Employee separated before the money was released.'
                   WHERE employee_id = ? AND status IN ('Pending', 'Approved')", [$employeeId]);
    }

    /**
     * A period's loan deductions by the account they are credited to.
     *
     * @return array<string, float>
     */
    public function periodByAccount(string $periodId): array
    {
        $byAccount = [];
        foreach (Db::all('SELECT l.loan_type, SUM(d.amount) AS amount FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
                           WHERE d.period_id = ? GROUP BY l.loan_type', [$periodId]) as $row) {
            $account = $this->account($row['loan_type']);
            $byAccount[$account] = round(($byAccount[$account] ?? 0) + (float) $row['amount'], 2);
        }

        return $byAccount;
    }

    /**
     * Company loan balances taken from final pay, by their receivable account.
     *
     * @return array<array-key, float>
     */
    public function finalPayByAccount(string $separationId): array
    {
        $byAccount = [];
        foreach (Db::all('SELECT '.self::ACCOUNT_SQL.' AS account_code, SUM(d.amount) AS amount FROM employee_loan_deductions d
                            JOIN employee_loans l ON l.loan_id = d.loan_id '.self::TYPE_JOIN.'
                           WHERE d.separation_id = ? GROUP BY '.self::ACCOUNT_SQL, [$separationId]) as $row) {
            $byAccount[$row['account_code']] = round((float) $row['amount'], 2);
        }

        return $byAccount;
    }

    /** After a payroll is released: close the loans it paid off and tell the employees. */
    public function closePaidAfterRelease(string $periodId): void
    {
        foreach (Db::all("SELECT DISTINCT l.*, e.user_id FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
                            JOIN employees e ON e.employee_id = l.employee_id WHERE d.period_id = ? AND l.status = 'Active'", [$periodId]) as $loan) {
            if ($this->balance($loan) < 0.01) {
                Db::exec("UPDATE employee_loans SET status = 'Paid', closed_at = ? WHERE loan_id = ? AND status = 'Active'", [date('Y-m-d H:i:s'), $loan['loan_id']]);
                if ($loan['user_id']) {
                    $this->notifier->user('employee', $loan['user_id'], null, 'employee_loans', $loan['loan_id'], 'Loan fully paid',
                        $loan['loan_type'].' '.$loan['loan_no'].' ('.Format::money($loan['principal']).') is fully paid. Nothing more is deducted.');
                }
            }
        }
    }
}
