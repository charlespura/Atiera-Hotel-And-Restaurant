<?php

namespace Atiera\Fin\Financials;

use RuntimeException;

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

    /** An invoice with its customer. */
    public function invoice(string $invoiceId): ?array
    {
        return hr_one('SELECT i.*, c.name AS customer, c.code AS customer_code, c.tin AS customer_tin, c.address AS customer_address
                         FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id WHERE i.invoice_id = ?', [$invoiceId]);
    }

    /** Open balance of a customer's unpaid invoices. */
    public static function balance(string $customerId): float
    {
        return (float) hr_val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE customer_id = ? AND status IN ('Unpaid', 'Partially paid')", [$customerId]);
    }

    /** A posted number, or $default when it is not numeric (as hr_num). */
    private static function num(string $value, float $default = 0.0): float
    {
        return is_numeric($value) ? (float) $value : $default;
    }

    /** Adds a customer ($customerId '') or updates one ($in: CUSTOMER_FIELDS); returns its id. */
    public function saveCustomer(string $customerId, array $in): string
    {
        $id = $customerId;
        $name = mb_substr($in['name'], 0, 160);
        $oldCustomer = $id !== '' ? hr_one('SELECT customer_id, type FROM fin_customers WHERE customer_id = ?', [$id]) : null;
        $customerType = $in['type'];
        if ($name === '') {
            throw new RuntimeException('Enter the customer name.');
        }
        if (!hr_configurable_type_is_active('customer_type', $customerType) && (!$oldCustomer || $customerType !== $oldCustomer['type'])) {
            throw new RuntimeException('Choose an active customer type.');
        }
        if (hr_val('SELECT 1 FROM fin_customers WHERE name = ? AND customer_id <> ?', [$name, $id])) {
            throw new RuntimeException('A customer with that name already exists.');
        }
        if ($in['email'] !== '' && !filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }
        $values = [$name, $customerType, mb_substr($in['contact_person'], 0, 128) ?: null,
            $in['email'] ?: null, mb_substr($in['phone'], 0, 40) ?: null, mb_substr($in['address'], 0, 255) ?: null,
            preg_replace('/[^0-9-]/', '', $in['tin']) ?: null, max(0, self::num($in['credit_limit'])), max(0, min(180, (int) $in['terms_days'])), $in['is_active'] === '0' ? 0 : 1];
        if ($oldCustomer) {
            hr_exec('UPDATE fin_customers SET name = ?, type = ?, contact_person = ?, email = ?, phone = ?, address = ?, tin = ?, credit_limit = ?, terms_days = ?, is_active = ? WHERE customer_id = ?', [...$values, $id]);
        } else {
            $id = hr_uuid();
            hr_exec(
                'INSERT INTO fin_customers (name, type, contact_person, email, phone, address, tin, credit_limit, terms_days, is_active, customer_id, code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [...$values, $id, erp_next_no('CUS')]
            );
        }
        hr_audit('fin.customer.save', ['customer_id' => $id, 'name' => $name]);
        return $id;
    }

    /**
     * Records a sales invoice from up to 10 rows (description, account, department_id, amount before VAT; blank rows
     * are skipped). Returns [invoice id, invoice no, total, due date, the customer].
     */
    public function createInvoice(string $customerId, ?string $date, ?string $dueDate, string $description, array $rows, bool $withVat, array $me): array
    {
        $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ? AND is_active = 1', [$customerId]);
        $description = mb_substr($description, 0, 255);
        if (!$customer || !$date || $description === '') {
            throw new RuntimeException('Choose the customer, the invoice date and a description.');
        }
        $due = $dueDate ?: date('Y-m-d', strtotime($date . ' +' . (int) $customer['terms_days'] . ' days'));
        $revenue = array_column(fin_accounts(['Revenue']), 'account_code');
        $lines = [];
        foreach (array_slice($rows, 0, 10) as $row) {
            $amount = erp_number($row['amount']);
            if ($row['description'] === '' && !$amount) {
                continue;
            }
            if ($row['description'] === '' || $amount <= 0 || !in_array($row['account'], $revenue, true)) {
                throw new RuntimeException('Each line needs a description, a revenue account and an amount before VAT.');
            }
            $lines[] = [mb_substr($row['description'], 0, 255), $row['account'], $row['department_id'] ?: null, fin_round($amount)];
        }
        if (!$lines) {
            throw new RuntimeException('Add at least one line.');
        }
        $net = fin_round(array_sum(array_column($lines, 3)));
        $vat = fin_vat($net, $withVat);
        $total = fin_round($net + $vat);
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $customer, $date, $due, $description, $net, $vat, $total, $lines, $me) {
            $no = erp_next_no('SI');
            hr_exec(
                'INSERT INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, net_amount, vat_amount, total, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $customer['customer_id'], $date, $due, $description, $net, $vat, $total, $me['user_id']]
            );
            $journal = [fin_dr('1110', $total, null, $customer['name'])];
            foreach ($lines as $l) {
                hr_exec('INSERT INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES (?, ?, ?, ?, ?, ?)', [hr_uuid(), $id, ...$l]);
                $journal[] = fin_cr($l[1], $l[3], $l[2], $l[0]);
            }
            $journal[] = fin_cr('2200', $vat, null, 'Output VAT');
            fin_post('Sales invoice', $id, $date, "$no to " . $customer['name'] . ": $description", $journal, 'Posted', $me['user_id']);
            return $no;
        });
        hr_audit('fin.invoice.create', ['invoice_no' => $no, 'customer' => $customer['name'], 'total' => $total]);
        return [$id, $no, $total, $due, $customer];
    }

    /** Voids an unpaid manual invoice with a reason, reversing its entry. */
    public function voidInvoice(?array $invoice, string $reason): void
    {
        if (!$invoice || $invoice['status'] !== 'Unpaid' || (float) $invoice['paid_amount'] > 0) {
            throw new RuntimeException('Only an invoice with no payments can be voided.');
        }
        if ($invoice['source'] !== 'Manual') {
            throw new RuntimeException('This invoice came from ' . $invoice['source'] . '; its revenue was posted there. Correct it in that module (folio or banquet), not here.');
        }
        $reason = mb_substr($reason, 0, 200);
        if ($reason === '') {
            throw new RuntimeException('Write why the invoice is voided.');
        }
        erp_tx(static function () use ($invoice, $reason) {
            hr_exec("UPDATE fin_invoices SET status = 'Void' WHERE invoice_id = ?", [$invoice['invoice_id']]);
            $entry = hr_val("SELECT entry_id FROM fin_journal WHERE source = 'Sales invoice' AND source_id = ?", [$invoice['invoice_id']]);
            if ($entry) {
                fin_reverse($entry, date('Y-m-d'), 'Void ' . $invoice['invoice_no'] . ': ' . $reason);
            }
        });
        hr_audit('fin.invoice.void', ['invoice_no' => $invoice['invoice_no'], 'reason' => $reason]);
    }

    /**
     * Records money received as an official receipt, against an invoice or as an advance payment ($in: customer_id,
     * amount, received_date (a valid date or null), method, deposit_account, reference_no, notes). Returns
     * [receipt no, amount, the customer].
     */
    public function collect(?array $invoice, array $in, array $me): array
    {
        $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [$in['customer_id']]);
        $amount = fin_round(erp_number($in['amount']));
        $date = $in['received_date'] ?: date('Y-m-d');
        $method = in_array($in['method'], self::COLLECTION_METHODS, true) ? $in['method'] : 'Cash';
        $deposit = $in['deposit_account'] ?: ($method === 'Cash' ? '1000' : '1010');
        if ($invoice) {
            $customer = hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [$invoice['customer_id']]);
        }
        if (!$customer || $amount <= 0) {
            throw new RuntimeException('Choose the customer and enter the amount received.');
        }
        if ($date > date('Y-m-d')) {
            throw new RuntimeException('The date received cannot be in the future.');
        }
        if (!fin_is_cash_account($deposit)) {
            throw new RuntimeException('Choose the cash or bank account the money went into.');
        }
        if ($invoice && (!in_array($invoice['status'], ['Unpaid', 'Partially paid'], true) || $amount > fin_round($invoice['total'] - $invoice['paid_amount']) + 0.004)) {
            throw new RuntimeException('The amount is more than the invoice balance of ' . hr_money($invoice ? $invoice['total'] - $invoice['paid_amount'] : 0) . '.');
        }
        if ($method !== 'Cash' && $in['reference_no'] === '') {
            throw new RuntimeException('Enter the check, transfer or card reference number.');
        }
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $customer, $invoice, $amount, $date, $method, $deposit, $in, $me) {
            $no = erp_next_no('OR');
            hr_exec(
                'INSERT INTO fin_collections (collection_id, receipt_no, customer_id, invoice_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $customer['customer_id'], $invoice['invoice_id'] ?? null, $date, $amount, $method, mb_substr($in['reference_no'], 0, 64) ?: null, $deposit,
                 mb_substr($in['notes'], 0, 255) ?: null, $me['user_id']]
            );
            fin_post(
                'Collection',
                $id,
                $date,
                "$no from " . $customer['name'] . ($invoice ? ' for ' . $invoice['invoice_no'] : ' (advance payment)'),
                [fin_dr($deposit, $amount, null, $method), fin_cr($invoice ? '1110' : '2300', $amount, null, $customer['name'])],
                'Posted',
                $me['user_id']
            );
            if ($invoice) {
                hr_exec("UPDATE fin_invoices SET paid_amount = paid_amount + ?, status = IF(paid_amount + 0.004 >= total, 'Paid', 'Partially paid') WHERE invoice_id = ?", [$amount, $invoice['invoice_id']]);
            }
            return $no;
        });
        hr_audit('fin.collection.create', ['receipt_no' => $no, 'customer' => $customer['name'], 'amount' => $amount]);
        return [$no, $amount, $customer];
    }

    public function openInvoiceCount(): int
    {
        return (int) hr_val("SELECT COUNT(*) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid')");
    }

    /** Active customers: customer id => name. */
    public function activeCustomers(): array
    {
        return array_column(hr_all('SELECT customer_id, name FROM fin_customers WHERE is_active = 1 ORDER BY name'), 'name', 'customer_id');
    }

    public function customer(string $customerId): ?array
    {
        return hr_one('SELECT * FROM fin_customers WHERE customer_id = ?', [$customerId]);
    }
}
