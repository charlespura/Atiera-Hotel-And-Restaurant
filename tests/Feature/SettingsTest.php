<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('settings preserve payroll, ERP, and system values with defaults', function () {
    Schema::create('payroll_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->string('value')->nullable();
    });
    Schema::create('erp_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->string('value')->nullable();
    });
    Schema::create('system_settings', function (Blueprint $table): void {
        $table->string('setting_key')->primary();
        $table->string('setting_value')->nullable();
    });
    DB::table('payroll_settings')->insert(['setting_key' => 'shift_hours', 'value' => '8']);
    DB::table('erp_settings')->insert(['setting_key' => 'hotel_name', 'value' => 'Atiera']);
    DB::table('system_settings')->insert(['setting_key' => 'session_idle_minutes', 'setting_value' => '15']);

    $settings = new App\Support\Settings();

    expect($settings->get('shift_hours'))->toBe('8')
        ->and($settings->get('hotel_name'))->toBe('Atiera')
        ->and($settings->get('session_idle_minutes'))->toBe('15')
        ->and($settings->get('missing', 12))->toBe(12);
});
