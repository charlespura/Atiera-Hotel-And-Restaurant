<?php

use App\Exceptions\RuleViolation;
use App\Hr2\Competency\AssessmentService;
use App\Hr2\Succession\PlanService;
use App\Hr2\Training\SessionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function hr2Tables(): void
{
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('user_id')->nullable();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('department_id')->nullable();
        $table->string('position_id')->nullable();
        $table->unsignedTinyInteger('status')->default(1);
    });
    Schema::create('positions', function (Blueprint $table): void {
        $table->string('position_id')->primary();
        $table->string('title');
        $table->string('department_id')->nullable();
    });
    Schema::create('competencies', function (Blueprint $table): void {
        $table->string('competency_id')->primary();
        $table->string('name');
        $table->string('category')->nullable();
    });
    Schema::create('position_competencies', function (Blueprint $table): void {
        $table->string('position_id');
        $table->string('competency_id');
        $table->unsignedTinyInteger('required_level');
    });
    Schema::create('competency_assessments', function (Blueprint $table): void {
        $table->string('assessment_id')->primary();
        $table->string('employee_id');
        $table->string('competency_id');
        $table->unsignedTinyInteger('level');
        $table->string('assessor_type');
        $table->string('assessed_by')->nullable();
        $table->string('notes')->nullable();
        $table->dateTime('assessed_at')->useCurrent();
    });
    Schema::create('succession_plans', function (Blueprint $table): void {
        $table->string('plan_id')->primary();
        $table->string('position_id');
        $table->string('incumbent_employee_id')->nullable();
        $table->string('risk');
        $table->text('notes')->nullable();
    });
    Schema::create('training_sessions', function (Blueprint $table): void {
        $table->string('session_id')->primary();
        $table->string('title');
        $table->text('description')->nullable();
        $table->string('trainer')->nullable();
        $table->string('location')->nullable();
        $table->dateTime('starts_at');
        $table->dateTime('ends_at');
        $table->unsignedSmallInteger('capacity')->nullable();
        $table->string('created_by')->nullable();
        $table->string('facility_id')->nullable();
        $table->string('facility_reservation_id')->nullable();
        $table->string('department_id')->nullable();
        $table->decimal('estimated_cost', 12, 2)->default(0);
        $table->string('budget_override_reason')->nullable();
        $table->string('status')->default('Scheduled');
    });
    Schema::create('training_participants', function (Blueprint $table): void {
        $table->string('session_id');
        $table->string('employee_id');
        $table->string('attendance')->default('Invited');
        $table->unsignedTinyInteger('rating')->nullable();
        $table->primary(['session_id', 'employee_id']);
    });
    Schema::create('facility_reservations', function (Blueprint $table): void {
        $table->string('reservation_id')->primary();
        $table->string('facility_id');
        $table->string('status');
        $table->string('review_note')->nullable();
    });
    Schema::create('fin_budget_usage', function (Blueprint $table): void {
        $table->string('usage_id')->primary();
        $table->unsignedSmallInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
        $table->string('kind');
        $table->string('source');
        $table->string('source_id');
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
        $table->boolean('needs_action')->default(false);
        $table->timestamps();
    });
    // Alerts off for these tests, so no email is queued.
    Schema::create('notification_department_status', function (Blueprint $table): void {
        $table->string('department')->primary();
        $table->boolean('is_enabled')->default(true);
    });

    DB::table('positions')->insert(['position_id' => 'pos-chef', 'title' => 'Sous chef', 'department_id' => 'CORE2']);
    DB::table('employees')->insert([
        ['employee_id' => 'emp-1', 'user_id' => 'user-1', 'first_name' => 'Ana', 'last_name' => 'Lim', 'department_id' => 'CORE2', 'position_id' => 'pos-chef', 'status' => 1],
        ['employee_id' => 'emp-head', 'user_id' => 'user-head', 'first_name' => 'Ben', 'last_name' => 'Tan', 'department_id' => 'CORE2', 'position_id' => null, 'status' => 1],
    ]);
    DB::table('competencies')->insert([
        ['competency_id' => 'c-safety', 'name' => 'Food safety', 'category' => 'Technical'],
        ['competency_id' => 'c-lead', 'name' => 'Leadership', 'category' => 'Behavioral'],
    ]);
    DB::table('position_competencies')->insert([
        ['position_id' => 'pos-chef', 'competency_id' => 'c-safety', 'required_level' => 4],
        ['position_id' => 'pos-chef', 'competency_id' => 'c-lead', 'required_level' => 3],
    ]);
}

function disableAlerts(): void
{
    DB::table('notification_department_status')->insert(['department' => 'HR2', 'is_enabled' => false]);
}

test('an official rating keeps only levels 1 to 5 of real competencies and tells the employee what is below their position', function () {
    hr2Tables();
    disableAlerts();
    $assessments = app(AssessmentService::class);
    $employee = ['full_name' => 'Ana Lim', 'user_id' => 'user-1', 'department_id' => 'CORE2', 'position_id' => 'pos-chef'];
    $manager = ['employee_id' => 'emp-head'];

    $saved = $assessments->rate('emp-1', $employee, $manager, 'Manager', ['c-safety' => 3, 'c-lead' => 4, 'c-missing' => 5, 'c-zero' => 0], 'Q4 review');
    $none = $assessments->rate('emp-1', $employee, $manager, 'Manager', ['c-safety' => 9], '');

    $message = DB::table('notifications')->where('recipient_id', 'user-1')->value('message');
    expect($saved)->toBe(2)
        ->and($none)->toBe(0)
        ->and(DB::table('competency_assessments')->count())->toBe(2)
        ->and($message)->toBe('Your manager rated 2 competencies. Below what your position needs: Food safety. Ask about training in HR2 Learning.')
        ->and(array_keys($assessments->latest('emp-1')['c-safety']))->toBe(['official']);
});

test('a self-assessment is kept apart from the official rating', function () {
    hr2Tables();
    disableAlerts();
    $assessments = app(AssessmentService::class);
    $employee = ['full_name' => 'Ana Lim', 'user_id' => 'user-1', 'department_id' => 'CORE2', 'position_id' => 'pos-chef'];

    $assessments->rate('emp-1', $employee, ['employee_id' => 'emp-1'], 'Self', ['c-safety' => 5], '');
    $assessments->rate('emp-1', $employee, ['employee_id' => 'emp-head'], 'HR', ['c-safety' => 4, 'c-lead' => 3], '');

    $latest = $assessments->latest('emp-1');
    expect((int) $latest['c-safety']['self']['level'])->toBe(5)
        ->and((int) $latest['c-safety']['official']['level'])->toBe(4)
        ->and(DB::table('notifications')->where('recipient_id', 'user-1')->value('message'))->toBe('HR rated 2 competencies. All meet what your position needs.');
});

test('a succession plan needs a real position and incumbent, and an unknown risk becomes Medium', function () {
    hr2Tables();
    $plans = app(PlanService::class);

    expect(fn () => $plans->create('pos-none', '', 'High', ''))->toThrow(RuleViolation::class, 'Choose a valid key position.');
    expect(fn () => $plans->create('pos-chef', 'emp-none', 'High', ''))->toThrow(RuleViolation::class, 'Choose a valid incumbent.');
    expect(fn () => $plans->saveCandidate('plan-none', 'emp-1', 'Ready now', ''))->toThrow(RuleViolation::class, 'Succession plan not found.');

    $plans->create('pos-chef', 'emp-1', 'Critical', '');

    $plan = DB::table('succession_plans')->first();
    expect($plan->risk)->toBe('Medium')
        ->and($plan->incumbent_employee_id)->toBe('emp-1')
        ->and($plan->notes)->toBeNull();
});

test('a training session needs a title and an end after its start', function () {
    hr2Tables();
    $sessions = app(SessionService::class);
    $me = ['user_id' => 'user-head', 'employee_id' => 'emp-head', 'department_id' => 'CORE2'];
    $input = ['title' => 'Food safety refresher', 'starts_at' => '2030-03-02T09:00', 'ends_at' => '2030-03-02T12:00', 'capacity' => '12'];

    expect(fn () => $sessions->create($me, ['title' => ' '] + $input, false, false, false))
        ->toThrow(RuleViolation::class, 'Enter a title and an end time after the start time.');
    expect(fn () => $sessions->create($me, ['ends_at' => '2030-03-02T08:00'] + $input, false, false, false))
        ->toThrow(RuleViolation::class, 'Enter a title and an end time after the start time.');
    expect(fn () => $sessions->create($me, ['starts_at' => 'tomorrow'] + $input, false, false, false))
        ->toThrow(RuleViolation::class, 'Enter a title and an end time after the start time.');

    [$id, $message] = $sessions->create($me, $input, false, false, false);

    $session = $sessions->find($id);
    expect($message)->toBe('Session created. Add participants next.')
        ->and($session['starts_at'])->toBe('2030-03-02 09:00:00')
        ->and((int) $session['capacity'])->toBe(12)
        ->and($session['department_id'])->toBe('CORE2');
});

test('attendance takes only Invited, Present or Absent, and cancelling a session frees its room and budget', function () {
    hr2Tables();
    $sessions = app(SessionService::class);
    DB::table('training_sessions')->insert([
        ['session_id' => 's1', 'title' => 'Barista basics', 'starts_at' => '2030-03-02 09:00:00', 'ends_at' => '2030-03-02 12:00:00', 'facility_reservation_id' => 'room-1', 'department_id' => 'CORE2'],
        ['session_id' => 's2', 'title' => 'Wine service', 'starts_at' => '2030-03-03 09:00:00', 'ends_at' => '2030-03-03 12:00:00', 'facility_reservation_id' => null, 'department_id' => 'CORE2'],
    ]);
    DB::table('training_participants')->insert([
        ['session_id' => 's1', 'employee_id' => 'emp-1'],
        ['session_id' => 's1', 'employee_id' => 'emp-head'],
    ]);
    DB::table('facility_reservations')->insert(['reservation_id' => 'room-1', 'facility_id' => 'hall-1', 'status' => 'Approved']);
    DB::table('fin_budget_usage')->insert([
        ['usage_id' => 'u1', 'fiscal_year' => 2030, 'department_id' => 'CORE2', 'account_code' => '5800', 'amount' => 5000, 'kind' => 'Committed', 'source' => 'training_sessions', 'source_id' => 's1'],
        ['usage_id' => 'u2', 'fiscal_year' => 2030, 'department_id' => 'CORE2', 'account_code' => '5800', 'amount' => 3000, 'kind' => 'Committed', 'source' => 'training_sessions', 'source_id' => 's2'],
    ]);

    $sessions->markAttendance('s1', ['emp-1' => 'Present', 'emp-head' => 'Sleeping']);
    $sessions->close($sessions->find('s1'), 'cancel');
    $sessions->close($sessions->find('s2'), 'complete');

    expect(DB::table('training_participants')->where('employee_id', 'emp-1')->value('attendance'))->toBe('Present')
        ->and(DB::table('training_participants')->where('employee_id', 'emp-head')->value('attendance'))->toBe('Invited')
        ->and(DB::table('training_sessions')->where('session_id', 's1')->value('status'))->toBe('Cancelled')
        ->and(DB::table('facility_reservations')->where('reservation_id', 'room-1')->value('status'))->toBe('Cancelled')
        ->and(DB::table('fin_budget_usage')->where('source_id', 's1')->count())->toBe(0)
        ->and(DB::table('training_sessions')->where('session_id', 's2')->value('status'))->toBe('Completed')
        ->and(DB::table('fin_budget_usage')->where('source_id', 's2')->count())->toBe(1);
});
