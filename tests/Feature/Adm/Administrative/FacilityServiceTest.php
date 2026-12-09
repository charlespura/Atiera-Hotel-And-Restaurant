<?php

use App\Adm\Administrative\FacilityService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function facilityCalendarTables(): void
{
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('user_id')->nullable();
    });
    Schema::create('facilities', function (Blueprint $table): void {
        $table->string('facility_id')->primary();
        $table->string('name');
        $table->smallInteger('capacity')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('facility_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('facility_id');
        $table->string('employee_id')->nullable();
        $table->string('purpose');
        $table->dateTime('start_at');
        $table->dateTime('end_at');
        $table->string('status');
        $table->unsignedSmallInteger('attendees')->nullable();
        $table->string('requested_by')->nullable();
        $table->string('reviewed_by')->nullable();
        $table->dateTime('reviewed_at')->nullable();
        $table->string('review_note')->nullable();
    });
    DB::table('employees')->insert([
        'employee_id' => 'emp-1', 'first_name' => 'Mia', 'last_name' => 'Santos',
    ]);
    DB::table('facilities')->insert([
        'facility_id' => 'hall-1', 'name' => 'Grand Hall', 'capacity' => 30,
    ]);
}

test('shared hall clash uses approved bookings and half-open time ranges', function () {
    facilityCalendarTables();
    DB::table('facility_reservations')->insert([
        [
            'reservation_id' => 'approved-1', 'facility_id' => 'hall-1', 'employee_id' => 'emp-1',
            'purpose' => 'Banquet BR-001', 'start_at' => '2026-12-10 09:00:00', 'end_at' => '2026-12-10 10:00:00',
            'status' => 'Approved',
        ],
        [
            'reservation_id' => 'pending-1', 'facility_id' => 'hall-1', 'employee_id' => 'emp-1',
            'purpose' => 'Pending training', 'start_at' => '2026-12-10 09:30:00', 'end_at' => '2026-12-10 11:00:00',
            'status' => 'Pending',
        ],
    ]);

    $clash = FacilityService::clash('hall-1', '2026-12-10 09:30:00', '2026-12-10 09:45:00');

    expect($clash['reservation_id'])->toBe('approved-1')
        ->and($clash['purpose'])->toBe('Banquet BR-001')
        ->and($clash['name'])->toBe('Mia Santos')
        ->and(FacilityService::span($clash))->toBe('Thu, Dec 10 · 9:00 AM – 10:00 AM')
        ->and(FacilityService::clash('hall-1', '2026-12-10 10:00:00', '2026-12-10 11:00:00'))->toBeNull()
        ->and(FacilityService::clash('hall-1', '2026-12-10 09:30:00', '2026-12-10 09:45:00', 'approved-1'))->toBeNull();
});

test('ADM facility bookings enforce capacity, state transitions, conflicts and ownership', function () {
    facilityCalendarTables();
    $service = app(FacilityService::class);
    $employee = ['employee_id' => 'emp-1', 'user_id' => 'user-1', 'name' => 'Mia Santos'];
    $manager = ['employee_id' => 'emp-1', 'user_id' => 'manager', 'name' => 'ADM'];
    $booking = [
        'facility_id' => 'hall-1', 'date' => now()->addDays(6)->toDateString(),
        'start_time' => '09:00', 'end_time' => '11:00', 'attendees' => 4, 'purpose' => 'Team meeting',
    ];
    expect(fn () => $service->reserve($employee, false, ['date' => now()->subDay()->toDateString()] + $booking))
        ->toThrow(RuleViolation::class, 'Choose a time in the future.');
    expect(fn () => $service->reserve($employee, false, ['end_time' => '08:00'] + $booking))
        ->toThrow(RuleViolation::class, 'Enter the date and a start time before the end time.');
    expect(fn () => $service->reserve($employee, false, ['attendees' => 31] + $booking))
        ->toThrow(RuleViolation::class, 'Grand Hall holds up to 30 people.');

    $service->reserve($employee, false, $booking);
    $service->reserve($employee, false, ['purpose' => 'Overlapping meeting'] + $booking);
    $first = DB::table('facility_reservations')->where('purpose', $booking['purpose'])->first();
    $second = DB::table('facility_reservations')->where('purpose', 'Overlapping meeting')->first();

    expect($first->status)->toBe('Pending')
        ->and($service->review($first->reservation_id, true, null, $manager['user_id']))->toBe('Approved');
    expect(fn () => $service->review($second->reservation_id, true, null, $manager['user_id']))
        ->toThrow(RuleViolation::class, 'It clashes with Mia Santos');
    expect(fn () => $service->review($second->reservation_id, false, null, $manager['user_id']))
        ->toThrow(RuleViolation::class, 'Add a short note');
    expect($service->review($second->reservation_id, false, 'Try 1 PM.', $manager['user_id']))->toBe('Rejected');
    expect(fn () => $service->reserve($employee, false, $booking))->toThrow(RuleViolation::class, 'Grand Hall is already booked');
    expect(fn () => $service->cancel($first->reservation_id, 'other-employee', false))
        ->toThrow(RuleViolation::class, 'This booking cannot be cancelled.');
    $service->cancel($first->reservation_id, $employee['employee_id'], false);

    expect(DB::table('facility_reservations')->where('reservation_id', $first->reservation_id)->value('status'))->toBe('Cancelled');
    expect($service->reserve($manager, true, ['purpose' => 'Office use'] + $booking))->toBe('Grand Hall booked.')
        ->and(DB::table('facility_reservations')->where('purpose', 'Office use')->value('reviewed_by'))->toBe('manager');
});

test('legacy facility links carry the selected date and edit id to the Laravel page', function () {
    $this->get('/adm/administrative/facilities.php?from=2026-12-09&edit=hall-1')
        ->assertRedirect('/adm/administrative/facilities?from=2026-12-09&edit=hall-1');
    $this->get('/adm/administrative/facilities')->assertRedirect('/index.php');
});

test('the shared facility week includes both ADM bookings and confirmed banquet reservations', function () {
    facilityCalendarTables();
    DB::table('facility_reservations')->insert([
        [
            'reservation_id' => 'adm-pending', 'facility_id' => 'hall-1', 'employee_id' => 'emp-1',
            'purpose' => 'Training request', 'start_at' => '2026-12-10 09:00:00', 'end_at' => '2026-12-10 11:00:00',
            'status' => 'Pending',
        ],
        [
            'reservation_id' => 'banquet-approved', 'facility_id' => 'hall-1', 'employee_id' => 'emp-1',
            'purpose' => 'Banquet BR-002', 'start_at' => '2026-12-11 18:00:00', 'end_at' => '2026-12-11 22:00:00',
            'status' => 'Approved',
        ],
        [
            'reservation_id' => 'cancelled', 'facility_id' => 'hall-1', 'employee_id' => 'emp-1',
            'purpose' => 'Old event', 'start_at' => '2026-12-12 09:00:00', 'end_at' => '2026-12-12 10:00:00',
            'status' => 'Cancelled',
        ],
    ]);

    $week = app(FacilityService::class)->week('2026-12-10');

    expect(array_column($week['2026-12-10'], 'reservation_id'))->toBe(['adm-pending'])
        ->and($week['2026-12-11'][0]['reservation_id'])->toBe('banquet-approved')
        ->and($week['2026-12-11'][0]['facility'])->toBe('Grand Hall')
        ->and(array_key_exists('2026-12-12', $week))->toBeFalse();
});
