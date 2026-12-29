<?php

use App\Exceptions\RuleViolation;
use App\Fin\Financials\ReceivablesService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;

function receivablesTables(): void
{
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
        $table->string('type')->default('Asset');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_cash')->default(false);
    });
    Schema::create('erp_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->string('value')->nullable();
    });
    Schema::create('erp_sequences', function (Blueprint $table): void {
        $table->string('prefix');
        $table->unsignedSmallInteger('year');
        $table->unsignedInteger('last_no')->default(0);
        $table->primary(['prefix', 'year']);
    });
    Schema::create('fin_journal', function (Blueprint $table): void {
        $table->string('entry_id')->primary();
        $table->string('entry_no')->unique();
        $table->date('entry_date');
        $table->string('description');
        $table->string('source');
        $table->string('source_id')->nullable();
        $table->string('status');
        $table->string('created_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('posted_at')->nullable();
        $table->string('reverses_entry_id')->nullable();
        $table->unique(['source', 'source_id']);
    });
    Schema::create('fin_journal_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('entry_id');
        $table->string('account_code');
        $table->string('department_id')->nullable();
        $table->decimal('debit', 14, 2)->default(0);
        $table->decimal('credit', 14, 2)->default(0);
        $table->string('memo')->nullable();
    });
    Schema::create('fin_customers', function (Blueprint $table): void {
        $table->string('customer_id')->primary();
        $table->string('code');
        $table->string('name');
        $table->string('tin')->nullable();
        $table->string('address')->nullable();
        $table->string('type')->default('Corporate');
        $table->string('contact_person')->nullable();
        $table->decimal('credit_limit', 14, 2)->default(0);
        $table->integer('terms_days')->default(30);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('fin_invoices', function (Blueprint $table): void {
        $table->string('invoice_id')->primary();
        $table->string('invoice_no')->unique();
        $table->string('customer_id');
        $table->date('invoice_date');
        $table->date('due_date');
        $table->string('description');
        $table->string('source')->default('Manual');
        $table->string('source_id')->nullable();
        $table->decimal('net_amount', 14, 2);
        $table->decimal('vat_amount', 14, 2)->default(0);
        $table->decimal('total', 14, 2);
        $table->decimal('paid_amount', 14, 2)->default(0);
        $table->string('status')->default('Unpaid');
        $table->string('created_by');
    });
    Schema::create('fin_invoice_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('invoice_id');
        $table->string('description');
        $table->string('account_code');
        $table->string('department_id')->nullable();
        $table->decimal('amount', 14, 2);
    });
    Schema::create('fin_collections', function (Blueprint $table): void {
        $table->string('collection_id')->primary();
        $table->string('receipt_no')->unique();
        $table->string('customer_id');
        $table->string('invoice_id')->nullable();
        $table->date('received_date');
        $table->decimal('amount', 14, 2);
        $table->string('method');
        $table->string('reference_no')->nullable();
        $table->string('deposit_account');
        $table->string('notes')->nullable();
        $table->string('received_by');
        $table->dateTime('created_at')->useCurrent();
    });

    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash on hand', 'type' => 'Asset', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1010', 'name' => 'Main bank', 'type' => 'Asset', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1110', 'name' => 'AR city ledger', 'type' => 'Asset', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2200', 'name' => 'Output VAT', 'type' => 'Liability', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2300', 'name' => 'Guest deposits', 'type' => 'Liability', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '4300', 'name' => 'Other hotel revenue', 'type' => 'Revenue', 'is_active' => 1, 'is_cash' => 0],
    ]);
    DB::table('fin_customers')->insert(['customer_id' => 'cust-1', 'code' => 'C-001', 'name' => 'Acme Travel', 'terms_days' => 30, 'is_active' => 1]);
}

/** @return array<string, mixed> one page of a list, as the Receivables page gets it */
function receivablesList(string $tab, array $query): array
{
    $found = [];
    test()->get('/fin/financials/receivables?'.http_build_query(['tab' => $tab] + $query))->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$found, $tab): void {
            $found = $page->toArray()['props']['data'][$tab];
        });

    return $found;
}

/** Debit minus credit on one account, across every journal entry. */
function receivablesBalance(string $account): float
{
    return round((float) DB::table('fin_journal_lines')->where('account_code', $account)->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) AS bal')->value('bal'), 2);
}

test('an invoice is collected in parts, never past its balance, even when the same receipt is sent twice', function () {
    receivablesTables();
    $service = app(ReceivablesService::class);
    $me = ['user_id' => 'fin-1'];

    [$invoiceId, $invoiceNo, $total] = $service->createInvoice('cust-1', date('Y-m-d'), null, 'Room block, December', [
        ['description' => 'Rooms', 'account' => '4300', 'department_id' => '', 'amount' => '10000'],
    ], true, $me);
    expect($total)->toBe(11200.0);
    expect(receivablesBalance('1110'))->toBe(11200.0);
    expect(receivablesBalance('2200'))->toBe(-1200.0);

    // Both clicks carry the invoice as the page loaded it (nothing paid yet).
    $loaded = $service->invoice($invoiceId);
    [, $paid] = $service->collect($loaded, ['amount' => '11200', 'method' => 'Cash'], $me);
    expect($paid)->toBe(11200.0);
    expect(fn () => $service->collect($loaded, ['amount' => '11200', 'method' => 'Cash'], $me))
        ->toThrow(RuleViolation::class, 'already paid');

    expect(DB::table('fin_collections')->where('invoice_id', $invoiceId)->count())->toBe(1);
    expect(DB::table('fin_invoices')->where('invoice_id', $invoiceId)->value('status'))->toBe('Paid');
    expect(receivablesBalance('1110'))->toBe(0.0);
    expect(receivablesBalance('1000'))->toBe(11200.0);
    expect(fn () => $service->voidInvoice($service->invoice($invoiceId), 'Wrong customer'))
        ->toThrow(RuleViolation::class, 'no payments');
});

test('a partial collection leaves the rest open and a second one cannot go past it', function () {
    receivablesTables();
    $service = app(ReceivablesService::class);
    $me = ['user_id' => 'fin-1'];
    [$invoiceId] = $service->createInvoice('cust-1', date('Y-m-d'), null, 'Meeting room', [
        ['description' => 'Hall rental', 'account' => '4300', 'department_id' => '', 'amount' => '5000'],
    ], false, $me);

    $loaded = $service->invoice($invoiceId);
    $service->collect($loaded, ['amount' => '3000', 'method' => 'Bank transfer', 'reference_no' => 'BPI-1'], $me);
    expect(DB::table('fin_invoices')->where('invoice_id', $invoiceId)->value('status'))->toBe('Partially paid');

    // The page still shows 5,000 open, but only 2,000 is left.
    expect(fn () => $service->collect($loaded, ['amount' => '3000', 'method' => 'Bank transfer', 'reference_no' => 'BPI-2'], $me))
        ->toThrow(RuleViolation::class, 'invoice balance');
    $service->collect($service->invoice($invoiceId), ['amount' => '2000', 'method' => 'Bank transfer', 'reference_no' => 'BPI-3'], $me);
    expect(DB::table('fin_invoices')->where('invoice_id', $invoiceId)->value('status'))->toBe('Paid');
    expect(receivablesBalance('1110'))->toBe(0.0);
    expect(receivablesBalance('1010'))->toBe(5000.0);
});

test('an advance payment with no invoice is held in 2300 Guest deposits', function () {
    receivablesTables();
    $service = app(ReceivablesService::class);
    $service->collect(null, ['customer_id' => 'cust-1', 'amount' => '2500', 'method' => 'Cash'], ['user_id' => 'fin-1']);
    expect(receivablesBalance('1000'))->toBe(2500.0);
    expect(receivablesBalance('2300'))->toBe(-2500.0);
});

test('a manual invoice with no payment is voided by a reversing entry', function () {
    receivablesTables();
    $service = app(ReceivablesService::class);
    [$invoiceId] = $service->createInvoice('cust-1', date('Y-m-d'), null, 'Wrong entry', [
        ['description' => 'Rooms', 'account' => '4300', 'department_id' => '', 'amount' => '1000'],
    ], true, ['user_id' => 'fin-1']);
    $service->voidInvoice($service->invoice($invoiceId), 'Entered twice');
    expect(DB::table('fin_invoices')->where('invoice_id', $invoiceId)->value('status'))->toBe('Void');
    expect(receivablesBalance('1110'))->toBe(0.0);
    expect(receivablesBalance('4300'))->toBe(0.0);
});

test('the collections load one page at a time and the search looks through all of them', function () {
    $this->withoutVite();
    Hr4Schema::access();
    receivablesTables();
    $this->actingAs(Hr4Schema::user('cashier', ['receivables.manage' => 'all']));
    DB::table('fin_customers')->insert(['customer_id' => 'cust-2', 'code' => 'C-002', 'name' => '100% Events', 'terms_days' => 30, 'is_active' => 1]);
    DB::table('fin_invoices')->insert(['invoice_id' => 'inv-1', 'invoice_no' => 'INV-77', 'customer_id' => 'cust-1', 'invoice_date' => '2026-01-01', 'due_date' => '2026-01-31',
        'description' => 'Rooms', 'net_amount' => 100, 'total' => 100, 'created_by' => 'cashier']);
    // All saved in the same second, so the receipt number decides the order and no receipt is on two pages.
    DB::table('fin_collections')->insert(array_map(static fn (int $n): array => [
        'collection_id' => "col-$n", 'receipt_no' => sprintf('OR-%04d', $n), 'customer_id' => $n === 3 ? 'cust-2' : 'cust-1', 'invoice_id' => $n === 1 ? 'inv-1' : null,
        'received_date' => '2026-01-02', 'amount' => 100, 'method' => 'Cash', 'reference_no' => $n === 2 ? 'BPI-9' : null, 'deposit_account' => '1000',
        'received_by' => 'cashier', 'created_at' => '2026-01-02 08:00:00',
    ], range(1, 60)));
    $list = fn (array $query): array => receivablesList('collections', $query);

    $first = $list([]);
    $second = $list(['page' => 2]);
    expect([$first['page'], $first['pages'], $first['total'], count($first['rows']), count($second['rows'])])->toBe([1, 2, 60, 50, 10])
        ->and($first['rows'][0]['receipt_no'])->toBe('OR-0060')->and($first['rows'][0]['username'])->toBe('cashier')
        ->and(array_unique(array_column([...$first['rows'], ...$second['rows']], 'receipt_no')))->toHaveCount(60)
        ->and($list(['page' => 99])['page'])->toBe(2);

    // Each search finds a receipt that is not on the first page; "%" is only a character.
    foreach (['OR-0004' => 'OR-0004', 'INV-77' => 'OR-0001', 'BPI-9' => 'OR-0002', '100%' => 'OR-0003'] as $q => $receipt) {
        expect(array_column($list(['q' => $q])['rows'], 'receipt_no'))->toBe([$receipt]);
    }
    expect($list(['q' => 'nothing like this'])['total'])->toBe(0);
});

test('the invoices and the customers load one page at a time, and a search keeps the chosen status', function () {
    $this->withoutVite();
    Hr4Schema::access();
    receivablesTables();
    Schema::create('departments', function (Blueprint $table): void {
        $table->string('department_id')->primary();
        $table->string('name');
        $table->string('code')->nullable();
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('group_key');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->integer('sort_order')->default(0);
    });
    $this->actingAs(Hr4Schema::user('cashier', ['receivables.manage' => 'all']));
    DB::table('fin_customers')->insert(array_map(static fn (int $n): array => ['customer_id' => "c$n", 'code' => sprintf('X-%03d', $n), 'name' => sprintf('Client %03d', $n),
        'contact_person' => $n === 55 ? 'Lia Ramos' : null, 'terms_days' => 30, 'is_active' => $n === 1 ? 0 : 1], range(1, 55)));
    DB::table('fin_invoices')->insert(array_map(static fn (int $n): array => ['invoice_id' => "i$n", 'invoice_no' => sprintf('INV-%04d', $n), 'customer_id' => $n === 1 ? 'c55' : 'c2',
        'invoice_date' => '2020-01-01', 'due_date' => '2020-01-31', 'description' => 'Rooms', 'net_amount' => 100, 'total' => 100, 'paid_amount' => $n > 52 ? 100 : 0,
        'status' => $n > 52 ? 'Paid' : 'Unpaid', 'created_by' => 'cashier'], range(1, 60)));

    // Old paid invoices are not "open and recent".
    $open = receivablesList('invoices', []);
    expect([$open['pages'], $open['total'], count($open['rows']), $open['rows'][0]['invoice_no']])->toBe([2, 52, 50, 'INV-0052'])
        ->and(array_column(receivablesList('invoices', ['page' => 2])['rows'], 'invoice_no'))->toBe(['INV-0002', 'INV-0001'])
        ->and(receivablesList('invoices', ['status' => 'Paid'])['total'])->toBe(8)
        ->and(array_column(receivablesList('invoices', ['q' => 'Client 055'])['rows'], 'invoice_no'))->toBe(['INV-0001'])
        ->and(receivablesList('invoices', ['status' => 'Paid', 'q' => 'Client 055'])['total'])->toBe(0);

    // 55 and Acme Travel; the inactive one is last.
    $second = receivablesList('customers', ['page' => 2]);
    expect([$second['pages'], $second['total'], count($second['rows']), $second['rows'][5]['name']])->toBe([2, 56, 6, 'Client 001']);
    $found = receivablesList('customers', ['q' => 'lia ramos'])['rows'];
    expect(array_column($found, 'name'))->toBe(['Client 055'])->and((float) $found[0]['balance'])->toBe(100.0);
});
