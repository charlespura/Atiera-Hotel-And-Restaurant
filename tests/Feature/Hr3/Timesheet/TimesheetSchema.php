<?php

namespace Tests\Feature\Hr3\Timesheet;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The slice of the Atiera schema the HR3 timesheet pages read and write, for the SQLite feature tests. */
final class TimesheetSchema
{
    public static function create(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table): void {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('departments', function (Blueprint $table): void {
            $table->string('department_id')->primary();
            $table->string('name');
        });
        Schema::create('positions', function (Blueprint $table): void {
            $table->string('position_id')->primary();
            $table->string('title');
            $table->string('department_id')->nullable();
        });
        Schema::create('employees', function (Blueprint $table): void {
            $table->string('employee_id')->primary();
            $table->string('employee_code')->nullable();
            $table->string('user_id')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('department_id')->nullable();
            $table->string('position_id')->nullable();
            $table->integer('status')->default(1);
            $table->date('hire_date')->nullable();
            $table->date('end_date')->nullable();
        });
        Schema::create('payroll_periods', function (Blueprint $table): void {
            $table->increments('payroll_period_id');
            $table->string('name')->nullable();
            $table->string('run_type');
            $table->string('status');
            $table->date('start_date');
            $table->date('end_date');
        });
        Schema::create('timesheet_cutoffs', function (Blueprint $table): void {
            $table->string('cutoff_id')->primary();
            $table->string('status');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('closed_by')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->string('override_reason')->nullable();
            $table->text('checklist')->nullable();
            $table->string('reopened_by')->nullable();
            $table->dateTime('reopened_at')->nullable();
            $table->string('reopen_reason')->nullable();
        });
        Schema::create('timesheet', function (Blueprint $table): void {
            $table->string('timesheet_id')->primary();
            $table->string('user_id');
            $table->string('employee_id')->nullable();
            $table->string('schedule_id')->nullable();
            $table->unsignedInteger('leave_request_id')->nullable();
            $table->date('period_start');
            $table->date('period_end')->nullable();
            $table->decimal('total_hours', 6, 2)->default(0);
            $table->decimal('regular_hours', 6, 2)->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->decimal('undertime_hours', 6, 2)->default(0);
            $table->decimal('break_hours', 6, 2)->default(0);
            $table->integer('late_minutes')->default(0);
            $table->boolean('rest_day_work')->default(false);
            $table->unsignedTinyInteger('calc_version')->default(0);
            $table->string('status')->default('Pending');
            $table->text('remarks')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('shifts', function (Blueprint $table): void {
            $table->string('shift_id')->primary();
            $table->string('shift_code');
            $table->string('name')->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('break_minutes')->default(0);
            $table->boolean('is_overnight')->default(false);
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('shift_id')->nullable();
            $table->string('status')->default('scheduled');
            $table->boolean('rest_day_work')->default(false);
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('attendance', function (Blueprint $table): void {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id')->nullable();
            $table->string('user_id');
            $table->string('employee_id')->nullable();
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->dateTime('break_in')->nullable();
            $table->dateTime('break_out')->nullable();
            $table->decimal('hours_worked', 5, 2)->nullable();
            $table->decimal('clock_in_match', 5, 2)->nullable();
            $table->decimal('clock_out_match', 5, 2)->nullable();
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('leave_types', function (Blueprint $table): void {
            $table->increments('leave_type_id');
            $table->string('leave_name');
            $table->boolean('is_paid')->default(true);
        });
        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->increments('leave_request_id');
            $table->string('employee_id');
            $table->unsignedInteger('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half_day')->nullable();
            $table->text('counted_dates')->nullable();
            $table->string('status');
            $table->dateTime('updated_at')->nullable();
        });
        Schema::create('absences', function (Blueprint $table): void {
            $table->string('absence_id')->primary();
            $table->string('employee_id');
            $table->date('absence_date');
            $table->string('absence_type');
            $table->decimal('days', 4, 2)->default(1);
            $table->string('status');
            $table->dateTime('reviewed_at')->nullable();
            $table->string('payroll_period_id')->nullable();
            $table->string('leave_request_id')->nullable();
            $table->string('schedule_id')->nullable();
            $table->text('reason')->nullable();
        });
        Schema::create('ob_requests', function (Blueprint $table): void {
            $table->string('request_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->boolean('whole_day')->default(false);
            $table->string('status')->default('Pending');
        });
        Schema::create('attendance_exceptions', function (Blueprint $table): void {
            $table->string('exception_id')->primary();
            $table->string('employee_id')->nullable();
            $table->date('work_date')->nullable();
            $table->string('severity')->nullable();
            $table->string('type');
            $table->string('owner')->nullable();
            $table->text('summary')->nullable();
            $table->text('employee_note')->nullable();
            $table->string('resolved_by')->nullable();
            $table->string('schedule_id')->nullable();
            $table->string('status');
            $table->string('resolution')->nullable();
            $table->text('resolution_note')->nullable();
            $table->dateTime('resolved_at')->nullable();
        });
        Schema::create('holiday_types', function (Blueprint $table): void {
            $table->increments('holiday_type_id');
            $table->string('type_name');
            $table->string('pay_rule')->default('none');
        });
        Schema::create('holidays', function (Blueprint $table): void {
            $table->increments('holiday_id');
            $table->unsignedInteger('holiday_type_id');
            $table->string('holiday_name');
            $table->date('holiday_date');
            $table->string('status')->default('Active');
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->bigIncrements('notification_id');
            $table->string('recipient_role');
            $table->string('recipient_id', 36)->nullable();
            $table->string('department_id', 36)->nullable();
            $table->string('source_table', 50);
            $table->string('source_id', 100);
            $table->string('title', 255);
            $table->text('message');
            $table->boolean('is_read')->default(false);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });
    }

    /**
     * A user with an employee record in $departmentId and a role of their own holding $permissions
     * (permission_id => scope).
     *
     * @param  array<string, string>  $permissions
     */
    public static function user(string $userId, string $employeeId, string $first, string $last, string $departmentId, string $role, array $permissions): void
    {
        DB::table('users')->insert(['user_id' => $userId, 'username' => $userId]);
        DB::table('employees')->insert([
            'employee_id' => $employeeId,
            'user_id' => $userId,
            'first_name' => $first,
            'last_name' => $last,
            'department_id' => $departmentId,
            'position_id' => 'pos-1',
            'hire_date' => '2020-01-01',
        ]);
        DB::table('roles')->insert(['role_id' => $role, 'name' => $role]);
        DB::table('user_roles')->insert(['role_id' => $role, 'user_id' => $userId]);
        foreach ($permissions as $permissionId => $scope) {
            DB::table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $permissionId, 'scope' => $scope]);
        }
    }
}
