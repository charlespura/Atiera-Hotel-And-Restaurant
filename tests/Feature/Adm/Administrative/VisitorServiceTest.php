<?php

use App\Adm\Administrative\VisitorService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('ADM visit registration holds the host scope and check-in notifies that host once', function () {
    Schema::create('employees', function (Blueprint $table): void {
        foreach (['employee_id', 'first_name', 'last_name', 'user_id'] as $field) {
            $table->string($field);
        }
    });
    Schema::create('visitors', function (Blueprint $table): void {
        $table->string('visit_id')->primary();
        foreach (['visitor_name', 'purpose', 'host_employee_id', 'host_name', 'registered_by', 'status'] as $field) {
            $table->string($field);
        }
        foreach (['company', 'phone', 'badge_no', 'id_type'] as $field) {
            $table->string($field)->nullable();
        }
        $table->string('source')->default('Manual');
        $table->dateTime('expected_at');
        $table->dateTime('checked_in_at')->nullable();
        $table->dateTime('checked_out_at')->nullable();
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->id();
        foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message'] as $field) {
            $table->string($field)->nullable();
        }
        $table->boolean('is_enabled');
        $table->boolean('needs_action');
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('group_key');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->integer('sort_order')->default(0);
    });
    DB::table('hr_configurable_types')->insert(['group_key' => 'visitor_id_type', 'name' => 'Passport']);
    DB::table('employees')->insert([
        ['employee_id' => 'host', 'first_name' => 'Mia', 'last_name' => 'Santos', 'user_id' => 'host-user'],
        ['employee_id' => 'other', 'first_name' => 'June', 'last_name' => 'Cruz', 'user_id' => 'other-user'],
    ]);
    $host = ['employee_id' => 'host', 'user_id' => 'host-user'];
    $input = ['visitor_name' => 'Example visitor', 'purpose' => 'Meeting', 'host_employee_id' => 'other',
        'expected_at' => now()->addHour()->format('Y-m-d\TH:i'), 'walk_in' => true];
    $service = app(VisitorService::class);
    expect(fn () => $service->register($host, false, ['expected_at' => now()->subHours(3)->format('Y-m-d\TH:i')] + $input))
        ->toThrow(RuleViolation::class, 'The expected time is in the past.');

    $service->register($host, false, $input);
    $visit = DB::table('visitors')->first();
    expect($visit->status)->toBe('Expected')->and($visit->host_employee_id)->toBe('host');
    expect(fn () => $service->cancel($visit->visit_id, 'other', false))->toThrow(RuleViolation::class);
    expect(fn () => $service->checkOut($visit->visit_id))->toThrow(RuleViolation::class);
    expect(fn () => $service->checkIn($visit->visit_id, 'B07', 'Unknown'))->toThrow(RuleViolation::class);

    $service->checkIn($visit->visit_id, 'B07', 'Passport');
    expect(fn () => $service->checkIn($visit->visit_id, null, null))->toThrow(RuleViolation::class);
    $notice = DB::table('notifications')->sole();
    expect($notice->recipient_id)->toBe('host-user')->and($notice->source_id)->toBe($visit->visit_id);
    expect($service->board(now()->addDays(7)->toDateString())[0]->status)->toBe('Inside');

    $service->checkOut($visit->visit_id);
    expect(DB::table('visitors')->value('status'))->toBe('Left')
        ->and($service->board(now()->addDays(7)->toDateString()))->toBe([]);
});
