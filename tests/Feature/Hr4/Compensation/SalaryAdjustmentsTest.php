<?php

namespace Tests\Feature\Hr4\Compensation;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SalaryAdjustmentsTest extends TestCase
{
    private string $base = '/hr4/compensation/adjustments';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::compensation();
        DB::table('positions')->insert(['position_id' => 'p1', 'title' => 'Clerk', 'grade' => 'SG-1', 'department_id' => 'd1']);
        DB::table('salary_grades')->insert(['grade_id' => 'g1', 'code' => 'SG-1', 'name' => 'Entry', 'min_salary' => 14000, 'max_salary' => 20000]);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'staff', 'department_id' => 'd1', 'position_id' => 'p1', 'first_name' => 'Ella', 'last_name' => 'Cruz', 'salary_amount' => 15000, 'status' => 1]);
        DB::table('users')->insert(['user_id' => 'staff', 'username' => 'staff']);
    }

    public function test_proposing_needs_manage_and_deciding_needs_approve(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('approver', ['compensation.approve' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/compensation/adjustments')
            ->where('canPropose', false)->where('canApprove', true)->where('employees', []));
        $this->post($this->base, ['action' => 'propose', 'employee_id' => 'e1', 'proposed_salary' => '18000', 'reason' => 'Merit'])->assertForbidden();
        $this->actingAs(Hr4Schema::user('manager', ['compensation.manage' => 'department']));
        $this->post($this->base, ['action' => 'approve', 'adjustment_id' => 'x'])->assertForbidden();
    }

    public function test_a_proposal_is_approved_by_someone_else_and_changes_the_salary(): void
    {
        Hr4Schema::user('approver', ['compensation.approve' => 'all']);
        $this->actingAs(Hr4Schema::user('both', ['compensation.manage' => 'all', 'compensation.approve' => 'all']));
        $this->post($this->base, ['action' => 'propose', 'employee_id' => 'e1', 'proposed_salary' => '21000', 'reason' => 'Merit', 'effective_date' => '2026-13-01'])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Adjustment proposed. An approver must review it.');
        $id = DB::table('compensation_adjustments')->value('adjustment_id');
        $this->assertDatabaseHas('compensation_adjustments', ['adjustment_id' => $id, 'current_salary' => 15000, 'proposed_salary' => 21000, 'effective_date' => date('Y-m-d'), 'requested_by' => 'both']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'approver', 'title' => 'Salary adjustment needs approval', 'message' => "Ella Cruz: \u{20B1}15,000.00 → \u{20B1}21,000.00"]);
        $this->post($this->base, ['action' => 'propose', 'employee_id' => 'e1', 'proposed_salary' => '22000', 'reason' => 'Again'])->assertSessionHas('warning', 'This employee already has a pending adjustment.');
        $this->post($this->base, ['action' => 'propose', 'employee_id' => 'e1', 'proposed_salary' => '0', 'reason' => 'x'])->assertSessionHas('danger', 'Choose an employee, a new salary and a reason.');
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('rows.0.name', 'Ella Cruz')->where('rows.0.requester', 'both')->where('rows.0.grade', 'SG-1'));
        $this->post($this->base, ['action' => 'approve', 'adjustment_id' => $id])->assertSessionHas('danger', 'You proposed this adjustment, so another approver must decide.');

        $this->actingAs(User::findOrFail('approver'));
        $this->post($this->base, ['action' => 'approve', 'adjustment_id' => $id])->assertSessionHas('success', 'Approved. The new salary is used from the next payroll computation.');
        $this->assertDatabaseHas('employees', ['employee_id' => 'e1', 'salary_amount' => 21000]);
        $this->assertDatabaseHas('employee_job_history', ['employee_id' => 'e1', 'change_type' => 'Salary', 'from_salary' => 15000, 'to_salary' => 21000, 'to_position_id' => 'p1', 'remarks' => 'Merit', 'changed_by' => 'approver']);
        $this->assertDatabaseHas('compensation_adjustments', ['adjustment_id' => $id, 'status' => 'Approved', 'approved_by' => 'approver']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.compensation.approve']);
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'both', 'source_table' => 'compensation_adjustments', 'title' => 'Salary adjustment approved',
            'message' => "Ella Cruz: \u{20B1}15,000.00 → \u{20B1}21,000.00 was approved."]);
        $this->post($this->base, ['action' => 'reject', 'adjustment_id' => $id])->assertSessionHas('warning', 'This adjustment is no longer pending.');
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }
}
