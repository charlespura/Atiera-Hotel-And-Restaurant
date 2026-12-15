<?php

namespace Tests\Feature\Hr4\Separation;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SeparationRequestsTest extends TestCase
{
    private string $base = '/hr4/separation/requests';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::separationRequests();
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Restaurant'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        DB::table('positions')->insert(['position_id' => 'p1', 'title' => 'Server', 'department_id' => 'd1']);
        DB::table('users')->insert([['user_id' => 'u-ana', 'username' => 'ana'], ['user_id' => 'u-ben', 'username' => 'ben']]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'position_id' => 'p1',
                'status' => '1', 'salary_amount' => 0, 'hire_date' => '2025-01-06'],
            ['employee_id' => 'e2', 'user_id' => 'u-ben', 'first_name' => 'Ben', 'last_name' => 'Reyes', 'department_id' => 'd2', 'position_id' => 'p1',
                'status' => '1', 'salary_amount' => 0, 'hire_date' => '2025-01-06'],
        ]);
        DB::table('hr_separation_types')->insert([
            ['separation_type_id' => 't1', 'name' => 'Resignation', 'system_key' => 'resignation', 'is_active' => 1],
            ['separation_type_id' => 't2', 'name' => 'Termination', 'system_key' => null, 'is_active' => 1],
        ]);
        DB::table('separations')->insert(['separation_id' => 's-ben', 'employee_id' => 'e2', 'type' => 'Resignation', 'reason' => 'Moving', 'last_day' => '2026-12-31']);
    }

    private function approver(): User
    {
        return Hr4Schema::user('u-hr', ['separation.approve' => 'all', 'separation.clearance.sign' => 'all']);
    }

    public function test_who_can_open_it_and_old_links(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();

        // A department head signs clearance for their own department only and cannot record separations.
        $head = Hr4Schema::user('u-head', ['separation.clearance.sign' => 'department']);
        DB::table('employees')->insert(['employee_id' => 'e-head', 'user_id' => 'u-head', 'first_name' => 'Hal', 'last_name' => 'Go', 'department_id' => 'd1', 'status' => '1']);
        DB::table('separations')->insert(['separation_id' => 's-ana', 'employee_id' => 'e1', 'type' => 'Resignation', 'reason' => 'Study', 'last_day' => '2026-12-20']);
        $this->actingAs($head)->get($this->base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/separation/requests')
                ->where('canApprove', false)->has('list', 1)->where('list.0.separation_id', 's-ana')->where('employees', []));
        $this->get($this->base.'?id=s-ben')->assertForbidden();
        $this->get($this->base.'?id=s-ana')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('separation.separation_id', 's-ana')->where('canSign.Department', true)->where('canSign.HR3', false));
        $this->post($this->base, ['action' => 'create', 'employee_id' => 'e1', 'type' => 'Resignation', 'last_day' => '2026-12-20', 'reason' => 'x'])->assertForbidden();
        $this->post($this->base.'/complete', ['id' => 's-ana'])->assertForbidden();

        $this->get('/hr4/separation/requests.php?id=s-ana')->assertStatus(308)->assertRedirect($this->base.'?id=s-ana');
    }

    public function test_record_checks_the_fields_and_open_separations(): void
    {
        $this->actingAs($this->approver());
        $this->get($this->base.'?employee=e1')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('defaults', ['employee_id' => 'e1', 'type' => 'Resignation'])->where('canManageTypes', true)
            ->where('types', ['Resignation', 'Termination'])->has('employees', 2)->has('list', 1));

        $this->post($this->base, ['action' => 'create', 'employee_id' => 'e1', 'type' => 'Layoff', 'last_day' => '2026-12-20', 'reason' => 'x'])
            ->assertRedirect($this->base)->assertSessionHas('danger', 'Choose the employee, type, last day and reason.');
        $this->post($this->base, ['action' => 'create', 'employee_id' => 'e1', 'type' => 'Resignation', 'last_day' => '2026-02-30', 'reason' => 'x'])
            ->assertSessionHas('danger', 'Choose the employee, type, last day and reason.');
        $this->post($this->base, ['action' => 'create', 'employee_id' => 'e2', 'type' => 'Resignation', 'last_day' => '2026-12-20', 'reason' => 'x'])
            ->assertSessionHas('danger', 'This employee already has a separation in progress.');

        $response = $this->post($this->base, ['action' => 'create', 'employee_id' => 'e1', 'type' => 'Termination', 'last_day' => '2026-12-20', 'reason' => ' Policy ']);
        $id = DB::table('separations')->where('employee_id', 'e1')->value('separation_id');
        $response->assertRedirect($this->base.'?id='.$id)->assertSessionHas('success', 'Separation recorded. Approve it to start clearance.');
        $this->assertDatabaseHas('separations', ['separation_id' => $id, 'type' => 'Termination', 'reason' => 'Policy', 'status' => 'Pending', 'filed_by' => 'u-hr']);

        $this->post($this->base, ['action' => 'approve', 'id' => 'missing'])->assertRedirect($this->base)->assertSessionHas('danger', 'Separation not found.');
        $this->post($this->base, ['action' => 'reject', 'id' => $id])->assertSessionHas('info', 'Separation rejected.');
        $this->assertSame('Rejected', DB::table('separations')->where('separation_id', $id)->value('status'));
        $this->assertDatabaseMissing('notifications', ['recipient_id' => 'u-ana']); // a separation HR recorded is not announced to the employee
    }

    public function test_an_employee_hears_when_their_own_resignation_is_rejected(): void
    {
        DB::table('separations')->where('separation_id', 's-ben')->update(['filed_by' => 'u-ben']);
        $this->actingAs($this->approver());
        $this->post($this->base, ['action' => 'reject', 'id' => 's-ben'])->assertSessionHas('info', 'Separation rejected.');
        $this->assertDatabaseHas('notifications', ['recipient_id' => 'u-ben', 'source_table' => 'separations', 'source_id' => 's-ben',
            'title' => 'Your resignation was not approved']);

        $this->post($this->base, ['action' => 'reject', 'id' => 's-ben']);
        $this->assertSame(1, DB::table('notifications')->where('recipient_id', 'u-ben')->count(), 'only a pending one changes, once');
    }

    public function test_approve_clearance_checks_exit_interview_and_deductions(): void
    {
        $this->actingAs($this->approver());
        $detail = $this->base.'?id=s-ben';
        $this->post($this->base, ['action' => 'approve', 'id' => 's-ben'])->assertRedirect($detail)
            ->assertSessionHas('success', 'Approved. Clearance items were created for each area.');
        $this->assertSame(6, DB::table('clearance_items')->where('separation_id', 's-ben')->count());
        $this->post($this->base, ['action' => 'approve', 'id' => 's-ben'])->assertSessionHas('danger', 'Only a pending separation can be approved.');

        DB::table('leave_requests')->insert(['leave_id' => 'l1', 'employee_id' => 'e2', 'leave_type_id' => 'vl', 'start_date' => '2026-12-28', 'end_date' => '2026-12-28', 'status' => 'Pending']);
        DB::table('assets')->insert(['asset_id' => 'a1', 'asset_tag' => 'LAP-1', 'name' => 'Laptop', 'employee_id' => 'e2', 'status' => 'In use']);
        $this->get($detail)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('items', 6)->where('items.0.area', 'Department')->where('hr3Issues', ['1 pending leave request(s)'])
            ->where('openAssets.0.asset_tag', 'LAP-1')->where('finalPay.total', 0)->where('coe', null));
        $this->post($this->base, ['action' => 'sign', 'id' => 's-ben', 'area' => 'HR3'])
            ->assertSessionHas('danger', 'HR3 cannot clear yet: 1 pending leave request(s).');
        $this->post($this->base, ['action' => 'sign', 'id' => 's-ben', 'area' => 'Logistics'])
            ->assertSessionHas('danger', 'Logistics cannot clear yet: still issued LAP-1 Laptop. Record the return in LOG1 → Assets (or mark it lost and add a deduction).');
        $this->post($this->base, ['action' => 'sign', 'id' => 's-ben', 'area' => 'Kitchen'])->assertForbidden();
        $this->post($this->base, ['action' => 'sign', 'id' => 's-ben', 'area' => 'IT', 'remarks' => ' Laptop wiped '])
            ->assertRedirect($detail)->assertSessionHas('success', 'IT clearance signed.');
        $this->assertDatabaseHas('clearance_items', ['separation_id' => 's-ben', 'area' => 'IT', 'status' => 'Cleared', 'remarks' => 'Laptop wiped', 'signed_by' => 'u-hr']);

        // Payroll's own signer may sign Payroll only.
        $this->actingAs(Hr4Schema::user('u-pay', ['separation.clearance.sign' => 'all', 'separation.clearance.payroll' => 'all']));
        $this->post($this->base, ['action' => 'sign', 'id' => 's-ben', 'area' => 'Finance'])->assertForbidden();
        $this->post($this->base, ['action' => 'sign', 'id' => 's-ben', 'area' => 'Payroll'])->assertSessionHas('success', 'Payroll clearance signed.');
        $this->post($this->base, ['action' => 'deductions', 'id' => 's-ben', 'other_deductions' => '50'])->assertForbidden();

        $this->actingAs(Hr4Schema::user('u-hr2', ['separation.approve' => 'all', 'separation.clearance.sign' => 'all']));
        $this->post($this->base, ['action' => 'exit_interview', 'id' => 's-ben', 'main_reason' => 'Relocation', 'rating_job' => '9', 'rating_manager' => '0',
            'rating_pay' => '4', 'comments' => 'Thanks', 'would_return' => '1'])->assertSessionHas('success', 'Exit interview saved.');
        $this->assertDatabaseHas('exit_interviews', ['separation_id' => 's-ben', 'main_reason' => 'Relocation', 'rating_job' => 5, 'rating_manager' => 1, 'rating_pay' => 4, 'would_return' => 1]);
        $this->post($this->base, ['action' => 'exit_interview', 'id' => 's-ben', 'main_reason' => '', 'rating_job' => '3', 'rating_manager' => '3', 'rating_pay' => '3']);
        $this->assertDatabaseHas('exit_interviews', ['separation_id' => 's-ben', 'main_reason' => 'Other', 'would_return' => 0, 'comments' => null]);

        $this->post($this->base, ['action' => 'deductions', 'id' => 's-ben', 'other_deductions' => '-20'])->assertSessionHas('success', 'Final pay deductions updated.');
        $this->assertEquals(0, DB::table('separations')->where('separation_id', 's-ben')->value('other_deductions'));
        $this->post($this->base, ['action' => 'deductions', 'id' => 's-ben', 'other_deductions' => '150.5']);
        $this->assertEquals(150.5, DB::table('separations')->where('separation_id', 's-ben')->value('other_deductions'));
    }

    public function test_complete_needs_a_step_up_and_every_area_then_closes_the_account(): void
    {
        $this->actingAs($this->approver());
        $this->post($this->base, ['action' => 'approve', 'id' => 's-ben']);
        DB::table('employee_schedules')->insert([
            ['schedule_id' => 'sc1', 'employee_id' => 'e2', 'work_date' => '2026-12-31'],
            ['schedule_id' => 'sc2', 'employee_id' => 'e2', 'work_date' => '2027-01-02'],
        ]);

        $this->withSession(['step_up_until' => 0])->post($this->base.'/complete', ['id' => 's-ben'])->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post($this->base.'/complete', ['id' => 's-ben'])->assertRedirect($this->base.'?id=s-ben')
            ->assertSessionHas('danger', 'Every clearance item must be signed first.');
        $this->post($this->base.'/complete', ['id' => 'missing'])->assertRedirect($this->base)->assertSessionHas('danger', 'Separation not found.');

        DB::table('clearance_items')->where('separation_id', 's-ben')->update(['status' => 'Cleared']);
        $this->post($this->base.'/complete', ['id' => 's-ben'])->assertRedirect($this->base.'?id=s-ben')
            ->assertSessionHas('success', "Ben Reyes is separated. Final pay \u{20B1}0.00. Their account is deactivated, so they can no longer sign in or clock in.");
        $this->assertDatabaseHas('separations', ['separation_id' => 's-ben', 'status' => 'Completed', 'completed_by' => 'u-hr']);
        $this->assertDatabaseHas('employees', ['employee_id' => 'e2', 'status' => '4', 'end_date' => '2026-12-31']);
        $this->assertDatabaseHas('users', ['user_id' => 'u-ben', 'is_active' => 0]);
        $this->assertSame(['sc1'], DB::table('employee_schedules')->where('employee_id', 'e2')->pluck('schedule_id')->all());
        $this->assertDatabaseHas('employee_job_history', ['employee_id' => 'e2', 'change_type' => 'Separation', 'remarks' => 'Resignation: Moving']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.separation.complete', 'target_user_id' => 'u-ben']);
        $this->post($this->base.'/complete', ['id' => 's-ben'])->assertSessionHas('danger', 'Approve the separation and finish clearance first.');

        $this->get($this->base.'?id=s-ben&coe=1')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('coe.hired', 'January 6, 2025')->where('coe.last_day', 'December 31, 2026')
            ->where('employee.position_title', 'Server')->where('finalPay.total', 0)->where('finalPayVoucher', null));
    }
}
