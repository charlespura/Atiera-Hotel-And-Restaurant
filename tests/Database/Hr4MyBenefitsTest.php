<?php

namespace Tests\Database;

use App\Hr4\Benefits\EnrollmentService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4MyBenefitsTest extends TestCase
{
    use Hr4Parity;

    public function test_the_employee_sees_the_same_plans_and_requests_write_the_same_rows(): void
    {
        $plan = (string) DB::table('benefit_plans')->where('is_active', 1)->value('plan_id');
        $script = <<<'PHP'
            $service = new Atiera\Hr4\Benefits\EnrollmentService(); $me = hr_me();
            $out = ['plans' => $service->plansFor($me['employee_id'])];
            $out['first'] = $service->request($me, $args['plan'], 3);
            $out['row1'] = hr_one('SELECT status, dependents FROM benefit_enrollments WHERE plan_id = ? AND employee_id = ?', [$args['plan'], $me['employee_id']]);
            $service->cancelOwn($me['employee_id'], $args['plan']);
            $out['row2'] = hr_one('SELECT status, dependents FROM benefit_enrollments WHERE plan_id = ? AND employee_id = ?', [$args['plan'], $me['employee_id']]);
            $out['again'] = $service->request($me, $args['plan'], 99);
            $out['row3'] = hr_one('SELECT status, dependents FROM benefit_enrollments WHERE plan_id = ? AND employee_id = ?', [$args['plan'], $me['employee_id']]);
            $out['closed'] = $service->request($me, 'missing', 1);
            $out['told'] = (int) hr_val("SELECT COUNT(*) FROM notifications WHERE source_table = 'benefit_enrollments' AND source_id = ?", [$args['plan']]);
            PHP;
        $expected = $this->legacy('demo.employee', $script, ['plan' => $plan]);
        $user = User::where('username', 'demo.employee')->firstOrFail();
        $this->actingAs($user);
        $me = Me::of($user);
        $service = app(EnrollmentService::class);
        $before = DB::table('notifications')->where('source_table', 'benefit_enrollments')->where('source_id', $plan)->count();
        $row = fn () => (array) DB::table('benefit_enrollments')->where('plan_id', $plan)->where('employee_id', $me['employee_id'])->select('status', 'dependents')->first();
        $out = ['plans' => $service->plansFor($me['employee_id'])];
        $out['first'] = $service->request($me, $plan, 3);
        $out['row1'] = $row();
        $service->cancelOwn($me['employee_id'], $plan);
        $out['row2'] = $row();
        $out['again'] = $service->request($me, $plan, 99);
        $out['row3'] = $row();
        $out['closed'] = $service->request($me, 'missing', 1);
        $out['told'] = DB::table('notifications')->where('source_table', 'benefit_enrollments')->where('source_id', $plan)->count();
        $this->assertNotEmpty($expected['plans']);
        $this->assertEquals($expected, $out);
        $this->assertGreaterThan($before, $out['told']);
        DB::rollBack();
        DB::beginTransaction();
        $this->get('/hr4/benefits/my-benefits')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/benefits/my-benefits')->where('plans', $expected['plans']));
    }
}
