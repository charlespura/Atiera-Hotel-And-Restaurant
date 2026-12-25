<?php

namespace App\Fin\Financials;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * FIN Payables and disbursement: supplier bills (PO bills pass a 3-way match against the deliveries received;
 * direct bills are checked against the department budget), and the payment vouchers that are approved (large
 * ones twice, never by their preparer) and released. HR payments (payroll, claims, final pay) arrive approved.
 *   bill:    Dr 2010 GRNI (or the expense) + Dr 1300 Input VAT   Cr 2000 Accounts payable
 *   payment: Dr 2000 / salaries / reimbursements   Cr cash or bank   Cr 2150 EWT
 */
final class PayablesService
{
    public function __construct(
        private JournalPoster $journal,
        private BudgetGuard $budgets,
        private VoucherRelease $vouchers,
        private AuditTrail $audit,
        private Notifier $notifier,
        private Settings $settings,
    ) {}

    public function amountSetting(string $key, float $default): float
    {
        $value = $this->settings->get($key, (string) $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    /** fin_vat(): VAT on a net amount for a VAT-registered party. */
    public function vat(float $net, bool $vatRegistered = true): float
    {
        return $vatRegistered ? JournalPoster::round($net * $this->amountSetting('vat_rate', 0.12)) : 0.0;
    }

    /**
     * Where the thing a voucher pays can be seen.
     *
     * @param array<string, mixed> $v
     */
    public static function sourceUrl(array $v): string
    {
        return match ($v['source_type']) {
            'payroll_periods' => '/hr4/payroll/periods.php?id='.rawurlencode($v['source_id']),
            'separations' => '/hr4/separation/requests.php?id='.rawurlencode($v['source_id']),
            'claims' => '/hr3/claims/claims.php',
            default => LedgerService::docUrl('fin_bills', $v['source_id']),
        };
    }

    /** log_po_commit(): what a PO still commits is what it ordered minus what has been billed. */
    public function recommitPurchaseOrder(string $poId): void
    {
        $po = Db::one('SELECT po_id, department_id, order_date, status FROM purchase_orders WHERE po_id = ?', [$poId]);
        if (! $po) {
            return;
        }
        if (in_array($po['status'], ['Closed', 'Cancelled'], true)) {
            $this->budgets->release('purchase_orders', $poId);

            return;
        }
        $ordered = array_column(Db::all('SELECT account_code, SUM(qty * unit_price) AS amount FROM purchase_order_lines WHERE po_id = ? GROUP BY account_code', [$poId]), 'amount', 'account_code');
        $billed = array_column(Db::all('SELECT pol.account_code, SUM(rl.qty * rl.unit_price) AS amount FROM receiving_lines rl
                                          JOIN receiving_reports rr ON rr.rr_id = rl.rr_id JOIN purchase_order_lines pol ON pol.line_id = rl.po_line_id
                                         WHERE rr.po_id = ? AND rr.bill_id IS NOT NULL GROUP BY pol.account_code', [$poId]), 'amount', 'account_code');
        $open = [];
        foreach ($ordered as $account => $amount) {
            $open[$account] = max(0, (float) $amount - (float) ($billed[$account] ?? 0));
        }
        $this->budgets->record('purchase_orders', $poId, 'Committed', (int) substr($po['order_date'], 0, 4), $po['department_id'], $open);
    }

    /**
     * A bill with its supplier, PO and department.
     *
     * @return array<string, mixed>|null
     */
    public function bill(string $billId): ?array
    {
        return Db::one('SELECT b.*, s.name AS supplier, s.tin, s.ewt_rate, po.po_no, d.name AS department_name FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id
                          LEFT JOIN purchase_orders po ON po.po_id = b.po_id LEFT JOIN departments d ON d.department_id = b.department_id WHERE b.bill_id = ?', [$billId]);
    }

    /**
     * Records the supplier's invoice for the deliveries received on a PO and not yet billed: the amount before VAT
     * must match them at PO prices within $tolerance. Makes the payment voucher. Returns [bill no, PO no].
     *
     * @param array<string, string|null> $me
     * @return array{mixed, mixed}
     */
    public function billPurchaseOrder(string $poId, string $invoiceNo, ?string $date, string $netAmount, float $tolerance, array $me): array
    {
        $po = Db::one('SELECT po.*, s.name AS supplier, s.vat_registered, s.ewt_rate, s.payment_terms_days FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.po_id = ?', [$poId]);
        $invoiceNo = mb_substr($invoiceNo, 0, 64);
        $net = JournalPoster::round(self::number($netAmount));
        if (! $po || $invoiceNo === '' || ! $date || $net <= 0) {
            throw new RuleViolation(__('Choose the purchase order and enter the supplier\'s invoice number, date and amount before VAT.'));
        }
        $received = JournalPoster::round((float) Db::val('SELECT COALESCE(SUM(total_value), 0) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$po['po_id']]));
        if ($received <= 0) {
            throw new RuleViolation(__('Nothing received on :value1 is waiting for an invoice. Receive the delivery first.', ['value1' => $po['po_no']]));
        }
        if (abs($net - $received) > $tolerance) {
            throw new RuleViolation(sprintf(__('3-way match failed: the invoice is %s but the deliveries received on %s are worth %s at PO prices. Ask the supplier for a corrected invoice, or receive the missing items first.'), Format::money($net), $po['po_no'], Format::money($received)));
        }
        $this->checkNew($po['supplier_id'], $po['supplier'], $invoiceNo);
        $vat = $this->vat($net, (bool) $po['vat_registered']);
        $gross = JournalPoster::round($net + $vat);
        $ewt = JournalPoster::round($net * (float) $po['ewt_rate']);
        $due = date('Y-m-d', (int) strtotime($date.' +'.(int) $po['payment_terms_days'].' days'));
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $po, $invoiceNo, $date, $due, $net, $vat, $gross, $ewt, $received, $me): string {
            $no = $this->budgets->nextNumber('AP');
            Db::exec(
                "INSERT INTO fin_bills (bill_id, bill_no, supplier_id, po_id, supplier_invoice_no, invoice_date, due_date, department_id, description, received_value, net_amount, vat_amount, gross_amount, ewt_amount, match_status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Matched', ?)",
                [$id, $no, $po['supplier_id'], $po['po_id'], $invoiceNo, $date, $due, $po['department_id'], 'Invoice for '.$po['po_no'], $received, $net, $vat, $gross, $ewt, $me['user_id']],
            );
            $actual = array_column(Db::all('SELECT pol.account_code, SUM(rl.qty * rl.unit_price) AS amount FROM receiving_lines rl JOIN receiving_reports rr ON rr.rr_id = rl.rr_id
                                              JOIN purchase_order_lines pol ON pol.line_id = rl.po_line_id WHERE rr.po_id = ? AND rr.bill_id IS NULL GROUP BY pol.account_code', [$po['po_id']]), 'amount', 'account_code');
            Db::exec('UPDATE receiving_reports SET bill_id = ? WHERE po_id = ? AND bill_id IS NULL', [$id, $po['po_id']]);
            $this->journal->post('Supplier bill', $id, $date, "$no: ".$po['supplier']." invoice $invoiceNo (".$po['po_no'].')', [
                JournalPoster::debit('2010', $received, null, $po['po_no']),
                JournalPoster::debit('5900', $net - $received, $po['department_id'], 'Invoice rounding difference'),
                JournalPoster::debit('1300', $vat, null, 'Input VAT'),
                JournalPoster::credit('2000', $gross, null, $po['supplier']),
            ], 'Posted', $me['user_id'], late: true);
            $this->budgets->record('fin_bills', $id, 'Actual', (int) substr($po['order_date'], 0, 4), $po['department_id'], $actual);
            $this->recommitPurchaseOrder($po['po_id']);
            $this->vouchers->upsert('fin_bills', $id, 'Supplier', $po['supplier'], $po['department_id'], "$no · invoice $invoiceNo · ".$po['po_no'], $gross, $ewt, 'Pending approval');

            return $no;
        });
        $this->audit->log('fin.bill.create', ['bill_no' => $no, 'po_no' => $po['po_no'], 'gross' => $gross]);
        $this->notifier->permission('disbursement.approve', null, 'fin_vouchers', $id, 'Supplier payment to approve', $po['supplier'].": $no for ".Format::money($gross - $ewt).' (due '.date('M j, Y', (int) strtotime($due)).').');

        return [$no, $po['po_no']];
    }

    private function checkNew(string $supplierId, string $supplierName, string $invoiceNo): void
    {
        if (Db::val('SELECT 1 FROM fin_bills WHERE supplier_id = ? AND supplier_invoice_no = ?', [$supplierId, $invoiceNo])) {
            throw new RuleViolation(__('Invoice :value1 from :value2 is already recorded.', ['value1' => $invoiceNo, 'value2' => $supplierName]));
        }
    }

    public static function number(mixed $value): float
    {
        return is_numeric($value) && (float) $value > 0 ? (float) $value : 0.0;
    }

    /**
     * Records a bill without a PO. Over budget, only $canOverride (budget.override) may record it, with a reason.
     * Makes the payment voucher. Returns the bill no.
     *
     * @param array<string, string|null> $me
     * @param array<mixed> $in
     */
    public function billDirect(array $in, bool $canOverride, array $me): string
    {
        $in = array_map(static fn ($value): string => trim((string) $value), array_replace(['supplier_id' => '', 'department_id' => '', 'account_code' => '', 'supplier_invoice_no' => '',
            'invoice_date' => '', 'net_amount' => '', 'description' => '', 'training_session_id' => '', 'override_reason' => '', 'vat' => ''], $in));
        $supplier = Db::one("SELECT * FROM suppliers WHERE supplier_id = ? AND status <> 'Blacklisted'", [$in['supplier_id']]);
        $departmentId = $in['department_id'];
        $account = $in['account_code'];
        $invoiceNo = mb_substr($in['supplier_invoice_no'], 0, 64);
        $date = $in['invoice_date'];
        $net = JournalPoster::round(self::number($in['net_amount']));
        $description = mb_substr($in['description'], 0, 255);
        $accounts = array_column(Db::all("SELECT account_code FROM fin_accounts WHERE is_active = 1 AND type IN ('Expense', 'Asset')"), 'account_code');
        if (! $supplier || ! $departmentId || ! $invoiceNo || ! $date || $net <= 0 || $description === '' || ! in_array($account, $accounts, true)) {
            throw new RuleViolation(__('Fill in the supplier, department, expense account, invoice number, date, amount and description.'));
        }
        $this->checkNew($supplier['supplier_id'], $supplier['name'], $invoiceNo);
        $year = (int) substr($date, 0, 4);
        // HR2: the trainer's bill for a training session uses its department and the 5800 training account,
        // and replaces the session's budget commitment.
        $session = $in['training_session_id'] !== '' ? Db::one('SELECT * FROM training_sessions WHERE session_id = ?', [$in['training_session_id']]) : null;
        if ($session) {
            $departmentId = $session['department_id'] ?: $departmentId;
            $account = '5800';
        }
        $check = $this->budgets->check($year, $departmentId, [$account => $net], $session ? ['training_sessions', $session['session_id']] : null);
        $reason = mb_substr($in['override_reason'], 0, 500);
        if (! $check['ok']) {
            if (! $canOverride) {
                throw new RuleViolation(__('Over budget: :value1. A Finance Manager must record this bill (approve over budget).', ['value1' => $this->budgets->summary($check)]));
            }
            if (mb_strlen($reason) < 10) {
                throw new RuleViolation(__('Over budget: :value1. Write the reason for approving it over budget.', ['value1' => $this->budgets->summary($check)]));
            }
        }
        $vat = $this->vat($net, (bool) $supplier['vat_registered'] && $in['vat'] !== '0');
        $gross = JournalPoster::round($net + $vat);
        $ewt = JournalPoster::round($net * (float) $supplier['ewt_rate']);
        $due = date('Y-m-d', (int) strtotime($date.' +'.(int) $supplier['payment_terms_days'].' days'));
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $supplier, $invoiceNo, $date, $due, $departmentId, $account, $description, $net, $vat, $gross, $ewt, $year, $check, $reason, $me, $session): string {
            $no = $this->budgets->nextNumber('AP');
            Db::exec(
                "INSERT INTO fin_bills (bill_id, bill_no, supplier_id, supplier_invoice_no, invoice_date, due_date, department_id, account_code, description, net_amount, vat_amount, gross_amount, ewt_amount, match_status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'No PO', ?)",
                [$id, $no, $supplier['supplier_id'], $invoiceNo, $date, $due, $departmentId, $account, $description, $net, $vat, $gross, $ewt, $me['user_id']],
            );
            $this->journal->post('Supplier bill', $id, $date, "$no: ".$supplier['name']." invoice $invoiceNo · $description", [
                JournalPoster::debit($account, $net, $departmentId, $description),
                JournalPoster::debit('1300', $vat, null, 'Input VAT'),
                JournalPoster::credit('2000', $gross, null, $supplier['name']),
            ], 'Posted', $me['user_id'], late: true);
            $this->budgets->record('fin_bills', $id, 'Actual', $year, $departmentId, [$account => $net]);
            if ($session) {
                Db::exec('UPDATE fin_bills SET training_session_id = ? WHERE bill_id = ?', [$session['session_id'], $id]);
                $this->budgets->release('training_sessions', $session['session_id']);
            }
            if (! $check['ok']) {
                $this->budgets->override('fin_bills', $id, $departmentId, $check, $reason, $me);
            }
            $this->vouchers->upsert('fin_bills', $id, 'Supplier', $supplier['name'], $departmentId, "$no · invoice $invoiceNo · $description", $gross, $ewt, 'Pending approval');

            return $no;
        });
        $this->audit->log('fin.bill.create', ['bill_no' => $no, 'supplier' => $supplier['name'], 'gross' => $gross, 'over_budget' => ! $check['ok']]);
        $this->notifier->permission('disbursement.approve', null, 'fin_vouchers', $id, 'Supplier payment to approve', $supplier['name'].": $no for ".Format::money($gross - $ewt).'.');

        return $no;
    }

    /**
     * Voids an unpaid bill with a reason: its voucher is voided, its entry reversed, its deliveries wait for an invoice again.
     *
     * @param array<string, mixed>|null $bill
     */
    public function voidBill(?array $bill, string $reason): void
    {
        $reason = mb_substr($reason, 0, 200);
        if (! $bill || $bill['status'] !== 'Open' || Db::val("SELECT 1 FROM fin_vouchers WHERE source_type = 'fin_bills' AND source_id = ? AND status = 'Released'", [$bill['bill_id']])) {
            throw new RuleViolation(__('Only an unpaid bill can be voided.'));
        }
        if ($reason === '') {
            throw new RuleViolation(__('Write why the bill is voided.'));
        }
        Db::tx(function () use ($bill, $reason): void {
            Db::exec("UPDATE fin_bills SET status = 'Void' WHERE bill_id = ?", [$bill['bill_id']]);
            Db::exec("UPDATE fin_vouchers SET status = 'Void', note = ? WHERE source_type = 'fin_bills' AND source_id = ?", ['Bill voided: '.$reason, $bill['bill_id']]);
            Db::exec('UPDATE receiving_reports SET bill_id = NULL WHERE bill_id = ?', [$bill['bill_id']]);
            Db::exec("DELETE FROM fin_budget_usage WHERE source = 'fin_bills' AND source_id = ?", [$bill['bill_id']]);
            $entry = Db::val("SELECT entry_id FROM fin_journal WHERE source = 'Supplier bill' AND source_id = ?", [$bill['bill_id']]);
            if ($entry) {
                $this->journal->reverse((string) $entry, date('Y-m-d'), 'Void '.$bill['bill_no'].': '.$reason);
            }
            if ($bill['po_id']) {
                $this->recommitPurchaseOrder($bill['po_id']);
            }
        });
        $this->audit->log('fin.bill.void', ['bill_no' => $bill['bill_no'], 'reason' => $reason]);
    }

    /** @return array<string, mixed> */
    public function voucher(string $voucherId): array
    {
        return Db::one('SELECT * FROM fin_vouchers WHERE voucher_id = ?', [$voucherId]) ?? throw new RuleViolation(__('Voucher not found.'));
    }

    /**
     * Approves a voucher (not its preparer). At or above fin_dual_approval_amount it needs a second, different approver.
     *
     * @param array<string, mixed> $voucher
     * @return array{0: string, 1: float} 'second', 'first' or 'approved', with the threshold
     */
    public function approve(array $voucher, string $userId): array
    {
        if (! in_array($voucher['status'], ['Pending approval', 'Pending 2nd approval'], true)) {
            throw new RuleViolation(__('This voucher is not waiting for approval.'));
        }
        if ($voucher['prepared_by'] === $userId || $voucher['approved_by'] === $userId) {
            throw new RuleViolation(__('You prepared this voucher, so someone else must approve it.'));
        }
        $now = date('Y-m-d H:i:s');
        if ($voucher['status'] === 'Pending 2nd approval') {
            Db::exec("UPDATE fin_vouchers SET status = 'Approved', approved2_by = ?, approved2_at = ? WHERE voucher_id = ? AND status = 'Pending 2nd approval'", [$userId, $now, $voucher['voucher_id']]);
            $this->audit->log('fin.voucher.approve_second', ['voucher_no' => $voucher['voucher_no'], 'payee' => $voucher['payee_name'], 'amount' => $voucher['net_amount']]);
            $this->tellReady($voucher);

            return ['second', 0.0];
        }
        $threshold = $this->amountSetting('fin_dual_approval_amount', 100000.0);
        $large = (float) $voucher['net_amount'] >= $threshold;
        Db::exec("UPDATE fin_vouchers SET status = ?, approved_by = ?, approved_at = ? WHERE voucher_id = ? AND status = 'Pending approval'", [$large ? 'Pending 2nd approval' : 'Approved', $userId, $now, $voucher['voucher_id']]);
        $this->audit->log('fin.voucher.approve', ['voucher_no' => $voucher['voucher_no'], 'payee' => $voucher['payee_name'], 'amount' => $voucher['net_amount'], 'awaiting_second_approval' => $large]);
        if ($large) {
            $this->notifier->permission('disbursement.approve', null, 'fin_vouchers', $voucher['voucher_id'], 'Second payment approval needed', $voucher['voucher_no'].' to '.$voucher['payee_name'].': '.Format::money($voucher['net_amount']).'.');

            return ['first', $threshold];
        }
        $this->tellReady($voucher);

        return ['approved', $threshold];
    }

    /** @param array<string, mixed> $voucher */
    private function tellReady(array $voucher): void
    {
        $this->notifier->permission('disbursement.release', null, 'fin_vouchers', $voucher['voucher_id'], 'Payment ready to release', $voucher['voucher_no'].' to '.$voucher['payee_name'].': '.Format::money($voucher['net_amount']).'.');
    }

    /**
     * Rejects a voucher that is waiting for approval or release, with a note.
     *
     * @param array<string, mixed> $voucher
     */
    public function reject(array $voucher, string $note): void
    {
        $note = mb_substr($note, 0, 500);
        if (! in_array($voucher['status'], ['Pending approval', 'Pending 2nd approval', 'Approved'], true) || $note === '') {
            throw new RuleViolation(__('Write why the payment is rejected.'));
        }
        Db::exec("UPDATE fin_vouchers SET status = 'Rejected', note = ? WHERE voucher_id = ?", [$note, $voucher['voucher_id']]);
        $this->audit->log('fin.voucher.reject', ['voucher_no' => $voucher['voucher_no'], 'note' => $note]);
        // The person who prepared it can fix and send it again.
        if (! empty($voucher['prepared_by'])) {
            $this->notifier->user('employee', (string) $voucher['prepared_by'], $voucher['department_id'] ?? null, 'fin_vouchers', $voucher['voucher_id'], 'Payment voucher rejected', $voucher['voucher_no'].' to '.$voucher['payee_name'].' was rejected: '.$note);
        }
    }

    /**
     * Sends a rejected supplier voucher for approval again, prepared by $userId.
     *
     * @param array<string, mixed> $voucher
     */
    public function resubmit(array $voucher, string $note, string $userId): void
    {
        $note = mb_substr($note, 0, 500);
        if ($voucher['status'] !== 'Rejected' || $voucher['source_type'] !== 'fin_bills') {
            throw new RuleViolation(__('Only a rejected supplier voucher can be sent again.'));
        }
        Db::exec("UPDATE fin_vouchers SET status = 'Pending approval', prepared_by = ?, note = ? WHERE voucher_id = ?", [$userId, $note ?: null, $voucher['voucher_id']]);
    }

    /**
     * Pays an approved voucher; anything but cash needs a reference.
     *
     * @param array<string, mixed> $voucher
     */
    public function release(array $voucher, string $method, string $referenceNo, string $cashAccount, string $userId, string $userName): void
    {
        $method = in_array($method, VoucherRelease::METHODS, true) ? $method : 'Bank transfer';
        if ($method !== 'Cash' && $referenceNo === '') {
            throw new RuleViolation(__('Enter the check number or bank transfer reference.'));
        }
        $this->vouchers->release($voucher, $method, $referenceNo, $cashAccount ?: '1010', $userId, $userName);
    }

    public function unbilledPoCount(): int
    {
        return (int) Db::val('SELECT COUNT(DISTINCT po_id) FROM receiving_reports WHERE bill_id IS NULL');
    }

    /**
     * fin_queue_counts()
     *
     * @return array<string, int>
     */
    public static function queueCounts(): array
    {
        $counts = array_column(Db::all("SELECT status, COUNT(*) n FROM fin_vouchers WHERE status IN ('Pending approval', 'Pending 2nd approval', 'Approved') GROUP BY status"), 'n', 'status');

        return [
            'to_approve' => (int) ($counts['Pending approval'] ?? 0) + (int) ($counts['Pending 2nd approval'] ?? 0),
            'to_release' => (int) ($counts['Approved'] ?? 0),
        ];
    }

    /**
     * A voucher (by its id, or the id of the bill it pays) with its department and who prepared, approved and released it.
     *
     * @return array<string, mixed>|null
     */
    public function voucherDetail(string $id): ?array
    {
        return Db::one("SELECT v.*, d.name AS department_name, p.username AS preparer, a.username AS approver, a2.username AS second_approver, r.username AS releaser FROM fin_vouchers v
                          LEFT JOIN departments d ON d.department_id = v.department_id LEFT JOIN users p ON p.user_id = v.prepared_by
                          LEFT JOIN users a ON a.user_id = v.approved_by LEFT JOIN users a2 ON a2.user_id = v.approved2_by LEFT JOIN users r ON r.user_id = v.released_by
                         WHERE v.voucher_id = ? OR (v.source_type = 'fin_bills' AND v.source_id = ?)", [$id, $id]);
    }
}
