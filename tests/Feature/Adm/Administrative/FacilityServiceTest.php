<?php

use App\Adm\Administrative\FacilityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function facilityCalendarTables(): void
{
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
    });
    Schema::create('facilities', function (Blueprint $table): void {
        $table->string('facility_id')->primary();
        $table->string('name');
    });
    Schema::create('facility_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('facility_id');
        $table->string('employee_id')->nullable();
        $table->string('purpose');
        $table->dateTime('start_at');
        $table->dateTime('end_at');
        $table->string('status');
    });
    DB::table('employees')->insert([
        'employee_id' => 'emp-1', 'first_name' => 'Mia', 'last_name' => 'Santos',
    ]);
    DB::table('facilities')->insert([
        'facility_id' => 'hall-1', 'name' => 'Grand Hall',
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
