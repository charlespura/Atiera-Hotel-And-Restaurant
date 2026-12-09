<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class MigratedWorkflowsTest extends TestCase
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
        $auditDisabled = getenv('HR3_AUDIT_DISABLED');
        // Audit uses a separate connection and would survive the workflow rollback.
        putenv('HR3_AUDIT_DISABLED=1');
        $this->beforeApplicationDestroyed(function () use ($auditDisabled): void {
            try {
                DB::rollBack();
            } finally {
                putenv($auditDisabled === false ? 'HR3_AUDIT_DISABLED' : 'HR3_AUDIT_DISABLED=' . $auditDisabled);
            }
        });
        $this->withoutVite();
    }

    public function test_purchase_request_goes_from_department_review_to_a_finance_commitment(): void
    {
        $manager = User::findOrFail('user-manager');
        $employee = User::findOrFail('user-employee');
        $admin = User::findOrFail('user-admin');
        $accountant = User::findOrFail('user-accountant');
        $year = (int) date('Y');

        DB::table('fin_budgets')->upsert([[
            'budget_id' => (string) Str::uuid(),
            'fiscal_year' => $year,
            'department_id' => 'dept-kitchen',
            'account_code' => '5900',
            'amount' => 1000000,
        ]], ['fiscal_year', 'department_id', 'account_code'], ['amount']);

        $base = '/log1/logistics/requests';
        $this->actingAs($manager)->get($base . '?tab=new')->assertRedirect($base . '/create');
        $this->get($base . '/create?prefill=low')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('log1/logistics/requests/create')
                ->has('prefill.0'));
        $this->actingAs($manager)->post($base, [
            'purpose' => 'Kitchen request from the Laravel workflow test',
            'lines' => [['description' => 'Kitchen supplies', 'qty' => '2', 'cost' => '50', 'account' => '5900']],
        ])->assertRedirect();

        $id = DB::table('purchase_requests')->where('purpose', 'Kitchen request from the Laravel workflow test')->value('pr_id');
        $this->assertNotNull($id);
        $this->assertDatabaseHas('purchase_requests', ['pr_id' => $id, 'status' => 'Pending', 'estimated_total' => 100]);

        $this->post($base . '/' . $id . '/review', ['decision' => 'approve'])
            ->assertSessionHas('danger', 'You cannot approve your own request. Another approver must review it.');
        $this->actingAs($employee)->post($base . '/' . $id . '/review', ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($admin)->post($base . '/' . $id . '/review', ['decision' => 'approve'])
            ->assertRedirect($base . '/' . $id);
        $this->assertDatabaseHas('purchase_requests', ['pr_id' => $id, 'status' => 'Budget check', 'manager_by' => $admin->user_id]);

        $this->actingAs($accountant)->post($base . '/' . $id . '/budget', ['decision' => 'approve'])
            ->assertRedirect($base . '/' . $id);
        $this->assertDatabaseHas('purchase_requests', ['pr_id' => $id, 'status' => 'Approved', 'budget_by' => $accountant->user_id]);
        $this->assertDatabaseHas('fin_budget_usage', [
            'source' => 'purchase_requests', 'source_id' => $id, 'kind' => 'Committed', 'amount' => 100,
        ]);

        $this->actingAs($manager)->post($base . '/' . $id . '/cancel')->assertRedirect($base . '/' . $id);
        $this->assertDatabaseHas('purchase_requests', ['pr_id' => $id, 'status' => 'Cancelled']);
        $this->assertDatabaseMissing('fin_budget_usage', ['source' => 'purchase_requests', 'source_id' => $id]);
    }

    public function test_finance_budget_copy_and_department_visibility(): void
    {
        $manager = User::findOrFail('user-manager');
        $financeManager = User::findOrFail('user-finmanager');
        $year = 2099;
        $base = '/fin/financials/budgets';
        $payload = ['year' => $year - 1, 'department_id' => 'dept-kitchen', 'account_code' => '5900', 'amount' => '120.17'];

        $this->get($base . '.php?year=' . $year)->assertStatus(308)->assertRedirect($base . '?year=' . $year);
        $this->actingAs($manager)->post($base, $payload)->assertForbidden();

        $this->actingAs($financeManager)->post($base, $payload)->assertRedirect($base . '?year=' . ($year - 1));
        $this->post($base, array_replace($payload, ['department_id' => 'dept-finance']))->assertRedirect();
        $this->post($base . '/copy', ['year' => $year])->assertSessionHas('success', '2 budget line(s) copied from 2098. Adjust them as needed.');
        $this->post($base . '/copy', ['year' => $year])->assertSessionHas('info', 'Nothing new to copy.');
        $this->assertDatabaseHas('fin_budgets', ['department_id' => 'dept-kitchen', 'fiscal_year' => $year, 'amount' => 120.17]);

        $this->actingAs($manager)->get($base . '?year=' . $year . '&department=dept-finance&account=5900')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('fin/financials/budgets')
                ->where('canManage', false)
                ->where('detail', null)
                ->has('rows', 1)
                ->where('rows.0.department_id', 'dept-kitchen'));
    }

    public function test_adm_pages_read_the_existing_schema(): void
    {
        $this->actingAs(User::findOrFail('user-admin'));

        foreach (['facilities', 'legal', 'records', 'visitors'] as $page) {
            $this->get('/adm/administrative/' . $page)->assertOk();
        }
    }
}
