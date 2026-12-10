<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core1\Hotel\HotelOperations;
use App\Core2\Restaurant\MenuService;
use App\Core2\Restaurant\PosService;
use App\Exceptions\RuleViolation;
use App\Support\Db;
use App\Support\Format;
use App\Support\Me;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE2 Point of sale: open orders, kitchen send, manager-approved voids/discounts, and closing bills. */
final class PosController
{
    public function __construct(
        private PosService $pos,
        private MenuService $menuService,
        private HotelOperations $hotel,
        private Settings $settings,
    ) {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');
        $target = route('core2.pos.index', absolute: false);

        return redirect()->away($target . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request): Response
    {
        $canSupervise = Gate::allows('pos.supervise');
        $outlets = $this->pos->outlets();
        $outletId = $request->string('outlet')->toString() ?: (string) ($outlets[0]['outlet_id'] ?? '');

        $openCount = $outletId !== '' ? $this->pos->openCount($outletId) : 0;
        $tabs = ['floor' => $openCount > 0 ? "Tables and orders ($openCount)" : 'Tables and orders'];
        if ($canSupervise) {
            $tabs['sales'] = 'Sales';
        }
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'floor';

        $orderId = $request->string('order')->toString();
        $order = $orderId !== '' ? $this->pos->order($orderId) : null;
        $menu = $this->pos->menu();
        $photos = $this->menuService->menuPhotoUrls(array_column($menu, 'menu_item_id'));

        $data = [];
        if ($order) {
            $data = [
                'order' => $order,
                'lines' => $this->pos->lines((string) $order['order_id']),
                'menu' => $menu,
                'photos' => $photos,
                'cashAccounts' => $this->hotel->cashAccounts(),
                'inhouseGuests' => Db::all(
                    "SELECT r.reservation_id, rm.room_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name
                       FROM hotel_reservations r
                       JOIN hotel_guests g ON g.guest_id = r.guest_id
                       LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                      WHERE r.status = 'Checked in'
                      ORDER BY rm.room_no",
                ),
                'discountLimitPercent' => (float) $this->settings->get('pos_discount_manager_percent', 10),
            ];
        } elseif ($tab === 'sales' && $canSupervise) {
            $day = $request->string('day')->toString();
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                $day = date('Y-m-d');
            }
            $data = [
                'day' => $day,
                'sales' => Db::all(
                    "SELECT order_id, order_no, order_type, guest_name, total, payment_method, status, closed_at
                       FROM rest_orders
                      WHERE outlet_id = ? AND status IN ('Paid', 'Charged to room') AND DATE(closed_at) = ?
                      ORDER BY closed_at DESC",
                    [$outletId, $day],
                ),
                'actions' => $this->pos->managerActionReport($day),
            ];
        } else {
            $data = [
                'tables' => $outletId !== '' ? Db::all('SELECT * FROM rest_tables WHERE outlet_id = ? AND is_active = 1 ORDER BY name', [$outletId]) : [],
                'openOrders' => $outletId !== '' ? $this->pos->openOrders($outletId) : [],
                'inhouseGuests' => Db::all(
                    "SELECT r.reservation_id, rm.room_no, CONCAT(g.first_name, ' ', g.last_name) AS guest_name
                       FROM hotel_reservations r
                       JOIN hotel_guests g ON g.guest_id = r.guest_id
                       LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id
                      WHERE r.status = 'Checked in'
                      ORDER BY rm.room_no",
                ),
            ];
        }

        return Inertia::render('core2/restaurant/pos', [
            'tabs' => $tabs,
            'tab' => $tab,
            'outlets' => $outlets,
            'outletId' => $outletId,
            'canUse' => Gate::allows('pos.use'),
            'canSupervise' => $canSupervise,
            'hasOrder' => $order !== null,
            'data' => $data,
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'outlet_id' => ['required', 'string', 'max:36'],
            'order_type' => ['required', 'string', 'max:30'],
            'table_id' => ['nullable', 'string', 'max:36'],
            'reservation_id' => ['nullable', 'string', 'max:36'],
            'guest_name' => ['nullable', 'string', 'max:120'],
            'covers' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        [$id] = $this->pos->open($input['outlet_id'], $input, Me::of($request->user()));

        return redirect()->route('core2.pos.index', ['outlet' => $input['outlet_id'], 'order' => $id]);
    }

    public function add(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate([
            'menu_item_id' => ['required', 'string', 'max:36'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:50'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->pos->add($row, $input['menu_item_id'], (int) ($input['qty'] ?? 1), (string) ($input['notes'] ?? ''));

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    public function remove(string $order, string $line): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $this->pos->remove($row, $line);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    public function send(string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $sent = $this->pos->send($row);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with($sent > 0 ? 'success' : 'info', $sent > 0 ? "$sent dish(es) sent to the kitchen." : 'Nothing new to send.');
    }

    public function served(string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $this->pos->served($row);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    public function voidLine(Request $request, string $order, string $line): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'manager_username' => ['required', 'string', 'max:80'],
            'manager_pin' => ['required', 'string', 'max:6'],
        ]);
        $this->pos->voidLine(
            $row,
            $line,
            $input['reason'],
            (string) $request->user()->user_id,
            ['username' => $input['manager_username'], 'pin' => $input['manager_pin']],
        );

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    public function discount(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate([
            'kind' => ['required', 'string', 'in:amount,percent'],
            'value' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
            'manager_username' => ['nullable', 'string', 'max:80'],
            'manager_pin' => ['nullable', 'string', 'max:6'],
        ]);
        $amount = $this->pos->discount(
            $row,
            $input['kind'],
            (float) $input['value'],
            $input['reason'],
            (string) $request->user()->user_id,
            ['username' => $input['manager_username'] ?? '', 'pin' => $input['manager_pin'] ?? ''],
        );

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', 'Discount of ' . Format::money($amount) . ' applied.');
    }

    public function pay(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate([
            'method' => ['required', 'string', 'max:30'],
            'tendered' => ['nullable', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:64'],
            'cash_account' => ['nullable', 'string', 'max:16'],
        ]);
        $closed = $this->pos->close($row, 'pay', $input);
        $changeNote = ($closed['payment_method'] ?? '') === 'Cash'
            ? ' · change ' . Format::money((float) ($closed['amount_tendered'] ?? 0) - (float) ($closed['total'] ?? 0))
            : '';

        $redirect = redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', $closed['order_no'] . ' paid: ' . Format::money($closed['total']) . $changeNote . '.');
        if (!empty($closed['stock_note'])) {
            $redirect->with('warning', $closed['stock_note'] . '. The storekeeper was told.');
        }

        return $redirect;
    }

    public function room(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(['reservation_id' => ['nullable', 'string', 'max:36']]);
        $closed = $this->pos->close($row, 'room', ['reservation_id' => ($input['reservation_id'] ?? '') ?: $row['reservation_id']]);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', $closed['order_no'] . ' charged to room ' . ($closed['room_no'] ?? '') . ': ' . Format::money($closed['total']) . '.');
    }

    public function voidOrder(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'manager_username' => ['required', 'string', 'max:80'],
            'manager_pin' => ['required', 'string', 'max:6'],
        ]);
        $this->pos->voidOrder(
            $row,
            $input['reason'],
            (string) $request->user()->user_id,
            ['username' => $input['manager_username'], 'pin' => $input['manager_pin']],
        );

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id']])
            ->with('info', $row['order_no'] . ' voided.');
    }

    /** @return array<string, mixed> */
    private function requireOpenOrder(string $orderId): array
    {
        $row = $this->pos->order($orderId);
        if (!$row) {
            throw new RuleViolation('Order not found.');
        }
        if ($row['status'] !== 'Open') {
            throw new RuleViolation('This order is closed.');
        }

        return $row;
    }
}
