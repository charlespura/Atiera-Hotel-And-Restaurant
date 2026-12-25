<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Http\Requests\Log1\Logistics\SupplierRequest;
use App\Log1\Logistics\SupplierService;
use App\Models\User;
use App\Support\Access;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * LOG1 Suppliers: supplier list, accreditation and performance.
 *   supplier.manage: add and edit suppliers; accredit (needs a TIN), blacklist (needs a reason) or deactivate.
 *   purchase.order / payables.manage / logistics.documents.view: view suppliers.
 */
final class SuppliersController
{
    public function __construct(private SupplierService $suppliers) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('log1.logistics.suppliers.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $canManage = Gate::allows('supplier.manage');
        $ratings = SupplierService::ratings();
        $view = $request->filled('id') ? $this->suppliers->view($request->string('id')->toString()) : null;
        $edit = $request->string('edit')->toString();
        $editing = $canManage && $edit !== '' ? ($edit === 'new' ? [] : $this->suppliers->find($edit)) : null;
        $status = in_array($request->string('status')->toString(), SupplierService::STATUSES, true) ? $request->string('status')->toString() : '';
        $q = mb_substr(trim($request->string('q')->toString()), 0, 80);

        $detail = null;
        if ($view) {
            $history = $this->suppliers->history($view);
            $detail = $history + [
                'rating' => $ratings[$view['supplier_id']] ?? null,
                'canViewBills' => Gate::allows('payables.manage'),
                'canViewLegal' => Gate::allows('legal.view'),
            ];
        }

        return Inertia::render('log1/logistics/suppliers', [
            'today' => date('Y-m-d'),
            'canManage' => $canManage,
            'view' => $view,
            'detail' => $detail,
            'editing' => $editing,
            'status' => $status,
            'q' => $q,
            'suppliers' => $view ? [] : array_map(static fn (array $s): array => $s + ['rating' => $ratings[$s['supplier_id']] ?? null], $this->suppliers->list($status, $q)),
            'counts' => $this->suppliers->counts(),
            'statuses' => SupplierService::STATUSES,
            'ewt' => SupplierService::EWT,
            'categories' => $editing !== null ? Lookups::types('supplier_category', (string) ($editing['category'] ?? '')) : [],
            'canManageTypes' => $access->scope(User::signedIn($request), 'supplier.manage') === 'all',
        ]);
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        [$id, $isNew] = $this->suppliers->save(trim((string) $request->validated('supplier_id')), array_intersect_key($request->validated(), array_flip(SupplierService::FIELDS)), User::signedIn($request)->user_id);

        return to_route('log1.logistics.suppliers.index', ['id' => $id])
            ->with('success', ($isNew ? __('Supplier added. Accredit it before sending purchase orders.') : __('Supplier saved.')));
    }

    public function review(SupplierRequest $request, string $supplier): RedirectResponse
    {
        $status = (string) $request->validated('status');
        [$name, $open] = $this->suppliers->review($supplier, $status, trim((string) $request->validated('status_note')), User::signedIn($request)->user_id);
        $redirect = to_route('log1.logistics.suppliers.index', ['id' => $supplier])->with('success', __(':value1 is now :value2.', ['value1' => $name, 'value2' => strtolower($status)]));
        if ($open && $status !== 'Accredited') {
            $redirect->with('warning', __(':value1 open purchase order(s) with this supplier are not affected. Cancel them in Purchase orders if needed.', ['value1' => $open]));
        }

        return $redirect;
    }
}
