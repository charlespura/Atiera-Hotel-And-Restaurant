<?php

namespace App\Http\Controllers\Log2\Fleet;

use App\Log2\Fleet\FuelService;
use App\Models\User;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CostsController
{
    public function __construct(private FuelService $fuel) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');
        $target = route('log2.costs.index', absolute: false);

        return redirect()->away($target.($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request): Response
    {
        $tabs = [];
        if (Gate::allows('fuel.manage')) {
            $tabs['fuel'] = 'Fuel log';
        }
        if (Gate::allows('fleet.reports')) {
            $tabs['costs'] = 'Transport costs';
        }
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : array_key_first($tabs);
        $from = $this->date($request->string('from')->toString()) ?? date('Y-m-01');
        $to = $this->date($request->string('to')->toString()) ?? date('Y-m-d');

        return Inertia::render('log2/fleet/costs', [
            'tabs' => $tabs,
            'tab' => $tab,
            'from' => $from,
            'to' => $to,
            'today' => date('Y-m-d'),
            'report' => $tab === 'costs' ? $this->fuel->costs($from, $to) : null,
            'logs' => $tab === 'fuel' ? $this->fuel->log($from, $to) : [],
            'vehicles' => $tab === 'fuel' ? $this->fuel->vehicleOptions() : [],
            'cashAccounts' => $tab === 'fuel' ? $this->fuel->cashAccounts() : [],
            'departments' => $tab === 'fuel' ? Lookups::departments() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('fuel.manage');
        $data = $request->validate([
            'vehicle_id' => ['required', 'string', 'max:36'],
            'fuel_date' => ['nullable', 'date_format:Y-m-d'],
            'liters' => ['required', 'numeric', 'gt:0', 'max:99999999.99'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99'],
            'odometer' => ['nullable', 'integer', 'min:0'],
            'station' => ['nullable', 'string', 'max:120'],
            'receipt_no' => ['nullable', 'string', 'max:40'],
            'paid_from' => ['nullable', 'string', 'max:10'],
            'department_id' => ['nullable', 'string', 'max:36'],
        ], [
            'vehicle_id.required' => 'Choose the vehicle.',
            'liters.gt' => 'Enter the liters and the amount paid.',
            'amount.gt' => 'Enter the liters and the amount paid.',
        ]);
        $vehicle = $this->fuel->record($data['vehicle_id'], $data['fuel_date'] ?? date('Y-m-d'), $data, User::signedIn($request)->user_id);

        return to_route('log2.costs.index', ['tab' => 'fuel'])
            ->with('success', __('Fuel for :value1 recorded and posted to FIN.', ['value1' => $vehicle['plate_no']]));
    }

    private function date(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
