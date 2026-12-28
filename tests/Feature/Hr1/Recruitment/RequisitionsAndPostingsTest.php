<?php

use App\Hr1\Recruitment\HireService;
use App\Models\User;
use App\Support\FieldCrypto;
use App\Support\Mail\SendGuestEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

function hr1RecruitmentTables(): void
{
    Schema::create('users', function (Blueprint $table): void {
        $table->string('user_id')->primary();
        $table->string('username');
        $table->string('email')->nullable()->unique();
        $table->text('password_hash')->nullable();
        $table->boolean('is_active')->default(true);
        $table->boolean('is_verified')->default(false);
        $table->timestamp('created_at')->nullable();
        $table->string('created_by')->nullable();
    });
    Schema::create('roles', function (Blueprint $table): void {
        $table->string('role_id')->primary();
        $table->string('name');
    });
    Schema::create('permissions', function (Blueprint $table): void {
        $table->string('permission_id')->primary();
        $table->string('name')->unique();
    });
    Schema::create('role_permissions', function (Blueprint $table): void {
        $table->string('role_id');
        $table->string('permission_id');
        $table->string('scope');
        $table->primary(['role_id', 'permission_id']);
    });
    Schema::create('user_roles', function (Blueprint $table): void {
        $table->string('user_id');
        $table->string('role_id');
        $table->string('assigned_by')->nullable();
        $table->primary(['user_id', 'role_id']);
    });
    Schema::create('departments', function (Blueprint $table): void {
        $table->string('department_id')->primary();
        $table->string('name');
    });
    Schema::create('employees', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('employee_code')->nullable()->unique();
        $table->string('user_id')->nullable();
        $table->string('department_id')->nullable();
        $table->string('position_id')->nullable();
        $table->string('contract_type_id')->nullable();
        $table->string('first_name');
        $table->string('middle_name')->nullable();
        $table->string('last_name');
        $table->date('dob')->nullable();
        $table->string('gender')->nullable();
        $table->string('personal_email')->nullable();
        $table->string('phone')->nullable();
        $table->date('hire_date')->nullable();
        $table->string('salary_currency')->default('PHP');
        $table->decimal('salary_amount', 12, 2)->nullable();
        $table->unsignedTinyInteger('status')->default(1);
    });
    Schema::create('user_profiles', function (Blueprint $table): void {
        $table->string('user_id')->primary();
        $table->string('first_name');
        $table->string('last_name');
        $table->string('phone')->nullable();
    });
    Schema::create('positions', function (Blueprint $table): void {
        $table->string('position_id')->primary();
        $table->string('title');
        $table->string('department_id')->nullable();
    });
    Schema::create('contract_types', function (Blueprint $table): void {
        $table->string('contract_type_id')->primary();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->string('system_key')->nullable();
        $table->boolean('is_probationary')->default(false);
    });
    Schema::create('job_requisitions', function (Blueprint $table): void {
        $table->string('requisition_id')->primary();
        $table->string('department_id');
        $table->string('position_id');
        $table->string('contract_type_id')->nullable();
        $table->unsignedInteger('slots')->default(1);
        $table->string('reason')->default('New');
        $table->decimal('salary_min', 12, 2)->nullable();
        $table->decimal('salary_max', 12, 2)->nullable();
        $table->date('needed_by')->nullable();
        $table->text('justification')->nullable();
        $table->string('requested_by');
        $table->timestamp('created_at')->useCurrent();
        $table->string('status')->default('Pending');
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->text('review_note')->nullable();
        $table->string('budget_override_by')->nullable();
        $table->text('budget_override_reason')->nullable();
    });
    Schema::create('job_postings', function (Blueprint $table): void {
        $table->string('posting_id')->primary();
        $table->string('requisition_id');
        $table->string('title');
        $table->text('description');
        $table->text('qualifications');
        $table->text('screening_questions')->nullable();
        $table->string('location')->nullable();
        $table->boolean('show_salary')->default(false);
        $table->date('opens_at');
        $table->date('closes_at')->nullable();
        $table->string('status')->default('Draft');
        $table->string('created_by');
        $table->timestamp('created_at')->useCurrent();
    });
    Schema::create('applicants', function (Blueprint $table): void {
        $table->string('applicant_id')->primary();
        $table->string('first_name');
        $table->string('middle_name')->nullable();
        $table->string('last_name');
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->date('dob')->nullable();
        $table->string('gender')->nullable();
        $table->text('address')->nullable();
    });
    Schema::create('applications', function (Blueprint $table): void {
        $table->string('application_id')->primary();
        $table->string('applicant_id');
        $table->string('posting_id');
        $table->string('reference_no')->unique();
        $table->string('stage')->default('New');
        $table->timestamp('created_at')->useCurrent();
        $table->text('answers')->nullable();
        $table->decimal('assessment_score', 5, 2)->nullable();
        $table->string('employee_id')->nullable();
        $table->string('resume_path')->nullable();
        $table->string('cover_letter_path')->nullable();
        $table->text('cover_letter')->nullable();
    });
    Schema::create('interviews', function (Blueprint $table): void {
        $table->string('interview_id')->primary();
        $table->string('application_id');
        $table->string('round')->default('Initial');
        $table->dateTime('scheduled_at')->nullable();
        $table->string('mode')->default('Onsite');
        $table->string('location_or_link')->nullable();
        $table->string('created_by')->nullable();
        $table->string('status')->default('Scheduled');
    });
    Schema::create('interview_panel', function (Blueprint $table): void {
        $table->string('interview_id');
        $table->string('employee_id');
        $table->unsignedTinyInteger('score')->nullable();
        $table->string('recommendation')->nullable();
        $table->text('comments')->nullable();
        $table->dateTime('submitted_at')->nullable();
        $table->primary(['interview_id', 'employee_id']);
    });
    Schema::create('job_offers', function (Blueprint $table): void {
        $table->string('offer_id')->primary();
        $table->string('application_id');
        $table->string('position_id');
        $table->string('contract_type_id');
        $table->decimal('salary_amount', 12, 2);
        $table->date('start_date');
        $table->date('expires_at');
        $table->text('notes')->nullable();
        $table->string('status')->default('Pending Approval');
        $table->string('created_by');
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->dateTime('responded_at')->nullable();
        $table->timestamp('created_at')->useCurrent();
    });
    Schema::create('applicant_documents', function (Blueprint $table): void {
        $table->string('document_id')->primary();
        $table->string('application_id');
        $table->string('doc_type');
        $table->string('file_path')->nullable();
        $table->string('id_number')->nullable();
        $table->string('status')->default('Pending');
        $table->string('verified_by')->nullable();
        $table->string('remarks')->nullable();
        $table->timestamp('updated_at')->useCurrent();
    });
    Schema::create('application_stage_history', function (Blueprint $table): void {
        $table->string('id')->primary();
        $table->string('application_id');
        $table->string('from_stage')->nullable();
        $table->string('to_stage');
        $table->text('note')->nullable();
        $table->string('changed_by')->nullable();
        $table->timestamp('changed_at')->useCurrent();
    });
    Schema::create('fin_accounts', function (Blueprint $table): void {
        $table->string('account_code')->primary();
        $table->string('name');
    });
    Schema::create('fin_budgets', function (Blueprint $table): void {
        $table->unsignedSmallInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2)->default(0);
    });
    Schema::create('fin_budget_usage', function (Blueprint $table): void {
        $table->unsignedSmallInteger('fiscal_year');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
        $table->string('kind');
        $table->string('source');
        $table->string('source_id');
    });
    Schema::create('fin_budget_overrides', function (Blueprint $table): void {
        $table->string('override_id')->primary();
        $table->string('source');
        $table->string('source_id');
        $table->string('department_id');
        $table->string('account_code');
        $table->decimal('amount', 14, 2);
        $table->decimal('available', 14, 2);
        $table->text('reason');
        $table->string('approved_by');
    });
    Schema::create('notifications', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('recipient_role');
        $table->string('recipient_id');
        $table->string('department_id')->nullable();
        $table->string('source_table');
        $table->string('source_id');
        $table->string('title');
        $table->text('message');
        $table->boolean('is_enabled')->default(true);
        $table->boolean('needs_action')->default(false);
    });
    Schema::create('user_audit_logs', function (Blueprint $table): void {
        $table->string('audit_id')->primary();
        $table->string('actor_user_id')->nullable();
        $table->string('target_user_id')->nullable();
        $table->string('action');
        $table->string('action_group');
        $table->string('module');
        $table->string('description');
        $table->string('status');
        $table->string('actor_type');
        $table->string('actor_name')->nullable();
        $table->string('actor_role')->nullable();
        $table->string('method')->nullable();
        $table->string('page')->nullable();
        $table->string('ip_address')->nullable();
        $table->string('user_agent')->nullable();
        $table->text('details');
        $table->timestamp('created_at')->useCurrent();
    });

    Schema::create('employee_government_ids', function (Blueprint $table): void {
        $table->string('employee_id')->primary();
        $table->string('sss_no')->nullable();
        $table->string('philhealth_no')->nullable();
        $table->string('pagibig_no')->nullable();
        $table->string('tin')->nullable();
    });
    Schema::create('employee_documents', function (Blueprint $table): void {
        $table->string('doc_id')->primary();
        $table->string('employee_id')->nullable();
        $table->string('doc_type')->nullable();
        $table->string('doc_name')->nullable();
        $table->text('file_reference')->nullable();
        $table->string('uploaded_by')->nullable();
        $table->dateTime('uploaded_at')->nullable();
    });
    Schema::create('leave_types', function (Blueprint $table): void {
        $table->increments('leave_type_id');
        $table->string('leave_name');
        $table->unsignedInteger('max_days_per_year')->default(0);
        $table->string('gender')->default('Both');
        $table->string('balance_rule')->default('yearly');
        $table->unsignedInteger('min_service_months')->default(0);
    });
    Schema::create('employee_leave_balance', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('employee_id');
        $table->unsignedInteger('leave_type_id');
        $table->unsignedSmallInteger('year');
        $table->decimal('total_days', 5, 2)->default(0);
        $table->decimal('used_days', 5, 2)->default(0);
        $table->timestamp('created_at')->nullable();
        $table->timestamp('updated_at')->nullable();
        $table->unique(['employee_id', 'leave_type_id', 'year']);
    });
    Schema::create('onboarding_templates', function (Blueprint $table): void {
        $table->string('template_id')->primary();
        $table->string('title');
        $table->string('owner_area');
        $table->smallInteger('days_after_hire')->default(0);
        $table->string('department_id')->default('');
        $table->string('action_url')->nullable();
        $table->smallInteger('sort_order')->default(0);
        $table->boolean('is_active')->default(true);
        $table->unique(['title', 'department_id']);
    });
    Schema::create('onboarding_tasks', function (Blueprint $table): void {
        $table->string('task_id')->primary();
        $table->string('employee_id');
        $table->string('template_id')->nullable();
        $table->string('title');
        $table->string('owner_area');
        $table->string('action_url')->nullable();
        $table->date('due_date')->nullable();
        $table->dateTime('completed_at')->nullable();
        $table->string('completed_by')->nullable();
    });
    Schema::create('courses', function (Blueprint $table): void {
        $table->string('course_id')->primary();
        $table->string('title');
        $table->boolean('is_mandatory')->default(false);
        $table->string('status')->default('Draft');
    });
    Schema::create('course_enrollments', function (Blueprint $table): void {
        $table->string('enrollment_id')->primary();
        $table->string('course_id');
        $table->string('employee_id');
        $table->string('status')->default('Enrolled');
        $table->dateTime('enrolled_at')->nullable();
        $table->unique(['course_id', 'employee_id']);
    });
    Schema::create('probation_reviews', function (Blueprint $table): void {
        $table->string('review_id')->primary();
        $table->string('employee_id');
        $table->unsignedTinyInteger('review_month');
        $table->date('due_date');
        $table->text('attendance_summary')->nullable();
        $table->unsignedTinyInteger('rating')->nullable();
        $table->string('recommendation')->nullable();
        $table->text('comments')->nullable();
        $table->string('reviewed_by')->nullable();
        $table->dateTime('submitted_at')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->string('status')->default('Due');
        $table->unique(['employee_id', 'review_month']);
    });
    Schema::create('appraisal_cycles', function (Blueprint $table): void {
        $table->string('cycle_id')->primary();
        $table->string('name')->unique();
        $table->string('cycle_type');
        $table->date('period_start');
        $table->date('period_end');
        $table->date('due_date');
        $table->string('status')->default('Open');
        $table->string('created_by')->nullable();
        $table->dateTime('created_at')->useCurrent();
        $table->dateTime('closed_at')->nullable();
    });
    Schema::create('appraisals', function (Blueprint $table): void {
        $table->string('appraisal_id')->primary();
        $table->string('cycle_id');
        $table->string('employee_id');
        $table->string('status')->default('Goal setting');
        $table->text('self_comments')->nullable();
        $table->dateTime('self_submitted_at')->nullable();
        $table->decimal('final_score', 3, 2)->nullable();
        $table->string('overall_rating')->nullable();
        $table->text('strengths')->nullable();
        $table->text('improvements')->nullable();
        $table->string('recommendation')->nullable();
        $table->text('attendance_summary')->nullable();
        $table->string('reviewed_by')->nullable();
        $table->dateTime('submitted_at')->nullable();
        $table->string('return_note')->nullable();
        $table->string('approved_by')->nullable();
        $table->dateTime('approved_at')->nullable();
        $table->dateTime('acknowledged_at')->nullable();
        $table->string('employee_remarks')->nullable();
        $table->dateTime('created_at')->useCurrent();
        $table->unique(['cycle_id', 'employee_id']);
    });
    Schema::create('appraisal_goals', function (Blueprint $table): void {
        $table->string('goal_id')->primary();
        $table->string('appraisal_id');
        $table->string('title');
        $table->string('measure')->nullable();
        $table->unsignedTinyInteger('weight');
        $table->unsignedTinyInteger('self_score')->nullable();
        $table->unsignedTinyInteger('manager_score')->nullable();
        $table->smallInteger('sort_order')->default(0);
    });
    Schema::create('hr_configurable_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('group_key');
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->smallInteger('sort_order')->default(0);
        $table->unique(['group_key', 'name']);
    });
    Schema::create('employee_schedules', function (Blueprint $table): void {
        $table->string('schedule_id')->primary();
        $table->string('employee_id');
        $table->date('work_date');
    });
    Schema::create('attendance', function (Blueprint $table): void {
        $table->string('attendance_id')->primary();
        $table->string('user_id')->nullable();
        $table->dateTime('clock_in')->nullable();
    });
    Schema::create('timesheet', function (Blueprint $table): void {
        $table->string('timesheet_id')->primary();
        $table->string('user_id')->nullable();
        $table->date('period_start');
        $table->integer('late_minutes')->default(0);
        $table->decimal('undertime_hours', 7, 2)->default(0);
    });
    Schema::create('attendance_exceptions', function (Blueprint $table): void {
        $table->string('exception_id')->primary();
        $table->string('employee_id');
        $table->date('work_date');
        $table->string('severity');
        $table->string('status');
        $table->string('resolution')->nullable();
    });
    Schema::create('absences', function (Blueprint $table): void {
        $table->string('absence_id')->primary();
        $table->string('employee_id');
        $table->date('absence_date');
    });
    Schema::create('leave_requests', function (Blueprint $table): void {
        $table->string('request_id')->primary();
        $table->string('employee_id');
        $table->string('status');
        $table->date('start_date');
        $table->decimal('total_days', 5, 2)->default(0);
    });
    Schema::create('hr_separation_types', function (Blueprint $table): void {
        $table->string('type_id')->primary();
        $table->string('system_key')->nullable();
        $table->string('name');
        $table->boolean('is_active')->default(true);
    });
    Schema::create('employee_job_history', function (Blueprint $table): void {
        $table->string('history_id')->primary();
        $table->string('employee_id');
        $table->string('change_type');
        $table->string('from_department_id')->nullable();
        $table->string('from_position_id')->nullable();
        $table->string('to_department_id')->nullable();
        $table->string('to_position_id')->nullable();
        $table->decimal('to_salary', 12, 2)->nullable();
        $table->date('effective_date');
        $table->string('remarks')->nullable();
        $table->string('changed_by')->nullable();
    });
    Schema::create('password_resets', function (Blueprint $table): void {
        $table->increments('id');
        $table->string('user_id');
        $table->string('token')->unique();
        $table->dateTime('expires_at');
    });

    DB::table('roles')->insert(['role_id' => 'role-employee', 'name' => 'Employee']);
    DB::table('departments')->insert([
        ['department_id' => 'd1', 'name' => 'Human Resources'],
        ['department_id' => 'd2', 'name' => 'Finance'],
    ]);
    DB::table('positions')->insert([
        ['position_id' => 'pos-1', 'title' => 'Recruitment Officer', 'department_id' => 'd1'],
        ['position_id' => 'pos-2', 'title' => 'Accountant', 'department_id' => 'd2'],
    ]);
    DB::table('contract_types')->insert([
        ['contract_type_id' => 'ct-1', 'name' => 'Probationary', 'is_active' => 1, 'system_key' => 'probationary', 'is_probationary' => 1],
    ]);
    DB::table('contract_types')->insert(['contract_type_id' => 'ct-regular', 'name' => 'Regular', 'is_active' => 1, 'system_key' => 'regular', 'is_probationary' => 0]);
    DB::table('hr_configurable_types')->insert([
        ['type_id' => 'cycle-annual', 'group_key' => 'appraisal_cycle', 'name' => 'Annual', 'is_active' => 1, 'sort_order' => 10],
        ['type_id' => 'cycle-quarterly', 'group_key' => 'appraisal_cycle', 'name' => 'Quarterly', 'is_active' => 1, 'sort_order' => 20],
    ]);
    DB::table('hr_separation_types')->insert(['type_id' => 'separation-eoc', 'system_key' => 'end_of_contract', 'name' => 'End of Contract', 'is_active' => 1]);
    DB::table('fin_accounts')->insert(['account_code' => '5100', 'name' => 'Salaries and wages']);
}

function hr1RecruitmentUser(string $id, string $departmentId, array $permissions): User
{
    DB::table('users')->insert(['user_id' => $id, 'username' => $id, 'is_active' => 1]);
    DB::table('roles')->insert(['role_id' => 'role-'.$id, 'name' => 'Test '.$id]);
    DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => 'role-'.$id]);
    DB::table('employees')->insert([
        'employee_id' => 'employee-'.$id,
        'user_id' => $id,
        'department_id' => $departmentId,
        'first_name' => ucfirst($id),
        'last_name' => 'Tester',
    ]);
    DB::table('user_profiles')->insert([
        'user_id' => $id,
        'first_name' => ucfirst($id),
        'last_name' => 'Tester',
    ]);

    foreach ($permissions as $name => $scope) {
        $permission = DB::table('permissions')->where('name', $name)->first();
        $permissionId = $permission?->permission_id;
        if ($permissionId === null) {
            $permissionId = 'permission-'.substr(sha1($name), 0, 16);
            DB::table('permissions')->insert(['permission_id' => $permissionId, 'name' => $name]);
        }
        DB::table('role_permissions')->insert([
            'role_id' => 'role-'.$id,
            'permission_id' => $permissionId,
            'scope' => $scope,
        ]);
    }

    return (new User)->forceFill(['user_id' => $id, 'is_active' => true, 'username' => $id]);
}

function hr1RecruitmentRequest(string $id, string $requester, string $departmentId = 'd1', float $salary = 30000): void
{
    DB::table('job_requisitions')->insert([
        'requisition_id' => $id,
        'department_id' => $departmentId,
        'position_id' => $departmentId === 'd1' ? 'pos-1' : 'pos-2',
        'slots' => 1,
        'reason' => 'New',
        'salary_min' => $salary,
        'salary_max' => $salary,
        'needed_by' => now()->toDateString(),
        'requested_by' => $requester,
        'status' => 'Pending',
    ]);
}

function hr1RecruitmentApplication(string $id, string $departmentId = 'd1', string $stage = 'New'): void
{
    $requisitionId = 'req-'.$id;
    $postingId = 'post-'.$id;
    $applicantId = 'person-'.$id;
    hr1RecruitmentRequest($requisitionId, 'requester', $departmentId);
    DB::table('job_requisitions')->where('requisition_id', $requisitionId)->update(['status' => 'Approved']);
    DB::table('job_postings')->insert([
        'posting_id' => $postingId, 'requisition_id' => $requisitionId, 'title' => 'Recruitment Officer',
        'description' => 'Description', 'qualifications' => 'Experience', 'opens_at' => now()->toDateString(),
        'status' => 'Published', 'created_by' => 'requester',
    ]);
    DB::table('applicants')->insert([
        'applicant_id' => $applicantId, 'first_name' => 'Ari', 'middle_name' => 'M', 'last_name' => 'Santos',
        'email' => 'ari@example.test', 'phone' => '09170000000', 'dob' => '1990-04-10', 'gender' => 'Female',
        'address' => 'Manila',
    ]);
    DB::table('applications')->insert([
        'application_id' => $id, 'applicant_id' => $applicantId, 'posting_id' => $postingId,
        'reference_no' => 'APP-'.$id, 'stage' => $stage,
        'answers' => json_encode(['answers' => ['Years of experience' => '5'], 'knockout_flags' => []]),
        'resume_path' => 'applicants/2026/'.str_repeat('a', 32).'.pdf', 'cover_letter' => 'I would like to join the team.',
    ]);
}

beforeEach(function (): void {
    $this->withoutVite();
    hr1RecruitmentTables();
});

it('shows only department requests to scoped users and blocks users without recruitment access', function (): void {
    $requester = hr1RecruitmentUser('requester', 'd1', ['recruitment.requisition.create' => 'department']);
    hr1RecruitmentRequest('mine', 'requester');
    hr1RecruitmentRequest('other-department', 'elsewhere', 'd2');

    $this->actingAs($requester)->get('/hr1/recruitment/requisitions')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/recruitment/requisitions')
            ->has('requisitions', 1)
            ->where('requisitions.0.requisition_id', 'mine')
            ->where('canCreate', true)
            ->where('myDepartment', 'Human Resources'));

    $viewer = hr1RecruitmentUser('viewer', 'd1', []);
    $this->actingAs($viewer)->get('/hr1/recruitment/requisitions')->assertForbidden();
});

it('keeps requisition approval, posting, and status changes in the same workflow', function (): void {
    DB::table('fin_budgets')->insert([
        'fiscal_year' => (int) now()->format('Y'),
        'department_id' => 'd1',
        'account_code' => '5100',
        'amount' => 1000000,
    ]);
    $requester = hr1RecruitmentUser('requester', 'd1', [
        'recruitment.requisition.create' => 'department',
        'recruitment.requisition.approve' => 'department',
    ]);
    $approver = hr1RecruitmentUser('approver', 'd1', [
        'recruitment.requisition.approve' => 'department',
        'recruitment.job.manage' => 'all',
    ]);

    $this->actingAs($requester)->post('/hr1/recruitment/requisitions', [
        'position_id' => 'pos-1',
        'slots' => 1,
        'salary_min' => 30000,
        'salary_max' => 30000,
        'reason' => 'New',
        'needed_by' => now()->toDateString(),
        'justification' => 'Cover the new evening shift.',
    ])->assertRedirect();

    $requisition = DB::table('job_requisitions')->first();
    expect($requisition)->not->toBeNull()
        ->and($requisition->department_id)->toBe('d1')
        ->and($requisition->status)->toBe('Pending');
    expect(DB::table('notifications')->where('recipient_id', 'approver')->where('source_id', $requisition->requisition_id)->exists())->toBeTrue();
    expect(DB::table('user_audit_logs')->where('action', 'hr1.requisition.create')->exists())->toBeTrue();

    $this->from('/hr1/recruitment/requisitions')
        ->post('/hr1/recruitment/requisitions/'.$requisition->requisition_id.'/review', [
            'decision' => 'approve',
        ])
        ->assertRedirect()
        ->assertSessionHas('danger', 'You cannot approve your own request. Another approver must review it.');
    expect(DB::table('job_requisitions')->where('requisition_id', $requisition->requisition_id)->value('status'))->toBe('Pending');

    $this->actingAs($approver)->from('/hr1/recruitment/postings')->post('/hr1/recruitment/postings', [
        'requisition_id' => $requisition->requisition_id,
        'title' => 'Recruitment Officer',
        'description' => 'Support hiring and candidate coordination.',
        'qualifications' => 'Relevant experience.',
        'opens_at' => now()->toDateString(),
        'closes_at' => now()->addDays(30)->toDateString(),
        'publish' => '0',
    ])->assertRedirect()
        ->assertSessionHas('danger', 'Choose an approved manpower request.');

    $this->from('/hr1/recruitment/requisitions')
        ->post('/hr1/recruitment/requisitions/'.$requisition->requisition_id.'/review', [
            'decision' => 'approve',
            'note' => 'Within the department budget.',
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Request Approved.');
    expect(DB::table('job_requisitions')->where('requisition_id', $requisition->requisition_id)->value('status'))->toBe('Approved');

    $this->from('/hr1/recruitment/postings')->post('/hr1/recruitment/postings', [
        'requisition_id' => $requisition->requisition_id,
        'title' => 'Recruitment Officer',
        'description' => 'Support hiring and candidate coordination.',
        'qualifications' => 'Relevant experience.',
        'screening_questions' => "Do you have a degree? | yes/no | Yes\nYears of experience",
        'opens_at' => now()->toDateString(),
        'closes_at' => now()->addDays(30)->toDateString(),
        'location' => 'Manila',
        'show_salary' => '1',
        'publish' => '0',
    ])->assertRedirect()
        ->assertSessionHas('success', 'Draft saved. Publish it when ready.');

    $posting = DB::table('job_postings')->first();
    expect($posting)->not->toBeNull()
        ->and($posting->status)->toBe('Draft')
        ->and(json_decode($posting->screening_questions, true))->toBe([
            ['q' => 'Do you have a degree?', 'type' => 'yesno', 'knockout' => 'Yes'],
            ['q' => 'Years of experience', 'type' => 'text', 'knockout' => null],
        ]);

    $this->actingAs($approver)->get('/hr1/recruitment/postings')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/recruitment/postings')->has('postings', 1));

    $this->post('/hr1/recruitment/postings/'.$posting->posting_id.'/transition', ['action' => 'publish'])->assertRedirect();
    expect(DB::table('job_postings')->where('posting_id', $posting->posting_id)->value('status'))->toBe('Published');
    $this->post('/hr1/recruitment/postings/'.$posting->posting_id.'/transition', ['action' => 'close'])->assertRedirect();
    expect(DB::table('job_postings')->where('posting_id', $posting->posting_id)->value('status'))->toBe('Closed');
    expect(DB::table('user_audit_logs')->where('action', 'hr1.requisition.approve')->exists())->toBeTrue()
        ->and(DB::table('user_audit_logs')->where('action', 'hr1.posting.publish')->exists())->toBeTrue()
        ->and(DB::table('user_audit_logs')->where('action', 'hr1.posting.close')->exists())->toBeTrue();
});

it('requires a budget reason and fresh identity confirmation for an over-budget approval', function (): void {
    $approver = hr1RecruitmentUser('approver', 'd1', [
        'recruitment.requisition.approve' => 'department',
        'budget.override' => 'all',
    ]);
    hr1RecruitmentRequest('over-budget', 'requester', 'd1', 100000);
    DB::table('job_requisitions')->where('requisition_id', 'over-budget')->update(['slots' => 2]);

    $this->actingAs($approver)->from('/hr1/recruitment/requisitions')
        ->post('/hr1/recruitment/requisitions/over-budget/review', ['decision' => 'approve'])
        ->assertSessionHas('danger', fn (string $message): bool => str_contains($message, 'Over the FIN salaries budget'));

    $this->from('/hr1/recruitment/requisitions')
        ->post('/hr1/recruitment/requisitions/over-budget/review', [
            'decision' => 'approve',
            'budget_reason' => 'Urgent staffing need',
        ])
        ->assertSessionHas('danger', 'Confirm your identity before you approve this request over budget.');
    expect(DB::table('job_requisitions')->where('requisition_id', 'over-budget')->value('status'))->toBe('Pending');

    $this->from('/hr1/recruitment/requisitions')
        ->post('/hr1/recruitment/requisitions/over-budget/review-over-budget', [
            'decision' => 'approve',
            'budget_reason' => 'Urgent staffing need',
        ])
        ->assertRedirect(route('shared.user.step-up.create', [
            'purpose' => 'approve this request over budget',
            'intended' => '/hr1/recruitment/requisitions',
        ]));

    $this->withSession(['step_up_until' => time() + 300])
        ->post('/hr1/recruitment/requisitions/over-budget/review-over-budget', [
            'decision' => 'approve',
            'budget_reason' => 'Urgent staffing need',
        ])
        ->assertSessionHas('success', 'Request Approved.');

    expect(DB::table('job_requisitions')->where('requisition_id', 'over-budget')->value('status'))->toBe('Approved')
        ->and(DB::table('fin_budget_overrides')->where('source_id', 'over-budget')->value('reason'))->toBe('Urgent staffing need')
        ->and(DB::table('user_audit_logs')->where('action', 'fin.budget.override')->exists())->toBeTrue();
});
it('filters the applicant pipeline by posting, search, and department or interviewer scope', function (): void {
    $manager = hr1RecruitmentUser('pipeline-manager', 'd1', ['recruitment.application.view' => 'department']);
    $interviewer = hr1RecruitmentUser('pipeline-interviewer', 'd2', ['recruitment.application.view' => 'own']);

    hr1RecruitmentRequest('pipeline-req-1', 'requester', 'd1');
    hr1RecruitmentRequest('pipeline-req-2', 'requester', 'd2');
    DB::table('job_requisitions')->whereIn('requisition_id', ['pipeline-req-1', 'pipeline-req-2'])->update(['status' => 'Approved']);
    DB::table('job_postings')->insert([
        [
            'posting_id' => 'pipeline-post-1', 'requisition_id' => 'pipeline-req-1', 'title' => 'HR Officer',
            'description' => 'Description', 'qualifications' => 'Experience', 'opens_at' => now()->toDateString(),
            'status' => 'Published', 'created_by' => 'pipeline-manager',
        ],
        [
            'posting_id' => 'pipeline-post-2', 'requisition_id' => 'pipeline-req-2', 'title' => 'Finance Officer',
            'description' => 'Description', 'qualifications' => 'Experience', 'opens_at' => now()->toDateString(),
            'status' => 'Published', 'created_by' => 'pipeline-manager',
        ],
    ]);
    DB::table('applicants')->insert([
        ['applicant_id' => 'applicant-1', 'first_name' => 'Ana', 'last_name' => 'Santos', 'email' => 'ana@example.test'],
        ['applicant_id' => 'applicant-2', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@example.test'],
        ['applicant_id' => 'applicant-3', 'first_name' => 'Cara', 'last_name' => 'Reyes', 'email' => 'cara@example.test'],
    ]);
    DB::table('applications')->insert([
        [
            'application_id' => 'application-1', 'applicant_id' => 'applicant-1', 'posting_id' => 'pipeline-post-1',
            'reference_no' => 'APP-001', 'stage' => 'New', 'answers' => json_encode(['knockout_flags' => ['degree']]),
        ],
        [
            'application_id' => 'application-2', 'applicant_id' => 'applicant-2', 'posting_id' => 'pipeline-post-2',
            'reference_no' => 'APP-002', 'stage' => 'Rejected', 'answers' => json_encode([]),
        ],
        [
            'application_id' => 'application-3', 'applicant_id' => 'applicant-3', 'posting_id' => 'pipeline-post-2',
            'reference_no' => 'APP-003', 'stage' => 'Interview', 'answers' => json_encode([]),
        ],
    ]);
    DB::table('interviews')->insert(['interview_id' => 'interview-3', 'application_id' => 'application-3']);
    DB::table('interview_panel')->insert([
        ['interview_id' => 'interview-3', 'employee_id' => 'employee-pipeline-interviewer'],
        ['interview_id' => 'interview-3', 'employee_id' => 'employee-pipeline-manager'],
    ]);

    $this->actingAs($manager)->get('/hr1/applicants/pipeline?posting=pipeline-post-1&q=APP-001')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/applicants/pipeline')
            ->where('scope', 'department')
            ->where('showClosed', false)
            ->where('total', 1)
            ->has('byStage.New', 1)
            ->where('byStage.New.0.application_id', 'application-1')
            ->where('byStage.New.0.has_knockout_flags', true)
            ->has('byStage.Screening', 0));

    $this->get('/hr1/applicants/pipeline?q=APP-003&closed=1')
        ->assertInertia(fn ($page) => $page->where('showClosed', true)
            ->has('byStage.Interview', 1)
            ->where('byStage.Interview.0.application_id', 'application-3')
            ->has('byStage.Rejected', 0));

    $this->actingAs($interviewer)->get('/hr1/applicants/pipeline')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('scope', 'own')
            ->has('byStage.Interview', 1)
            ->where('byStage.Interview.0.application_id', 'application-3')
            ->has('byStage.New', 0));

    $viewer = hr1RecruitmentUser('pipeline-viewer', 'd1', []);
    $this->actingAs($viewer)->get('/hr1/applicants/pipeline')->assertForbidden();
});

it('shows an application, records stage changes, and schedules assigned interviews', function (): void {
    $manager = hr1RecruitmentUser('app-manager', 'd1', [
        'recruitment.application.view' => 'department',
        'recruitment.application.move' => 'department',
        'recruitment.interview.schedule' => 'department',
    ]);
    $interviewer = hr1RecruitmentUser('app-interviewer', 'd2', ['recruitment.application.view' => 'own']);
    $unassigned = hr1RecruitmentUser('app-unassigned', 'd2', ['recruitment.application.view' => 'own']);
    hr1RecruitmentApplication('application-detail');

    $this->actingAs($manager)->get('/hr1/applicants/application?id=application-detail')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/applicants/application')
            ->where('application.reference_no', 'APP-application-detail')
            ->where('application.email', 'ari@example.test')
            ->where('answers.answers.Years of experience', '5')
            ->where('closed', false)
            ->has('interviews', 0));

    $this->from('/hr1/applicants/application?id=application-detail')->post('/hr1/applicants/application/actions', [
        'application_id' => 'application-detail', 'action' => 'move', 'stage' => 'Assessment',
        'assessment_score' => '82.5', 'note' => 'Passed initial screening.',
    ])->assertRedirect()->assertSessionHas('success', 'Moved to Assessment.');
    expect(DB::table('applications')->where('application_id', 'application-detail')->value('stage'))->toBe('Assessment')
        ->and((float) DB::table('applications')->where('application_id', 'application-detail')->value('assessment_score'))->toBe(82.5)
        ->and(DB::table('application_stage_history')->where('application_id', 'application-detail')->value('note'))->toBe('Passed initial screening.');

    $this->from('/hr1/applicants/application?id=application-detail')->post('/hr1/applicants/application/actions', [
        'application_id' => 'application-detail', 'action' => 'schedule_interview',
        'scheduled_at' => now()->addDays(2)->setTime(10, 30)->format('Y-m-d\\TH:i'),
        'round' => 'Technical', 'mode' => 'Online', 'location' => 'Video call',
        'panel' => ['employee-app-interviewer'],
    ])->assertRedirect()->assertSessionHas('success', 'Interview scheduled. The panel was notified, and the applicant sees it on the careers portal.');

    $interview = DB::table('interviews')->where('application_id', 'application-detail')->first();
    expect($interview)->not->toBeNull()
        ->and($interview->round)->toBe('Technical')
        ->and($interview->mode)->toBe('Online')
        ->and(DB::table('applications')->where('application_id', 'application-detail')->value('stage'))->toBe('Interview')
        ->and(DB::table('interview_panel')->where('interview_id', $interview->interview_id)->where('employee_id', 'employee-app-interviewer')->exists())->toBeTrue()
        ->and(DB::table('notifications')->where('recipient_id', 'app-interviewer')->where('source_id', $interview->interview_id)->exists())->toBeTrue();

    $this->actingAs($interviewer)->get('/hr1/applicants/application?id=application-detail')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('panelOnly', true)
            ->where('application.reference_no', 'APP-application-detail')
            ->has('interviews', 1));
    $this->actingAs($unassigned)->get('/hr1/applicants/application?id=application-detail')->assertForbidden();
});

it('limits interview scorecards to assigned panelists and completes an interview after every score', function (): void {
    $first = hr1RecruitmentUser('score-first', 'd1', ['recruitment.interview.feedback' => 'own']);
    $second = hr1RecruitmentUser('score-second', 'd2', ['recruitment.interview.feedback' => 'own']);
    $stranger = hr1RecruitmentUser('score-stranger', 'd2', ['recruitment.interview.feedback' => 'own']);
    hr1RecruitmentApplication('scorecard-application');
    DB::table('interviews')->insert([
        'interview_id' => 'scorecard-interview', 'application_id' => 'scorecard-application',
        'round' => 'Initial', 'scheduled_at' => now()->addDays(1)->format('Y-m-d H:i:s'),
        'mode' => 'Online', 'status' => 'Scheduled', 'created_by' => 'score-first',
    ]);
    DB::table('interview_panel')->insert([
        ['interview_id' => 'scorecard-interview', 'employee_id' => 'employee-score-first'],
        ['interview_id' => 'scorecard-interview', 'employee_id' => 'employee-score-second'],
    ]);

    $this->actingAs($first)->get('/hr1/applicants/interviews')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/applicants/interviews')
            ->where('canScore', true)
            ->where('canSchedule', false)
            ->has('mine', 1)
            ->where('mine.0.interview_id', 'scorecard-interview')
            ->has('scheduled', 0));

    $this->actingAs($stranger)->from('/hr1/applicants/interviews')->post('/hr1/applicants/interviews/scorecards', [
        'interview_id' => 'scorecard-interview', 'score' => 1, 'recommendation' => 'Reject', 'comments' => 'Not assigned.',
    ])->assertRedirect()->assertSessionHas('danger', 'You are not on this interview panel.');
    expect(DB::table('interview_panel')->where('interview_id', 'scorecard-interview')->where('employee_id', 'employee-score-stranger')->exists())->toBeFalse();

    $this->actingAs($first)->from('/hr1/applicants/interviews')->post('/hr1/applicants/interviews/scorecards', [
        'interview_id' => 'scorecard-interview', 'score' => 5, 'recommendation' => 'Hire', 'comments' => 'Strong practical answers.',
    ])->assertRedirect()->assertSessionHas('success', 'Scorecard submitted.');
    expect(DB::table('interviews')->where('interview_id', 'scorecard-interview')->value('status'))->toBe('Scheduled');

    $this->actingAs($second)->post('/hr1/applicants/interviews/scorecards', [
        'interview_id' => 'scorecard-interview', 'score' => 4, 'recommendation' => 'Hold', 'comments' => '',
    ])->assertRedirect()->assertSessionHas('success', 'Scorecard submitted.');
    expect(DB::table('interviews')->where('interview_id', 'scorecard-interview')->value('status'))->toBe('Done')
        ->and(DB::table('interview_panel')->where('interview_id', 'scorecard-interview')->whereNotNull('submitted_at')->count())->toBe(2);
});

it('shows schedulers only interviews in their department or panel scope from the last 30 days', function (): void {
    $scheduler = hr1RecruitmentUser('schedule-viewer', 'd1', ['recruitment.interview.schedule' => 'department']);
    hr1RecruitmentApplication('schedule-visible', 'd1');
    hr1RecruitmentApplication('schedule-hidden', 'd2');
    DB::table('interviews')->insert([
        [
            'interview_id' => 'schedule-visible-interview', 'application_id' => 'schedule-visible',
            'round' => 'Initial', 'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'), 'mode' => 'Onsite', 'status' => 'Scheduled',
        ],
        [
            'interview_id' => 'schedule-hidden-interview', 'application_id' => 'schedule-hidden',
            'round' => 'Technical', 'scheduled_at' => now()->addDays(3)->format('Y-m-d H:i:s'), 'mode' => 'Online', 'status' => 'Scheduled',
        ],
    ]);

    $this->actingAs($scheduler)->get('/hr1/applicants/interviews')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canSchedule', true)
            ->where('canScore', false)
            ->has('scheduled', 1)
            ->where('scheduled.0.interview_id', 'schedule-visible-interview'));
});

it('prepares an offer, records the stage, and prevents its creator from approving it', function (): void {
    $recruiter = hr1RecruitmentUser('offer-recruiter', 'd1', [
        'recruitment.application.view' => 'department',
        'recruitment.offer.create' => 'department',
        'recruitment.offer.approve' => 'department',
    ]);
    hr1RecruitmentApplication('offer-application');

    $this->actingAs($recruiter)->get('/hr1/applicants/application?id=offer-application')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/applicants/application')
            ->where('canCreateOffer', true)
            ->where('activeOffer', null)
            ->has('offers', 0));

    $this->from('/hr1/applicants/application?id=offer-application')->post('/hr1/applicants/application/actions', [
        'application_id' => 'offer-application',
        'action' => 'create_offer',
        'position_id' => 'pos-1',
        'contract_type_id' => 'ct-1',
        'salary_amount' => '35000',
        'start_date' => now()->addDays(14)->toDateString(),
        'expires_at' => now()->addDays(7)->toDateString(),
        'notes' => 'Please review the offer details.',
    ])->assertRedirect()->assertSessionHas('success');

    $offer = DB::table('job_offers')->where('application_id', 'offer-application')->first();
    expect($offer)->not->toBeNull()
        ->and($offer->status)->toBe('Pending Approval')
        ->and($offer->created_by)->toBe('offer-recruiter')
        ->and(DB::table('applications')->where('application_id', 'offer-application')->value('stage'))->toBe('Offer')
        ->and(DB::table('application_stage_history')->where('application_id', 'offer-application')->count())->toBe(1)
        ->and(DB::table('application_stage_history')->where('application_id', 'offer-application')->value('from_stage'))->toBe('New');

    $this->from('/hr1/applicants/application?id=offer-application')->post('/hr1/applicants/application/actions', [
        'application_id' => 'offer-application',
        'action' => 'approve_offer',
        'offer_id' => $offer->offer_id,
    ])->assertRedirect()->assertSessionHas('danger', 'You prepared this offer, so someone else must approve it.');
    expect(DB::table('job_offers')->where('offer_id', $offer->offer_id)->value('status'))->toBe('Pending Approval');
});

it('lets a different authorized person approve and send an offer', function (): void {
    $recruiter = hr1RecruitmentUser('offer-creator', 'd1', [
        'recruitment.application.view' => 'department',
        'recruitment.offer.create' => 'department',
    ]);
    $approver = hr1RecruitmentUser('offer-approver', 'd1', [
        'recruitment.application.view' => 'department',
        'recruitment.offer.approve' => 'department',
    ]);
    hr1RecruitmentApplication('offer-approval-app');
    Queue::fake([SendGuestEmail::class]);

    $this->actingAs($recruiter)->post('/hr1/applicants/application/actions', [
        'application_id' => 'offer-approval-app',
        'action' => 'create_offer',
        'position_id' => 'pos-1',
        'contract_type_id' => 'ct-1',
        'salary_amount' => '42000',
        'start_date' => now()->addDays(14)->toDateString(),
        'expires_at' => now()->addDays(7)->toDateString(),
        'notes' => '',
    ])->assertRedirect()->assertSessionHas('success');
    $offerId = DB::table('job_offers')->where('application_id', 'offer-approval-app')->value('offer_id');

    $this->actingAs($approver)->from('/hr1/applicants/application?id=offer-approval-app')->post('/hr1/applicants/application/actions', [
        'application_id' => 'offer-approval-app',
        'action' => 'approve_offer',
        'offer_id' => $offerId,
    ])->assertRedirect()->assertSessionHas('success', 'Offer approved and sent to the applicant.');
    // The email waits for the queue worker. When it cannot be sent, the recruiter hears of it.
    Queue::assertPushed(SendGuestEmail::class, function (SendGuestEmail $email) use ($offerId): bool {
        $email->failed(new RuntimeException('Mail server is down'));

        return $email->subject === 'You have a job offer from ATIERA' && str_contains($email->html, 'Review and answer your offer')
            && str_starts_with((string) $email->text, 'Congratulations! Review your job offer at http') && $email->ifNotSent->sourceId === $offerId;
    });
    expect(DB::table('notifications')->where('title', 'Job offer email not sent')->pluck('recipient_id')->all())->toBe(['offer-creator']);

    expect(DB::table('job_offers')->where('offer_id', $offerId)->value('status'))->toBe('Sent')
        ->and(DB::table('job_offers')->where('offer_id', $offerId)->value('approved_by'))->toBe('offer-approver')
        ->and(DB::table('application_stage_history')->where('application_id', 'offer-approval-app')->count())->toBe(2)
        ->and(DB::table('application_stage_history')->where('application_id', 'offer-approval-app')->where('note', 'Offer approved and sent to the applicant')->exists())->toBeTrue();
});

it('filters offers by department and status for the offers list', function (): void {
    $reviewer = hr1RecruitmentUser('offer-list-reviewer', 'd1', ['recruitment.offer.approve' => 'department']);
    hr1RecruitmentApplication('offer-list-visible', 'd1');
    hr1RecruitmentApplication('offer-list-hidden', 'd2');
    DB::table('job_offers')->insert([
        [
            'offer_id' => 'offer-list-1', 'application_id' => 'offer-list-visible',
            'position_id' => 'pos-1', 'contract_type_id' => 'ct-1', 'salary_amount' => 35000,
            'start_date' => now()->addDays(14)->toDateString(), 'expires_at' => now()->addDays(7)->toDateString(),
            'status' => 'Pending Approval', 'created_by' => 'offer-creator',
        ],
        [
            'offer_id' => 'offer-list-2', 'application_id' => 'offer-list-hidden',
            'position_id' => 'pos-2', 'contract_type_id' => 'ct-1', 'salary_amount' => 40000,
            'start_date' => now()->addDays(14)->toDateString(), 'expires_at' => now()->addDays(7)->toDateString(),
            'status' => 'Pending Approval', 'created_by' => 'offer-creator',
        ],
    ]);

    $this->actingAs($reviewer)->get('/hr1/applicants/offers?status=Pending%20Approval')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/applicants/offers')
            ->where('status', 'Pending Approval')
            ->has('offers', 1)
            ->where('offers.0.offer_id', 'offer-list-1')
            ->where('offers.0.can_review', true));

    $this->get('/hr1/applicants/offers?status=Sent')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('status', 'Sent')->has('offers', 0));
});

it('lists pre-employment requirements by status and excludes rejected applications', function (): void {
    $reviewer = hr1RecruitmentUser('requirements-reviewer', 'd1', ['onboarding.document.verify' => 'all']);
    hr1RecruitmentApplication('requirement-visible', 'd1', 'Offer');
    hr1RecruitmentApplication('requirement-hidden', 'd2', 'Rejected');
    DB::table('applicant_documents')->insert([
        [
            'document_id' => 'requirement-doc-visible', 'application_id' => 'requirement-visible',
            'doc_type' => 'NBI', 'file_path' => 'applicants/private/nbi.pdf', 'id_number' => 'NBI-123',
            'status' => 'Submitted', 'updated_at' => now(),
        ],
        [
            'document_id' => 'requirement-doc-hidden', 'application_id' => 'requirement-hidden',
            'doc_type' => 'SSS', 'file_path' => 'applicants/private/sss.pdf', 'id_number' => null, 'status' => 'Submitted',
            'updated_at' => now(),
        ],
    ]);

    $this->actingAs($reviewer)->get('/hr1/onboarding/requirements?status=Submitted')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/onboarding/requirements')
            ->where('status', 'Submitted')
            ->where('counts.Submitted', 1)
            ->has('documents', 1)
            ->where('documents.0.document_id', 'requirement-doc-visible')
            ->where('documents.0.document_label', 'NBI clearance')
            ->where('documents.0.id_number', 'NBI-123'));

    $this->get('/hr1/onboarding/requirements?status=unknown')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('status', 'Submitted')->has('documents', 1));
});

it('enforces document review rules and records the reviewing user', function (): void {
    $reviewer = hr1RecruitmentUser('requirements-reviewer', 'd1', ['onboarding.document.verify' => 'all']);
    hr1RecruitmentApplication('requirement-review-app', 'd1', 'Offer');
    DB::table('applicant_documents')->insert([
        [
            'document_id' => 'requirement-with-file', 'application_id' => 'requirement-review-app',
            'doc_type' => 'NBI', 'file_path' => 'applicants/private/nbi.pdf',
            'status' => 'Submitted', 'updated_at' => now(),
        ],
        [
            'document_id' => 'requirement-no-file', 'application_id' => 'requirement-review-app',
            'doc_type' => 'Medical', 'file_path' => null,
            'status' => 'Pending', 'updated_at' => now(),
        ],
    ]);

    $this->actingAs($reviewer)->from('/hr1/onboarding/requirements?status=Submitted')->post('/hr1/onboarding/requirements/review', [
        'document_id' => 'requirement-with-file', 'decision' => 'reject', 'remarks' => '',
    ])->assertRedirect()->assertSessionHas('danger', 'Tell the applicant what to fix when rejecting a document.');

    $this->from('/hr1/onboarding/requirements?status=Pending')->post('/hr1/onboarding/requirements/review', [
        'document_id' => 'requirement-no-file', 'decision' => 'verify',
    ])->assertRedirect()->assertSessionHas('danger', 'Nothing was uploaded yet. Waive it or wait for the applicant.');

    $this->from('/hr1/onboarding/requirements?status=Submitted')->post('/hr1/onboarding/requirements/review', [
        'document_id' => 'requirement-with-file', 'decision' => 'verify', 'remarks' => 'File checked.',
    ])->assertRedirect()->assertSessionHas('success', 'Document marked Verified.');
    expect(DB::table('applicant_documents')->where('document_id', 'requirement-with-file')->value('status'))->toBe('Verified')
        ->and(DB::table('applicant_documents')->where('document_id', 'requirement-with-file')->value('verified_by'))->toBe('requirements-reviewer')
        ->and(DB::table('applicant_documents')->where('document_id', 'requirement-with-file')->value('remarks'))->toBe('File checked.');

    $this->from('/hr1/onboarding/requirements?status=Pending')->post('/hr1/onboarding/requirements/review', [
        'document_id' => 'requirement-no-file', 'decision' => 'waive', 'remarks' => 'Applicant will provide this later.',
    ])->assertRedirect()->assertSessionHas('success', 'Document marked Waived.');
    expect(DB::table('applicant_documents')->where('document_id', 'requirement-no-file')->value('status'))->toBe('Waived');
});

function hr1RecruitmentAcceptedOffer(string $applicationId, string $status = 'Accepted'): void
{
    DB::table('job_offers')->insert([
        'offer_id' => 'offer-'.$applicationId,
        'application_id' => $applicationId,
        'position_id' => 'pos-1',
        'contract_type_id' => 'ct-1',
        'salary_amount' => 32000,
        'start_date' => '2026-12-20',
        'expires_at' => '2026-12-15',
        'status' => $status,
        'created_by' => 'offer-preparer',
    ]);
}

function hr1RecruitmentRequiredDocuments(string $applicationId, string $photoStatus = 'Verified'): void
{
    foreach (HireService::REQUIRED_DOCUMENTS as $type => $label) {
        $file = $type === 'Photo' && $photoStatus === 'Waived' ? null : 'applicants/private/'.strtolower($type).'.pdf';
        DB::table('applicant_documents')->insert([
            'document_id' => 'doc-'.$applicationId.'-'.$type,
            'application_id' => $applicationId,
            'doc_type' => $type,
            'file_path' => $file,
            'id_number' => $type === 'SSS' ? 'SSS-123456' : null,
            'status' => $type === 'Photo' ? $photoStatus : 'Verified',
        ]);
    }
}

it('blocks hiring until an accepted offer and every required document is complete', function (): void {
    $recruiter = hr1RecruitmentUser('hire-gate', 'd1', [
        'recruitment.application.view' => 'all',
        'recruitment.hire' => 'all',
    ]);
    hr1RecruitmentApplication('hire-gated-app', 'd1', 'Offer');

    $this->actingAs($recruiter)->get('/hr1/applicants/application?id=hire-gated-app')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('canHire', true)
            ->where('hireStatus.offer_accepted', false)
            ->where('hireStatus.ready', false)
            ->has('hireStatus.missing_requirements', 8));

    $this->post('/hr1/applicants/application/actions', [
        'application_id' => 'hire-gated-app', 'action' => 'hire',
    ])->assertRedirect()
        ->assertSessionHas('danger', 'The applicant has not accepted a job offer yet.');

    hr1RecruitmentAcceptedOffer('hire-gated-app');
    hr1RecruitmentRequiredDocuments('hire-gated-app');
    DB::table('applicant_documents')
        ->where('application_id', 'hire-gated-app')
        ->where('doc_type', 'Photo')
        ->update(['status' => 'Pending']);

    $this->get('/hr1/applicants/application?id=hire-gated-app')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('hireStatus.offer_accepted', true)
            ->where('hireStatus.ready', false)
            ->where('hireStatus.missing_requirements', ['2x2 ID photo']));

    $this->post('/hr1/applicants/application/actions', [
        'application_id' => 'hire-gated-app', 'action' => 'hire',
    ])->assertRedirect()
        ->assertSessionHas('danger', 'Requirements not complete: 2x2 ID photo. Verify or waive each one first.');

    expect(DB::table('employees')->where('employee_code', 'like', 'EMP%')->count())->toBe(0)
        ->and(DB::table('applications')->where('application_id', 'hire-gated-app')->value('stage'))->toBe('Offer');
});

it('hires in one transaction, builds the employee setup, and safely accepts a retry', function (): void {
    Mail::fake();
    Queue::fake([SendGuestEmail::class]);
    config(['atiera.data_key' => 'base64:'.base64_encode(str_repeat('k', 32))]);
    $recruiter = hr1RecruitmentUser('hire-recruiter', 'd1', [
        'recruitment.application.view' => 'all',
        'recruitment.hire' => 'all',
    ]);
    hr1RecruitmentApplication('hire-complete-app', 'd1', 'Offer');
    hr1RecruitmentAcceptedOffer('hire-complete-app');
    hr1RecruitmentRequiredDocuments('hire-complete-app', 'Waived');

    DB::table('leave_types')->insert([
        ['leave_name' => 'Annual leave', 'max_days_per_year' => 12, 'gender' => 'Both', 'balance_rule' => 'yearly', 'min_service_months' => 0],
        ['leave_name' => 'Maternity leave', 'max_days_per_year' => 105, 'gender' => 'Female', 'balance_rule' => 'per_event', 'min_service_months' => 0],
        ['leave_name' => 'Solo parent leave', 'max_days_per_year' => 7, 'gender' => 'Both', 'balance_rule' => 'yearly', 'min_service_months' => 6],
    ]);
    $templates = [];
    for ($i = 1; $i <= 10; $i++) {
        $templates[] = [
            'template_id' => 'hire-template-'.$i,
            'title' => 'Onboarding item '.$i,
            'owner_area' => $i % 2 === 0 ? 'HR2' : 'HR1',
            'days_after_hire' => $i,
            'department_id' => $i <= 5 ? '' : 'd1',
            'sort_order' => $i,
            'is_active' => true,
        ];
    }
    $templates[] = [
        'template_id' => 'hire-template-other',
        'title' => 'Other department task',
        'owner_area' => 'Department',
        'days_after_hire' => 1,
        'department_id' => 'd2',
        'sort_order' => 11,
        'is_active' => true,
    ];
    $templates[] = [
        'template_id' => 'hire-template-inactive',
        'title' => 'Inactive task',
        'owner_area' => 'IT',
        'days_after_hire' => 1,
        'department_id' => '',
        'sort_order' => 12,
        'is_active' => false,
    ];
    DB::table('onboarding_templates')->insert($templates);
    DB::table('courses')->insert([
        ['course_id' => 'mandatory-published', 'title' => 'Safety', 'is_mandatory' => true, 'status' => 'Published'],
        ['course_id' => 'mandatory-draft', 'title' => 'Draft', 'is_mandatory' => true, 'status' => 'Draft'],
        ['course_id' => 'optional-published', 'title' => 'Optional', 'is_mandatory' => false, 'status' => 'Published'],
    ]);

    $this->actingAs($recruiter)->get('/hr1/applicants/application?id=hire-complete-app')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('hireStatus.ready', true));

    $this->post('/hr1/applicants/application/actions', [
        'application_id' => 'hire-complete-app', 'action' => 'hire',
    ])->assertRedirect('/hr1/onboarding/tasks.php?employee='.DB::table('applications')
        ->where('application_id', 'hire-complete-app')
        ->value('employee_id'))
        ->assertSessionHas('success');

    $application = DB::table('applications')->where('application_id', 'hire-complete-app')->first();
    $employee = DB::table('employees')->where('employee_id', $application->employee_id)->first();
    $user = DB::table('users')->where('user_id', $employee->user_id)->first();
    $storedSss = DB::table('employee_government_ids')->where('employee_id', $employee->employee_id)->value('sss_no');
    $crypto = app(FieldCrypto::class);

    expect($application->stage)->toBe('Hired')
        ->and($employee->employee_code)->toStartWith('EMP'.now()->format('Y'))
        ->and($employee->position_id)->toBe('pos-1')
        ->and((float) $employee->salary_amount)->toBe(32000.0)
        ->and($user->email)->toBe('ari@example.test')
        ->and(DB::table('user_roles')->where('user_id', $user->user_id)->where('role_id', 'role-employee')->exists())->toBeTrue()
        ->and($crypto->isEncrypted($storedSss))->toBeTrue()
        ->and($crypto->decrypt($storedSss))->toBe('SSS-123456')
        ->and(DB::table('employee_documents')->where('employee_id', $employee->employee_id)->count())->toBe(8)
        ->and(DB::table('employee_leave_balance')->where('employee_id', $employee->employee_id)->count())->toBe(1)
        ->and((float) DB::table('employee_leave_balance')->where('employee_id', $employee->employee_id)->value('total_days'))->toBe(12.0)
        ->and(DB::table('onboarding_tasks')->where('employee_id', $employee->employee_id)->count())->toBe(10)
        ->and(DB::table('onboarding_tasks')->where('template_id', 'hire-template-1')->value('due_date'))->toBe('2026-12-21')
        ->and(DB::table('course_enrollments')->where('employee_id', $employee->employee_id)->count())->toBe(1)
        ->and(DB::table('course_enrollments')->where('employee_id', $employee->employee_id)->value('course_id'))->toBe('mandatory-published')
        ->and(DB::table('probation_reviews')->where('employee_id', $employee->employee_id)->pluck('review_month')->map(fn ($month) => (int) $month)->all())->toBe([3, 5])
        ->and(DB::table('employee_job_history')->where('employee_id', $employee->employee_id)->value('change_type'))->toBe('Hire')
        ->and(DB::table('user_audit_logs')->where('action', 'hr1.hire')->exists())->toBeTrue()
        ->and(DB::table('application_stage_history')->where('application_id', 'hire-complete-app')->where('to_stage', 'Hired')->value('from_stage'))->toBe('Offer')
        ->and(DB::table('job_postings')->where('posting_id', 'post-hire-complete-app')->value('status'))->toBe('Filled')
        ->and(DB::table('password_resets')->where('user_id', $user->user_id)->count())->toBe(1)
        ->and(strlen((string) DB::table('password_resets')->where('user_id', $user->user_id)->value('token')))->toBe(64);
    Queue::assertPushed(SendGuestEmail::class, fn (SendGuestEmail $email): bool => $email->to === 'ari@example.test' && $email->ifNotSent->sourceId === $employee->employee_id
        && ! str_contains($email->ifNotSent->message, 'token=')
        && preg_match('/token=([a-f0-9]{64})/', $email->html, $link) === 1 && str_contains((string) $email->text, $link[1])
        && hash('sha256', $link[1]) === DB::table('password_resets')->where('user_id', $user->user_id)->value('token'));

    $this->post('/hr1/applicants/application/actions', [
        'application_id' => 'hire-complete-app', 'action' => 'hire',
    ])->assertRedirect('/hr1/onboarding/tasks.php?employee='.$employee->employee_id)
        ->assertSessionHas('info', 'This applicant was already hired.');

    expect(DB::table('users')->where('email', 'ari@example.test')->count())->toBe(1)
        ->and(DB::table('employees')->where('employee_id', $employee->employee_id)->count())->toBe(1)
        ->and(DB::table('onboarding_tasks')->where('employee_id', $employee->employee_id)->count())->toBe(10)
        ->and(DB::table('password_resets')->where('user_id', $user->user_id)->count())->toBe(1);
});

it('requires the hiring permission and rejects an email already used by staff', function (): void {
    $viewer = hr1RecruitmentUser('hire-viewer', 'd1', ['recruitment.application.view' => 'all']);
    hr1RecruitmentApplication('hire-permission-app', 'd1', 'Offer');
    hr1RecruitmentAcceptedOffer('hire-permission-app');
    hr1RecruitmentRequiredDocuments('hire-permission-app');
    $this->actingAs($viewer)->post('/hr1/applicants/application/actions', [
        'application_id' => 'hire-permission-app', 'action' => 'hire',
    ])->assertForbidden();

    $recruiter = hr1RecruitmentUser('hire-email-check', 'd1', [
        'recruitment.application.view' => 'all',
        'recruitment.hire' => 'all',
    ]);
    hr1RecruitmentApplication('hire-duplicate-email-app', 'd1', 'Offer');
    hr1RecruitmentAcceptedOffer('hire-duplicate-email-app');
    hr1RecruitmentRequiredDocuments('hire-duplicate-email-app');
    DB::table('users')->insert([
        'user_id' => 'existing-staff-email',
        'username' => 'existing-staff-email',
        'email' => 'ari@example.test',
        'password_hash' => 'hashed',
        'is_active' => true,
    ]);

    $this->actingAs($recruiter)->post('/hr1/applicants/application/actions', [
        'application_id' => 'hire-duplicate-email-app', 'action' => 'hire',
    ])->assertRedirect()
        ->assertSessionHas('danger', 'A staff account with the email ari@example.test already exists.');

    expect(DB::table('applications')->where('application_id', 'hire-duplicate-email-app')->value('employee_id'))->toBeNull()
        ->and(DB::table('employees')->where('employee_code', 'like', 'EMP%')->count())->toBe(0);
});

it('scopes onboarding lists, completes and reopens tasks, and notifies task owners', function (): void {
    $manager = hr1RecruitmentUser('task-manager', 'd1', [
        'onboarding.task.view' => 'department',
        'onboarding.task.complete' => 'department',
    ]);
    $hr2 = hr1RecruitmentUser('task-hr2', 'd1', ['learning.course.manage' => 'department']);
    $hr1 = hr1RecruitmentUser('task-hr1', 'd1', ['recruitment.hire' => 'department']);
    hr1RecruitmentUser('task-outsider', 'd2', []);
    $newHire = hr1RecruitmentUser('task-newhire', 'd1', []);
    $completedHire = hr1RecruitmentUser('task-completed', 'd1', []);

    DB::table('onboarding_tasks')->insert([
        [
            'task_id' => 'task-open',
            'employee_id' => 'employee-task-newhire',
            'title' => 'Assign government ID',
            'owner_area' => 'HR3',
            'action_url' => '/shared/employee/governmentIds.php',
            'due_date' => now()->subDay()->toDateString(),
            'completed_at' => null,
            'completed_by' => null,
        ],
        [
            'task_id' => 'task-done',
            'employee_id' => 'employee-task-newhire',
            'title' => 'Read handbook',
            'owner_area' => 'HR1',
            'action_url' => null,
            'due_date' => now()->toDateString(),
            'completed_at' => now()->subHour(),
            'completed_by' => $manager->user_id,
        ],
        [
            'task_id' => 'task-outside',
            'employee_id' => 'employee-task-outsider',
            'title' => 'Outside department task',
            'owner_area' => 'HR1',
            'action_url' => null,
            'due_date' => now()->addDay()->toDateString(),
            'completed_at' => null,
            'completed_by' => null,
        ],
        [
            'task_id' => 'task-closed-person',
            'employee_id' => 'employee-task-completed',
            'title' => 'Finished checklist',
            'owner_area' => 'HR1',
            'action_url' => null,
            'due_date' => now()->toDateString(),
            'completed_at' => now()->subHour(),
            'completed_by' => $manager->user_id,
        ],
    ]);

    $this->actingAs($manager)->get('/hr1/onboarding/tasks?employee=employee-task-newhire')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/onboarding/tasks')
            ->where('employee.employee_id', 'employee-task-newhire')
            ->where('canComplete', true)
            ->where('canAdd', true)
            ->has('people', 1)
            ->where('people.0.employee_id', 'employee-task-newhire')
            ->has('tasks', 2)
            ->where('tasks.0.task_id', 'task-open'));

    $this->get('/hr1/onboarding/tasks?all=1')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('showAll', true)->has('people', 2));

    $this->get('/hr1/onboarding/tasks?employee=employee-task-outsider')->assertForbidden();

    $this->post('/hr1/onboarding/tasks/actions', [
        'employee_id' => 'employee-task-newhire',
        'action' => 'add',
        'title' => 'Enroll in safety course',
        'owner_area' => 'HR2',
        'due_date' => now()->addDays(2)->toDateString(),
    ])->assertRedirect()->assertSessionHas('success', 'Task added.');

    $addedTask = DB::table('onboarding_tasks')
        ->where('employee_id', 'employee-task-newhire')
        ->where('title', 'Enroll in safety course')
        ->first();
    expect($addedTask)->not->toBeNull()
        ->and((string) $addedTask->owner_area)->toBe('HR2')
        ->and((string) $addedTask->due_date)->toBe(now()->addDays(2)->toDateString())
        ->and(DB::table('notifications')->where('source_table', 'onboarding_tasks')->where('recipient_id', $hr2->user_id)->exists())->toBeTrue();

    $this->post('/hr1/onboarding/tasks/actions', [
        'employee_id' => 'employee-task-newhire', 'action' => 'complete', 'task_id' => 'task-open',
    ])->assertRedirect()->assertSessionHas('success', 'Task completed.');
    $this->post('/hr1/onboarding/tasks/actions', [
        'employee_id' => 'employee-task-newhire', 'action' => 'complete', 'task_id' => $addedTask->task_id,
    ])->assertRedirect()->assertSessionHas('success', 'Task completed.');

    expect(DB::table('notifications')
        ->where('source_table', 'onboarding_tasks')
        ->where('source_id', 'employee-task-newhire')
        ->where('recipient_id', $hr1->user_id)
        ->where('title', 'Onboarding finished')
        ->exists())->toBeTrue();

    $this->post('/hr1/onboarding/tasks/actions', [
        'employee_id' => 'employee-task-newhire', 'action' => 'reopen', 'task_id' => 'task-open',
    ])->assertRedirect()->assertSessionHas('success', 'Task reopened.');

    expect(DB::table('onboarding_tasks')->where('task_id', 'task-open')->value('completed_at'))->toBeNull()
        ->and(DB::table('onboarding_tasks')->where('task_id', 'task-open')->value('completed_by'))->toBeNull();

    $this->get('/hr1/onboarding/tasks.php?employee=employee-task-newhire&all=1')
        ->assertRedirect('/hr1/onboarding/tasks?employee=employee-task-newhire&all=1');
});

it('manages onboarding templates without changing existing tasks', function (): void {
    $admin = hr1RecruitmentUser('template-admin', 'd1', ['onboarding.template.manage' => 'all']);

    $this->actingAs($admin)->get('/hr1/onboarding/templates')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/onboarding/templates')
            ->has('templates', 0)
            ->has('departments', 2)
            ->where('creating', false));

    $this->post('/hr1/onboarding/templates', [
        'title' => 'Assign first shift',
        'owner_area' => 'HR3',
        'days_after_hire' => 3,
        'department_id' => 'd1',
        'action_url' => '/hr3/shift/assign-shift.php',
        'sort_order' => 20,
        'is_active' => '1',
    ])->assertRedirect('/hr1/onboarding/templates')->assertSessionHas('success');

    $templateId = DB::table('onboarding_templates')->where('title', 'Assign first shift')->value('template_id');
    expect($templateId)->not->toBeNull()
        ->and(DB::table('onboarding_templates')->where('template_id', $templateId)->value('owner_area'))->toBe('HR3')
        ->and(DB::table('onboarding_templates')->where('template_id', $templateId)->value('days_after_hire'))->toBe(3);

    $this->post('/hr1/onboarding/templates', [
        'template_id' => $templateId,
        'title' => 'Assign first shift',
        'owner_area' => 'HR3',
        'days_after_hire' => 4,
        'department_id' => 'd1',
        'action_url' => '/bad/path',
        'sort_order' => 20,
        'is_active' => '1',
    ])->assertRedirect()
        ->assertSessionHas('danger', 'The related page must look like /folder/page.php');

    expect(DB::table('onboarding_templates')->where('template_id', $templateId)->value('days_after_hire'))->toBe(3);

    DB::table('onboarding_tasks')->insert([
        'task_id' => 'template-existing-task',
        'employee_id' => 'employee-template-admin',
        'template_id' => $templateId,
        'title' => 'Assign first shift',
        'owner_area' => 'HR3',
    ]);
    $this->post('/hr1/onboarding/templates/delete', ['template_id' => $templateId])
        ->assertRedirect('/hr1/onboarding/templates')
        ->assertSessionHas('info', 'Template deleted. Existing tasks are kept.');

    expect(DB::table('onboarding_templates')->where('template_id', $templateId)->exists())->toBeFalse()
        ->and(DB::table('onboarding_tasks')->where('task_id', 'template-existing-task')->exists())->toBeTrue();
});

it('requires template management permission', function (): void {
    $viewer = hr1RecruitmentUser('template-viewer', 'd1', []);
    $this->actingAs($viewer)->get('/hr1/onboarding/templates')->assertForbidden();
    $this->post('/hr1/onboarding/templates', ['title' => 'Not allowed'])->assertForbidden();
});

it('runs an appraisal cycle through self-review, weighted manager rating, independent approval, and acknowledgement', function (): void {
    $manager = hr1RecruitmentUser('perf-manager', 'd1', [
        'performance.review' => 'department', 'performance.manage' => 'all',
    ]);
    $employee = hr1RecruitmentUser('perf-employee', 'd1', ['performance.self' => 'own']);
    $approver = hr1RecruitmentUser('perf-approver', 'd1', ['performance.manage' => 'all']);
    $probationary = hr1RecruitmentUser('perf-probation', 'd1', []);
    DB::table('employees')->where('employee_id', 'employee-'.$probationary->user_id)->update(['contract_type_id' => 'ct-1']);

    $periodStart = now()->subDays(30)->toDateString();
    $this->actingAs($manager)->post('/hr1/performance/appraisals', [
        'action' => 'create_cycle', 'name' => '2026 Annual Review', 'cycle_type' => 'Annual',
        'period_start' => $periodStart, 'period_end' => now()->toDateString(), 'due_date' => now()->addDays(10)->toDateString(),
    ])->assertRedirect()->assertSessionHas('success');

    $cycleId = DB::table('appraisal_cycles')->where('name', '2026 Annual Review')->value('cycle_id');
    $appraisalId = DB::table('appraisals')->where('cycle_id', $cycleId)->where('employee_id', 'employee-'.$employee->user_id)->value('appraisal_id');
    expect(DB::table('appraisals')->where('cycle_id', $cycleId)->count())->toBe(3)
        ->and(DB::table('appraisals')->where('cycle_id', $cycleId)->where('employee_id', 'employee-'.$probationary->user_id)->exists())->toBeFalse();

    $this->get('/hr1/performance/appraisals?a='.$appraisalId)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('hr1/performance/appraisals')
            ->where('canReview', true)->where('weightUsed', 0)->where('appraisal.status', 'Goal setting'));
    $this->post('/hr1/performance/appraisals', ['a' => $appraisalId, 'action' => 'load_standard'])
        ->assertRedirect()->assertSessionHas('success');
    $goals = DB::table('appraisal_goals')->where('appraisal_id', $appraisalId)->get();
    expect($goals)->toHaveCount(5)->and($goals->sum('weight'))->toBe(100);

    $this->post('/hr1/performance/appraisals', ['a' => $appraisalId, 'action' => 'send_self'])
        ->assertRedirect()->assertSessionHas('success', 'Sent to Perf-employee Tester for self-review.');
    expect(DB::table('appraisals')->where('appraisal_id', $appraisalId)->value('status'))->toBe('Self-review')
        ->and(DB::table('notifications')->where('source_table', 'my_appraisal')->where('recipient_id', $employee->user_id)->exists())->toBeTrue();

    $goalScores = $goals->mapWithKeys(fn ($goal) => [$goal->goal_id => '5'])->all();
    $this->actingAs($employee)->get('/hr1/performance/my-appraisal?a='.$appraisalId)
        ->assertOk()->assertInertia(fn ($page) => $page->component('hr1/performance/my-appraisal')->where('appraisal.status', 'Self-review'));
    $this->post('/hr1/performance/my-appraisal', [
        'a' => $appraisalId, 'action' => 'self_review', 'score' => $goalScores, 'self_comments' => 'I met my service goals.',
    ])->assertRedirect()->assertSessionHas('success', 'Self-review sent to your manager.');
    expect(DB::table('appraisals')->where('appraisal_id', $appraisalId)->value('status'))->toBe('Manager review')
        ->and(DB::table('appraisal_goals')->where('appraisal_id', $appraisalId)->whereNull('self_score')->exists())->toBeFalse();

    DB::table('employee_schedules')->insert(['schedule_id' => 'perf-schedule', 'employee_id' => 'employee-'.$employee->user_id, 'work_date' => now()->toDateString()]);
    DB::table('attendance')->insert(['attendance_id' => 'perf-attendance', 'user_id' => $employee->user_id, 'clock_in' => now()]);
    DB::table('timesheet')->insert(['timesheet_id' => 'perf-timesheet', 'user_id' => $employee->user_id, 'period_start' => $periodStart, 'late_minutes' => 12, 'undertime_hours' => 1.5]);
    DB::table('attendance_exceptions')->insert(['exception_id' => 'perf-exception', 'employee_id' => 'employee-'.$employee->user_id, 'work_date' => now()->toDateString(), 'severity' => 'warning', 'status' => 'Open', 'resolution' => null]);
    DB::table('absences')->insert(['absence_id' => 'perf-absence', 'employee_id' => 'employee-'.$employee->user_id, 'absence_date' => now()->toDateString()]);
    DB::table('leave_requests')->insert(['request_id' => 'perf-leave', 'employee_id' => 'employee-'.$employee->user_id, 'status' => 'Approved', 'start_date' => now()->toDateString(), 'total_days' => 1]);

    $managerScores = $goals->mapWithKeys(fn ($goal) => [$goal->goal_id => '4'])->all();
    $this->actingAs($manager)->post('/hr1/performance/appraisals', [
        'a' => $appraisalId, 'action' => 'submit_review', 'score' => $managerScores,
        'recommendation' => 'Training', 'strengths' => 'Strong service', 'improvements' => 'Product knowledge',
    ])->assertRedirect()->assertSessionHas('success', 'Rating submitted to HR for approval. Score: 4.00 (Exceeds expectations).');
    $saved = DB::table('appraisals')->where('appraisal_id', $appraisalId)->first();
    $attendanceSummary = json_decode($saved->attendance_summary, true);
    expect((float) $saved->final_score)->toBe(4.0)
        ->and($saved->overall_rating)->toBe('Exceeds expectations')
        ->and($attendanceSummary['days_present'])->toBe(1)
        ->and($attendanceSummary['anomalies'])->toBe(1)
        ->and($attendanceSummary['absences'])->toBe(1)
        ->and((float) $attendanceSummary['leave_days'])->toBe(1.0)
        ->and(DB::table('notifications')->where('source_table', 'appraisals')->where('recipient_id', $approver->user_id)->exists())->toBeTrue();

    $this->post('/hr1/performance/appraisals', ['a' => $appraisalId, 'action' => 'approve'])
        ->assertRedirect()->assertSessionHas('danger', 'You rated this appraisal (or it is yours), so another HR approver must approve it.');
    $this->actingAs($approver)->post('/hr1/performance/appraisals', ['a' => $appraisalId, 'action' => 'approve'])
        ->assertRedirect()->assertSessionHas('success', 'Appraisal approved. Next: enroll the employee in a training session.');
    expect(DB::table('appraisals')->where('appraisal_id', $appraisalId)->value('approved_by'))->toBe($approver->user_id)
        ->and(DB::table('notifications')->where('source_table', 'my_appraisal')->where('recipient_id', $employee->user_id)->where('title', 'Your appraisal result is ready')->exists())->toBeTrue();

    $this->actingAs($employee)->post('/hr1/performance/my-appraisal', [
        'a' => $appraisalId, 'action' => 'acknowledge', 'employee_remarks' => 'I have read the result.',
    ])->assertRedirect()->assertSessionHas('success', 'Thank you. Your acknowledgment is recorded.');
    expect(DB::table('appraisals')->where('appraisal_id', $appraisalId)->value('employee_remarks'))->toBe('I have read the result.');

    $this->get('/hr1/performance/myAppraisal.php?a='.$appraisalId)
        ->assertRedirect('/hr1/performance/my-appraisal?a='.$appraisalId);
    $this->actingAs($manager)->post('/hr1/performance/appraisals', [
        'action' => 'close_cycle', 'cycle' => $cycleId,
    ])->assertRedirect()->assertSessionHas('info', '2026 Annual Review closed. Unfinished appraisals are now locked.');
});

it('submits probation reviews, prevents self-approval, and regularizes only the final review', function (): void {
    $manager = hr1RecruitmentUser('probation-manager', 'd1', [
        'probation.review.submit' => 'department', 'probation.review.approve' => 'all',
    ]);
    $approver = hr1RecruitmentUser('probation-approver', 'd1', ['probation.review.approve' => 'all']);
    $employee = hr1RecruitmentUser('probation-employee', 'd1', []);
    DB::table('employees')->where('employee_id', 'employee-'.$employee->user_id)->update([
        'contract_type_id' => 'ct-1', 'position_id' => 'pos-1', 'hire_date' => now()->subMonths(5)->toDateString(),
    ]);
    DB::table('probation_reviews')->insert([
        'review_id' => 'probation-month-5', 'employee_id' => 'employee-'.$employee->user_id, 'review_month' => 5,
        'due_date' => now()->toDateString(), 'status' => 'Due',
    ]);

    $this->actingAs($manager)->get('/hr1/performance/probation?review=probation-month-5')
        ->assertOk()->assertInertia(fn ($page) => $page->component('hr1/performance/probation')
        ->where('canSubmit', true)->where('review.status', 'Due'));
    $this->post('/hr1/performance/probation', [
        'review' => 'probation-month-5', 'tab' => 'due', 'action' => 'submit', 'rating' => 5,
        'recommendation' => 'Regularize', 'comments' => 'Ready for regular employment.',
    ])->assertRedirect()->assertSessionHas('success', 'Review submitted for HR approval.');
    expect(DB::table('probation_reviews')->where('review_id', 'probation-month-5')->value('status'))->toBe('Submitted')
        ->and(DB::table('notifications')->where('source_table', 'probation_reviews')->where('recipient_id', $approver->user_id)->exists())->toBeTrue();

    $this->post('/hr1/performance/probation', [
        'review' => 'probation-month-5', 'tab' => 'submitted', 'action' => 'approve',
    ])->assertRedirect()->assertSessionHas('danger', 'You wrote this review, so another approver must approve it.');
    $this->actingAs($approver)->post('/hr1/performance/probation', [
        'review' => 'probation-month-5', 'tab' => 'submitted', 'action' => 'approve',
    ])->assertRedirect()->assertSessionHas('success', 'Probation-employee Tester is now a Regular employee.');

    expect(DB::table('employees')->where('employee_id', 'employee-'.$employee->user_id)->value('contract_type_id'))->toBe('ct-regular')
        ->and(DB::table('employee_job_history')->where('employee_id', 'employee-'.$employee->user_id)->where('change_type', 'Regularization')->count())->toBe(1)
        ->and(DB::table('probation_reviews')->where('review_id', 'probation-month-5')->value('approved_by'))->toBe($approver->user_id)
        ->and(DB::table('notifications')->where('source_table', 'probation_reviews')->where('recipient_id', $employee->user_id)->where('title', 'You are now a regular employee')->exists())->toBeTrue();
});

it('blocks performance pages without their permission and redirects legacy performance addresses', function (): void {
    $viewer = hr1RecruitmentUser('performance-viewer', 'd1', []);
    $this->actingAs($viewer)->get('/hr1/performance/appraisals')->assertForbidden();
    $this->get('/hr1/performance/my-appraisal')->assertForbidden();
    $this->get('/hr1/performance/probation')->assertForbidden();

    $manager = hr1RecruitmentUser('performance-legacy', 'd1', ['performance.review' => 'department']);
    $this->actingAs($manager)->get('/hr1/performance/appraisals.php?tab=rate&cycle=cycle-1')
        ->assertRedirect('/hr1/performance/appraisals?tab=rate&cycle=cycle-1');
    $this->actingAs($manager)->get('/hr1/performance/probation.php?tab=all')
        ->assertRedirect('/hr1/performance/probation?tab=all');
});
