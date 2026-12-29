<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Hr3\Staffing\Availability;
use App\Http\Requests\Log1\Logistics\AssetRequest;
use App\Log1\Logistics\AssetService;
use App\Log1\Logistics\LogisticsQueries;
use App\Log1\Logistics\StockLedger;
use App\Models\User;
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
 * LOG1 Assets and maintenance.
 *   asset.view (own / department / all): see assets issued to me, my department's, or all.
 *   asset.manage:        register assets, issue them to employees and take them back. Assets still issued to
 *                        an employee block their HR4 Logistics clearance until returned.
 *   maintenance.request: report a broken asset or room item (work order).
 *   maintenance.manage:  assign, work on and complete work orders; use parts from a storeroom
 *                        (FIN: Dr 5300 Repairs and maintenance, Cr inventory); preventive maintenance.
 */
final class AssetsController
{
    public function __construct(private AssetService $assets, private Access $access, private LogisticsQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log1.logistics.assets.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Availability $availability): Response
    {
        $user = User::signedIn($request);
        $canManage = Gate::allows('asset.manage');
        $canMaintain = Gate::allows('maintenance.manage');
        $canReport = Gate::allows('maintenance.request');

        $tabs = [];
        if (Gate::allows('asset.view') || $canManage) {
            $tabs['register'] = $this->access->scope($user, 'asset.view') === 'own' && ! $canManage ? 'My assets' : 'Assets';
        }
        if ($canReport || $canMaintain) {
            $open = $canMaintain ? $this->assets->openWorkOrderCount() : 0;
            $tabs['maintenance'] = $open ? "Work orders ($open)" : 'Work orders';
        }
        if ($canMaintain) {
            $due = $this->assets->dueCount();
            $tabs['preventive'] = $due ? "Preventive maintenance ($due)" : 'Preventive maintenance';
        }
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : (string) array_key_first($tabs);

        $edit = $request->string('edit')->toString();
        $editing = null;
        if ($canManage && $edit !== '') {
            $editing = $edit === 'new' ? ['po_id' => $request->string('po')->toString()] : $this->assets->find($edit);
            if ($editing && ! empty($editing['po_id']) && empty($editing['asset_id'])) {
                $po = $this->assets->orderDefaults($editing['po_id']);
                $editing += $po ? ['supplier_id' => $po['supplier_id'], 'department_id' => $po['department_id'], 'purchase_date' => $po['order_date']] : [];
            }
        }

        $data = match ($tab) {
            'register' => $this->register($request, $canManage, $canMaintain),
            'maintenance' => $this->maintenance($request, $canMaintain, $availability),
            'preventive' => $this->preventive(),
            default => [],
        };
        $asIssue = $tab === 'register' && $editing === null && $canManage && ($data['view']['asset']['status'] ?? 'Disposed') !== 'Disposed';

        return Inertia::render('log1/logistics/assets', [
            'tabs' => $tabs,
            'tab' => $tab,
            'canManage' => $canManage,
            'canMaintain' => $canMaintain,
            'canReport' => $canReport,
            'data' => $data,
            'statuses' => AssetService::STATUSES,
            'priorities' => AssetService::PRIORITIES,
            'editing' => $editing === null ? null : [
                'asset' => $editing,
                'categories' => Lookups::types('asset_category', (string) ($editing['category'] ?? '')),
                'canManageTypes' => $this->access->scope($user, 'asset.manage') === 'all',
                'departments' => array_map(static fn (array $d): array => ['value' => $d['department_id'], 'label' => $d['name']], Lookups::departments()),
                'suppliers' => array_map(static fn (array $s): array => ['value' => $s['supplier_id'], 'label' => $s['name'].' · '.$s['category']],
                    $this->queries->suppliers()),
            ],
            'employees' => $asIssue && empty($data['view']['asset']['employee_id']) ? Lookups::employees() : [],
            'assetPick' => ! $asIssue && $editing === null && $canReport ? $this->assets->pickList() : [],
        ]);
    }

    /** @param array<string, mixed> $asset */
    private function visible(Request $request, array $asset): bool
    {
        return Gate::allows('asset.manage') || Gate::allows('maintenance.manage')
            || $this->access->can(User::signedIn($request), 'asset.view', ['employee_id' => $asset['employee_id'], 'department_id' => $asset['department_id']]);
    }

    /** @return array<string, mixed> */
    private function register(Request $request, bool $canManage, bool $canMaintain): array
    {
        $view = $request->filled('id') ? $this->assets->find($request->string('id')->toString()) : null;
        if ($view && ! $this->visible($request, $view)) {
            $view = null;
        }
        if ($view) {
            $ageMonths = $view['purchase_date'] ? max(0, (int) floor((time() - strtotime($view['purchase_date'])) / 2629746)) : null;

            return ['view' => [
                'asset' => $view,
                'bookValue' => $view['useful_life_months'] && $ageMonths !== null ? max(0, (float) $view['cost'] * (1 - $ageMonths / (int) $view['useful_life_months'])) : null,
                'history' => $this->queries->assetHistory((string) $view['asset_id']),
                'orders' => $this->queries->assetWorkOrders((string) $view['asset_id']),
            ]];
        }
        [$where, $params] = $canManage ? ['1 = 1', []] : $this->access->scopeWhere(User::signedIn($request), 'asset.view', 'a');
        $q = mb_substr(trim($request->string('q')->toString()), 0, 80);
        if ($q !== '') {
            $where .= ' AND (a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_no LIKE ? OR a.location LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
        }

        return [
            'view' => null,
            'q' => $q,
            'today' => date('Y-m-d'),
            'assets' => $this->queries->assets($where, $params),
        ];
    }

    /** @return array<string, array<mixed>|null> */
    private function maintenance(Request $request, bool $canMaintain, Availability $availability): array
    {
        $user = User::signedIn($request);
        $me = Me::of($user);
        $view = $request->filled('id') ? $this->assets->workOrder($request->string('id')->toString()) : null;
        if ($view && ! $canMaintain && $view['employee_id'] !== $me['employee_id']
            && ! $this->access->can($user, 'maintenance.request', ['employee_id' => $view['employee_id'], 'department_id' => $view['department_id']])) {
            $view = null;
        }
        if ($view) {
            $open = $canMaintain && in_array($view['status'], ['Open', 'In progress'], true);
            $technicians = [];
            if ($open) {
                $people = $this->queries->employeeNames();
                $technicians = array_map(static fn (array $row): array => ['value' => $row['id'], 'label' => $row['label'], 'disabled' => $row['disabled']],
                    $availability->options($people, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+4 hours')), $view['assigned_to']));
            }

            return ['view' => [
                'order' => $view,
                'parts' => $this->queries->partsUsed((string) $view['wo_id']),
                'canWork' => $open,
                'technicians' => $technicians,
                'items' => $open ? array_map(static fn (array $i): array => ['value' => $i['item_id'], 'label' => $i['name'].' ('.$i['unit'].') · '.$i['sku']],
                    $this->queries->stockItemOptions()) : [],
                'storerooms' => $open ? array_map(static fn (array $r): array => ['value' => $r['storeroom_id'], 'label' => $r['name']],
                    $this->queries->storerooms()) : [],
            ]];
        }
        [$where, $params] = $canMaintain ? ['1 = 1', []] : $this->access->scopeWhere($user, 'maintenance.request', 'w');

        return [
            'view' => null,
            'orders' => $this->queries->workOrders($where, $params, ListPage::from($request)),
        ];
    }

    /** @return array<string, mixed> */
    private function preventive(): array
    {
        return [
            'today' => date('Y-m-d'),
            'due' => $this->queries->assetsDueSoon(),
        ];
    }

    public function save(AssetRequest $request): RedirectResponse
    {
        $in = [];
        foreach (AssetService::FIELDS as $field) {
            $in[$field] = (string) $request->validated($field, '');
        }
        $in['purchase_date'] = self::date($in['purchase_date']);
        $in['next_maintenance'] = self::date($in['next_maintenance']);
        $id = $this->assets->save(trim((string) $request->validated('asset_id')), $in);

        return to_route('log1.logistics.assets.index', ['tab' => 'register', 'id' => $id])->with('success', __('Asset saved.'));
    }

    public function issue(AssetRequest $request, string $asset): RedirectResponse
    {
        $row = $this->assets->active($asset);
        $name = $this->assets->issue($row, (string) $request->validated('employee_id'), trim((string) $request->validated('note')), Me::of(User::signedIn($request)));

        return to_route('log1.logistics.assets.index', ['tab' => 'register', 'id' => $asset])->with('success', __(':value1 issued to :value2.', ['value1' => $row['asset_tag'], 'value2' => $name]));
    }

    public function takeBack(AssetRequest $request, string $asset): RedirectResponse
    {
        $row = $this->assets->active($asset);
        $condition = $this->assets->takeBack($row, (string) $request->validated('return_condition'), trim((string) $request->validated('note')), Me::of(User::signedIn($request)));
        $back = to_route('log1.logistics.assets.index', ['tab' => 'register', 'id' => $asset]);

        return $condition === 'Lost'
            ? $back->with('warning', __(':value1 recorded as lost. Add the value to the employee\'s final pay deductions in Separation if it applies.', ['value1' => $row['asset_tag']]))
            : $back->with('success', __(':value1 returned by :value2.', ['value1' => $row['asset_tag'], 'value2' => $row['holder']]));
    }

    public function report(AssetRequest $request): RedirectResponse
    {
        $user = User::signedIn($request);
        [$id, $no] = $this->assets->createWorkOrder((string) $request->validated('asset_id'), trim((string) $request->validated('issue')), trim((string) $request->validated('location')),
            (string) $request->validated('type'), (string) $request->validated('priority'), Gate::allows('maintenance.manage'), $this->access->for($user)['department_id'] ?? null, Me::of($user));

        return to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $id])->with('success', __(':value1 sent to maintenance.', ['value1' => $no]));
    }

    public function assign(AssetRequest $request, string $workOrder): RedirectResponse
    {
        $wo = $this->assets->openWorkOrder($workOrder);
        $warning = $this->assets->assign($wo, (string) $request->validated('assigned_to'), (string) $request->validated('priority'));
        $back = to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $workOrder])->with('success', __(':value1 is in progress.', ['value1' => $wo['wo_no']]));

        return $warning ? $back->with('warning', $warning) : $back;
    }

    public function parts(AssetRequest $request, string $workOrder): RedirectResponse
    {
        $wo = $this->assets->openWorkOrder($workOrder);
        $qty = is_numeric($request->validated('qty')) ? (float) $request->validated('qty') : 0.0;
        [$item, $value] = $this->assets->useParts($wo, (string) $request->validated('item_id'), (string) $request->validated('storeroom_id'), $qty,
            $this->access->for(User::signedIn($request))['department_id'] ?? null);

        return to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $workOrder])
            ->with('success', __(':value1 :value2 of :value3 used (:value4, charged to repairs).', ['value1' => StockLedger::quantity($qty), 'value2' => $item['unit'], 'value3' => $item['name'], 'value4' => Format::money($value)]));
    }

    public function close(AssetRequest $request, string $workOrder): RedirectResponse
    {
        $wo = $this->assets->openWorkOrder($workOrder);
        $done = $request->validated('decision') === 'done';
        $this->assets->close($wo, $done, trim((string) $request->validated('resolution')));

        return to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $workOrder])->with('success', $wo['wo_no'].($done ? ' completed.' : ' cancelled.'));
    }

    /** hr_date_in(): a valid Y-m-d date, or ''. */
    private static function date(string $value): string
    {
        $value = trim($value);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed && $parsed->format('Y-m-d') === $value ? $value : '';
    }
}
