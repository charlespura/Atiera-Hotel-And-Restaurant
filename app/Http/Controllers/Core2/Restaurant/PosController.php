<?php

namespace App\Http\Controllers\Core2\Restaurant;

use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\HotelQueries;
use App\Core2\Restaurant\BillPapers;
use App\Core2\Restaurant\MenuService;
use App\Core2\Restaurant\PosService;
use App\Core2\Restaurant\RestaurantQueries;
use App\Exceptions\RuleViolation;
use App\Http\Requests\Core1\Hotel\SeniorPwdPeople;
use App\Models\User;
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
        private BillPapers $papers,
        private MenuService $menuService,
        private HotelOperations $hotel,
        private HotelQueries $hotelQueries,
        private RestaurantQueries $restaurant,
        private Settings $settings,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core2.pos.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $canSupervise = Gate::allows('pos.supervise');
        $outlets = $this->pos->outlets();
        $outletId = $this->pos->startOutlet($outlets, $request->string('outlet')->toString(), (string) $request->session()->get('pos_outlet', ''));
        $request->session()->put('pos_outlet', $outletId);

        $openCount = $outletId !== '' ? $this->pos->openCount($outletId) : 0;
        $tabs = ['floor' => $openCount > 0 ? "Tables and orders ($openCount)" : 'Tables and orders'];
        if ($canSupervise) {
            $tabs['sales'] = 'Sales';
        }
        $requested = $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'floor';

        $orderId = $request->string('order')->toString();
        $order = $orderId !== '' ? $this->pos->order($orderId) : null;

        $data = [];
        if (! $order && $tab === 'sales') {
            $day = $request->string('day')->toString();
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
                $day = date('Y-m-d');
            }
            $data = [
                'day' => $day,
                'sales' => $this->restaurant->daySales($outletId, $day),
                'actions' => $this->pos->managerActionReport($day),
            ];
        } elseif (! $order) {
            $data = [
                'tables' => $outletId !== '' ? $this->restaurant->tables($outletId) : [],
                'openOrders' => $outletId !== '' ? $this->pos->openOrders($outletId) : [],
            ];
        }

        return Inertia::render('core2/restaurant/pos', [
            'tabs' => $tabs,
            'tab' => $tab,
            'outlets' => $outlets,
            'outletId' => $outletId,
            'canUse' => Gate::allows('pos.use'),
            'canSupervise' => $canSupervise,
            // The bill, the menu and the till are separate, so adding a dish brings back only the bill.
            'bill' => $order === null ? null : fn (): array => [
                'order' => $order,
                'lines' => $this->pos->lines((string) $order['order_id']),
                'people' => (int) $order['benefit_count'] > 0 ? $this->pos->seniorPwdPeople((string) $order['order_id']) : [],
                'loyalty' => $this->pos->loyalty($order),
                'discountLimitPercent' => (float) $this->settings->get('pos_discount_manager_percent', 10),
            ],
            'menu' => fn (): array => $order !== null && $order['status'] === 'Open' ? $this->dishes() : [],
            'till' => fn (): array => [
                'cashAccounts' => $order !== null ? $this->hotel->cashAccounts() : [],
                'inhouseGuests' => $this->hotelQueries->inHouseGuests(),
            ],
            'data' => $data,
            // The copy just printed (printPaper), once: the page sends it to the printer.
            'paper' => fn (): ?array => ($print = (string) $request->session()->get('pos_print', '')) === '' ? null : $this->papers->paper($print),
        ]);
    }

    /** @return list<array<string, mixed>> the dishes that can be ordered now, with a photo when there is one */
    private function dishes(): array
    {
        $menu = $this->pos->menu();
        $photos = $this->menuService->menuPhotoUrls(array_column($menu, 'menu_item_id'));

        return array_map(static fn (array $dish): array => [
            'menu_item_id' => $dish['menu_item_id'], 'name' => $dish['name'], 'category' => $dish['category'], 'price' => $dish['price'],
            'photo' => $photos[$dish['menu_item_id']] ?? null,
        ], $menu);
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
        [$id] = $this->pos->open($input['outlet_id'], $input, Me::of(User::signedIn($request)));

        return redirect()->route('core2.pos.index', ['outlet' => $input['outlet_id'], 'order' => $id]);
    }

    public function add(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate([
            'dishes' => ['required', 'array', 'min:1', 'max:60'],
            'dishes.*.menu_item_id' => ['required', 'string', 'max:36'],
            'dishes.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
            'dishes.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->pos->addDishes($row, array_map(static fn (array $dish): array => [
            'menu_item_id' => (string) $dish['menu_item_id'], 'qty' => (int) $dish['qty'], 'notes' => (string) ($dish['notes'] ?? ''),
        ], array_values($input['dishes'])));

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    public function changeLine(Request $request, string $order, string $line): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(['qty' => ['required', 'integer', 'min:0', 'max:50'], 'notes' => ['nullable', 'string', 'max:255']]);
        $this->pos->changeLine($row, $line, (int) $input['qty'], (string) ($input['notes'] ?? ''));

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    /** The senior citizen / PWD discount: who gets it and how many diners share the bill. No people takes it off. */
    public function seniorPwd(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(SeniorPwdPeople::rules());
        $amount = $this->pos->seniorPwd($row, $input['people'] ?? [], (int) $input['sharing'], (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', $amount > 0
                ? __('Senior citizen / PWD discount applied: :amount off the bill.', ['amount' => Format::money($amount)])
                : __('The senior citizen / PWD discount is off this bill.'));
    }

    public function removeDiscount(string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $this->pos->removeDiscount($row);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __('The discount is off the bill.'));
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
            (string) User::signedIn($request)->user_id,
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
            (string) User::signedIn($request)->user_id,
            ['username' => $input['manager_username'] ?? '', 'pin' => $input['manager_pin'] ?? ''],
        );

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __('Discount of :value1 applied.', ['value1' => Format::money($amount)]));
    }

    public function attachMember(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(['lookup' => ['required', 'string', 'max:128']]);
        $member = $this->pos->attachMember($row, $input['lookup'], (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __(':name (:no) is on this bill.', ['name' => $member['guest_name'], 'no' => $member['member_no']]));
    }

    public function detachMember(string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $this->pos->detachMember($row);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']]);
    }

    public function pointsCode(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(['points' => ['required', 'integer', 'min:1', 'max:10000000']]);
        $code = $this->pos->sendPointsCode($row, (int) $input['points'], (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with($code === null ? 'success' : 'info', $code === null
                ? __('The code was emailed to the guest. Ask them to read it to you.')
                : __('No email is sent on this computer. The code is :code.', ['code' => $code]));
    }

    public function usePoints(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(['code' => ['required', 'digits:6']]);
        $used = $this->pos->usePoints($row, $input['code'], (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __(':points points used: :amount off the bill.', ['points' => number_format($used['points']), 'amount' => Format::money($used['amount'])]));
    }

    public function returnPoints(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $points = $this->pos->returnPoints($row, (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __('The guest got :points points back.', ['points' => number_format($points)]));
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
            ? ' · change '.Format::money((float) ($closed['amount_tendered'] ?? 0) - (float) ($closed['total'] ?? 0))
            : '';

        $redirect = redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __(':value1 paid: :value2:value3.', ['value1' => $closed['order_no'], 'value2' => Format::money($closed['total']), 'value3' => $changeNote]));
        $earned = $this->pos->loyalty($closed)['earned'];
        if ($earned > 0) {
            $redirect->with('info', __('The guest earned :points loyalty points.', ['points' => number_format($earned)]));
        }
        if (! empty($closed['stock_note'])) {
            $redirect->with('warning', __(':value1. The storekeeper was told.', ['value1' => $closed['stock_note']]));
        }

        return $redirect;
    }

    public function room(Request $request, string $order): RedirectResponse
    {
        $row = $this->requireOpenOrder($order);
        $input = $request->validate(['reservation_id' => ['nullable', 'string', 'max:36']]);
        $closed = $this->pos->close($row, 'room', ['reservation_id' => ($input['reservation_id'] ?? '') ?: $row['reservation_id']]);

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id'], 'order' => $row['order_id']])
            ->with('success', __(':value1 charged to room :value2: :value3.', ['value1' => $closed['order_no'], 'value2' => $closed['room_no'] ?? '', 'value3' => Format::money($closed['total'])]));
    }

    /** Print the bill, the receipt or the room slip, whichever this order is at. Whoever can open the bill can print it. */
    public function printPaper(Request $request, string $order): RedirectResponse
    {
        $print = $this->papers->print($order, (string) User::signedIn($request)->getAuthIdentifier());

        return redirect()->route('core2.pos.index', ['order' => $order])->with('pos_print', $print);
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
            (string) User::signedIn($request)->user_id,
            ['username' => $input['manager_username'], 'pin' => $input['manager_pin']],
        );

        return redirect()->route('core2.pos.index', ['outlet' => $row['outlet_id']])
            ->with('info', __(':value1 voided.', ['value1' => $row['order_no']]));
    }

    /** @return array<string, mixed> */
    private function requireOpenOrder(string $orderId): array
    {
        $row = $this->pos->order($orderId);
        if (! $row) {
            throw new RuleViolation(__('Order not found.'));
        }
        if ($row['status'] !== 'Open') {
            throw new RuleViolation(__('This order is closed.'));
        }

        return $row;
    }
}
