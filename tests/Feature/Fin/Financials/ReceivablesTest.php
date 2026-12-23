<?php

use App\Exceptions\RuleViolation;
use App\Fin\Financials\ReceivablesService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
