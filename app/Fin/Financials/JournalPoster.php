<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** The single Laravel entry point for balanced FIN journal postings. */
final class JournalPoster
{
    public function __construct(private BudgetGuard $budgets, private ClosedMonths $months) {}

    /** @return array{account: string, debit: float, credit: float, department_id: ?string, memo: ?string} */
    public static function debit(string $account, int|float|string $amount, ?string $departmentId = null, ?string $memo = null): array
    {
        return ['account' => $account, 'debit' => self::round($amount), 'credit' => 0.0, 'department_id' => $departmentId, 'memo' => $memo];
    }

    /** @return array{account: string, debit: float, credit: float, department_id: ?string, memo: ?string} */
    public static function credit(string $account, int|float|string $amount, ?string $departmentId = null, ?string $memo = null): array
    {
        return ['account' => $account, 'debit' => 0.0, 'credit' => self::round($amount), 'department_id' => $departmentId, 'memo' => $memo];
    }

    public static function round(int|float|string|null $value): float
    {
        return round((float) $value + 0.0, 2);
    }

    /**
     * A source event may be posted once. A repeated call returns its original entry id.
     *
     * A date in a closed month is refused. With $late (events that already happened, such as a supplier's invoice or a
     * room night) the entry goes to the first open day instead, and its description keeps the real date.
     *
     * @param  list<array{account: string, debit?: int|float|string, credit?: int|float|string, department_id?: ?string, memo?: ?string}>  $lines
     */
    public function post(
        string $source,
        ?string $sourceId,
        string $date,
        string $description,
        array $lines,
        string $status = 'Posted',
        ?string $createdBy = null,
        bool $late = false,
    ): string {
        if ($sourceId !== null && ($existing = Db::val('SELECT entry_id FROM fin_journal WHERE source = ? AND source_id = ?', [$source, $sourceId]))) {
            return (string) $existing;
        }

        $clean = [];
        $debits = 0.0;
        $credits = 0.0;
        foreach ($lines as $line) {
            $amount = self::round($line['debit'] ?? 0) - self::round($line['credit'] ?? 0);
            if (abs($amount) < 0.005) {
                continue;
            }
            $row = [
                'account' => (string) ($line['account'] ?? ''),
                'debit' => $amount > 0 ? $amount : 0.0,
                'credit' => $amount < 0 ? -$amount : 0.0,
                'department_id' => ($line['department_id'] ?? null) ?: null,
                'memo' => isset($line['memo']) && $line['memo'] !== null ? mb_substr((string) $line['memo'], 0, 255) : null,
            ];
            $debits += $row['debit'];
            $credits += $row['credit'];
            $clean[] = $row;
        }

        if ($clean === []) {
            throw new RuleViolation(__('The journal entry has no amounts.'));
        }
        if (abs($debits - $credits) >= 0.005) {
            throw new RuleViolation(__('The journal entry does not balance: debits :value1, credits :value2.', ['value1' => Format::money($debits), 'value2' => Format::money($credits)]));
        }

        $codes = array_values(array_unique(array_column($clean, 'account')));
        $known = array_column(
            Db::all('SELECT account_code FROM fin_accounts WHERE is_active = 1 AND account_code IN ('.implode(', ', array_fill(0, count($codes), '?')).')', $codes),
            'account_code',
        );
        if ($missing = array_diff($codes, $known)) {
            throw new RuleViolation(__('Unknown or inactive account: :value1. Check the chart of accounts.', ['value1' => implode(', ', $missing)]));
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new RuleViolation(__('Enter a valid journal date.'));
        }

        return Db::tx(function () use ($source, $sourceId, $date, $description, $clean, $status, $createdBy, $late): string {
            // Recheck under the transaction so concurrent retries do not duplicate an event.
            if ($sourceId !== null && ($existing = Db::val('SELECT entry_id FROM fin_journal WHERE source = ? AND source_id = ?', [$source, $sourceId]))) {
                return (string) $existing;
            }

            $closed = $this->months->through();
            if ($closed !== null && $date <= $closed) {
                $open = ClosedMonths::nextDay($closed);
                if (! $late) {
                    throw new RuleViolation(__('The books are closed up to :closed. Use a date from :open.', ['closed' => Format::date($closed), 'open' => Format::date($open)]));
                }
                $description = mb_substr($description, 0, 225).' (dated '.$date.')';
                $date = $open;
            }

            $id = (string) Str::uuid();
            $posted = $status === 'Posted';
            Db::exec(
                'INSERT INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, approved_by, posted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $id,
                    $this->budgets->nextNumber('JE'),
                    $date,
                    mb_substr($description, 0, 255),
                    $source,
                    $sourceId,
                    $status,
                    $createdBy,
                    $posted && $source === 'Manual' ? Auth::id() : null,
                    $posted ? date('Y-m-d H:i:s') : null,
                ],
            );

            foreach ($clean as $row) {
                Db::exec(
                    'INSERT INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $id, $row['account'], $row['department_id'], $row['debit'], $row['credit'], $row['memo']],
                );
            }

            return $id;
        });
    }

    /** Create an idempotent posted entry with each original line's debit and credit exchanged. */
    public function reverse(string $entryId, string $date, string $description): string
    {
        $original = Db::all('SELECT account_code, department_id, debit, credit, memo FROM fin_journal_lines WHERE entry_id = ?', [$entryId]);
        $lines = [];
        foreach ($original as $line) {
            $lines[] = [
                'account' => $line['account_code'],
                'debit' => (float) $line['credit'],
                'credit' => (float) $line['debit'],
                'department_id' => $line['department_id'],
                'memo' => $line['memo'],
            ];
        }

        return $this->post('Reversal', $entryId, $date, $description, $lines, 'Posted', Auth::id());
    }
}
