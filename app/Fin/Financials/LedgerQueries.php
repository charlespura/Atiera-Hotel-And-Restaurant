<?php

namespace App\Fin\Financials;

use App\Support\Db;

/** The lists the FIN General ledger page reads. Posting, reversing and the chart of accounts rules stay in LedgerService. */
final class LedgerQueries
{
    /** @return ?array<string, mixed> the entry that reversed this one, if any */
    public function reversalOf(string $entryId): ?array
    {
        return Db::one("SELECT entry_id, entry_no FROM fin_journal WHERE source = 'Reversal' AND source_id = ?", [$entryId]);
    }

    /** @return array<int, array<string, mixed>> an entry's lines, debits first */
    public function entryLines(string $entryId): array
    {
        return Db::all(
            'SELECT l.line_id, l.account_code, a.name AS account_name, d.name AS department_name, l.memo, l.debit, l.credit FROM fin_journal_lines l
               JOIN fin_accounts a ON a.account_code = l.account_code LEFT JOIN departments d ON d.department_id = l.department_id
              WHERE l.entry_id = ? ORDER BY CASE WHEN l.credit > 0 THEN 1 ELSE 0 END, l.account_code',
            [$entryId],
        );
    }

    /** @return list<string> every journal source in use */
    public function sources(): array
    {
        return array_column(Db::all('SELECT DISTINCT source FROM fin_journal ORDER BY source'), 'source');
    }

    /**
     * One page of the journal: drafts and entries dated $from to $to, filtered by source and a search on number or
     * description, drafts first.
     *
     * @return array{entries: array<int, array<string, mixed>>, page: int, pages: int, total: int}
     */
    public function journal(string $from, string $to, string $source, string $q, int $page, int $perPage): array
    {
        $where = ["(j.status = 'Draft' OR j.entry_date BETWEEN ? AND ?)"];
        $params = [$from, $to];
        if ($source !== '') {
            $where[] = 'j.source = ?';
            $params[] = $source;
        }
        if ($q !== '') {
            $where[] = '(j.entry_no LIKE ? OR j.description LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        $sql = implode(' AND ', $where);
        $total = (int) Db::val("SELECT COUNT(*) FROM fin_journal j WHERE $sql", $params);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, $page));

        return [
            'entries' => Db::all(
                "SELECT j.entry_id, j.entry_no, j.entry_date, j.source, j.description, j.status,
                        (SELECT SUM(debit) FROM fin_journal_lines l WHERE l.entry_id = j.entry_id) AS amount
                   FROM fin_journal j WHERE $sql
                  ORDER BY CASE WHEN j.status = 'Draft' THEN 0 ELSE 1 END, j.entry_date DESC, j.entry_no DESC
                  LIMIT ".$perPage.' OFFSET '.(($page - 1) * $perPage),
                $params,
            ),
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
        ];
    }

    /** @return array<string, string> posted balance (debit minus credit) by account code */
    public function postedBalances(): array
    {
        return array_column(Db::all("SELECT l.account_code, SUM(l.debit - l.credit) AS balance FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id WHERE j.status = 'Posted' GROUP BY l.account_code"), 'balance', 'account_code');
    }

    /** @return array<int, array<string, mixed>> the whole chart of accounts */
    public function accounts(): array
    {
        return Db::all('SELECT * FROM fin_accounts ORDER BY account_code');
    }

    /** @return ?array<string, mixed> */
    public function account(string $accountCode): ?array
    {
        return Db::one('SELECT * FROM fin_accounts WHERE account_code = ?', [$accountCode]);
    }

    /** @return array<int, array<string, mixed>> posted lines on one account from $from to $to, oldest first (1,000 at most) */
    public function accountLines(string $account, string $from, string $to): array
    {
        return Db::all(
            "SELECT l.line_id, j.entry_id, j.entry_no, j.entry_date, j.description, j.source, l.debit, l.credit, l.memo, d.name AS department_name
               FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id LEFT JOIN departments d ON d.department_id = l.department_id
              WHERE j.status = 'Posted' AND l.account_code = ? AND j.entry_date BETWEEN ? AND ? ORDER BY j.entry_date, j.entry_no LIMIT 1000",
            [$account, $from, $to],
        );
    }
}
