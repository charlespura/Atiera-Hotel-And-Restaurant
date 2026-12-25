<?php

namespace App\Http\Controllers\Log2\Fleet;

use App\Log2\Fleet\FleetQueries;
use App\Log2\Fleet\VehicleService;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class VehiclesController
{
    private const TABS = ['vehicles' => 'Vehicles', 'drivers' => 'Drivers'];

    public function __construct(private VehicleService $vehicles, private FleetQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log2.vehicles.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $tab = $request->string('tab')->toString();
        $tab = isset(self::TABS[$tab]) ? $tab : 'vehicles';
        $id = $request->string('id')->toString();
        $view = $tab === 'vehicles' && $id !== '' && $id !== 'new' ? $this->vehicles->find($id) : null;
        $detail = null;
        if ($view) {
            $fuel = $this->queries->fuelSince((string) $view['vehicle_id'], now()->subDays(30)->toDateString());
            $detail = [
                'fuelLiters' => $fuel['liters'],
                'fuelAmount' => $fuel['amount'],
                'orders' => $this->queries->vehicleWorkOrders((string) $view['vehicle_id']),
            ];
        }

        return Inertia::render('log2/fleet/vehicles', [
            'tabs' => self::TABS,
            'tab' => $tab,
            'today' => date('Y-m-d'),
            'expiring' => $this->vehicles->expiring(30),
            'view' => $view,
            'detail' => $detail,
            'vehicles' => $tab === 'vehicles' && ! $view ? $this->queries->vehicles(date('Y-m-d')) : [],
            'drivers' => $tab === 'drivers' ? $this->queries->drivers() : [],
            'vehicleTypes' => Lookups::types('vehicle_type', $view['type'] ?? null),
            'fuelTypes' => Lookups::types('vehicle_fuel', $view['fuel_type'] ?? null),
            'canManageTypes' => $access->scope(User::signedIn($request), 'vehicle.manage') === 'all',
            'departments' => Lookups::departments(),
            'assets' => array_map(static fn (array $row): array => ['value' => $row['asset_id'], 'label' => $row['asset_tag'].' · '.$row['name']],
                $this->queries->vehicleAssets()),
            'employees' => $tab === 'drivers' ? Lookups::employees() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $in = $request->validate([
            'vehicle_id' => ['nullable', 'string', 'max:36'],
            'plate_no' => ['nullable', 'string', 'max:15'],
            'name' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'string', 'max:60'],
            'seats' => ['nullable', 'integer'],
            'fuel_type' => ['nullable', 'string', 'max:60'],
            'odometer' => ['nullable', 'integer'],
            'or_cr_expiry' => ['nullable', 'date_format:Y-m-d'],
            'insurance_expiry' => ['nullable', 'date_format:Y-m-d'],
            'department_id' => ['nullable', 'string', 'max:36'],
            'asset_id' => ['nullable', 'string', 'max:36'],
            'notes' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', 'string', 'max:30'],
        ]);
        [$id, $plate] = $this->vehicles->save((string) ($in['vehicle_id'] ?? ''), $in);

        return to_route('log2.vehicles.index', ['tab' => 'vehicles', 'id' => $id])->with('success', __(':value1 saved.', ['value1' => $plate]));
    }

    public function maintenance(Request $request): RedirectResponse
    {
        $in = $request->validate([
            'vehicle_id' => ['required', 'string', 'max:36'],
            'issue' => ['nullable', 'string', 'max:500'],
            'type' => ['nullable', 'string'],
            'priority' => ['nullable', 'string'],
        ]);
        [$vehicle, $woNo] = $this->vehicles->sendToMaintenance($in['vehicle_id'], trim((string) ($in['issue'] ?? '')), (string) ($in['type'] ?? ''), (string) ($in['priority'] ?? ''), Me::of(User::signedIn($request)));

        return to_route('log2.vehicles.index', ['tab' => 'vehicles', 'id' => $vehicle['vehicle_id']])
            ->with('success', __(':value1 sent to LOG1 maintenance. :value2 is out of the dispatch list until it is done.', ['value1' => $woNo, 'value2' => $vehicle['plate_no']]));
    }

    public function driver(Request $request): RedirectResponse
    {
        $in = $request->validate([
            'employee_id' => ['nullable', 'string', 'max:36'],
            'license_no' => ['nullable', 'string', 'max:30'],
            'license_type' => ['nullable', 'string'],
            'license_expiry' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $message = $this->vehicles->saveDriver((string) ($in['employee_id'] ?? ''), (string) ($in['license_no'] ?? ''), (string) ($in['license_type'] ?? ''),
            ($in['license_expiry'] ?? null) ?: null, ($in['is_active'] ?? '1') !== '0', (string) ($in['notes'] ?? ''));

        return to_route('log2.vehicles.index', ['tab' => 'drivers'])->with('success', $message);
    }
}
