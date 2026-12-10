<?php

use App\Core2\Restaurant\MenuService;
use App\Core2\Restaurant\TableService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function core2MenuAndTablesSchema(): void
{
    Schema::create('erp_sequences', function (Blueprint $table): void {
        $table->string('prefix');
        $table->unsignedSmallInteger('year');
        $table->unsignedInteger('last_no')->default(0);
        $table->primary(['prefix', 'year']);
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('group_key');
        $table->string('name');
        $table->string('system_key')->nullable();
        $table->string('behavior_key')->nullable();
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('inventory_items', function (Blueprint $table): void {
        $table->string('item_id')->primary();
        $table->string('name');
        $table->string('unit')->default('kg');
        $table->decimal('avg_cost', 12, 2)->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('rest_menu_items', function (Blueprint $table): void {
        $table->string('menu_item_id')->primary();
        $table->string('code')->unique();
        $table->string('name');
        $table->string('category');
        $table->string('kind');
        $table->decimal('price', 12, 2);
        $table->string('description')->nullable();
        $table->boolean('is_available')->default(true);
    });
    Schema::create('rest_recipe_lines', function (Blueprint $table): void {
        $table->string('menu_item_id');
        $table->string('item_id');
        $table->decimal('qty', 12, 4);
        $table->primary(['menu_item_id', 'item_id']);
    });
    Schema::create('rest_outlets', function (Blueprint $table): void {
        $table->string('outlet_id')->primary();
        $table->string('name');
        $table->string('storeroom_id')->nullable();
        $table->string('department_id')->nullable();
        $table->boolean('is_active')->default(true);
        $table->string('description')->nullable();
        $table->time('opens_at')->nullable();
        $table->time('closes_at')->nullable();
        $table->boolean('show_online')->default(false);
        $table->boolean('takes_bookings')->default(false);
    });
    Schema::create('rest_tables', function (Blueprint $table): void {
        $table->string('table_id')->primary();
        $table->string('outlet_id');
        $table->string('name');
        $table->integer('seats')->default(4);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('rest_table_bookings', function (Blueprint $table): void {
        $table->string('booking_id')->primary();
        $table->string('booking_no')->unique();
        $table->string('outlet_id');
        $table->string('table_id')->nullable();
        $table->string('guest_name');
        $table->string('phone')->nullable();
        $table->string('email')->nullable();
        $table->integer('party_size')->default(2);
        $table->dateTime('reserved_at');
        $table->string('notes')->nullable();
        $table->string('review_note')->nullable();
        $table->string('status')->default('Booked');
        $table->string('created_by')->nullable();
    });
    Schema::create('rest_orders', function (Blueprint $table): void {
        $table->string('order_id')->primary();
        $table->string('order_no')->unique();
        $table->string('outlet_id');
        $table->string('order_type');
        $table->string('table_id')->nullable();
        $table->string('guest_name')->nullable();
        $table->integer('covers')->default(1);
        $table->string('server_id')->nullable();
        $table->string('opened_by')->nullable();
        $table->string('status')->default('Open');
    });

    DB::table('hr_configurable_types')->insert([
        'type_id' => 'cat-mains',
        'group_key' => 'restaurant_category',
        'name' => 'Mains',
        'behavior_key' => 'Food',
        'is_active' => 1,
    ]);
    DB::table('inventory_items')->insert([
        'item_id' => 'inv-beef',
        'name' => 'Beef Tenderloin',
        'unit' => 'kg',
        'avg_cost' => 600.00,
        'is_active' => 1,
    ]);
}

it('preserves legacy menu and tables redirects with query parameters', function (): void {
    $this->get('/core2/restaurant/menu.php?tab=outlets')
        ->assertStatus(308)
        ->assertRedirect('/core2/restaurant/menu?tab=outlets');

    $this->get('/core2/restaurant/tables.php?tab=requests')
        ->assertStatus(308)
        ->assertRedirect('/core2/restaurant/tables?tab=requests');
});

it('saves menu items, computes recipe food cost, and validates outlet booking hours', function (): void {
    core2MenuAndTablesSchema();
    $menu = app(MenuService::class);

    [$id, $name] = $menu->saveItem([
        'name' => 'Beef Salpicao',
        'price' => 550.00,
        'category' => 'Mains',
        'description' => 'Garlic beef cubes',
    ]);
    expect($name)->toBe('Beef Salpicao');

    $menu->addRecipeLine($id, 'inv-beef', 0.25);
    $items = $menu->items();
    expect((float) $items[0]['cost'])->toBe(150.0);
    expect((int) $items[0]['ingredients'])->toBe(1);

    expect(fn () => $menu->saveOutlet([
        'name' => 'Main Dining',
        'show_online' => true,
        'takes_bookings' => true,
        'opens_at' => '',
        'closes_at' => '',
    ]))->toThrow(RuleViolation::class, 'opening and closing time');

    $outlet = $menu->saveOutlet([
        'name' => 'Main Dining',
        'show_online' => true,
        'takes_bookings' => true,
        'opens_at' => '06:00',
        'closes_at' => '22:00',
    ]);
    expect($outlet)->toBe('Main Dining');
});

it('enforces 2-hour table booking conflicts and seats parties into POS orders', function (): void {
    core2MenuAndTablesSchema();
    $menu = app(MenuService::class);
    $tables = app(TableService::class);

    $menu->saveOutlet(['name' => 'Cafe', 'is_active' => true]);
    $outletId = (string) DB::table('rest_outlets')->value('outlet_id');
    $tables->saveTable($outletId, ['name' => 'T1', 'seats' => 4, 'is_active' => true]);
    $tableId = (string) DB::table('rest_tables')->value('table_id');

    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $tables->book($outletId, $tomorrow, [
        'time' => '18:00',
        'guest_name' => 'Liza Soberano',
        'party_size' => 4,
        'table_id' => $tableId,
    ], 'user-1');

    expect(fn () => $tables->book($outletId, $tomorrow, [
        'time' => '19:00',
        'guest_name' => 'Mark Cruz',
        'party_size' => 2,
        'table_id' => $tableId,
    ], 'user-1'))->toThrow(RuleViolation::class, 'within 2 hours');

    $bookingId = (string) DB::table('rest_table_bookings')->value('booking_id');
    $booked = $tables->booked($bookingId);
    $orderId = $tables->seat($booked, $tableId, ['user_id' => 'user-1', 'employee_id' => 'emp-1']);

    expect(DB::table('rest_table_bookings')->where('booking_id', $bookingId)->value('status'))->toBe('Seated');
    expect(DB::table('rest_orders')->where('order_id', $orderId)->value('status'))->toBe('Open');
});
