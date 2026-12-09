<?php

use App\Core1\Hotel\Folio;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function folioPostingTables(): void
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
    Schema::create('hotel_folio_items', function (Blueprint $table): void {
        $table->string('item_id')->primary();
        $table->string('reservation_id');
        $table->date('posted_date');
        $table->string('kind');
        $table->string('description');
        $table->decimal('amount', 12, 2);
        $table->string('method')->nullable();
        $table->string('reference_no')->nullable();
        $table->string('source');
        $table->string('source_id');
        $table->string('entry_id')->nullable();
        $table->string('created_by')->nullable();
        $table->string('requested_by')->nullable();
        $table->string('approved_by')->nullable();
        $table->unique(['reservation_id', 'source', 'source_id']);
    });
}

test('folio charges post a VAT split once and payments reduce the balance', function () {
    folioPostingTables();
    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash', 'is_active' => true, 'is_cash' => true],
        ['account_code' => '1100', 'name' => 'Guest receivable', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '2200', 'name' => 'Output VAT', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '4000', 'name' => 'Room revenue', 'is_active' => true, 'is_cash' => false],
    ]);
    DB::table('erp_settings')->insert([
        ['setting_key' => 'vat_rate', 'value' => '0.12'],
        ['setting_key' => 'hotel_department_id', 'value' => 'D-HOTEL'],
    ]);
    $reservation = ['reservation_id' => 'res-1', 'res_no' => 'R-1001', 'guest_name' => 'Ana Guest'];
    $folio = app(Folio::class);

    $itemId = $folio->post($reservation, 'Room', 'Room 12 · night of Dec 1', 112, [
        'source' => 'Room night',
        'source_id' => '2026-12-01',
        'date' => '2026-12-01',
    ]);
    $retryId = $folio->post($reservation, 'Room', 'Retry', 224, [
        'source' => 'Room night',
        'source_id' => '2026-12-01',
        'date' => '2026-12-01',
    ]);
    $entryId = DB::table('hotel_folio_items')->where('item_id', $itemId)->value('entry_id');

    expect($retryId)->toBe($itemId)
        ->and(DB::table('hotel_folio_items')->count())->toBe(1)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $entryId)->where('account_code', '1100')->value('debit'))->toBe(112.0)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $entryId)->where('account_code', '4000')->value('credit'))->toBe(100.0)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $entryId)->where('account_code', '2200')->value('credit'))->toBe(12.0)
        ->and($folio->balance('res-1'))->toBe(112.0)
        ->and($folio->department())->toBe('D-HOTEL');

    $folio->post($reservation, 'Payment', 'Cash payment', -50, [
        'source' => 'payment',
        'source_id' => 'payment-1',
        'method' => 'Cash',
        'cash_account' => '1000',
        'reference' => 'drawer 1',
    ]);

    expect($folio->balance('res-1'))->toBe(62.0);
});

test('folio payments require an active cash or bank account', function () {
    folioPostingTables();
    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash', 'is_active' => true, 'is_cash' => true],
        ['account_code' => '1100', 'name' => 'Guest receivable', 'is_active' => true, 'is_cash' => false],
    ]);
    $reservation = ['reservation_id' => 'res-2', 'res_no' => 'R-1002', 'guest_name' => 'Bo Guest'];

    expect(fn () => app(Folio::class)->post($reservation, 'Payment', 'Cash payment', -20, [
        'cash_account' => '1100',
    ]))->toThrow(RuleViolation::class, 'Choose the cash or bank account the money went into.');
    expect(DB::table('hotel_folio_items')->count())->toBe(0)
        ->and(DB::table('fin_journal')->count())->toBe(0);
});
