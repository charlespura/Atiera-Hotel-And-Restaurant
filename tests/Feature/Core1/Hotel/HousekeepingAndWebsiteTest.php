<?php

use App\Core1\Hotel\HousekeepingService;
use App\Core1\Hotel\WebsiteService;
use App\Exceptions\RuleViolation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function hkAndWebsiteTables(): void
{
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
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('group_key');
        $table->string('name');
        $table->string('system_key')->nullable();
        $table->string('behavior_key')->nullable();
        $table->integer('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
    });
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('department_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
        $table->integer('status')->default(1);
    });
    Schema::create('leave_types', function (Blueprint $table): void {
        $table->string('leave_type_id')->primary();
        $table->string('leave_name');
    });
    Schema::create('leave_requests', function (Blueprint $table): void {
        $table->string('leave_id')->primary();
        $table->string('employee_id');
        $table->string('leave_type_id')->nullable();
        $table->date('start_date');
        $table->date('end_date');
        $table->string('half_day')->nullable();
        $table->string('status');
    });
    Schema::create('employee_schedules', function (Blueprint $table): void {
        $table->string('schedule_id')->primary();
        $table->string('employee_id');
        $table->string('shift_id');
        $table->date('work_date');
    });
    Schema::create('shifts', function (Blueprint $table): void {
        $table->string('shift_id')->primary();
        $table->string('name');
        $table->time('start_time');
        $table->time('end_time');
        $table->boolean('is_overnight')->default(false);
    });
    Schema::create('hotel_rooms', function (Blueprint $table): void {
        $table->string('room_id')->primary();
        $table->string('room_no');
        $table->integer('floor')->default(1);
        $table->string('type_id');
        $table->string('housekeeping_status')->default('Clean');
        $table->string('status_note')->nullable();
        $table->boolean('is_active')->default(true);
    });
    Schema::create('hotel_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('room_id')->nullable();
        $table->string('status');
    });
    Schema::create('hotel_hk_tasks', function (Blueprint $table): void {
        $table->string('task_id')->primary();
        $table->string('room_id');
        $table->date('task_date');
        $table->string('kind');
        $table->string('employee_id')->nullable();
        $table->string('status')->default('Pending');
        $table->string('notes')->nullable();
        $table->dateTime('started_at')->nullable();
        $table->dateTime('done_at')->nullable();
        $table->string('inspected_by')->nullable();
        $table->dateTime('inspected_at')->nullable();
        $table->unique(['room_id', 'task_date', 'kind']);
    });
    Schema::create('maintenance_orders', function (Blueprint $table): void {
        $table->string('wo_id')->primary();
        $table->string('wo_no')->unique();
        $table->string('location');
        $table->string('department_id')->nullable();
        $table->string('employee_id');
        $table->string('type');
        $table->string('priority');
        $table->string('issue');
    });
}

it('preserves legacy housekeeping and website redirects with query parameters', function (): void {
    $this->get('/core1/hotel/housekeeping.php?tab=rooms')
        ->assertStatus(308)
        ->assertRedirect('/core1/hotel/housekeeping?tab=rooms');

    $this->get('/core1/hotel/website.php?slot=hero')
        ->assertStatus(308)
        ->assertRedirect('/core1/hotel/website?slot=hero');
});

it('runs housekeeping task lifecycle, blocks leave assignments, and reports room repairs', function (): void {
    hkAndWebsiteTables();
    $today = date('Y-m-d');

    DB::table('hr_configurable_types')->insert([
        'type_id' => 'hk-deep',
        'group_key' => 'housekeeping_task',
        'name' => 'Deep clean',
        'behavior_key' => 'deep_clean',
        'is_active' => 1,
    ]);
    DB::table('hotel_rooms')->insert([
        'room_id' => 'room-201',
        'room_no' => '201',
        'floor' => 2,
        'type_id' => 'type-1',
        'housekeeping_status' => 'Clean',
        'is_active' => 1,
    ]);
    DB::table('employees')->insert([
        ['employee_id' => 'emp-leave', 'first_name' => 'On', 'last_name' => 'Leave'],
        ['employee_id' => 'emp-ready', 'first_name' => 'Maria', 'last_name' => 'Cruz'],
    ]);
    DB::table('leave_requests')->insert([
        'leave_id' => 'lv-1',
        'employee_id' => 'emp-leave',
        'start_date' => $today,
        'end_date' => $today,
        'status' => 'Approved',
    ]);

    $service = app(HousekeepingService::class);
    $service->plan('room-201', 'Deep clean', $today, 'Check AC');
    expect(DB::table('hotel_rooms')->where('room_id', 'room-201')->value('housekeeping_status'))->toBe('Dirty');

    $taskId = (string) DB::table('hotel_hk_tasks')->where('room_id', 'room-201')->value('task_id');
    $task = $service->task($taskId);

    expect(fn () => $service->assign($task, 'emp-leave'))->toThrow(RuleViolation::class);
    $service->assign($task, 'emp-ready');
    expect($service->start($task, 'emp-ready'))->toBeTrue();

    $task = $service->task($taskId);
    $service->finish($task, 'Done');
    expect(DB::table('hotel_rooms')->where('room_id', 'room-201')->value('housekeeping_status'))->toBe('Clean');

    $task = $service->task($taskId);
    $service->inspect($task, true, '', 'mgr-1');
    expect(DB::table('hotel_rooms')->where('room_id', 'room-201')->value('housekeeping_status'))->toBe('Inspected');

    $woNo = $service->reportProblem('room-201', 'Shower drain clogged', 'High', 'emp-ready');
    expect($woNo)->toStartWith('WO-');
    expect(DB::table('maintenance_orders')->where('wo_no', $woNo)->exists())->toBeTrue();
});

it('saves website details and clears the sample flag', function (): void {
    hkAndWebsiteTables();
    DB::table('erp_settings')->insert(['setting_key' => 'site_info_is_sample', 'value' => '1']);

    $website = app(WebsiteService::class);
    $website->saveDetails([
        'tagline' => 'Stay and dine, at ATIERA',
        'intro' => 'Welcome to ATIERA.',
        'highlights' => "Pool\nSpa\n",
        'events_text' => 'Weddings and conferences.',
        'address' => '123 Ayala Ave, Makati',
        'phone' => '+63 2 8888 0000',
        'email' => 'hello@atiera.ph',
        'max_party' => '16',
    ]);

    expect($website->info()['sample'])->toBeFalse();
    expect($website->info()['highlights'])->toBe(['Pool', 'Spa']);
    expect($website->info()['max_party'])->toBe(16);
});
