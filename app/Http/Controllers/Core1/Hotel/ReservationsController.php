<?php

namespace App\Http\Controllers\Core1\Hotel;

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\GuestService;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\HotelQueries;
use App\Core1\Hotel\ReservationService;
use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Shared\Navigation\ModuleTabs;
use App\Support\Format;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** CORE1 Reservations: availability, bookings, online requests, room assignment, deposits, cancellations. */
final class ReservationsController
{
    public function __construct(
        private ReservationService $reservations,
        private HotelOperations $hotel,
        private HotelQueries $hotelQueries,
        private Folio $folio,
        private GuestService $guests,
        private Settings $settings,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('core1.reservations.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $today = date('Y-m-d');
        $counts = $this->reservations->counts();
        $tabs = [
            'upcoming' => $counts['upcoming'] > 0 ? "Arrivals (14 days) ({$counts['upcoming']})" : 'Arrivals (14 days)',
            'requests' => $counts['requests'] > 0 ? "Online requests ({$counts['requests']})" : 'Online requests',
            'availability' => 'Availability',
            'all' => 'All reservations',
            'new' => 'New reservation',
        ];
        $requested = $request->filled('new') ? 'new' : $request->string('tab')->toString();
        $tab = isset($tabs[$requested]) ? $requested : 'upcoming';

        $id = $request->string('id')->toString();
        $view = $id !== '' ? $this->detailData($id, $today) : null;
        if ($view !== null) {
            $tab = match ($view['reservation']['status']) {
                'Request' => 'requests',
                'Confirmed' => 'upcoming',
                default => 'all',
            };
            $request->attributes->set(ModuleTabs::SHOWN_TAB, $tab);
        }

        $data = [];
        if ($view === null) {
            if ($tab === 'new') {
                $stay = $this->stayAsked($request, $today);
                $data = [
                    'stay' => $stay,
                    'quotes' => $this->reservations->quotes($stay['arrival'], $stay['departure'], $stay['adults'] + $stay['children']),
                    'customers' => $this->guests->customers(),
                    'sources' => HotelOperations::SOURCES,
                    'depositNights' => (int) $this->settings->get('hotel_deposit_nights', '1'),
                ];
            } elseif ($tab === 'availability') {
                $from = $request->string('from')->toString();
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
                    $from = $today;
                }
                $data = [
                    'from' => $from,
                    'matrix' => $this->reservations->availabilityMatrix($from, 14),
                ];
            } else {
                $query = mb_substr(trim($request->string('q')->toString()), 0, 80);
                $data = [
                    'q' => $query,
                ] + $this->reservations->list($tab, $query, $request->integer('page') ?: 1);
            }
        }

        return Inertia::render('core1/hotel/reservations', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => $today,
            'view' => $view,
            'data' => $data,
        ]);
    }

    /** @return array{arrival: string, departure: string, adults: int, children: int} the stay a new booking asks for: tonight for two, until the desk says otherwise */
    private function stayAsked(Request $request, string $today): array
    {
        $date = static fn (string $value): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : '';
        $arrival = max($today, $date($request->string('arrival')->toString()));
        $departure = $date($request->string('departure')->toString());
        $next = date('Y-m-d', (int) strtotime("$arrival +1 day"));
        $last = date('Y-m-d', (int) strtotime("$arrival +90 days"));

        return [
            'arrival' => $arrival,
            'departure' => $departure > $arrival ? min($departure, $last) : $next,
            'adults' => max(1, min(12, $request->integer('adults') ?: 2)),
            'children' => max(0, min(10, $request->integer('children'))),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'type_id' => ['required', 'string', 'max:36'],
            'arrival' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:12'],
            'children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'string', 'max:128'],
            'phone' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:30'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'customer_id' => ['nullable', 'string', 'max:36'],
            'special_requests' => ['nullable', 'string', 'max:500'],
        ]);

        [$id, $no, $nights, $rate] = $this->reservations->create($input, (string) User::signedIn($request)->user_id, date('Y-m-d'));

        return redirect()->route('core1.reservations.index', ['id' => $id])
            ->with('success', __(':value1 confirmed: :value2 night(s), :value3.', ['value1' => $no, 'value2' => $nights, 'value3' => Format::money($rate * $nights)]));
    }

    public function confirm(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $this->reservations->confirm($res, (string) User::signedIn($request)->user_id);
        $emailNote = ! empty($res['guest_email'])
            ? (app()->isLocal() ? ' (Local mode: no email sent to the guest.)' : ' The guest is emailed.')
            : '';

        return redirect()->route('core1.reservations.index', ['id' => $res['reservation_id']])
            ->with('success', __(':value1 confirmed.:value2', ['value1' => $res['res_no'], 'value2' => $emailNote]));
    }

    public function decline(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $this->reservations->decline($res, (string) ($input['note'] ?? ''));

        return redirect()->route('core1.reservations.index', ['id' => $res['reservation_id']])
            ->with('info', __(':value1 declined.', ['value1' => $res['res_no']]));
    }

    public function assign(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate(['room_id' => ['required', 'string', 'max:36']]);
        $room = $this->reservations->assign($res, (string) $input['room_id']);

        return redirect()->route('core1.reservations.index', ['id' => $res['reservation_id']])
            ->with('success', __('Room :value1 assigned.', ['value1' => $room['room_no']]));
    }

    public function modify(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'arrival' => ['required', 'date_format:Y-m-d'],
            'departure' => ['required', 'date_format:Y-m-d'],
            'adults' => ['nullable', 'integer', 'min:1', 'max:12'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ]);
        [$nights, $rate, $unassigned] = $this->reservations->modify(
            $res,
            $input['arrival'],
            $input['departure'],
            (int) ($input['adults'] ?? $res['adults']),
            isset($input['rate']) ? (string) $input['rate'] : null,
            date('Y-m-d'),
        );

        $redirect = redirect()->route('core1.reservations.index', ['id' => $res['reservation_id']])
            ->with('success', __('Stay changed: :value1 night(s), :value2.', ['value1' => $nights, 'value2' => Format::money($rate * $nights)]));
        if ($unassigned) {
            $redirect->with('warning', __('Room :value1 is not free on the new dates, so it was unassigned.', ['value1' => $res['room_no']]));
        }

        return $redirect;
    }

    public function deposit(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'method' => ['nullable', 'string', 'max:30'],
            'reference' => ['nullable', 'string', 'max:64'],
            'cash_account' => ['nullable', 'string', 'max:16'],
            'form_key' => ['nullable', 'uuid'],
        ]);
        $amount = $this->reservations->deposit(
            $res,
            (float) $input['amount'],
            (string) ($input['method'] ?? 'Cash'),
            (string) ($input['reference'] ?? ''),
            (string) ($input['cash_account'] ?? '1010'),
            isset($input['form_key']) ? (string) $input['form_key'] : null,
        );

        return redirect()->route('core1.reservations.index', ['id' => $res['reservation_id']])
            ->with('success', __('Deposit of :value1 recorded and held in 2300 Guest deposits until check-in. Press Print slip beside it on the bill if the guest wants it on paper.', ['value1' => Format::money($amount)]));
    }

    public function cancel(Request $request, string $reservation): RedirectResponse
    {
        $res = $this->requireReservation($reservation);
        $input = $request->validate([
            'no_show' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
            'deposit' => ['nullable', 'string', 'in:keep,refund'],
            'cash_account' => ['nullable', 'string', 'max:16'],
        ]);
        $noShow = (bool) ($input['no_show'] ?? false);
        [$held, $keep] = $this->reservations->cancel(
            $res,
            $noShow,
            (string) ($input['note'] ?? ''),
            ($input['deposit'] ?? 'keep') === 'keep',
            (string) ($input['cash_account'] ?? '1010'),
            date('Y-m-d'),
        );
        $message = $res['res_no'].($noShow ? ' marked no-show.' : ' cancelled.')
            .($held > 0 ? ($keep ? ' The deposit of '.Format::money($held).' was kept as a fee.' : ' The deposit of '.Format::money($held).' was refunded.') : '');

        return redirect()->route('core1.reservations.index', ['id' => $res['reservation_id']])
            ->with('info', $message);
    }

    /** @return array<string, mixed> */
    private function requireReservation(string $id): array
    {
        $res = $this->hotel->findReservation($id);
        if (! $res) {
            throw new RuleViolation(__('Reservation not found.'));
        }

        return $res;
    }

    /** @return ?array<string, mixed> */
    private function detailData(string $id, string $today): ?array
    {
        $res = $this->hotel->findReservation($id);
        if (! $res) {
            return null;
        }
        $rooms = $this->hotelQueries->usableRoomsOfType((string) $res['type_id']);
        $freeRooms = array_values(array_filter(
            $rooms,
            fn (array $room): bool => $this->hotel->roomFree(
                (string) $room['room_id'],
                (string) $res['arrival'],
                (string) $res['departure'],
                (string) $res['reservation_id'],
            ),
        ));

        return [
            'reservation' => $res,
            'nights' => $this->hotel->nights((string) $res['arrival'], (string) $res['departure']),
            'heldDeposit' => $this->reservations->deposits((string) $res['reservation_id']),
            'balance' => $this->folio->balance((string) $res['reservation_id']),
            'availableCount' => $res['status'] === 'Request'
                ? $this->hotel->available((string) $res['type_id'], (string) $res['arrival'], (string) $res['departure'])
                : null,
            'items' => $this->hotelQueries->folioItems((string) $res['reservation_id']),
            'freeRooms' => $freeRooms,
            'trips' => $this->hotelQueries->trips((string) $res['reservation_id']),
            'payMethods' => HotelOperations::PAY_METHODS,
            'cashAccounts' => $this->hotel->cashAccounts(),
            'canOpenFrontdesk' => Gate::allows('frontdesk.manage'),
            'canRequestTrip' => Gate::allows('trip.request'),
            'today' => $today,
        ];
    }
}
