<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * FIN bank matching (bank reconciliation): the lines of a bank statement against the entries of that bank account in
 * the books. A statement is finished when every bank line has its entry and the two balances agree, counting what is
 * in the books but not at the bank yet (a check nobody cashed, card sales the bank pays later).
 *
 * Statements of an account follow each other without a gap. Entries from before the first one count as already at the
 * bank, in its opening balance.
 */
final class BankMatching
{
    private const DAYS_BEFORE = 10;

    private const DAYS_AFTER = 3;

    public function __construct(
        private JournalPoster $journal,
        private ClosedMonths $months,
        private AuditTrail $audit,
        private Notifier $notifier,
    ) {}

    /** @return array<int, array<string, mixed>> the bank accounts, with how far each one is matched */
    public function accounts(): array
    {
        return Db::all(
            "SELECT a.account_code, a.name,
                    (SELECT MAX(s.date_to) FROM fin_bank_statements s WHERE s.account_code = a.account_code AND s.status = 'Finished') AS matched_to,
                    (SELECT COUNT(*) FROM fin_bank_statements s WHERE s.account_code = a.account_code AND s.status = 'Open') AS open_statements
               FROM fin_accounts a WHERE a.is_cash = 1 AND a.is_active = 1 ORDER BY CASE WHEN a.account_code IN ('1000', '1020') THEN 1 ELSE 0 END, a.account_code",
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function statements(string $account): array
    {
        return Db::all(
            'SELECT s.*, (SELECT COUNT(*) FROM fin_bank_lines l WHERE l.statement_id = s.statement_id) AS line_count,
                    (SELECT COUNT(*) FROM fin_bank_lines l WHERE l.statement_id = s.statement_id AND NOT EXISTS (SELECT 1 FROM fin_bank_matches m WHERE m.bank_line_id = l.bank_line_id)) AS unmatched
               FROM fin_bank_statements s WHERE s.account_code = ? ORDER BY s.date_from DESC',
            [$account],
        );
    }

    /**
     * Where the next statement of an account has to start: the day after the last one, with its closing balance.
     *
     * @return array{date_from: ?string, opening_balance: ?float}
     */
    public function next(string $account): array
    {
        $last = Db::one('SELECT date_to, closing_balance FROM fin_bank_statements WHERE account_code = ? ORDER BY date_to DESC LIMIT 1', [$account]);

        return ['date_from' => $last ? ClosedMonths::nextDay((string) $last['date_to']) : null, 'opening_balance' => $last ? (float) $last['closing_balance'] : null];
    }

    /**
     * Save a statement with its lines, then match what is certain.
     *
     * @param  array{account_code: string, date_from: ?string, date_to: string, opening_balance: ?float, closing_balance: float}  $in
     * @param  list<array{date: string, description: string, reference: string, amount: float}>  $lines
     * @return array{0: string, 1: int} the statement id and how many lines were matched
     */
    public function create(array $in, array $lines, string $userId, string $today): array
    {
        $account = $in['account_code'];
        if (! Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$account])) {
            throw new RuleViolation(__('Choose the bank account.'), field: 'account_code');
        }
        $id = (string) Str::uuid();
        Db::tx(function () use ($id, $account, $in, $lines, $userId, $today): void {
            LaravelDB::table('fin_accounts')->where('account_code', $account)->lockForUpdate()->value('account_code');
            $next = $this->next($account);
            $from = $next['date_from'] ?? $in['date_from'];
            $opening = JournalPoster::round($next['opening_balance'] ?? $in['opening_balance'] ?? 0);
            $closing = JournalPoster::round($in['closing_balance']);
            $to = $in['date_to'];
            if (! $from || $to < $from || $to > $today) {
                throw new RuleViolation(__('The statement ends before it starts, or after today. Check its dates.'), field: 'date_to');
            }
            foreach ($lines as $line) {
                if ($line['date'] < $from || $line['date'] > $to) {
                    throw new RuleViolation(__('The line of :date is outside the statement, :from to :to.', ['date' => Format::date($line['date']), 'from' => Format::date($from), 'to' => Format::date($to)]), field: 'date_to');
                }
            }
            $sum = JournalPoster::round($opening + array_sum(array_column($lines, 'amount')));
            if (abs($sum - $closing) >= 0.005) {
                throw new RuleViolation(__('The opening balance and the lines add up to :sum, but the closing balance is :closing. A line is missing or has the wrong amount (:difference).',
                    ['sum' => Format::money($sum), 'closing' => Format::money($closing), 'difference' => Format::money(abs($closing - $sum))]), field: 'closing_balance');
            }
            Db::exec('INSERT INTO fin_bank_statements (statement_id, account_code, date_from, date_to, opening_balance, closing_balance, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$id, $account, $from, $to, $opening, $closing, $userId]);
            foreach ($lines as $position => $line) {
                Db::exec('INSERT INTO fin_bank_lines (bank_line_id, statement_id, position, line_date, description, reference, amount) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $id, $position, $line['date'], $line['description'] !== '' ? $line['description'] : ($line['amount'] > 0 ? 'Money in' : 'Money out'), $line['reference'] ?: null, $line['amount']]);
            }
        });
        $this->audit->log('fin.bank.statement', ['account' => $account, 'date_to' => $in['date_to'], 'lines' => count($lines)]);

        return [$id, $this->matchCertain($id, $userId)];
    }

    /** @return array<string, mixed> */
    public function find(string $statementId): array
    {
        return Db::one('SELECT s.*, a.name AS account_name, u.username AS finished_by_name FROM fin_bank_statements s JOIN fin_accounts a ON a.account_code = s.account_code
                          LEFT JOIN users u ON u.user_id = s.finished_by WHERE s.statement_id = ?', [$statementId]) ?? throw new RuleViolation(__('Bank statement not found.'));
    }

    /**
     * Everything the matching screen shows: the bank's lines, the book entries they can match, what is not at the bank
     * yet, and whether the two balances agree.
     *
     * @return array<string, mixed>
     */
    public function view(string $statementId): array
    {
        $statement = $this->find($statementId);
        $lines = Db::all(
            'SELECT l.*, j.entry_no, j.status AS entry_status FROM fin_bank_lines l LEFT JOIN fin_journal j ON j.entry_id = l.entry_id WHERE l.statement_id = ? ORDER BY l.line_date, l.position',
            [$statementId],
        );
        $matched = [];
        $cancelled = [];
        $open = [];
        foreach ($this->bookLines($statement) as $row) {
            if ($row['matched_statement'] === null) {
                $open[] = $row;
            } elseif ($row['matched_statement'] !== $statementId) {
                $open[] = $row + ['later' => true]; // matched on a later statement: it was not at the bank yet on this one
            } elseif ($row['bank_line_id'] !== null) {
                $matched[$row['bank_line_id']][] = $row;
            } else {
                $cancelled[$row['cancel_group']][] = $row;
            }
        }
        $lines = array_map(static fn (array $line): array => $line + ['matches' => $matched[$line['bank_line_id']] ?? []], $lines);
        $outstanding = JournalPoster::round(array_sum(array_map(static fn (array $row): float => (float) $row['amount'], $open)));
        $books = $this->bookBalance($statement['account_code'], (string) $statement['date_to']);
        $first = Db::one('SELECT date_from, opening_balance FROM fin_bank_statements WHERE account_code = ? ORDER BY date_from LIMIT 1', [$statement['account_code']]) ?? $statement;
        $before = $this->bookBalance($statement['account_code'], date('Y-m-d', (int) strtotime($first['date_from'].' -1 day')));

        return [
            'statement' => $statement,
            'lines' => $lines,
            'open' => $open,
            'cancelled' => array_values($cancelled),
            'unmatched' => count(array_filter($lines, static fn (array $line): bool => $line['matches'] === [])),
            'books' => $books,
            'outstanding' => $outstanding,
            'difference' => JournalPoster::round($books - $outstanding - (float) $statement['closing_balance']),
            'start_difference' => JournalPoster::round($before - (float) $first['opening_balance']),
            'start_date' => $first['date_from'],
            'is_last' => ! Db::val('SELECT 1 FROM fin_bank_statements WHERE account_code = ? AND date_from > ?', [$statement['account_code'], $statement['date_to']]),
        ];
    }

    /**
     * Match only what is certain: an entry made from the bank line itself, the same amount with the bank's reference in
     * the entry, or the only entry and the only bank line with that amount around that date.
     */
    public function matchCertain(string $statementId, string $userId): int
    {
        return Db::tx(function () use ($statementId, $userId): int {
            $statement = $this->lockOpen($statementId);
            $lines = Db::all('SELECT l.* FROM fin_bank_lines l WHERE l.statement_id = ? AND NOT EXISTS (SELECT 1 FROM fin_bank_matches m WHERE m.bank_line_id = l.bank_line_id) ORDER BY l.line_date, l.position', [$statementId]);
            $books = array_filter($this->bookLines($statement), static fn (array $row): bool => $row['matched_statement'] === null);
            $cents = static fn (array $row): int => (int) round((float) $row['amount'] * 100);
            $near = static function (array $line, array $row): bool {
                $days = (strtotime($line['line_date']) - strtotime($row['entry_date'])) / 86400;

                return $days <= self::DAYS_BEFORE && $days >= -self::DAYS_AFTER;
            };
            $count = 0;
            foreach (['own', 'reference', 'only'] as $rule) {
                foreach ($lines as $index => $line) {
                    $same = array_filter($books, static fn (array $row): bool => $cents($row) === $cents($line));
                    $found = match ($rule) {
                        'own' => array_filter($same, static fn (array $row): bool => $line['entry_id'] !== null && $row['entry_id'] === $line['entry_id']),
                        'reference' => array_filter($same, static fn (array $row): bool => self::mentions($row, (string) $line['reference'])),
                        default => array_filter($same, static fn (array $row): bool => $near($line, $row)),
                    };
                    if (count($found) !== 1) {
                        continue;
                    }
                    $row = reset($found);
                    if ($rule === 'only' && count(array_filter($lines, static fn (array $other): bool => $cents($other) === $cents($line) && $near($other, $row))) !== 1) {
                        continue;
                    }
                    $this->save($statementId, (string) $line['bank_line_id'], [$row], $userId, true);
                    unset($lines[$index], $books[array_key_first($found)]);
                    $count++;
                }
            }

            return $count;
        });
    }

    /**
     * Match one bank line with the entries it is made of, or (with no bank line) entries that cancel each other, such as
     * a payment and its reversal.
     *
     * @param  list<string>  $journalLineIds
     */
    public function match(string $statementId, ?string $bankLineId, array $journalLineIds, string $userId): void
    {
        Db::tx(function () use ($statementId, $bankLineId, $journalLineIds, $userId): void {
            $statement = $this->lockOpen($statementId);
            $rows = array_values(array_filter($this->bookLines($statement), static fn (array $row): bool => $row['matched_statement'] === null && in_array($row['line_id'], $journalLineIds, true)));
            if ($rows === [] || count($rows) !== count(array_unique($journalLineIds))) {
                throw new RuleViolation(__('One of these entries was just matched or changed. Look at the list again.'));
            }
            $total = JournalPoster::round(array_sum(array_map(static fn (array $row): float => (float) $row['amount'], $rows)));
            if ($bankLineId === null) {
                if (count($rows) < 2 || abs($total) >= 0.005) {
                    throw new RuleViolation(__('Entries cancel each other only when they add up to zero.'));
                }
            } else {
                $line = Db::one('SELECT amount FROM fin_bank_lines WHERE bank_line_id = ? AND statement_id = ?', [$bankLineId, $statementId]);
                if (! $line || Db::val('SELECT 1 FROM fin_bank_matches WHERE bank_line_id = ?', [$bankLineId])) {
                    throw new RuleViolation(__('This bank line is already matched.'));
                }
                if (abs($total - (float) $line['amount']) >= 0.005) {
                    throw new RuleViolation(__('The entries add up to :sum, but the bank line is :amount.', ['sum' => Format::money($total), 'amount' => Format::money($line['amount'])]));
                }
            }
            $this->save($statementId, $bankLineId, $rows, $userId, false);
        });
    }

    /** Undo the match of a bank line, or of entries that cancel each other. */
    public function unmatch(string $statementId, string $bankLineOrGroup): void
    {
        Db::tx(function () use ($statementId, $bankLineOrGroup): void {
            $this->lockOpen($statementId);
            Db::exec('DELETE FROM fin_bank_matches WHERE statement_id = ? AND (bank_line_id = ? OR cancel_group = ?)', [$statementId, $bankLineOrGroup, $bankLineOrGroup]);
        });
    }

    /** Something only the bank knew (a fee, interest): prepare its entry as a Draft. Another person posts it, then it matches by itself. */
    public function record(string $statementId, string $bankLineId, string $account, string $description, string $userId, string $userName): string
    {
        [$entryId, $description] = Db::tx(function () use ($statementId, $bankLineId, $account, $description, $userId): array {
            $statement = $this->lockOpen($statementId);
            $line = Db::one('SELECT l.*, j.entry_no FROM fin_bank_lines l LEFT JOIN fin_journal j ON j.entry_id = l.entry_id WHERE l.bank_line_id = ? AND l.statement_id = ?', [$bankLineId, $statementId]);
            if (! $line || $line['entry_no'] !== null || Db::val('SELECT 1 FROM fin_bank_matches WHERE bank_line_id = ?', [$bankLineId])) {
                throw new RuleViolation(__('This bank line already has an entry.'));
            }
            if ($account === $statement['account_code'] || ! Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_active = 1', [$account])) {
                throw new RuleViolation(__('Choose the account for the other side of the entry.'), field: 'account_code');
            }
            $amount = (float) $line['amount'];
            $description = mb_substr(trim($description), 0, 200) ?: (string) $line['description'];
            $entryId = $this->journal->post('Bank line', $bankLineId, (string) $line['line_date'], $description, $amount > 0
                ? [JournalPoster::debit($statement['account_code'], $amount, null, $line['reference']), JournalPoster::credit($account, $amount, null, $description)]
                : [JournalPoster::debit($account, -$amount, null, $description), JournalPoster::credit($statement['account_code'], -$amount, null, $line['reference'])], 'Draft', $userId);
            Db::exec('UPDATE fin_bank_lines SET entry_id = ? WHERE bank_line_id = ?', [$entryId, $bankLineId]);

            return [$entryId, $description];
        });
        $this->audit->log('fin.journal.draft', ['entry_id' => $entryId, 'description' => $description]);
        $this->notifier->permission('ledger.approve', null, 'fin_journal', $entryId, 'Journal entry to post', "$userName prepared a journal entry from a bank statement: $description.");

        return $entryId;
    }

    public function finish(string $statementId, string $userId): void
    {
        $this->matchCertain($statementId, $userId);
        Db::tx(function () use ($statementId, $userId): void {
            $this->lockOpen($statementId);
            $view = $this->view($statementId);
            if ($view['unmatched'] > 0) {
                throw new RuleViolation(__('Bank lines without an entry: :count.', ['count' => $view['unmatched']]));
            }
            if (abs($view['difference']) >= 0.005) {
                throw new RuleViolation(__('The bank and the books still differ by :amount.', ['amount' => Format::money(abs($view['difference']))]));
            }
            Db::exec("UPDATE fin_bank_statements SET status = 'Finished', finished_by = ?, finished_at = ? WHERE statement_id = ?", [$userId, date('Y-m-d H:i:s'), $statementId]);
        });
        $this->audit->log('fin.bank.finish', ['statement_id' => $statementId]);
    }

    /** Open the last finished statement of an account again, while its month is still open. */
    public function reopen(string $statementId): void
    {
        Db::tx(function () use ($statementId): void {
            $statement = $this->lock($statementId);
            $closed = $this->months->through();
            if ($statement['status'] !== 'Finished' || ! $this->view($statementId)['is_last'] || ($closed !== null && $statement['date_to'] <= $closed)) {
                throw new RuleViolation(__('Only the last statement of an account can be opened again, and only while its month is open.'));
            }
            Db::exec("UPDATE fin_bank_statements SET status = 'Open', finished_by = NULL, finished_at = NULL WHERE statement_id = ?", [$statementId]);
        });
        $this->audit->log('fin.bank.reopen', ['statement_id' => $statementId]);
    }

    /** Remove an unfinished statement (a wrong file), with its matches. The books do not change. */
    public function delete(string $statementId): void
    {
        $statement = $this->find($statementId);
        Db::tx(function () use ($statementId): void {
            $this->lockOpen($statementId);
            if (! $this->view($statementId)['is_last']) {
                throw new RuleViolation(__('Delete the statement after this one first.'));
            }
            Db::exec('DELETE FROM fin_bank_matches WHERE statement_id = ?', [$statementId]);
            Db::exec('DELETE FROM fin_bank_lines WHERE statement_id = ?', [$statementId]);
            Db::exec('DELETE FROM fin_bank_statements WHERE statement_id = ?', [$statementId]);
        });
        $this->audit->log('fin.bank.delete', ['account' => $statement['account_code'], 'date_to' => $statement['date_to']]);
    }

    /**
     * The posted entries on a statement's bank account, from the account's first statement up to this one's last day,
     * with the statement each is matched on. Entries matched on an earlier statement are left out.
     *
     * @param  array<string, mixed>  $statement
     * @return array<int, array<string, mixed>>
     */
    private function bookLines(array $statement): array
    {
        return Db::all(
            "SELECT l.line_id, l.entry_id, j.entry_no, j.entry_date, j.description, j.source, l.memo, l.debit - l.credit AS amount,
                    m.bank_line_id, m.cancel_group, m.is_auto, m.statement_id AS matched_statement
               FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id
               LEFT JOIN fin_bank_matches m ON m.journal_line_id = l.line_id LEFT JOIN fin_bank_statements s ON s.statement_id = m.statement_id
              WHERE l.account_code = ? AND j.status = 'Posted' AND j.entry_date <= ? AND (s.statement_id IS NULL OR s.date_from >= ?)
                AND j.entry_date >= (SELECT MIN(date_from) FROM fin_bank_statements WHERE account_code = ?)
              ORDER BY j.entry_date, j.entry_no",
            [$statement['account_code'], $statement['date_to'], $statement['date_from'], $statement['account_code']],
        );
    }

    private function bookBalance(string $account, string $asOf): float
    {
        return JournalPoster::round(Db::val(
            "SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id WHERE j.status = 'Posted' AND l.account_code = ? AND j.entry_date <= ?",
            [$account, $asOf],
        ));
    }

    /** @param  array<string, mixed>  $row */
    private static function mentions(array $row, string $reference): bool
    {
        $plain = static fn (string $text): string => (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($text));
        $reference = ltrim($plain($reference), '0');

        return strlen($reference) >= 4 && str_contains($plain($row['memo'].' '.$row['description'].' '.$row['entry_no']), $reference);
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function save(string $statementId, ?string $bankLineId, array $rows, string $userId, bool $auto): void
    {
        $group = $bankLineId === null ? (string) Str::uuid() : null;
        foreach ($rows as $row) {
            Db::exec('INSERT INTO fin_bank_matches (journal_line_id, statement_id, bank_line_id, cancel_group, is_auto, matched_by, matched_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$row['line_id'], $statementId, $bankLineId, $group, $auto ? 1 : 0, $userId, date('Y-m-d H:i:s')]);
        }
    }

    /** @return array<string, mixed> */
    private function lock(string $statementId): array
    {
        return (array) (LaravelDB::table('fin_bank_statements')->where('statement_id', $statementId)->lockForUpdate()->first() ?? throw new RuleViolation(__('Bank statement not found.')));
    }

    /** @return array<string, mixed> */
    private function lockOpen(string $statementId): array
    {
        $statement = $this->lock($statementId);
        if ($statement['status'] !== 'Open') {
            throw new RuleViolation(__('This statement is finished. Open it again to change it.'));
        }

        return $statement;
    }
}
