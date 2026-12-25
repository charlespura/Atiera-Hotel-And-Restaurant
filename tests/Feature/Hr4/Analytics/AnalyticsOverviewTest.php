<?php

namespace Tests\Feature\Hr4\Analytics;

use App\Hr4\Analytics\OverviewService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

/**
 * The figures are MariaDB queries (checked against legacy in tests/Database/Hr4AnalyticsOverviewTest.php); here a stub
 * records what the page asks for, so access, the period and the department limit are checked without the HR tables.
 */
final class AnalyticsOverviewTest extends TestCase
{
    private string $base = '/hr4/analytics/overview';

    /** @var list<array{0: bool, 1: string, 2: int}> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        $calls = &$this->calls;
        $this->app->instance(OverviewService::class, new class($calls) extends OverviewService
        {
            public function __construct(private array &$calls) {}

            public function figures(bool $deptOnly, string $dept, int $days): array
            {
                $this->calls[] = [$deptOnly, $dept, $days];

                return [
                    'headcount' => 40, 'newHires' => 3, 'separated' => 2, 'turnover' => 4.8, 'openPostings' => 1,
                    'stageCounts' => ['New' => 4, 'Hired' => 2], 'timeToHire' => '12.5', 'acceptance' => 50.0,
                    'byDept' => [['label' => 'Kitchen', 'n' => 25], ['label' => 'No department', 'n' => 15]],
                    'attendance30' => 300, 'anomalies30' => 5, 'late30' => 90, 'leave30' => 2.5, 'completion' => null,
                    'mandatoryGap' => 0, 'payroll' => [[
                        'period_id' => 'nov-1', 'label' => 'Nov 1-15', 'gross_pay' => '120000.50',
                        'net_pay' => '104000.25', 'total_deductions' => '16000.25',
                    ]],
                ];
            }
        });
    }

    public function test_only_analytics_viewers_can_open_it_and_the_old_address_redirects(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->get($this->base.'.php?days=30')->assertStatus(308)->assertRedirect($this->base.'?days=30');
        $this->assertSame([], $this->calls);
    }

    public function test_hr_admins_see_every_department_for_the_chosen_period(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['analytics.view' => 'all']));
        $this->get($this->base.'?days=30')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr4/analytics/overview')->where('days', 30)->where('deptOnly', false)
            ->where('figures.applications', 6)->where('figures.timeToHire', '12.5')->missing('figures.byDept')
            ->where('charts.stages.labels', OverviewService::STAGES)->where('charts.stages.values', [4, 0, 0, 0, 0, 0, 2, 0, 0])
            ->where('charts.departments.labels', ['Kitchen', 'No department'])->where('charts.departments.values', [25, 15])
            ->where('charts.payroll', [[
                'id' => 'nov-1', 'label' => 'Nov 1-15', 'gross' => 120000.5, 'net' => 104000.25, 'deductions' => 16000.25,
            ]]));
        $this->get($this->base.'?days=7')->assertInertia(fn (AssertableInertia $page) => $page->where('days', 90));
        $this->get($this->base.'?days=365')->assertInertia(fn (AssertableInertia $page) => $page->where('days', 365));
        $this->assertSame([[false, '', 30], [false, '', 90], [false, '', 365]], $this->calls);
    }

    public function test_department_managers_see_their_own_department(): void
    {
        $user = Hr4Schema::user('mgr', ['analytics.view' => 'department']);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'mgr', 'department_id' => 'd-kitchen', 'first_name' => 'Ana', 'last_name' => 'Cruz']);
        $this->actingAs($user)->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('deptOnly', true)->where('days', 90));
        $this->assertSame([[true, 'd-kitchen', 90]], $this->calls);
    }
}
