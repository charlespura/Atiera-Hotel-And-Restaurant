<?php

namespace App\Fin\Financials;

use App\Support\Db;

/** The lists the FIN Receivables page reads. Saving and checking stay in ReceivablesService. */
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

    /** @return array<int, array<string, mixed>> every receipt, newest first */
    public function collections(): array
    {
        return Db::all('SELECT c.collection_id, c.receipt_no, c.received_date, c.amount, c.method, c.reference_no, c.invoice_id, cu.name AS customer, i.invoice_no, u.username
                          FROM fin_collections c JOIN fin_customers cu ON cu.customer_id = c.customer_id
                          LEFT JOIN fin_invoices i ON i.invoice_id = c.invoice_id LEFT JOIN users u ON u.user_id = c.received_by ORDER BY c.created_at DESC');
    }

    /** @return array<int, array<string, mixed>> a customer's invoices that are not void */
    public function customerInvoices(string $customerId): array
    {
        return Db::all("SELECT invoice_id, invoice_no, description, due_date, total, paid_amount, status FROM fin_invoices WHERE customer_id = ? AND status <> 'Void' ORDER BY invoice_date DESC", [$customerId]);
    }

    /** @return array<int, array<string, mixed>> every customer with what it still owes */
    public function customersWithBalance(): array
    {
        return Db::all("SELECT c.*, (SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices i WHERE i.customer_id = c.customer_id AND i.status IN ('Unpaid', 'Partially paid')) AS balance
                          FROM fin_customers c ORDER BY c.is_active DESC, c.name");
    }

    /**
     * Invoices in one status, or with no status the open ones and those from the last 60 days.
     *
     * @return array<int, array<string, mixed>>
     */
    public function invoices(string $status): array
    {
        return Db::all('SELECT i.invoice_id, i.invoice_no, i.invoice_date, i.description, i.due_date, i.total, i.paid_amount, i.status, c.name AS customer
                          FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id'
            .($status !== '' ? ' WHERE i.status = ?' : " WHERE i.status IN ('Unpaid', 'Partially paid') OR i.invoice_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)")
            .' ORDER BY i.invoice_date DESC, i.invoice_no DESC', $status !== '' ? [$status] : []);
    }
}
