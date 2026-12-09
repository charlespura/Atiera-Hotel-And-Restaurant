<?php

namespace App\Http\Controllers\Fin\Financials;

use App\Fin\Financials\ReceivablesService;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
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

    public function __construct(private ReceivablesService $receivables)
    {
    }

    public function legacy(Request $request): RedirectResponse
    {
        $query = $request->server('QUERY_STRING', '');

        return redirect()->away(route('fin.receivables.index', absolute: false) . ($query === '' ? '' : '?' . $query), 308);
    }

    public function index(Request $request, Access $access): Response
    {
        $open = $this->receivables->openInvoiceCount();
        $tabs = ['invoices' => $open ? "Invoices ($open)" : 'Invoices', 'collections' => 'Collections', 'customers' => 'Customers'];
        $tab = $request->string('tab')->toString();
        $tab = isset($tabs[$tab]) ? $tab : 'invoices';
        $cashAccounts = array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'] . ' · ' . $a['name']],
            Db::all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code'));

        $view = null;
        $id = $request->string('id')->toString();
        if ($id !== '' && ($invoice = $this->receivables->invoice($id))) {
            $view = [
                'invoice' => $invoice,
                'lines' => Db::all('SELECT l.line_id, l.description, l.account_code, a.name AS account_name, d.name AS department_name, l.amount FROM fin_invoice_lines l
                                      LEFT JOIN fin_accounts a ON a.account_code = l.account_code LEFT JOIN departments d ON d.department_id = l.department_id WHERE l.invoice_id = ?', [$invoice['invoice_id']]),
                'collections' => Db::all('SELECT collection_id, receipt_no, amount, received_date, method, reference_no FROM fin_collections WHERE invoice_id = ? ORDER BY received_date', [$invoice['invoice_id']]),
            ];
        }

        $data = [];
        if (!$view && $tab === 'collections') {
            $data = [
                'collections' => Db::all('SELECT c.collection_id, c.receipt_no, c.received_date, c.amount, c.method, c.reference_no, c.invoice_id, cu.name AS customer, i.invoice_no, u.username
                                            FROM fin_collections c JOIN fin_customers cu ON cu.customer_id = c.customer_id
                                            LEFT JOIN fin_invoices i ON i.invoice_id = c.invoice_id LEFT JOIN users u ON u.user_id = c.received_by ORDER BY c.created_at DESC'),
            ];
        } elseif (!$view && $tab === 'customers') {
            $customer = $request->filled('customer') ? $this->receivables->customer($request->string('customer')->toString()) : null;
            $editing = $request->filled('edit') ? $this->receivables->customer($request->string('edit')->toString()) : null;
            $data = [
                'customer' => $customer ? $customer + ['balance' => ReceivablesService::balance($customer['customer_id'])] : null,
                'customerInvoices' => $customer ? Db::all("SELECT invoice_id, invoice_no, description, due_date, total, paid_amount, status FROM fin_invoices WHERE customer_id = ? AND status <> 'Void' ORDER BY invoice_date DESC", [$customer['customer_id']]) : [],
                'customers' => $customer ? [] : Db::all("SELECT c.*, (SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices i WHERE i.customer_id = c.customer_id AND i.status IN ('Unpaid', 'Partially paid')) AS balance
                                                          FROM fin_customers c ORDER BY c.is_active DESC, c.name"),
                'editing' => $editing,
                'customerTypes' => Lookups::types('customer_type', $editing['type'] ?? null),
                'canManageTypes' => $access->scope($request->user(), 'receivables.manage') === 'all',
            ];
        } elseif (!$view) {
            $status = in_array($request->string('status')->toString(), self::STATUSES, true) ? $request->string('status')->toString() : '';
            $data = [
                'status' => $status,
                'invoices' => Db::all('SELECT i.invoice_id, i.invoice_no, i.invoice_date, i.description, i.due_date, i.total, i.paid_amount, i.status, c.name AS customer
                                         FROM fin_invoices i JOIN fin_customers c ON c.customer_id = i.customer_id'
                    . ($status !== '' ? ' WHERE i.status = ?' : " WHERE i.status IN ('Unpaid', 'Partially paid') OR i.invoice_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY)")
                    . ' ORDER BY i.invoice_date DESC, i.invoice_no DESC', $status !== '' ? [$status] : []),
                'revenueAccounts' => array_map(static fn (array $a): array => ['value' => $a['account_code'], 'label' => $a['account_code'] . ' · ' . $a['name']],
                    Db::all("SELECT account_code, name FROM fin_accounts WHERE is_active = 1 AND type = 'Revenue' ORDER BY account_code")),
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

    public function saveCustomer(Request $request): RedirectResponse
    {
        $id = $this->receivables->saveCustomer(trim((string) $request->input('customer_id')), $request->only(ReceivablesService::CUSTOMER_FIELDS));

        return to_route('fin.receivables.index', ['tab' => 'customers', 'customer' => $id])->with('success', 'Customer saved.');
    }

    public function storeInvoice(Request $request): RedirectResponse
    {
        [$id, $no, $total, $due, $customer] = $this->receivables->createInvoice(
            trim((string) $request->input('customer_id')),
            $this->date($request->input('invoice_date')),
            $this->date($request->input('due_date')),
            trim((string) $request->input('description')),
            array_values(array_filter((array) $request->input('lines', []), 'is_array')),
            (string) $request->input('vat') !== '0',
            Me::of($request->user()),
        );
        $redirect = to_route('fin.receivables.index', ['id' => $id])->with('success', "$no recorded: " . Format::money($total) . ' due ' . Format::date($due) . '.');
        if ((float) $customer['credit_limit'] > 0 && ReceivablesService::balance($customer['customer_id']) > (float) $customer['credit_limit']) {
            $redirect->with('warning', $customer['name'] . ' is now over its credit limit of ' . Format::money($customer['credit_limit']) . '. Ask for payment before extending more credit.');
        }

        return $redirect;
    }

    public function voidInvoice(Request $request, string $invoice): RedirectResponse
    {
        $row = $this->receivables->invoice($invoice);
        $this->receivables->voidInvoice($row, trim((string) $request->input('reason')));

        return to_route('fin.receivables.index', ['id' => $invoice])->with('info', $row['invoice_no'] . ' voided and reversed in the ledger.');
    }

    public function collect(Request $request): RedirectResponse
    {
        $invoiceId = trim((string) $request->input('invoice_id'));
        $invoice = $invoiceId !== '' ? $this->receivables->invoice($invoiceId) : null;
        $in = $request->only(['customer_id', 'amount', 'method', 'deposit_account', 'reference_no', 'notes']);
        $in['received_date'] = $this->date($request->input('received_date'));
        [$no, $amount, $customer] = $this->receivables->collect($invoice, $in, Me::of($request->user()));

        return to_route('fin.receivables.index', $invoice ? ['id' => $invoice['invoice_id']] : ['tab' => 'collections'])
            ->with('success', "Official receipt $no: " . Format::money($amount) . ' from ' . $customer['name'] . '.');
    }

    private function date(mixed $value): ?string
    {
        $value = (string) $value;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }
}
