<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\ReceivablesQueries;
use App\Fin\Financials\ReceivablesService;
use App\Http\Requests\Fin\Financials\ReceivablesRequest;
use App\Models\User;
use App\Support\Access;
use App\Support\Format;
use App\Support\ListPage;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** FIN Receivables (city ledger): customers, sales invoices and collections. receivables.manage: everything here. */
final class ReceivablesController
{
    private const STATUSES = ['Unpaid', 'Partially paid', 'Paid', 'Void'];

    public function __construct(private ReceivablesService $receivables, private ReceivablesQueries $queries) {}

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server->getString('QUERY_STRING');

        return redirect()->away(route('fin.receivables.index', absolute: false).($query === '' ? '' : '?'.$query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $open = $this->receivables->openInvoiceCount();
        $tabs = ['invoices' => $open ? "Invoices ($open)" : 'Invoices', 'collections' => 'Collections', 'customers' => 'Customers'];
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : 'invoices';
        $cashAccounts = array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'].' · '.$a['name']],
            $this->queries->cashAccounts());

        $view = null;
        $id = $request->string('id')->toString();
        if ($id !== '' && ($invoice = $this->receivables->invoice($id))) {
            $view = [
                'invoice' => $invoice,
                'lines' => $this->queries->invoiceLines((string) $invoice['invoice_id']),
                'collections' => $this->queries->invoiceCollections((string) $invoice['invoice_id']),
            ];
        }

        $data = [];
        $list = ListPage::from($request);
        if (! $view && $tab === 'collections') {
            $data = ['collections' => $this->queries->collections($list)];
        } elseif (! $view && $tab === 'customers') {
            $customer = $request->filled('customer') ? $this->receivables->customer($request->string('customer')->toString()) : null;
            $editing = $request->filled('edit') ? $this->receivables->customer($request->string('edit')->toString()) : null;
            $data = [
                'customer' => $customer ? $customer + ['balance' => ReceivablesService::balance($customer['customer_id'])] : null,
                'customerInvoices' => $customer ? $this->queries->customerInvoices((string) $customer['customer_id']) : [],
                'customers' => $customer ? null : $this->queries->customersWithBalance($list),
                'editing' => $editing,
                'customerTypes' => Lookups::types('customer_type', $editing['type'] ?? null),
                'canManageTypes' => $access->scope(User::signedIn($request), 'receivables.manage') === 'all',
            ];
        } elseif (! $view) {
            $status = in_array($request->string('status')->toString(), self::STATUSES, true) ? $request->string('status')->toString() : '';
            $data = [
                'status' => $status,
                'invoices' => $this->queries->invoices($status, $list),
                'revenueAccounts' => array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'].' · '.$a['name']],
                    $this->queries->revenueAccounts()),
                'departments' => array_map(static fn (array $d): array => ['value' => $d['department_id'], 'label' => $d['name']], Lookups::departments()),
            ];
        }

        return Inertia::render('fin/financials/receivables', [
            'tabs' => $tabs,
            'tab' => $tab,
            'today' => date('Y-m-d'),
            'view' => $view,
            'data' => $data,
            'customers' => $this->receivables->activeCustomers(),
            'cashAccounts' => $cashAccounts,
            'methods' => ReceivablesService::COLLECTION_METHODS,
        ]);
    }

    public function saveCustomer(ReceivablesRequest $request): RedirectResponse
    {
        $id = $this->receivables->saveCustomer(trim((string) $request->validated('customer_id')), $request->safe()->only(ReceivablesService::CUSTOMER_FIELDS));

        return to_route('fin.receivables.index', ['tab' => 'customers', 'customer' => $id])->with('success', __('Customer saved.'));
    }

    public function storeInvoice(ReceivablesRequest $request): RedirectResponse
    {
        [$id, $no, $total, $due, $customer] = $this->receivables->createInvoice(
            trim((string) $request->validated('customer_id')),
            $this->date($request->validated('invoice_date')),
            $this->date($request->validated('due_date')),
            trim((string) $request->validated('description')),
            array_values(array_filter((array) $request->validated('lines', []), 'is_array')),
            (string) $request->validated('vat') !== '0',
            Me::of(User::signedIn($request)),
        );
        $redirect = to_route('fin.receivables.index', ['id' => $id])->with('success', __(':value1 recorded: :value2 due :value3.', ['value1' => $no, 'value2' => Format::money($total), 'value3' => Format::date($due)]));
        if ((float) $customer['credit_limit'] > 0 && ReceivablesService::balance($customer['customer_id']) > (float) $customer['credit_limit']) {
            $redirect->with('warning', __(':value1 is now over its credit limit of :value2. Ask for payment before extending more credit.', ['value1' => $customer['name'], 'value2' => Format::money($customer['credit_limit'])]));
        }

        return $redirect;
    }

    public function voidInvoice(ReceivablesRequest $request, string $invoice): RedirectResponse
    {
        $row = $this->receivables->invoice($invoice);
        $this->receivables->voidInvoice($row, trim((string) $request->validated('reason')));

        return to_route('fin.receivables.index', ['id' => $invoice])->with('info', __(':value1 voided and reversed in the ledger.', ['value1' => $row['invoice_no']]));
    }

    public function collect(ReceivablesRequest $request): RedirectResponse
    {
        $invoiceId = trim((string) $request->validated('invoice_id'));
        $invoice = $invoiceId !== '' ? $this->receivables->invoice($invoiceId) : null;
        $in = $request->safe()->only(['customer_id', 'amount', 'method', 'deposit_account', 'reference_no', 'notes']);
        $in['received_date'] = $this->date($request->validated('received_date'));
        [$no, $amount, $customer] = $this->receivables->collect($invoice, $in, Me::of(User::signedIn($request)));

        return to_route('fin.receivables.index', $invoice ? ['id' => $invoice['invoice_id']] : ['tab' => 'collections'])
            ->with('success', __('Official receipt :value1: :value2 from :value3.', ['value1' => $no, 'value2' => Format::money($amount), 'value3' => $customer['name']]));
    }

    private function date(mixed $value): ?string
    {
        $value = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
