<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\HrVoucherSync;
use App\Fin\Financials\LedgerService;
use App\Fin\Financials\PayablesService;
use App\Fin\Financials\VoucherRelease;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PayablesController
{
    public function __construct(private PayablesService $payables)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('fin.payables.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, HrVoucherSync $sync): Response
    {
        $sync->sync();
        $userId = $request->user()->user_id;
        $canApprove = Gate::allows('disbursement.approve');
        $canRelease = Gate::allows('disbursement.release');
        $canManage = Gate::allows('payables.manage');
        $tabs = [];
        $q = PayablesService::queueCounts();
        $waiting = $q['to_approve'] + $q['to_release'];
        $tabs['vouchers'] = $waiting ? "Payments ($waiting)" : 'Payments';
        if ($canManage) {
            $unbilled = $this->payables->unbilledPoCount();
            $tabs['bills'] = $unbilled ? "Supplier bills ($unbilled)" : 'Supplier bills';
        }
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : 'vouchers';
        $cashAccounts = Db::all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code');
        $withBlock = static fn (array $v): array => $v + ['blocked' => VoucherRelease::blockReason($v, $userId)];
        $canActOn = static fn (array $v): bool => $canApprove && $v['prepared_by'] !== $userId && $v['approved_by'] !== $userId;

        $voucher = null;
        $voucherId = $request->string('voucher')->toString();
        if ($voucherId !== '' && ($v = $this->payables->voucherDetail($voucherId))) {
            $voucher = [
                'voucher' => $withBlock($v),
                'sourceUrl' => PayablesService::sourceUrl($v),
                'cashAccountName' => $v['cash_account'] ? Db::val('SELECT name FROM fin_accounts WHERE account_code = ?', [$v['cash_account']]) : null,
                'entries' => Gate::allows('ledger.view') ? Db::all("SELECT entry_id, entry_no, description FROM fin_journal WHERE (source = 'Payment' AND source_id = ?) OR (source IN ('Payroll', 'Claim', 'Final pay', 'Supplier bill') AND source_id = ?)", [$v['voucher_id'], $v['source_id']]) : [],
                'canApprove' => in_array($v['status'], ['Pending approval', 'Pending 2nd approval'], true) && $canActOn($v),
                'canRelease' => $v['status'] === 'Approved' && $canRelease,
                'canResubmit' => $v['status'] === 'Rejected' && $v['source_type'] === 'fin_bills' && $canManage,
            ];
        }

        $data = [];
        if (!$voucher && $tab === 'bills') {
            $unbilled = Db::all("SELECT po.po_id, po.po_no, s.name AS supplier, SUM(rr.total_value) AS value, COUNT(*) AS deliveries FROM receiving_reports rr JOIN purchase_orders po ON po.po_id = rr.po_id
                                   JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE rr.bill_id IS NULL GROUP BY po.po_id, po.po_no, s.name ORDER BY MIN(rr.received_date)");
            $poPick = null;
            if ($request->filled('po') && ($po = Db::one('SELECT po.po_id, s.vat_registered FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.po_id = ?', [$request->string('po')->toString()]))) {
                $value = (float) Db::val('SELECT COALESCE(SUM(total_value), 0) FROM receiving_reports WHERE po_id = ? AND bill_id IS NULL', [$po['po_id']]);
                $poPick = ['po_id' => $po['po_id'], 'value' => $value, 'vat' => $po['vat_registered'] ? $this->payables->vat($value) : null];
            }
            $billId = $request->string('id')->toString();
            $data = [
                'unbilled' => $unbilled,
                'bills' => Db::all("SELECT b.bill_id, b.bill_no, b.supplier_invoice_no, b.match_status, b.due_date, b.gross_amount, b.ewt_amount, b.status, s.name AS supplier,
                                           (SELECT status FROM fin_vouchers v WHERE v.source_type = 'fin_bills' AND v.source_id = b.bill_id) AS voucher_status
                                      FROM fin_bills b JOIN suppliers s ON s.supplier_id = b.supplier_id WHERE b.status = 'Open' OR b.created_at >= ?
                                     ORDER BY CASE WHEN b.status = 'Open' THEN 0 ELSE 1 END, b.due_date", [date('Y-m-d', strtotime('-60 days'))]),
                'bill' => $billId !== '' ? $this->payables->bill($billId) : null,
                'poPick' => $poPick,
                'tolerance' => $this->payables->amountSetting('invoice_tolerance', 1.0),
                'suppliers' => array_map(static fn (array $s): array => ['value' => $s['supplier_id'], 'label' => $s['name'] . ' · ' . $s['category']],
                    Db::all("SELECT supplier_id, name, category FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name")),
                'departments' => Lookups::departments(),
                'accounts' => array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'] . ' · ' . $a['name']],
                    Db::all("SELECT account_code, name FROM fin_accounts WHERE is_active = 1 AND type IN ('Expense', 'Asset') ORDER BY account_code")),
                'trainingSessions' => array_map(static fn (array $s): array => ['value' => $s['session_id'], 'label' => $s['title'] . ' · ' . date('M j', strtotime($s['starts_at'])) . ' · est. ' . number_format((float) $s['estimated_cost'], 2)],
                    Db::all("SELECT s.session_id, s.title, s.starts_at, s.estimated_cost FROM training_sessions s
                              WHERE s.estimated_cost > 0 AND s.status <> 'Cancelled' AND NOT EXISTS (SELECT 1 FROM fin_bills b WHERE b.training_session_id = s.session_id AND b.status <> 'Void') ORDER BY s.starts_at DESC")),
                'canOverride' => Gate::allows('budget.override'),
            ];
        } elseif (!$voucher) {
            $pending = Db::all("SELECT * FROM fin_vouchers WHERE status IN ('Pending approval', 'Pending 2nd approval') ORDER BY CASE WHEN status = 'Pending 2nd approval' THEN 0 ELSE 1 END, created_at");
            $data = [
                'pending' => array_map(static fn (array $v): array => $v + ['canApprove' => $canActOn($v)], $pending),
                'approved' => array_map($withBlock, Db::all("SELECT * FROM fin_vouchers WHERE status = 'Approved'
                    ORDER BY CASE payee_type WHEN 'Payroll' THEN 1 WHEN 'Final pay' THEN 2 WHEN 'Employee claim' THEN 3 WHEN 'Supplier' THEN 4 ELSE 0 END, created_at")),
                'recent' => Db::all("SELECT * FROM fin_vouchers WHERE status IN ('Released', 'Rejected') ORDER BY COALESCE(released_at, created_at) DESC LIMIT 40"),
            ];
        }

        return Inertia::render('fin/financials/payables', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => date('Y-m-d'),
            'voucher' => $voucher,
            'data' => $data,
            'canRelease' => $canRelease,
            'cashAccounts' => $cashAccounts,
            'methods' => VoucherRelease::METHODS,
        ]);
    }

    public function billPurchaseOrder(Request $request): RedirectResponse
    {
        Gate::authorize('payables.manage');
        [$no, $poNo] = $this->payables->billPurchaseOrder((string) $request->input('po_id'), trim((string) $request->input('supplier_invoice_no')), $this->date($request->input('invoice_date')),
            (string) $request->input('net_amount'), $this->payables->amountSetting('invoice_tolerance', 1.0), Me::of($request->user()));

        return to_route('fin.payables.index', ['tab' => 'bills'])->with('success', "$no recorded and matched to " . $poNo . '. The payment voucher waits for the Finance Manager.');
    }

    public function billDirect(Request $request): RedirectResponse
    {
        Gate::authorize('payables.manage');
        $in = $request->only(['supplier_id', 'department_id', 'account_code', 'supplier_invoice_no', 'net_amount', 'description', 'training_session_id', 'override_reason', 'vat']);
        $in['invoice_date'] = $this->date($request->input('invoice_date')) ?? '';
        $no = $this->payables->billDirect($in, Gate::allows('budget.override'), Me::of($request->user()));

        return to_route('fin.payables.index', ['tab' => 'bills'])->with('success', "$no recorded. The payment voucher waits for the Finance Manager.");
    }

    public function voidBill(Request $request, string $bill): RedirectResponse
    {
        Gate::authorize('payables.manage');
        $row = $this->payables->bill($bill);
        $this->payables->voidBill($row, trim((string) $request->input('reason')));

        return to_route('fin.payables.index', ['tab' => 'bills', 'id' => $bill])
            ->with('info', $row['bill_no'] . ' voided and reversed. Deliveries on its PO are waiting for an invoice again.');
    }

    public function approve(Request $request, string $voucher): RedirectResponse
    {
        Gate::authorize('disbursement.approve');
        $v = $this->payables->voucher($voucher);
        [$result, $threshold] = $this->payables->approve($v, $request->user()->user_id);

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('success', $v['voucher_no'] . match ($result) {
            'second' => ' received its second approval. The cashier can release it.',
            'first' => ' is waiting for a second approver because it is at least ' . Format::money($threshold) . '.',
            default => ' approved. The cashier can release it.',
        });
    }

    public function reject(Request $request, string $voucher): RedirectResponse
    {
        Gate::authorize('disbursement.approve');
        $v = $this->payables->voucher($voucher);
        $this->payables->reject($v, trim((string) $request->input('note')));

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('info', $v['voucher_no']
            . ($v['source_type'] === 'fin_bills' ? ' rejected. The bill stays open until it is corrected or voided.' : ' rejected: it will not be paid through FIN.'));
    }

    public function resubmit(Request $request, string $voucher): RedirectResponse
    {
        Gate::authorize('payables.manage');
        $v = $this->payables->voucher($voucher);
        $this->payables->resubmit($v, trim((string) $request->input('note')), $request->user()->user_id);

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('success', $v['voucher_no'] . ' sent for approval again.');
    }

    public function release(Request $request, string $voucher): RedirectResponse
    {
        Gate::authorize('disbursement.release');
        $user = $request->user();
        $v = $this->payables->voucher($voucher);
        $this->payables->release($v, (string) $request->input('method'), trim((string) $request->input('reference_no')), (string) $request->input('cash_account'), $user->user_id, $user->displayName());

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('success', $v['voucher_no'] . ' released: ' . Format::money($v['net_amount']) . ' to ' . $v['payee_name'] . '.'
            . ($v['source_type'] === 'payroll_periods' ? ' Employees can now see their payslips.' : ''));
    }

    private function date(mixed $value): ?string
    {
        $value = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
