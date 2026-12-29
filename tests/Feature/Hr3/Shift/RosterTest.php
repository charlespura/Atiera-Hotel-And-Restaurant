<?php

namespace Tests\Feature\Hr3\Shift;

use App\Hr3\Shift\DiscordLinkService;
use App\Hr3\Shift\RosterService;
use App\Hr3\Shift\ScheduleExportService;
use App\Hr3\Staffing\PlannerService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Exports\ExportSchema;
use Tests\TestCase;

final class RosterTest extends TestCase
{
    private string $base = '/hr3/shift/assign-shift';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('name');
        });
        Schema::create('positions', function (Blueprint $table) {
            $table->string('position_id')->primary();
            $table->string('department_id')->nullable();
            $table->string('title');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('employee_code')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('department_id')->nullable();
            $table->string('position_id')->nullable();
            $table->integer('status')->default(1);
            $table->date('hire_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->string('shift_id')->primary();
            $table->string('shift_code');
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('break_minutes')->default(0);
            $table->boolean('is_overnight')->default(false);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->string('shift_id')->nullable();
            $table->date('work_date');
            $table->string('status')->default('scheduled');
            $table->boolean('rest_day_work')->default(false);
            $table->string('assigned_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'work_date']);
        });
        Schema::create('request_types', function (Blueprint $table) {
            $table->string('type_id')->primary();
            $table->string('type_name')->unique();
            $table->string('behavior_key')->nullable();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('request_statuses', function (Blueprint $table) {
            $table->string('status_id')->primary();
            $table->string('status_name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('employee_shift_requests', function (Blueprint $table) {
            $table->string('request_id')->primary();
            $table->string('employee_id');
            $table->string('shift_id')->nullable();
            $table->string('swap_employee_id')->nullable();
            $table->string('peer_status')->nullable();
            $table->dateTime('peer_at')->nullable();
            $table->date('request_date');
            $table->date('other_date')->nullable();
            $table->string('request_type_id');
            $table->string('status_id');
            $table->text('notes')->nullable();
            $table->string('filed_by')->nullable();
            $table->string('approver_id')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->string('review_note')->nullable();
            $table->timestamps();
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id');
            $table->dateTime('clock_in')->nullable();
        });
        Schema::create('absences', function (Blueprint $table) {
            $table->string('employee_id');
            $table->date('absence_date');
            $table->string('payroll_period_id')->nullable();
        });
        Schema::create('leave_types', function (Blueprint $table) {
            $table->string('leave_type_id')->primary();
            $table->string('leave_name');
        });
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->string('leave_request_id')->primary();
            $table->string('employee_id');
            $table->string('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half_day')->nullable();
            $table->text('counted_dates')->nullable();
            $table->string('status');
        });
        Schema::create('holiday_types', function (Blueprint $table) {
            $table->string('holiday_type_id')->primary();
            $table->string('type_name');
            $table->string('color_code');
            $table->boolean('is_paid');
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->string('holiday_id')->primary();
            $table->string('holiday_type_id');
            $table->string('holiday_name');
            $table->date('holiday_date');
            $table->text('description')->nullable();
            $table->string('status');
        });
        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->string('period_id')->primary();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('run_type');
            $table->string('status');
        });
        Schema::create('timesheet_cutoffs', function (Blueprint $table) {
            $table->string('cutoff_id')->primary();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status');
        });
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->string('value');
        });
        Schema::create('erp_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->string('value');
        });
        Schema::create('schedule_publications', function (Blueprint $table) {
            $table->string('publication_id')->primary();
            $table->string('department_id');
            $table->date('week_start');
            $table->string('published_by')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->integer('people_notified')->default(0);
            $table->unique(['department_id', 'week_start']);
        });
        Schema::create('hotel_rooms', function (Blueprint $table) {
            $table->string('room_id')->primary();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('hotel_reservations', function (Blueprint $table) {
            $table->string('reservation_id')->primary();
            $table->date('arrival');
            $table->date('departure');
            $table->string('status');
        });
        Schema::create('rest_events', function (Blueprint $table) {
            $table->string('event_id')->primary();
            $table->date('event_date');
            $table->string('status');
            $table->integer('pax')->default(0);
        });
        Schema::create('employee_discord', function (Blueprint $table) {
            $table->string('employee_discord_id')->primary();
            $table->string('employee_id')->unique();
            $table->string('discord_id')->unique();
            $table->string('username')->nullable();
            $table->timestamps();
        });
        Schema::create('calendar_feed_tokens', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('token', 48)->unique();
            $table->timestamps();
            $table->dateTime('last_used_at')->nullable();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->increments('notification_id');
            $table->string('recipient_role');
            $table->string('recipient_id');
            $table->string('department_id')->nullable();
            $table->string('source_table');
            $table->string('source_id');
            $table->string('title');
            $table->text('message');
            $table->boolean('is_enabled')->default(true);
            $table->boolean('needs_action')->default(false);
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });
        Schema::create('email_log', function (Blueprint $table) {
            $table->increments('email_id');
            $table->integer('notification_id');
            $table->string('status')->nullable();
            $table->text('error_message')->nullable();
        });
        Schema::create('discord_notification_log', function (Blueprint $table) {
            $table->increments('log_id');
            $table->integer('notification_id');
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });

        DB::table('permissions')->insert([
            ['permission_id' => 'schedule-manage', 'name' => 'schedule.manage'],
            ['permission_id' => 'schedule-request', 'name' => 'schedule.request'],
            ['permission_id' => 'schedule-view', 'name' => 'schedule.view'],
        ]);
        DB::table('request_statuses')->insert([
            ['status_id' => 'status-pending', 'status_name' => 'pending'],
            ['status_id' => 'status-approved', 'status_name' => 'approved'],
            ['status_id' => 'status-rejected', 'status_name' => 'rejected'],
            ['status_id' => 'status-cancelled', 'status_name' => 'cancelled'],
        ]);
        DB::table('request_types')->insert([
            ['type_id' => 'type-day-off', 'type_name' => 'day_off', 'behavior_key' => 'day_off', 'is_active' => 1],
            ['type_id' => 'type-swap', 'type_name' => 'swap', 'behavior_key' => 'swap', 'is_active' => 1],
            ['type_id' => 'type-extra', 'type_name' => 'extra_shift', 'behavior_key' => 'extra_shift', 'is_active' => 1],
            ['type_id' => 'type-half-day', 'type_name' => 'half day', 'behavior_key' => 'half_day', 'is_active' => 0],
        ]);
        DB::table('departments')->insert(['department_id' => 'department-1', 'name' => 'Front Office']);
        DB::table('positions')->insert(['position_id' => 'position-1', 'title' => 'Reception', 'department_id' => 'department-1']);
        DB::table('employees')->insert([
            'employee_id' => 'employee-1', 'user_id' => 'staff-user', 'employee_code' => 'EMP-01',
            'first_name' => 'Taylor', 'last_name' => 'Staff', 'department_id' => 'department-1', 'position_id' => 'position-1',
        ]);
        DB::table('shifts')->insert([
            ['shift_id' => 'shift-day', 'shift_code' => 'DAY', 'name' => 'Day shift', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'break_minutes' => 60, 'is_active' => 1],
            ['shift_id' => 'shift-early', 'shift_code' => 'EARLY', 'name' => 'Early shift', 'start_time' => '00:00:00', 'end_time' => '09:00:00', 'break_minutes' => 0, 'is_active' => 1],
        ]);
        DB::table('payroll_settings')->insert(['setting_key' => 'min_rest_hours', 'value' => '8']);
    }

    private function user(string $id, string $scope, string $permission = 'schedule.manage'): User
    {
        DB::table('users')->insert(['user_id' => $id, 'username' => $id]);
        DB::table('roles')->insert(['role_id' => $id, 'name' => $id]);
        DB::table('user_roles')->insert(['role_id' => $id, 'user_id' => $id]);
        DB::table('role_permissions')->insert([
            'role_id' => $id,
            'permission_id' => match ($permission) {
                'schedule.view' => 'schedule-view',
                'schedule.request' => 'schedule-request',
                default => 'schedule-manage',
            },
            'scope' => $scope,
        ]);

        return User::findOrFail($id);
    }

    private function monday(): string
    {
        return CarbonImmutable::today()->startOfWeek()->toDateString();
    }

    public function test_manager_can_view_and_save_a_weekly_roster_with_audit_and_notification(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        $date = CarbonImmutable::parse($monday)->addDays(2)->toDateString();

        $this->actingAs($manager)->get($this->base.'?department=department-1&role=position-1&week_start='.$monday)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/assign-shift')
            ->where('isManager', true)
            ->where('week.employees.0.employee_id', 'employee-1'));

        $this->actingAs($manager)->post($this->base, [
            'action' => 'save', 'department' => 'department-1', 'role' => 'position-1', 'week_start' => $monday,
            'cell' => ['employee-1' => [$date => 'shift-day']],
        ])->assertRedirect()->assertSessionHas('success', '1 schedule cell(s) saved. The employees are told about their new schedule.');

        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1', 'work_date' => $date, 'shift_id' => 'shift-day', 'status' => 'scheduled', 'assigned_by' => 'manager',
        ]);
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'staff-user', 'source_table' => 'employee_schedules', 'source_id' => 'week:employee-1:'.$monday,
        ]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'shift.schedule.save']);
    }

    public function test_whole_day_leave_and_short_rest_prevent_invalid_assignments(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        $date = CarbonImmutable::parse($monday)->addDays(3)->toDateString();
        DB::table('leave_types')->insert(['leave_type_id' => 'leave-annual', 'leave_name' => 'Annual leave']);
        DB::table('leave_requests')->insert([
            'leave_request_id' => 'leave-1', 'employee_id' => 'employee-1', 'leave_type_id' => 'leave-annual',
            'start_date' => $date, 'end_date' => $date, 'status' => 'Approved',
        ]);

        $this->actingAs($manager)->post($this->base, [
            'action' => 'save', 'department' => 'department-1', 'role' => 'position-1', 'week_start' => $monday,
            'cell' => ['employee-1' => [$date => 'shift-day']],
        ])->assertSessionHas('info', 'Nothing changed.');
        $this->assertDatabaseCount('employee_schedules', 0);

        DB::table('leave_requests')->delete();
        $previous = CarbonImmutable::parse($date)->subDay()->toDateString();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'schedule-previous', 'employee_id' => 'employee-1', 'shift_id' => 'shift-day',
            'work_date' => $previous, 'status' => 'scheduled', 'rest_day_work' => 0, 'assigned_by' => 'manager',
        ]);
        $this->actingAs($manager)->post($this->base, [
            'action' => 'save', 'department' => 'department-1', 'role' => 'position-1', 'week_start' => $monday,
            'cell' => ['employee-1' => [$date => 'shift-early']],
        ])->assertSessionHas('danger');
        $this->assertDatabaseMissing('employee_schedules', ['employee_id' => 'employee-1', 'work_date' => $date]);
    }

    public function test_employee_only_sees_their_own_published_month(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.view');
        $this->actingAs($employee)->get($this->base)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/assign-shift')
            ->where('isManager', false)
            ->has('mine'));
    }

    public function test_saving_a_note_does_not_change_the_existing_shift(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        $date = CarbonImmutable::parse($monday)->addDays(2)->toDateString();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'schedule-existing', 'employee_id' => 'employee-1', 'shift_id' => 'shift-day',
            'work_date' => $date, 'status' => 'scheduled', 'rest_day_work' => 0, 'assigned_by' => 'manager',
        ]);

        $this->actingAs($manager)->post($this->base, [
            'action' => 'save', 'department' => 'department-1', 'role' => 'position-1', 'week_start' => $monday,
            'cell' => ['employee-1' => [$date => 'shift-day']],
            'note' => ['employee-1' => [$date => 'Training']],
        ])->assertSessionHas('success', '0 schedule cell(s) and 1 note(s) saved. The employees are told about their new schedule.');

        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1', 'work_date' => $date, 'shift_id' => 'shift-day',
            'status' => 'scheduled', 'notes' => 'Training',
        ]);
    }

    public function test_saving_can_clear_an_assignment_without_removing_its_note(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'schedule-existing', 'employee_id' => 'employee-1', 'work_date' => $monday,
            'shift_id' => 'shift-day', 'status' => 'scheduled', 'notes' => 'Training', 'rest_day_work' => 0,
            'assigned_by' => 'manager',
        ]);

        $this->actingAs($manager)->post($this->base, [
            'action' => 'save', 'department' => 'department-1', 'role' => 'position-1', 'week_start' => $monday,
            'cell' => ['employee-1' => [$monday => '']],
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1', 'work_date' => $monday, 'shift_id' => null,
            'status' => 'unassigned', 'notes' => 'Training',
        ]);
    }

    public function test_department_manager_cannot_save_a_forged_foreign_department_roster(): void
    {
        $manager = $this->user('department-manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'manager-employee', 'user_id' => 'department-manager', 'first_name' => 'Department',
            'last_name' => 'Manager', 'department_id' => 'department-1', 'position_id' => 'position-1',
        ]);
        DB::table('departments')->insert(['department_id' => 'department-2', 'name' => 'Housekeeping']);
        DB::table('positions')->insert(['position_id' => 'position-2', 'title' => 'Room Attendant', 'department_id' => 'department-2']);
        DB::table('employees')->insert([
            'employee_id' => 'employee-2', 'user_id' => 'other-user', 'first_name' => 'Morgan',
            'last_name' => 'Other', 'department_id' => 'department-2', 'position_id' => 'position-2',
        ]);
        $monday = $this->monday();
        $date = CarbonImmutable::parse($monday)->addDays(2)->toDateString();

        $this->actingAs($manager)->post($this->base, [
            'action' => 'save', 'department' => 'department-2', 'role' => 'position-2', 'week_start' => $monday,
            'cell' => ['employee-2' => [$date => 'shift-day']],
        ])->assertSessionHas('info', 'Nothing changed.');

        $this->assertDatabaseMissing('employee_schedules', ['employee_id' => 'employee-2', 'work_date' => $date]);
    }

    public function test_legacy_php_url_redirects_to_the_laravel_roster(): void
    {
        $manager = $this->user('manager', 'all');
        $this->actingAs($manager)->get($this->base.'.php?week_start='.$this->monday())
            ->assertStatus(308)->assertRedirect($this->base.'?week_start='.$this->monday());
    }

    public function test_shift_report_shows_a_week_for_the_selected_position(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        $tuesday = CarbonImmutable::parse($monday)->addDay()->toDateString();
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'schedule-work',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => $monday,
                'status' => 'scheduled',
                'rest_day_work' => 0,
                'assigned_by' => 'manager',
                'notes' => 'Training',
            ],
            [
                'schedule_id' => 'schedule-rest',
                'employee_id' => 'employee-1',
                'shift_id' => null,
                'work_date' => $tuesday,
                'status' => 'rest_day',
                'rest_day_work' => 0,
                'assigned_by' => 'manager',
                'notes' => null,
            ],
        ]);
        $requestedDay = CarbonImmutable::parse($monday)->addDays(3)->toDateString();

        $this->actingAs($manager)->get('/hr3/shift/pdfreport?department=department-1&role=position-1&week_start='.$requestedDay)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/pdfreport')
            ->where('report.department', 'Front Office')
            ->where('report.position', 'Reception')
            ->where('report.days.0', $monday)
            ->where('report.days.6', CarbonImmutable::parse($monday)->addDays(6)->toDateString())
            ->where('report.rows.0.name', 'Taylor Staff')
            ->where('report.rows.0.cells.0.0', 'DAY (08:00–17:00)')
            ->where('report.rows.0.cells.0.1', 'Training')
            ->where('report.rows.0.cells.1.0', 'Rest day')
            ->where('report.rows.0.cells.2.0', 'Off'));
    }

    public function test_department_manager_cannot_read_another_departments_shift_report(): void
    {
        $manager = $this->user('department-manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'manager-employee',
            'user_id' => 'department-manager',
            'first_name' => 'Department',
            'last_name' => 'Manager',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        DB::table('departments')->insert(['department_id' => 'department-2', 'name' => 'Housekeeping']);
        DB::table('positions')->insert(['position_id' => 'position-2', 'title' => 'Room Attendant', 'department_id' => 'department-2']);
        DB::table('employees')->insert([
            'employee_id' => 'employee-2',
            'user_id' => 'other-user',
            'first_name' => 'Morgan',
            'last_name' => 'Other',
            'department_id' => 'department-2',
            'position_id' => 'position-2',
        ]);

        $this->actingAs($manager)->get('/hr3/shift/pdfreport?department=department-2&role=position-2&week_start='.$this->monday())
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('report.department', 'Front Office')
            ->where('report.rows', []));
    }

    public function test_only_department_or_all_schedule_managers_can_view_or_export_the_report(): void
    {
        $own = $this->user('own-manager', 'own');
        $this->actingAs($own)->get('/hr3/shift/pdfreport')->assertForbidden();
        $this->actingAs($own)->get('/hr3/shift/pdfreport?export=xlsx')->assertForbidden();
        $this->actingAs($own)->post('/hr3/shift/exportpdf', [
            'role' => 'position-1',
            'week_start' => $this->monday(),
        ])->assertForbidden();
    }

    public function test_roster_report_exports_the_selected_week_as_protected_pdf_and_excel(): void
    {
        $manager = $this->user('manager', 'all');
        $week = $this->monday();
        $root = ExportSchema::create();

        try {
            foreach (['pdf', 'xlsx'] as $format) {
                $query = http_build_query([
                    'department' => 'department-1', 'role' => 'position-1', 'week_start' => $week, 'export' => $format,
                ]);
                $this->actingAs($manager)->get('/hr3/shift/pdfreport?'.$query)
                    ->assertOk()->assertSee('Your export is ready');
                $this->assertDatabaseHas('report_exports', [
                    'report_key' => 'shift_report', 'format' => $format, 'protection' => 'password', 'row_count' => 1,
                ]);
                $filters = DB::table('report_exports')->where('format', $format)->value('filters');
                $this->assertSame($week, json_decode((string) $filters, true)['Week']);
            }
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_legacy_shift_report_url_redirects_to_laravel(): void
    {
        $manager = $this->user('manager', 'all');
        $query = '?department=department-1&role=position-1&week_start='.$this->monday();

        $this->actingAs($manager)->get('/hr3/shift/pdfreport.php'.$query)
            ->assertStatus(308)
            ->assertRedirect('/hr3/shift/pdfreport'.$query);
    }

    public function test_publish_page_shows_roster_leave_and_week_status(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        $tuesday = CarbonImmutable::parse($monday)->addDay()->toDateString();
        $wednesday = CarbonImmutable::parse($monday)->addDays(2)->toDateString();
        DB::table('erp_settings')->insert(['setting_key' => 'roster_publish_from', 'value' => $monday]);
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'publish-work',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => $monday,
                'status' => 'scheduled',
                'assigned_by' => 'manager',
            ],
            [
                'schedule_id' => 'publish-rest',
                'employee_id' => 'employee-1',
                'shift_id' => null,
                'work_date' => $tuesday,
                'status' => 'rest_day',
                'assigned_by' => 'manager',
            ],
        ]);
        DB::table('leave_requests')->insert([
            'leave_request_id' => 'publish-leave',
            'employee_id' => 'employee-1',
            'leave_type_id' => 'leave-annual',
            'start_date' => $wednesday,
            'end_date' => $wednesday,
            'status' => 'Approved',
        ]);

        $this->actingAs($manager)->get('/hr3/shift/publish?department=department-1&week='.$monday)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/publish')
            ->where('overview.department', 'Front Office')
            ->where('overview.monday', $monday)
            ->where('overview.needsPublishing', true)
            ->where('overview.week.shifts', 1)
            ->where('overview.week.rest_days', 1)
            ->where('overview.week.people.0.days.'.$monday, 'DAY')
            ->where('overview.week.people.0.days.'.$tuesday, 'Rest')
            ->where('overview.week.people.0.days.'.$wednesday, 'Leave')
            ->has('overview.upcoming', 6));
    }

    public function test_publish_notifies_scheduled_employees_and_rejects_a_duplicate(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        DB::table('erp_settings')->insert(['setting_key' => 'roster_publish_from', 'value' => $monday]);
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'publish-work',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $monday,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);
        $data = ['action' => 'publish', 'department' => 'department-1', 'week' => $monday];
        $url = '/hr3/shift/publish?department=department-1&week='.$monday;

        $this->actingAs($manager)->post('/hr3/shift/publish', $data)
            ->assertRedirect($url)
            ->assertSessionHas('success', 'Roster published. 1 employee(s) were sent their week.');

        $this->assertDatabaseHas('schedule_publications', [
            'department_id' => 'department-1',
            'week_start' => $monday,
            'published_by' => 'manager',
            'people_notified' => 1,
        ]);
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'staff-user',
            'source_table' => 'employee_schedules',
            'source_id' => 'week:employee-1:'.$monday,
        ]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr3.roster.publish']);

        $this->post('/hr3/shift/publish', $data)
            ->assertSessionHas('danger', 'That week is already published. Changes now tell each employee at once.');
        $this->assertDatabaseCount('schedule_publications', 1);
    }

    public function test_publish_overview_includes_staffing_planner_gaps(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        DB::table('erp_settings')->insert([
            ['setting_key' => 'roster_publish_from', 'value' => $monday],
            ['setting_key' => 'staffing_dept_frontoffice', 'value' => 'department-1'],
            ['setting_key' => 'staffing_frontoffice_base', 'value' => '1'],
            ['setting_key' => 'staffing_arrivals_per_agent', 'value' => '20'],
        ]);
        DB::table('hotel_rooms')->insert(['room_id' => 'room-1', 'is_active' => 1]);
        DB::table('hotel_reservations')->insert([
            'reservation_id' => 'arrival-1',
            'arrival' => $monday,
            'departure' => CarbonImmutable::parse($monday)->addDay()->toDateString(),
            'status' => 'Confirmed',
        ]);
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'publish-work',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $monday,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);

        $this->actingAs($manager)->get('/hr3/shift/publish?department=department-1&week='.$monday)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('overview.week.gaps.'.$monday.'.0.0', 'Front Office')
            ->where('overview.week.gaps.'.$monday.'.0.1', 2)
            ->where('overview.week.gaps.'.$monday.'.0.2', 1));
    }

    public function test_publish_refuses_weeks_before_the_publish_start_or_without_shifts(): void
    {
        $manager = $this->user('manager', 'all');
        $monday = $this->monday();
        $nextMonday = CarbonImmutable::parse($monday)->addWeek()->toDateString();
        DB::table('erp_settings')->insert(['setting_key' => 'roster_publish_from', 'value' => $nextMonday]);

        $this->actingAs($manager)->post('/hr3/shift/publish', [
            'action' => 'publish', 'department' => 'department-1', 'week' => $monday,
        ])->assertSessionHas('danger', 'Staff already see that week: rosters are published from the week of '.CarbonImmutable::parse($nextMonday)->format('M j, Y').'.');
        $this->assertDatabaseCount('schedule_publications', 0);

        DB::table('erp_settings')->where('setting_key', 'roster_publish_from')->update(['value' => $monday]);
        $this->post('/hr3/shift/publish', [
            'action' => 'publish', 'department' => 'department-1', 'week' => $monday,
        ])->assertSessionHas('danger', 'Nobody has a shift that week yet. Build the roster first.');
        $this->assertDatabaseCount('schedule_publications', 0);
    }

    public function test_department_manager_cannot_publish_another_departments_roster(): void
    {
        $manager = $this->user('department-manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'manager-employee',
            'user_id' => 'department-manager',
            'first_name' => 'Department',
            'last_name' => 'Manager',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        DB::table('departments')->insert(['department_id' => 'department-2', 'name' => 'Housekeeping']);
        $monday = $this->monday();
        DB::table('erp_settings')->insert(['setting_key' => 'roster_publish_from', 'value' => $monday]);
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'foreign-work',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $monday,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);

        $this->actingAs($manager)->post('/hr3/shift/publish', [
            'action' => 'publish', 'department' => 'department-2', 'week' => $monday,
        ])->assertSessionHas('danger', 'You can publish only your own department\'s roster.');
        $this->assertDatabaseCount('schedule_publications', 0);
    }

    public function test_legacy_publish_url_redirects_to_laravel(): void
    {
        $manager = $this->user('manager', 'all');
        $query = '?department=department-1&week='.$this->monday();

        $this->actingAs($manager)->get('/hr3/shift/publish.php'.$query)
            ->assertStatus(308)
            ->assertRedirect('/hr3/shift/publish'.$query);
    }

    public function test_employee_can_file_and_manager_can_approve_an_extra_shift(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.request');
        $manager = $this->user('manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'manager-employee',
            'user_id' => 'manager',
            'first_name' => 'Schedule',
            'last_name' => 'Manager',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        $date = CarbonImmutable::today()->addDay()->toDateString();

        $this->actingAs($employee)->post('/hr3/shift/req-shift', [
            'action' => 'file',
            'request_type' => 'extra_shift',
            'request_date' => $date,
            'shift_id' => 'shift-day',
        ])->assertRedirect('/hr3/shift/req-shift?tab=mine')
            ->assertSessionHas('success', 'Shift request sent to your manager.');

        $requestId = (string) DB::table('employee_shift_requests')->value('request_id');
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'manager',
            'source_table' => 'employee_shift_requests',
            'source_id' => $requestId,
        ]);

        $this->actingAs($manager)->post('/hr3/shift/req-shift', [
            'action' => 'approve',
            'request_id' => $requestId,
        ])->assertRedirect('/hr3/shift/req-shift?id='.$requestId)
            ->assertSessionHas('success', 'Request approved and applied to the schedule.');

        $this->assertDatabaseHas('employee_shift_requests', [
            'request_id' => $requestId,
            'status_id' => 'status-approved',
            'approver_id' => 'manager-employee',
        ]);
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1',
            'work_date' => $date,
            'shift_id' => 'shift-day',
            'status' => 'scheduled',
        ]);
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'staff-user',
            'source_table' => 'employee_shift_requests',
            'source_id' => $requestId,
        ]);
    }

    public function test_shift_requests_come_page_by_page_and_a_search_stays_inside_the_managers_department(): void
    {
        $manager = $this->user('manager', 'department');
        DB::table('departments')->insert(['department_id' => 'department-2', 'name' => 'Kitchen']);
        DB::table('employees')->insert([
            ['employee_id' => 'manager-employee', 'user_id' => 'manager', 'first_name' => 'Schedule', 'last_name' => 'Manager', 'department_id' => 'department-1', 'position_id' => 'position-1'],
            ['employee_id' => 'cook', 'user_id' => null, 'first_name' => 'Casey', 'last_name' => 'Cook', 'department_id' => 'department-2', 'position_id' => 'position-1'],
        ]);
        $file = fn (string $id, string $employee, string $status, int $minute): bool => DB::table('employee_shift_requests')->insert([
            'request_id' => $id, 'employee_id' => $employee, 'request_date' => '2026-12-01', 'request_type_id' => 'type-extra', 'status_id' => 'status-'.$status,
            'notes' => $id, 'created_at' => CarbonImmutable::parse('2026-11-01 08:00')->addMinutes($minute),
        ]);
        foreach (range(1, 52) as $n) {
            $file('taylor-'.$n, 'employee-1', $n === 1 ? 'pending' : 'approved', $n);
        }
        $file('own', 'manager-employee', 'pending', 60);
        $file('kitchen', 'cook', 'pending', 61);
        $open = function (string $query) use ($manager): array {
            $props = [];
            $this->actingAs($manager)->get('/hr3/shift/req-shift?'.$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

            return $props;
        };

        $all = $open('tab=all');
        $this->assertSame([53, 2, 50], [$all['list']['total'], $all['list']['pages'], count($all['list']['rows'])]);
        $this->assertSame(['pending' => 2, 'approved' => 51, 'rejected' => 0], $all['counts']);
        $this->assertSame(['taylor-3', 'taylor-2', 'taylor-1'], array_column($open('tab=all&page=2')['list']['rows'], 'request_id'));
        // Their own pending request is not theirs to approve.
        $this->assertSame(['taylor-1'], array_column($open('tab=approve')['list']['rows'], 'request_id'));
        $this->assertSame(1, $all['tabs']['approve']['count']);
        $this->assertSame(['own'], array_column($open('tab=mine')['list']['rows'], 'request_id'));
        // A search never finds a request of another department.
        $this->assertSame(['taylor-52'], array_column($open('tab=all&q=taylor-52')['list']['rows'], 'request_id'));
        $this->assertSame(0, $open('tab=all&q=Casey')['list']['total']);
    }

    public function test_swap_requires_peer_acceptance_then_applies_both_schedules(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.request');
        $coworker = $this->user('coworker-user', 'own', 'schedule.request');
        $manager = $this->user('manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'manager-employee',
            'user_id' => 'manager',
            'first_name' => 'Schedule',
            'last_name' => 'Manager',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        DB::table('employees')->insert([
            'employee_id' => 'employee-2',
            'user_id' => 'coworker-user',
            'first_name' => 'Morgan',
            'last_name' => 'Coworker',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        $date = CarbonImmutable::today()->addDay()->toDateString();
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'swap-work',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => $date,
                'status' => 'scheduled',
                'assigned_by' => 'manager',
            ],
            [
                'schedule_id' => 'swap-rest',
                'employee_id' => 'employee-2',
                'shift_id' => null,
                'work_date' => $date,
                'status' => 'rest_day',
                'assigned_by' => 'manager',
            ],
        ]);

        $this->actingAs($employee)->post('/hr3/shift/req-shift', [
            'action' => 'file',
            'request_type' => 'swap',
            'request_date' => $date,
            'swap_employee_id' => 'employee-2',
        ])->assertSessionHas('success', 'Swap request sent. Morgan Coworker accepts it first, then your manager approves it.');
        $requestId = (string) DB::table('employee_shift_requests')->value('request_id');

        $this->actingAs($coworker)->post('/hr3/shift/req-shift', [
            'action' => 'peer_accept',
            'request_id' => $requestId,
        ])->assertSessionHas('success', 'Swap accepted. It now waits for the manager.');

        $this->actingAs($manager)->post('/hr3/shift/req-shift', [
            'action' => 'approve',
            'request_id' => $requestId,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('employee_shift_requests', [
            'request_id' => $requestId,
            'peer_status' => 'Accepted',
            'status_id' => 'status-approved',
        ]);
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1',
            'work_date' => $date,
            'status' => 'rest_day',
            'shift_id' => null,
        ]);
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-2',
            'work_date' => $date,
            'status' => 'scheduled',
            'shift_id' => 'shift-day',
        ]);
    }

    public function test_legacy_shift_request_url_redirects_to_laravel(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.request');
        $this->actingAs($employee)->get('/hr3/shift/req-shift.php?tab=mine')
            ->assertStatus(308)
            ->assertRedirect('/hr3/shift/req-shift?tab=mine');
    }

    public function test_employee_can_open_their_shift_request_page(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.request');

        $this->actingAs($employee)->get('/hr3/shift/req-shift')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/req-shift')
            ->where('isApprover', false)
            ->where('employeeId', 'employee-1')
            ->where('tab', 'mine')
            ->has('requestTypes', 3)
            ->has('list.rows', 0));
    }

    public function test_auto_balance_loads_employees_when_the_team_is_unambiguous_or_selected(): void
    {
        $manager = $this->user('manager', 'all');
        $url = '/hr3/shift/shift-auto-balance';
        $this->actingAs($manager)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('departmentId', 'department-1')
            ->where('positionId', 'position-1')
            ->where('people.0.employee_id', 'employee-1'));

        DB::table('positions')->insert(['position_id' => 'position-2', 'title' => 'Second position', 'department_id' => 'department-1']);
        DB::table('employees')->insert([
            'employee_id' => 'employee-2', 'user_id' => 'other-user', 'first_name' => 'Morgan', 'last_name' => 'Coworker',
            'department_id' => 'department-1', 'position_id' => 'position-2',
        ]);
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('positionId', '')->has('people', 0));
        $this->get($url.'?department_id=department-1&position_id=position-2')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('people', 1)->where('people.0.employee_id', 'employee-2'));
    }

    public function test_auto_balance_rotates_shifts_and_staggers_rest_days(): void
    {
        $manager = $this->user('manager', 'all');
        DB::table('employees')->insert([
            'employee_id' => 'employee-2',
            'user_id' => 'other-user',
            'first_name' => 'Morgan',
            'last_name' => 'Coworker',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        DB::table('shifts')->insert([
            ['shift_id' => 'auto-day', 'shift_code' => 'DAY', 'name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'break_minutes' => 60, 'is_overnight' => 0, 'is_active' => 1],
            ['shift_id' => 'auto-night', 'shift_code' => 'NIGHT', 'name' => 'Night', 'start_time' => '17:00:00', 'end_time' => '02:00:00', 'break_minutes' => 0, 'is_overnight' => 1, 'is_active' => 1],
        ]);
        $start = CarbonImmutable::today();
        $secondWeekTuesday = $start->startOfWeek()->addWeek()->addDay()->toDateString();
        $firstWeekSunday = $start->startOfWeek()->addDays(6)->toDateString();
        $weekCount = intdiv(
            (int) $start->startOfWeek()->diffInDays($start->addDays(13)->startOfWeek()),
            7,
        ) + 1;

        $this->actingAs($manager)->get('/hr3/shift/shift-auto-balance?department_id=department-1&position_id=position-1')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/shift-auto-balance')
            ->where('departmentId', 'department-1')
            ->where('people.0.restDay', 'Monday')
            ->where('people.1.restDay', 'Tuesday')
            ->has('shifts', 2));

        $settings = [
            'department_id' => 'department-1',
            'position_id' => 'position-1',
            'start_date' => $start->toDateString(),
            'duration_days' => 14,
            'shift_ids' => ['auto-day', 'auto-night'],
        ];
        $preview = $this->actingAs($manager)->get('/hr3/shift/shift-auto-balance?'.http_build_query($settings + ['preview' => '1']))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('plan.cells', 28)->where('plan.changes', 28));
        $this->assertDatabaseCount('employee_schedules', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseMissing('user_audit_logs', ['action' => 'shift.autobalance']);
        $fingerprint = $preview->viewData('page')['props']['plan']['fingerprint'];

        $this->actingAs($manager)->post('/hr3/shift/shift-auto-balance', $settings + ['reviewed' => $fingerprint])
            ->assertRedirect('/hr3/shift/shift-auto-balance?department_id=department-1&position_id=position-1')
            ->assertSessionHas('success');

        $firstWeekShift = DB::table('employee_schedules')
            ->where('employee_id', 'employee-2')
            ->whereBetween('work_date', [$start->toDateString(), $firstWeekSunday])
            ->where('status', 'scheduled')
            ->orderBy('work_date')
            ->value('shift_id');
        $secondWeekShift = DB::table('employee_schedules')
            ->where('employee_id', 'employee-2')
            ->where('work_date', $secondWeekTuesday)
            ->value('shift_id');
        $this->assertNotSame($firstWeekShift, $secondWeekShift);
        $this->assertContains($secondWeekShift, ['auto-day', 'auto-night']);
        $this->assertDatabaseCount('employee_schedules', 28);
        $this->assertContains(
            DB::table('employee_schedules')->where('status', 'rest_day')->count(),
            [4, 5],
        );
        $this->assertSame(
            2 * $weekCount,
            DB::table('notifications')->where('source_table', 'employee_schedules')->count(),
        );
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'shift.autobalance']);
    }

    public function test_auto_balance_does_not_apply_a_stale_preview(): void
    {
        $manager = $this->user('manager', 'all');
        $start = CarbonImmutable::today()->addWeek()->startOfWeek()->toDateString();
        DB::table('shifts')->insert([
            'shift_id' => 'auto-day', 'shift_code' => 'DAY', 'name' => 'Day', 'start_time' => '08:00:00',
            'end_time' => '17:00:00', 'break_minutes' => 60, 'is_overnight' => 0, 'is_active' => 1,
        ]);
        $settings = [
            'department_id' => 'department-1', 'position_id' => 'position-1', 'start_date' => $start,
            'duration_days' => 7, 'shift_ids' => ['auto-day'], 'replace_existing' => '1',
        ];
        $preview = $this->actingAs($manager)->get('/hr3/shift/shift-auto-balance?'.http_build_query($settings + ['preview' => '1']))
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('plan.cells.0.value', 'rest'));
        DB::table('leave_types')->insert(['leave_type_id' => 'annual', 'leave_name' => 'Annual leave']);
        DB::table('leave_requests')->insert([
            'leave_request_id' => 'approved-leave', 'employee_id' => 'employee-1', 'leave_type_id' => 'annual',
            'start_date' => $start, 'end_date' => $start, 'status' => 'Approved',
        ]);

        $this->post('/hr3/shift/shift-auto-balance', $settings + ['reviewed' => $preview->viewData('page')['props']['plan']['fingerprint']])
            ->assertSessionHas('danger', 'The roster or scheduling rules changed since the preview. Generate a new preview before applying.');
        $this->assertDatabaseCount('employee_schedules', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->get('/hr3/shift/shift-auto-balance?'.http_build_query($settings + ['preview' => '1']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('plan.cells.0.status', 'skipped')->where('plan.cells.0.reasons.0', 'Approved leave.'));
    }

    public function test_auto_balance_keeps_existing_schedules_without_replace(): void
    {
        $manager = $this->user('manager', 'all');
        DB::table('shifts')->insert([
            ['shift_id' => 'auto-day', 'shift_code' => 'DAY', 'name' => 'Day', 'start_time' => '08:00:00', 'end_time' => '17:00:00', 'break_minutes' => 60, 'is_overnight' => 0, 'is_active' => 1],
            ['shift_id' => 'auto-night', 'shift_code' => 'NIGHT', 'name' => 'Night', 'start_time' => '17:00:00', 'end_time' => '02:00:00', 'break_minutes' => 0, 'is_overnight' => 1, 'is_active' => 1],
        ]);
        $start = CarbonImmutable::today()->toDateString();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'auto-existing',
            'employee_id' => 'employee-1',
            'shift_id' => 'auto-night',
            'work_date' => $start,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);

        $this->actingAs($manager)->post('/hr3/shift/shift-auto-balance', [
            'department_id' => 'department-1',
            'position_id' => 'position-1',
            'start_date' => $start,
            'duration_days' => 1,
            'shift_ids' => ['auto-day'],
        ])->assertSessionHas('success', 'Auto-balance done from '.$start.' for 1 days: 0 shift(s), 0 rest day(s), 1 day(s) already scheduled kept.');

        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1',
            'work_date' => $start,
            'shift_id' => 'auto-night',
            'status' => 'scheduled',
        ]);
    }

    public function test_auto_balance_turns_a_short_rest_violation_into_a_rest_day(): void
    {
        $manager = $this->user('manager', 'all');
        $sunday = CarbonImmutable::today()->startOfWeek()->addDays(6)->toDateString();
        $monday = CarbonImmutable::parse($sunday)->addDay()->toDateString();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'auto-previous-shift',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $sunday,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);

        $result = app(RosterService::class)->autoBalanceSchedule($manager, [
            ['employee_id' => 'employee-1', 'date' => $monday, 'value' => 'shift-early'],
        ], true);

        $this->assertSame(1, $result['rest']);
        $this->assertSame(0, $result['shift']);
        $this->assertSame(0, $result['skipped']);
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1',
            'work_date' => $monday,
            'shift_id' => null,
            'status' => 'rest_day',
        ]);
    }

    public function test_legacy_auto_balance_url_redirects_to_laravel(): void
    {
        $manager = $this->user('manager', 'all');
        $query = '?department_id=department-1&position_id=position-1';

        $this->actingAs($manager)->get('/hr3/shift/shift-auto-balance.php'.$query)
            ->assertStatus(308)
            ->assertRedirect('/hr3/shift/shift-auto-balance'.$query);
    }

    public function test_shift_status_page_locks_builtin_names_and_prevents_deletion(): void
    {
        $manager = $this->user('manager', 'all');

        $this->actingAs($manager)->get('/hr3/shift/status-type')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/status-type')
            ->has('statuses', 4)
            ->where('editing', null));

        $this->actingAs($manager)->get('/hr3/shift/status-type?edit=status-pending')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('editingSystem', true)
            ->where('editing.status_name', 'pending'));

        $this->actingAs($manager)->post('/hr3/shift/status-type', [
            'action' => 'save',
            'status_id' => 'status-pending',
            'status_name' => 'renamed',
            'description' => 'Waiting for manager review',
            'is_active' => 0,
        ])->assertRedirect('/hr3/shift/status-type')
            ->assertSessionHas('success', 'Status updated.');

        $this->assertDatabaseHas('request_statuses', [
            'status_id' => 'status-pending',
            'status_name' => 'pending',
            'description' => 'Waiting for manager review',
            'is_active' => 0,
        ]);

        $this->actingAs($manager)->post('/hr3/shift/status-type', [
            'action' => 'delete',
            'status_id' => 'status-pending',
        ])->assertSessionHas('danger', 'Pending, approved, rejected and cancelled are used by the shift request process and can\'t be deleted.');

        $this->assertDatabaseHas('request_statuses', ['status_id' => 'status-pending']);
    }

    public function test_custom_shift_statuses_are_unique_and_used_statuses_are_retained(): void
    {
        $manager = $this->user('manager', 'all');

        $this->actingAs($manager)->post('/hr3/shift/status-type', [
            'action' => 'save',
            'status_name' => 'Review',
            'description' => 'Waiting for additional review',
            'is_active' => 1,
        ])->assertRedirect('/hr3/shift/status-type')
            ->assertSessionHas('success', 'Status Review added.');

        $statusId = (string) DB::table('request_statuses')->where('status_name', 'Review')->value('status_id');
        DB::table('employee_shift_requests')->insert([
            'request_id' => 'used-review',
            'employee_id' => 'employee-1',
            'request_date' => CarbonImmutable::today()->toDateString(),
            'request_type_id' => 'type-day-off',
            'status_id' => $statusId,
        ]);

        $this->actingAs($manager)->post('/hr3/shift/status-type', [
            'action' => 'delete',
            'status_id' => $statusId,
        ])->assertSessionHas('danger', 'This status is used by shift requests, so it is kept for the record. Make it inactive instead.');

        $this->actingAs($manager)->post('/hr3/shift/status-type', [
            'action' => 'save',
            'status_id' => $statusId,
            'status_name' => 'Review',
            'description' => 'Retained for history',
            'is_active' => 0,
        ])->assertSessionHas('success', 'Status updated.');

        $this->assertDatabaseHas('request_statuses', [
            'status_id' => $statusId,
            'status_name' => 'Review',
            'description' => 'Retained for history',
            'is_active' => 0,
        ]);

        $this->actingAs($manager)->post('/hr3/shift/status-type', [
            'action' => 'save',
            'status_name' => 'PENDING',
        ])->assertSessionHas('danger', 'A status with the same name already exists.');
    }

    public function test_legacy_shift_status_url_redirects_to_laravel(): void
    {
        $manager = $this->user('manager', 'all');
        $query = '?edit=status-pending';

        $this->actingAs($manager)->get('/hr3/shift/status-type.php'.$query)
            ->assertStatus(308)
            ->assertRedirect('/hr3/shift/status-type'.$query);
    }

    public function test_department_schedule_includes_rest_days_and_applies_filters(): void
    {
        $manager = $this->user('manager', 'all');
        $today = CarbonImmutable::today()->toDateString();
        $tomorrow = CarbonImmutable::tomorrow()->toDateString();
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'view-rest-day',
                'employee_id' => 'employee-1',
                'shift_id' => null,
                'work_date' => $today,
                'status' => 'rest_day',
                'assigned_by' => 'manager',
                'notes' => null,
            ],
            [
                'schedule_id' => 'view-work-day',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => $tomorrow,
                'status' => 'scheduled',
                'assigned_by' => 'manager',
                'notes' => 'Training',
            ],
        ]);

        $this->actingAs($manager)->get('/hr3/shift/view-shift?status=rest_day')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/view-shift')
            ->where('stats.total', 2)
            ->where('stats.today', 1)
            ->where('stats.week', 2)
            ->where('stats.rest', 1)
            ->where('pagination.total', 1)
            ->where('rows.0.date', $today)
            ->where('rows.0.status', 'rest_day')
            ->where('rows.0.shiftCode', null));
    }

    public function test_department_manager_sees_only_their_department_schedule(): void
    {
        $manager = $this->user('department-manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'department-manager-employee',
            'user_id' => 'department-manager',
            'first_name' => 'Department',
            'last_name' => 'Manager',
            'department_id' => 'department-1',
            'position_id' => 'position-1',
        ]);
        DB::table('departments')->insert(['department_id' => 'department-2', 'name' => 'Housekeeping']);
        DB::table('positions')->insert(['position_id' => 'position-2', 'title' => 'Room Attendant', 'department_id' => 'department-2']);
        DB::table('employees')->insert([
            'employee_id' => 'employee-2',
            'first_name' => 'Morgan',
            'last_name' => 'Other',
            'department_id' => 'department-2',
            'position_id' => 'position-2',
        ]);
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'own-department-schedule',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => CarbonImmutable::today()->toDateString(),
                'status' => 'scheduled',
                'assigned_by' => 'manager',
            ],
            [
                'schedule_id' => 'foreign-department-schedule',
                'employee_id' => 'employee-2',
                'shift_id' => 'shift-day',
                'work_date' => CarbonImmutable::today()->toDateString(),
                'status' => 'scheduled',
                'assigned_by' => 'manager',
            ],
        ]);

        $this->actingAs($manager)->get('/hr3/shift/view-shift')
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('scope', 'department')
            ->where('stats.total', 1)
            ->where('pagination.total', 1)
            ->where('rows.0.employee', 'Taylor Staff'));
    }

    public function test_legacy_department_schedule_url_redirects_to_laravel(): void
    {
        $manager = $this->user('manager', 'all');
        $query = '?status=rest_day';

        $this->actingAs($manager)->get('/hr3/shift/view-shift.php'.$query)
            ->assertStatus(308)
            ->assertRedirect('/hr3/shift/view-shift'.$query);
    }

    public function test_private_calendar_feed_has_published_events_and_invalidates_inactive_employee_links(): void
    {
        $monday = $this->monday();
        $shiftDate = CarbonImmutable::parse($monday)->addDay()->toDateString();
        $holidayDate = CarbonImmutable::parse($monday)->addDays(2)->toDateString();
        $draftDate = CarbonImmutable::parse($monday)->addWeek()->addDay()->toDateString();
        $token = str_repeat('a', 48);
        DB::table('erp_settings')->insert(['setting_key' => 'roster_publish_from', 'value' => $monday]);
        DB::table('schedule_publications')->insert([
            'publication_id' => 'calendar-published-week',
            'department_id' => 'department-1',
            'week_start' => $monday,
        ]);
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'calendar-published-shift',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => $shiftDate,
                'status' => 'scheduled',
                'assigned_by' => 'manager',
                'notes' => "Coffee, training\nTeam",
            ],
            [
                'schedule_id' => 'calendar-draft-shift',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-early',
                'work_date' => $draftDate,
                'status' => 'scheduled',
                'assigned_by' => 'manager',
                'notes' => null,
            ],
        ]);
        DB::table('holiday_types')->insert([
            'holiday_type_id' => 'holiday-national',
            'type_name' => 'National',
            'color_code' => '#123456',
            'is_paid' => 1,
        ]);
        DB::table('holidays')->insert([
            'holiday_id' => 'calendar-holiday',
            'holiday_type_id' => 'holiday-national',
            'holiday_name' => 'Founders Day',
            'holiday_date' => $holidayDate,
            'description' => 'Company, celebration',
            'status' => 'Active',
        ]);
        DB::table('calendar_feed_tokens')->insert([
            'employee_id' => 'employee-1',
            'token' => $token,
            'created_at' => now(),
        ]);

        $this->get('/hr3/shift/calendar-feed.php?t='.$token)
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeader('Cache-Control', 'max-age=900, private')
            ->assertSeeText('Shift DAY')
            ->assertSeeText('Notes: Coffee\\, training\\nTeam')
            ->assertSeeText('SUMMARY:Founders Day')
            ->assertDontSeeText('Shift EARLY');

        $this->assertNotNull(DB::table('calendar_feed_tokens')->where('token', $token)->value('last_used_at'));

        $this->get('/hr3/shift/calendar-feed.php?t='.str_repeat('0', 48))->assertNotFound();
        DB::table('employees')->where('employee_id', 'employee-1')->update(['status' => 0]);
        $this->get('/hr3/shift/calendar-feed.php?t='.$token)->assertNotFound();
    }

    public function test_employee_can_download_their_schedule_as_a_calendar_file(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.view');
        $today = CarbonImmutable::today()->toDateString();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'calendar-download-shift',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $today,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);

        $this->actingAs($employee)->get('/hr3/shift/download-calendar.php?month='.now()->format('m').'&year='.now()->format('Y'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="schedule_'.now()->format('Y_m').'.ics"')
            ->assertSeeText('Shift DAY');
    }

    public function test_schedule_report_applies_legacy_filters_to_scoped_rows(): void
    {
        $manager = $this->user('manager', 'all');
        $date = CarbonImmutable::today()->toDateString();
        DB::table('employee_schedules')->insert([
            [
                'schedule_id' => 'report-match',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-day',
                'work_date' => $date,
                'status' => 'scheduled',
                'notes' => 'Morning briefing',
            ],
            [
                'schedule_id' => 'report-other',
                'employee_id' => 'employee-1',
                'shift_id' => 'shift-early',
                'work_date' => CarbonImmutable::parse($date)->addDay()->toDateString(),
                'status' => 'scheduled',
                'notes' => 'Opening duties',
            ],
        ]);

        $rows = app(ScheduleExportService::class)->rows($manager, [
            'date' => $date,
            'employee' => 'Taylor',
            'shift' => 'Day shift',
            'status' => 'sched',
            'notes' => 'brief',
        ]);

        $this->assertSame([[
            'date' => $date,
            'employee' => 'Taylor Staff',
            'shift' => 'DAY - Day shift',
            'time' => '08:00 - 17:00',
            'status' => 'scheduled',
            'notes' => 'Morning briefing',
        ]], $rows);
    }

    public function test_schedule_view_report_hides_unpublished_weeks_until_published(): void
    {
        $employee = $this->user('staff-user', 'own', 'schedule.view');
        $monday = $this->monday();
        $date = CarbonImmutable::parse($monday)->addDays(2)->toDateString();
        DB::table('erp_settings')->insert(['setting_key' => 'roster_publish_from', 'value' => $monday]);
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'report-unpublished',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $date,
            'status' => 'scheduled',
            'notes' => 'Confidential draft',
        ]);
        $filters = ['date' => '', 'employee' => '', 'shift' => '', 'status' => '', 'notes' => ''];
        $service = app(ScheduleExportService::class);

        $this->assertSame([], $service->rows($employee, $filters));
        DB::table('schedule_publications')->insert([
            'publication_id' => 'report-published',
            'department_id' => 'department-1',
            'week_start' => $monday,
        ]);
        $this->assertCount(1, $service->rows($employee, $filters));
    }

    public function test_discord_callback_links_account_and_keeps_link_when_welcome_dm_fails(): void
    {
        Config::set([
            'services.discord.client_id' => 'client-id',
            'services.discord.client_secret' => 'client-secret',
            'services.discord.redirect_uri' => 'https://example.test/hr3/shift/discord-callback.php',
            'services.discord.bot_token' => 'bot-token',
        ]);
        Http::fake([
            'https://discord.com/api/oauth2/token' => Http::response(['access_token' => 'access-token']),
            'https://discord.com/api/users/@me' => Http::response([
                'id' => '987654321',
                'username' => 'charles',
                'discriminator' => '1234',
            ]),
            'https://discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'channel-1']),
            'https://discord.com/api/v10/channels/channel-1/messages' => Http::response([], 500),
        ]);

        $result = app(DiscordLinkService::class)->complete('employee-1', 'one-time-state', 'one-time-state', 'oauth-code');

        $this->assertSame(['ok' => true, 'message' => 'Discord connected as charles#1234.'], $result);
        $this->assertDatabaseHas('employee_discord', [
            'employee_id' => 'employee-1',
            'discord_id' => '987654321',
            'username' => 'charles#1234',
        ]);
        Http::assertSentCount(4);
    }

    public function test_discord_callback_rejects_replayed_or_mismatched_state_before_network_requests(): void
    {
        Http::fake();

        $result = app(DiscordLinkService::class)->complete('employee-1', 'expected-state', 'wrong-state', 'oauth-code');

        $this->assertFalse($result['ok']);
        $this->assertSame('This Discord link has expired. Open Connect with Discord again.', $result['message']);
        Http::assertNothingSent();
        $this->assertDatabaseCount('employee_discord', 0);
    }

    public function test_staffing_planner_calculates_occupancy_arrivals_banquets_and_staff_gaps(): void
    {
        $this->user('manager', 'all');
        $today = CarbonImmutable::today();
        $date = $today->toDateString();
        DB::table('hotel_rooms')->insert(['room_id' => 'planner-room', 'is_active' => 1]);
        DB::table('hotel_reservations')->insert([
            ['reservation_id' => 'planner-stay', 'arrival' => $today->subDay()->toDateString(), 'departure' => $today->addDay()->toDateString(), 'status' => 'Checked in'],
            ['reservation_id' => 'planner-arrival', 'arrival' => $date, 'departure' => $today->addDay()->toDateString(), 'status' => 'Confirmed'],
            ['reservation_id' => 'planner-departure', 'arrival' => $today->subDay()->toDateString(), 'departure' => $date, 'status' => 'Checked out'],
        ]);
        DB::table('rest_events')->insert([
            ['event_id' => 'planner-banquet', 'event_date' => $date, 'status' => 'Confirmed', 'pax' => 31],
            ['event_id' => 'planner-cancelled', 'event_date' => $date, 'status' => 'Cancelled', 'pax' => 99],
        ]);
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'planner-existing',
            'employee_id' => 'employee-1',
            'shift_id' => 'shift-day',
            'work_date' => $date,
            'status' => 'scheduled',
            'assigned_by' => 'manager',
        ]);
        foreach ([
            'staffing_rooms_per_attendant' => '1',
            'staffing_frontoffice_base' => '1',
            'staffing_arrivals_per_agent' => '1',
            'staffing_fnb_base' => '2',
            'staffing_guests_per_server' => '10',
            'staffing_dept_housekeeping' => 'department-1',
            'staffing_dept_frontoffice' => 'department-1',
            'staffing_dept_fnb' => 'department-1',
        ] as $key => $value) {
            DB::table('erp_settings')->insert(['setting_key' => $key, 'value' => $value]);
        }

        $day = app(PlannerService::class)->dashboard($date)['days'][0];

        $this->assertSame(2, $day['inHouse']);
        $this->assertSame(2, $day['toClean']);
        $this->assertSame(1, $day['arrivals']);
        $this->assertSame(1, $day['departures']);
        $this->assertSame(1, $day['banquets']);
        $this->assertSame(31, $day['banquetGuests']);
        $this->assertSame(['scheduled' => 1, 'need' => 2, 'gap' => 1], array_intersect_key(
            $day['areas']['housekeeping'],
            array_flip(['scheduled', 'need', 'gap']),
        ));
        $this->assertSame(2, $day['areas']['frontoffice']['need']);
        $this->assertSame(6, $day['areas']['fnb']['need']);
    }

    public function test_staffing_planner_assigns_free_employee_through_roster_rules_and_notifies(): void
    {
        $manager = $this->user('manager', 'all');
        $date = CarbonImmutable::today()->toDateString();
        DB::table('erp_settings')->insert(['setting_key' => 'staffing_dept_fnb', 'value' => 'department-1']);
        $planner = app(PlannerService::class);

        $this->assertSame('employee-1', $planner->freeEmployees('department-1', $date)[0]['id']);
        $flashes = $planner->assign($manager, $date, 'fnb', 'shift-day', ['employee-1']);

        $this->assertSame('success', $flashes[0]['type']);
        $this->assertDatabaseHas('employee_schedules', [
            'employee_id' => 'employee-1',
            'work_date' => $date,
            'shift_id' => 'shift-day',
            'status' => 'scheduled',
            'notes' => 'Staffing planner: Food & Beverage (4 per day + 1 per 15 banquet guests)',
        ]);
        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'staff-user',
            'source_table' => 'employee_schedules',
            'source_id' => 'week:employee-1:'.$this->monday(),
        ]);
    }

    public function test_all_department_scheduler_can_open_staffing_planner(): void
    {
        $manager = $this->user('manager', 'all');

        $this->actingAs($manager)->get('/hr3/staffing/planner')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/staffing/planner')
                ->where('all', true)
                ->has('days', 7)
                ->has('areas.housekeeping')
                ->has('settings.staffing_rooms_per_attendant'));
    }
}
