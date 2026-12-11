<?php

namespace Tests\Feature\Hr4\Benefits;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class BenefitPlansTest extends TestCase
{
    private string $base = '/hr4/benefits/plans';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('departments', function (Blueprint $table) {
            $table->string('department_id')->primary();
            $table->string('name');
        });
        Schema::create('hr_benefit_types', function (Blueprint $table) {
            $table->string('benefit_type_id')->primary();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('benefit_plans', function (Blueprint $table) {
            $table->string('plan_id')->primary();
            $table->string('name')->unique();
            $table->string('provider')->nullable();
            $table->string('type');
            $table->text('coverage')->nullable();
            $table->decimal('employee_share')->default(0);
            $table->decimal('employer_share')->default(0);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('benefit_enrollments', function (Blueprint $table) {
            $table->string('enrollment_id')->primary();
            $table->string('plan_id');
            $table->string('employee_id');
            $table->integer('dependents')->default(0);
            $table->string('status')->default('Pending');
            $table->timestamp('requested_at')->useCurrent();
            $table->string('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->unique(['plan_id', 'employee_id']);
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('recipient_role');
            $table->string('recipient_id')->nullable();
            $table->string('department_id')->nullable();
            $table->string('source_table');
            $table->string('source_id');
            $table->string('title');
            $table->text('message');
            $table->boolean('is_enabled')->default(true);
            $table->boolean('needs_action')->default(false);
        });
        DB::table('hr_benefit_types')->insert([['benefit_type_id' => 't1', 'name' => 'HMO', 'is_active' => 1], ['benefit_type_id' => 't2', 'name' => 'Old', 'is_active' => 0]]);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'staff', 'first_name' => 'Ella', 'last_name' => 'Cruz', 'status' => 1]);
        DB::table('users')->insert(['user_id' => 'staff', 'username' => 'staff']);
    }

    private function plan(array $overrides = []): array
    {
        return array_merge(['action' => 'save_plan', 'name' => 'Gold', 'provider' => 'Maxicare', 'type' => 'HMO', 'coverage' => 'Outpatient',
            'employee_share' => '500', 'employer_share' => '1500', 'is_active' => '1'], $overrides);
    }

    public function test_benefits_managers_of_any_scope_can_open_it(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('dept', ['benefits.manage' => 'department']))->get($this->base.'?edit=new')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/benefits/plans')->where('editing', [])->where('types', ['HMO'])
                ->where('canManageTypes', false)->where('employees.0.label', 'Ella Cruz · No department'));
    }

    public function test_plans_are_saved_and_checked_like_the_old_page(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['benefits.manage' => 'all']));
        $this->post($this->base, $this->plan(['employee_share' => '-5']))->assertRedirect($this->base)->assertSessionHas('success', 'Plan saved.');
        $plan = DB::table('benefit_plans')->first();
        $this->assertEquals([0.0, 1500.0, 1], [(float) $plan->employee_share, (float) $plan->employer_share, (int) $plan->is_active]);
        $this->from($this->base.'?edit=new')->post($this->base, $this->plan())->assertRedirect($this->base.'?edit=new')->assertSessionHasErrors(['name' => 'A plan with that name already exists.']);
        $this->post($this->base, $this->plan(['name' => '']))->assertSessionHasErrors(['name' => 'Enter a plan name.']);
        $this->post($this->base, $this->plan(['name' => 'Silver', 'type' => 'Old']))->assertSessionHasErrors(['name' => 'Choose an active benefit type.']);
        // An edit may keep a type that was switched off since.
        DB::table('benefit_plans')->where('plan_id', $plan->plan_id)->update(['type' => 'Old']);
        $this->get($this->base.'?edit='.$plan->plan_id)->assertInertia(fn (AssertableInertia $page) => $page->where('planTypes', ['HMO', 'Old'])->where('canManageTypes', true));
        $this->post($this->base, $this->plan(['plan_id' => $plan->plan_id, 'type' => 'Old', 'is_active' => '']))->assertSessionHas('success', 'Plan saved.');
        $this->assertDatabaseHas('benefit_plans', ['plan_id' => $plan->plan_id, 'type' => 'Old', 'is_active' => 0]);
    }

    public function test_enrolments_are_decided_and_added_with_the_old_messages(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['benefits.manage' => 'all']));
        DB::table('benefit_plans')->insert(['plan_id' => 'p1', 'name' => 'Gold', 'type' => 'HMO']);
        DB::table('benefit_enrollments')->insert(['enrollment_id' => 'b1', 'plan_id' => 'p1', 'employee_id' => 'e1', 'dependents' => 1]);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('enrollments.0.employee', 'Ella Cruz')->where('plans.0.members', 0));
        $this->post($this->base, ['action' => 'approve', 'enrollment_id' => 'b1'])->assertSessionHas('success', 'Enrollment active. The employee share is deducted from the next payroll.');
        $this->assertDatabaseHas('benefit_enrollments', ['enrollment_id' => 'b1', 'status' => 'Active', 'decided_by' => 'all']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'staff', 'title' => 'Benefit enrollment active', 'message' => 'Gold is now active.']);
        $this->post($this->base, ['action' => 'cancel', 'enrollment_id' => 'b1'])->assertSessionHas('success', 'Enrollment cancelled.');
        $this->post($this->base, ['action' => 'reject', 'enrollment_id' => 'missing'])->assertRedirect($this->base)->assertSessionMissing('success');
        $this->post($this->base, ['action' => 'enroll', 'employee_id' => 'e1', 'plan_id' => 'p1', 'dependents' => '3'])->assertSessionHas('success', 'Employee enrolled.');
        $this->assertDatabaseHas('benefit_enrollments', ['enrollment_id' => 'b1', 'status' => 'Active', 'dependents' => 3]);
        $this->assertDatabaseCount('benefit_enrollments', 1);
        $this->post($this->base, ['action' => 'enroll', 'employee_id' => '', 'plan_id' => 'p1'])->assertSessionHas('danger', 'Choose an employee and a plan.');
        $this->post($this->base, ['action' => 'other'])->assertSessionHasErrors('action');
        $this->get($this->base.'.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }
}
