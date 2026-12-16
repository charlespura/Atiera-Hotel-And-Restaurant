<?php

use App\Exceptions\RuleViolation;
use App\Fin\Financials\PayablesService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function payablesTables(): void
{
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->boolean('is_cash')->default(false);
    });
    Schema::create('erp_sequences', function (Blueprint $table): void {
        $table->string('prefix');
        $table->unsignedSmallInteger('year');
        $table->unsignedInteger('last_no')->default(0);
        $table->primary(['prefix', 'year']);
    });
    Schema::create('erp_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->string('value');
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
    Schema::create('fin_bills', function (Blueprint $table): void {
        $table->string('bill_id')->primary();
        $table->string('bill_no')->unique();
        $table->string('supplier_id');
        $table->string('po_id')->nullable();
        $table->string('department_id');
        $table->decimal('net_amount', 14, 2);
        $table->decimal('vat_amount', 14, 2)->default(0);
        $table->decimal('gross_amount', 14, 2);
        $table->decimal('ewt_amount', 14, 2)->default(0);
        $table->string('status')->default('Open');
    });
    Schema::create('fin_vouchers', function (Blueprint $table): void {
        $table->string('voucher_id')->primary();
        $table->string('voucher_no')->unique();
        $table->string('payee_type');
        $table->string('payee_name');
        $table->string('source_type');
        $table->string('source_id');
        $table->string('department_id')->nullable();
        $table->string('description');
        $table->decimal('gross_amount', 14, 2);
        $table->decimal('ewt_amount', 14, 2)->default(0);
        $table->decimal('net_amount', 14, 2);
        $table->string('status');
        $table->string('method')->nullable();
        $table->string('reference_no')->nullable();
        $table->string('cash_account')->nullable();
        $table->string('note')->nullable();
        $table->string('prepared_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->string('approved2_by')->nullable();
        $table->dateTime('approved2_at')->nullable();
        $table->string('released_by')->nullable();
        $table->dateTime('released_at')->nullable();
        $table->unique(['source_type', 'source_id']);
    });

    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash on hand', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1010', 'name' => 'Main bank', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '2000', 'name' => 'Accounts payable', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2150', 'name' => 'EWT payable', 'is_active' => 1, 'is_cash' => 0],
    ]);
}

/** One open supplier bill of 11,200 (10,000 + VAT) with 100 EWT, and its voucher waiting for approval. */
function payablesBill(string $suffix = '1', float $net = 10000.0): array
{
    $gross = round($net * 1.12, 2);
    $ewt = round($net * 0.01, 2);
    DB::table('fin_bills')->insert([
        'bill_id' => "bill-$suffix", 'bill_no' => "AP-$suffix", 'supplier_id' => 'sup-1', 'department_id' => 'dept-1',
        'net_amount' => $net, 'vat_amount' => $gross - $net, 'gross_amount' => $gross, 'ewt_amount' => $ewt, 'status' => 'Open',
    ]);
    DB::table('fin_vouchers')->insert([
        'voucher_id' => "pv-$suffix", 'voucher_no' => "PV-$suffix", 'payee_type' => 'Supplier', 'payee_name' => 'Fresh Farms',
        'source_type' => 'fin_bills', 'source_id' => "bill-$suffix", 'description' => "AP-$suffix", 'gross_amount' => $gross,
        'ewt_amount' => $ewt, 'net_amount' => $gross - $ewt, 'status' => 'Pending approval', 'prepared_by' => 'clerk-1',
    ]);

    return ['gross' => $gross, 'ewt' => $ewt, 'net' => $gross - $ewt];
}

function payablesAccount(string $account): float
{
    return round((float) DB::table('fin_journal_lines')->where('account_code', $account)->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) AS bal')->value('bal'), 2);
}

test('a supplier voucher is approved and released by different people, and paid only once', function () {
    payablesTables();
    $amounts = payablesBill();
    $service = app(PayablesService::class);

    expect(fn () => $service->approve($service->voucher('pv-1'), 'clerk-1'))->toThrow(RuleViolation::class, 'someone else');
    expect($service->approve($service->voucher('pv-1'), 'mgr-1')[0])->toBe('approved');

    expect(fn () => $service->release($service->voucher('pv-1'), 'Bank transfer', 'BPI-9', '1010', 'mgr-1', 'Manager'))
        ->toThrow(RuleViolation::class, 'Another person must release it');
    expect(fn () => $service->release($service->voucher('pv-1'), 'Bank transfer', '', '1010', 'cash-1', 'Cashier'))
        ->toThrow(RuleViolation::class, 'reference');

    // Two clicks carry the voucher as the page loaded it; the second finds it already released.
    $loaded = $service->voucher('pv-1');
    $service->release($loaded, 'Bank transfer', 'BPI-9', '1010', 'cash-1', 'Cashier');
    expect(fn () => $service->release($loaded, 'Bank transfer', 'BPI-9', '1010', 'cash-1', 'Cashier'))
        ->toThrow(RuleViolation::class, 'Only an approved voucher');

    expect(DB::table('fin_vouchers')->where('voucher_id', 'pv-1')->value('status'))->toBe('Released');
    expect(DB::table('fin_bills')->where('bill_id', 'bill-1')->value('status'))->toBe('Paid');
    expect(DB::table('fin_journal')->where('source', 'Payment')->count())->toBe(1);
    // Payable cleared by the gross, the bank pays the net, and the withheld tax is owed to the BIR.
    expect(payablesAccount('2000'))->toBe($amounts['gross']);
    expect(payablesAccount('1010'))->toBe(-$amounts['net']);
    expect(payablesAccount('2150'))->toBe(-$amounts['ewt']);
});

test('a large supplier voucher needs a second, different approver before release', function () {
    payablesTables();
    DB::table('erp_settings')->insert(['setting_key' => 'fin_dual_approval_amount', 'value' => '50000']);
    payablesBill('2', 100000.0);
    $service = app(PayablesService::class);

    expect($service->approve($service->voucher('pv-2'), 'mgr-1')[0])->toBe('first');
    expect(fn () => $service->release($service->voucher('pv-2'), 'Cash', '', '1000', 'cash-1', 'Cashier'))
        ->toThrow(RuleViolation::class, 'Only an approved voucher');
    expect(fn () => $service->approve($service->voucher('pv-2'), 'mgr-1'))->toThrow(RuleViolation::class, 'someone else');
    expect($service->approve($service->voucher('pv-2'), 'cfo-1')[0])->toBe('second');

    $service->release($service->voucher('pv-2'), 'Cash', '', '1000', 'cash-1', 'Cashier');
    expect(DB::table('fin_vouchers')->where('voucher_id', 'pv-2')->value('status'))->toBe('Released');
});

test('a rejected voucher cannot be released until it is sent again and approved', function () {
    payablesTables();
    payablesBill('3');
    $service = app(PayablesService::class);

    $service->reject($service->voucher('pv-3'), 'Wrong invoice number');
    expect(fn () => $service->release($service->voucher('pv-3'), 'Cash', '', '1000', 'cash-1', 'Cashier'))
        ->toThrow(RuleViolation::class, 'Only an approved voucher');
    $service->resubmit($service->voucher('pv-3'), 'Fixed', 'clerk-2');
    $service->approve($service->voucher('pv-3'), 'mgr-1');
    $service->release($service->voucher('pv-3'), 'Cash', '', '1000', 'cash-1', 'Cashier');
    expect(DB::table('fin_bills')->where('bill_id', 'bill-3')->value('status'))->toBe('Paid');
});
