<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;

/**
 * FIN General ledger: manual journal entries (prepared as Draft, posted by someone else, reversed once posted)
 * and the chart of accounts. System entries are written by JournalPoster from the module that caused them.
 */
final class LedgerService
{
    public const ACCOUNT_TYPES = ['Asset', 'Liability', 'Equity', 'Revenue', 'Expense'];

    /** Accounts the system posts to automatically: they can be renamed but not deactivated. */
    public const SYSTEM_ACCOUNTS = ['1000', '1010', '1110', '1200', '1210', '1220', '1230', '1300', '2000', '2010', '2110', '2120', '2130', '2140', '2150', '2160',
        '2170', '2200', '2300', '3000', '4000', '4100', '4110', '4300', '4800', '4900', '5000', '5010', '5100', '5105', '5140', '5200', '5210', '5300', '5310', '5500', '5900', '5910'];

    public function __construct(private JournalPoster $journal, private AuditTrail $audit, private Notifier $notifier, private ClosedMonths $months) {}

    /** erp_doc_url(): the page of a LOG1, FIN, CORE or LOG2 document. */
    public static function docUrl(string $type, string $id): string
    {
        $path = match ($type) {
            'purchase_requests' => '/log1/logistics/requests.php?id=',
            'purchase_orders' => '/log1/logistics/orders.php?id=',
            'receiving_reports' => '/log1/logistics/orders.php?rr=',
            'stock_requests' => '/log1/logistics/inventory.php?tab=requests&id=',
            'maintenance_orders' => '/log1/logistics/assets.php?tab=maintenance&id=',
            'suppliers' => '/log1/logistics/suppliers.php?id=',
            'fin_bills' => '/fin/financials/payables.php?tab=bills&id=',
            'fin_vouchers' => '/fin/financials/payables.php?voucher=',
            'fin_invoices' => '/fin/financials/receivables.php?id=',
            'fin_journal' => '/fin/financials/ledger.php?id=',
            'hotel_reservations' => '/core1/hotel/reservations.php?id=',
            'rest_events' => '/core2/restaurant/banquets.php?id=',
            'rest_orders' => '/core2/restaurant/orders.php?id=',
            'fleet_trips' => '/log2/fleet/trips.php?id=',
            'fleet_fuel_logs' => '/log2/fleet/costs.php?tab=fuel&id=',
            default => null,
        };

        return $path === null ? '#' : $path.rawurlencode($id);
    }

    /**
     * Where the event behind a system entry can be seen (null when there is no page for it).
     *
     * @param array<string, mixed> $entry
     */
    public static function sourceUrl(array $entry): ?string
    {
        $id = (string) $entry['source_id'];

        return match ($entry['source']) {
            'Receiving' => self::docUrl('receiving_reports', $id),
            'Supplier bill' => self::docUrl('fin_bills', $id),
            'Payment' => self::docUrl('fin_vouchers', $id),
            'Sales invoice', 'Invoice void' => self::docUrl('fin_invoices', $id),
            'Reversal' => self::docUrl('fin_journal', $id),
            'Payroll' => '/hr4/payroll/periods.php?id='.rawurlencode($id),
            'Folio' => ($res = Db::val('SELECT reservation_id FROM hotel_folio_items WHERE item_id = ?', [$id])) ? self::docUrl('hotel_reservations', (string) $res) : null,
            'Deposit applied', 'Cancellation fee', 'Refund' => Db::val('SELECT 1 FROM rest_events WHERE event_id = ?', [$id]) ? self::docUrl('rest_events', $id) : self::docUrl('hotel_reservations', $id),
            'POS sale', 'POS cost of sales' => self::docUrl('rest_orders', $id),
            'Fuel' => self::docUrl('fleet_fuel_logs', $id),
            'Final pay' => '/hr4/separation/requests.php?id='.rawurlencode($id),
            'Bank line' => ($statement = Db::val('SELECT statement_id FROM fin_bank_lines WHERE bank_line_id = ?', [$id])) ? '/fin/financials/closing?tab=bank&id='.rawurlencode((string) $statement) : null,
            default => null,
        };
    }

    /**
     * Saves a manual entry as Draft from up to 20 rows (account, department_id, debit, credit, memo; blank rows are
     * skipped) and tells those who can post it. Returns the entry id.
     *
     * @param array<string, string|null> $me
     * @param list<array<mixed>> $rows
     */
    public function draft(?string $date, string $description, array $rows, array $me): string
    {
        $description = mb_substr($description, 0, 255);
        if (! $date || $description === '') {
            throw new RuleViolation(__('Enter the date and a description.'));
        }
        $number = static fn ($value): float => is_numeric($value) && (float) $value > 0 ? (float) $value : 0.0;
        $lines = [];
        foreach (array_slice($rows, 0, 20) as $index => $row) {
            $row = array_map(static fn ($value): string => is_scalar($value) ? trim((string) $value) : '', array_replace(['account' => '', 'department_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''], (array) $row));
            if (implode('', $row) === '') {
                continue;
            }
            $debit = $number($row['debit']);
            $credit = $number($row['credit']);
            if ($row['account'] === '' && ! $debit && ! $credit) {
                continue;
            }
            if ($row['account'] === '' || ($debit > 0) === ($credit > 0)) {
                throw new RuleViolation(__('Each line needs an account and either a debit or a credit (not both).'), field: 'lines.'.$index.'.debit');
            }
            $lines[] = $debit > 0
                ? JournalPoster::debit($row['account'], $debit, $row['department_id'] ?: null, $row['memo'] ?: null)
                : JournalPoster::credit($row['account'], $credit, $row['department_id'] ?: null, $row['memo'] ?: null);
        }
        if (count($lines) < 2) {
            throw new RuleViolation(__('A journal entry needs at least two lines.'), field: 'lines');
        }
        $id = $this->journal->post('Manual', null, $date, $description, $lines, 'Draft', $me['user_id']);
        $this->audit->log('fin.journal.draft', ['entry_id' => $id, 'description' => $description]);
        $this->notifier->permission('ledger.approve', null, 'fin_journal', $id, 'Journal entry to post', $me['name']." prepared a journal entry: $description.");

        return $id;
    }

    /** @return array<string, mixed> */
    public function find(string $entryId): array
    {
        return Db::one('SELECT * FROM fin_journal WHERE entry_id = ?', [$entryId]) ?? throw new RuleViolation(__('Journal entry not found.'));
    }

    /**
     * Posts a Draft prepared by someone else.
     *
     * @param array<string, mixed> $entry
     */
    public function post(array $entry, string $userId): void
    {
        if ($entry['status'] !== 'Draft') {
            throw new RuleViolation(__('Only a Draft can be posted.'));
        }
        if ($entry['created_by'] === $userId) {
            throw new RuleViolation(__('You prepared this entry, so someone else must post it.'));
        }
        Db::tx(function () use ($entry, $userId): void {
            $closed = $this->months->through();
            if ($closed !== null && (string) $entry['entry_date'] <= $closed) {
                throw new RuleViolation(__('The books are closed up to :closed. Delete this draft and prepare it again with a date from :open.', ['closed' => Format::date($closed), 'open' => Format::date(ClosedMonths::nextDay($closed))]));
            }
            Db::exec("UPDATE fin_journal SET status = 'Posted', approved_by = ?, posted_at = ? WHERE entry_id = ? AND status = 'Draft'", [$userId, date('Y-m-d H:i:s'), $entry['entry_id']]);
        });
        $this->audit->log('fin.journal.post', ['entry_no' => $entry['entry_no']]);
    }

    /**
     * Deletes a Draft: its preparer, or someone who can post ($canPost).
     *
     * @param array<string, mixed> $entry
     */
    public function deleteDraft(array $entry, string $userId, bool $canPost): void
    {
        if ($entry['status'] !== 'Draft' || ($entry['created_by'] !== $userId && ! $canPost)) {
            throw new RuleViolation(__('Only the preparer or a poster can delete a Draft.'));
        }
        Db::tx(static function () use ($entry): void {
            Db::exec('DELETE FROM fin_journal_lines WHERE entry_id = ?', [$entry['entry_id']]);
            Db::exec("DELETE FROM fin_journal WHERE entry_id = ? AND status = 'Draft'", [$entry['entry_id']]);
        });
        $this->audit->log('fin.journal.delete_draft', ['entry_no' => $entry['entry_no']]);
    }

    /**
     * Reverses a posted manual entry once (dated today); returns the reversing entry's id.
     *
     * @param array<string, mixed> $entry
     */
    public function reverse(array $entry, string $reason): string
    {
        if ($entry['status'] !== 'Posted' || ! in_array($entry['source'], ['Manual', 'Bank line'], true)) {
            throw new RuleViolation(__('Only a posted manual entry can be reversed here. Correct system entries in the module that made them.'));
        }
        if (Db::val("SELECT 1 FROM fin_journal WHERE source = 'Reversal' AND source_id = ?", [$entry['entry_id']])) {
            throw new RuleViolation(__('This entry was already reversed.'));
        }
        $reversal = $this->journal->reverse($entry['entry_id'], date('Y-m-d'), 'Reversal of '.$entry['entry_no'].': '.mb_substr($reason ?: $entry['description'], 0, 200));
        $this->audit->log('fin.journal.reverse', ['entry_no' => $entry['entry_no'], 'reason' => $reason]);

        return $reversal;
    }

    /**
     * Adds or updates an account. System accounts stay active, and an account with entries keeps its type. Returns the code.
     *
     * @param array<mixed> $in
     */
    public function saveAccount(array $in): string
    {
        $in = array_map(static fn ($value): string => trim((string) $value), array_replace(['account_code' => '', 'name' => '', 'type' => '', 'is_cash' => '', 'is_active' => '', 'description' => ''], $in));
        $code = (string) preg_replace('/\D/', '', $in['account_code']);
        $name = mb_substr($in['name'], 0, 128);
        $type = in_array($in['type'], self::ACCOUNT_TYPES, true) ? $in['type'] : null;
        $existing = Db::one('SELECT * FROM fin_accounts WHERE account_code = ?', [$code]);
        if (strlen($code) < 4 || $name === '' || ! $type) {
            throw new RuleViolation(__('Enter a code of at least 4 digits, a name and a type.'));
        }
        $active = $in['is_active'] === '0' ? 0 : 1;
        if (! $active && in_array($code, self::SYSTEM_ACCOUNTS, true)) {
            throw new RuleViolation(__('The system posts to :value1 automatically, so it cannot be deactivated. You can rename it.', ['value1' => $code]));
        }
        if ($existing && $existing['type'] !== $type && Db::val('SELECT 1 FROM fin_journal_lines WHERE account_code = ? LIMIT 1', [$code])) {
            throw new RuleViolation(__('This account already has entries, so its type cannot change.'));
        }
        $values = [$name, $type, $type === 'Asset' && $in['is_cash'] === '1' ? 1 : 0, $active, mb_substr($in['description'], 0, 255) ?: null, $code];
        if ($existing) {
            Db::exec('UPDATE fin_accounts SET name = ?, type = ?, is_cash = ?, is_active = ?, description = ? WHERE account_code = ?', $values);
        } else {
            Db::exec('INSERT INTO fin_accounts (name, type, is_cash, is_active, description, account_code) VALUES (?, ?, ?, ?, ?, ?)', $values);
        }
        $this->audit->log('fin.account.save', ['account_code' => $code, 'name' => $name]);

        return $code;
    }

    public function draftCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM fin_journal WHERE status = 'Draft'");
    }

    /**
     * An entry with who prepared and who posted it.
     *
     * @return array<string, mixed>|null
     */
    public function entry(string $entryId): ?array
    {
        return Db::one('SELECT j.*, c.username AS preparer, a.username AS poster FROM fin_journal j LEFT JOIN users c ON c.user_id = j.created_by
                          LEFT JOIN users a ON a.user_id = j.approved_by WHERE j.entry_id = ?', [$entryId]);
    }

    /** Debit minus credit of posted lines up to a date, for one account. */
    public function balance(string $account, ?string $asOf = null): float
    {
        $sql = "SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id WHERE j.status = 'Posted' AND l.account_code = ?";
        $params = [$account];
        if ($asOf) {
            $sql .= ' AND j.entry_date <= ?';
            $params[] = $asOf;
        }

        return round((float) Db::val($sql, $params), 2);
    }

    /** @return list<array<string, mixed>> */
    public static function accounts(bool $activeOnly = true): array
    {
        return Db::all('SELECT * FROM fin_accounts'.($activeOnly ? ' WHERE is_active = 1' : '').' ORDER BY account_code');
    }
}
