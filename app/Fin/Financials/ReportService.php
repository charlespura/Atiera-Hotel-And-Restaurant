<?php

namespace App\Fin\Financials;

use App\Support\Db;

/** Financial statements use posted entries in the existing FIN journal. */
final class ReportService
{
    /** @return list<array<string, mixed>> */
    public function balances(?string $from, string $to, ?string $department = null): array
    {
        $conditions = ["j.status = 'Posted'", 'j.entry_date <= ?'];
        $parameters = [$to];
        if ($from !== null) {
            $conditions[] = 'j.entry_date >= ?';
            $parameters[] = $from;
        }
        if ($department !== null) {
            $conditions[] = 'l.department_id = ?';
            $parameters[] = $department;
        }
        $where = implode(' AND ', $conditions);

        return Db::all(
            "SELECT a.account_code, a.name, a.type, SUM(l.debit) AS debit, SUM(l.credit) AS credit
               FROM fin_accounts a JOIN fin_journal_lines l ON l.account_code = a.account_code
               JOIN fin_journal j ON j.entry_id = l.entry_id
              WHERE $where
              GROUP BY a.account_code, a.name, a.type ORDER BY a.account_code",
            $parameters,
        );
    }

    /** @return array<string, mixed> */
    public function summary(string $today): array
    {
        $income = $this->income(substr($today, 0, 7) . '-01', $today);
        $vouchers = Db::all(
            "SELECT payee_type, COUNT(*) AS count, SUM(net_amount) AS amount FROM fin_vouchers
              WHERE status = 'Approved' GROUP BY payee_type ORDER BY payee_type",
        );

        return [
            'cash' => (float) Db::val(
                "SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l
                   JOIN fin_journal j ON j.entry_id = l.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
                  WHERE j.status = 'Posted' AND a.is_cash = 1",
            ),
            'receivables' => (float) Db::val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid')"),
            'payables' => (float) Db::val("SELECT COALESCE(SUM(gross_amount - ewt_amount), 0) FROM fin_bills WHERE status = 'Open'"),
            'stock' => (float) Db::val('SELECT COALESCE(SUM(s.qty * i.avg_cost), 0) FROM inventory_stock s JOIN inventory_items i ON i.item_id = s.item_id'),
            'revenue' => $income['revenueTotal'],
            'expenses' => $income['expenseTotal'],
            'netIncome' => $income['netIncome'],
            'toApprove' => (int) Db::val("SELECT COUNT(*) FROM fin_vouchers WHERE status IN ('Pending approval', 'Pending 2nd approval')"),
            'toRelease' => (int) array_sum(array_column($vouchers, 'count')),
            'budgetChecks' => (int) Db::val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Budget check'"),
            'drafts' => (int) Db::val("SELECT COUNT(*) FROM fin_journal WHERE status = 'Draft'"),
            'vouchers' => $vouchers,
        ];
    }

    /** @return array<string, mixed> */
    public function trial(string $to): array
    {
        $rows = [];
        $debit = 0;
        $credit = 0;
        foreach ($this->balances(null, $to) as $row) {
            $net = $this->cents($row['debit']) - $this->cents($row['credit']);
            if ($net === 0) {
                continue;
            }

            $debit += max(0, $net);
            $credit += max(0, -$net);
            $rows[] = [
                'account_code' => $row['account_code'], 'name' => $row['name'], 'type' => $row['type'],
                'debit' => max(0, $net) / 100, 'credit' => max(0, -$net) / 100,
            ];
        }

        return ['rows' => $rows, 'debit' => $debit / 100, 'credit' => $credit / 100, 'matched' => $debit === $credit];
    }

    /** @return array<string, mixed> */
    public function income(string $from, string $to, ?string $department = null): array
    {
        $balances = $this->balances($from, $to, $department);
        $revenue = $this->statementRows($balances, 'Revenue');
        $expenses = $this->statementRows($balances, 'Expense');
        $revenueTotal = array_sum(array_column($revenue, 'cents'));
        $expenseTotal = array_sum(array_column($expenses, 'cents'));

        return [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'revenueTotal' => $revenueTotal / 100,
            'expenseTotal' => $expenseTotal / 100,
            'netIncome' => ($revenueTotal - $expenseTotal) / 100,
        ];
    }

    /** @return array<string, mixed> */
    public function balanceSheet(string $to): array
    {
        $balances = $this->balances(null, $to);
        $assets = $this->statementRows($balances, 'Asset', true);
        $liabilities = $this->statementRows($balances, 'Liability', true);
        $equity = $this->statementRows($balances, 'Equity', true);
        $assetTotal = array_sum(array_column($assets, 'cents'));
        $liabilityTotal = array_sum(array_column($liabilities, 'cents'));
        $earnings = array_sum(array_column($this->statementRows($balances, 'Revenue'), 'cents'))
            - array_sum(array_column($this->statementRows($balances, 'Expense'), 'cents'));
        $liabilitiesAndEquity = $liabilityTotal + array_sum(array_column($equity, 'cents')) + $earnings;

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'assetTotal' => $assetTotal / 100,
            'liabilityTotal' => $liabilityTotal / 100,
            'earnings' => $earnings / 100,
            'liabilitiesAndEquity' => $liabilitiesAndEquity / 100,
            'matched' => $assetTotal === $liabilitiesAndEquity,
        ];
    }

    /** @return array<string, list<array<string, float|string>>> */
    public function aging(string $today): array
    {
        $receivables = Db::all(
            "SELECT c.name, i.due_date, i.total - i.paid_amount AS balance FROM fin_invoices i
               JOIN fin_customers c ON c.customer_id = i.customer_id
              WHERE i.status IN ('Unpaid', 'Partially paid') ORDER BY c.name",
        );
        $payables = Db::all(
            "SELECT s.name, b.due_date, b.gross_amount - b.ewt_amount AS balance FROM fin_bills b
               JOIN suppliers s ON s.supplier_id = b.supplier_id WHERE b.status = 'Open' ORDER BY s.name",
        );

        return [
            'receivables' => $this->agingRows($receivables, $today),
            'payables' => $this->agingRows($payables, $today),
        ];
    }

    /** @return array<string, mixed> */
    public function tax(string $from, string $to): array
    {
        $balances = array_column($this->balances($from, $to), null, 'account_code');
        $inputVat = $this->natural($balances['1300'] ?? null);
        $outputVat = $this->natural($balances['2200'] ?? null);
        $withholding = Db::all(
            "SELECT s.supplier_id, s.name, s.tin, COUNT(*) AS payments, SUM(b.net_amount) AS base, SUM(b.ewt_amount) AS withheld
               FROM fin_vouchers v JOIN fin_bills b ON b.bill_id = v.source_id AND v.source_type = 'fin_bills'
               JOIN suppliers s ON s.supplier_id = b.supplier_id
              WHERE v.status = 'Released' AND DATE(v.released_at) BETWEEN ? AND ? AND b.ewt_amount > 0
              GROUP BY s.supplier_id, s.name, s.tin ORDER BY s.name",
            [$from, $to],
        );

        return [
            'inputVat' => $inputVat / 100,
            'outputVat' => $outputVat / 100,
            'netVat' => ($outputVat - $inputVat) / 100,
            'withholding' => $withholding,
            'totalWithheld' => array_sum(array_map($this->cents(...), array_column($withholding, 'withheld'))) / 100,
        ];
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, float|string>>
     */
    private function agingRows(array $entries, string $today): array
    {
        $asOf = strtotime($today);
        $rows = [];
        foreach ($entries as $entry) {
            $days = (int) floor(($asOf - strtotime($entry['due_date'])) / 86400);
            $bucket = match (true) {
                $days <= 0 => 'current',
                $days <= 30 => 'd30',
                $days <= 60 => 'd60',
                $days <= 90 => 'd90',
                default => 'over',
            };
            $name = $entry['name'];
            $amount = $this->cents($entry['balance']);
            $rows[$name][$bucket] = ($rows[$name][$bucket] ?? 0) + $amount;
            $rows[$name]['total'] = ($rows[$name]['total'] ?? 0) + $amount;
        }

        $result = [];
        foreach ($rows as $name => $buckets) {
            $result[] = ['name' => (string) $name, ...array_map(static fn (int $amount): float => $amount / 100, $buckets)];
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $balances
     * @return list<array<string, mixed>>
     */
    private function statementRows(array $balances, string $type, bool $omitZero = false): array
    {
        $rows = [];
        foreach ($balances as $row) {
            if ($row['type'] !== $type) {
                continue;
            }
            $cents = $this->natural($row);
            if (!$omitZero || $cents !== 0) {
                $rows[] = ['account_code' => $row['account_code'], 'name' => $row['name'], 'cents' => $cents];
            }
        }

        return $rows;
    }

    /** @param array<string, mixed>|null $row */
    private function natural(?array $row): int
    {
        if ($row === null) {
            return 0;
        }

        $net = $this->cents($row['debit']) - $this->cents($row['credit']);

        return in_array($row['type'], ['Asset', 'Expense'], true) ? $net : -$net;
    }

    private function cents(int|float|string $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
