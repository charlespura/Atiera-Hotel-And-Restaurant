<?php

namespace Tests\Database;

use App\Fin\Financials\ReportService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Process\Process;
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

    public function test_finance_reports_match_the_legacy_journal_and_enforce_permissions(): void
    {
        $reports = app(ReportService::class);
        $from = '2026-01-01';
        $to = '2026-12-31';
        $department = 'dept-kitchen';
        $mysql = config('database.connections.mysql');

        // Use a separate PHP process to load the legacy helpers.
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'app/System/hr.php';
            $reports = new Atiera\Fin\Financials\ReportService();
            echo json_encode([
                $reports->balances(null, $argv[2]),
                $reports->balances($argv[1], $argv[2], $argv[3]),
            ], JSON_THROW_ON_ERROR);
            PHP,
            $from, $to, $department,
        ], base_path('legacy'), [
            'APP_ENV' => 'local',
            'LOCAL_DB_HOST' => $mysql['host'],
            'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'],
            'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$legacyTrial, $legacyIncome] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $net = static fn (array $row): float => round((float) $row['debit'] - (float) $row['credit'], 2);
        $expectedNet = array_filter(array_map($net, array_column($legacyTrial, null, 'account_code')));
        $trial = $reports->trial($to);
        $newNet = array_map($net, array_column($trial['rows'], null, 'account_code'));

        $this->assertNotEmpty($legacyTrial);
        $this->assertSame($expectedNet, $newNet);
        $this->assertTrue($trial['matched']);
        $this->assertTrue($reports->balanceSheet($to)['matched']);
        $expectedIncome = 0.0;
        foreach ($legacyIncome as $row) {
            if (in_array($row['type'], ['Revenue', 'Expense'], true)) {
                $expectedIncome -= $net($row);
            }
        }
        $this->assertEqualsWithDelta($expectedIncome, $reports->income($from, $to, $department)['netIncome'], 0.001);

        $base = '/fin/financials/reports';
        $this->get($base . '.php?tab=income&department=dept-kitchen')->assertStatus(308)
            ->assertRedirect($base . '?tab=income&department=dept-kitchen');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->actingAs(User::findOrFail('user-accountant'));
        foreach (['summary', 'trial', 'income', 'balance', 'aging', 'tax'] as $tab) {
            $this->get($base . '?tab=' . $tab . '&to=' . $to)->assertInertia(fn (AssertableInertia $page) => $page
                ->component('fin/financials/reports')
                ->where('report.tab', $tab));
        }
    }

    public function test_fleet_fuel_posts_to_fin_and_counts_in_transport_costs(): void
    {
        $base = '/log2/fleet/costs';
        $date = date('Y-m-d');
        $odometer = (int) DB::table('fleet_vehicles')->where('vehicle_id', 'veh-hiace')->value('odometer') + 150;
        $before = (float) DB::table('fleet_fuel_logs')->where('vehicle_id', 'veh-hiace')->whereBetween('fuel_date', [date('Y-m-01'), $date])->sum('amount');
        $payload = [
            'vehicle_id' => 'veh-hiace', 'fuel_date' => $date, 'odometer' => $odometer, 'liters' => '40.5',
            'amount' => '2650.75', 'station' => 'Petron', 'receipt_no' => 'OR-1', 'paid_from' => '1010', 'department_id' => '',
        ];

        $this->get($base . '.php?tab=costs&from=2026-01-01')->assertStatus(308)->assertRedirect($base . '?tab=costs&from=2026-01-01');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->actingAs(User::findOrFail('user-accountant'))->post($base, $payload)->assertForbidden();
        $this->get($base . '?tab=fuel')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('log2/fleet/costs')->where('tab', 'costs')->where('tabs', ['costs' => 'Transport costs']));

        $this->actingAs(User::findOrFail('user-dispatcher'));
        $this->post($base, array_replace($payload, ['paid_from' => '5600']))
            ->assertSessionHas('danger', 'Choose the cash account the fuel was paid from.');
        $this->post($base, array_replace($payload, ['fuel_date' => date('Y-m-d', strtotime('+1 day'))]))
            ->assertSessionHas('danger', 'The fuel date cannot be in the future.');
        $this->post($base, $payload)->assertRedirect($base . '?tab=fuel')
            ->assertSessionHas('success', 'Fuel for NAB 1001 recorded and posted to FIN.');

        $fuel = DB::table('fleet_fuel_logs')->where('vehicle_id', 'veh-hiace')->where('receipt_no', 'OR-1')->sole();
        $this->assertSame('dept-logistics', $fuel->department_id);
        $this->assertSame('user-dispatcher', $fuel->created_by);
        $entry = DB::table('fin_journal')->where('source', 'Fuel')->where('source_id', $fuel->fuel_id)->sole();
        $this->assertSame('Fuel NAB 1001 · 40.5 L · Petron', $entry->description);
        $this->assertSame('Posted', $entry->status);
        $lines = DB::table('fin_journal_lines')->where('entry_id', $entry->entry_id)->orderBy('account_code')->get();
        $this->assertSame([['1010', 0.0, 2650.75, null, 'OR-1'], ['5600', 2650.75, 0.0, 'dept-logistics', 'NAB 1001']], $lines->map(fn ($line): array => [
            $line->account_code, (float) $line->debit, (float) $line->credit, $line->department_id, $line->memo,
        ])->all());
        $this->assertDatabaseHas('fin_budget_usage', ['source' => 'fleet_fuel_logs', 'source_id' => $fuel->fuel_id, 'kind' => 'Actual', 'account_code' => '5600', 'amount' => 2650.75, 'department_id' => 'dept-logistics']);
        $this->assertSame($odometer, (int) DB::table('fleet_vehicles')->where('vehicle_id', 'veh-hiace')->value('odometer'));

        $this->get($base . '?tab=costs')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('log2/fleet/costs')
            ->where('tab', 'costs')
            ->where('report.vehicles', fn ($vehicles) => abs(collect($vehicles)->firstWhere('vehicle_id', 'veh-hiace')['fuel'] - ($before + 2650.75)) < 0.001));
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('tab', 'fuel')
            ->where('logs', fn ($logs) => collect($logs)->contains('receipt_no', 'OR-1')));
    }

    public function test_fleet_vehicles_register_maintain_and_license_drivers(): void
    {
        $base = '/log2/fleet/vehicles';
        $vehicle = ['vehicle_id' => '', 'plate_no' => 'zzt-9 99!', 'name' => 'Test Van', 'type' => 'Van', 'seats' => '80', 'fuel_type' => 'Diesel', 'odometer' => '1000', 'department_id' => 'dept-logistics'];

        $this->get($base . '.php?tab=drivers')->assertStatus(308)->assertRedirect($base . '?tab=drivers');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->post($base, $vehicle)->assertForbidden();

        $this->actingAs(User::findOrFail('user-dispatcher'));
        $this->post($base, array_replace($vehicle, ['type' => 'Hovercraft']))->assertSessionHas('danger', 'Choose an active vehicle type and fuel type.');
        $this->post($base, $vehicle)->assertSessionHas('success', 'ZZT-9 99 saved.');
        $saved = DB::table('fleet_vehicles')->where('plate_no', 'ZZT-9 99')->sole();
        $this->assertSame(60, (int) $saved->seats);
        $this->assertSame('Available', $saved->status);
        $this->post($base, array_replace($vehicle, ['plate_no' => 'NAB 1001']))->assertSessionHas('danger', 'NAB 1001 is already registered.');
        $this->post($base, array_replace($vehicle, ['vehicle_id' => $saved->vehicle_id, 'odometer' => '900', 'status' => 'Available']))
            ->assertSessionHas('danger', 'The odometer cannot go down (last reading 1,000 km).');

        $this->post($base . '/maintenance', ['vehicle_id' => $saved->vehicle_id, 'issue' => ''])->assertSessionHas('danger', 'Describe what needs fixing.');
        $this->post($base . '/maintenance', ['vehicle_id' => $saved->vehicle_id, 'issue' => 'Brakes squeal', 'type' => 'Repair', 'priority' => 'High'])
            ->assertRedirect($base . '?tab=vehicles&id=' . $saved->vehicle_id);
        $order = DB::table('maintenance_orders')->where('vehicle_id', $saved->vehicle_id)->sole();
        $this->assertSame(['Vehicle ZZT-9 99', 'emp-dispatcher', 'Repair', 'High', 'Brakes squeal'], [$order->location, $order->employee_id, $order->type, $order->priority, $order->issue]);
        $this->assertMatchesRegularExpression('/^WO-\d{4}-\d{4}$/', $order->wo_no);
        $this->assertSame('Under maintenance', DB::table('fleet_vehicles')->where('vehicle_id', $saved->vehicle_id)->value('status'));
        $this->assertTrue(DB::table('notifications')->where('source_table', 'maintenance_orders')->where('source_id', $order->wo_id)->exists());

        $this->post($base . '/drivers', ['employee_id' => 'emp-employee', 'license_no' => 'n02-11 22', 'license_type' => 'Non-professional', 'license_expiry' => '2030-01-31', 'is_active' => '1'])
            ->assertSessionHas('success', fn (string $message) => str_ends_with($message, ' saved as a driver. Give their account the Driver role in Roles & Permissions so they can see their trips.'));
        $this->assertDatabaseHas('fleet_drivers', ['employee_id' => 'emp-employee', 'license_no' => 'N02-1122', 'license_type' => 'Non-professional', 'is_active' => 1]);
        $this->post($base . '/drivers', ['employee_id' => 'emp-employee', 'license_no' => 'N02-1122', 'license_type' => 'Professional', 'license_expiry' => '2030-01-31', 'is_active' => '0']);
        $this->assertDatabaseHas('fleet_drivers', ['employee_id' => 'emp-employee', 'license_type' => 'Professional', 'is_active' => 0]);

        $this->get($base . '?id=' . $saved->vehicle_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('log2/fleet/vehicles')->where('view.plate_no', 'ZZT-9 99')->has('detail.orders', 1));
        $this->get($base . '?tab=drivers')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('drivers', fn ($drivers) => collect($drivers)->contains('employee_id', 'emp-employee')));
    }

    public function test_adm_pages_read_the_existing_schema(): void
    {
        $this->actingAs(User::findOrFail('user-admin'));

        foreach (['facilities', 'legal', 'records', 'visitors'] as $page) {
            $this->get('/adm/administrative/' . $page)->assertOk();
        }
    }
}
