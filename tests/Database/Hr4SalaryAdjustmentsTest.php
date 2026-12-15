<?php

namespace Tests\Database;

use App\Hr4\Compensation\AdjustmentService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4SalaryAdjustmentsTest extends TestCase
{
    use Hr4Parity;

    public function test_propose_and_decide_write_what_legacy_writes(): void
    {
        // An active employee without a pending adjustment.
        $employee = (string) DB::table('employees')->where('status', 1)
            ->whereNotIn('employee_id', DB::table('compensation_adjustments')->where('status', 'Pending')->select('employee_id'))->value('employee_id');
        $approver = (string) User::where('username', 'demo.employee')->value('user_id');
        $script = <<<'PHP'
            $service = new Atiera\Hr4\Compensation\AdjustmentService(); $me = hr_me();
            $out = ['list' => $service->all()];
            $service->propose($args['employee'], 54321.5, 'Parity merit', '2026-12-16', $me['user_id']);
            try { $service->propose($args['employee'], 60000, 'Again', null, $me['user_id']); } catch (Throwable $e) { $out['again'] = [$e->getMessage(), $e->getCode()]; }
            $id = hr_val("SELECT adjustment_id FROM compensation_adjustments WHERE employee_id = ? AND status = 'Pending'", [$args['employee']]);
            try { $service->decide($id, 'approve', $me); } catch (Throwable $e) { $out['self'] = $e->getMessage(); }
            $service->decide($id, 'approve', ['user_id' => $args['approver']]);
            $row = hr_one('SELECT current_salary, proposed_salary, reason, effective_date, status, requested_by, approved_by FROM compensation_adjustments WHERE adjustment_id = ?', [$id]);
            $out['row'] = $row;
            $out['salary'] = hr_val('SELECT salary_amount FROM employees WHERE employee_id = ?', [$args['employee']]);
            $out['history'] = hr_one("SELECT change_type, from_department_id, to_department_id, from_position_id, to_position_id, from_salary, to_salary, effective_date, remarks, changed_by FROM employee_job_history WHERE employee_id = ? AND remarks = 'Parity merit'", [$args['employee']]);
            $out['told'] = (int) hr_val("SELECT COUNT(*) FROM notifications WHERE source_table = 'compensation_adjustments' AND source_id = ?", [$id]);
            try { $service->decide($id, 'reject', ['user_id' => $args['approver']]); } catch (Throwable $e) { $out['done'] = [$e->getMessage(), $e->getCode()]; }
            PHP;
        $expected = $this->legacy('demo.admin', $script, ['employee' => $employee, 'approver' => $approver]);
        // Laravel also tells the person who proposed the adjustment that it was approved; the old PHP page did not.
        $expected['told']++;

        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($admin);
        $service = app(AdjustmentService::class);
        $me = ['user_id' => $admin->user_id];
        $out = ['list' => $service->all()];
        $service->propose($employee, 54321.5, 'Parity merit', '2026-12-16', $admin->user_id);
        try {
            $service->propose($employee, 60000, 'Again', null, $admin->user_id);
        } catch (\Throwable $e) {
            $out['again'] = [$e->getMessage(), $e->getCode()];
        }
        $id = DB::table('compensation_adjustments')->where('employee_id', $employee)->where('status', 'Pending')->value('adjustment_id');
        try {
            $service->decide($id, 'approve', $me);
        } catch (\Throwable $e) {
            $out['self'] = $e->getMessage();
        }
        $service->decide($id, 'approve', ['user_id' => $approver]);
        $out['row'] = (array) DB::table('compensation_adjustments')->where('adjustment_id', $id)->select('current_salary', 'proposed_salary', 'reason', 'effective_date', 'status', 'requested_by', 'approved_by')->first();
        $out['salary'] = DB::table('employees')->where('employee_id', $employee)->value('salary_amount');
        $out['history'] = (array) DB::table('employee_job_history')->where('employee_id', $employee)->where('remarks', 'Parity merit')
            ->select('change_type', 'from_department_id', 'to_department_id', 'from_position_id', 'to_position_id', 'from_salary', 'to_salary', 'effective_date', 'remarks', 'changed_by')->first();
        $out['told'] = DB::table('notifications')->where('source_table', 'compensation_adjustments')->where('source_id', $id)->count();
        try {
            $service->decide($id, 'reject', ['user_id' => $approver]);
        } catch (\Throwable $e) {
            $out['done'] = [$e->getMessage(), $e->getCode()];
        }
        $this->assertEquals($expected, $out);
        $this->assertSame('Approved', $out['row']['status']);
        DB::rollBack();
        DB::beginTransaction();
        $this->get('/hr4/compensation/adjustments')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/compensation/adjustments')->where('rows', $expected['list']));
    }
}
