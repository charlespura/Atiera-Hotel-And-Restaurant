<?php

use App\Core2\Restaurant\SaleCloser;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

function restaurantSaleTables(): void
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
    Schema::create('rest_outlets', function (Blueprint $table): void {
        $table->string('outlet_id')->primary();
        $table->string('name');
        $table->string('storeroom_id')->nullable();
        $table->string('department_id')->nullable();
    });
    Schema::create('rest_orders', function (Blueprint $table): void {
        $table->string('order_id')->primary();
        $table->string('order_no');
        $table->string('outlet_id');
        $table->string('order_type');
        $table->unsignedInteger('covers')->default(1);
        $table->string('reservation_id')->nullable();
        $table->string('status');
        $table->decimal('subtotal', 12, 2)->default(0);
        $table->decimal('discount', 12, 2)->default(0);
        $table->decimal('service_charge', 12, 2)->default(0);
        $table->decimal('service_charge_net', 12, 2)->default(0);
        $table->decimal('total', 12, 2)->default(0);
        $table->string('payment_method')->nullable();
        $table->decimal('amount_tendered', 12, 2)->nullable();
        $table->string('reference_no')->nullable();
        $table->string('opened_by')->nullable();
        $table->string('closed_by')->nullable();
        $table->dateTime('closed_at')->nullable();
        $table->string('stock_note')->nullable();
    });
    Schema::create('rest_order_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('order_id');
        $table->string('menu_item_id');
        $table->string('kind');
        $table->unsignedInteger('qty');
        $table->decimal('unit_price', 10, 2);
        $table->string('kitchen_status');
    });
    Schema::create('rest_recipe_lines', function (Blueprint $table): void {
        $table->string('menu_item_id');
        $table->string('item_id');
        $table->decimal('qty', 12, 4);
    });
    Schema::create('inventory_items', function (Blueprint $table): void {
        $table->string('item_id')->primary();
        $table->string('name');
        $table->string('category');
        $table->string('unit');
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
    Schema::create('hotel_guests', function (Blueprint $table): void {
        $table->string('guest_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('hotel_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('res_no');
        $table->string('guest_id');
        $table->string('status');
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
    LoyaltySchema::tables();
}

function seedRestaurantAccounts(): void
{
    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash', 'is_active' => true, 'is_cash' => true],
        ['account_code' => '1100', 'name' => 'Guest receivable', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '1200', 'name' => 'Food inventory', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '2170', 'name' => 'Service charges payable', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '2200', 'name' => 'Output VAT', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '4100', 'name' => 'Food sales', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '4110', 'name' => 'Beverage sales', 'is_active' => true, 'is_cash' => false],
        ['account_code' => '5000', 'name' => 'Food cost', 'is_active' => true, 'is_cash' => false],
    ]);
}

test('cash sale posts revenue service charge and recipe cost in one transaction', function () {
    restaurantSaleTables();
    seedRestaurantAccounts();
    DB::table('erp_settings')->insert([
        ['setting_key' => 'vat_rate', 'value' => '0.12'],
        ['setting_key' => 'service_charge_rate', 'value' => '0.10'],
        ['setting_key' => 'service_charge_order_types', 'value' => 'Dine-in,Room service'],
    ]);
    DB::table('rest_outlets')->insert(['outlet_id' => 'outlet-1', 'name' => 'Main restaurant', 'storeroom_id' => 'room-1', 'department_id' => 'D-REST']);
    DB::table('rest_orders')->insert([
        'order_id' => 'order-1', 'order_no' => 'POS-001', 'outlet_id' => 'outlet-1', 'order_type' => 'Dine-in',
        'status' => 'Open', 'discount' => 0, 'opened_by' => 'u1',
    ]);
    DB::table('rest_order_lines')->insert([
        'line_id' => 'line-1', 'order_id' => 'order-1', 'menu_item_id' => 'meal-1', 'kind' => 'Food',
        'qty' => 2, 'unit_price' => 56, 'kitchen_status' => 'Served',
    ]);
    DB::table('inventory_items')->insert([
        'item_id' => 'rice', 'name' => 'Rice', 'category' => 'Food', 'unit' => 'kg',
        'reorder_level' => 1, 'avg_cost' => 5, 'is_active' => true,
    ]);
    DB::table('storerooms')->insert(['storeroom_id' => 'room-1', 'name' => 'Kitchen storeroom']);
    DB::table('inventory_stock')->insert(['item_id' => 'rice', 'storeroom_id' => 'room-1', 'qty' => 10]);
    DB::table('rest_recipe_lines')->insert(['menu_item_id' => 'meal-1', 'item_id' => 'rice', 'qty' => 0.5]);

    $closer = app(SaleCloser::class);
    $closer->close(['order_id' => 'order-1'], 'pay', ['method' => 'Cash', 'tendered' => 130]);

    $sale = DB::table('rest_orders')->where('order_id', 'order-1')->first();
    $salesEntry = DB::table('fin_journal')->where('source', 'POS sale')->where('source_id', 'order-1')->first();
    $costEntry = DB::table('fin_journal')->where('source', 'POS cost of sales')->where('source_id', 'order-1')->first();

    expect($sale->status)->toBe('Paid')
        ->and((float) $sale->subtotal)->toBe(112.0)
        ->and((float) $sale->service_charge)->toBe(11.2)
        ->and((float) $sale->total)->toBe(123.2)
        ->and((float) $sale->service_charge_net)->toBe(10.0)
        ->and((float) $sale->amount_tendered)->toBe(130.0)
        ->and($salesEntry)->not->toBeNull()
        ->and($costEntry)->not->toBeNull()
        ->and((float) DB::table('inventory_stock')->where('item_id', 'rice')->value('qty'))->toBe(9.0)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $salesEntry->entry_id)->where('account_code', '2200')->value('credit'))->toBe(13.2)
        ->and((float) DB::table('fin_journal_lines')->where('entry_id', $costEntry->entry_id)->where('account_code', '5000')->value('debit'))->toBe(5.0);

    expect(fn () => $closer->close(['order_id' => 'order-1'], 'pay', ['method' => 'Cash', 'tendered' => 130]))
        ->toThrow(RuleViolation::class, 'This order is already closed.');
});

test('room service sale posts its charge to an in-house guest folio', function () {
    restaurantSaleTables();
    seedRestaurantAccounts();
    DB::table('erp_settings')->insert([
        ['setting_key' => 'vat_rate', 'value' => '0.12'],
        ['setting_key' => 'hotel_department_id', 'value' => 'D-HOTEL'],
    ]);
    DB::table('rest_outlets')->insert(['outlet_id' => 'outlet-2', 'name' => 'Room service', 'department_id' => 'D-REST']);
    DB::table('rest_orders')->insert([
        'order_id' => 'order-2', 'order_no' => 'POS-002', 'outlet_id' => 'outlet-2', 'order_type' => 'Take-out',
        'status' => 'Open', 'discount' => 0, 'opened_by' => 'u1',
    ]);
    DB::table('rest_order_lines')->insert([
        'line_id' => 'line-2', 'order_id' => 'order-2', 'menu_item_id' => 'meal-2', 'kind' => 'Beverage',
        'qty' => 1, 'unit_price' => 112, 'kitchen_status' => 'Served',
    ]);
    DB::table('hotel_guests')->insert(['guest_id' => 'guest-1', 'first_name' => 'Mia', 'last_name' => 'Guest']);
    DB::table('hotel_reservations')->insert([
        'reservation_id' => 'res-1', 'res_no' => 'R-1001', 'guest_id' => 'guest-1', 'status' => 'Checked in',
    ]);

    app(SaleCloser::class)->close(['order_id' => 'order-2'], 'room', ['reservation_id' => 'res-1']);

    $sale = DB::table('rest_orders')->where('order_id', 'order-2')->first();
    $folioItem = DB::table('hotel_folio_items')->where('source', 'rest_orders')->where('source_id', 'order-2')->first();

    expect($sale->status)->toBe('Charged to room')
        ->and($sale->reservation_id)->toBe('res-1')
        ->and($folioItem)->not->toBeNull()
        ->and($folioItem->kind)->toBe('Restaurant')
        ->and((float) $folioItem->amount)->toBe(112.0);
});
