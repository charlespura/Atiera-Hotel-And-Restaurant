<?php

namespace App\Http\Controllers\Log2\Fleet;

use App\Exceptions\RuleViolation;
use App\Hr3\Staffing\Availability;
use App\Http\Requests\Log2\Fleet\TripRequest;
use App\Log2\Fleet\FleetQueries;
use App\Log2\Fleet\FuelService;
use App\Log2\Fleet\TripService;
use App\Models\User;
use App\Support\Access;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Me;
use App\Support\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class TripsController
{
    public function __construct(private TripService $trips, private Access $access, private FleetQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log2.trips.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Availability $availability, FuelService $fuel): Response
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $canDispatch = Gate::allows('trip.dispatch');
        $canRequest = Gate::allows('trip.request');
        $tabs = $this->tabs($request, $me, $canDispatch);
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs);
        $id = $request->string('id')->toString();
        $view = $id !== '' ? $this->trips->find($id) : null;
        if ($view && ! $canDispatch && $view['employee_id'] !== $me['employee_id'] && $view['driver_id'] !== $me['employee_id'] && ! $this->access->can($user, 'trip.request', Target::of($view))) {
            abort(403);
        }
        $reservationId = $request->string('reservation')->toString();
        $prefill = $reservationId !== '' ? TripService::reservation($reservationId) : null;
        $showForm = $canRequest && ($request->filled('new') || $prefill);
        $driving = $view && $view['driver_id'] && $view['driver_id'] === $me['employee_id'];

        $detail = null;
        if ($view) {
            $drivers = [];
            if ($view['status'] === 'Requested' && $canDispatch) {
                $people = [];
                foreach ($this->queries->activeDrivers() as $row) {
                    $people[$row['employee_id']] = $row['name'].($row['license_expiry'] < date('Y-m-d') ? ' (license expired)' : '');
                }
                $drivers = array_map(static fn (array $row): array => ['value' => $row['id'], 'label' => $row['label'], 'disabled' => $row['disabled']],
                    $availability->options($people, $view['depart_at'], $view['return_at']));
            }
            $detail = [
                'fuel' => $this->queries->tripFuel((string) $view['trip_id']),
                'canAssign' => $view['status'] === 'Requested' && $canDispatch,
                'canStart' => $view['status'] === 'Approved' && ($driving || $canDispatch),
                'canFinish' => $view['status'] === 'Dispatched' && ($driving || $canDispatch),
                'canCancel' => in_array($view['status'], ['Requested', 'Approved'], true) && ($view['employee_id'] === $me['employee_id'] || $canDispatch),
                'odometer' => $view['vehicle_id'] ? $this->queries->odometer((string) $view['vehicle_id']) : 0,
                'vehicles' => $view['status'] === 'Requested' && $canDispatch ? $fuel->vehicleOptions() : [],
                'drivers' => $drivers,
                'cashAccounts' => $view['status'] === 'Dispatched' ? $fuel->cashAccounts() : [],
            ];
        }

        $form = null;
        if ($showForm) {
            $types = Lookups::types('fleet_trip_type');
            $standard = $this->queries->standardTripType();
            $form = [
                'types' => $types,
                'defaultType' => $prefill ? (Lookups::typeSystemName('fleet_trip_type', 'guest_transfer') ?: 'Guest transfer') : $standard,
                'canManageTypes' => $this->access->scope($user, 'vehicle.manage') === 'all',
                'pickAnyDepartment' => $this->access->scope($user, 'trip.request') === 'all',
                'departments' => Lookups::departments(),
                'myDepartment' => $me['department_id'],
                'purchaseOrders' => array_map(static fn (array $row): array => ['value' => $row['po_id'], 'label' => $row['po_no'].' · '.$row['name']],
                    $this->queries->openPurchaseOrders()),
                'transferFee' => $this->trips->transferFee(),
                'reservation' => $prefill ? [
                    'reservation_id' => $prefill['reservation_id'],
                    'res_no' => $prefill['res_no'],
                    'guest_name' => $prefill['guest_name'],
                    'arrival' => $prefill['arrival'],
                    'passengers' => (int) $prefill['adults'] + (int) $prefill['children'],
                ] : null,
                'now' => ['date' => date('Y-m-d'), 'depart' => date('H:i', strtotime('+1 hour')), 'return' => date('H:i', strtotime('+4 hours'))],
            ];
        }

        $list = null;
        if (! $view) {
            [$where, $params] = match ($tab) {
                'queue' => ["t.status = 'Requested'", []],
                'board' => ["t.status IN ('Approved', 'Dispatched')", []],
                'driver' => ["t.driver_id = ? AND t.status IN ('Approved', 'Dispatched', 'Completed')", [$me['employee_id'] ?? '']],
                'all' => ['1 = 1', []],
                default => $this->access->scopeWhere($user, 'trip.request', 't'),
            };
            $list = $this->queries->trips($where, $params, in_array($tab, ['queue', 'board', 'driver'], true), ListPage::from($request));
        }

        return Inertia::render('log2/fleet/trips', [
            'tabs' => $tabs,
            'tab' => $tab,
            'view' => $view,
            'detail' => $detail,
            'trips' => $list,
            'form' => $form,
            'canRequest' => $canRequest,
        ]);
    }

    public function store(TripRequest $request): RedirectResponse
    {
        Gate::authorize('trip.request');
        $user = User::signedIn($request);
        $in = array_intersect_key($request->validated(), array_flip(['trip_type', 'purpose', 'reservation_id', 'po_id', 'depart_date', 'depart_time', 'return_date', 'return_time', 'pickup', 'destination', 'passengers']));
        $charge = $request->validated('charge_amount');
        try {
            [$id, $no] = $this->trips->request(Me::of($user), $this->access->departmentFor($user, 'trip.request', $request->validated('department_id')), $in, is_numeric($charge) ? (float) $charge : null);
        } catch (RuleViolation $error) {
            $reservationId = (string) $request->validated('reservation_id');
            $back = ['new' => 1] + ($reservationId !== '' ? ['reservation' => $reservationId] : []);

            return to_route('log2.trips.index', $back)->withInput()->with('danger', $error->getMessage());
        }

        return to_route('log2.trips.index', ['id' => $id])->with('success', __(':value1 sent to the dispatcher.', ['value1' => $no]));
    }

    public function approve(TripRequest $request, string $trip): RedirectResponse
    {
        Gate::authorize('trip.dispatch');
        $row = $this->trip($trip);
        $redirect = to_route('log2.trips.index', ['id' => $row['trip_id']]);
        foreach ($this->trips->approve($row, (string) $request->validated('vehicle_id'), (string) $request->validated('driver_id'), trim((string) $request->validated('note')), User::signedIn($request)->user_id) as [$type, $message]) {
            $redirect->with($type, $message);
        }

        return $redirect;
    }

    public function reject(TripRequest $request, string $trip): RedirectResponse
    {
        Gate::authorize('trip.dispatch');
        $row = $this->trip($trip);
        $this->trips->reject($row, trim((string) $request->validated('note')), User::signedIn($request)->user_id);

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('info', __(':value1 rejected.', ['value1' => $row['trip_no']]));
    }

    public function start(TripRequest $request, string $trip): RedirectResponse
    {
        $row = $this->trip($trip);
        $this->driverOrDispatcher($request, $row, 'Only the assigned driver or the dispatcher can start this trip.');
        $odometer = $request->validated('odometer_start');
        $this->trips->start($row, is_string($odometer) || is_int($odometer) ? trim((string) $odometer) : null);

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('success', __(':value1 started. Drive safely.', ['value1' => $row['trip_no']]));
    }

    public function finish(TripRequest $request, string $trip): RedirectResponse
    {
        $row = $this->trip($trip);
        $this->driverOrDispatcher($request, $row, 'Only the assigned driver or the dispatcher can finish this trip.');
        $number = static fn ($value): float => is_numeric($value) ? (float) $value : 0.0;
        $message = $this->trips->finish($row, (int) $request->validated('odometer_end'), [
            'liters' => $number($request->validated('liters')),
            'amount' => $number($request->validated('fuel_amount')),
            'station' => trim((string) $request->validated('station')),
            'receipt_no' => trim((string) $request->validated('receipt_no')),
            'paid_from' => (string) $request->validated('paid_from'),
        ], User::signedIn($request)->user_id);

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('success', $message);
    }

    public function cancel(TripRequest $request, string $trip): RedirectResponse
    {
        $row = $this->trip($trip);
        if ($row['employee_id'] !== Me::of(User::signedIn($request))['employee_id'] && ! Gate::allows('trip.dispatch')) {
            abort(403);
        }
        $this->trips->cancel($row, trim((string) $request->validated('note')));

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('info', __(':value1 cancelled.', ['value1' => $row['trip_no']]));
    }

    /** @return array<string, mixed> */
    private function trip(string $id): array
    {
        return $this->trips->find($id) ?? throw new RuleViolation(__('Trip not found.'));
    }

    /** @param array<string, mixed> $trip */
    private function driverOrDispatcher(Request $request, array $trip, string $message): void
    {
        $me = Me::of(User::signedIn($request));
        $driving = $trip['driver_id'] && $trip['driver_id'] === $me['employee_id'];
        if (! $driving && ! Gate::allows('trip.dispatch')) {
            abort(403, $message);
        }
    }

    /**
     * @param array<string, string|null> $me
     * @return array<string, string> tab => label with its count
     */
    private function tabs(Request $request, array $me, bool $canDispatch): array
    {
        $count = static fn (string $label, int $n): string => $n > 0 ? "$label ($n)" : $label;
        $tabs = [];
        if ($canDispatch) {
            $tabs['queue'] = $count('To approve', $this->queries->tripsToApprove());
            $tabs['board'] = $count('Dispatch board', $this->queries->tripsOnBoard());
        }
        if (Gate::allows('trip.drive')) {
            $tabs['driver'] = $count('My driving', $this->queries->tripsForDriver((string) ($me['employee_id'] ?? '')));
        }
        if (Gate::allows('trip.request')) {
            $tabs['mine'] = $this->access->scope(User::signedIn($request), 'trip.request') === 'own' ? 'My requests' : 'Requests';
        }
        if ($canDispatch) {
            $tabs['all'] = 'All trips';
        }

        return $tabs;
    }
}
