<?php

namespace Tests\Feature\Hr3\TimeAttendance;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ExceptionsTest extends TestCase
{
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
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('employee_code')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('department_id')->nullable();
        });
        Schema::create('attendance_exceptions', function (Blueprint $table) {
            $table->string('exception_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('type');
            $table->string('severity');
            $table->string('owner');
            $table->text('summary');
            $table->string('status');
            $table->string('resolution')->nullable();
            $table->text('resolution_note')->nullable();
            $table->text('employee_note')->nullable();
            $table->string('resolved_by')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->string('schedule_id')->nullable();
        });
        Schema::create('attendance', function (Blueprint $table) {
            $table->string('attendance_id')->primary();
            $table->string('schedule_id');
        });

        DB::table('permissions')->insert(['permission_id' => 'attendance-view', 'name' => 'attendance.view']);
        DB::table('departments')->insert(['department_id' => 'dept-1', 'name' => 'Department 1']);
        $this->createUser('user-1', 'emp-1', 'own');
        $this->createUser('user-2', 'emp-2', 'own');
    }

    public function test_exception_inbox_limits_own_scope_to_the_signed_in_employee(): void
    {
        $today = now()->toDateString();
        DB::table('attendance_exceptions')->insert([
            $this->exception('exception-own', 'emp-1', $today),
            $this->exception('exception-other', 'emp-2', $today),
        ]);
        $this->actingAs(User::findOrFail('user-1'))
            ->get('/hr3/time-attendance/exceptions?from='.$today.'&to='.$today)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/time-attendance/exceptions')
                ->has('exceptions', 1)
                ->where('exceptions.0.exception_id', 'exception-own'));
    }

    public function test_an_approver_cannot_resolve_their_own_attendance_exception(): void
    {
        $today = now()->toDateString();
        DB::table('permissions')->insert(['permission_id' => 'attendance-approve', 'name' => 'attendance.correction.approve']);
        DB::table('role_permissions')->insert(['role_id' => 'user-1', 'permission_id' => 'attendance-approve', 'scope' => 'all']);
        DB::table('attendance_exceptions')->insert($this->exception('exception-own', 'emp-1', $today));

        $this->actingAs(User::findOrFail('user-1'))
            ->post('/hr3/time-attendance/exceptions', [
                'action' => 'resolve',
                'exception_id' => 'exception-own',
                'resolution' => 'confirmed',
            ])
            ->assertRedirect()
            ->assertSessionHas('danger', 'Your own attendance goes to your manager.');
    }

    /** @return array<string, string> */
    private function exception(string $id, string $employeeId, string $date): array
    {
        return [
            'exception_id' => $id,
            'employee_id' => $employeeId,
            'work_date' => $date,
            'type' => 'missing_clock_out',
            'severity' => 'action',
            'owner' => 'employee',
            'summary' => 'No clock-out',
            'status' => 'Open',
        ];
    }

    private function createUser(string $userId, string $employeeId, string $scope): void
    {
        DB::table('users')->insert(['user_id' => $userId, 'username' => $userId]);
        DB::table('employees')->insert([
            'employee_id' => $employeeId, 'user_id' => $userId, 'employee_code' => strtoupper($employeeId),
            'first_name' => 'Test', 'last_name' => $employeeId, 'department_id' => 'dept-1',
        ]);
        DB::table('roles')->insert(['role_id' => $userId, 'name' => $userId]);
        DB::table('user_roles')->insert(['role_id' => $userId, 'user_id' => $userId]);
        DB::table('role_permissions')->insert(['role_id' => $userId, 'permission_id' => 'attendance-view', 'scope' => $scope]);
    }
}
