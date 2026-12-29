<?php

namespace App\Fin\Financials;

use App\Support\Db;
use App\Support\ListPage;

/**
 * The lists the FIN Receivables page reads. Saving and checking stay in ReceivablesService.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class ReceivablesQueries
{
    /** @return array<int, array<string, mixed>> active cash and bank accounts */
    public function cashAccounts(): array
    {
        return Db::all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code');
    }

    /** @return array<int, array<string, mixed>> active revenue accounts, for invoice lines */
    public function revenueAccounts(): array
    {
        return Db::all("SELECT account_code, name FROM fin_accounts WHERE is_active = 1 AND type = 'Revenue' ORDER BY account_code");
    }

    /** @return array<int, array<string, mixed>> an invoice's lines with account and department names */
    public function invoiceLines(string $invoiceId): array
    {
        return Db::all('SELECT l.line_id, l.description, l.account_code, a.name AS account_name, d.name AS department_name, l.amount FROM fin_invoice_lines l
                          LEFT JOIN fin_accounts a ON a.account_code = l.account_code LEFT JOIN departments d ON d.department_id = l.department_id WHERE l.invoice_id = ?', [$invoiceId]);
    }

    /** @return array<int, array<string, mixed>> receipts recorded against one invoice */
    public function invoiceCollections(string $invoiceId): array
    {
        return Db::all('SELECT collection_id, receipt_no, amount, received_date, method, reference_no FROM fin_collections WHERE invoice_id = ? ORDER BY received_date', [$invoiceId]);
    }

    /**
     * One page of the receipts, newest first, with a search on the receipt, customer, invoice or reference.
     *
     * @return Listed
     */
    public function collections(ListPage $list): array
    {
        return $list->read(
            'c.collection_id, c.receipt_no, c.received_date, c.amount, c.method, c.reference_no, c.invoice_id, cu.name AS customer, i.invoice_no,
             (SELECT u.username FROM users u WHERE u.user_id = c.received_by) AS username',
            'fin_collections c JOIN fin_customers cu ON cu.customer_id = c.customer_id LEFT JOIN fin_invoices i ON i.invoice_id = c.invoice_id',
            '1 = 1', [], 'c.created_at DESC, c.receipt_no DESC', ['c.receipt_no', 'cu.name', 'i.invoice_no', 'c.reference_no'],
        );
    }

    /** @return array<int, array<string, mixed>> a customer's invoices that are not void */
    public function customerInvoices(string $customerId): array
    {
        return Db::all("SELECT invoice_id, invoice_no, description, due_date, total, paid_amount, status FROM fin_invoices WHERE customer_id = ? AND status <> 'Void' ORDER BY invoice_date DESC", [$customerId]);
    }

    /**
     * One page of the customers with what each still owes, active ones first, with a search on name, code, contact or type.
     *
     * @return Listed
     */
    public function customersWithBalance(ListPage $list): array
    {
        return $list->read(
            "c.*, (SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices i WHERE i.customer_id = c.customer_id AND i.status IN ('Unpaid', 'Partially paid')) AS balance",
            'fin_customers c', '1 = 1', [], 'c.is_active DESC, c.name', ['c.name', 'c.code', 'c.contact_person', 'c.type'],
        );
    }

    /**
     * One page of the invoices in one status, or with no status the open ones and those from the last 60 days, with a
     * search on number, description or customer.
     *
     * @return Listed
     */
    public function invoices(string $status, ListPage $list): array
    {
        return $list->read(
            'i.invoice_id, i.invoice_no, i.invoice_date, i.description, i.due_date, i.total, i.paid_amount, i.status, c.name AS customer',
            'fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id',
            $status !== '' ? 'i.status = ?' : "(i.status IN ('Unpaid', 'Partially paid') OR i.invoice_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY))",
            $status !== '' ? [$status] : [], 'i.invoice_date DESC, i.invoice_no DESC', ['i.invoice_no', 'i.description', 'c.name'],
        );
    }
}
