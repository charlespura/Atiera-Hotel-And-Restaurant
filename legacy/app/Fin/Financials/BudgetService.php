<?php

namespace Atiera\Fin\Financials;

use RuntimeException;

/**
 * FIN Budgets per department and account for a year, and what used them: Committed (approved purchase requests
 * and open POs) and Actual (supplier bills, payroll, claims, final pay), with the Finance Manager's over-budget
 * approvals. Where $departmentId is given, only that department is listed (null: every department).
 */
final class BudgetService
{
    /** Sets the budget of a department and expense or asset account for the year; returns the amount saved. */
    public function save(int $year, string $departmentId, string $account, float $amount, string $notes, string $userId): float
    {
        $amount = max(0, fin_round($amount));
        if (!hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$departmentId]) || !in_array($account, array_column(fin_accounts(['Expense', 'Asset']), 'account_code'), true)) {
            throw new RuntimeException('Choose the department and an expense or asset account.');
        }
        $old = (float) hr_val('SELECT amount FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = ?', [$year, $departmentId, $account]);
        hr_exec(
            'INSERT INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE amount = VALUES(amount), notes = VALUES(notes), updated_by = VALUES(updated_by)',
            [hr_uuid(), $year, $departmentId, $account, $amount, mb_substr($notes, 0, 255) ?: null, $userId]
        );
        hr_audit('fin.budget.set', ['year' => $year, 'department_id' => $departmentId, 'account' => $account], null, ['before' => ['amount' => $old], 'after' => ['amount' => $amount]]);
        return $amount;
    }

    /** Copies last year's budget lines that $year does not have yet; returns how many. */
    public function copyFromLastYear(int $year, string $userId): int
    {
        $copied = hr_exec('INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by)
                           SELECT UUID(), ?, department_id, account_code, amount, CONCAT("Copied from ", fiscal_year), ? FROM fin_budgets WHERE fiscal_year = ?', [$year, $userId, $year - 1]);
        hr_audit('fin.budget.copy', ['from' => $year - 1, 'to' => $year, 'lines' => $copied]);
        return $copied;
    }

    /** Every department and account with a budget or any usage in the year: budget, committed and actual. */
    public function rows(int $year, ?string $departmentId): array
    {
        $deptWhere = $departmentId === null ? '1 = 1' : 'x.department_id = ?';
        $deptParams = $departmentId === null ? [] : [$departmentId];
        return hr_all("SELECT x.department_id, x.account_code, d.name AS department_name, a.name AS account_name,
                              COALESCE((SELECT SUM(amount) FROM fin_budgets b WHERE b.fiscal_year = ? AND b.department_id = x.department_id AND b.account_code = x.account_code), 0) AS budget,
                              COALESCE((SELECT SUM(amount) FROM fin_budget_usage u WHERE u.fiscal_year = ? AND u.department_id = x.department_id AND u.account_code = x.account_code AND u.kind = 'Committed'), 0) AS committed,
                              COALESCE((SELECT SUM(amount) FROM fin_budget_usage u WHERE u.fiscal_year = ? AND u.department_id = x.department_id AND u.account_code = x.account_code AND u.kind = 'Actual'), 0) AS actual
                         FROM (SELECT department_id, account_code FROM fin_budgets WHERE fiscal_year = ? UNION SELECT department_id, account_code FROM fin_budget_usage WHERE fiscal_year = ?) x
                         LEFT JOIN departments d ON d.department_id = x.department_id LEFT JOIN fin_accounts a ON a.account_code = x.account_code
                        WHERE $deptWhere ORDER BY d.name, x.account_code", [$year, $year, $year, $year, $year, ...$deptParams]);
    }

    /** What used one budget line, newest first. */
    public function usage(int $year, string $departmentId, string $account): array
    {
        return hr_all('SELECT * FROM fin_budget_usage WHERE fiscal_year = ? AND department_id = ? AND account_code = ? ORDER BY created_at DESC', [$year, $departmentId, $account]);
    }

    /** Over-budget approvals made in the year, newest first. */
    public function overrides(int $year, ?string $departmentId): array
    {
        return hr_all(
            'SELECT o.*, d.name AS department_name, u.username FROM fin_budget_overrides o LEFT JOIN departments d ON d.department_id = o.department_id
                               LEFT JOIN ' . "users u ON u.user_id = o.approved_by WHERE YEAR(o.created_at) = ?" . ($departmentId === null ? '' : ' AND o.department_id = ?') . ' ORDER BY o.created_at DESC',
            $departmentId === null ? [$year] : [$year, $departmentId]
        );
    }

    /** The record behind a budget usage row: [its id, label, number] (the number is null when it is not known). */
    public function source(array $u): array
    {
        $id = strtok($u['source_id'], ':');
        $label = match ($u['source']) {
            'purchase_requests' => 'Purchase request', 'purchase_orders' => 'Purchase order', 'fin_bills' => 'Supplier bill', 'fin_vouchers' => 'HR payment', 'fleet_fuel_logs' => 'Fuel (LOG2)', default => $u['source'],
        };
        $no = match ($u['source']) {
            'purchase_requests' => hr_val('SELECT pr_no FROM purchase_requests WHERE pr_id = ?', [$id]),
            'purchase_orders' => hr_val('SELECT po_no FROM purchase_orders WHERE po_id = ?', [$id]),
            'fin_bills' => hr_val('SELECT bill_no FROM fin_bills WHERE bill_id = ?', [$id]),
            'fin_vouchers' => hr_val('SELECT voucher_no FROM fin_vouchers WHERE voucher_id = ?', [$id]),
            default => null,
        };
        return [$id, $label, $no];
    }
}
