<?php

use App\Core2\Restaurant\KitchenService;
use App\Core2\Restaurant\PosService;
use App\Core2\Restaurant\QrService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

function core2PosKitchenQrSchema(): void
{
    Schema::create('users', function (Blueprint $table): void {
        $table->string('user_id')->primary();
        $table->string('username')->unique();
        $table->boolean('is_active')->default(true);
        $table->string('manager_pin_hash')->nullable();
        $table->dateTime('manager_pin_locked_until')->nullable();
    });
    Schema::create('roles', function (Blueprint $table): void {
        $table->string('role_id')->primary();
        $table->string('name');
    });
    Schema::create('permissions', function (Blueprint $table): void {
        $table->string('permission_id')->primary();
        $table->string('name')->unique();
    });
    Schema::create('role_permissions', function (Blueprint $table): void {
        $table->string('role_id');
        $table->string('permission_id');
        $table->string('scope')->default('all');
    });
    Schema::create('user_roles', function (Blueprint $table): void {
        $table->string('user_id');
        $table->string('role_id');
    });
    Schema::create('manager_pin_attempts', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('manager_user_id');
        $table->dateTime('attempted_at')->useCurrent();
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
        $table->string('description')->nullable();
    });
    Schema::create('rest_outlets', function (Blueprint $table): void {
        $table->string('outlet_id')->primary();
        $table->string('name');
        $table->string('storeroom_id')->nullable();
        $table->string('department_id')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('rest_tables', function (Blueprint $table): void {
        $table->string('table_id')->primary();
        $table->string('outlet_id');
        $table->string('name');
        $table->integer('seats')->default(4);
        $table->string('qr_key')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('hotel_rooms', function (Blueprint $table): void {
        $table->string('room_id')->primary();
        $table->string('room_no');
        $table->integer('floor')->default(1);
        $table->string('qr_key')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('hotel_guests', function (Blueprint $table): void {
        $table->string('guest_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('hotel_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('guest_id');
        $table->string('room_id')->nullable();
        $table->string('status');
    });
    Schema::create('rest_menu_items', function (Blueprint $table): void {
        $table->string('menu_item_id')->primary();
        $table->string('name');
        $table->string('category');
        $table->string('kind');
        $table->decimal('price', 12, 2);
        $table->boolean('is_available')->default(true);
    });
    Schema::create('rest_orders', function (Blueprint $table): void {
        $table->string('order_id')->primary();
        $table->string('order_no')->unique();
        $table->string('outlet_id');
        $table->string('order_type');
        $table->string('source')->nullable();
        $table->string('table_id')->nullable();
        $table->string('reservation_id')->nullable();
        $table->string('guest_name')->nullable();
        $table->integer('covers')->default(1);
        $table->string('server_id')->nullable();
        $table->string('opened_by')->nullable();
        $table->decimal('subtotal', 12, 2)->default(0);
        $table->decimal('discount', 12, 2)->default(0);
        $table->string('discount_reason')->nullable();
        $table->string('discount_requested_by')->nullable();
        $table->string('discount_approved_by')->nullable();
        $table->dateTime('discount_requested_at')->nullable();
        $table->decimal('service_charge', 12, 2)->default(0);
        $table->decimal('total', 12, 2)->default(0);
        $table->string('status')->default('Open');
        $table->string('void_reason')->nullable();
        $table->string('void_requested_by')->nullable();
        $table->string('void_approved_by')->nullable();
        $table->dateTime('void_requested_at')->nullable();
        $table->string('closed_by')->nullable();
        $table->dateTime('closed_at')->nullable();
        $table->dateTime('opened_at')->useCurrent();
    });
    Schema::create('rest_order_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('order_id');
        $table->string('qr_order_id')->nullable();
        $table->string('menu_item_id');
        $table->string('name');
        $table->string('kind');
        $table->integer('qty');
        $table->decimal('unit_price', 12, 2);
        $table->string('notes')->nullable();
        $table->dateTime('sent_at')->nullable();
        $table->string('kitchen_status')->default('New');
        $table->dateTime('ready_at')->nullable();
        $table->string('void_reason')->nullable();
        $table->string('void_requested_by')->nullable();
        $table->string('void_approved_by')->nullable();
        $table->dateTime('void_requested_at')->nullable();
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('rest_qr_orders', function (Blueprint $table): void {
        $table->string('qr_order_id')->primary();
        $table->string('ref_no')->unique();
        $table->string('outlet_id');
        $table->string('order_type');
        $table->string('table_id')->nullable();
        $table->string('room_id')->nullable();
        $table->string('kiosk_id')->nullable();
        $table->string('reservation_id')->nullable();
        $table->string('guest_name')->nullable();
        $table->string('notes')->nullable();
        $table->string('status')->default('Pending');
        $table->string('order_id')->nullable();
        $table->string('reject_reason')->nullable();
        $table->string('handled_by')->nullable();
        $table->dateTime('handled_at')->nullable();
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('rest_qr_order_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('qr_order_id');
        $table->string('menu_item_id');
        $table->string('name');
        $table->string('kind');
        $table->integer('qty');
        $table->decimal('unit_price', 12, 2);
        $table->string('notes')->nullable();
    });
    Schema::create('guest_kiosks', function (Blueprint $table): void {
        $table->string('kiosk_id')->primary();
        $table->string('name');
        $table->string('device_key');
        $table->string('outlet_id')->nullable();
        $table->boolean('takes_rooms')->default(false);
        $table->boolean('is_active')->default(true);
        $table->string('created_by')->nullable();
    });

    LoyaltySchema::tables();

    DB::table('users')->insert([
        ['user_id' => 'srv-1', 'username' => 'server', 'is_active' => 1, 'manager_pin_hash' => null],
        ['user_id' => 'mgr-1', 'username' => 'posmgr', 'is_active' => 1, 'manager_pin_hash' => password_hash('135790', PASSWORD_DEFAULT)],
    ]);
    DB::table('roles')->insert(['role_id' => 'role-pos', 'name' => 'POS Supervisor']);
    DB::table('permissions')->insert(['permission_id' => 'perm-pos', 'name' => 'pos.supervise']);
    DB::table('role_permissions')->insert(['role_id' => 'role-pos', 'permission_id' => 'perm-pos', 'scope' => 'all']);
    DB::table('user_roles')->insert(['user_id' => 'mgr-1', 'role_id' => 'role-pos']);

    DB::table('rest_outlets')->insert(['outlet_id' => 'out-1', 'name' => 'Cafe Atiera', 'is_active' => 1]);
    DB::table('rest_tables')->insert(['table_id' => 'tbl-1', 'outlet_id' => 'out-1', 'name' => 'T1', 'seats' => 4, 'is_active' => 1]);
    DB::table('rest_menu_items')->insert([
        'menu_item_id' => 'mnu-1',
        'name' => 'Club Sandwich',
        'category' => 'Mains',
        'kind' => 'Food',
        'price' => 350.00,
        'is_available' => 1,
    ]);
}

it('preserves legacy pos, kitchen, and qr redirects with query parameters', function (): void {
    $this->get('/core2/restaurant/pos.php?tab=sales')
        ->assertStatus(308)
        ->assertRedirect('/core2/restaurant/pos?tab=sales');

    $this->get('/core2/restaurant/kitchen.php?outlet=out-1')
        ->assertStatus(308)
        ->assertRedirect('/core2/restaurant/kitchen?outlet=out-1');

    $this->get('/core2/restaurant/qr.php?tab=codes')
        ->assertStatus(308)
        ->assertRedirect('/core2/restaurant/qr?tab=codes');
});

it('runs POS order, kitchen display, and manager-approved discount flow', function (): void {
    core2PosKitchenQrSchema();
    $pos = app(PosService::class);
    $kitchen = app(KitchenService::class);
    $me = ['user_id' => 'srv-1', 'employee_id' => 'emp-1'];

    [$orderId, $isNew] = $pos->open('out-1', ['order_type' => 'Dine-in', 'table_id' => 'tbl-1', 'covers' => 2], $me);
    expect($isNew)->toBeTrue();

    $order = $pos->order($orderId);
    $pos->add($order, 'mnu-1', 2, 'No mayo');
    expect($pos->send($order))->toBe(1);

    $lines = $kitchen->lines('out-1');
    expect($lines)->toHaveCount(1);
    $lineId = (string) $lines[0]['line_id'];

    $kitchen->move('preparing', $lineId, $orderId);
    expect(DB::table('rest_order_lines')->where('line_id', $lineId)->value('kitchen_status'))->toBe('Preparing');

    $kitchen->move('ready', $lineId, $orderId);
    $pos->served($order);
    expect(DB::table('rest_order_lines')->where('line_id', $lineId)->value('kitchen_status'))->toBe('Served');

    expect(fn () => $pos->discount($order, 'percent', 20, 'VIP', 'srv-1', []))
        ->toThrow(RuleViolation::class, 'six-digit PIN');

    $discount = $pos->discount($order, 'percent', 20, 'VIP', 'srv-1', ['username' => 'posmgr', 'pin' => '135790']);
    expect($discount)->toBe(140.0);
});

it('tells the other POS supervisors when a manager PIN approves a void or discount, emailing only order voids', function (): void {
    core2PosKitchenQrSchema();
    config(['mail.notifications.realtime' => false]);
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('department_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->increments('notification_id');
        foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message'] as $column) {
            $table->string($column)->nullable();
        }
        $table->boolean('is_enabled')->default(true);
        $table->boolean('needs_action')->default(false);
    });
    DB::table('users')->insert(['user_id' => 'mgr-2', 'username' => 'nightmgr', 'is_active' => 1]);
    DB::table('user_roles')->insert(['user_id' => 'mgr-2', 'role_id' => 'role-pos']);
    DB::table('employees')->insert(['employee_id' => 'emp-1', 'user_id' => 'srv-1', 'first_name' => 'Rico', 'last_name' => 'Santos']);
    $pos = app(PosService::class);
    $manager = ['username' => 'posmgr', 'pin' => '135790'];
    [$orderId] = $pos->open('out-1', ['order_type' => 'Dine-in', 'table_id' => 'tbl-1', 'covers' => 2], ['user_id' => 'srv-1', 'employee_id' => 'emp-1']);
    $order = $pos->order($orderId);
    $pos->add($order, 'mnu-1', 2, '');
    $pos->send($order);
    $notices = fn () => DB::table('notifications')->orderBy('notification_id')->get(['recipient_id', 'title', 'is_enabled', 'needs_action'])->map(fn ($row) => (array) $row)->all();
    expect($notices())->toBe([]);

    $pos->discount($pos->order($orderId), 'percent', 20, 'VIP', 'srv-1', $manager);
    $orderNo = $order['order_no'];
    expect($notices())->toEqual([
        ['recipient_id' => 'mgr-2', 'title' => 'Discount approved on '.$orderNo, 'is_enabled' => 0, 'needs_action' => 0],
        ['recipient_id' => 'mgr-1', 'title' => 'Discount approved on '.$orderNo, 'is_enabled' => 0, 'needs_action' => 0],
    ]);
    expect(DB::table('notifications')->where('recipient_id', 'mgr-2')->value('message'))
        ->toContain('given by Rico Santos with posmgr\'s manager PIN. Reason: VIP');

    $pos->voidOrder($pos->order($orderId), 'Guest walked out', 'srv-1', $manager);
    expect(array_slice($notices(), 2))->toEqual([
        ['recipient_id' => 'mgr-2', 'title' => 'Voided order '.$orderNo, 'is_enabled' => 1, 'needs_action' => 0],
        ['recipient_id' => 'mgr-1', 'title' => 'Voided order '.$orderNo, 'is_enabled' => 1, 'needs_action' => 0],
    ]);
});

it('accepts QR orders into POS and manages QR keys and kiosks', function (): void {
    core2PosKitchenQrSchema();
    $qr = app(QrService::class);
    $me = ['user_id' => 'srv-1', 'employee_id' => 'emp-1'];

    $qr->fillMissingKeys();
    $oldKey = (string) DB::table('rest_tables')->where('table_id', 'tbl-1')->value('qr_key');
    expect(strlen($oldKey))->toBe(32);

    $qr->newCode('table', 'tbl-1');
    $newKey = (string) DB::table('rest_tables')->where('table_id', 'tbl-1')->value('qr_key');
    expect($newKey)->not->toBe($oldKey);

    DB::table('rest_qr_orders')->insert([
        'qr_order_id' => 'qr-1',
        'ref_no' => 'QR-001',
        'outlet_id' => 'out-1',
        'order_type' => 'Dine-in',
        'table_id' => 'tbl-1',
        'guest_name' => 'Table T1',
        'status' => 'Pending',
    ]);
    DB::table('rest_qr_order_lines')->insert([
        'line_id' => 'qrl-1',
        'qr_order_id' => 'qr-1',
        'menu_item_id' => 'mnu-1',
        'name' => 'Club Sandwich',
        'kind' => 'Food',
        'qty' => 1,
        'unit_price' => 350.00,
    ]);

    $orderId = $qr->accept('qr-1', $me, 2);
    expect(DB::table('rest_qr_orders')->where('qr_order_id', 'qr-1')->value('status'))->toBe('Accepted');
    expect(DB::table('rest_order_lines')->where('order_id', $orderId)->count())->toBe(1);

    $kioskName = $qr->saveKiosk('', true, 'Lobby Kiosk', 'out-1', true, 'srv-1');
    expect($kioskName)->toBe('Lobby Kiosk');
});

it('voids an order once and refuses a discount or dish void on an order that is already closed', function (): void {
    core2PosKitchenQrSchema();
    $pos = app(PosService::class);
    $manager = ['username' => 'posmgr', 'pin' => '135790'];
    [$orderId] = $pos->open('out-1', ['order_type' => 'Dine-in', 'table_id' => 'tbl-1', 'covers' => 2], ['user_id' => 'srv-1', 'employee_id' => 'emp-1']);
    $order = $pos->order($orderId);
    $pos->add($order, 'mnu-1', 2, '');
    $pos->send($order);
    $lineId = (string) DB::table('rest_order_lines')->where('order_id', $orderId)->value('line_id');

    // Every call below carries the order as the page loaded it, before the void: like a double click or a second till.
    $stale = $pos->order($orderId);
    $pos->voidOrder($stale, 'Guest walked out', 'srv-1', $manager);
    expect(DB::table('rest_orders')->where('order_id', $orderId)->value('status'))->toBe('Void');

    expect(fn () => $pos->voidOrder($stale, 'Guest walked out', 'srv-1', $manager))
        ->toThrow(RuleViolation::class, 'This order is already closed.');
    expect(fn () => $pos->discount($stale, 'percent', 20, 'VIP', 'srv-1', $manager))
        ->toThrow(RuleViolation::class, 'This order is already closed.');
    expect(fn () => $pos->voidLine($stale, $lineId, 'Wrong dish', 'srv-1', $manager))
        ->toThrow(RuleViolation::class, 'This order is already closed.');
    expect(DB::table('rest_orders')->where('order_id', $orderId)->value('discount'))->toEqual(0);
});
