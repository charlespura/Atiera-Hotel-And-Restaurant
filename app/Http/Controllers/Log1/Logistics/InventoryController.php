<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Http\Requests\Log1\Logistics\InventoryRequest;
use App\Log1\Logistics\InventoryService;
use App\Log1\Logistics\LogisticsQueries;
use App\Log1\Logistics\StockLedger;
use App\Models\User;
use App\Shared\Helpdesk\TicketAccess;
use App\Support\Access;
use App\Support\Format;
use App\Support\ListPage;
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

    public function __construct(private InventoryService $inventory, private Access $access, private TicketAccess $tickets, private LogisticsQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log1.logistics.inventory.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $user = User::signedIn($request);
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
            'items' => array_map(static fn (array $i): array => ['value' => $i['item_id'], 'label' => $i['name'].' ('.$i['unit'].') · '.$i['sku']],
                $this->queries->stockItemOptions()),
            'data' => $data,
        ]);
    }

    /** @return array<string, mixed> */
    private function stock(Request $request): array
    {
        $category = in_array($request->string('category')->toString(), InventoryService::CATEGORIES, true) ? $request->string('category')->toString() : '';
        $q = mb_substr(trim($request->string('q')->toString()), 0, 80);
        $low = $request->string('low')->toString() === '1';
        $stock = [];
        foreach ($this->queries->stockLevels() as $s) {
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
        foreach ($this->queries->items(implode(' AND ', $where), $params) as $item) {
            $total = array_sum($stock[$item['item_id']] ?? []);
            $isLow = (float) $item['reorder_level'] > 0 && $total <= (float) $item['reorder_level'];
            if ($low && ! $isLow) {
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

    /**
     * @param array<string, mixed>|null $ticket
     * @return array<string, mixed>
     */
    private function requests(Request $request, bool $canManage, bool $canRequest, ?array $ticket): array
    {
        $user = User::signedIn($request);
        $view = $request->filled('id') ? $this->inventory->find($request->string('id')->toString()) : null;
        if ($view && ! $canManage && ! $this->access->can($user, 'inventory.request', ['department_id' => $view['department_id'], 'employee_id' => $view['employee_id']])) {
            $view = null;
        }
        [$where, $params] = $canManage ? ['1 = 1', []] : $this->access->scopeWhere($user, 'inventory.request', 'r');
        $detail = null;
        if ($view) {
            $related = $view['helpdesk_ticket_id'] ? $this->queries->helpdeskTicket((string) $view['helpdesk_ticket_id']) : null;
            $detail = [
                'request' => $view,
                'lines' => $this->queries->stockRequestLines((string) $view['storeroom_id'], (string) $view['request_id']),
                'ticketVisible' => $related !== null && ($related['requester_user_id'] === $user->user_id || $this->tickets->canHandle($user, $related)),
            ];
        }
        $me = $this->access->for($user);

        return [
            'view' => $detail,
            'requests' => $this->queries->stockRequests($where, $params, ListPage::from($request)),
            'ticket' => $ticket ? ['ticket_id' => $ticket['ticket_id'], 'ticket_no' => $ticket['ticket_no'], 'title' => $ticket['title'], 'department_id' => $ticket['department_id']] : null,
            'pickDepartment' => $canRequest && $this->access->scope($user, 'inventory.request') === 'all',
            'myDepartmentId' => $me['department_id'] ?? null,
            'departments' => array_map(static fn (array $d): array => ['value' => $d['department_id'], 'label' => $d['name']], Lookups::departments()),
        ];
    }

    /** @return array<string, array<mixed>|null> */
    private function items(Request $request): array
    {
        $edit = $request->string('edit')->toString();

        return [
            'rows' => array_map(static fn (array $i): array => $i + ['accounts' => StockLedger::accounts($i['category'])],
                $this->queries->allItems()),
            'editing' => $edit === '' ? null : ($edit === 'new' ? [] : $this->queries->item($edit)),
        ];
    }

    /** @return array<string, mixed> */
    private function movements(Request $request): array
    {
        $item = $request->string('item')->toString();
        $total = $this->queries->movementCount($item);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($pages, max(1, $request->integer('page', 1)));

        return [
            'item' => $item,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'rows' => $this->queries->movements($item, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
        ];
    }

    public function request(InventoryRequest $request): RedirectResponse
    {
        Gate::authorize('inventory.request');
        $user = User::signedIn($request);
        $departmentId = $this->access->departmentFor($user, 'inventory.request', (string) $request->validated('department_id'));
        $ticket = null;
        $ticketId = (string) $request->validated('helpdesk_ticket_id');
        if ($ticketId !== '') {
            $ticket = $this->ticketFor($request, $ticketId);
            if ($departmentId !== $ticket['department_id']) {
                return back()->withErrors(['department_id' => 'Choose the ticket department for this stock request.']);
            }
        }
        [$id, $no] = $this->inventory->request($departmentId, (string) $request->validated('storeroom_id'), trim((string) $request->validated('purpose')),
            array_values((array) $request->validated('lines', [])), Me::of($user), $ticket);

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $id])->with('success', __(':value1 sent to the storeroom.', ['value1' => $no]));
    }

    public function cancel(Request $request, string $stockRequest): RedirectResponse
    {
        $req = $this->inventory->open($stockRequest);
        $this->inventory->cancel($req, Me::of(User::signedIn($request)));

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $stockRequest])->with('info', __(':value1 cancelled.', ['value1' => $req['request_no']]));
    }

    public function reject(InventoryRequest $request, string $stockRequest): RedirectResponse
    {
        $req = $this->inventory->open($stockRequest);
        $this->inventory->reject($req, trim((string) $request->validated('note')), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $stockRequest])->with('info', __(':value1 rejected.', ['value1' => $req['request_no']]));
    }

    public function issue(InventoryRequest $request, string $stockRequest): RedirectResponse
    {
        $req = $this->inventory->open($stockRequest);
        $issued = $this->inventory->issue($req, $request->validated('issue'), (bool) $request->validated('close'), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.inventory.index', ['tab' => 'requests', 'id' => $stockRequest])
            ->with('success', __(':value1 issued (:value2 charged to :value3).', ['value1' => $req['request_no'], 'value2' => Format::money($issued), 'value3' => $req['department_name']]));
    }

    public function saveItem(InventoryRequest $request): RedirectResponse
    {
        $reorder = $request->validated('reorder_level');
        $this->inventory->saveItem(trim((string) $request->validated('item_id')), trim((string) $request->validated('name')), trim((string) $request->validated('sku')),
            (string) $request->validated('category'), trim((string) $request->validated('unit')), is_numeric($reorder) ? (float) $reorder : 0.0, (string) $request->validated('is_active', '1'));

        return to_route('log1.logistics.inventory.index', ['tab' => 'items'])->with('success', __('Item saved.'));
    }

    public function adjust(InventoryRequest $request): RedirectResponse
    {
        $message = $this->inventory->adjust((string) $request->validated('item_id'), (string) $request->validated('storeroom_id'), (string) $request->validated('kind'),
            trim((string) $request->validated('reason')), $request->safe()->only(['qty', 'unit_cost', 'to_storeroom_id', 'counted']), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.inventory.index', ['tab' => 'adjust'])->with('success', $message);
    }

    /**
     * A helpdesk ticket the user may see and raise a stock request for; 403/404 otherwise.
     *
     * @return array<string, mixed>
     */
    private function ticketFor(Request $request, string $ticketId): array
    {
        $user = User::signedIn($request);
        $ticket = $this->tickets->visible($user, $ticketId);
        abort_if($ticket === null, 404, 'Ticket not found.');
        abort_unless($this->access->can($user, 'inventory.request', ['department_id' => $ticket['department_id'], 'employee_id' => Me::of($user)['employee_id']]), 403,
            'You cannot raise a stock request for this ticket department.');

        return $ticket;
    }
}
