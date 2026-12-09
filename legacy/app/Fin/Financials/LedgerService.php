<?php

namespace Atiera\Fin\Financials;

use RuntimeException;

/**
 * FIN General ledger: manual journal entries (prepared as Draft, posted by someone else, reversed once posted)
 * and the chart of accounts. System entries are written by fin_post() from the module that caused them.
 */
final class LedgerService
{
    /** Accounts the system posts to automatically: they can be renamed but not deactivated. */
    public const SYSTEM_ACCOUNTS = ['1000', '1010', '1110', '1200', '1210', '1220', '1230', '1300', '2000', '2010', '2110', '2120', '2130', '2140', '2150', '2160',
        '2200', '2300', '3000', '5000', '5010', '5100', '5105', '5140', '5200', '5210', '5300', '5310', '5500', '5900', '5910'];

    /** Where the event behind a system entry can be seen (null when there is no page for it). */
    public static function sourceUrl(array $entry): ?string
    {
        $id = (string) $entry['source_id'];
        return match ($entry['source']) {
            'Receiving' => erp_doc_url('receiving_reports', $id),
            'Supplier bill' => erp_doc_url('fin_bills', $id),
            'Payment' => erp_doc_url('fin_vouchers', $id),
            'Sales invoice', 'Invoice void' => erp_doc_url('fin_invoices', $id),
            'Reversal' => erp_doc_url('fin_journal', $id),
            'Payroll' => app_url('/hr4/payroll/periods.php?id=' . rawurlencode($id)),
            'Folio' => ($res = hr_val('SELECT reservation_id FROM hotel_folio_items WHERE item_id = ?', [$id])) ? erp_doc_url('hotel_reservations', (string) $res) : null,
            'Deposit applied', 'Cancellation fee', 'Refund' => hr_val('SELECT 1 FROM rest_events WHERE event_id = ?', [$id]) ? erp_doc_url('rest_events', $id) : erp_doc_url('hotel_reservations', $id),
            'POS sale', 'POS cost of sales' => erp_doc_url('rest_orders', $id),
            'Fuel' => erp_doc_url('fleet_fuel_logs', $id),
            'Final pay' => app_url('/hr4/separation/requests.php?id=' . rawurlencode($id)),
            default => null,
        };
    }

    /**
     * Saves a manual entry as Draft from up to 20 rows (account, department_id, debit, credit, memo; blank rows are
     * skipped) and tells those who can post it. Returns the entry id.
     */
    public function draft(?string $date, string $description, array $rows, array $me): string
    {
        $description = mb_substr($description, 0, 255);
        if (!$date || $description === '') {
            throw new RuntimeException('Enter the date and a description.');
        }
        $lines = [];
        foreach (array_slice($rows, 0, 20) as $row) {
            $debit = erp_number($row['debit']);
            $credit = erp_number($row['credit']);
            if ($row['account'] === '' && !$debit && !$credit) {
                continue;
            }
            if ($row['account'] === '' || ($debit > 0) === ($credit > 0)) {
                throw new RuntimeException('Each line needs an account and either a debit or a credit (not both).');
            }
            $lines[] = $debit > 0 ? fin_dr($row['account'], $debit, $row['department_id'] ?: null, $row['memo'] ?: null) : fin_cr($row['account'], $credit, $row['department_id'] ?: null, $row['memo'] ?: null);
        }
        if (count($lines) < 2) {
            throw new RuntimeException('A journal entry needs at least two lines.');
        }
        $id = fin_post('Manual', null, $date, $description, $lines, 'Draft', $me['user_id']);
        hr_audit('fin.journal.draft', ['entry_id' => $id, 'description' => $description]);
        hr_notify_permission('ledger.approve', null, 'fin_journal', $id, 'Journal entry to post', $me['name'] . " prepared a journal entry: $description.");
        return $id;
    }

    public function find(string $entryId): array
    {
        $entry = hr_one('SELECT * FROM fin_journal WHERE entry_id = ?', [$entryId]);
        if (!$entry) {
            throw new RuntimeException('Journal entry not found.');
        }
        return $entry;
    }

    /** Posts a Draft prepared by someone else. */
    public function post(array $entry, string $userId): void
    {
        if ($entry['status'] !== 'Draft') {
            throw new RuntimeException('Only a Draft can be posted.');
        }
        if ($entry['created_by'] === $userId) {
            throw new RuntimeException('You prepared this entry, so someone else must post it.');
        }
        hr_exec("UPDATE fin_journal SET status = 'Posted', approved_by = ?, posted_at = NOW() WHERE entry_id = ? AND status = 'Draft'", [$userId, $entry['entry_id']]);
        hr_audit('fin.journal.post', ['entry_no' => $entry['entry_no']]);
    }

    /** Deletes a Draft: its preparer, or someone who can post ($canPost). */
    public function deleteDraft(array $entry, string $userId, bool $canPost): void
    {
        if ($entry['status'] !== 'Draft' || ($entry['created_by'] !== $userId && !$canPost)) {
            throw new RuntimeException('Only the preparer or a poster can delete a Draft.');
        }
        hr_exec("DELETE FROM fin_journal WHERE entry_id = ? AND status = 'Draft'", [$entry['entry_id']]);
        hr_audit('fin.journal.delete_draft', ['entry_no' => $entry['entry_no']]);
    }

    /** Reverses a posted manual entry once (dated today); returns the reversing entry's id. */
    public function reverse(array $entry, string $reason): string
    {
        if ($entry['status'] !== 'Posted' || $entry['source'] !== 'Manual') {
            throw new RuntimeException('Only a posted manual entry can be reversed here. Correct system entries in the module that made them.');
        }
        if (hr_val("SELECT 1 FROM fin_journal WHERE source = 'Reversal' AND source_id = ?", [$entry['entry_id']])) {
            throw new RuntimeException('This entry was already reversed.');
        }
        $reversal = fin_reverse($entry['entry_id'], date('Y-m-d'), 'Reversal of ' . $entry['entry_no'] . ': ' . mb_substr($reason ?: $entry['description'], 0, 200));
        hr_audit('fin.journal.reverse', ['entry_no' => $entry['entry_no'], 'reason' => $reason]);
        return $reversal;
    }

    /**
     * Adds or updates an account ($in: account_code, name, type, is_cash, is_active, description). System accounts
     * stay active, and an account with entries keeps its type. Returns the code.
     */
    public function saveAccount(array $in): string
    {
        $code = preg_replace('/\D/', '', $in['account_code']);
        $name = mb_substr($in['name'], 0, 128);
        $type = in_array($in['type'], FIN_ACCOUNT_TYPES, true) ? $in['type'] : null;
        $existing = hr_one('SELECT * FROM fin_accounts WHERE account_code = ?', [$code]);
        if (strlen($code) < 4 || $name === '' || !$type) {
            throw new RuntimeException('Enter a code of at least 4 digits, a name and a type.');
        }
        $active = $in['is_active'] === '0' ? 0 : 1;
        if (!$active && in_array($code, self::SYSTEM_ACCOUNTS, true)) {
            throw new RuntimeException("The system posts to $code automatically, so it cannot be deactivated. You can rename it.");
        }
        if ($existing && $existing['type'] !== $type && hr_val('SELECT 1 FROM fin_journal_lines WHERE account_code = ? LIMIT 1', [$code])) {
            throw new RuntimeException('This account already has entries, so its type cannot change.');
        }
        hr_exec(
            'INSERT INTO fin_accounts (account_code, name, type, is_cash, is_active, description) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE name = VALUES(name), type = VALUES(type), is_cash = VALUES(is_cash), is_active = VALUES(is_active), description = VALUES(description)',
            [$code, $name, $type, $type === 'Asset' && $in['is_cash'] === '1' ? 1 : 0, $active, mb_substr($in['description'], 0, 255) ?: null]
        );
        hr_audit('fin.account.save', ['account_code' => $code, 'name' => $name]);
        return $code;
    }

    public function draftCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM fin_journal WHERE status = 'Draft'");
    }

    /** An entry with who prepared and who posted it. */
    public function entry(string $entryId): ?array
    {
        return hr_one('SELECT j.*, c.username AS preparer, a.username AS poster FROM fin_journal j LEFT JOIN users c ON c.user_id = j.created_by
                         LEFT JOIN users a ON a.user_id = j.approved_by WHERE j.entry_id = ?', [$entryId]);
    }
}
