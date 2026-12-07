<?php

namespace Atiera\Fin\Financials;

use RuntimeException;

/**
 * FIN Payables and disbursement: supplier bills (PO bills pass a 3-way match against the deliveries received;
 * direct bills are checked against the department budget), and the payment vouchers that are approved (large
 * ones twice, never by their preparer) and released. HR payments (payroll, claims, final pay) arrive approved.
 *   bill:    Dr 2010 GRNI (or the expense) + Dr 1300 Input VAT   Cr 2000 Accounts payable
 *   payment: Dr 2000 / salaries / reimbursements   Cr cash or bank   Cr 2150 EWT
 * Needs app/Support/log1/log1.php, which the controller loads.
 */
final class PayablesService
{
    /** Where the thing a voucher pays can be seen. */
    public static function sourceUrl(array $v): string
    {
        return match ($v['source_type']) {
            'payroll_periods' => app_url('/hr4/payroll/periods.php?id=' . rawurlencode($v['source_id'])),
            'separations' => app_url('/hr4/separation/requests.php?id=' . rawurlencode($v['source_id'])),
            'claims' => app_url('/hr3/claims/claims.php'),
            default => erp_doc_url('fin_bills', $v['source_id']),
        };
    }

    /** A bill with its supplier, PO and department. */
    public function bill(string $billId): ?array
    {
        return hr_one('SELECT b.*, s.name AS supplier, s.tin, s.ewt_rate, po.po_no, d.name AS department_name FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id
                         LEFT JOIN purchase_orders po ON po.po_id = b.po_id LEFT JOIN departments d ON d.department_id = b.department_id WHERE b.bill_id = ?', [$billId]);
    }

    /**
     * Records the supplier's invoice for the deliveries received on a PO and not yet billed: the amount before VAT
     * must match them at PO prices within $tolerance. Makes the payment voucher. Returns [bill no, PO no].
     */
    public function billPurchaseOrder(string $poId, string $invoiceNo, ?string $date, string $netAmount, float $tolerance, array $me): array
    {
        $po = hr_one('SELECT po.*, s.name AS supplier, s.vat_registered, s.ewt_rate, s.payment_terms_days FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.po_id = ?', [$poId]);
        $invoiceNo = mb_substr($invoiceNo, 0, 64);
        $net = fin_round(erp_number($netAmount));
        if (!$po || $invoiceNo === '' || !$date || $net <= 0) {
            throw new RuntimeException('Choose the purchase order and enter the supplier\'s invoice number, date and amount before VAT.');
        }
        $received = fin_round((float) hr_val('SELECT COALESCE(SUM(total_value), 0) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$po['po_id']]));
        if ($received <= 0) {
            throw new RuntimeException('Nothing received on ' . $po['po_no'] . ' is waiting for an invoice. Receive the delivery first.');
        }
        if (abs($net - $received) > $tolerance) {
            throw new RuntimeException(sprintf(
                '3-way match failed: the invoice is %s but the deliveries received on %s are worth %s at PO prices. Ask the supplier for a corrected invoice, or receive the missing items first.',
                hr_money($net),
                $po['po_no'],
                hr_money($received)
            ));
        }
        $this->checkNew($po['supplier_id'], $po['supplier'], $invoiceNo);
        $vat = fin_vat($net, (bool) $po['vat_registered']);
        $gross = fin_round($net + $vat);
        $ewt = fin_round($net * (float) $po['ewt_rate']);
        $due = date('Y-m-d', strtotime($date . ' +' . (int) $po['payment_terms_days'] . ' days'));
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $po, $invoiceNo, $date, $due, $net, $vat, $gross, $ewt, $received, $me) {
            $no = erp_next_no('AP');
            hr_exec(
                "INSERT INTO fin_bills (bill_id, bill_no, supplier_id, po_id, supplier_invoice_no, invoice_date, due_date, department_id, description, received_value, net_amount, vat_amount, gross_amount, ewt_amount, match_status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Matched', ?)",
                [$id, $no, $po['supplier_id'], $po['po_id'], $invoiceNo, $date, $due, $po['department_id'], 'Invoice for ' . $po['po_no'], $received, $net, $vat, $gross, $ewt, $me['user_id']]
            );
            $actual = array_column(hr_all('SELECT pol.account_code, SUM(rl.qty * rl.unit_price) AS amount FROM receiving_lines rl JOIN receiving_reports rr ON rr.rr_id = rl.rr_id
                                             JOIN purchase_order_lines pol ON pol.line_id = rl.po_line_id WHERE rr.po_id = ? AND rr.bill_id IS NULL GROUP BY pol.account_code', [$po['po_id']]), 'amount', 'account_code');
            hr_exec('UPDATE receiving_reports SET bill_id = ? WHERE po_id = ? AND bill_id IS NULL', [$id, $po['po_id']]);
            fin_post('Supplier bill', $id, $date, "$no: " . $po['supplier'] . " invoice $invoiceNo (" . $po['po_no'] . ')', [
                fin_dr('2010', $received, null, $po['po_no']), fin_dr('5900', $net - $received, $po['department_id'], 'Invoice rounding difference'),
                fin_dr('1300', $vat, null, 'Input VAT'), fin_cr('2000', $gross, null, $po['supplier']),
            ], 'Posted', $me['user_id']);
            fin_budget_record('fin_bills', $id, 'Actual', (int) substr($po['order_date'], 0, 4), $po['department_id'], $actual);
            log_po_commit($po['po_id']);
            fin_upsert_voucher('fin_bills', $id, 'Supplier', $po['supplier'], $po['department_id'], "$no · invoice $invoiceNo · " . $po['po_no'], $gross, $ewt, 'Pending approval');
            return $no;
        });
        hr_audit('fin.bill.create', ['bill_no' => $no, 'po_no' => $po['po_no'], 'gross' => $gross]);
        hr_notify_permission('disbursement.approve', null, 'fin_vouchers', $id, 'Supplier payment to approve', $po['supplier'] . ": $no for " . hr_money($gross - $ewt) . ' (due ' . hr_date($due) . ').');
        return [$no, $po['po_no']];
    }

    /** Refuses a supplier invoice number that is already recorded. */
    private function checkNew(string $supplierId, string $supplierName, string $invoiceNo): void
    {
        if (hr_val('SELECT 1 FROM fin_bills WHERE supplier_id = ? AND supplier_invoice_no = ?', [$supplierId, $invoiceNo])) {
            throw new RuntimeException("Invoice $invoiceNo from " . $supplierName . ' is already recorded.');
        }
    }

    /**
     * Records a bill without a PO ($in: supplier_id, department_id, account_code, supplier_invoice_no, invoice_date (a
     * valid date or null), net_amount, description, training_session_id, override_reason, vat). Over budget, only
     * $canOverride (budget.override) may record it, with a reason. Makes the payment voucher. Returns the bill no.
     */
    public function billDirect(array $in, bool $canOverride, array $me): string
    {
        $supplier = hr_one("SELECT * FROM suppliers WHERE supplier_id = ? AND status <> 'Blacklisted'", [$in['supplier_id']]);
        $departmentId = $in['department_id'];
        $account = $in['account_code'];
        $invoiceNo = mb_substr($in['supplier_invoice_no'], 0, 64);
        $date = $in['invoice_date'];
        $net = fin_round(erp_number($in['net_amount']));
        $description = mb_substr($in['description'], 0, 255);
        if (!$supplier || !$departmentId || !$invoiceNo || !$date || $net <= 0 || $description === '' || !in_array($account, array_column(fin_accounts(['Expense', 'Asset']), 'account_code'), true)) {
            throw new RuntimeException('Fill in the supplier, department, expense account, invoice number, date, amount and description.');
        }
        $this->checkNew($supplier['supplier_id'], $supplier['name'], $invoiceNo);
        $year = (int) substr($date, 0, 4);
        // HR2: the trainer's bill for a training session uses its department and the 5800 training account,
        // and replaces the session's budget commitment.
        $session = $in['training_session_id'] !== '' ? hr_one('SELECT * FROM training_sessions WHERE session_id = ?', [$in['training_session_id']]) : null;
        if ($session) {
            $departmentId = $session['department_id'] ?: $departmentId;
            $account = '5800';
        }
        $check = fin_budget_check($year, $departmentId, [$account => $net], $session ? ['training_sessions', $session['session_id']] : null);
        $reason = mb_substr($in['override_reason'], 0, 500);
        if (!$check['ok']) {
            if (!$canOverride) {
                throw new RuntimeException('Over budget: ' . fin_budget_summary($check) . '. A Finance Manager must record this bill (approve over budget).');
            }
            if (mb_strlen($reason) < 10) {
                throw new RuntimeException('Over budget: ' . fin_budget_summary($check) . '. Write the reason for approving it over budget.');
            }
        }
        $vat = fin_vat($net, (bool) $supplier['vat_registered'] && $in['vat'] !== '0');
        $gross = fin_round($net + $vat);
        $ewt = fin_round($net * (float) $supplier['ewt_rate']);
        $due = date('Y-m-d', strtotime($date . ' +' . (int) $supplier['payment_terms_days'] . ' days'));
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $supplier, $invoiceNo, $date, $due, $departmentId, $account, $description, $net, $vat, $gross, $ewt, $year, $check, $reason, $me, $session) {
            $no = erp_next_no('AP');
            hr_exec(
                "INSERT INTO fin_bills (bill_id, bill_no, supplier_id, supplier_invoice_no, invoice_date, due_date, department_id, account_code, description, net_amount, vat_amount, gross_amount, ewt_amount, match_status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'No PO', ?)",
                [$id, $no, $supplier['supplier_id'], $invoiceNo, $date, $due, $departmentId, $account, $description, $net, $vat, $gross, $ewt, $me['user_id']]
            );
            fin_post(
                'Supplier bill',
                $id,
                $date,
                "$no: " . $supplier['name'] . " invoice $invoiceNo · $description",
                [fin_dr($account, $net, $departmentId, $description), fin_dr('1300', $vat, null, 'Input VAT'), fin_cr('2000', $gross, null, $supplier['name'])],
                'Posted',
                $me['user_id']
            );
            fin_budget_record('fin_bills', $id, 'Actual', $year, $departmentId, [$account => $net]);
            if ($session) {
                hr_exec('UPDATE fin_bills SET training_session_id = ? WHERE bill_id = ?', [$session['session_id'], $id]);
                fin_budget_release('training_sessions', $session['session_id']);
            }
            if (!$check['ok']) {
                fin_budget_override('fin_bills', $id, $departmentId, $check, $reason);
            }
            fin_upsert_voucher('fin_bills', $id, 'Supplier', $supplier['name'], $departmentId, "$no · invoice $invoiceNo · $description", $gross, $ewt, 'Pending approval');
            return $no;
        });
        hr_audit('fin.bill.create', ['bill_no' => $no, 'supplier' => $supplier['name'], 'gross' => $gross, 'over_budget' => !$check['ok']]);
        hr_notify_permission('disbursement.approve', null, 'fin_vouchers', $id, 'Supplier payment to approve', $supplier['name'] . ": $no for " . hr_money($gross - $ewt) . '.');
        return $no;
    }

    /** Voids an unpaid bill with a reason: its voucher is voided, its entry reversed, its deliveries wait for an invoice again. */
    public function voidBill(?array $bill, string $reason): void
    {
        $reason = mb_substr($reason, 0, 200);
        if (!$bill || $bill['status'] !== 'Open' || hr_val("SELECT 1 FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id = ? AND status = 'Released'", [$bill['bill_id']])) {
            throw new RuntimeException('Only an unpaid bill can be voided.');
        }
        if ($reason === '') {
            throw new RuntimeException('Write why the bill is voided.');
        }
        erp_tx(static function () use ($bill, $reason) {
            hr_exec("UPDATE fin_bills SET status = 'Void' WHERE bill_id = ?", [$bill['bill_id']]);
            hr_exec("UPDATE fin_vouchers SET status = 'Void', note = ? WHERE source_type = 'fin_bills' AND source_id = ?", ['Bill voided: ' . $reason, $bill['bill_id']]);
            hr_exec('UPDATE receiving_reports SET bill_id = NULL WHERE bill_id = ?', [$bill['bill_id']]);
            hr_exec("DELETE FROM fin_budget_usage WHERE source = 'fin_bills' AND source_id = ?", [$bill['bill_id']]);
            $entry = hr_val("SELECT entry_id FROM fin_journal WHERE source = 'Supplier bill' AND source_id = ?", [$bill['bill_id']]);
            if ($entry) {
                fin_reverse($entry, date('Y-m-d'), 'Void ' . $bill['bill_no'] . ': ' . $reason);
            }
            if ($bill['po_id']) {
                log_po_commit($bill['po_id']);
            }
        });
        hr_audit('fin.bill.void', ['bill_no' => $bill['bill_no'], 'reason' => $reason]);
    }

    public function voucher(string $voucherId): array
    {
        $voucher = hr_one('SELECT * FROM fin_vouchers WHERE voucher_id = ?', [$voucherId]);
        if (!$voucher) {
            throw new RuntimeException('Voucher not found.');
        }
        return $voucher;
    }

    /**
     * Approves a voucher (not its preparer). At or above the fin_dual_approval_amount setting it needs a second,
     * different approver. Returns 'second' (second approval given), 'first' (waits for a second approver) or
     * 'approved' (ready to release), with the threshold.
     */
    public function approve(array $voucher, string $userId): array
    {
        if (!in_array($voucher['status'], ['Pending approval', 'Pending 2nd approval'], true)) {
            throw new RuntimeException('This voucher is not waiting for approval.');
        }
        if ($voucher['prepared_by'] === $userId || $voucher['approved_by'] === $userId) {
            throw new RuntimeException('You prepared this voucher, so someone else must approve it.');
        }
        if ($voucher['status'] === 'Pending 2nd approval') {
            if ($voucher['approved_by'] === $userId) {
                throw new RuntimeException('The first approver cannot give the second approval.');
            }
            hr_exec("UPDATE fin_vouchers SET status = 'Approved', approved2_by = ?, approved2_at = NOW() WHERE voucher_id = ? AND status = 'Pending 2nd approval'", [$userId, $voucher['voucher_id']]);
            hr_audit('fin.voucher.approve_second', ['voucher_no' => $voucher['voucher_no'], 'payee' => $voucher['payee_name'], 'amount' => $voucher['net_amount']]);
            $this->tellReady($voucher);
            return ['second', 0.0];
        }
        $threshold = erp_amount_setting('fin_dual_approval_amount', 100000.0);
        $large = (float) $voucher['net_amount'] >= $threshold;
        $nextStatus = $large ? 'Pending 2nd approval' : 'Approved';
        hr_exec(
            'UPDATE fin_vouchers SET status = ?, approved_by = ?, approved_at = NOW() WHERE voucher_id = ? AND status = \'Pending approval\'',
            [$nextStatus, $userId, $voucher['voucher_id']]
        );
        hr_audit('fin.voucher.approve', ['voucher_no' => $voucher['voucher_no'], 'payee' => $voucher['payee_name'], 'amount' => $voucher['net_amount'], 'awaiting_second_approval' => $large]);
        if ($large) {
            hr_notify_permission('disbursement.approve', null, 'fin_vouchers', $voucher['voucher_id'], 'Second payment approval needed', $voucher['voucher_no'] . ' to ' . $voucher['payee_name'] . ': ' . hr_money($voucher['net_amount']) . '.');
            return ['first', $threshold];
        }
        $this->tellReady($voucher);
        return ['approved', $threshold];
    }

    /** Tells the cashiers a payment is ready to release. */
    private function tellReady(array $voucher): void
    {
        hr_notify_permission('disbursement.release', null, 'fin_vouchers', $voucher['voucher_id'], 'Payment ready to release', $voucher['voucher_no'] . ' to ' . $voucher['payee_name'] . ': ' . hr_money($voucher['net_amount']) . '.');
    }

    /** Rejects a voucher that is waiting for approval or release, with a note. */
    public function reject(array $voucher, string $note): void
    {
        $note = mb_substr($note, 0, 500);
        if (!in_array($voucher['status'], ['Pending approval', 'Pending 2nd approval', 'Approved'], true) || $note === '') {
            throw new RuntimeException('Write why the payment is rejected.');
        }
        hr_exec("UPDATE fin_vouchers SET status = 'Rejected', note = ? WHERE voucher_id = ?", [$note, $voucher['voucher_id']]);
        hr_audit('fin.voucher.reject', ['voucher_no' => $voucher['voucher_no'], 'note' => $note]);
    }

    /** Sends a rejected supplier voucher for approval again, prepared by $userId. */
    public function resubmit(array $voucher, string $note, string $userId): void
    {
        $note = mb_substr($note, 0, 500);
        if ($voucher['status'] !== 'Rejected' || $voucher['source_type'] !== 'fin_bills') {
            throw new RuntimeException('Only a rejected supplier voucher can be sent again.');
        }
        hr_exec("UPDATE fin_vouchers SET status = 'Pending approval', prepared_by = ?, note = ? WHERE voucher_id = ?", [$userId, $note ?: null, $voucher['voucher_id']]);
    }

    /** Pays an approved voucher (fin_release_voucher); anything but cash needs a reference. */
    public function release(array $voucher, string $method, string $referenceNo, string $cashAccount): void
    {
        $method = in_array($method, FIN_PAY_METHODS, true) ? $method : 'Bank transfer';
        if ($method !== 'Cash' && $referenceNo === '') {
            throw new RuntimeException('Enter the check number or bank transfer reference.');
        }
        fin_release_voucher($voucher, $method, $referenceNo, $cashAccount ?: '1010');
    }

    /** POs with deliveries waiting for the supplier's invoice. */
    public function unbilledPoCount(): int
    {
        return (int) hr_val('SELECT COUNT(DISTINCT po_id) FROM receiving_reports WHERE bill_id IS NULL');
    }

    /** A voucher (by its id, or the id of the bill it pays) with its department and who prepared, approved and released it. */
    public function voucherDetail(string $id): ?array
    {
        return hr_one('SELECT v.*, d.name AS department_name, p.username AS preparer, a.username AS approver, a2.username AS second_approver, r.username AS releaser FROM fin_vouchers v
                         LEFT JOIN departments d ON d.department_id = v.department_id LEFT JOIN users p ON p.user_id = v.prepared_by
                         LEFT JOIN users a ON a.user_id = v.approved_by LEFT JOIN users a2 ON a2.user_id = v.approved2_by LEFT JOIN users r ON r.user_id = v.released_by
                        WHERE v.voucher_id = ? OR (v.source_type = "fin_bills" AND v.source_id = ?)', [$id, $id]);
    }
}
