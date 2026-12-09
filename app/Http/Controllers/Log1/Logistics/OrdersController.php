<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Log1\Logistics\OrderService;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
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
    public function __construct(private OrderService $orders, private Access $access)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('log1.logistics.orders.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $me = Me::of($user);
        $department = $this->departmentLimit($request);
        $fromRr = $request->filled('rr') ? $this->orders->poOfReceivingReport($request->string('rr')->toString()) : null;
        $view = $this->orders->find($fromRr ?? ($request->string('id')->toString() ?: null));
        abort_if($view && $department !== null && $view['department_id'] !== $department, 403, 'This purchase order belongs to another department.');
        $prView = !$view && $request->filled('pr') && Gate::allows('purchase.order') ? $this->orders->request($request->string('pr')->toString()) : null;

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
                'receipts' => Db::all('SELECT rr.rr_id, rr.rr_no, rr.received_date, rr.delivery_receipt_no, rr.quality_rating, rr.on_time, rr.total_value, rr.bill_id, s.name AS storeroom, u.username,
                                              b.bill_no, b.supplier_invoice_no, b.status AS bill_status
                                         FROM receiving_reports rr JOIN storerooms s ON s.storeroom_id = rr.storeroom_id LEFT JOIN users u ON u.user_id = rr.received_by
                                         LEFT JOIN fin_bills b ON b.bill_id = rr.bill_id WHERE rr.po_id = ? ORDER BY rr.created_at', [$view['po_id']]),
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
                'lines' => Db::all('SELECT line_id, description, unit, qty, est_unit_cost FROM purchase_request_lines WHERE pr_id = ? ORDER BY line_id', [$prView['pr_id']]),
                'needed' => (float) $prView['estimated_total'] >= $quotesFrom ? 3 : 1,
                'suppliers' => array_map(static fn (array $s): array => ['value' => $s['supplier_id'], 'label' => $s['name'] . ' · ' . $s['category']],
                    Db::all("SELECT supplier_id, name, category FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name")),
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
            'orders' => $view || $prView || $tab === 'ready' ? [] : $this->orders->list($tab, $department),
            'ready' => !$prView && $tab === 'ready' ? $this->orders->ready() : [],
            'storerooms' => array_map(static fn (array $r): array => ['value' => $r['storeroom_id'], 'label' => $r['name']],
                Db::all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name')),
        ]);
    }

    public function saveQuote(Request $request, string $pr): RedirectResponse
    {
        $request = $this->trimmed($request);
        $row = $this->orders->approvedRequest($pr);
        $supplier = $this->orders->saveQuote($row, $request->input('supplier_id'), $request->input('amount'), $request->input('delivery_days'), $request->input('notes'), $request->user()->user_id);

        return to_route('log1.logistics.orders.index', ['pr' => $pr])->with('success', 'Quotation from ' . $supplier . ' saved.');
    }

    public function deleteQuote(string $pr, string $quote): RedirectResponse
    {
        $this->orders->deleteQuote($this->orders->approvedRequest($pr), $quote);

        return to_route('log1.logistics.orders.index', ['pr' => $pr])->with('info', 'Quotation removed.');
    }

    public function store(Request $request, string $pr): RedirectResponse
    {
        $row = $this->orders->approvedRequest($pr);
        [$poId, $poNo, $status, $net, $supplier] = $this->orders->createOrder($row, (string) $request->input('supplier_id'), trim((string) $request->input('notes')),
            $this->date($request->input('expected_date')), $request->input('price'), $request->input('qty'), Me::of($request->user()));

        return to_route('log1.logistics.orders.index', ['id' => $poId])->with('success', $status === 'Pending approval'
            ? "$poNo created. It is " . Format::money($net) . ' before VAT, so the Finance Manager approves it before it is sent.'
            : "$poNo issued to " . $supplier . '. Send it to the supplier.');
    }

    public function review(Request $request, string $po): RedirectResponse
    {
        $row = $this->order($request, $po);
        $approve = $request->input('decision') === 'approve';
        $this->orders->review($row, $approve, mb_substr(trim((string) $request->input('note')), 0, 500), Me::of($request->user()));

        return to_route('log1.logistics.orders.index', ['id' => $po])->with('success', $row['po_no'] . ($approve ? ' approved and issued.' : ' rejected. The PR is back in Ready to order.'));
    }

    public function cancel(Request $request, string $po): RedirectResponse
    {
        $row = $this->order($request, $po);
        $this->orders->cancel($row, mb_substr(trim((string) $request->input('note')), 0, 500));

        return to_route('log1.logistics.orders.index', ['id' => $po])->with('info', $row['po_no'] . ' cancelled. Its purchase request is back in Ready to order.');
    }

    public function receive(Request $request, string $po): RedirectResponse
    {
        $row = $this->order($request, $po);
        [$rrNo, $assetLines] = $this->orders->receive($row, (string) $request->input('storeroom_id'), $this->date($request->input('received_date')), $request->input('receive'),
            trim((string) $request->input('delivery_receipt_no')), (string) $request->input('quality_rating', '5'), trim((string) $request->input('notes')), Me::of($request->user()));
        $redirect = to_route('log1.logistics.orders.index', ['id' => $po])->with('success', "$rrNo saved. Stock is updated and Finance was told to record the supplier's invoice.");
        if ($assetLines) {
            $redirect->with('info', 'This delivery has equipment. Register it in LOG1 → Assets (Register asset) so it can be tracked and maintained.');
        }

        return $redirect;
    }

    /** Null when the user sees every PO; otherwise the one department whose POs they may see. */
    private function departmentLimit(Request $request): ?string
    {
        $user = $request->user();
        $seesAll = Gate::any(['purchase.order', 'purchase.po.approve', 'inventory.manage', 'payables.manage'])
            || $this->access->scope($user, 'logistics.documents.view') === 'all';

        return $seesAll ? null : (string) ($this->access->for($user)['department_id'] ?? '');
    }

    private function order(Request $request, string $po): array
    {
        $row = $this->orders->find($po);
        abort_if($row === null, 404, 'Purchase order not found.');

        return $row;
    }

    private function trimmed(Request $request): Request
    {
        foreach (['supplier_id', 'amount', 'delivery_days', 'notes'] as $key) {
            $request->merge([$key => trim((string) $request->input($key))]);
        }

        return $request;
    }

    private function date(mixed $value): ?string
    {
        $value = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
