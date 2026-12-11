<?php

namespace Tests\Database;

use App\Hr4\Benefits\EnrollmentService;
use App\Hr4\Benefits\PlanService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4BenefitPlansTest extends TestCase
{
    use Hr4Parity;

    public function test_lists_match_legacy_and_the_page_shows_them(): void
    {
        $expected = $this->legacy('demo.admin', <<<'PHP'
            $plans = new Atiera\Hr4\Benefits\PlanService();
            $out = ['plans' => $plans->all(), 'types' => $plans->activeTypes(), 'enrollments' => (new Atiera\Hr4\Benefits\EnrollmentService())->all()];
            PHP);
        $this->assertNotEmpty($expected['plans']);
        $this->assertEquals($expected['plans'], app(PlanService::class)->all());
        $this->assertEquals($expected['types'], app(PlanService::class)->activeTypes());
        $this->assertEquals($expected['enrollments'], app(EnrollmentService::class)->all());
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/benefits/plans')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/benefits/plans')->where('plans', $expected['plans']));
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/benefits/plans')->assertForbidden();
    }

    public function test_saving_enrolling_and_deciding_write_what_legacy_writes(): void
    {
        $employee = (string) DB::table('employees')->where('status', 1)->value('employee_id');
        $type = (string) DB::table('hr_benefit_types')->where('is_active', 1)->value('name');
        $args = ['name' => 'Parity plan '.bin2hex(random_bytes(4)), 'type' => $type, 'employee' => $employee];
        $script = <<<'PHP'
            $plans = new Atiera\Hr4\Benefits\PlanService(); $enrol = new Atiera\Hr4\Benefits\EnrollmentService();
            $me = hr_me();
            $plans->save('', ['name' => $args['name'], 'provider' => 'Prov', 'type' => $args['type'], 'coverage' => 'Cov', 'employee_share' => 250.5, 'employer_share' => -1], true);
            $plan = hr_one('SELECT * FROM benefit_plans WHERE name = ?', [$args['name']]);
            $enrol->enroll($args['employee'], $plan['plan_id'], 2, $me['user_id']);
            $row = hr_one('SELECT * FROM benefit_enrollments WHERE plan_id = ?', [$plan['plan_id']]);
            $out = [];
            foreach (['reject', 'approve', 'cancel'] as $action) { $out[] = $enrol->decide($row['enrollment_id'], $action, $me['user_id']); }
            $out[] = $enrol->decide('missing', 'approve', $me['user_id']);
            $enrol->enroll($args['employee'], $plan['plan_id'], 4, $me['user_id']);
            $final = hr_one('SELECT status, dependents, decided_by FROM benefit_enrollments WHERE plan_id = ?', [$plan['plan_id']]);
            unset($plan['plan_id'], $plan['created_at']);
            $out[] = $plan; $out[] = $final;
            $out[] = (int) hr_val('SELECT COUNT(*) FROM notifications WHERE source_table = ? AND source_id = ?', ['benefit_enrollments', $row['enrollment_id']]);
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args);

        $user = User::where('username', 'demo.admin')->firstOrFail();
        $this->actingAs($user);
        $plans = app(PlanService::class);
        $enrol = app(EnrollmentService::class);
        $plans->save('', ['name' => $args['name'], 'provider' => 'Prov', 'type' => $type, 'coverage' => 'Cov', 'employee_share' => 250.5, 'employer_share' => -1], true);
        $plan = (array) DB::table('benefit_plans')->where('name', $args['name'])->first();
        $enrol->enroll($employee, $plan['plan_id'], 2, $user->user_id);
        $row = (array) DB::table('benefit_enrollments')->where('plan_id', $plan['plan_id'])->first();
        $out = [];
        foreach (['reject', 'approve', 'cancel'] as $action) {
            $out[] = $enrol->decide($row['enrollment_id'], $action, $user->user_id);
        }
        $out[] = $enrol->decide('missing', 'approve', $user->user_id);
        $enrol->enroll($employee, $plan['plan_id'], 4, $user->user_id);
        $final = (array) DB::table('benefit_enrollments')->where('plan_id', $plan['plan_id'])->select('status', 'dependents', 'decided_by')->first();
        $plan = $plans->find($plan['plan_id']);
        unset($plan['plan_id'], $plan['created_at']);
        $out[] = $plan;
        $out[] = $final;
        $out[] = DB::table('notifications')->where('source_table', 'benefit_enrollments')->where('source_id', $row['enrollment_id'])->count();
        $this->assertEquals($expected, $out);
    }
}
