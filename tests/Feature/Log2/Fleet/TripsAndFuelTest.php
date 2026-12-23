<?php

use App\Exceptions\RuleViolation;
use App\Log2\Fleet\FuelService;
use App\Log2\Fleet\TripService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function fleetTables(): void
{
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('department_id')->nullable();
        $table->unsignedTinyInteger('status')->default(1);
    });
    Schema::create('fleet_vehicles', function (Blueprint $table): void {
        $table->string('vehicle_id')->primary();
        $table->string('plate_no');
        $table->string('name');
        $table->unsignedSmallInteger('seats')->default(4);
        $table->string('status')->default('Available');
        $table->unsignedInteger('odometer')->default(0);
        $table->date('or_cr_expiry')->nullable();
        $table->date('insurance_expiry')->nullable();
        $table->string('department_id')->nullable();
    });
    Schema::create('fleet_drivers', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('license_no')->nullable();
        $table->date('license_expiry');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('fleet_trips', function (Blueprint $table): void {
        $table->string('trip_id')->primary();
        $table->string('trip_no');
        $table->string('purpose')->default('Errand');
        $table->string('trip_type')->default('Errand');
        $table->string('employee_id')->nullable();
        $table->string('department_id')->nullable();
        $table->string('reservation_id')->nullable();
        $table->string('vehicle_id')->nullable();
        $table->string('driver_id')->nullable();
        $table->string('pickup')->default('Hotel');
        $table->string('destination')->default('Market');
        $table->dateTime('depart_at');
        $table->dateTime('return_at');
        $table->unsignedSmallInteger('passengers')->default(1);
        $table->decimal('charge_amount', 12, 2)->default(0);
        $table->string('status')->default('Requested');
        $table->string('review_note')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->unsignedInteger('odometer_start')->nullable();
        $table->unsignedInteger('odometer_end')->nullable();
        $table->dateTime('started_at')->nullable();
        $table->dateTime('completed_at')->nullable();
    });
    Schema::create('fleet_fuel_logs', function (Blueprint $table): void {
        $table->string('fuel_id')->primary();
        $table->string('vehicle_id');
        $table->string('trip_id')->nullable();
        $table->date('fuel_date');
        $table->decimal('liters', 10, 2);
        $table->decimal('amount', 12, 2);
        $table->unsignedInteger('odometer')->nullable();
        $table->string('station')->nullable();
        $table->string('receipt_no')->nullable();
        $table->string('paid_from');
        $table->string('department_id')->nullable();
        $table->string('created_by')->nullable();
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('group_key');
        $table->string('name');
        $table->string('behavior_key')->nullable();
        $table->string('system_key')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
        $table->boolean('is_cash')->default(false);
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
    Schema::create('fin_budget_usage', function (Blueprint $table): void {
        $table->string('usage_id')->primary();
        $table->unsignedSmallInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
        $table->string('kind');
        $table->string('source');
        $table->string('source_id');
    });

    DB::table('fin_accounts')->insert([
        ['account_code' => '1020', 'name' => 'Petty cash', 'is_cash' => true, 'is_active' => true],
        ['account_code' => '5600', 'name' => 'Transport and fuel', 'is_cash' => false, 'is_active' => true],
    ]);
    DB::table('hr_configurable_types')->insert(['group_key' => 'fleet_trip_type', 'name' => 'Errand', 'behavior_key' => null]);
    DB::table('employees')->insert([
        ['employee_id' => 'emp-driver', 'user_id' => 'user-driver', 'first_name' => 'Dan', 'last_name' => 'Cruz', 'department_id' => 'LOG2', 'status' => 1],
        ['employee_id' => 'emp-left', 'user_id' => null, 'first_name' => 'Lea', 'last_name' => 'Reyes', 'department_id' => 'LOG2', 'status' => 3],
    ]);
    DB::table('fleet_drivers')->insert([
        ['employee_id' => 'emp-driver', 'license_expiry' => '2030-01-01', 'is_active' => true],
        ['employee_id' => 'emp-left', 'license_expiry' => '2030-01-01', 'is_active' => true],
    ]);
    DB::table('fleet_vehicles')->insert([
        'vehicle_id' => 'van-1', 'plate_no' => 'ABC 1234', 'name' => 'Hotel van', 'seats' => 10, 'odometer' => 1000,
        'or_cr_expiry' => '2030-01-01', 'insurance_expiry' => '2030-01-01', 'department_id' => 'LOG2',
    ]);
}

/** @return array<string, mixed> */
function fleetTrip(string $id, array $values = []): array
{
    DB::table('fleet_trips')->insert($values + [
        'trip_id' => $id, 'trip_no' => 'TRP-'.$id, 'vehicle_id' => 'van-1', 'driver_id' => 'emp-driver', 'department_id' => 'LOG2',
        'depart_at' => '2030-06-01 08:00:00', 'return_at' => '2030-06-01 12:00:00', 'status' => 'Approved',
    ]);

    return (array) DB::table('fleet_trips')->where('trip_id', $id)->first();
}

test('a vehicle under repair, with expired papers or a driver who left cannot be dispatched', function () {
    fleetTables();
    $vehicle = ['plate_no' => 'ABC 1234', 'status' => 'Available', 'or_cr_expiry' => '2030-01-01', 'insurance_expiry' => '2030-01-01'];

    expect(TripService::vehicleProblem($vehicle, '2029-12-31'))->toBeNull()
        ->and(TripService::vehicleProblem(['status' => 'Under maintenance'] + $vehicle, '2029-12-31'))->toBe('ABC 1234 is under maintenance.')
        ->and(TripService::vehicleProblem($vehicle, '2030-01-02'))->toContain('LTO registration expired')
        ->and(TripService::vehicleProblem(['or_cr_expiry' => null] + $vehicle, '2030-01-02'))->toContain('insurance expired')
        ->and(TripService::driverProblem('emp-driver', '2029-12-31'))->toBeNull()
        ->and(TripService::driverProblem('emp-driver', '2030-01-02'))->toBe("Dan Cruz's license expired on Jan 1, 2030.")
        ->and(TripService::driverProblem('emp-left', '2029-12-31'))->toBe('Choose an active registered driver.')
        ->and(TripService::driverProblem('nobody', '2029-12-31'))->toBe('Choose an active registered driver.');
});

test('a vehicle or driver already on an approved trip at that time is a clash, back to back is not', function () {
    fleetTables();
    fleetTrip('t1');
    fleetTrip('t2', ['status' => 'Cancelled', 'depart_at' => '2030-06-01 14:00:00', 'return_at' => '2030-06-01 16:00:00']);
    $trips = app(TripService::class);

    expect($trips->clash('vehicle_id', 'van-1', '2030-06-01 11:00:00', '2030-06-01 13:00:00')['trip_no'] ?? null)->toBe('TRP-t1')
        ->and($trips->clash('driver_id', 'emp-driver', '2030-06-01 07:00:00', '2030-06-01 09:00:00')['trip_no'] ?? null)->toBe('TRP-t1')
        ->and($trips->clash('vehicle_id', 'van-1', '2030-06-01 12:00:00', '2030-06-01 13:00:00'))->toBeNull()
        ->and($trips->clash('vehicle_id', 'van-1', '2030-06-01 14:30:00', '2030-06-01 15:00:00'))->toBeNull()
        ->and($trips->clash('vehicle_id', 'van-1', '2030-06-01 11:00:00', '2030-06-01 13:00:00', 't1'))->toBeNull();
});

test('a trip starts and finishes on forward odometer readings, and its fuel is posted to the books', function () {
    fleetTables();
    $trips = app(TripService::class);
    $trip = fleetTrip('t1');

    expect(fn () => $trips->start($trip, '900'))->toThrow(RuleViolation::class, 'The odometer cannot be lower than the last reading (1,000 km).');

    $trips->start($trip, '1010');
    $trip = (array) DB::table('fleet_trips')->where('trip_id', 't1')->first();
    expect($trip['status'])->toBe('Dispatched')
        ->and(DB::table('fleet_vehicles')->where('vehicle_id', 'van-1')->value('status'))->toBe('On trip');

    expect(fn () => $trips->finish($trip, 1005, ['liters' => 0], 'user-1'))->toThrow(RuleViolation::class, 'The final odometer must be at least 1,010 km.');

    $message = $trips->finish($trip, 1052, ['liters' => 20, 'amount' => 1300, 'station' => 'Petron', 'receipt_no' => 'OR-55', 'paid_from' => '1020'], 'user-1');

    $vehicle = DB::table('fleet_vehicles')->where('vehicle_id', 'van-1')->first();
    $entry = DB::table('fin_journal')->where('source', 'Fuel')->first();
    $lines = DB::table('fin_journal_lines')->where('entry_id', $entry->entry_id)->orderBy('account_code')->get();
    expect($message)->toBe('TRP-t1 completed: 42 km.')
        ->and(DB::table('fleet_trips')->where('trip_id', 't1')->value('status'))->toBe('Completed')
        ->and($vehicle->status)->toBe('Available')
        ->and((int) $vehicle->odometer)->toBe(1052)
        ->and(DB::table('fleet_fuel_logs')->where('trip_id', 't1')->count())->toBe(1)
        ->and($lines->pluck('account_code')->all())->toBe(['1020', '5600'])
        ->and((float) $lines[0]->credit)->toBe(1300.0)
        ->and((float) $lines[1]->debit)->toBe(1300.0)
        ->and((float) DB::table('fin_budget_usage')->where('kind', 'Actual')->where('department_id', 'LOG2')->value('amount'))->toBe(1300.0);
});

test('only a trip that has not started can be cancelled, and a rejection needs a reason', function () {
    fleetTables();
    $trips = app(TripService::class);
    $requested = fleetTrip('t1', ['status' => 'Requested']);
    $dispatched = fleetTrip('t2', ['status' => 'Dispatched', 'depart_at' => '2030-07-01 08:00:00', 'return_at' => '2030-07-01 09:00:00']);

    expect(fn () => $trips->reject($requested + ['requester_user_id' => null], '', 'user-1'))->toThrow(RuleViolation::class, 'Write why the trip is rejected.');
    expect(fn () => $trips->cancel($dispatched, 'Not needed'))->toThrow(RuleViolation::class, 'Only a trip that has not started can be cancelled.');

    $trips->cancel($requested, 'Not needed');

    expect(DB::table('fleet_trips')->where('trip_id', 't1')->value('status'))->toBe('Cancelled')
        ->and(DB::table('fleet_trips')->where('trip_id', 't1')->value('review_note'))->toBe('Not needed')
        ->and(DB::table('fleet_trips')->where('trip_id', 't2')->value('status'))->toBe('Dispatched');
});

test('fuel needs a past date, liters and an amount, and a cash account to pay from', function () {
    fleetTables();
    $fuel = app(FuelService::class);
    $today = date('Y-m-d');

    expect(fn () => $fuel->record('van-1', date('Y-m-d', strtotime('+1 day')), ['liters' => 10, 'amount' => 600], 'user-1'))
        ->toThrow(RuleViolation::class, 'The fuel date cannot be in the future.');
    expect(fn () => $fuel->record('van-1', $today, ['liters' => 0, 'amount' => 600], 'user-1'))
        ->toThrow(RuleViolation::class, 'Enter the liters and the amount paid.');
    expect(fn () => $fuel->record('van-1', $today, ['liters' => 10, 'amount' => 600, 'paid_from' => '5600'], 'user-1'))
        ->toThrow(RuleViolation::class, 'Choose the cash account the fuel was paid from.');
    expect(fn () => $fuel->record('no-such-van', $today, ['liters' => 10, 'amount' => 600], 'user-1'))
        ->toThrow(RuleViolation::class, 'Choose the vehicle.');

    $fuel->record('van-1', $today, ['liters' => 10, 'amount' => 600, 'odometer' => '1200'], 'user-1');

    expect(DB::table('fleet_fuel_logs')->count())->toBe(1)
        ->and(DB::table('fin_journal')->count())->toBe(1)
        ->and((int) DB::table('fleet_vehicles')->where('vehicle_id', 'van-1')->value('odometer'))->toBe(1200)
        ->and(FuelService::qty(12.5))->toBe('12.5')
        ->and(FuelService::qty(3))->toBe('3');
});
