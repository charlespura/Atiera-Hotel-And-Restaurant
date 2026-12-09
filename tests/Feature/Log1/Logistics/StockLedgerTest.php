<?php

use App\Exceptions\RuleViolation;
use App\Log1\Logistics\StockLedger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function stockLedgerTables(): void
{
    Schema::create('inventory_items', function (Blueprint $table): void {
        $table->string('item_id')->primary();
        $table->string('name');
        $table->string('category');
        $table->string('unit')->default('pc');
        $table->decimal('reorder_level', 12, 3)->default(0);
        $table->decimal('avg_cost', 12, 4)->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('storerooms', function (Blueprint $table): void {
        $table->string('storeroom_id')->primary();
        $table->string('name');
    });
    Schema::create('inventory_stock', function (Blueprint $table): void {
        $table->string('item_id');
        $table->string('storeroom_id');
        $table->decimal('qty', 12, 3)->default(0);
        $table->primary(['item_id', 'storeroom_id']);
    });
    Schema::create('stock_movements', function (Blueprint $table): void {
        $table->string('movement_id')->primary();
        $table->string('item_id');
        $table->string('storeroom_id');
        $table->string('type');
        $table->decimal('qty', 12, 3);
        $table->decimal('unit_cost', 12, 4)->default(0);
        $table->decimal('total_cost', 14, 2)->default(0);
        $table->string('department_id')->nullable();
        $table->string('ref_type')->nullable();
        $table->string('ref_id')->nullable();
        $table->string('ref_no')->nullable();
        $table->string('note')->nullable();
        $table->string('created_by')->nullable();
    });
}

test('stock receipts update weighted average cost and issues use that average', function () {
    stockLedgerTables();
    DB::table('inventory_items')->insert([
        'item_id' => 'item-1', 'name' => 'Rice', 'category' => 'Food', 'unit' => 'kg',
        'reorder_level' => 2, 'avg_cost' => 10, 'is_active' => true,
    ]);
    DB::table('storerooms')->insert([
        ['storeroom_id' => 'room-1', 'name' => 'Main warehouse'],
        ['storeroom_id' => 'room-2', 'name' => 'Kitchen storeroom'],
    ]);
    DB::table('inventory_stock')->insert([
        ['item_id' => 'item-1', 'storeroom_id' => 'room-1', 'qty' => 10],
        ['item_id' => 'item-1', 'storeroom_id' => 'room-2', 'qty' => 5],
    ]);
    $ledger = app(StockLedger::class);

    $receivedValue = $ledger->move('item-1', 'room-1', 5, 20, ['type' => 'Receive', 'ref_no' => 'RR-1']);
    $issuedValue = $ledger->move('item-1', 'room-1', -4, null, ['type' => 'Issue', 'department_id' => 'D1']);

    expect($receivedValue)->toBe(100.0)
        ->and((float) DB::table('inventory_items')->where('item_id', 'item-1')->value('avg_cost'))->toBe(12.5)
        ->and($issuedValue)->toBe(50.0)
        ->and((float) DB::table('inventory_stock')->where('item_id', 'item-1')->where('storeroom_id', 'room-1')->value('qty'))->toBe(11.0)
        ->and(DB::table('stock_movements')->count())->toBe(2)
        ->and((float) DB::table('stock_movements')->where('type', 'Issue')->value('unit_cost'))->toBe(12.5);
});

test('stock ledger refuses an issue that would make the storeroom balance negative', function () {
    stockLedgerTables();
    DB::table('inventory_items')->insert([
        'item_id' => 'item-2', 'name' => 'Milk', 'category' => 'Beverage', 'unit' => 'L',
        'reorder_level' => 3, 'avg_cost' => 80, 'is_active' => true,
    ]);
    DB::table('storerooms')->insert(['storeroom_id' => 'room-1', 'name' => 'Bar storeroom']);
    DB::table('inventory_stock')->insert(['item_id' => 'item-2', 'storeroom_id' => 'room-1', 'qty' => 2]);

    expect(fn () => app(StockLedger::class)->move('item-2', 'room-1', -3, null))
        ->toThrow(RuleViolation::class, 'Milk: only 2 L in Bar storeroom.');
    expect((float) DB::table('inventory_stock')->where('item_id', 'item-2')->value('qty'))->toBe(2.0)
        ->and(DB::table('stock_movements')->count())->toBe(0)
        ->and(StockLedger::quantity(12.5))->toBe('12.5')
        ->and(StockLedger::accounts('Linen'))->toBe(['1220', '5210']);
});

test('low stock list returns active items at or below their reorder level', function () {
    stockLedgerTables();
    DB::table('inventory_items')->insert([
        ['item_id' => 'low', 'name' => 'Low item', 'category' => 'Other', 'unit' => 'pc', 'reorder_level' => 5, 'avg_cost' => 1, 'is_active' => true],
        ['item_id' => 'healthy', 'name' => 'Healthy item', 'category' => 'Other', 'unit' => 'pc', 'reorder_level' => 2, 'avg_cost' => 1, 'is_active' => true],
        ['item_id' => 'inactive', 'name' => 'Inactive item', 'category' => 'Other', 'unit' => 'pc', 'reorder_level' => 5, 'avg_cost' => 1, 'is_active' => false],
    ]);
    DB::table('storerooms')->insert(['storeroom_id' => 'room-1', 'name' => 'Main warehouse']);
    DB::table('inventory_stock')->insert([
        ['item_id' => 'low', 'storeroom_id' => 'room-1', 'qty' => 3],
        ['item_id' => 'healthy', 'storeroom_id' => 'room-1', 'qty' => 6],
    ]);

    $items = app(StockLedger::class)->lowStock();

    expect(array_column($items, 'item_id'))->toBe(['low']);
});
