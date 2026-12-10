<?php

namespace Tests\Database;

use App\Hr2\Succession\PlanService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class Hr2SuccessionPlansTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }

        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        $this->withoutVite();
    }

    public function test_plans_and_candidate_fit_match_legacy_and_view_permission_is_enforced(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'app/System/hr.php';
            $service = new Atiera\Hr2\Succession\PlanService();
            $plans = $service->plans(true, '');
            echo json_encode([$plans, $service->candidates($plans)], JSON_THROW_ON_ERROR);
            PHP,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$legacyPlans, $legacyCandidates] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $service = app(PlanService::class);
        $this->assertEquals($legacyPlans, $service->plans(true, ''));
        $this->assertEquals($legacyCandidates, $service->candidates($legacyPlans));

        $this->actingAs($admin)->get('/hr2/succession/plans')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr2/succession/plans')->where('canManage', true)->where('plans', $legacyPlans)->where('candidates', $legacyCandidates));
        $outsider = (new User)->forceFill(['user_id' => 'succession-no-view', 'username' => 'No succession permission', 'is_active' => true]);
        $this->actingAs($outsider)->get('/hr2/succession/plans')->assertForbidden();
        $this->post('/hr2/succession/plans', ['action' => 'create', 'position_id' => 'pos-steward'])->assertForbidden();
    }

    public function test_manager_can_create_plans_and_manage_candidates(): void
    {
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $base = '/hr2/succession/plans';
        $positionId = 'pos-steward';

        $this->actingAs($admin)->from($base)->post($base, [
            'action' => 'create', 'position_id' => $positionId, 'incumbent' => 'emp-manager', 'risk' => 'High', 'notes' => 'Succession coverage for the test.',
        ])->assertRedirect()->assertSessionHas('success', 'Succession plan created.');
        $planId = DB::table('succession_plans')->where('position_id', $positionId)->value('plan_id');
        $this->assertNotNull($planId);

        $this->post($base, [
            'action' => 'add_candidate', 'plan_id' => $planId, 'employee_id' => 'emp-employee', 'readiness' => 'Ready now', 'development_plan' => 'Shadow the current lead.',
        ])->assertSessionHas('success', 'Candidate saved.');
        $this->assertDatabaseHas('succession_candidates', ['plan_id' => $planId, 'employee_id' => 'emp-employee', 'readiness' => 'Ready now']);

        $this->post($base, ['action' => 'remove_candidate', 'plan_id' => $planId, 'employee_id' => 'emp-employee'])->assertSessionHas('success', 'Candidate removed.');
        $this->assertDatabaseMissing('succession_candidates', ['plan_id' => $planId, 'employee_id' => 'emp-employee']);
        $this->post($base, ['action' => 'delete_plan', 'plan_id' => $planId])->assertSessionHas('info', 'Plan deleted.');
        $this->assertDatabaseMissing('succession_plans', ['plan_id' => $planId]);
    }
}
