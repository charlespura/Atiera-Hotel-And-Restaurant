<?php

namespace Tests\Feature\Hr3\Overtime;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class RequestsTest extends TestCase
{
    private const OVERTIME = '/hr3/overtime/requests';

    private const OFFICIAL_BUSINESS = '/hr3/overtime/official-business';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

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
        Schema::create('employees', function (Blueprint $table): void {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('department_id')->nullable();
        });
        Schema::create('payroll_periods', function (Blueprint $table): void {
            $table->string('run_type');
            $table->string('status');
            $table->date('start_date');
            $table->date('end_date');
        });
        Schema::create('timesheet_cutoffs', function (Blueprint $table): void {
            $table->string('status');
            $table->date('period_start');
            $table->date('period_end');
        });
        Schema::create('overtime_requests', function (Blueprint $table): void {
            $table->string('request_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->decimal('hours', 5, 2);
            $table->text('reason');
            $table->boolean('filed_late')->default(false);
            $table->string('requested_by');
            $table->string('status')->default('Pending');
            $table->string('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
        });
        Schema::create('ob_requests', function (Blueprint $table): void {
            $table->string('request_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->boolean('whole_day')->default(false);
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->decimal('hours', 5, 2);
            $table->string('destination');
            $table->text('purpose');
            $table->boolean('filed_late')->default(false);
            $table->string('requested_by');
            $table->string('status')->default('Pending');
            $table->string('reviewed_by')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
        });
        Schema::create('absences', function (Blueprint $table): void {
            $table->string('absence_id')->primary();
            $table->string('employee_id');
            $table->date('absence_date');
            $table->string('absence_type');
            $table->decimal('days', 4, 2);
            $table->string('status');
            $table->dateTime('reviewed_at')->nullable();
            $table->string('payroll_period_id')->nullable();
            $table->string('leave_request_id')->nullable();
            $table->string('schedule_id')->nullable();
            $table->text('reason')->nullable();
        });
        Schema::create('attendance_exceptions', function (Blueprint $table): void {
            $table->string('exception_id')->primary();
            $table->string('type');
            $table->string('schedule_id')->nullable();
            $table->string('status');
            $table->string('resolution')->nullable();
            $table->text('resolution_note')->nullable();
            $table->dateTime('resolved_at')->nullable();
        });
        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('shift_id')->nullable();
        });
        Schema::create('shifts', function (Blueprint $table): void {
            $table->string('shift_id')->primary();
            $table->string('shift_code');
            $table->time('start_time');
            $table->time('end_time');
        });
        Schema::create('attendance', function (Blueprint $table): void {
            $table->string('attendance_id')->primary();
            $table->string('user_id');
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->decimal('hours_worked', 5, 2)->nullable();
        });

        DB::table('departments')->insert(['department_id' => 'dept-1', 'name' => 'Department 1']);
        DB::table('permissions')->insert([
            ['permission_id' => 'overtime-request', 'name' => 'overtime.request'],
            ['permission_id' => 'ob-request', 'name' => 'ob.request'],
            ['permission_id' => 'ob-approve', 'name' => 'ob.approve'],
        ]);
        $this->createUser('user-1', 'emp-1', 'own');
        $this->createUser('user-2', 'emp-2', 'manager');
        DB::table('role_permissions')->insert([
            ['role_id' => 'manager', 'permission_id' => 'ob-approve', 'scope' => 'department'],
        ]);
    }

    public function test_overtime_filing_marks_late_requests_and_rejects_overlaps_and_locked_dates(): void
    {
        $this->actingAs(User::findOrFail('user-1'));
        $date = now()->subDay()->toDateString();
        $request = [
            'action' => 'request',
            'work_date' => $date,
            'start_time' => '18:00',
            'end_time' => '20:00',
            'reason' => 'Banquet ran late',
        ];

        $this->post(self::OVERTIME, $request)->assertRedirect(self::OVERTIME)->assertSessionHas('success');
        $this->assertDatabaseHas('overtime_requests', [
            'employee_id' => 'emp-1',
            'work_date' => $date,
            'hours' => 2,
            'filed_late' => 1,
            'status' => 'Pending',
        ]);
        $this->get(self::OVERTIME)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/overtime/requests')
            ->where('mine.0.span', '6:00 PM – 8:00 PM'));

        $this->post(self::OVERTIME, $request)->assertRedirect(self::OVERTIME)
            ->assertSessionHas('danger', 'You already have overtime filed for part of this time.');
        $this->assertDatabaseCount('overtime_requests', 1);

        $lockedDate = now()->subDays(3)->toDateString();
        DB::table('payroll_periods')->insert([
            'run_type' => 'Regular',
            'status' => 'Approved',
            'start_date' => $lockedDate,
            'end_date' => $lockedDate,
        ]);
        $this->post(self::OVERTIME, [...$request, 'work_date' => $lockedDate])
            ->assertRedirect(self::OVERTIME)
            ->assertSessionHas('danger', 'Payroll for this date is already approved, so overtime can no longer be filed for it.');
        $this->assertDatabaseCount('overtime_requests', 1);
    }

    public function test_approving_official_business_excuses_the_absence_and_resolves_its_exception(): void
    {
        $date = now()->subDay()->toDateString();
        DB::table('ob_requests')->insert([
            'request_id' => 'ob-1',
            'employee_id' => 'emp-1',
            'work_date' => $date,
            'whole_day' => true,
            'start_at' => $date.' 08:00:00',
            'end_at' => $date.' 17:00:00',
            'hours' => 8,
            'destination' => 'Supplier',
            'purpose' => 'Pick up supplies',
            'requested_by' => 'user-1',
            'status' => 'Pending',
        ]);
        DB::table('absences')->insert([
            'absence_id' => 'absence-1',
            'employee_id' => 'emp-1',
            'absence_date' => $date,
            'absence_type' => 'Unexcused',
            'days' => 1,
            'status' => 'Recorded',
            'schedule_id' => 'schedule-1',
        ]);
        DB::table('attendance_exceptions')->insert([
            'exception_id' => 'exception-1',
            'type' => 'absent',
            'schedule_id' => 'schedule-1',
            'status' => 'Open',
        ]);

        $this->actingAs(User::findOrFail('user-2'))->post(self::OFFICIAL_BUSINESS, [
            'action' => 'approve',
            'request_id' => 'ob-1',
        ])->assertRedirect(self::OFFICIAL_BUSINESS)->assertSessionHas('success');

        $this->assertDatabaseHas('ob_requests', ['request_id' => 'ob-1', 'status' => 'Approved']);
        $this->assertDatabaseHas('absences', [
            'absence_id' => 'absence-1',
            'absence_type' => 'Official Business',
            'status' => 'Excused',
        ]);
        $this->assertDatabaseHas('attendance_exceptions', [
            'exception_id' => 'exception-1',
            'status' => 'Resolved',
            'resolution' => 'excused',
        ]);
    }

    public function test_an_employee_cannot_approve_their_own_official_business(): void
    {
        DB::table('role_permissions')->insert([
            ['role_id' => 'own', 'permission_id' => 'ob-approve', 'scope' => 'all'],
        ]);
        DB::table('ob_requests')->insert([
            'request_id' => 'ob-own',
            'employee_id' => 'emp-1',
            'work_date' => now()->toDateString(),
            'start_at' => now()->toDateString().' 08:00:00',
            'end_at' => now()->toDateString().' 12:00:00',
            'hours' => 4,
            'destination' => 'Supplier',
            'purpose' => 'Pick up supplies',
            'requested_by' => 'user-1',
            'status' => 'Pending',
        ]);

        $this->actingAs(User::findOrFail('user-1'))->post(self::OFFICIAL_BUSINESS, [
            'action' => 'approve',
            'request_id' => 'ob-own',
        ])->assertRedirect(self::OFFICIAL_BUSINESS)
            ->assertSessionHas('danger', 'You cannot approve your own official business.');

        $this->assertDatabaseHas('ob_requests', ['request_id' => 'ob-own', 'status' => 'Pending']);
    }

    public function test_official_business_approval_queue_is_limited_to_the_approvers_department(): void
    {
        DB::table('departments')->insert(['department_id' => 'dept-2', 'name' => 'Department 2']);
        DB::table('employees')->insert([
            'employee_id' => 'emp-3',
            'first_name' => 'Other',
            'last_name' => 'Department',
            'department_id' => 'dept-2',
        ]);
        foreach ([
            ['request_id' => 'ob-in-scope', 'employee_id' => 'emp-1'],
            ['request_id' => 'ob-out-of-scope', 'employee_id' => 'emp-3'],
        ] as $request) {
            DB::table('ob_requests')->insert([
                ...$request,
                'work_date' => now()->toDateString(),
                'start_at' => now()->toDateString().' 08:00:00',
                'end_at' => now()->toDateString().' 12:00:00',
                'hours' => 4,
                'destination' => 'Supplier',
                'purpose' => 'Pick up supplies',
                'requested_by' => 'user-1',
                'status' => 'Pending',
            ]);
        }

        $this->actingAs(User::findOrFail('user-2'))
            ->get(self::OFFICIAL_BUSINESS)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/overtime/official-business')
                ->has('queue', 1)
                ->where('queue.0.request_id', 'ob-in-scope'));
    }

    public function test_cancelling_a_pending_request_tells_the_approvers_who_were_asked(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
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
        });
        DB::table('permissions')->insert(['permission_id' => 'overtime-approve', 'name' => 'overtime.approve']);
        DB::table('role_permissions')->insert(['role_id' => 'manager', 'permission_id' => 'overtime-approve', 'scope' => 'department']);
        $date = now()->addDay()->toDateString();
        $common = ['employee_id' => 'emp-1', 'work_date' => $date, 'start_at' => $date.' 18:00:00', 'end_at' => $date.' 20:00:00', 'hours' => 2, 'requested_by' => 'user-1', 'status' => 'Pending'];
        DB::table('overtime_requests')->insert(['request_id' => 'ot-1', 'reason' => 'Inventory', ...$common]);
        DB::table('overtime_requests')->insert(['request_id' => 'ot-2', 'reason' => 'Never sent for review', ...$common, 'work_date' => now()->addDays(2)->toDateString()]);
        DB::table('ob_requests')->insert(['request_id' => 'ob-1', 'destination' => 'Supplier', 'purpose' => 'Pick up', ...$common]);
        foreach ([['overtime_requests', 'ot-1'], ['ob_requests', 'ob-1']] as [$source, $id]) {
            DB::table('notifications')->insert(['recipient_role' => 'employee', 'recipient_id' => 'user-2', 'department_id' => 'dept-1',
                'source_table' => $source, 'source_id' => $id, 'title' => 'Review', 'message' => 'Review it', 'needs_action' => true]);
        }

        $this->actingAs(User::findOrFail('user-1'));
        $this->post(self::OVERTIME, ['action' => 'cancel', 'request_id' => 'ot-1'])->assertSessionHas('success', 'Overtime request cancelled.');
        $this->post(self::OVERTIME, ['action' => 'cancel', 'request_id' => 'ot-2'])->assertSessionHas('success', 'Overtime request cancelled.');
        $this->post(self::OFFICIAL_BUSINESS, ['action' => 'cancel', 'request_id' => 'ob-1'])->assertSessionHas('success', 'Official business request cancelled.');

        $nice = now()->addDay()->format('M j, Y');
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'user-2', 'source_table' => 'overtime_requests', 'source_id' => 'ot-1',
            'title' => 'Overtime request cancelled', 'message' => "Test emp-1 cancelled their overtime request for $nice.", 'needs_action' => 0]);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'user-2', 'source_table' => 'ob_requests', 'source_id' => 'ob-1',
            'title' => 'Official business cancelled', 'message' => "Test emp-1 cancelled their official business request for $nice."]);
        // nobody was asked to review ot-2, and the employee who cancelled is never told
        $this->assertDatabaseMissing('notifications', ['source_id' => 'ot-2']);
        $this->assertDatabaseMissing('notifications', ['recipient_id' => 'user-1']);
    }

    public function test_legacy_pages_redirect_to_the_laravel_pages(): void
    {
        $this->actingAs(User::findOrFail('user-1'))
            ->get('/hr3/overtime/requests.php?work_date=2027-01-01')
            ->assertStatus(308)
            ->assertRedirect(self::OVERTIME.'?work_date=2027-01-01');

        $this->get('/hr3/overtime/official-business.php')
            ->assertStatus(308)
            ->assertRedirect(self::OFFICIAL_BUSINESS);
    }

    private function createUser(string $userId, string $employeeId, string $role): void
    {
        DB::table('users')->insert(['user_id' => $userId, 'username' => $userId]);
        DB::table('employees')->insert([
            'employee_id' => $employeeId,
            'user_id' => $userId,
            'first_name' => 'Test',
            'last_name' => $employeeId,
            'department_id' => 'dept-1',
        ]);
        DB::table('roles')->insert(['role_id' => $role, 'name' => $role]);
        DB::table('user_roles')->insert(['role_id' => $role, 'user_id' => $userId]);

        if ($role === 'own') {
            DB::table('role_permissions')->insert([
                ['role_id' => $role, 'permission_id' => 'overtime-request', 'scope' => 'own'],
                ['role_id' => $role, 'permission_id' => 'ob-request', 'scope' => 'own'],
            ]);
        }
    }
}
