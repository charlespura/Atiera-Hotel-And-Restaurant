<?php

namespace App\Fin\Financials;

use App\Support\Db;
use App\Support\ListPage;

/**
 * The lists the FIN Payables page reads. Saving, approving and releasing stay in PayablesService and VoucherRelease.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class PayablesQueries
{
    /** @return array<int, array<string, mixed>> active cash and bank accounts */
    public function cashAccounts(): array
    {
        return Db::all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code');
    }

    public function accountName(string $accountCode): ?string
    {
        $name = Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$accountCode]);

        return $name === null ? null : (string) $name;
    }

    /** @return array<int, array<string, mixed>> the voucher's payment entry and the entry of what it pays */
    public function voucherEntries(string $voucherId, string $sourceId): array
    {
        return Db::all("SELECT entry_id, entry_no, description FROM fin_journal WHERE (source = 'Payment' AND source_id = ?) OR (source IN ('Payroll', 'Claim', 'Final pay', 'Supplier bill') AND source_id = ?)", [$voucherId, $sourceId]);
    }

    /** @return array<int, array<string, mixed>> purchase orders with deliveries that have no supplier bill yet */
    public function unbilledDeliveries(): array
    {
        return Db::all('SELECT po.po_id, po.po_no, s.name AS supplier, SUM(rr.total_value) AS value, COUNT(*) AS deliveries FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id
                          JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE rr.bill_id IS NULL GROUP BY po.po_id, po.po_no, s.name ORDER BY MIN(rr.received_date)');
    }

    /** @return ?array<string, mixed> a purchase order with whether its supplier charges VAT */
    public function purchaseOrder(string $poId): ?array
    {
        return Db::one('SELECT po.po_id, s.vat_registered FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.po_id = ?', [$poId]);
    }

    /** Value of a purchase order's deliveries that have no bill yet. */
    public function unbilledValue(string $poId): float
    {
        return (float) Db::val('SELECT COALESCE(SUM(total_value), 0) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$poId]);
    }

    /**
     * One page of the supplier bills with their voucher status: open ones first by due date, then the newest.
     *
     * @return Listed
     */
    public function bills(ListPage $list): array
    {
        return $list->read(
            "b.bill_id, b.bill_no, b.supplier_invoice_no, b.match_status, b.due_date, b.gross_amount, b.ewt_amount, b.status, s.name AS supplier,
             (SELECT status FROM fin_vouchers v WHERE v.source_type = 'fin_bills' AND v.source_id = b.bill_id) AS voucher_status",
            'fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id',
            '1 = 1', [],
            "CASE WHEN b.status = 'Open' THEN 0 ELSE 1 END, CASE WHEN b.status = 'Open' THEN b.due_date END, b.due_date DESC, b.bill_no DESC",
            ['b.bill_no', 'b.supplier_invoice_no', 's.name', 'b.match_status', 'b.status'],
        );
    }

    /** @return array<int, array<string, mixed>> suppliers that are not blacklisted */
    public function suppliers(): array
    {
        return Db::all("SELECT supplier_id, name, category FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name");
    }

    /** @return array<int, array<string, mixed>> active expense and asset accounts, for a direct bill */
    public function expenseAccounts(): array
    {
        return Db::all("SELECT account_code, name FROM fin_accounts WHERE is_active = 1 AND type IN ('Expense', 'Asset') ORDER BY account_code");
    }

    /** @return array<int, array<string, mixed>> HR2 training sessions with a cost and no trainer's bill yet */
    public function unbilledTrainingSessions(): array
    {
        return Db::all("SELECT s.session_id, s.title, s.starts_at, s.estimated_cost FROM training_sessions s
                         WHERE s.estimated_cost > 0 AND s.status <> 'Cancelled' AND NOT EXISTS (SELECT 1 FROM fin_bills b WHERE b.training_session_id = s.session_id AND b.status <> 'Void') ORDER BY s.starts_at DESC");
    }

    /** @return array<int, array<string, mixed>> vouchers waiting for a first or second approval, second approvals first */
    public function pendingVouchers(): array
    {
        return Db::all("SELECT * FROM fin_vouchers WHERE status IN ('Pending approval', 'Pending 2nd approval') ORDER BY CASE WHEN status = 'Pending 2nd approval' THEN 0 ELSE 1 END, created_at");
    }

    /** @return array<int, array<string, mixed>> approved vouchers waiting to be paid, payroll first */
    public function approvedVouchers(): array
    {
        return Db::all("SELECT * FROM fin_vouchers WHERE status = 'Approved'
                         ORDER BY CASE payee_type WHEN 'Payroll' THEN 1 WHEN 'Final pay' THEN 2 WHEN 'Employee claim' THEN 3 WHEN 'Supplier' THEN 4 ELSE 0 END, created_at");
    }

    /**
     * One page of the released and rejected vouchers, newest first.
     *
     * @return Listed
     */
    public function pastVouchers(ListPage $list): array
    {
        return $list->read(
            '*', 'fin_vouchers', "status IN ('Released', 'Rejected')", [], 'COALESCE(released_at, created_at) DESC, voucher_no DESC',
            ['voucher_no', 'payee_name', 'payee_type', 'description', 'reference_no', 'method', 'status'],
        );
    }
}
