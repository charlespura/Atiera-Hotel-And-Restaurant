<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Log1\Logistics\InventoryService;
use App\Log1\Logistics\StockLedger;
use App\Shared\Helpdesk\TicketAccess;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LOG1 Warehouse and inventory (weighted average cost).
 *   inventory.view:     stock levels per storeroom and the movement log.
 *   inventory.request:  departments request items from a storeroom (issue slip).
 *   inventory.manage:   issue requests, add items, opening stock, counts, write-offs and transfers.
 */
final class InventoryController
{
    private const PER_PAGE = 50;

    public function __construct(private InventoryService $inventory, private Access $access, private TicketAccess $tickets)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('log1.logistics.inventory.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();
        $me = Me::of($user);
        $canManage = Gate::allows('inventory.manage');
        $canRequest = Gate::allows('inventory.request');
        $ticket = $request->filled('helpdesk_id') && $canRequest ? $this->ticketFor($request, $request->string('helpdesk_id')->toString()) : null;

        $tabs = ['stock' => 'Stock levels'];
        if ($canRequest || $canManage) {
            $open = $canManage ? $this->inventory->openRequestCount() : 0;
            $tabs['requests'] = $open ? "Requests ($open)" : 'Requests';
        }
        if ($canManage) {
            $tabs['items'] = 'Items';
            $tabs['adjust'] = 'Counts and adjustments';
        }
        $tabs['movements'] = 'Movement log';
        $tab = $request->string('tab')->toString();
        $tab = $ticket ? 'requests' : (isset($tabs[$tab]) ? $tab : 'stock');

        $data = match ($tab) {
            'stock' => $this->stock($request),
            'requests' => $this->requests($request, $canManage, $canRequest, $ticket),
            'items' => $this->items($request),
            'movements' => $this->movements($request),
            default => [],
        };

        return Inertia::render('log1/logistics/inventory', [
            'tabs' => $tabs,
            'tab' => $tab,
            'canManage' => $canManage,
            'canRequest' => $canRequest,
            'myEmployeeId' => $me['employee_id'],
            'categories' => InventoryService::CATEGORIES,
            'storerooms' => array_map(static fn (array $r): array => ['value' => $r['storeroom_id'], 'label' => $r['name']], $this->inventory->storerooms()),
            'items' => array_map(static fn (array $i): array => ['value' => $i['item_id'], 'label' => $i['name'] . ' (' . $i['unit'] . ') · ' . $i['sku']],
                Db::all('SELECT item_id, sku, name, unit FROM inventory_items WHERE is_active = 1 ORDER BY name')),
            'data' => $data,
        ]);
    }

    private function stock(Request $request): array
    {
        $category = in_array($request->string('category')->toString(), InventoryService::CATEGORIES, true) ? $request->string('category')->toString() : '';
        $q = mb_substr(trim($request->string('q')->toString()), 0, 80);
        $low = $request->string('low')->toString() === '1';
        $stock = [];
        foreach (Db::all('SELECT item_id, storeroom_id, qty FROM inventory_stock') as $s) {
            $stock[$s['item_id']][$s['storeroom_id']] = (float) $s['qty'];
        }
        $where = ['i.is_active = 1'];
        $params = [];
        if ($category !== '') {
            $where[] = 'i.category = ?';
            $params[] = $category;
        }
        if ($q !== '') {
            $where[] = '(i.name LIKE ? OR i.sku LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        $rows = [];
        foreach (Db::all('SELECT * FROM inventory_items i WHERE ' . implode(' AND ', $where) . ' ORDER BY i.category, i.name', $params) as $item) {
            $total = array_sum($stock[$item['item_id']] ?? []);
            $isLow = (float) $item['reorder_level'] > 0 && $total <= (float) $item['reorder_level'];
            if ($low && !$isLow) {
                continue;
            }
            $rows[] = $item + ['rooms' => $stock[$item['item_id']] ?? (object) [], 'total' => $total, 'low' => $isLow, 'value' => $total * (float) $item['avg_cost']];
        }

        return [
            'category' => $category,
            'q' => $q,
            'low' => $low,
            'rows' => $rows,
            'lowCount' => Gate::allows('purchase.request') ? count(app(StockLedger::class)->lowStock()) : 0,
        ];
    }

    private function requests(Request $request, bool $canManage, bool $canRequest, ?array $ticket): array
    {
        $user = $request->user();
        $view = $request->filled('id') ? $this->inventory->find($request->string('id')->toString()) : null;
        if ($view && !$canManage && !$this->access->can($user, 'inventory.request', ['department_id' => $view['department_id'], 'employee_id' => $view['employee_id']])) {
            $view = null;
        }
        [$where, $params] = $canManage ? ['1 = 1', []] : $this->access->scopeWhere($user, 'inventory.request', 'r');
        $detail = null;
        if ($view) {
            $related = $view['helpdesk_ticket_id'] ? Db::one('SELECT ticket_id, department_id, requester_user_id, assigned_employee_id FROM helpdesk_tickets WHERE ticket_id = ?', [$view['helpdesk_ticket_id']]) : null;
            $detail = [
                'request' => $view,
                'lines' => Db::all('SELECT l.line_id, l.qty_requested, l.qty_issued, i.name, i.unit, COALESCE(st.qty, 0) AS on_hand FROM stock_request_lines l JOIN inventory_items i ON i.item_id = l.item_id
                                     LEFT JOIN inventory_stock st ON st.item_id = l.item_id AND st.storeroom_id = ? WHERE l.request_id = ?', [$view['storeroom_id'], $view['request_id']]),
                'ticketVisible' => $related !== null && ($related['requester_user_id'] === $user->user_id || $this->tickets->canHandle($user, $related)),
            ];
        }
        $me = $this->access->for($user);

        return [
            'view' => $detail,
            'requests' => Db::all("SELECT r.request_id, r.request_no, r.created_at, r.purpose, r.status, d.name AS department_name, s.name AS storeroom, CONCAT(e.first_name, ' ', e.last_name) AS requester
                                     FROM stock_requests r JOIN storerooms s ON s.storeroom_id = r.storeroom_id LEFT JOIN departments d ON d.department_id = r.department_id
                                     LEFT JOIN employees e ON e.employee_id = r.employee_id WHERE $where
                                    ORDER BY FIELD(r.status, 'Pending', 'Partially issued') DESC, r.created_at DESC", $params),
            'ticket' => $ticket ? ['ticket_id' => $ticket['ticket_id'], 'ticket_no' => $ticket['ticket_no'], 'title' => $ticket['title'], 'department_id' => $ticket['department_id']] : null,
            'pickDepartment' => $canRequest && $this->access->scope($user, 'inventory.request') === 'all',
            'myDepartmentId' => $me['department_id'] ?? null,
            'departments' => array_map(static fn (array $d): array => ['value' => $d['department_id'], 'label' => $d['name']], Lookups::departments()),
        ];
    }

    private function items(Request $request): array
    {
        $edit = $request->string('edit')->toString();

        return [
            'rows' => array_map(static fn (array $i): array => $i + ['accounts' => StockLedger::accounts($i['category'])],
                Db::all('SELECT * FROM inventory_items ORDER BY is_active DESC, category, name')),
            'editing' => $edit === '' ? null : ($edit === 'new' ? [] : Db::one('SELECT * FROM inventory_items WHERE item_id = ?', [$edit])),
        ];
    }

    private function movements(Request $request): array
    {
        $item = $request->string('item')->toString();
        $where = $item !== '' ? 'WHERE m.item_id = ?' : '';
        $params = $item !== '' ? [$item] : [];
        $total = (int) Db::val("SELECT COUNT(*) FROM stock_movements m $where", $params);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $request->integer('page', 1)));

        return [
            'item' => $item,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => Db::all("SELECT m.movement_id, m.created_at, m.type, m.qty, m.total_cost, m.ref_no, m.note, i.name, i.unit, s.name AS storeroom, d.name AS department_name, u.username
                                 FROM stock_movements m JOIN inventory_items i ON i.item_id = m.item_id JOIN storerooms s ON s.storeroom_id = m.storeroom_id
                                 LEFT JOIN departments d ON d.department_id = m.department_id LEFT JOIN users u ON u.user_id = m.created_by
                                 $where ORDER BY m.created_at DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $params),
        ];
    }

    public function request(Request $request): RedirectResponse
    {
        Gate::authorize('inventory.request');
        $user = $request->user();
        $departmentId = $this->access->departmentFor($user, 'inventory.request', (string) $request->input('department_id'));
        $ticket = null;
        if ($request->filled('helpdesk_ticket_id')) {
            $ticket = $this->ticketFor($request, (string) $request->input('helpdesk_ticket_id'));
            if ($departmentId !== $ticket['department_id']) {
                return back()->with('danger', 'Choose the ticket department for this stock request.');
            }
        }
        [$id, $no] = $this->inventory->request($departmentId, (string) $request->input('storeroom_id'), trim((string) $request->input('purpose')),
            array_values((array) $request->input('lines', [])), Me::of($user), $ticket);

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $id])->with('success', "$no sent to the storeroom.");
    }

    public function cancel(Request $request, string $stockRequest): RedirectResponse
    {
        $req = $this->inventory->open($stockRequest);
        $this->inventory->cancel($req, Me::of($request->user()));

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $stockRequest])->with('info', $req['request_no'] . ' cancelled.');
    }

    public function reject(Request $request, string $stockRequest): RedirectResponse
    {
        $req = $this->inventory->open($stockRequest);
        $this->inventory->reject($req, trim((string) $request->input('note')), Me::of($request->user()));

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $stockRequest])->with('info', $req['request_no'] . ' rejected.');
    }

    public function issue(Request $request, string $stockRequest): RedirectResponse
    {
        $req = $this->inventory->open($stockRequest);
        $issued = $this->inventory->issue($req, $request->input('issue'), $request->boolean('close'), Me::of($request->user()));

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $stockRequest])
            ->with('success', $req['request_no'] . ' issued (' . Format::money($issued) . ' charged to ' . $req['department_name'] . ').');
    }

    public function saveItem(Request $request): RedirectResponse
    {
        $reorder = $request->input('reorder_level');
        $this->inventory->saveItem(trim((string) $request->input('item_id')), trim((string) $request->input('name')), trim((string) $request->input('sku')),
            (string) $request->input('category'), trim((string) $request->input('unit')), is_numeric($reorder) ? (float) $reorder : 0.0, (string) $request->input('is_active', '1'));

        return to_route('log1.logistics.inventory.index', ['tab' => 'items'])->with('success', 'Item saved.');
    }

    public function adjust(Request $request): RedirectResponse
    {
        $message = $this->inventory->adjust((string) $request->input('item_id'), (string) $request->input('storeroom_id'), (string) $request->input('kind'),
            trim((string) $request->input('reason')), $request->only(['qty', 'unit_cost', 'to_storeroom_id', 'counted']), Me::of($request->user()));

        return to_route('log1.logistics.inventory.index', ['tab' => 'adjust'])->with('success', $message);
    }

    /** A helpdesk ticket the user may see and raise a stock request for; 403/404 otherwise. */
    private function ticketFor(Request $request, string $ticketId): array
    {
        $user = $request->user();
        $ticket = $this->tickets->visible($user, $ticketId);
        abort_if($ticket === null, 404, 'Ticket not found.');
        abort_unless($this->access->can($user, 'inventory.request', ['department_id' => $ticket['department_id'], 'employee_id' => Me::of($user)['employee_id']]), 403,
            'You cannot raise a stock request for this ticket department.');

        return $ticket;
    }
}
