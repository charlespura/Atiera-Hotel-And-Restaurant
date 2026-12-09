<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Hr3\Staffing\Availability;
use App\Log1\Logistics\AssetService;
use App\Log1\Logistics\StockLedger;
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
    public function __construct(private AssetService $assets, private Access $access)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('log1.logistics.assets.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, Availability $availability): Response
    {
        $user = $request->user();
        $canManage = Gate::allows('asset.manage');
        $canMaintain = Gate::allows('maintenance.manage');
        $canReport = Gate::allows('maintenance.request');

        $tabs = [];
        if (Gate::allows('asset.view') || $canManage) {
            $tabs['register'] = $this->access->scope($user, 'asset.view') === 'own' && !$canManage ? 'My assets' : 'Assets';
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
            if ($editing && !empty($editing['po_id']) && empty($editing['asset_id'])) {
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
                'suppliers' => array_map(static fn (array $s): array => ['value' => $s['supplier_id'], 'label' => $s['name'] . ' · ' . $s['category']],
                    Db::all("SELECT supplier_id, name, category FROM suppliers WHERE status <> 'Blacklisted' ORDER BY name")),
            ],
            'employees' => $asIssue && empty($data['view']['asset']['employee_id']) ? Lookups::employees() : [],
            'assetPick' => !$asIssue && $editing === null && $canReport ? $this->assets->pickList() : [],
        ]);
    }

    private function visible(Request $request, array $asset): bool
    {
        return Gate::allows('asset.manage') || Gate::allows('maintenance.manage')
            || $this->access->can($request->user(), 'asset.view', ['employee_id' => $asset['employee_id'], 'department_id' => $asset['department_id']]);
    }

    private function register(Request $request, bool $canManage, bool $canMaintain): array
    {
        $view = $request->filled('id') ? $this->assets->find($request->string('id')->toString()) : null;
        if ($view && !$this->visible($request, $view)) {
            $view = null;
        }
        if ($view) {
            $ageMonths = $view['purchase_date'] ? max(0, (int) floor((time() - strtotime($view['purchase_date'])) / 2629746)) : null;

            return ['view' => [
                'asset' => $view,
                'bookValue' => $view['useful_life_months'] && $ageMonths !== null ? max(0, (float) $view['cost'] * (1 - $ageMonths / (int) $view['useful_life_months'])) : null,
                'history' => Db::all("SELECT h.assignment_id, h.issued_at, h.returned_at, h.return_condition, CONCAT(e.first_name, ' ', e.last_name) AS name
                                        FROM asset_assignments h JOIN employees e ON e.employee_id = h.employee_id WHERE h.asset_id = ? ORDER BY h.issued_at DESC", [$view['asset_id']]),
                'orders' => Db::all('SELECT wo_id, wo_no, type, issue, status, parts_cost, created_at FROM maintenance_orders WHERE asset_id = ? ORDER BY created_at DESC LIMIT 20', [$view['asset_id']]),
            ]];
        }
        [$where, $params] = $canManage ? ['1 = 1', []] : $this->access->scopeWhere($request->user(), 'asset.view', 'a');
        $q = mb_substr(trim($request->string('q')->toString()), 0, 80);
        if ($q !== '') {
            $where .= ' AND (a.asset_tag LIKE ? OR a.name LIKE ? OR a.serial_no LIKE ? OR a.location LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
        }

        return [
            'view' => null,
            'q' => $q,
            'today' => date('Y-m-d'),
            'assets' => Db::all("SELECT a.asset_id, a.asset_tag, a.name, a.category, a.location, a.status, a.next_maintenance, d.name AS department_name, CONCAT(e.first_name, ' ', e.last_name) AS holder
                                   FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id LEFT JOIN employees e ON e.employee_id = a.employee_id
                                  WHERE $where ORDER BY a.status = 'Disposed', a.asset_tag", $params),
        ];
    }

    private function maintenance(Request $request, bool $canMaintain, Availability $availability): array
    {
        $user = $request->user();
        $me = Me::of($user);
        $view = $request->filled('id') ? $this->assets->workOrder($request->string('id')->toString()) : null;
        if ($view && !$canMaintain && $view['employee_id'] !== $me['employee_id']
            && !$this->access->can($user, 'maintenance.request', ['employee_id' => $view['employee_id'], 'department_id' => $view['department_id']])) {
            $view = null;
        }
        if ($view) {
            $open = $canMaintain && in_array($view['status'], ['Open', 'In progress'], true);
            $technicians = [];
            if ($open) {
                $people = array_column(Db::all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees WHERE status IN (1, 2) ORDER BY name"), 'name', 'employee_id');
                $technicians = array_map(static fn (array $row): array => ['value' => $row['id'], 'label' => $row['label'], 'disabled' => $row['disabled']],
                    $availability->options($people, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', strtotime('+4 hours')), $view['assigned_to']));
            }

            return ['view' => [
                'order' => $view,
                'parts' => Db::all("SELECT m.movement_id, m.qty, m.total_cost, i.name, i.unit FROM stock_movements m JOIN inventory_items i ON i.item_id = m.item_id
                                     WHERE m.ref_type = 'maintenance_orders' AND m.ref_id = ? ORDER BY m.created_at", [$view['wo_id']]),
                'canWork' => $open,
                'technicians' => $technicians,
                'items' => $open ? array_map(static fn (array $i): array => ['value' => $i['item_id'], 'label' => $i['name'] . ' (' . $i['unit'] . ') · ' . $i['sku']],
                    Db::all('SELECT item_id, sku, name, unit FROM inventory_items WHERE is_active = 1 ORDER BY name')) : [],
                'storerooms' => $open ? array_map(static fn (array $r): array => ['value' => $r['storeroom_id'], 'label' => $r['name']],
                    Db::all('SELECT storeroom_id, name FROM storerooms WHERE is_active = 1 ORDER BY name')) : [],
            ]];
        }
        [$where, $params] = $canMaintain ? ['1 = 1', []] : $this->access->scopeWhere($user, 'maintenance.request', 'w');

        return [
            'view' => null,
            'orders' => Db::all("SELECT w.wo_id, w.wo_no, w.type, w.location, w.issue, w.status, w.priority, w.created_at, a.asset_tag, a.name AS asset_name,
                                        CONCAT(t.first_name, ' ', t.last_name) AS technician
                                   FROM maintenance_orders w LEFT JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN employees t ON t.employee_id = w.assigned_to
                                  WHERE $where ORDER BY FIELD(w.status, 'Open', 'In progress') DESC, FIELD(w.priority, 'Urgent', 'High', 'Medium', 'Low'), w.created_at DESC", $params),
        ];
    }

    private function preventive(): array
    {
        return [
            'today' => date('Y-m-d'),
            'due' => Db::all("SELECT a.asset_id, a.asset_tag, a.name, a.location, a.next_maintenance, d.name AS department_name,
                                     (SELECT COUNT(*) FROM maintenance_orders w WHERE w.asset_id = a.asset_id AND w.type = 'Preventive' AND w.status IN ('Open', 'In progress')) AS open_pm
                                FROM assets a LEFT JOIN departments d ON d.department_id = a.department_id
                               WHERE a.status <> 'Disposed' AND a.next_maintenance IS NOT NULL AND a.next_maintenance <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) ORDER BY a.next_maintenance"),
        ];
    }

    public function save(Request $request): RedirectResponse
    {
        $in = [];
        foreach (AssetService::FIELDS as $field) {
            $in[$field] = (string) $request->input($field, '');
        }
        $in['purchase_date'] = self::date($in['purchase_date']);
        $in['next_maintenance'] = self::date($in['next_maintenance']);
        $id = $this->assets->save(trim((string) $request->input('asset_id')), $in);

        return to_route('log1.logistics.assets.index', ['tab' => 'register', 'id' => $id])->with('success', 'Asset saved.');
    }

    public function issue(Request $request, string $asset): RedirectResponse
    {
        $row = $this->assets->active($asset);
        $name = $this->assets->issue($row, (string) $request->input('employee_id'), trim((string) $request->input('note')), Me::of($request->user()));

        return to_route('log1.logistics.assets.index', ['tab' => 'register', 'id' => $asset])->with('success', $row['asset_tag'] . ' issued to ' . $name . '.');
    }

    public function takeBack(Request $request, string $asset): RedirectResponse
    {
        $row = $this->assets->active($asset);
        $condition = $this->assets->takeBack($row, (string) $request->input('return_condition'), trim((string) $request->input('note')), Me::of($request->user()));
        $back = to_route('log1.logistics.assets.index', ['tab' => 'register', 'id' => $asset]);

        return $condition === 'Lost'
            ? $back->with('warning', $row['asset_tag'] . ' recorded as lost. Add the value to the employee\'s final pay deductions in Separation if it applies.')
            : $back->with('success', $row['asset_tag'] . ' returned by ' . $row['holder'] . '.');
    }

    public function report(Request $request): RedirectResponse
    {
        $user = $request->user();
        [$id, $no] = $this->assets->createWorkOrder((string) $request->input('asset_id'), trim((string) $request->input('issue')), trim((string) $request->input('location')),
            (string) $request->input('type'), (string) $request->input('priority'), Gate::allows('maintenance.manage'), $this->access->for($user)['department_id'] ?? null, Me::of($user));

        return to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $id])->with('success', "$no sent to maintenance.");
    }

    public function assign(Request $request, string $workOrder): RedirectResponse
    {
        $wo = $this->assets->openWorkOrder($workOrder);
        $warning = $this->assets->assign($wo, (string) $request->input('assigned_to'), (string) $request->input('priority'));
        $back = to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $workOrder])->with('success', $wo['wo_no'] . ' is in progress.');

        return $warning ? $back->with('warning', $warning) : $back;
    }

    public function parts(Request $request, string $workOrder): RedirectResponse
    {
        $wo = $this->assets->openWorkOrder($workOrder);
        $qty = is_numeric($request->input('qty')) ? (float) $request->input('qty') : 0.0;
        [$item, $value] = $this->assets->useParts($wo, (string) $request->input('item_id'), (string) $request->input('storeroom_id'), $qty,
            $this->access->for($request->user())['department_id'] ?? null);

        return to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $workOrder])
            ->with('success', StockLedger::quantity($qty) . ' ' . $item['unit'] . ' of ' . $item['name'] . ' used (' . Format::money($value) . ', charged to repairs).');
    }

    public function close(Request $request, string $workOrder): RedirectResponse
    {
        $wo = $this->assets->openWorkOrder($workOrder);
        $done = $request->input('decision') === 'done';
        $this->assets->close($wo, $done, trim((string) $request->input('resolution')));

        return to_route('log1.logistics.assets.index', ['tab' => 'maintenance', 'id' => $workOrder])->with('success', $wo['wo_no'] . ($done ? ' completed.' : ' cancelled.'));
    }

    /** hr_date_in(): a valid Y-m-d date, or ''. */
    private static function date(string $value): string
    {
        $value = trim($value);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed && $parsed->format('Y-m-d') === $value ? $value : '';
    }
}
