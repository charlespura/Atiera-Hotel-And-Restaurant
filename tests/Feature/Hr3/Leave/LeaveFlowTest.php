<?php

namespace Tests\Feature\Hr3\Leave;

use App\Hr3\Leave\LeaveRequestService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The whole leave flow through the leave page: file, open (find), approve or reject, cancel, with the balance and
 * the notification each step creates. The tables keep MariaDB's real columns (leave_requests has no updated_at).
 */
final class LeaveFlowTest extends TestCase
{
    private const PAGE = '/hr3/leave/assign-leave';

    private const VACATION = 1;

    private string $start;

    private string $end;

    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['mail.notifications.realtime' => false]);

        // Two calendar days next week, inside one year.
        $start = CarbonImmutable::today()->addDays(7);
        if ($start->format('m-d') === '12-31') {
            $start = $start->addDay();
        }
        $this->start = $start->toDateString();
        $this->end = $start->addDay()->toDateString();
        $this->year = (int) $start->format('Y');

        $this->schema();
        DB::table('departments')->insert(['department_id' => 'dept-1', 'name' => 'Front Office']);
        DB::table('permissions')->insert([
            ['permission_id' => 'p-request', 'name' => 'leave.request'],
            ['permission_id' => 'p-approve', 'name' => 'leave.approve'],
        ]);
        DB::table('roles')->insert([['role_id' => 'staff', 'name' => 'Staff'], ['role_id' => 'head', 'name' => 'Head']]);
        DB::table('role_permissions')->insert([
            ['role_id' => 'staff', 'permission_id' => 'p-request', 'scope' => 'own'],
            ['role_id' => 'head', 'permission_id' => 'p-request', 'scope' => 'own'],
            ['role_id' => 'head', 'permission_id' => 'p-approve', 'scope' => 'department'],
        ]);
        $this->person('u-ana', 'emp-ana', 'Ana', 'Cruz', 'Female', 'staff');
        $this->person('u-ben', 'emp-ben', 'Ben', 'Reyes', 'Male', 'head');
        DB::table('leave_types')->insert([
            'leave_type_id' => self::VACATION, 'leave_name' => 'Vacation Leave', 'max_days_per_year' => 15, 'gender' => 'Both',
            'is_paid' => 1, 'balance_rule' => 'yearly', 'count_rule' => 'calendar_days',
        ]);
        DB::table('employee_leave_balance')->insert(['employee_id' => 'emp-ana', 'leave_type_id' => self::VACATION, 'year' => $this->year, 'total_days' => 5, 'used_days' => 0]);
    }

    public function test_file_open_approve_then_cancel_the_approved_leave(): void
    {
        $id = $this->fileAsAna();
        $this->assertSame(['u-ben' => ['Leave request needs review', 1]], $this->noticesFor($id));

        // the approver opens the request (find) and sees it can be decided
        $this->actingAs(User::findOrFail('u-ben'))->get(self::PAGE.'?id='.$id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/leave/assign-leave')
                ->where('view.leave_request_id', $id)->where('view.employee_name', 'Ana Cruz')
                ->where('view.leave_name', 'Vacation Leave')->where('view.days_text', '2')->where('canDecide', true));

        $this->post(self::PAGE, ['action' => 'approve', 'leave_request_id' => $id])
            ->assertRedirect(self::PAGE.'?id='.$id)->assertSessionHas('success', 'Leave request approved.');
        $this->assertDatabaseHas('leave_requests', ['leave_request_id' => $id, 'status' => 'Approved', 'approved_by' => 'emp-ben']);
        $this->assertSame(2.0, $this->used());
        $this->assertSame(2, DB::table('timesheet')->where('leave_request_id', $id)->count());
        $this->assertSame(['Leave approved', 0], $this->noticesFor($id)['u-ana']);

        // approved leave needs a reason to cancel; with one, the days come back and the approver hears
        $this->actingAs(User::findOrFail('u-ana'))->post(self::PAGE, ['action' => 'cancel', 'leave_request_id' => $id])
            ->assertSessionHas('danger', 'Add a reason to cancel approved leave.');
        $this->post(self::PAGE, ['action' => 'cancel', 'leave_request_id' => $id, 'cancel_reason' => 'Trip moved'])
            ->assertSessionHas('success', 'Leave request cancelled.');
        $this->assertDatabaseHas('leave_requests', ['leave_request_id' => $id, 'status' => 'Cancelled', 'cancelled_by' => 'emp-ana', 'cancel_reason' => 'Trip moved']);
        $this->assertSame(0.0, $this->used());
        $this->assertSame(0, DB::table('timesheet')->where('leave_request_id', $id)->count());
        $cancelled = DB::table('notifications')->where('source_id', (string) $id)->where('title', 'Leave request cancelled')->get();
        $this->assertCount(1, $cancelled);
        $this->assertSame('u-ben', $cancelled[0]->recipient_id);
        $this->assertStringStartsWith('Ana Cruz cancelled their approved leave request (Vacation Leave, ', $cancelled[0]->message);
    }

    public function test_file_then_reject_keeps_the_balance(): void
    {
        $id = $this->fileAsAna();
        $this->actingAs(User::findOrFail('u-ben'))->post(self::PAGE, ['action' => 'reject', 'leave_request_id' => $id, 'review_note' => 'Peak season'])
            ->assertSessionHas('success', 'Leave request rejected.');
        $this->assertDatabaseHas('leave_requests', ['leave_request_id' => $id, 'status' => 'Rejected', 'review_note' => 'Peak season', 'approved_by' => null]);
        $this->assertSame(0.0, $this->used());
        $this->assertSame(['Leave request not approved', 0], $this->noticesFor($id)['u-ana']);

        // a rejected request cannot be decided again
        $this->post(self::PAGE, ['action' => 'approve', 'leave_request_id' => $id])
            ->assertSessionHas('danger', 'This request is no longer available to approve.');
        $this->assertSame(0.0, $this->used());
    }

    public function test_cancelling_a_pending_request_frees_the_held_days_and_tells_the_approver(): void
    {
        $id = $this->fileAsAna();
        $held = collect(app(LeaveRequestService::class)->typeOptions('emp-ana', $this->year))->firstWhere('leave_type_id', self::VACATION);
        $this->assertSame([2.0, 3.0], [$held['pending'], $held['remaining']]);

        $this->actingAs(User::findOrFail('u-ana'))->post(self::PAGE, ['action' => 'cancel', 'leave_request_id' => $id])
            ->assertSessionHas('success', 'Leave request cancelled.');
        $this->assertDatabaseHas('leave_requests', ['leave_request_id' => $id, 'status' => 'Cancelled', 'cancel_reason' => 'Cancelled by employee']);
        $this->assertSame(0.0, $this->used());
        $free = collect(app(LeaveRequestService::class)->typeOptions('emp-ana', $this->year))->firstWhere('leave_type_id', self::VACATION);
        $this->assertSame([0.0, 5.0], [$free['pending'], $free['remaining']]);
        $notices = $this->noticesFor($id);
        $this->assertSame(['Leave request cancelled', 0], $notices['u-ben']);
        $this->assertArrayNotHasKey('u-ana', $notices);
        $this->assertStringStartsWith('Ana Cruz cancelled their leave request (Vacation Leave, ',
            (string) DB::table('notifications')->where('title', 'Leave request cancelled')->value('message'));
    }

    public function test_type_options_show_what_is_left_and_why_a_type_cannot_be_filed(): void
    {
        DB::table('leave_types')->insert([
            ['leave_type_id' => 2, 'leave_name' => 'Sick Leave', 'max_days_per_year' => 15, 'gender' => 'Both', 'is_paid' => 1, 'balance_rule' => 'yearly', 'count_rule' => 'work_days', 'max_events' => null],
            ['leave_type_id' => 3, 'leave_name' => 'Paternity Leave', 'max_days_per_year' => 7, 'gender' => 'Male', 'is_paid' => 1, 'balance_rule' => 'per_event', 'count_rule' => 'work_days', 'max_events' => 4],
            ['leave_type_id' => 4, 'leave_name' => 'Special Leave for Women', 'max_days_per_year' => 60, 'gender' => 'Female', 'is_paid' => 1, 'balance_rule' => 'per_event', 'count_rule' => 'calendar_days', 'max_events' => 1],
            ['leave_type_id' => 5, 'leave_name' => 'Leave Without Pay', 'max_days_per_year' => 0, 'gender' => 'Both', 'is_paid' => 0, 'balance_rule' => 'none', 'count_rule' => 'work_days', 'max_events' => null],
            ['leave_type_id' => 6, 'leave_name' => 'Bereavement Leave', 'max_days_per_year' => 3, 'gender' => 'Both', 'is_paid' => 1, 'balance_rule' => 'yearly', 'count_rule' => 'work_days', 'max_events' => null],
        ]);
        DB::table('employee_leave_balance')->insert(['employee_id' => 'emp-ana', 'leave_type_id' => 6, 'year' => $this->year, 'total_days' => 3, 'used_days' => 3]);
        // In the other half of the year than the leave Ana files below, so the two never overlap, whatever today is.
        $month = $this->year.(substr($this->start, 5, 2) > '06' ? '-02' : '-11');
        DB::table('leave_requests')->insert([
            'employee_id' => 'emp-ana', 'leave_type_id' => 4, 'start_date' => $month.'-05', 'end_date' => $month.'-06',
            'total_days' => 2, 'balance_year' => $this->year, 'status' => 'Approved',
        ]);
        $this->fileAsAna();

        $options = collect(app(LeaveRequestService::class)->typeOptions('emp-ana', $this->year))->keyBy('leave_name');
        $this->assertSame(['Bereavement Leave', 'Leave Without Pay', 'Sick Leave', 'Special Leave for Women', 'Vacation Leave'], $options->keys()->all());
        $this->assertSame([5.0, 0.0, 2.0, 3.0, true], [
            $options['Vacation Leave']['total'], $options['Vacation Leave']['used'], $options['Vacation Leave']['pending'],
            $options['Vacation Leave']['remaining'], $options['Vacation Leave']['available'],
        ]);
        $this->assertSame([false, "No {$this->year} balance yet. HR gives it in Leave Balance."], [$options['Sick Leave']['available'], $options['Sick Leave']['note']]);
        $this->assertSame([false, 'No days left this year.'], [$options['Bereavement Leave']['available'], $options['Bereavement Leave']['note']]);
        $this->assertSame([false, 1, 'Already used 1 of 1 times.'], [
            $options['Special Leave for Women']['available'], $options['Special Leave for Women']['used_events'], $options['Special Leave for Women']['note'],
        ]);
        $this->assertSame([true, null, null], [$options['Leave Without Pay']['available'], $options['Leave Without Pay']['remaining'], $options['Leave Without Pay']['note']]);

        // a male employee sees paternity leave and no women-only type
        $ben = collect(app(LeaveRequestService::class)->typeOptions('emp-ben', $this->year))->pluck('leave_name')->all();
        $this->assertContains('Paternity Leave', $ben);
        $this->assertNotContains('Special Leave for Women', $ben);
        $this->assertSame(
            ['No days left (some are held by pending requests).'],
            $this->withAllHeld(),
        );
    }

    /** Ana files two days of vacation leave on the page; returns the new request's id. */
    private function fileAsAna(): int
    {
        $this->actingAs(User::findOrFail('u-ana'))->post(self::PAGE, [
            'action' => 'file', 'leave_type_id' => self::VACATION, 'start_date' => $this->start, 'end_date' => $this->end, 'reason' => 'Family trip',
        ])->assertSessionHas('success', 'Leave request sent to your approver.');
        $id = (int) DB::table('leave_requests')->where('employee_id', 'emp-ana')->where('leave_type_id', self::VACATION)->where('status', 'Pending')->max('leave_request_id');
        $this->assertDatabaseHas('leave_requests', ['leave_request_id' => $id, 'total_days' => 2, 'balance_year' => $this->year, 'filed_by' => 'u-ana']);

        return $id;
    }

    /** When pending requests hold every remaining day, the type says so. */
    private function withAllHeld(): array
    {
        DB::table('leave_requests')->insert([
            'employee_id' => 'emp-ana', 'leave_type_id' => self::VACATION, 'start_date' => $this->start, 'end_date' => $this->start,
            'total_days' => 3, 'balance_year' => $this->year, 'status' => 'Pending',
        ]);
        $vacation = collect(app(LeaveRequestService::class)->typeOptions('emp-ana', $this->year))->firstWhere('leave_type_id', self::VACATION);

        return [$vacation['note']];
    }

    private function used(): float
    {
        return (float) DB::table('employee_leave_balance')->where('employee_id', 'emp-ana')->where('leave_type_id', self::VACATION)->value('used_days');
    }

    /** @return array<string, array{0: string, 1: int}> recipient => [title, needs_action] of the newest notice */
    private function noticesFor(int $id): array
    {
        $notices = [];
        foreach (DB::table('notifications')->where('source_table', 'leave_requests')->where('source_id', (string) $id)->orderBy('notification_id')->get() as $row) {
            $notices[(string) $row->recipient_id] = [(string) $row->title, (int) $row->needs_action];
        }

        return $notices;
    }

    private function person(string $userId, string $employeeId, string $first, string $last, string $gender, string $role): void
    {
        DB::table('users')->insert(['user_id' => $userId, 'username' => $userId]);
        DB::table('employees')->insert([
            'employee_id' => $employeeId, 'user_id' => $userId, 'first_name' => $first, 'last_name' => $last,
            'department_id' => 'dept-1', 'gender' => $gender, 'hire_date' => '2020-01-06', 'status' => 1,
        ]);
        DB::table('user_roles')->insert(['role_id' => $role, 'user_id' => $userId]);
    }

    private function schema(): void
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
        Schema::create('employees', function (Blueprint $table): void {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('department_id')->nullable();
            $table->string('gender')->nullable();
            $table->date('hire_date')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
        });
        // MariaDB columns only: leave_requests has no updated_at.
        Schema::create('leave_types', function (Blueprint $table): void {
            $table->increments('leave_type_id');
            $table->string('leave_name')->unique();
            $table->integer('max_days_per_year')->nullable();
            $table->string('gender')->default('Both');
            $table->boolean('is_paid')->default(true);
            $table->string('balance_rule')->default('yearly');
            $table->string('count_rule')->default('work_days');
            $table->integer('min_service_months')->default(0);
            $table->integer('max_events')->nullable();
            $table->decimal('attachment_after_days', 5, 2)->nullable();
            $table->boolean('ignores_blackout')->default(false);
        });
        Schema::create('leave_requests', function (Blueprint $table): void {
            $table->increments('leave_request_id');
            $table->string('employee_id');
            $table->integer('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half_day')->nullable();
            $table->decimal('total_days', 5, 2)->nullable();
            $table->smallInteger('balance_year')->nullable();
            $table->text('counted_dates')->nullable();
            $table->string('status')->default('Pending');
            $table->text('reason')->nullable();
            $table->string('attachment')->nullable();
            $table->string('filed_by')->nullable();
            $table->string('approved_by')->nullable();
            $table->dateTime('approved_date')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->string('cancelled_by')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('employee_leave_balance', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('employee_id');
            $table->integer('leave_type_id');
            $table->smallInteger('year');
            $table->decimal('total_days', 5, 2)->default(0);
            $table->decimal('used_days', 5, 2)->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
        });
        Schema::create('employee_schedules', function (Blueprint $table): void {
            $table->string('schedule_id')->primary();
            $table->string('employee_id');
            $table->date('work_date');
            $table->string('shift_id')->nullable();
            $table->string('status')->default('scheduled');
        });
        Schema::create('shifts', function (Blueprint $table): void {
            $table->string('shift_id')->primary();
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('break_minutes')->default(60);
            $table->boolean('is_overnight')->default(false);
        });
        Schema::create('absences', function (Blueprint $table): void {
            $table->string('absence_id')->primary();
            $table->string('employee_id');
            $table->date('absence_date');
            $table->string('absence_type');
            $table->decimal('days', 4, 2);
            $table->string('status');
            $table->string('payroll_period_id')->nullable();
            $table->string('leave_request_id')->nullable();
            $table->text('reason')->nullable();
        });
        Schema::create('timesheet', function (Blueprint $table): void {
            $table->string('timesheet_id')->primary();
            $table->string('user_id');
            $table->string('employee_id')->nullable();
            $table->string('schedule_id')->nullable();
            $table->unsignedInteger('leave_request_id')->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('total_hours', 7, 2)->default(0);
            $table->decimal('break_hours', 7, 2)->default(0);
            $table->decimal('overtime_hours', 7, 2)->default(0);
            $table->decimal('undertime_hours', 7, 2)->default(0);
            $table->integer('late_minutes')->default(0);
            $table->integer('calc_version')->default(1);
            $table->string('status')->default('Pending');
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent();
            $table->unique(['user_id', 'period_start']);
        });
        Schema::create('notifications', function (Blueprint $table): void {
            $table->increments('notification_id');
            foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('is_enabled')->default(true);
            $table->boolean('needs_action')->default(false);
            $table->boolean('is_read')->default(false);
            $table->timestamp('created_at')->useCurrent();
        });
    }
}
