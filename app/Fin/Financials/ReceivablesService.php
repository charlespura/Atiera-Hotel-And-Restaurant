<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

/**
 * FIN Receivables (city ledger): customers, sales invoices and collections (official receipts).
 *   invoice     Dr 1110 Accounts receivable (total)  Cr revenue accounts (by department)  Cr 2200 Output VAT
 *   collection  Dr cash/bank  Cr 1110 (against an invoice) or Cr 2300 Guest deposits (advance payment)
 *   void        reversing entry; only for unpaid manual invoices
 */
final class ReceivablesService
{
    public const COLLECTION_METHODS = ['Cash', 'Check', 'Bank transfer', 'Card', 'E-wallet'];

    public const CUSTOMER_FIELDS = ['name', 'type', 'contact_person', 'email', 'phone', 'address', 'tin', 'credit_limit', 'terms_days', 'is_active'];

    public function __construct(
        private JournalPoster $journal,
        private BudgetGuard $budgets,
        private PayablesService $payables,
        private AuditTrail $audit,
    ) {}

    /**
     * An invoice with its customer.
     *
     * @return array<string, mixed>|null
     */
    public function invoice(string $invoiceId): ?array
    {
        return Db::one('SELECT i.*, c.name AS customer, c.code AS customer_code, c.tin AS customer_tin, c.address AS customer_address
                          FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id WHERE i.invoice_id = ?', [$invoiceId]);
    }

    /** Open balance of a customer's unpaid invoices. */
    public static function balance(string $customerId): float
    {
        return (float) Db::val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE customer_id = ? AND status IN ('Unpaid', 'Partially paid')", [$customerId]);
    }

    /** A posted number, or $default when it is not numeric (as hr_num). */
    private static function num(string $value, float $default = 0.0): float
    {
        return is_numeric($value) ? (float) $value : $default;
    }

    /**
     * Adds a customer ($customerId '') or updates one ($in: CUSTOMER_FIELDS); returns its id.
     *
     * @param array<mixed> $in
     */
    public function saveCustomer(string $customerId, array $in): string
    {
        $in = array_map(static fn ($value): string => trim((string) $value), array_replace(array_fill_keys(self::CUSTOMER_FIELDS, ''), ['terms_days' => '30'], array_filter($in, static fn ($v) => $v !== null)));
        $id = $customerId;
        $name = mb_substr($in['name'], 0, 160);
        $oldCustomer = $id !== '' ? Db::one('SELECT customer_id, type FROM fin_customers WHERE customer_id = ?', [$id]) : null;
        $customerType = $in['type'];
        if ($name === '') {
            throw new RuleViolation(__('Enter the customer name.'));
        }
        if (! Lookups::typeIsActive('customer_type', $customerType) && (! $oldCustomer || $customerType !== $oldCustomer['type'])) {
            throw new RuleViolation(__('Choose an active customer type.'), field: 'type');
        }
        if (Db::val('SELECT 1 FROM fin_customers WHERE name = ? AND customer_id <> ?', [$name, $id])) {
            throw new RuleViolation(__('A customer with that name already exists.'), field: 'name');
        }
        if ($in['email'] !== '' && ! filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuleViolation(__('Enter a valid email address.'));
        }
        $values = [$name, $customerType, mb_substr($in['contact_person'], 0, 128) ?: null,
            $in['email'] ?: null, mb_substr($in['phone'], 0, 40) ?: null, mb_substr($in['address'], 0, 255) ?: null,
            preg_replace('/[^0-9-]/', '', $in['tin']) ?: null, max(0, self::num($in['credit_limit'])), max(0, min(180, (int) $in['terms_days'])), $in['is_active'] === '0' ? 0 : 1];
        if ($oldCustomer) {
            Db::exec('UPDATE fin_customers SET name = ?, type = ?, contact_person = ?, email = ?, phone = ?, address = ?, tin = ?, credit_limit = ?, terms_days = ?, is_active = ? WHERE customer_id = ?', [...$values, $id]);
        } else {
            $id = (string) Str::uuid();
            Db::exec(
                'INSERT INTO fin_customers (name, type, contact_person, email, phone, address, tin, credit_limit, terms_days, is_active, customer_id, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [...$values, $id, $this->budgets->nextNumber('CUS')],
            );
        }
        $this->audit->log('fin.customer.save', ['customer_id' => $id, 'name' => $name]);

        return $id;
    }

    /**
     * Records a sales invoice from up to 10 rows (description, account, department_id, amount before VAT; blank rows
     * are skipped). Returns [invoice id, invoice no, total, due date, the customer].
     *
     * @param array<string, string|null> $me
     * @param list<array<mixed>> $rows
     * @return array{string, mixed, float, string, array<string, mixed>}
     */
    public function createInvoice(string $customerId, ?string $date, ?string $dueDate, string $description, array $rows, bool $withVat, array $me): array
    {
        $customer = Db::one('SELECT * FROM fin_customers WHERE customer_id = ? AND is_active = 1', [$customerId]);
        $description = mb_substr($description, 0, 255);
        if (! $customer || ! $date || $description === '') {
            throw new RuleViolation(__('Choose the customer, the invoice date and a description.'));
        }
        $due = $dueDate ?: date('Y-m-d', (int) strtotime($date.' +'.(int) $customer['terms_days'].' days'));
        $revenue = array_column(Db::all("SELECT account_code FROM fin_accounts WHERE is_active = 1 AND type = 'Revenue'"), 'account_code');
        $lines = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $row = array_map(static fn ($value): string => is_string($value) ? trim($value) : '', array_replace(['description' => '', 'account' => '', 'department_id' => '', 'amount' => ''], (array) $row));
            $amount = PayablesService::number($row['amount']);
            if ($row['description'] === '' && ! $amount) {
                continue;
            }
            if ($row['description'] === '' || $amount <= 0 || ! in_array($row['account'], $revenue, true)) {
                throw new RuleViolation(__('Each line needs a description, a revenue account and an amount before VAT.'));
            }
            $lines[] = [mb_substr($row['description'], 0, 255), $row['account'], $row['department_id'] ?: null, JournalPoster::round($amount)];
        }
        if (! $lines) {
            throw new RuleViolation(__('Add at least one line.'), field: 'lines');
        }
        $net = JournalPoster::round(array_sum(array_column($lines, 3)));
        $vat = $this->payables->vat($net, $withVat);
        $total = JournalPoster::round($net + $vat);
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $customer, $date, $due, $description, $net, $vat, $total, $lines, $me): string {
            $no = $this->budgets->nextNumber('SI');
            Db::exec(
                'INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, net_amount, vat_amount, total, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $customer['customer_id'], $date, $due, $description, $net, $vat, $total, $me['user_id']],
            );
            $journal = [JournalPoster::debit('1110', $total, null, $customer['name'])];
            foreach ($lines as $l) {
                Db::exec('INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)', [(string) Str::uuid(), $id, ...$l]);
                $journal[] = JournalPoster::credit($l[1], $l[3], $l[2], $l[0]);
            }
            $journal[] = JournalPoster::credit('2200', $vat, null, 'Output VAT');
            $this->journal->post('Sales invoice', $id, $date, "$no to ".$customer['name'].": $description", $journal, 'Posted', $me['user_id']);

            return $no;
        });
        $this->audit->log('fin.invoice.create', ['invoice_no' => $no, 'customer' => $customer['name'], 'total' => $total]);

        return [$id, $no, $total, $due, $customer];
    }

    /**
     * Voids an unpaid manual invoice with a reason, reversing its entry.
     *
     * @param array<string, mixed>|null $invoice
     */
    public function voidInvoice(?array $invoice, string $reason): void
    {
        if (! $invoice || $invoice['status'] !== 'Unpaid' || (float) $invoice['paid_amount'] > 0) {
            throw new RuleViolation(__('Only an invoice with no payments can be voided.'));
        }
        if ($invoice['source'] !== 'Manual') {
            throw new RuleViolation(__('This invoice came from :value1; its revenue was posted there. Correct it in that module (folio or banquet), not here.', ['value1' => $invoice['source']]));
        }
        $reason = mb_substr($reason, 0, 200);
        if ($reason === '') {
            throw new RuleViolation(__('Write why the invoice is voided.'));
        }
        Db::tx(function () use ($invoice, $reason): void {
            Db::exec("UPDATE fin_invoices SET status = 'Void' WHERE invoice_id = ?", [$invoice['invoice_id']]);
            $entry = Db::val("SELECT entry_id FROM fin_journal WHERE source = 'Sales invoice' AND source_id = ?", [$invoice['invoice_id']]);
            if ($entry) {
                $this->journal->reverse($entry, date('Y-m-d'), 'Void '.$invoice['invoice_no'].': '.$reason);
            }
        });
        $this->audit->log('fin.invoice.void', ['invoice_no' => $invoice['invoice_no'], 'reason' => $reason]);
    }

    /**
     * Records money received as an official receipt, against an invoice or as an advance payment ($in: customer_id,
     * amount, received_date (a valid date or null), method, deposit_account, reference_no, notes). Returns
     * [receipt no, amount, the customer].
     *
     * @param array<string, mixed>|null $invoice
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     * @return array{mixed, float, array<string, mixed>}
     */
    public function collect(?array $invoice, array $in, array $me): array
    {
        $in = array_replace(['customer_id' => '', 'amount' => '', 'received_date' => null, 'method' => '', 'deposit_account' => '', 'reference_no' => '', 'notes' => ''], $in);
        foreach (['customer_id', 'amount', 'method', 'deposit_account', 'reference_no', 'notes'] as $key) {
            $in[$key] = trim((string) $in[$key]);
        }
        $customer = Db::one('SELECT * FROM fin_customers WHERE customer_id = ?', [$in['customer_id']]);
        $amount = JournalPoster::round(PayablesService::number($in['amount']));
        $date = $in['received_date'] ?: date('Y-m-d');
        $method = in_array($in['method'], self::COLLECTION_METHODS, true) ? $in['method'] : 'Cash';
        $deposit = $in['deposit_account'] ?: ($method === 'Cash' ? '1000' : '1010');
        if ($invoice) {
            $customer = Db::one('SELECT * FROM fin_customers WHERE customer_id = ?', [$invoice['customer_id']]);
        }
        if (! $customer || $amount <= 0) {
            throw new RuleViolation(__('Choose the customer and enter the amount received.'));
        }
        if ($date > date('Y-m-d')) {
            throw new RuleViolation(__('The date received cannot be in the future.'));
        }
        if (! VoucherRelease::isCashAccount($deposit)) {
            throw new RuleViolation(__('Choose the cash or bank account the money went into.'), field: 'deposit_account');
        }
        if ($invoice && (! in_array($invoice['status'], ['Unpaid', 'Partially paid'], true) || $amount > JournalPoster::round($invoice['total'] - $invoice['paid_amount']) + 0.004)) {
            throw new RuleViolation(__('The amount is more than the invoice balance of :value1.', ['value1' => Format::money($invoice['total'] - $invoice['paid_amount'])]), field: 'amount');
        }
        if ($method !== 'Cash' && $in['reference_no'] === '') {
            throw new RuleViolation(__('Enter the check, transfer or card reference number.'));
        }
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $customer, $invoice, $amount, $date, $method, $deposit, $in, $me): string {
            if ($invoice) {
                // Read the invoice again under a lock: two clicks (or two cashiers) carry the invoice as the page loaded it,
                // so without this both receipts pass the balance check above and the invoice is paid twice.
                $now = (array) LaravelDB::table('fin_invoices')->where('invoice_id', $invoice['invoice_id'])->lockForUpdate()->first();
                $open = JournalPoster::round((float) ($now['total'] ?? 0) - (float) ($now['paid_amount'] ?? 0));
                if (! in_array($now['status'] ?? '', ['Unpaid', 'Partially paid'], true) || $amount > $open + 0.004) {
                    throw new RuleViolation((($open > 0 ? __('The amount is more than the invoice balance of :value1.', ['value1' => Format::money($open)]) : __('This invoice is already paid.'))));
                }
            }
            $no = $this->budgets->nextNumber('OR');
            Db::exec(
                'INSERT INTO fin_collections (collection_id, receipt_no, customer_id, invoice_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $customer['customer_id'], $invoice['invoice_id'] ?? null, $date, $amount, $method, mb_substr($in['reference_no'], 0, 64) ?: null, $deposit,
                    mb_substr($in['notes'], 0, 255) ?: null, $me['user_id']],
            );
            $this->journal->post(
                'Collection',
                $id,
                $date,
                "$no from ".$customer['name'].($invoice ? ' for '.$invoice['invoice_no'] : ' (advance payment)'),
                [JournalPoster::debit($deposit, $amount, null, $method), JournalPoster::credit($invoice ? '1110' : '2300', $amount, null, $customer['name'])],
                'Posted',
                $me['user_id'],
            );
            if ($invoice) {
                // Status first, from the amount paid before this receipt: MariaDB reads paid_amount after it is changed on the
                // left of a SET.
                Db::exec(
                    "UPDATE fin_invoices SET status = CASE WHEN paid_amount + ? + 0.004 >= total THEN 'Paid' ELSE 'Partially paid' END, paid_amount = paid_amount + ? WHERE invoice_id = ?",
                    [$amount, $amount, $invoice['invoice_id']],
                );
            }

            return $no;
        });
        $this->audit->log('fin.collection.create', ['receipt_no' => $no, 'customer' => $customer['name'], 'amount' => $amount]);

        return [$no, $amount, $customer];
    }

    public function openInvoiceCount(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid')");
    }

    /**
     * Active customers as select options.
     *
     * @return list<array<string, mixed>>
     */
    public function activeCustomers(): array
    {
        return array_map(static fn (array $c): array => ['value' => $c['customer_id'], 'label' => $c['name']],
            Db::all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'));
    }

    /** @return array<string, mixed>|null */
    public function customer(string $customerId): ?array
    {
        return Db::one('SELECT * FROM fin_customers WHERE customer_id = ?', [$customerId]);
    }
}
