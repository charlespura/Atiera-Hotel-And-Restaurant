<?php

use App\Core1\Hotel\Folio;
use App\Core1\Hotel\FrontDeskService;
use App\Core1\Hotel\HotelOperations;
use App\Core1\Hotel\ReservationService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Core1\Hotel\LoyaltySchema;

function core1StayTables(): void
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
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('manager_pin_attempts', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('manager_user_id');
        $table->dateTime('attempted_at')->useCurrent();
    });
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
    Schema::create('fin_customers', function (Blueprint $table): void {
        $table->string('customer_id')->primary();
        $table->string('name');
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
        $table->string('source');
        $table->string('source_id');
        $table->decimal('net_amount', 12, 2);
        $table->decimal('vat_amount', 12, 2);
        $table->decimal('total', 12, 2);
        $table->string('created_by')->nullable();
    });
    Schema::create('fin_invoice_lines', function (Blueprint $table): void {
        $table->string('line_id')->primary();
        $table->string('invoice_id');
        $table->string('description');
        $table->string('account_code');
        $table->string('department_id')->nullable();
        $table->decimal('amount', 12, 2);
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
    Schema::create('hotel_room_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('code');
        $table->string('name');
        $table->integer('max_guests')->default(2);
        $table->decimal('base_rate', 12, 2);
        $table->decimal('extra_person_rate', 12, 2)->default(0);
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('hotel_rates', function (Blueprint $table): void {
        $table->string('rate_id')->primary();
        $table->string('type_id');
        $table->string('name');
        $table->date('start_date');
        $table->date('end_date');
        $table->decimal('rate', 12, 2);
    });
    Schema::create('hotel_rooms', function (Blueprint $table): void {
        $table->string('room_id')->primary();
        $table->string('room_no');
        $table->integer('floor')->default(1);
        $table->string('type_id');
        $table->string('housekeeping_status')->default('Clean');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('hotel_guests', function (Blueprint $table): void {
        $table->string('guest_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->string('id_type')->nullable();
        $table->string('id_number')->nullable();
        $table->string('nationality')->nullable();
        $table->string('address')->nullable();
        $table->boolean('vip')->default(false);
        $table->boolean('blacklisted')->default(false);
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('hotel_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('res_no')->unique();
        $table->string('guest_id');
        $table->string('type_id');
        $table->string('room_id')->nullable();
        $table->date('arrival');
        $table->date('departure');
        $table->integer('adults')->default(2);
        $table->integer('children')->default(0);
        $table->decimal('rate', 12, 2);
        $table->decimal('stay_total', 12, 2);
        $table->string('source')->default('Phone');
        $table->string('customer_id')->nullable();
        $table->string('status');
        $table->string('special_requests')->nullable();
        $table->string('cancel_reason')->nullable();
        $table->decimal('deposit_required', 12, 2)->default(0);
        $table->boolean('deposit_applied')->default(false);
        $table->string('created_by')->nullable();
        $table->string('confirmed_by')->nullable();
        $table->dateTime('checked_in_at')->nullable();
        $table->dateTime('checked_out_at')->nullable();
        $table->string('feedback_token')->nullable();
        $table->dateTime('created_at')->useCurrent();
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
        $table->dateTime('created_at')->useCurrent();
    });
    Schema::create('fleet_trips', function (Blueprint $table): void {
        $table->string('trip_id', 36)->primary();
        $table->string('trip_no', 20)->nullable();
        $table->string('trip_type', 100)->nullable();
        $table->string('reservation_id', 36)->nullable();
        $table->string('pickup', 160)->nullable();
        $table->string('destination', 160)->nullable();
        $table->dateTime('depart_at')->nullable();
        $table->decimal('charge_amount', 10, 2)->default(0);
        $table->string('status', 20)->nullable();
    });
    Schema::create('hotel_hk_tasks', function (Blueprint $table): void {
        $table->string('task_id')->primary();
        $table->string('room_id');
        $table->date('task_date');
        $table->string('kind');
        $table->string('notes')->nullable();
        $table->unique(['room_id', 'task_date', 'kind']);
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

    LoyaltySchema::tables();

    DB::table('fin_accounts')->insert([
        ['account_code' => '1000', 'name' => 'Cash on hand', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1010', 'name' => 'Main bank', 'is_active' => 1, 'is_cash' => 1],
        ['account_code' => '1100', 'name' => 'AR guests', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '1110', 'name' => 'AR city ledger', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2200', 'name' => 'Output VAT', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '2300', 'name' => 'Guest deposits', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '4000', 'name' => 'Room revenue', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '4300', 'name' => 'Other hotel revenue', 'is_active' => 1, 'is_cash' => 0],
        ['account_code' => '4900', 'name' => 'Other income', 'is_active' => 1, 'is_cash' => 0],
    ]);

    DB::table('hotel_room_types')->insert([
        'type_id' => 'type-deluxe',
        'code' => 'DLX',
        'name' => 'Deluxe Room',
        'max_guests' => 2,
        'base_rate' => 3360.00,
        'extra_person_rate' => 500.00,
        'sort_order' => 1,
        'is_active' => 1,
    ]);
    DB::table('hotel_rooms')->insert([
        'room_id' => 'room-101',
        'room_no' => '101',
        'floor' => 1,
        'type_id' => 'type-deluxe',
        'housekeeping_status' => 'Clean',
        'is_active' => 1,
    ]);
}

it('preserves legacy reservation and front desk redirects with query parameters', function (): void {
    $this->get('/core1/hotel/reservations.php?tab=requests')
        ->assertStatus(308)
        ->assertRedirect('/core1/hotel/reservations?tab=requests');

    $this->get('/core1/hotel/frontdesk.php?id=res-1')
        ->assertStatus(308)
        ->assertRedirect('/core1/hotel/frontdesk?id=res-1');
});

it('prevents overbooking, holds deposits in 2300, and handles cancellation fees', function (): void {
    core1StayTables();
    $today = date('Y-m-d');
    $arrival = date('Y-m-d', strtotime('+1 day'));
    $departure = date('Y-m-d', strtotime('+3 days'));

    $service = app(ReservationService::class);
    [$id] = $service->create([
        'type_id' => 'type-deluxe',
        'arrival' => $arrival,
        'departure' => $departure,
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Ana',
        'last_name' => 'Reyes',
        'email' => 'ana@example.com',
        'phone' => '09171234567',
        'source' => 'Phone',
    ], 'user-1', $today);

    expect(fn () => $service->create([
        'type_id' => 'type-deluxe',
        'arrival' => $arrival,
        'departure' => $departure,
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Ben',
        'last_name' => 'Cruz',
        'source' => 'Walk-in',
    ], 'user-1', $today))->toThrow(RuleViolation::class, 'Availability');

    $hotel = app(HotelOperations::class);
    $res = $hotel->findReservation($id);
    $service->deposit($res, 3360.00, 'Bank transfer', 'BPI-123', '1010');
    expect($service->deposits($id))->toBe(3360.0);

    [$held, $kept] = $service->cancel($res, false, 'Guest changed plans', true, '1010', $today);
    expect($held)->toBe(3360.0);
    expect($kept)->toBeTrue();
    expect(DB::table('hotel_reservations')->where('reservation_id', $id)->value('status'))->toBe('Cancelled');
});

it('runs check-in, idempotent night audit, manager-approved discount, and check-out', function (): void {
    core1StayTables();
    $today = date('Y-m-d');
    $departure = date('Y-m-d', strtotime('+2 days'));

    DB::table('users')->insert([
        ['user_id' => 'clerk-1', 'username' => 'clerk', 'is_active' => 1, 'manager_pin_hash' => null],
        ['user_id' => 'mgr-1', 'username' => 'manager', 'is_active' => 1, 'manager_pin_hash' => password_hash('246810', PASSWORD_DEFAULT)],
    ]);
    DB::table('roles')->insert(['role_id' => 'role-sup', 'name' => 'Supervisor']);
    DB::table('permissions')->insert(['permission_id' => 'perm-sup', 'name' => 'frontdesk.supervise']);
    DB::table('role_permissions')->insert(['role_id' => 'role-sup', 'permission_id' => 'perm-sup', 'scope' => 'all']);
    DB::table('user_roles')->insert(['user_id' => 'mgr-1', 'role_id' => 'role-sup']);

    $reservations = app(ReservationService::class);
    $frontDesk = app(FrontDeskService::class);
    $hotel = app(HotelOperations::class);
    $folio = app(Folio::class);

    [$id] = $reservations->create([
        'type_id' => 'type-deluxe',
        'arrival' => $today,
        'departure' => $departure,
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Carlo',
        'last_name' => 'Santos',
        'source' => 'Walk-in',
    ], 'clerk-1', $today);

    $res = $hotel->findReservation($id);
    $frontDesk->checkIn($res, 'room-101', ['id_type' => '', 'id_number' => '', 'nationality' => '', 'address' => ''], $today);

    [$nights, $value] = $frontDesk->nightAudit($today, $today);
    expect($nights)->toBe(1);
    expect($value)->toBe(3360.0);

    // Rerunning night audit on the same date does not double-charge.
    [$nightsAgain] = $frontDesk->nightAudit($today, $today);
    expect($nightsAgain)->toBe(0);

    $res = $hotel->findReservation($id);
    expect(fn () => $frontDesk->postCharge($res, true, 1500.00, 'VIP courtesy', 'Other', [], 'clerk-1'))
        ->toThrow(RuleViolation::class, 'six-digit PIN');

    $frontDesk->postCharge($res, true, 1500.00, 'VIP courtesy', 'Other', ['username' => 'manager', 'pin' => '246810'], 'clerk-1');
    expect($folio->balance($id))->toBe(1860.0);

    // Paying only the current balance leaves the second night unposted at checkout, which checkout posts.
    $frontDesk->payment($res, 1860.00, 'Cash', '', '1000');
    $pending = $frontDesk->checkOut($res, $departure);
    expect($pending['posted'])->toBe(1);
    expect($pending['balance'])->toBe(3360.0);

    $frontDesk->payment($res, 3360.00, 'Card', 'AUTH-99', '1010');
    $done = $frontDesk->checkOut($res, $departure);
    expect($done)->toHaveKey('link');
    expect(DB::table('hotel_rooms')->where('room_id', 'room-101')->value('housekeeping_status'))->toBe('Dirty');
    expect(DB::table('hotel_hk_tasks')->where('room_id', 'room-101')->where('kind', 'Checkout clean')->count())->toBe(1);
    expect(DB::table('hotel_hk_tasks')->where('room_id', 'room-101')->count())->toBe(2);
});

it('refunds an overpayment once, even when the refund is sent twice', function (): void {
    core1StayTables();
    $today = date('Y-m-d');
    DB::table('users')->insert([
        ['user_id' => 'clerk-1', 'username' => 'clerk', 'is_active' => 1, 'manager_pin_hash' => null],
        ['user_id' => 'mgr-1', 'username' => 'manager', 'is_active' => 1, 'manager_pin_hash' => password_hash('246810', PASSWORD_DEFAULT)],
    ]);
    DB::table('roles')->insert(['role_id' => 'role-sup', 'name' => 'Supervisor']);
    DB::table('permissions')->insert(['permission_id' => 'perm-sup', 'name' => 'frontdesk.supervise']);
    DB::table('role_permissions')->insert(['role_id' => 'role-sup', 'permission_id' => 'perm-sup', 'scope' => 'all']);
    DB::table('user_roles')->insert(['user_id' => 'mgr-1', 'role_id' => 'role-sup']);

    $frontDesk = app(FrontDeskService::class);
    $hotel = app(HotelOperations::class);
    [$id] = app(ReservationService::class)->create([
        'type_id' => 'type-deluxe',
        'arrival' => $today,
        'departure' => date('Y-m-d', strtotime('+1 day')),
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Dina',
        'last_name' => 'Lopez',
        'source' => 'Walk-in',
    ], 'clerk-1', $today);
    $frontDesk->checkIn($hotel->findReservation($id), 'room-101', ['id_type' => '', 'id_number' => '', 'nationality' => '', 'address' => ''], $today);

    // The guest pays 1,000 more than the stay owes: the folio shows a credit of 1,000.
    $res = $hotel->findReservation($id);
    $frontDesk->payment($res, 1000.00, 'Cash', '', '1000');
    $manager = ['username' => 'manager', 'pin' => '246810'];

    // Both clicks carry the stay as the page loaded it; the second finds nothing left to refund.
    expect($frontDesk->refundBalance($res, '1000', $manager, 'clerk-1'))->toBe(1000.0);
    expect(fn () => $frontDesk->refundBalance($res, '1000', $manager, 'clerk-1'))
        ->toThrow(RuleViolation::class, 'There is nothing to refund.');
    expect(DB::table('hotel_folio_items')->where('reservation_id', $id)->where('kind', 'Refund')->count())->toBe(1);
    expect(app(Folio::class)->balance($id))->toBe(0.0);
});

it('records a deposit, charge, discount, or payment once when the same form is sent twice', function (): void {
    core1StayTables();
    $today = date('Y-m-d');
    $reservations = app(ReservationService::class);
    $frontDesk = app(FrontDeskService::class);
    $hotel = app(HotelOperations::class);
    $folio = app(Folio::class);

    [$id] = $reservations->create([
        'type_id' => 'type-deluxe',
        'arrival' => date('Y-m-d', strtotime('+1 day')),
        'departure' => date('Y-m-d', strtotime('+3 days')),
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Ella',
        'last_name' => 'Garcia',
        'source' => 'Phone',
    ], 'user-1', $today);
    $res = $hotel->findReservation($id);
    $lines = fn (string $kind): int => DB::table('hotel_folio_items')->where('reservation_id', $id)->where('kind', $kind)->count();
    $entries = fn (): int => DB::table('fin_journal')->count();

    // Deposit: a double click sends the same key twice, and only one deposit and one journal entry are kept.
    $key = '11111111-1111-4111-8111-111111111111';
    $before = $entries();
    $reservations->deposit($res, 1000.00, 'Bank transfer', 'BPI-1', '1010', $key);
    $reservations->deposit($res, 1000.00, 'Bank transfer', 'BPI-1', '1010', $key);
    expect($lines('Deposit'))->toBe(1);
    expect($entries())->toBe($before + 1);
    expect($reservations->deposits($id))->toBe(1000.0);

    // A new key is a new deposit.
    $reservations->deposit($res, 500.00, 'Bank transfer', 'BPI-2', '1010', '22222222-2222-4222-8222-222222222222');
    expect($lines('Deposit'))->toBe(2);

    // Front desk: check in, then a charge, a discount, and a payment, each sent twice.
    DB::table('hotel_reservations')->where('reservation_id', $id)->update(['arrival' => $today]);
    $frontDesk->checkIn($hotel->findReservation($id), 'room-101', ['id_type' => '', 'id_number' => '', 'nationality' => '', 'address' => ''], $today);
    $res = $hotel->findReservation($id);
    $balanceBefore = $folio->balance($id);

    $chargeKey = '33333333-3333-4333-8333-333333333333';
    $frontDesk->postCharge($res, false, 2500.00, 'Minibar', 'Other', [], 'user-1', $chargeKey);
    $frontDesk->postCharge($res, false, 2500.00, 'Minibar', 'Other', [], 'user-1', $chargeKey);
    expect($folio->balance($id))->toBe($balanceBefore + 2500.0);

    $discountKey = '44444444-4444-4444-8444-444444444444';
    $frontDesk->postCharge($res, true, 10.00, 'Late breakfast', 'Other', [], 'user-1', $discountKey);
    $frontDesk->postCharge($res, true, 10.00, 'Late breakfast', 'Other', [], 'user-1', $discountKey);
    expect($lines('Discount'))->toBe(1);

    $payKey = '55555555-5555-4555-8555-555555555555';
    $frontDesk->payment($res, 200.00, 'Cash', '', '1000', $payKey);
    $frontDesk->payment($res, 200.00, 'Cash', '', '1000', $payKey);
    expect($lines('Payment'))->toBe(1);
    expect($folio->balance($id))->toBe($balanceBefore + 2500.0 - 10.0 - 200.0);

    // Without a key (an older page or another caller), each call is still its own line.
    $frontDesk->payment($res, 50.00, 'Cash', '', '1000');
    $frontDesk->payment($res, 50.00, 'Cash', '', '1000');
    expect($lines('Payment'))->toBe(3);
});

it('moves a stay balance to the city ledger once, even when sent twice, with balanced journal entries', function (): void {
    core1StayTables();
    $today = date('Y-m-d');
    DB::table('fin_customers')->insert(['customer_id' => 'cust-1', 'name' => 'Acme Travel', 'terms_days' => 15, 'is_active' => 1]);
    $frontDesk = app(FrontDeskService::class);
    $hotel = app(HotelOperations::class);
    [$id] = app(ReservationService::class)->create([
        'type_id' => 'type-deluxe',
        'arrival' => $today,
        'departure' => date('Y-m-d', strtotime('+1 day')),
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Fe',
        'last_name' => 'Ramos',
        'source' => 'Corporate',
    ], 'user-1', $today);
    $frontDesk->checkIn($hotel->findReservation($id), 'room-101', ['id_type' => '', 'id_number' => '', 'nationality' => '', 'address' => ''], $today);
    $frontDesk->nightAudit($today, $today);
    $res = $hotel->findReservation($id);

    [$moved, , $invoiceNo] = $frontDesk->moveToCityLedger($res, 'cust-1', 'user-1');
    expect($moved)->toBe(3360.0);
    expect(fn () => $frontDesk->moveToCityLedger($res, 'cust-1', 'user-1'))->toThrow(RuleViolation::class, 'balance to move');

    $invoice = DB::table('fin_invoices')->where('source_id', $id)->get();
    expect($invoice)->toHaveCount(1);
    expect($invoice[0]->invoice_no)->toBe($invoiceNo);
    expect((float) $invoice[0]->total)->toBe(3360.0);
    expect($invoice[0]->due_date)->toBe(date('Y-m-d', strtotime('+15 days')));
    expect(app(Folio::class)->balance($id))->toBe(0.0);

    // Every journal entry the stay made is balanced, and the city ledger receivable (1110) holds the moved amount.
    $sums = DB::table('fin_journal_lines')->selectRaw('entry_id, SUM(debit) d, SUM(credit) c')->groupBy('entry_id')->get();
    foreach ($sums as $sum) {
        expect(round((float) $sum->d, 2))->toBe(round((float) $sum->c, 2));
    }
    $receivable = DB::table('fin_journal_lines')->where('account_code', '1110')->selectRaw('SUM(debit) - SUM(credit) AS bal')->value('bal');
    expect((float) $receivable)->toBe(3360.0);
});
