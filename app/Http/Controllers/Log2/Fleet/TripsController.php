<?php

namespace App\Http\Controllers\Log2\Fleet;

use App\Hr3\Staffing\Availability;
use App\Log2\Fleet\FuelService;
use App\Log2\Fleet\TripService;
use App\Support\Access;
use App\Support\Db;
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
    public function __construct(private TripService $trips, private Access $access)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('log2.trips.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, Availability $availability, FuelService $fuel): Response
    {
        $user = $request->user();
        $me = Me::of($user);
        $canDispatch = Gate::allows('trip.dispatch');
        $canRequest = Gate::allows('trip.request');
        $tabs = $this->tabs($request, $me, $canDispatch);
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs);
        $id = $request->string('id')->toString();
        $view = $id !== '' ? $this->trips->find($id) : null;
        if ($view && !$canDispatch && $view['employee_id'] !== $me['employee_id'] && $view['driver_id'] !== $me['employee_id'] && !$this->access->can($user, 'trip.request', Target::of($view))) {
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
                foreach (Db::all("SELECT d.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.license_expiry FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id WHERE d.is_active = 1 AND e.status IN (1, 2) ORDER BY name") as $row) {
                    $people[$row['employee_id']] = $row['name'] . ($row['license_expiry'] < date('Y-m-d') ? ' (license expired)' : '');
                }
                $drivers = array_map(static fn (array $row): array => ['value' => $row['id'], 'label' => $row['label'], 'disabled' => $row['disabled']],
                    $availability->options($people, $view['depart_at'], $view['return_at']));
            }
            $detail = [
                'fuel' => Db::all('SELECT fuel_id, fuel_date, liters, amount, station FROM fleet_fuel_logs WHERE trip_id = ?', [$view['trip_id']]),
                'canAssign' => $view['status'] === 'Requested' && $canDispatch,
                'canStart' => $view['status'] === 'Approved' && ($driving || $canDispatch),
                'canFinish' => $view['status'] === 'Dispatched' && ($driving || $canDispatch),
                'canCancel' => in_array($view['status'], ['Requested', 'Approved'], true) && ($view['employee_id'] === $me['employee_id'] || $canDispatch),
                'odometer' => $view['vehicle_id'] ? (int) Db::val('SELECT odometer FROM fleet_vehicles WHERE vehicle_id = ?', [$view['vehicle_id']]) : 0,
                'vehicles' => $view['status'] === 'Requested' && $canDispatch ? $fuel->vehicleOptions() : [],
                'drivers' => $drivers,
                'cashAccounts' => $view['status'] === 'Dispatched' ? $fuel->cashAccounts() : [],
            ];
        }

        $form = null;
        if ($showForm) {
            $types = Lookups::types('fleet_trip_type');
            $standard = (string) (Db::val('SELECT name FROM hr_configurable_types WHERE group_key = ? AND behavior_key = ? AND is_active = 1 ORDER BY sort_order, name LIMIT 1', ['fleet_trip_type', 'standard']) ?: '');
            $form = [
                'types' => $types,
                'defaultType' => $prefill ? (Lookups::typeSystemName('fleet_trip_type', 'guest_transfer') ?: 'Guest transfer') : $standard,
                'canManageTypes' => $this->access->scope($user, 'vehicle.manage') === 'all',
                'pickAnyDepartment' => $this->access->scope($user, 'trip.request') === 'all',
                'departments' => Lookups::departments(),
                'myDepartment' => $me['department_id'],
                'purchaseOrders' => array_map(static fn (array $row): array => ['value' => $row['po_id'], 'label' => $row['po_no'] . ' · ' . $row['name']],
                    Db::all("SELECT po.po_id, po.po_no, s.name FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.status IN ('Issued', 'Partially received') ORDER BY po.po_no")),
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

        $list = [];
        if (!$view) {
            [$where, $params] = match ($tab) {
                'queue' => ["t.status = 'Requested'", []],
                'board' => ["t.status IN ('Approved', 'Dispatched')", []],
                'driver' => ["t.driver_id = ? AND t.status IN ('Approved', 'Dispatched', 'Completed')", [$me['employee_id'] ?? '']],
                'all' => ['1 = 1', []],
                default => $this->access->scopeWhere($user, 'trip.request', 't'),
            };
            $list = Db::all(
                "SELECT t.trip_id, t.trip_no, t.trip_type, t.purpose, t.pickup, t.destination, t.depart_at, t.return_at, t.status,
                        v.plate_no, CONCAT(d.first_name, ' ', d.last_name) AS driver_name, CONCAT(r.first_name, ' ', r.last_name) AS requester
                   FROM fleet_trips t LEFT JOIN fleet_vehicles v ON v.vehicle_id = t.vehicle_id LEFT JOIN employees d ON d.employee_id = t.driver_id LEFT JOIN employees r ON r.employee_id = t.employee_id
                  WHERE $where ORDER BY " . (in_array($tab, ['queue', 'board', 'driver'], true) ? 't.depart_at' : 't.created_at DESC'),
                $params,
            );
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

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('trip.request');
        $user = $request->user();
        $in = $request->only(['trip_type', 'purpose', 'reservation_id', 'po_id', 'depart_date', 'depart_time', 'return_date', 'return_time', 'pickup', 'destination', 'passengers']);
        $charge = $request->input('charge_amount');
        try {
            [$id, $no] = $this->trips->request(Me::of($user), $this->access->departmentFor($user, 'trip.request', $request->input('department_id')), $in, is_numeric($charge) ? (float) $charge : null);
        } catch (\App\Exceptions\RuleViolation $error) {
            $back = ['new' => 1] + ((string) $request->input('reservation_id') !== '' ? ['reservation' => $request->input('reservation_id')] : []);

            return to_route('log2.trips.index', $back)->withInput()->with('danger', $error->getMessage());
        }

        return to_route('log2.trips.index', ['id' => $id])->with('success', "$no sent to the dispatcher.");
    }

    public function approve(Request $request, string $trip): RedirectResponse
    {
        Gate::authorize('trip.dispatch');
        $row = $this->trip($trip);
        $redirect = to_route('log2.trips.index', ['id' => $row['trip_id']]);
        foreach ($this->trips->approve($row, (string) $request->input('vehicle_id'), (string) $request->input('driver_id'), trim((string) $request->input('note')), $request->user()->user_id) as [$type, $message]) {
            $redirect->with($type, $message);
        }

        return $redirect;
    }

    public function reject(Request $request, string $trip): RedirectResponse
    {
        Gate::authorize('trip.dispatch');
        $row = $this->trip($trip);
        $this->trips->reject($row, trim((string) $request->input('note')), $request->user()->user_id);

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('info', $row['trip_no'] . ' rejected.');
    }

    public function start(Request $request, string $trip): RedirectResponse
    {
        $row = $this->trip($trip);
        $this->driverOrDispatcher($request, $row, 'Only the assigned driver or the dispatcher can start this trip.');
        $odometer = $request->input('odometer_start');
        $this->trips->start($row, is_string($odometer) || is_int($odometer) ? trim((string) $odometer) : null);

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('success', $row['trip_no'] . ' started. Drive safely.');
    }

    public function finish(Request $request, string $trip): RedirectResponse
    {
        $row = $this->trip($trip);
        $this->driverOrDispatcher($request, $row, 'Only the assigned driver or the dispatcher can finish this trip.');
        $number = static fn ($value): float => is_numeric($value) ? (float) $value : 0.0;
        $message = $this->trips->finish($row, (int) $request->input('odometer_end'), [
            'liters' => $number($request->input('liters')),
            'amount' => $number($request->input('fuel_amount')),
            'station' => trim((string) $request->input('station')),
            'receipt_no' => trim((string) $request->input('receipt_no')),
            'paid_from' => (string) $request->input('paid_from'),
        ], $request->user()->user_id);

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('success', $message);
    }

    public function cancel(Request $request, string $trip): RedirectResponse
    {
        $row = $this->trip($trip);
        if ($row['employee_id'] !== Me::of($request->user())['employee_id'] && !Gate::allows('trip.dispatch')) {
            abort(403);
        }
        $this->trips->cancel($row, trim((string) $request->input('note')));

        return to_route('log2.trips.index', ['id' => $row['trip_id']])->with('info', $row['trip_no'] . ' cancelled.');
    }

    private function trip(string $id): array
    {
        return $this->trips->find($id) ?? throw new \App\Exceptions\RuleViolation('Trip not found.');
    }

    private function driverOrDispatcher(Request $request, array $trip, string $message): void
    {
        $me = Me::of($request->user());
        $driving = $trip['driver_id'] && $trip['driver_id'] === $me['employee_id'];
        if (!$driving && !Gate::allows('trip.dispatch')) {
            abort(403, $message);
        }
    }

    /** @return array<string, string> tab => label with its count */
    private function tabs(Request $request, array $me, bool $canDispatch): array
    {
        $count = static fn (string $label, int $n): string => $n > 0 ? "$label ($n)" : $label;
        $tabs = [];
        if ($canDispatch) {
            $tabs['queue'] = $count('To approve', (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE status = 'Requested'"));
            $tabs['board'] = $count('Dispatch board', (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE status IN ('Approved', 'Dispatched')"));
        }
        if (Gate::allows('trip.drive')) {
            $tabs['driver'] = $count('My driving', (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE driver_id = ? AND status IN ('Approved', 'Dispatched')", [$me['employee_id'] ?? '']));
        }
        if (Gate::allows('trip.request')) {
            $tabs['mine'] = $this->access->scope($request->user(), 'trip.request') === 'own' ? 'My requests' : 'Requests';
        }
        if ($canDispatch) {
            $tabs['all'] = 'All trips';
        }

        return $tabs;
    }
}
