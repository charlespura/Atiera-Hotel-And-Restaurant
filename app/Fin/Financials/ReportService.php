<?php

namespace Atiera\Fin\Financials;

/**
 * FIN Financial reports, all computed from the posted journal (fin_journal / fin_journal_lines).
 */
final class ReportService
{
    /** Debit and credit per account for posted entries up to $to (from $from, or since the start when null), optionally for one department. */
    public static function balances(?string $from, string $to, ?string $departmentId = null): array
    {
        $sql = "SELECT a.account_code, a.name, a.type, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                  FROM fin_accounts a JOIN fin_journal_lines l ON l.account_code = a.account_code JOIN fin_journal j ON j.entry_id = l.entry_id
                 WHERE j.status = 'Posted' AND j.entry_date <= ?";
        $params = [$to];
        if ($from) {
            $sql .= ' AND j.entry_date >= ?';
            $params[] = $from;
        }
        if ($departmentId) {
            $sql .= ' AND l.department_id = ?';
            $params[] = $departmentId;
        }
        return hr_all($sql . ' GROUP BY a.account_code ORDER BY a.account_code', $params);
    }

    /** A balance signed so the normal side is positive (assets and expenses: debit; others: credit). */
    public static function natural(array $row): float
    {
        $balance = (float) $row['debit'] - (float) $row['credit'];
        return in_array($row['type'], ['Asset', 'Expense'], true) ? $balance : -$balance;
    }
}
