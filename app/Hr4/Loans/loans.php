<?php

/**
 * HR4 Loans and cash advances: the rules shared by the loan pages (public/hr4/loans/), payroll
 * (hr4_compute_period), FIN (payment of a company loan, payroll journal) and final pay.
 *
 *   Company loan    Pending → Approved (HR) → FIN releases the money → Active → Paid
 *                   (Rejected, Cancelled before release; Stopped by HR with a note)
 *   Government loan entered Active by Payroll from the agency billing → Paid or Stopped
 *
 * A payroll deducts one installment per Active loan, government loans first, never more than the pay left
 * after the other deductions (what does not fit waits for the next payroll). A deduction counts as paid when
 * its payroll is released in FIN, or when it was taken from final pay.
 */
require_once dirname(__DIR__, 2) . '/Support/system/hr.php';

/** Loan types offered in HR4 and Self-Service. Inactive types remain available to historical loan rows. */
function loan_types(?string $category = null, bool $activeOnly = true): array
{
    $where = [];
    $params = [];
    if ($category !== null && in_array($category, ['Company', 'Government'], true)) {
        $where[] = 'category = ?';
        $params[] = $category;
    }
    if ($activeOnly) {
        $where[] = 'is_active = 1';
    }
    return hr_all('SELECT * FROM hr_loan_types' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY name', $params);
}

/*
 * SQL for a loan row `l` with `LEFT JOIN hr_loan_types t ON t.name = l.loan_type`. A loan whose type name is not in
 * hr_loan_types (an old row, or the 20261226 migration not run yet) keeps the rules used before types were configurable,
 * so it is never skipped by payroll, final pay, accounting or the remittance reports.
 */
const LOAN_TYPE_JOIN = 'LEFT JOIN hr_loan_types t ON t.name = l.loan_type';
const LOAN_CATEGORY_SQL = "COALESCE(t.category, CASE WHEN l.loan_type IN ('Cash advance', 'Salary loan') THEN 'Company' ELSE 'Government' END)";
const LOAN_AGENCY_SQL = "COALESCE(t.agency, CASE WHEN l.loan_type LIKE 'SSS %' THEN 'SSS' WHEN l.loan_type LIKE 'Pag-IBIG %' THEN 'Pag-IBIG' ELSE 'Other' END)";
const LOAN_ACCOUNT_SQL = "COALESCE(t.account_code, CASE WHEN l.loan_type IN ('Cash advance', 'Salary loan') THEN '1120' WHEN l.loan_type LIKE 'SSS %' THEN '2115' ELSE '2135' END)";

/** Metadata is keyed by the stored loan name because existing loan rows retain their label for history. */
function loan_type_info(string $type): ?array
{
    static $cache = [];
    if (!array_key_exists($type, $cache)) {
        $cache[$type] = hr_one('SELECT * FROM hr_loan_types WHERE name = ?', [$type]);
    }
    return $cache[$type];
}

/** The rule for a loan type that is not in hr_loan_types, same as LOAN_CATEGORY_SQL. No database. */
function loan_default_is_company(string $type): bool
{
    return in_array($type, ['Cash advance', 'Salary loan'], true);
}

/** The account for a loan type that is not in hr_loan_types, same as LOAN_ACCOUNT_SQL. No database. */
function loan_default_account(string $type): string
{
    if (loan_default_is_company($type)) {
        return '1120';
    }
    return strncmp($type, 'SSS ', 4) === 0 ? '2115' : '2135';
}

function loan_is_company(string $type): bool
{
    $info = loan_type_info($type);
    return $info ? $info['category'] === 'Company' : loan_default_is_company($type);
}

/** The account a payroll deduction for this loan type is credited to; an unknown name never stops posting. */
function loan_account(string $type): string
{
    $info = loan_type_info($type);
    return $info ? (string) $info['account_code'] : loan_default_account($type);
}

/** What has really been paid on a loan: deductions of released payrolls and from final pay. */
function loan_paid(string $loanId): float
{
    return round((float) hr_val("SELECT COALESCE(SUM(d.amount), 0) FROM employee_loan_deductions d
                                   LEFT JOIN payroll_periods pp ON pp.period_id = d.period_id
                                  WHERE d.loan_id = ? AND (d.separation_id IS NOT NULL OR pp.status = 'Released')", [$loanId]), 2);
}

function loan_balance(array $loan): float
{
    return round(max(0, (float) $loan['principal'] - loan_paid($loan['loan_id'])), 2);
}

/** Company loan limits for one employee: most they may borrow and over how many payrolls. */
function loan_limits(array $employee): array
{
    return [
        'max_amount' => round((float) ($employee['salary_amount'] ?? 0) * hr_setting('loan_max_salary_months', 1), 2),
        'max_installments' => max(1, (int) hr_setting('loan_max_installments', 12)),
    ];
}

/** Installment so that $installments payrolls repay $amount (rounded up to the centavo; the last one is smaller). */
function loan_installment(float $amount, int $installments): float
{
    return $installments > 0 ? ceil(round($amount * 100 / $installments, 6)) / 100 : $amount;
}

/** Why a company loan request cannot be accepted, or null when it can. */
function loan_request_error(?array $employee, string $type, float $amount, int $installments): ?string
{
    if (!$employee) {
        return 'Your account is not linked to an employee record. Please contact HR.';
    }
    $typeInfo = loan_type_info($type);
    if (!$typeInfo || !(int) $typeInfo['is_active'] || $typeInfo['category'] !== 'Company') {
        return 'Choose an active company loan type. Government loans are entered by Payroll from the agency billing.';
    }
    $limits = loan_limits($employee);
    if ($limits['max_amount'] <= 0) {
        return 'Your salary is not set yet, so a loan cannot be worked out. Please contact HR.';
    }
    if ($amount < 500) {
        return 'The smallest amount is ' . hr_money(500) . '.';
    }
    if ($amount > $limits['max_amount']) {
        return 'You can borrow up to ' . hr_money($limits['max_amount']) . ' (' . rtrim(rtrim(number_format(hr_setting('loan_max_salary_months', 1), 2), '0'), '.') . ' month(s) of salary).';
    }
    if ($installments < 1 || $installments > $limits['max_installments']) {
        return 'Choose between 1 and ' . $limits['max_installments'] . ' payrolls to pay it back.';
    }
    if (hr_val("SELECT 1 FROM employee_loans l " . LOAN_TYPE_JOIN . "
                 WHERE l.employee_id = ? AND " . LOAN_CATEGORY_SQL . " = 'Company' AND l.status IN ('Pending', 'Approved', 'Active')", [$employee['employee_id']])) {
        return 'You already have a company loan that is waiting or not yet paid. Pay it off first.';
    }
    return null;
}

/**
 * Loan installments for one payslip of $period: [loan_id => amount], government loans first, the total
 * never more than $available (the pay left after the other deductions).
 */
function loan_payroll_deductions(string $employeeId, array $period, float $available): array
{
    $loans = hr_all("SELECT l.* FROM employee_loans l " . LOAN_TYPE_JOIN . "
                      WHERE l.employee_id = ? AND l.status = 'Active' AND (l.start_date IS NULL OR l.start_date <= ?)
                      ORDER BY " . LOAN_CATEGORY_SQL . " = 'Company', l.created_at", [$employeeId, $period['end_date']]);
    $deductions = [];
    foreach ($loans as $loan) {
        // Every other payroll's deduction counts, released or not, so two open periods never take the same installment.
        $taken = (float) hr_val(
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

/** Loan lines of one payslip, for the payslip and the FIN journal. */
function loan_payslip_lines(string $payslipId): array
{
    return hr_all('SELECT d.amount, l.loan_id, l.loan_no, l.loan_type, l.reference_no, l.principal FROM employee_loan_deductions d
                     JOIN employee_loans l ON l.loan_id = d.loan_id WHERE d.payslip_id = ? ORDER BY l.loan_no', [$payslipId]);
}

/** Payroll journal: loan deductions of a period by the account they are credited to. */
function loan_period_by_account(string $periodId): array
{
    $byAccount = [];
    foreach (hr_all('SELECT l.loan_type, SUM(d.amount) AS amount FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
                      WHERE d.period_id = ? GROUP BY l.loan_type', [$periodId]) as $row) {
        $account = loan_account($row['loan_type']);
        $byAccount[$account] = round(($byAccount[$account] ?? 0) + (float) $row['amount'], 2);
    }
    return $byAccount;
}

/** Company loan balances taken from final pay, grouped by their configured receivable account. */
function loan_final_pay_by_account(string $separationId): array
{
    $byAccount = [];
    foreach (hr_all('SELECT ' . LOAN_ACCOUNT_SQL . ' AS account_code, SUM(d.amount) AS amount FROM employee_loan_deductions d
                       JOIN employee_loans l ON l.loan_id = d.loan_id ' . LOAN_TYPE_JOIN . '
                      WHERE d.separation_id = ? GROUP BY 1', [$separationId]) as $row) {
        $byAccount[$row['account_code']] = round((float) $row['amount'], 2);
    }
    return $byAccount;
}

/** After a payroll is released: close the loans it paid off and tell the employees. */
function loan_close_paid_after_release(string $periodId): void
{
    foreach (hr_all("SELECT DISTINCT l.*, e.user_id FROM employee_loan_deductions d JOIN employee_loans l ON l.loan_id = d.loan_id
                       JOIN employees e ON e.employee_id = l.employee_id WHERE d.period_id = ? AND l.status = 'Active'", [$periodId]) as $loan) {
        if (loan_balance($loan) < 0.01) {
            hr_exec("UPDATE employee_loans SET status = 'Paid', closed_at = NOW() WHERE loan_id = ? AND status = 'Active'", [$loan['loan_id']]);
            if ($loan['user_id']) {
                hr_notify(
                    'employee',
                    $loan['user_id'],
                    null,
                    'employee_loans',
                    $loan['loan_id'],
                    'Loan fully paid',
                    $loan['loan_type'] . ' ' . $loan['loan_no'] . ' (' . hr_money($loan['principal']) . ') is fully paid. Nothing more is deducted.'
                );
            }
        }
    }
}

/** Company loans still owed by a leaving employee: [loan rows with 'balance'], for final pay. */
function loan_open_company_balances(string $employeeId): array
{
    $loans = [];
    foreach (hr_all("SELECT l.* FROM employee_loans l " . LOAN_TYPE_JOIN . "
                      WHERE l.employee_id = ? AND l.status = 'Active' AND " . LOAN_CATEGORY_SQL . " = 'Company' ORDER BY l.created_at", [$employeeId]) as $loan) {
        $loan['balance'] = loan_balance($loan);
        if ($loan['balance'] >= 0.01) {
            $loans[] = $loan;
        }
    }
    return $loans;
}

/**
 * Final pay is completed: take $amount (from hr4_final_pay()'s loan_deduction) off the open company loans,
 * close them, and stop government loans (their remaining balance is settled with the agency directly).
 */
function loan_settle_final_pay(string $separationId, string $employeeId, float $amount): void
{
    foreach (loan_open_company_balances($employeeId) as $loan) {
        $take = round(min($loan['balance'], $amount), 2);
        if ($take >= 0.01) {
            hr_exec(
                'INSERT INTO employee_loan_deductions (deduction_id, loan_id, separation_id, amount) VALUES (?, ?, ?, ?)',
                [hr_uuid(), $loan['loan_id'], $separationId, $take]
            );
            $amount -= $take;
        }
        $left = round($loan['balance'] - $take, 2);
        hr_exec(
            "UPDATE employee_loans SET status = ?, closed_at = NOW(), review_note = ? WHERE loan_id = ?",
            [$left < 0.01 ? 'Paid' : 'Stopped', $left < 0.01 ? 'Settled from final pay.' : 'Final pay covered ' . hr_money($take) . '; ' . hr_money($left) . ' is still owed to the company.', $loan['loan_id']]
        );
    }
    hr_exec("UPDATE employee_loans l " . LOAN_TYPE_JOIN . "
                SET l.status = 'Stopped', l.closed_at = NOW(), l.review_note = 'Employee separated: settle the remaining balance with the agency.'
              WHERE l.employee_id = ? AND l.status = 'Active' AND " . LOAN_CATEGORY_SQL . " = 'Government'", [$employeeId]);
    hr_exec("UPDATE employee_loans SET status = 'Cancelled', review_note = 'Employee separated before the money was released.'
              WHERE employee_id = ? AND status IN ('Pending', 'Approved')", [$employeeId]);
}

/** The installment schedule still ahead: [[payroll number, amount, balance after]]. */
function loan_schedule(array $loan, float $balance): array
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
