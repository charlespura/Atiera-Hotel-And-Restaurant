<?php

namespace Tests\Feature\Hr3\Shift;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class NoShiftTest extends TestCase
{
    private string $base = '/hr3/shift/no-shift';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));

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
            $table->string('title');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('employee_code')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->date('hire_date')->nullable();
            $table->string('department_id')->nullable();
            $table->string('position_id')->nullable();
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('status')->default('scheduled');
        });
        DB::table('permissions')->insert(['permission_id' => 'schedule-manage', 'name' => 'schedule.manage']);
        DB::table('departments')->insert([
            ['department_id' => 'department-1', 'name' => 'Front Office'],
            ['department_id' => 'department-2', 'name' => 'Housekeeping'],
        ]);
        DB::table('positions')->insert([
            ['position_id' => 'position-1', 'title' => 'Reception'],
            ['position_id' => 'position-2', 'title' => 'Room Attendant'],
        ]);
        DB::table('employees')->insert([
            ['employee_id' => 'employee-1', 'user_id' => null, 'employee_code' => 'EMP-01', 'first_name' => 'Alex', 'last_name' => 'Front', 'hire_date' => null, 'department_id' => 'department-1', 'position_id' => 'position-1'],
            ['employee_id' => 'employee-2', 'user_id' => null, 'employee_code' => 'EMP-02', 'first_name' => 'Blair', 'last_name' => 'Front', 'hire_date' => null, 'department_id' => 'department-1', 'position_id' => 'position-1'],
            ['employee_id' => 'employee-3', 'user_id' => null, 'employee_code' => 'EMP-03', 'first_name' => 'Casey', 'last_name' => 'House', 'hire_date' => null, 'department_id' => 'department-2', 'position_id' => 'position-2'],
        ]);
    }

    private function user(string $id, string $scope): User
    {
        DB::table('users')->insert(['user_id' => $id, 'username' => $id]);
        DB::table('roles')->insert(['role_id' => $id, 'name' => $id]);
        DB::table('role_permissions')->insert(['role_id' => $id, 'permission_id' => 'schedule-manage', 'scope' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $id, 'user_id' => $id]);

        return User::findOrFail($id);
    }

    private function range(): array
    {
        $start = CarbonImmutable::today()->startOfWeek()->toDateString();

        return [$start, CarbonImmutable::parse($start)->addDays(2)->toDateString()];
    }

    public function test_report_counts_any_schedule_row_and_groups_missing_days_by_employee_and_date(): void
    {
        [$start, $end] = $this->range();
        DB::table('employee_schedules')->insert([
            'schedule_id' => 'schedule-rest-day', 'employee_id' => 'employee-2', 'work_date' => $start, 'status' => 'rest_day',
        ]);
        $manager = $this->user('all-manager', 'all');

        $this->actingAs($manager)->get($this->base.'?start_date='.$start.'&end_date='.$end)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/shift/no-shift')
            ->where('dates', [
                $start,
                CarbonImmutable::parse($start)->addDay()->toDateString(),
                $end,
            ])
            ->where('people.0.employee_id', 'employee-1')
            ->where('people.1.employee_id', 'employee-2')
            ->where('people.1.missing', [CarbonImmutable::parse($start)->addDay()->toDateString(), $end])
            ->where('people.2.employee_id', 'employee-3')
            ->where('missingDays', 8)
            ->where('departmentCount', 2)
            ->where('byDate.'.$start.'.0.employee_id', 'employee-1'));

        $this->assertDatabaseCount('employee_schedules', 1);
    }

    public function test_department_manager_cannot_broaden_report_to_another_department(): void
    {
        $manager = $this->user('department-manager', 'department');
        DB::table('employees')->insert([
            'employee_id' => 'manager-employee', 'user_id' => 'department-manager', 'employee_code' => 'MGR',
            'first_name' => 'Department', 'last_name' => 'Manager', 'hire_date' => null,
            'department_id' => 'department-1', 'position_id' => 'position-1',
        ]);
        [$start, $end] = $this->range();

        $this->actingAs($manager)->get($this->base.'?department_id=department-2&start_date='.$start.'&end_date='.$end)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('allDepartments', false)
            ->where('department', '')
            ->where('people.0.department_name', 'Front Office')
            ->where('people.1.department_name', 'Front Office')
            ->where('people.2.department_name', 'Front Office'));
    }

    public function test_invalid_ranges_are_reported_without_running_the_report(): void
    {
        $manager = $this->user('all-manager', 'all');
        [$start, $end] = $this->range();
        $tooLong = CarbonImmutable::parse($start)->addDays(62)->toDateString();

        $this->actingAs($manager)->get($this->base.'?start_date='.$start.'&end_date='.$tooLong)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('error', 'Choose at most 62 days.')->where('people', []));
        $this->get($this->base.'?start_date='.$end.'&end_date='.$start)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('error', 'End date cannot be before start date.')->where('people', []));
    }

    public function test_only_department_or_all_schedule_managers_can_open_the_report(): void
    {
        $own = $this->user('own-manager', 'own');
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs($own)->get($this->base)->assertForbidden();
    }

    public function test_legacy_php_url_redirects_and_preserves_filters(): void
    {
        $manager = $this->user('all-manager', 'all');
        [$start, $end] = $this->range();

        $this->actingAs($manager)->get($this->base.'.php?start_date='.$start.'&end_date='.$end)
            ->assertStatus(308)->assertRedirect($this->base.'?end_date='.$end.'&start_date='.$start);
    }
}
