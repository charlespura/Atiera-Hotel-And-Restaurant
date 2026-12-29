<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Http\Requests\Log1\Logistics\OrderRequest;
use App\Log1\Logistics\LogisticsQueries;
use App\Log1\Logistics\OrderService;
use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use App\Support\ListPage;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LOG1 Purchase orders: quotations (canvass), PO creation and approval, and receiving deliveries.
 *   purchase.order:       record quotations for approved PRs, create and cancel POs.
 *   purchase.po.approve:  POs at or above "po_approval_from" wait for the Finance Manager.
 *   inventory.manage:     receive deliveries (receiving report).
 * Purchasing, receiving and Finance see every PO; a department head (documents at department scope) only theirs.
 */
final class OrdersController
{
    public function __construct(private OrderService $orders, private Access $access, private LogisticsQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log1.logistics.orders.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $department = $this->departmentLimit($request);
        $fromRr = $request->filled('rr') ? $this->orders->poOfReceivingReport($request->string('rr')->toString()) : null;
        $view = $this->orders->find($fromRr ?? ($request->string('id')->toString() ?: null));
        abort_if($view && $department !== null && $view['department_id'] !== $department, 403, 'This purchase order belongs to another department.');
        $prView = ! $view && $request->filled('pr') && Gate::allows('purchase.order') ? $this->orders->request($request->string('pr')->toString()) : null;

        $count = fn (string $where, ?string $dept = null): int => $this->orders->count($where, $dept);
        $label = static fn (string $name, int $n): string => $n ? "$name ($n)" : $name;
        $tabs = ['open' => $label('Open orders', $count("po.status IN ('Pending approval', 'Issued', 'Partially received')", $department))];
        if (Gate::allows('purchase.order')) {
            $tabs['ready'] = $label('Ready to order', $this->orders->readyCount());
        }
        if (Gate::allows('purchase.po.approve')) {
            $tabs['approve'] = $label('To approve', $count("po.status = 'Pending approval'"));
        }
        if (Gate::allows('inventory.manage')) {
            $tabs['receive'] = $label('To receive', $count("po.status IN ('Issued', 'Partially received')"));
        }
        $tabs['all'] = 'All orders';
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : 'open';

        $poLimit = $this->orders->approvalFrom();
        $quotesFrom = $this->orders->threeQuotesFrom();
        $detail = null;
        if ($view) {
            $detail = [
                'po' => $view,
                'lines' => $this->orders->lines($view['po_id']),
                'receipts' => $this->queries->receipts((string) $view['po_id']),
                'highlight' => $fromRr ? $request->string('rr')->toString() : null,
                'canApprove' => $view['status'] === 'Pending approval' && Gate::allows('purchase.po.approve') && $view['created_by'] !== $me['user_id'],
                'canReceive' => in_array($view['status'], ['Issued', 'Partially received'], true) && Gate::allows('inventory.manage'),
                'canCancel' => in_array($view['status'], ['Pending approval', 'Issued'], true) && Gate::allows('purchase.order'),
                'canDocuments' => Gate::allows('logistics.documents.view'),
            ];
        }
        $prDetail = null;
        if ($prView) {
            $prDetail = [
                'pr' => $prView,
                'quotes' => $this->orders->quotes($prView['pr_id']),
                'lines' => $this->queries->purchaseRequestLines((string) $prView['pr_id']),
                'needed' => (float) $prView['estimated_total'] >= $quotesFrom ? 3 : 1,
                'suppliers' => array_map(static fn (array $s): array => ['value' => $s['supplier_id'], 'label' => $s['name'].' · '.$s['category']],
                    $this->queries->suppliers()),
            ];
        }

        return Inertia::render('log1/logistics/orders', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => date('Y-m-d'),
            'poLimit' => $poLimit,
            'quotesFrom' => $quotesFrom,
            'view' => $detail,
            'prView' => $prDetail,
            'orders' => $view || $prView || $tab === 'ready' ? null : $this->orders->list($tab, $department, ListPage::from($request)),
            'ready' => ! $prView && $tab === 'ready' ? $this->orders->ready() : [],
            'storerooms' => array_map(static fn (array $r): array => ['value' => $r['storeroom_id'], 'label' => $r['name']],
                $this->queries->storerooms()),
        ]);
    }

    public function saveQuote(OrderRequest $request, string $pr): RedirectResponse
    {
        $row = $this->orders->approvedRequest($pr);
        $supplier = $this->orders->saveQuote($row, (string) $request->validated('supplier_id'), (string) $request->validated('amount'), (string) $request->validated('delivery_days'), (string) $request->validated('notes'), User::signedIn($request)->user_id);

        return to_route('log1.logistics.orders.index', ['pr' => $pr])->with('success', __('Quotation from :value1 saved.', ['value1' => $supplier]));
    }

    public function deleteQuote(string $pr, string $quote): RedirectResponse
    {
        $this->orders->deleteQuote($this->orders->approvedRequest($pr), $quote);

        return to_route('log1.logistics.orders.index', ['pr' => $pr])->with('info', __('Quotation removed.'));
    }

    public function store(OrderRequest $request, string $pr): RedirectResponse
    {
        $row = $this->orders->approvedRequest($pr);
        [$poId, $poNo, $status, $net, $supplier] = $this->orders->createOrder($row, (string) $request->validated('supplier_id'), trim((string) $request->validated('notes')),
            $request->validated('expected_date'), $request->validated('price'), $request->validated('qty'), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.orders.index', ['id' => $poId])->with('success', ($status === 'Pending approval' ? __(':value1 created. It is :value2 before VAT, so the Finance Manager approves it before it is sent.', ['value1' => $poNo, 'value2' => Format::money($net)]) : __(':value1 issued to :value2. Send it to the supplier.', ['value1' => $poNo, 'value2' => $supplier])));
    }

    public function review(OrderRequest $request, string $po): RedirectResponse
    {
        $row = $this->order($request, $po);
        $approve = $request->validated('decision') === 'approve';
        $this->orders->review($row, $approve, mb_substr(trim((string) $request->validated('note')), 0, 500), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.orders.index', ['id' => $po])->with('success', $row['po_no'].($approve ? ' approved and issued.' : ' rejected. The PR is back in Ready to order.'));
    }

    public function cancel(OrderRequest $request, string $po): RedirectResponse
    {
        $row = $this->order($request, $po);
        $this->orders->cancel($row, mb_substr(trim((string) $request->validated('note')), 0, 500));

        return to_route('log1.logistics.orders.index', ['id' => $po])->with('info', __(':value1 cancelled. Its purchase request is back in Ready to order.', ['value1' => $row['po_no']]));
    }

    public function receive(OrderRequest $request, string $po): RedirectResponse
    {
        $row = $this->order($request, $po);
        [$rrNo, $assetLines] = $this->orders->receive($row, (string) $request->validated('storeroom_id'), $request->validated('received_date'), $request->validated('receive'),
            trim((string) $request->validated('delivery_receipt_no')), (string) $request->validated('quality_rating', '5'), trim((string) $request->validated('notes')), Me::of(User::signedIn($request)));
        $redirect = to_route('log1.logistics.orders.index', ['id' => $po])->with('success', __(':value1 saved. Stock is updated and Finance was told to record the supplier\'s invoice.', ['value1' => $rrNo]));
        if ($assetLines) {
            $redirect->with('info', __('This delivery has equipment. Register it in LOG1 → Assets (Register asset) so it can be tracked and maintained.'));
        }

        return $redirect;
    }

    /** Null when the user sees every PO; otherwise the one department whose POs they may see. */
    private function departmentLimit(Request $request): ?string
    {
        $user = User::signedIn($request);
        $seesAll = Gate::any(['purchase.order', 'purchase.po.approve', 'inventory.manage', 'payables.manage'])
            || $this->access->scope($user, 'logistics.documents.view') === 'all';

        return $seesAll ? null : (string) ($this->access->for($user)['department_id'] ?? '');
    }

    /** @return array<string, mixed> */
    private function order(Request $request, string $po): array
    {
        $row = $this->orders->find($po);
        abort_if($row === null, 404, 'Purchase order not found.');

        return $row;
    }
}
