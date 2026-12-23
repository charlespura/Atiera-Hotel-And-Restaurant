<?php

namespace App\Fin\Financials;

use App\Core1\Hotel\HotelOperations;
use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Facades\DB as LaravelDB;

/**
 * FIN month closing: once a month is closed, no entry can be dated in it (JournalPoster refuses it), so a report that
 * was handed out stays true. Closing a month also closes every month before it; only the last closed month can be
 * opened again, with a reason. Every closing and reopening is kept in fin_month_closings.
 */
final class MonthClosing
{
    private const SHOWN = 24;

    public function __construct(private ClosedMonths $closed, private HotelOperations $hotel, private AuditTrail $audit) {}

    /** @return list<array<string, mixed>> the months with entries, newest first: result, status and who closed each */
    public function months(string $today): array
    {
        $first = substr((string) Db::val("SELECT MIN(entry_date) FROM fin_journal WHERE status = 'Posted'"), 0, 7) ?: substr($today, 0, 7);
        $from = max($first, date('Y-m', (int) strtotime(substr($today, 0, 7).'-01 -'.(self::SHOWN - 1).' months')));
        $totals = [];
        foreach (Db::all(
            "SELECT SUBSTR(j.entry_date, 1, 7) AS month, a.type, SUM(l.credit - l.debit) AS amount FROM fin_journal j
               JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
              WHERE j.status = 'Posted' AND a.type IN ('Revenue', 'Expense') AND j.entry_date >= ? GROUP BY SUBSTR(j.entry_date, 1, 7), a.type",
            ["$from-01"],
        ) as $row) {
            $totals[$row['month']][$row['type']] = round((float) $row['amount'], 2);
        }
        $last = array_column(Db::all(
            'SELECT c.month, c.action, c.note, c.done_at, u.username AS done_by_name FROM fin_month_closings c LEFT JOIN users u ON u.user_id = c.done_by
              WHERE c.closing_id IN (SELECT MAX(closing_id) FROM fin_month_closings GROUP BY month)',
        ), null, 'month');
        $through = $this->closed->through();
        $months = [];
        for ($month = substr($today, 0, 7); $month >= $from; $month = date('Y-m', (int) strtotime("$month-01 -1 month"))) {
            $end = self::end($month);
            $months[] = [
                'month' => $month,
                'status' => $through !== null && $end <= $through ? 'Closed' : ($end >= $today ? 'Current' : 'Open'),
                'latest_closed' => $end === $through,
                'revenue' => $totals[$month]['Revenue'] ?? 0.0,
                'expenses' => 0 - ($totals[$month]['Expense'] ?? 0),
                'last' => $last[$month] ?? null,
            ];
        }

        return $months;
    }

    /**
     * What stands in the way of closing a month, and what is worth a look first.
     *
     * @return array{month: string, blockers: list<array{text: string, url: ?string}>, warnings: list<array{text: string, url: ?string}>, earlier: int}
     */
    public function check(string $month, string $today): array
    {
        $end = self::end($month);
        $through = $this->closed->through();
        $blockers = [];
        $warnings = [];
        if ($end >= $today) {
            $blockers[] = ['text' => __('This month is not over yet.'), 'url' => null];
        }
        $drafts = (int) Db::val("SELECT COUNT(*) FROM fin_journal WHERE status = 'Draft' AND entry_date <= ?", [$end]);
        if ($drafts > 0) {
            $blockers[] = ['text' => __('Draft entries dated in or before this month: :count. Post or delete them.', ['count' => $drafts]), 'url' => '/fin/financials/ledger?tab=journal'];
        }
        $nights = $this->nightsNotCharged($end);
        if ($nights > 0) {
            $blockers[] = ['text' => __('Room nights of guests in house not charged yet: :count. Run the night audit for the last day of the month.', ['count' => $nights]), 'url' => '/core1/hotel/frontdesk?tab=audit'];
        }
        foreach (Db::all(
            "SELECT a.account_code, a.name FROM fin_accounts a WHERE a.is_cash = 1 AND a.account_code NOT IN ('1000', '1020')
                AND EXISTS (SELECT 1 FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id WHERE l.account_code = a.account_code AND j.status = 'Posted' AND j.entry_date <= ?)
                AND NOT EXISTS (SELECT 1 FROM fin_bank_statements s WHERE s.account_code = a.account_code AND s.status = 'Finished' AND s.date_to >= ?)
              ORDER BY a.account_code",
            [$end, $end],
        ) as $account) {
            $warnings[] = ['text' => __(':account is not matched with the bank up to the end of this month.', ['account' => $account['account_code'].' '.$account['name']]), 'url' => '/fin/financials/closing?tab=bank&account='.$account['account_code']];
        }
        $orders = (int) Db::val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open' AND opened_at < ?", [ClosedMonths::nextDay($end)]);
        if ($orders > 0) {
            $warnings[] = ['text' => __('Restaurant orders opened by then and still not paid: :count. Their sale will count on the day they are paid.', ['count' => $orders]), 'url' => '/core2/restaurant/pos'];
        }

        return ['month' => $month, 'blockers' => $blockers, 'warnings' => $warnings, 'earlier' => $this->openBefore($month, $through)];
    }

    public function close(string $month, string $note, string $userId, string $today): void
    {
        $end = self::end($month);
        Db::tx(function () use ($month, $end, $note, $userId, $today): void {
            $through = $this->lock();
            if ($through !== '' && $end <= $through) {
                throw new RuleViolation(__('This month is already closed.'));
            }
            $blockers = $this->check($month, $today)['blockers'];
            if ($blockers !== []) {
                throw new RuleViolation($blockers[0]['text']);
            }
            $this->save($month, 'Closed', $end, $note, $userId);
        });
        $this->audit->log('fin.month.close', ['month' => $month, 'note' => $note]);
    }

    /** Open the last closed month again, so a mistake can be corrected in it. */
    public function reopen(string $month, string $reason, string $userId): void
    {
        if (trim($reason) === '') {
            throw new RuleViolation(__('Write why the month is opened again.'), field: 'reason');
        }
        Db::tx(function () use ($month, $reason, $userId): void {
            if (self::end($month) !== $this->lock()) {
                throw new RuleViolation(__('Only the last closed month can be opened again.'));
            }
            $this->save($month, 'Reopened', date('Y-m-d', (int) strtotime("$month-01 -1 day")), $reason, $userId);
        });
        $this->audit->log('fin.month.reopen', ['month' => $month, 'reason' => $reason]);
    }

    private static function end(string $month): string
    {
        return date('Y-m-t', (int) strtotime("$month-01"));
    }

    /** The last closed day ('' when none), locked until the change is saved: postings in progress finish first. */
    private function lock(): string
    {
        LaravelDB::table('erp_settings')->insertOrIgnore(['setting_key' => ClosedMonths::SETTING, 'value' => '']);

        return (string) LaravelDB::table('erp_settings')->where('setting_key', ClosedMonths::SETTING)->lockForUpdate()->value('value');
    }

    private function save(string $month, string $action, string $through, string $note, string $userId): void
    {
        $result = array_column(Db::all(
            "SELECT a.type, SUM(l.credit - l.debit) AS amount FROM fin_journal j JOIN fin_journal_lines l ON l.entry_id = j.entry_id JOIN fin_accounts a ON a.account_code = l.account_code
              WHERE j.status = 'Posted' AND j.entry_date BETWEEN ? AND ? GROUP BY a.type",
            ["$month-01", self::end($month)],
        ), 'amount', 'type');
        LaravelDB::table('erp_settings')->where('setting_key', ClosedMonths::SETTING)->update(['value' => $through]);
        Db::exec('INSERT INTO fin_month_closings (month, action, note, revenue, expenses, done_by, done_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$month, $action, mb_substr(trim($note), 0, 255) ?: null, round((float) ($result['Revenue'] ?? 0), 2), round(-(float) ($result['Expense'] ?? 0), 2), $userId, date('Y-m-d H:i:s')]);
    }

    /** Room nights up to $end of guests still in house that are not on their bills. */
    private function nightsNotCharged(string $end): int
    {
        $missing = 0;
        foreach (Db::all(
            "SELECT r.arrival, r.departure, (SELECT COUNT(*) FROM hotel_folio_items f WHERE f.reservation_id = r.reservation_id AND f.source = 'Room night' AND f.source_id <= ?) AS posted
               FROM hotel_reservations r WHERE r.status = 'Checked in' AND r.arrival <= ?",
            [$end, $end],
        ) as $stay) {
            $due = $this->hotel->nights((string) $stay['arrival'], min((string) $stay['departure'], ClosedMonths::nextDay($end)));
            $missing += max(0, $due - (int) $stay['posted']);
        }

        return $missing;
    }

    /** How many earlier months with entries are still open, and would be closed together with this one. */
    private function openBefore(string $month, ?string $through): int
    {
        return (int) Db::val("SELECT COUNT(DISTINCT SUBSTR(entry_date, 1, 7)) FROM fin_journal WHERE status = 'Posted' AND entry_date < ? AND entry_date > ?", ["$month-01", $through ?? '1900-01-01']);
    }
}
