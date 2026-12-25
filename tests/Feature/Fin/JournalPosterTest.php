<?php

use App\Exceptions\RuleViolation;
use App\Fin\Financials\JournalPoster;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function journalPostingTables(): void
{
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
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
}

test('journal posting is balanced and repeated source events return the original entry', function () {
    journalPostingTables();
    DB::table('fin_accounts')->insert([
        ['account_code' => '1010', 'name' => 'Cash', 'is_active' => true],
        ['account_code' => '4000', 'name' => 'Revenue', 'is_active' => true],
    ]);
    $poster = app(JournalPoster::class);
    $lines = [
        JournalPoster::debit('1010', 120.25, 'D1', 'Cash received'),
        JournalPoster::credit('4000', 120.25, 'D1', 'Sale'),
    ];

    $id = $poster->post('Test sale', 'sale-1', '2026-12-01', 'Sale 1', $lines, 'Posted', 'u1');
    $retryId = $poster->post('Test sale', 'sale-1', '2026-12-01', 'Retry', [], 'Posted', 'u1');

    expect($retryId)->toBe($id)
        ->and(DB::table('fin_journal')->count())->toBe(1)
        ->and(DB::table('fin_journal_lines')->where('entry_id', $id)->count())->toBe(2)
        ->and(DB::table('fin_journal')->where('entry_id', $id)->value('entry_no'))->toMatch('/^JE-\d{4}-000001$/');
});

test('journal posting rejects empty unbalanced and inactive account entries', function () {
    journalPostingTables();
    DB::table('fin_accounts')->insert([
        ['account_code' => '1010', 'name' => 'Cash', 'is_active' => true],
        ['account_code' => '9999', 'name' => 'Inactive', 'is_active' => false],
    ]);
    $poster = app(JournalPoster::class);

    expect(fn () => $poster->post('Test', null, '2026-12-01', 'Empty', []))
        ->toThrow(RuleViolation::class, 'The journal entry has no amounts.');
    expect(fn () => $poster->post('Test', null, '2026-12-01', 'Unbalanced', [JournalPoster::debit('1010', 10)]))
        ->toThrow(RuleViolation::class, 'The journal entry does not balance:');
    expect(fn () => $poster->post('Test', null, '2026-12-01', 'Inactive', [
        JournalPoster::debit('9999', 10),
        JournalPoster::credit('1010', 10),
    ]))->toThrow(RuleViolation::class, 'Unknown or inactive account: 9999.');
    expect(DB::table('fin_journal')->count())->toBe(0);
});

test('reversing a journal entry swaps the original debit and credit lines', function () {
    journalPostingTables();
    DB::table('fin_accounts')->insert([
        ['account_code' => '1010', 'name' => 'Cash', 'is_active' => true],
        ['account_code' => '4000', 'name' => 'Revenue', 'is_active' => true],
    ]);
    $poster = app(JournalPoster::class);
    $originalId = $poster->post('Test sale', 'sale-2', '2026-12-01', 'Sale 2', [
        JournalPoster::debit('1010', 50),
        JournalPoster::credit('4000', 50),
    ]);
    $reversalId = $poster->reverse($originalId, '2026-12-02', 'Void sale 2');

    expect(DB::table('fin_journal')->where('entry_id', $reversalId)->value('source'))->toBe('Reversal')
        ->and(DB::table('fin_journal_lines')->where('entry_id', $reversalId)->where('account_code', '1010')->value('credit'))->toEqual(50)
        ->and(DB::table('fin_journal_lines')->where('entry_id', $reversalId)->where('account_code', '4000')->value('debit'))->toEqual(50)
        ->and($poster->reverse($originalId, '2026-12-02', 'Retry reversal'))->toBe($reversalId);
});
