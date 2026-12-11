<?php

namespace Tests\Feature\Hr4\Benefits;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class MyBenefitsTest extends TestCase
{
    private string $base = '/hr4/benefits/my-benefits';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::benefits();
        DB::table('benefit_plans')->insert([
            ['plan_id' => 'p1', 'name' => 'Gold', 'type' => 'HMO', 'is_active' => 1, 'employee_share' => 500],
            ['plan_id' => 'p2', 'name' => 'Closed', 'type' => 'HMO', 'is_active' => 0, 'employee_share' => 0],
        ]);
        Hr4Schema::user('hr', ['benefits.manage' => 'all']);
    }

    private function employee(): void
    {
        $this->actingAs(Hr4Schema::user('ella', ['benefits.enroll' => 'own']));
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'ella', 'department_id' => 'd1', 'first_name' => 'Ella', 'last_name' => 'Cruz', 'status' => 1]);
    }

    public function test_only_people_who_can_enrol_open_it_and_see_open_plans(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->employee();
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/benefits/my-benefits')
            ->has('plans', 1)->where('plans.0.plan_id', 'p1')->where('plans.0.my_status', null));
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }

    public function test_request_again_after_cancel_and_hr_is_told(): void
    {
        $this->employee();
        $this->post($this->base, ['action' => 'request', 'plan_id' => 'p1', 'dependents' => '15'])->assertRedirect($this->base)->assertSessionHas('success', 'Enrollment requested. HR will review it.');
        $this->assertDatabaseHas('benefit_enrollments', ['plan_id' => 'p1', 'employee_id' => 'e1', 'status' => 'Pending', 'dependents' => 10]);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'hr', 'title' => 'Benefit enrollment request', 'message' => 'Ella Cruz requested a benefit plan.']);
        $this->post($this->base, ['action' => 'cancel', 'plan_id' => 'p1'])->assertSessionHas('info', 'Enrollment cancelled. The deduction stops from the next payroll.');
        $this->assertDatabaseHas('benefit_enrollments', ['plan_id' => 'p1', 'status' => 'Cancelled']);
        $this->post($this->base, ['action' => 'request', 'plan_id' => 'p1', 'dependents' => '1'])->assertSessionHas('success');
        $this->assertDatabaseHas('benefit_enrollments', ['plan_id' => 'p1', 'status' => 'Pending', 'dependents' => 1]);
        $this->assertDatabaseCount('benefit_enrollments', 1);
        // A closed plan is refused without a message, as before.
        $this->post($this->base, ['action' => 'request', 'plan_id' => 'p2'])->assertRedirect($this->base)->assertSessionMissing('success')->assertSessionMissing('info');
        $this->assertDatabaseMissing('benefit_enrollments', ['plan_id' => 'p2']);
    }
}
