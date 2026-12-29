<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\HrVoucherSync;
use App\Fin\Financials\PayablesQueries;
use App\Fin\Financials\PayablesService;
use App\Fin\Financials\VoucherRelease;
use App\Http\Requests\Fin\Financials\PayablesRequest;
use App\Models\User;
use App\Support\Format;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PayablesController
{
    public function __construct(private PayablesService $payables, private PayablesQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('fin.payables.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, HrVoucherSync $sync): Response
    {
        $sync->sync();
        $userId = User::signedIn($request)->user_id;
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
        $cashAccounts = $this->queries->cashAccounts();
        $withBlock = static fn (array $v): array => $v + ['blocked' => VoucherRelease::blockReason($v, $userId)];
        $canActOn = static fn (array $v): bool => $canApprove && $v['prepared_by'] !== $userId && $v['approved_by'] !== $userId;

        $voucher = null;
        $voucherId = $request->string('voucher')->toString();
        if ($voucherId !== '' && ($v = $this->payables->voucherDetail($voucherId))) {
            $voucher = [
                'voucher' => $withBlock($v),
                'sourceUrl' => PayablesService::sourceUrl($v),
                'cashAccountName' => $v['cash_account'] ? $this->queries->accountName((string) $v['cash_account']) : null,
                'entries' => Gate::allows('ledger.view') ? $this->queries->voucherEntries((string) $v['voucher_id'], (string) $v['source_id']) : [],
                'canApprove' => in_array($v['status'], ['Pending approval', 'Pending 2nd approval'], true) && $canActOn($v),
                'canRelease' => $v['status'] === 'Approved' && $canRelease,
                'canResubmit' => $v['status'] === 'Rejected' && $v['source_type'] === 'fin_bills' && $canManage,
            ];
        }

        $data = [];
        if (! $voucher && $tab === 'bills') {
            $unbilled = $this->queries->unbilledDeliveries();
            $poPick = null;
            if ($request->filled('po') && ($po = $this->queries->purchaseOrder($request->string('po')->toString()))) {
                $value = $this->queries->unbilledValue((string) $po['po_id']);
                $poPick = ['po_id' => $po['po_id'], 'value' => $value, 'vat' => $po['vat_registered'] ? $this->payables->vat($value) : null];
            }
            $billId = $request->string('id')->toString();
            $data = [
                'unbilled' => $unbilled,
                'bills' => $this->queries->bills(ListPage::from($request)),
                'bill' => $billId !== '' ? $this->payables->bill($billId) : null,
                'poPick' => $poPick,
                'tolerance' => $this->payables->amountSetting('invoice_tolerance', 1.0),
                'suppliers' => array_map(static fn (array $s): array => ['value' => $s['supplier_id'], 'label' => $s['name'].' · '.$s['category']],
                    $this->queries->suppliers()),
                'departments' => Lookups::departments(),
                'accounts' => array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'].' · '.$a['name']],
                    $this->queries->expenseAccounts()),
                'trainingSessions' => array_map(static fn (array $s): array => ['value' => $s['session_id'], 'label' => $s['title'].' · '.date('M j', strtotime($s['starts_at'])).' · est. '.number_format((float) $s['estimated_cost'], 2)],
                    $this->queries->unbilledTrainingSessions()),
                'canOverride' => Gate::allows('budget.override'),
            ];
        } elseif (! $voucher) {
            $pending = $this->queries->pendingVouchers();
            $data = [
                'pending' => array_map(static fn (array $v): array => $v + ['canApprove' => $canActOn($v)], $pending),
                'approved' => array_map($withBlock, $this->queries->approvedVouchers()),
                'recent' => $this->queries->pastVouchers(ListPage::from($request)),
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

    public function billPurchaseOrder(PayablesRequest $request): RedirectResponse
    {
        Gate::authorize('payables.manage');
        [$no, $poNo] = $this->payables->billPurchaseOrder((string) $request->validated('po_id'), trim((string) $request->validated('supplier_invoice_no')), $this->date($request->validated('invoice_date')),
            (string) $request->validated('net_amount'), $this->payables->amountSetting('invoice_tolerance', 1.0), Me::of(User::signedIn($request)));

        return to_route('fin.payables.index', ['tab' => 'bills'])->with('success', __(':value1 recorded and matched to :value2. The payment voucher waits for the Finance Manager.', ['value1' => $no, 'value2' => $poNo]));
    }

    public function billDirect(PayablesRequest $request): RedirectResponse
    {
        Gate::authorize('payables.manage');
        $in = $request->safe()->only(['supplier_id', 'department_id', 'account_code', 'supplier_invoice_no', 'net_amount', 'description', 'training_session_id', 'override_reason', 'vat']);
        $in['invoice_date'] = $this->date($request->validated('invoice_date')) ?? '';
        $no = $this->payables->billDirect($in, Gate::allows('budget.override'), Me::of(User::signedIn($request)));

        return to_route('fin.payables.index', ['tab' => 'bills'])->with('success', __(':value1 recorded. The payment voucher waits for the Finance Manager.', ['value1' => $no]));
    }

    public function voidBill(PayablesRequest $request, string $bill): RedirectResponse
    {
        Gate::authorize('payables.manage');
        $row = $this->payables->bill($bill);
        $this->payables->voidBill($row, trim((string) $request->validated('reason')));

        return to_route('fin.payables.index', ['tab' => 'bills', 'id' => $bill])
            ->with('info', __(':value1 voided and reversed. Deliveries on its PO are waiting for an invoice again.', ['value1' => $row['bill_no']]));
    }

    public function approve(Request $request, string $voucher): RedirectResponse
    {
        Gate::authorize('disbursement.approve');
        $v = $this->payables->voucher($voucher);
        [$result, $threshold] = $this->payables->approve($v, User::signedIn($request)->user_id);

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('success', $v['voucher_no'].match ($result) {
            'second' => ' received its second approval. The cashier can release it.',
            'first' => ' is waiting for a second approver because it is at least '.Format::money($threshold).'.',
            default => ' approved. The cashier can release it.',
        });
    }

    public function reject(PayablesRequest $request, string $voucher): RedirectResponse
    {
        Gate::authorize('disbursement.approve');
        $v = $this->payables->voucher($voucher);
        $this->payables->reject($v, trim((string) $request->validated('note')));

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('info', $v['voucher_no']
            .($v['source_type'] === 'fin_bills' ? ' rejected. The bill stays open until it is corrected or voided.' : ' rejected: it will not be paid through FIN.'));
    }

    public function resubmit(PayablesRequest $request, string $voucher): RedirectResponse
    {
        Gate::authorize('payables.manage');
        $v = $this->payables->voucher($voucher);
        $this->payables->resubmit($v, trim((string) $request->validated('note')), User::signedIn($request)->user_id);

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('success', __(':value1 sent for approval again.', ['value1' => $v['voucher_no']]));
    }

    public function release(PayablesRequest $request, string $voucher): RedirectResponse
    {
        Gate::authorize('disbursement.release');
        $user = User::signedIn($request);
        $v = $this->payables->voucher($voucher);
        $this->payables->release($v, (string) $request->validated('method'), trim((string) $request->validated('reference_no')), (string) $request->validated('cash_account'), $user->user_id, $user->displayName());

        return to_route('fin.payables.index', ['voucher' => $v['voucher_id']])->with('success', __(':value1 released: :value2 to :value3.:value4', ['value1' => $v['voucher_no'], 'value2' => Format::money($v['net_amount']), 'value3' => $v['payee_name'], 'value4' => $v['source_type'] === 'payroll_periods' ? ' Employees can now see their payslips.' : '']));
    }

    private function date(mixed $value): ?string
    {
        $value = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
