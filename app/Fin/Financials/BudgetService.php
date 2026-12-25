<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class BudgetService
{
    public function __construct(private BudgetGuard $guard, private AuditTrail $audit) {}

    /** @return list<array<string, mixed>> */
    public function accounts(): array
    {
        return Db::all("SELECT account_code, name FROM fin_accounts WHERE is_active = 1 AND type IN ('Expense', 'Asset') ORDER BY account_code");
    }

    /** The account's name, or '' when there is no such account. */
    public function accountName(string $accountCode): string
    {
        return (string) Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$accountCode]);
    }

    public function save(int $year, string $department, string $account, float $amount, ?string $notes, string $actor): float
    {
        if (! Db::val('SELECT 1 FROM departments WHERE department_id = ?', [$department])
            || ! in_array($account, array_column($this->accounts(), 'account_code'), true)) {
            throw new RuleViolation(__('Choose the department and an expense or asset account.'));
        }

        $amount = max(0, $this->guard->round($amount));
        $key = ['fiscal_year' => $year, 'department_id' => $department, 'account_code' => $account];
        $old = (float) LaravelDB::table('fin_budgets')->where($key)->value('amount');
        LaravelDB::table('fin_budgets')->upsert([
            $key + [
                'budget_id' => (string) Str::uuid(),
                'amount' => $amount,
                'notes' => $notes ?: null,
                'updated_by' => $actor,
            ],
        ], array_keys($key), ['amount', 'notes', 'updated_by']);
        $this->audit->log('fin.budget.set', ['year' => $year, 'department_id' => $department, 'account' => $account], [
            'before' => ['amount' => $old], 'after' => ['amount' => $amount],
        ]);

        return $amount;
    }

    public function copyFromLastYear(int $year, string $actor): int
    {
        $previous = $year - 1;
        $copied = Db::exec(
            'INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by)
             SELECT UUID(), ?, department_id, account_code, amount, ?, ? FROM fin_budgets WHERE fiscal_year = ?',
            [$year, "Copied from $previous", $actor, $previous],
        );
        $this->audit->log('fin.budget.copy', ['from' => $previous, 'to' => $year, 'lines' => $copied]);

        return $copied;
    }

    /** @return list<array<string, mixed>> */
    public function rows(int $year, ?string $department): array
    {
        $where = $department === null ? '1 = 1' : 'x.department_id = ?';
        $params = $department === null ? [] : [$department];

        return Db::all(
            "SELECT x.department_id, x.account_code, d.name AS department_name, a.name AS account_name,
                    COALESCE((SELECT SUM(amount) FROM fin_budgets b WHERE b.fiscal_year = ? AND b.department_id = x.department_id AND b.account_code = x.account_code), 0) AS budget,
                    COALESCE((SELECT SUM(amount) FROM fin_budget_usage u WHERE u.fiscal_year = ? AND u.department_id = x.department_id AND u.account_code = x.account_code AND u.kind = 'Committed'), 0) AS committed,
                    COALESCE((SELECT SUM(amount) FROM fin_budget_usage u WHERE u.fiscal_year = ? AND u.department_id = x.department_id AND u.account_code = x.account_code AND u.kind = 'Actual'), 0) AS actual
               FROM (SELECT department_id, account_code FROM fin_budgets WHERE fiscal_year = ?
                     UNION SELECT department_id, account_code FROM fin_budget_usage WHERE fiscal_year = ?) x
               LEFT JOIN departments d ON d.department_id = x.department_id
               LEFT JOIN fin_accounts a ON a.account_code = x.account_code
              WHERE $where ORDER BY d.name, x.account_code",
            [$year, $year, $year, $year, $year, ...$params],
        );
    }

    /** @return list<array<mixed>> */
    public function usage(int $year, string $department, string $account): array
    {
        return array_map($this->withSource(...), Db::all(
            'SELECT * FROM fin_budget_usage WHERE fiscal_year = ? AND department_id = ? AND account_code = ? ORDER BY created_at DESC',
            [$year, $department, $account],
        ));
    }

    /** @return list<array<mixed>> */
    public function overrides(int $year, ?string $department): array
    {
        $where = $department === null ? '' : ' AND o.department_id = ?';
        $params = $department === null ? [] : [$department];

        return array_map($this->withSource(...), Db::all(
            "SELECT o.*, d.name AS department_name, u.username
               FROM fin_budget_overrides o
               LEFT JOIN departments d ON d.department_id = o.department_id
               LEFT JOIN users u ON u.user_id = o.approved_by
              WHERE o.created_at >= ? AND o.created_at < ?$where ORDER BY o.created_at DESC",
            ["$year-01-01", ($year + 1).'-01-01', ...$params],
        ));
    }

    /**
     * @param array<mixed> $row
     * @return array<mixed>
     */
    private function withSource(array $row): array
    {
        $id = explode(':', $row['source_id'], 2)[0];
        [$label, $url, $numberSql] = match ($row['source']) {
            'purchase_requests' => ['Purchase request', '/log1/logistics/requests/', 'SELECT pr_no FROM purchase_requests WHERE pr_id = ?'],
            'purchase_orders' => ['Purchase order', '/log1/logistics/orders.php?id=', 'SELECT po_no FROM purchase_orders WHERE po_id = ?'],
            'fin_bills' => ['Supplier bill', '/fin/financials/payables.php?tab=bills&id=', 'SELECT bill_no FROM fin_bills WHERE bill_id = ?'],
            'fin_vouchers' => ['HR payment', '/fin/financials/payables.php?voucher=', 'SELECT voucher_no FROM fin_vouchers WHERE voucher_id = ?'],
            'fleet_fuel_logs' => ['Fuel (LOG2)', '/log2/fleet/costs.php?tab=fuel&id=', null],
            default => [$row['source'], '/log1/logistics/documents.php?q=', null],
        };
        $number = $numberSql === null ? null : Db::val($numberSql, [$id]);

        return $row + [
            'source_label' => trim($label.' '.$number),
            'source_url' => $url.rawurlencode($id),
        ];
    }
}
