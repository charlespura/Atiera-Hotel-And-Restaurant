<?php

namespace Tests\Database;

use App\Fin\Financials\ReportService;
use App\Models\User;
use App\Support\FieldCrypto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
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

    public function test_fleet_guest_transfer_runs_from_request_to_folio(): void
    {
        $base = '/log2/fleet/trips';
        $day = date('Y-m-d', strtotime('+45 days'));
        $request = [
            'trip_type' => 'Guest transfer', 'passengers' => '2', 'purpose' => 'Airport pickup', 'pickup' => 'NAIA Terminal 3', 'destination' => 'Hotel',
            'depart_date' => $day, 'depart_time' => '09:00', 'return_date' => $day, 'return_time' => '11:00', 'reservation_id' => 'res-4', 'charge_amount' => '1750',
        ];

        $this->get($base . '.php?id=x')->assertStatus(308)->assertRedirect($base . '?id=x');
        $this->actingAs(User::findOrFail('user-frontdesk'));
        $this->post($base, array_replace($request, ['reservation_id' => '']))->assertRedirect($base . '?new=1')
            ->assertSessionHas('danger', 'Choose the guest reservation for the transfer.');
        $this->post($base, array_replace($request, ['return_time' => '08:00']))->assertSessionHas('danger', 'Enter a departure from now on and a return after it.');
        $this->post($base, $request)->assertSessionHas('success');
        $trip = DB::table('fleet_trips')->where('purpose', 'Airport pickup')->where('reservation_id', 'res-4')->sole();
        $this->assertSame(['Requested', 1750.0, 2], [$trip->status, (float) $trip->charge_amount, (int) $trip->passengers]);
        $this->assertMatchesRegularExpression('/^TRP-\d{4}-\d{4}$/', $trip->trip_no);
        $this->post($base . '/' . $trip->trip_id . '/approve', ['vehicle_id' => 'veh-innova', 'driver_id' => 'emp-driver'])->assertForbidden();

        $this->actingAs(User::findOrFail('user-dispatcher'));
        $this->get($base . '?id=' . $trip->trip_id)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('log2/fleet/trips')->where('detail.canAssign', true)->where('detail.drivers', fn ($drivers) => collect($drivers)->contains('value', 'emp-driver')));
        $this->post($base . '/' . $trip->trip_id . '/reject', ['note' => ''])->assertSessionHas('danger', 'Write why the trip is rejected.');
        $this->post($base . '/' . $trip->trip_id . '/approve', ['vehicle_id' => 'veh-innova', 'driver_id' => 'emp-driver'])
            ->assertSessionHas('success', $trip->trip_no . ' approved: NAB 2002 with ' . DB::table('employees')->where('employee_id', 'emp-driver')->selectRaw("CONCAT(first_name, ' ', last_name) AS n")->value('n') . '.');
        $this->assertTrue(DB::table('notifications')->where('source_table', 'fleet_trips')->where('source_id', $trip->trip_id)->where('recipient_id', 'user-driver')->exists());

        $this->actingAs(User::findOrFail('user-driver'));
        $odometer = (int) DB::table('fleet_vehicles')->where('vehicle_id', 'veh-innova')->value('odometer');
        $this->post($base . '/' . $trip->trip_id . '/start', ['odometer_start' => $odometer - 1])->assertSessionHas('danger');
        $this->post($base . '/' . $trip->trip_id . '/start', ['odometer_start' => $odometer])->assertSessionHas('success', $trip->trip_no . ' started. Drive safely.');
        $this->assertSame('On trip', DB::table('fleet_vehicles')->where('vehicle_id', 'veh-innova')->value('status'));
        $this->post($base . '/' . $trip->trip_id . '/finish', ['odometer_end' => $odometer + 64, 'liters' => '10', 'fuel_amount' => '650', 'station' => 'Shell', 'paid_from' => '1010'])
            ->assertSessionHas('success', $trip->trip_no . ' completed: 64 km. The transfer fee of ₱1,750.00 is on the guest folio.');

        $this->assertSame(['Available', $odometer + 64], [DB::table('fleet_vehicles')->where('vehicle_id', 'veh-innova')->value('status'), (int) DB::table('fleet_vehicles')->where('vehicle_id', 'veh-innova')->value('odometer')]);
        $fuel = DB::table('fleet_fuel_logs')->where('trip_id', $trip->trip_id)->sole();
        $this->assertSame([650.0, 'user-driver'], [(float) $fuel->amount, $fuel->created_by]);
        $this->assertTrue(DB::table('fin_journal')->where('source', 'Fuel')->where('source_id', $fuel->fuel_id)->exists());
        $folio = DB::table('hotel_folio_items')->where('source', 'fleet_trips')->where('source_id', $trip->trip_id)->sole();
        $this->assertSame([1750.0, 'res-4', 'Transfer ' . $trip->trip_no . ': NAIA Terminal 3 → Hotel'], [(float) $folio->amount, $folio->reservation_id, $folio->description]);
        $this->post($base . '/' . $trip->trip_id . '/cancel')->assertForbidden();
        $this->actingAs(User::findOrFail('user-dispatcher'))->post($base . '/' . $trip->trip_id . '/cancel')->assertSessionHas('danger', 'Only a trip that has not started can be cancelled.');
    }

    public function test_finance_ledger_drafts_posts_and_reverses_manual_entries(): void
    {
        $base = '/fin/financials/ledger';
        $lines = [
            ['account' => '5900', 'department_id' => 'dept-kitchen', 'debit' => '1200.50', 'credit' => '', 'memo' => 'Accrual'],
            ['account' => '1010', 'department_id' => '', 'debit' => '', 'credit' => '1200.50', 'memo' => ''],
            ['account' => '', 'department_id' => '', 'debit' => '', 'credit' => '', 'memo' => ''],
        ];

        $this->get($base . '.php?tab=gl&account=1010')->assertStatus(308)->assertRedirect($base . '?tab=gl&account=1010');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->actingAs(User::findOrFail('user-accountant'));
        $this->post($base, ['entry_date' => date('Y-m-d'), 'description' => 'Test accrual', 'lines' => [$lines[0]]])
            ->assertSessionHas('danger', 'A journal entry needs at least two lines.');
        $this->post($base, ['entry_date' => date('Y-m-d'), 'description' => 'Test accrual', 'lines' => [$lines[0], array_replace($lines[1], ['credit' => '1000'])]])
            ->assertSessionHas('danger', fn (string $m) => str_starts_with($m, 'The journal entry does not balance'));
        $this->post($base, ['entry_date' => date('Y-m-d'), 'description' => 'Test accrual', 'lines' => $lines])
            ->assertSessionHas('success', 'Journal entry saved as Draft. Another person with posting rights must post it.');
        $entry = DB::table('fin_journal')->where('description', 'Test accrual')->sole();
        $this->assertSame(['Draft', 'Manual', 'user-accountant'], [$entry->status, $entry->source, $entry->created_by]);
        $this->assertSame(2, DB::table('fin_journal_lines')->where('entry_id', $entry->entry_id)->count());
        $this->post($base . '/' . $entry->entry_id . '/post')->assertForbidden();

        $this->actingAs(User::findOrFail('user-finmanager'));
        $this->post($base . '/' . $entry->entry_id . '/post')->assertRedirect()->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 300]);
        $this->post($base . '/' . $entry->entry_id . '/post')->assertSessionHas('success', $entry->entry_no . ' posted.');
        $this->assertSame(['Posted', 'user-finmanager'], [DB::table('fin_journal')->where('entry_id', $entry->entry_id)->value('status'), DB::table('fin_journal')->where('entry_id', $entry->entry_id)->value('approved_by')]);

        $this->post($base . '/' . $entry->entry_id . '/reverse', ['reason' => 'Wrong month'])->assertSessionHas('success', 'Reversing entry posted.');
        $reversal = DB::table('fin_journal')->where('source', 'Reversal')->where('source_id', $entry->entry_id)->sole();
        $this->assertSame('Reversal of ' . $entry->entry_no . ': Wrong month', $reversal->description);
        $this->assertEquals(1200.50, DB::table('fin_journal_lines')->where('entry_id', $reversal->entry_id)->where('account_code', '1010')->value('debit'));
        $this->post($base . '/' . $entry->entry_id . '/reverse')->assertSessionHas('danger', 'This entry was already reversed.');

        $this->post($base . '/accounts', ['account_code' => '1010', 'name' => 'Cash in bank', 'type' => 'Asset', 'is_cash' => '1', 'is_active' => '0'])
            ->assertSessionHas('danger', 'The system posts to 1010 automatically, so it cannot be deactivated. You can rename it.');
        $this->post($base . '/accounts', ['account_code' => '59-99', 'name' => 'Test expense', 'type' => 'Expense', 'is_cash' => '1', 'is_active' => '1'])
            ->assertSessionHas('success', 'Account 5999 saved.');
        $this->assertDatabaseHas('fin_accounts', ['account_code' => '5999', 'type' => 'Expense', 'is_cash' => 0]);

        foreach (['journal', 'new', 'accounts', 'gl'] as $tab) {
            $this->get($base . '?tab=' . $tab)->assertInertia(fn (AssertableInertia $page) => $page->component('fin/financials/ledger')->where('tab', $tab));
        }
        $this->get($base . '?tab=gl&account=5900&from=' . date('Y-01-01'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('data.rows', fn ($rows) => collect($rows)->contains('entry_id', $entry->entry_id)));
    }

    public function test_finance_payables_bill_approve_and_release_a_supplier_payment(): void
    {
        $base = '/fin/financials/payables';
        $year = (int) date('Y');
        DB::table('fin_budgets')->where('fiscal_year', $year)->where('department_id', 'dept-kitchen')->where('account_code', '5400')->delete();
        DB::table('fin_budgets')->insert(['budget_id' => (string) Str::uuid(), 'fiscal_year' => $year, 'department_id' => 'dept-kitchen', 'account_code' => '5400', 'amount' => 50000000, 'updated_at' => now()]);
        $bill = ['supplier_id' => 'sup-cool', 'department_id' => 'dept-kitchen', 'account_code' => '5400', 'description' => 'Aircon cleaning', 'training_session_id' => '',
            'supplier_invoice_no' => 'TEST-INV-77', 'invoice_date' => date('Y-m-d'), 'net_amount' => '10000', 'vat' => '1', 'override_reason' => ''];

        $this->get($base . '.php?tab=bills')->assertStatus(308)->assertRedirect($base . '?tab=bills');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->actingAs(User::findOrFail('user-accountant'));
        $this->post($base . '/bills/direct', array_replace($bill, ['description' => '']))
            ->assertSessionHas('danger', 'Fill in the supplier, department, expense account, invoice number, date, amount and description.');
        $this->post($base . '/bills/direct', $bill)->assertSessionHas('success', fn (string $m) => str_ends_with($m, ' recorded. The payment voucher waits for the Finance Manager.'));
        $this->post($base . '/bills/direct', $bill)->assertSessionHas('danger', 'Invoice TEST-INV-77 from CoolTech Aircon Services is already recorded.');

        $row = DB::table('fin_bills')->where('supplier_invoice_no', 'TEST-INV-77')->sole();
        $this->assertSame([10000.0, 1200.0, 11200.0, 200.0, 'No PO'], [(float) $row->net_amount, (float) $row->vat_amount, (float) $row->gross_amount, (float) $row->ewt_amount, $row->match_status]);
        $voucher = DB::table('fin_vouchers')->where('source_type', 'fin_bills')->where('source_id', $row->bill_id)->sole();
        $this->assertSame(['Pending approval', 11000.0, 'user-accountant'], [$voucher->status, (float) $voucher->net_amount, $voucher->prepared_by]);
        $this->assertDatabaseHas('fin_budget_usage', ['source' => 'fin_bills', 'source_id' => $row->bill_id, 'kind' => 'Actual', 'amount' => 10000]);
        $this->post($base . '/vouchers/' . $voucher->voucher_id . '/approve')->assertForbidden();

        $this->actingAs(User::findOrFail('user-finmanager'))->withSession(['step_up_until' => time() + 300]);
        $this->post($base . '/vouchers/' . $voucher->voucher_id . '/approve')->assertSessionHas('success', $voucher->voucher_no . ' approved. The cashier can release it.');
        $this->post($base . '/vouchers/' . $voucher->voucher_id . '/release', ['method' => 'Bank transfer', 'reference_no' => 'T-1', 'cash_account' => '1010'])
            ->assertSessionHas('danger', 'You prepared or approved it. Another person must release it.');

        $this->actingAs(User::findOrFail('user-finance'))->withSession(['step_up_until' => time() + 300]);
        $this->post($base . '/vouchers/' . $voucher->voucher_id . '/release', ['method' => 'Check', 'reference_no' => '', 'cash_account' => '1010'])
            ->assertSessionHas('danger', 'Enter the check number or bank transfer reference.');
        $this->post($base . '/vouchers/' . $voucher->voucher_id . '/release', ['method' => 'Check', 'reference_no' => 'CHK-9', 'cash_account' => '1010'])
            ->assertSessionHas('success', $voucher->voucher_no . ' released: ₱11,000.00 to CoolTech Aircon Services.');
        $this->assertSame('Paid', DB::table('fin_bills')->where('bill_id', $row->bill_id)->value('status'));
        $this->assertSame(['Released', 'Check', 'CHK-9', 'user-finance'], array_values((array) DB::table('fin_vouchers')->where('voucher_id', $voucher->voucher_id)->select('status', 'method', 'reference_no', 'released_by')->first()));
        $payment = DB::table('fin_journal')->where('source', 'Payment')->where('source_id', $voucher->voucher_id)->sole();
        $lines = DB::table('fin_journal_lines')->where('entry_id', $payment->entry_id)->orderBy('account_code')->get()->map(fn ($l) => [$l->account_code, (float) $l->debit, (float) $l->credit])->all();
        $this->assertSame([['1010', 0.0, 11000.0], ['2000', 11200.0, 0.0], ['2150', 0.0, 200.0]], $lines);

        $this->actingAs(User::findOrFail('user-accountant'));
        $this->post($base . '/bills/' . $row->bill_id . '/void', ['reason' => 'Duplicate'])->assertSessionHas('danger', 'Only an unpaid bill can be voided.');
        foreach (['vouchers', 'bills'] as $tab) {
            $this->get($base . '?tab=' . $tab)->assertInertia(fn (AssertableInertia $page) => $page->component('fin/financials/payables')->where('tab', $tab));
        }
        $this->get($base . '?voucher=' . $row->bill_id)->assertInertia(fn (AssertableInertia $page) => $page->where('voucher.voucher.voucher_id', $voucher->voucher_id));
    }

    public function test_finance_receivables_invoice_collect_and_void(): void
    {
        $base = '/fin/financials/receivables';
        $customer = ['customer_id' => '', 'name' => 'Test Lagoon Events', 'type' => 'Corporate', 'contact_person' => 'Ana', 'email' => 'not-an-email', 'phone' => '', 'address' => '',
            'tin' => '123-456-789-000x', 'credit_limit' => '1000', 'terms_days' => '15', 'is_active' => '1'];

        $this->get($base . '.php?tab=customers')->assertStatus(308)->assertRedirect($base . '?tab=customers');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->actingAs(User::findOrFail('user-accountant'));
        $this->post($base . '/customers', $customer)->assertSessionHas('danger', 'Enter a valid email address.');
        $this->post($base . '/customers', array_replace($customer, ['name' => 'Acme Corporation', 'email' => '']))->assertSessionHas('danger', 'A customer with that name already exists.');
        $this->post($base . '/customers', array_replace($customer, ['email' => 'ana@lagoon.test']))->assertSessionHas('success', 'Customer saved.');
        $saved = DB::table('fin_customers')->where('name', 'Test Lagoon Events')->sole();
        $this->assertSame(['123-456-789-000', 1000.0, 15], [$saved->tin, (float) $saved->credit_limit, (int) $saved->terms_days]);
        $this->assertStringStartsWith('CUS-', $saved->code);

        $date = date('Y-m-d');
        $invoice = ['customer_id' => $saved->customer_id, 'invoice_date' => $date, 'due_date' => '', 'description' => 'Team dinner', 'vat' => '1', 'lines' => [
            ['description' => 'Dinner buffet', 'account' => '4000', 'department_id' => 'dept-front', 'amount' => '1000'],
            ['description' => '', 'account' => '4000', 'department_id' => '', 'amount' => ''],
        ]];
        $this->post($base . '/invoices', array_replace($invoice, ['lines' => [['description' => 'No account', 'account' => '1000', 'department_id' => '', 'amount' => '5']]]))
            ->assertSessionHas('danger', 'Each line needs a description, a revenue account and an amount before VAT.');
        $this->post($base . '/invoices', $invoice)
            ->assertSessionHas('success', fn (string $m) => str_ends_with($m, ' recorded: ₱1,120.00 due ' . date('M j, Y', strtotime($date . ' +15 days')) . '.'))
            ->assertSessionHas('warning', 'Test Lagoon Events is now over its credit limit of ₱1,000.00. Ask for payment before extending more credit.');
        $row = DB::table('fin_invoices')->where('customer_id', $saved->customer_id)->sole();
        $this->assertSame([1000.0, 120.0, 1120.0, 'Unpaid'], [(float) $row->net_amount, (float) $row->vat_amount, (float) $row->total, $row->status]);
        $entry = DB::table('fin_journal')->where('source', 'Sales invoice')->where('source_id', $row->invoice_id)->sole();
        $lines = DB::table('fin_journal_lines')->where('entry_id', $entry->entry_id)->orderBy('account_code')->get()->map(fn ($l) => [$l->account_code, (float) $l->debit, (float) $l->credit])->all();
        $this->assertSame([['1110', 1120.0, 0.0], ['2200', 0.0, 120.0], ['4000', 0.0, 1000.0]], $lines);

        $pay = ['invoice_id' => $row->invoice_id, 'customer_id' => $saved->customer_id, 'amount' => '500', 'method' => 'Bank transfer', 'received_date' => $date, 'reference_no' => '', 'deposit_account' => '1010', 'notes' => ''];
        $this->post($base . '/collections', $pay)->assertSessionHas('danger', 'Enter the check, transfer or card reference number.');
        $this->post($base . '/collections', array_replace($pay, ['amount' => '2000', 'reference_no' => 'BT-1']))->assertSessionHas('danger', 'The amount is more than the invoice balance of ₱1,120.00.');
        $this->post($base . '/collections', array_replace($pay, ['reference_no' => 'BT-1']))
            ->assertSessionHas('success', fn (string $m) => str_ends_with($m, ': ₱500.00 from Test Lagoon Events.'));
        $paid = DB::table('fin_invoices')->where('invoice_id', $row->invoice_id)->first();
        $this->assertSame(['Partially paid', 500.0], [$paid->status, (float) $paid->paid_amount]);
        $this->post($base . '/invoices/' . $row->invoice_id . '/void', ['reason' => 'Wrong'])->assertSessionHas('danger', 'Only an invoice with no payments can be voided.');
        $this->post($base . '/collections', array_replace($pay, ['amount' => '620', 'reference_no' => 'BT-2']))->assertRedirect($base . '?id=' . $row->invoice_id);
        $this->assertSame('Paid', DB::table('fin_invoices')->where('invoice_id', $row->invoice_id)->value('status'));

        $this->post($base . '/collections', ['customer_id' => $saved->customer_id, 'amount' => '3000', 'method' => 'Cash', 'reference_no' => '', 'deposit_account' => '', 'notes' => 'Deposit'])
            ->assertRedirect($base . '?tab=collections');
        $advance = DB::table('fin_collections')->where('customer_id', $saved->customer_id)->whereNull('invoice_id')->sole();
        $advanceLines = DB::table('fin_journal_lines')->join('fin_journal', 'fin_journal.entry_id', '=', 'fin_journal_lines.entry_id')
            ->where('fin_journal.source', 'Collection')->where('fin_journal.source_id', $advance->collection_id)->orderBy('account_code')
            ->get()->map(fn ($l) => [$l->account_code, (float) $l->debit, (float) $l->credit])->all();
        $this->assertSame([['1000', 3000.0, 0.0], ['2300', 0.0, 3000.0]], $advanceLines);

        $this->post($base . '/invoices', array_replace($invoice, ['vat' => '0']));
        $second = DB::table('fin_invoices')->where('customer_id', $saved->customer_id)->where('status', 'Unpaid')->sole();
        $this->assertSame(1000.0, (float) $second->total);
        $this->post($base . '/invoices/' . $second->invoice_id . '/void', ['reason' => 'Wrong customer'])->assertSessionHas('info', $second->invoice_no . ' voided and reversed in the ledger.');
        $this->assertSame('Void', DB::table('fin_invoices')->where('invoice_id', $second->invoice_id)->value('status'));
        $this->assertDatabaseHas('fin_journal', ['source' => 'Reversal', 'description' => 'Void ' . $second->invoice_no . ': Wrong customer']);

        foreach (['invoices', 'collections', 'customers'] as $tab) {
            $this->get($base . '?tab=' . $tab)->assertInertia(fn (AssertableInertia $page) => $page->component('fin/financials/receivables')->where('tab', $tab));
        }
        $this->get($base . '?id=' . $row->invoice_id)->assertInertia(fn (AssertableInertia $page) => $page->where('view.invoice.status', 'Paid')->has('view.collections', 2));
        $this->get($base . '?tab=customers&customer=' . $saved->customer_id)->assertInertia(fn (AssertableInertia $page) => $page->where('data.customer.name', 'Test Lagoon Events'));
    }

    public function test_log1_suppliers_add_accredit_and_blacklist(): void
    {
        $base = '/log1/logistics/suppliers';
        $supplier = ['supplier_id' => '', 'name' => 'Test Bakery Supply', 'category' => 'Food & beverage', 'contact_person' => 'Lito', 'phone' => '', 'email' => '',
            'address' => '', 'tin' => '', 'vat_registered' => '0', 'ewt_rate' => '0.0200', 'payment_terms_days' => '400'];

        $this->get($base . '.php?status=Pending')->assertStatus(308)->assertRedirect($base . '?status=Pending');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->actingAs(User::findOrFail('user-accountant'))->get($base)->assertOk();
        $this->post($base, $supplier)->assertForbidden();

        $this->actingAs(User::findOrFail('user-procurement'));
        $this->post($base, array_replace($supplier, ['name' => 'Fresh Harvest Produce']))->assertSessionHas('danger', 'A supplier with that name already exists.');
        $this->post($base, array_replace($supplier, ['category' => 'Spaceships']))->assertSessionHas('danger', 'Choose an active supplier category.');
        $this->post($base, $supplier)->assertSessionHas('success', 'Supplier added. Accredit it before sending purchase orders.');
        $row = DB::table('suppliers')->where('name', 'Test Bakery Supply')->sole();
        $this->assertSame(['Pending', 0, 0.02, 180], [$row->status, (int) $row->vat_registered, (float) $row->ewt_rate, (int) $row->payment_terms_days]);
        $this->assertStringStartsWith('SUP-', $row->code);

        $review = $base . '/' . $row->supplier_id . '/review';
        $this->post($review, ['status' => 'Accredited', 'status_note' => ''])->assertSessionHas('danger', 'Add the supplier\'s TIN (from their BIR 2303) before accrediting.');
        $this->post($base, array_replace($supplier, ['supplier_id' => $row->supplier_id, 'tin' => '201-555-999-000 x']))->assertSessionHas('success', 'Supplier saved.');
        $this->assertSame('201-555-999-000', DB::table('suppliers')->where('supplier_id', $row->supplier_id)->value('tin'));
        $this->post($review, ['status' => 'Accredited', 'status_note' => 'Documents checked'])->assertSessionHas('success', 'Test Bakery Supply is now accredited.');
        $this->post($review, ['status' => 'Blacklisted', 'status_note' => ''])->assertSessionHas('danger', 'Write why the supplier is blacklisted.');
        $this->post($review, ['status' => 'Blacklisted', 'status_note' => 'Spoiled goods'])->assertRedirect($base . '?id=' . $row->supplier_id);
        $this->assertSame(['Blacklisted', 'Spoiled goods', 'user-procurement'], array_values((array) DB::table('suppliers')->where('supplier_id', $row->supplier_id)->select('status', 'status_note', 'reviewed_by')->first()));

        $this->get($base . '?status=Blacklisted&q=Bakery')->assertInertia(fn (AssertableInertia $page) => $page->component('log1/logistics/suppliers')->has('suppliers', 1)->where('suppliers.0.name', 'Test Bakery Supply'));
        $this->get($base . '?id=sup-cool')->assertInertia(fn (AssertableInertia $page) => $page->where('view.name', 'CoolTech Aircon Services')->has('detail.orders'));
        $this->get($base . '?edit=new')->assertInertia(fn (AssertableInertia $page) => $page->where('editing', [])->where('categories', fn ($c) => collect($c)->contains('Food & beverage')));
    }

    public function test_log1_documents_register_chain_and_attachments(): void
    {
        $base = '/log1/logistics/documents';
        $disk = Storage::fake('legacy_private');
        config(['filesystems.disks.legacy_private.root' => $disk->path('')]);

        $this->get($base . '.php?q=PR-0003')->assertStatus(308)->assertRedirect($base . '?q=PR-0003');
        $this->get($base . '.php?download=abc')->assertStatus(308)->assertRedirect($base . '/files/abc');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();

        // A department head sees only the kitchen's documents.
        $this->actingAs(User::findOrFail('user-manager'));
        $this->get($base . '?type=maintenance_orders&id=wo-1')->assertInertia(fn (AssertableInertia $page) => $page->where('view', null));
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->component('log1/logistics/documents')->where('allDepartments', false)
            ->where('docs', fn ($docs) => collect($docs)->every(fn ($d) => $d['department_id'] === 'dept-kitchen')));
        $this->post($base, ['doc_type' => 'maintenance_orders', 'doc_id' => 'wo-1', 'title' => 'x'])->assertNotFound();

        $this->actingAs(User::findOrFail('user-procurement'));
        $this->get($base . '?q=PR-0003')->assertInertia(fn (AssertableInertia $page) => $page->where('view.doc.doc_id', 'pr-3')->where('view.chain.0.no', 'PR-0003'));
        $this->post($base, ['doc_type' => 'purchase_requests', 'doc_id' => 'pr-3', 'title' => 'Quote', 'file' => UploadedFile::fake()->createWithContent('quote.txt', 'hello')])
            ->assertSessionHas('danger', 'Allowed file types: PDF, JPG, JPEG, PNG, DOCX.');
        $this->post($base, ['doc_type' => 'purchase_requests', 'doc_id' => 'pr-3', 'title' => '', 'file_in_records' => '1', 'file' => UploadedFile::fake()->createWithContent('quote.pdf', "%PDF-1.4\n%%EOF\n")])
            ->assertSessionHas('success', 'File attached to PR-0003 and filed in ADM Documents and records (kept 10 years).');
        $file = DB::table('log_attachments')->where('ref_type', 'purchase_requests')->where('ref_id', 'pr-3')->sole();
        $this->assertSame(['Purchase request PR-0003', 'quote.pdf', 'user-procurement'], [$file->title, $file->original_name, $file->uploaded_by]);
        $record = DB::table('records_documents')->where('document_id', $file->record_document_id)->sole();
        $this->assertSame(['PR-0003 · Purchase request PR-0003', 'dept-kitchen', 10], [$record->title, $record->department_id, (int) $record->retention_years]);
        $this->assertTrue($disk->exists($file->file_path));

        $this->actingAs(User::findOrFail('user-manager'))->get($base . '/files/' . $file->attachment_id)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        DB::table('log_attachments')->insert(['attachment_id' => 'att-front', 'ref_type' => 'maintenance_orders', 'ref_id' => 'wo-1', 'title' => 'Photo', 'file_path' => $file->file_path,
            'original_name' => 'a.pdf', 'file_size' => 10, 'uploaded_by' => 'user-procurement', 'uploaded_by_name' => 'Procurement']);
        $this->get($base . '/files/att-front')->assertForbidden();
    }

    public function test_log1_inventory_request_issue_and_adjust_post_to_fin(): void
    {
        $base = '/log1/logistics/inventory';
        $kitchen = DB::table('storerooms')->where('name', 'Kitchen storeroom')->value('storeroom_id');
        $onHand = fn (): float => (float) DB::table('inventory_stock')->where('item_id', 'item-rice')->where('storeroom_id', $kitchen)->value('qty');
        $start = $onHand();

        $this->get($base . '.php?tab=items')->assertStatus(308)->assertRedirect($base . '?tab=items');
        $this->actingAs(User::findOrFail('user-manager'));
        $this->post($base . '/requests', ['storeroom_id' => $kitchen, 'purpose' => '', 'lines' => [['item_id' => 'item-rice', 'qty' => '5']]])
            ->assertSessionHas('danger', 'Choose the storeroom and write what the items are for.');
        $this->post($base . '/requests', ['storeroom_id' => $kitchen, 'purpose' => 'Staff meals', 'lines' => [['item_id' => 'item-rice', 'qty' => '3'], ['item_id' => 'item-rice', 'qty' => '2'], ['item_id' => '', 'qty' => '']]])
            ->assertSessionHas('success', fn (string $m) => str_ends_with($m, ' sent to the storeroom.'));
        $req = DB::table('stock_requests')->where('purpose', 'Staff meals')->sole();
        $this->assertSame(['dept-kitchen', 'emp-manager', 'Pending'], [$req->department_id, $req->employee_id, $req->status]);
        $this->assertSame(5.0, (float) DB::table('stock_request_lines')->where('request_id', $req->request_id)->sole()->qty_requested);
        $this->post($base . '/requests/' . $req->request_id . '/issue', ['issue' => []])->assertForbidden();
        $this->post($base . '/adjust', ['kind' => 'count'])->assertForbidden();

        $this->actingAs(User::findOrFail('user-inventory'));
        $line = DB::table('stock_request_lines')->where('request_id', $req->request_id)->value('line_id');
        $this->post($base . '/requests/' . $req->request_id . '/issue', ['issue' => [$line => '6']])->assertSessionHas('danger', 'Jasmine rice: only 5 kg still requested.');
        $this->post($base . '/requests/' . $req->request_id . '/issue', ['issue' => [$line => '3']])
            ->assertSessionHas('success', $req->request_no . ' issued (₱156.00 charged to Kitchen).');
        $this->assertSame('Partially issued', DB::table('stock_requests')->where('request_id', $req->request_id)->value('status'));
        $this->assertEqualsWithDelta($start - 3, $onHand(), 0.0001);
        $entry = DB::table('fin_journal')->where('source', 'Stock issue')->where('description', $req->request_no . ' issued to Kitchen')->sole();
        $lines = DB::table('fin_journal_lines')->where('entry_id', $entry->entry_id)->orderBy('account_code')->get()->map(fn ($l) => [$l->account_code, $l->department_id, (float) $l->debit, (float) $l->credit])->all();
        $this->assertSame([['1200', null, 0.0, 156.0], ['5000', 'dept-kitchen', 156.0, 0.0]], $lines);

        $this->post($base . '/requests/' . $req->request_id . '/reject', ['note' => ''])->assertSessionHas('danger', 'Write why the request is rejected.');
        $this->post($base . '/requests/' . $req->request_id . '/reject', ['note' => 'Out of season'])->assertSessionHas('info', $req->request_no . ' rejected.');
        $this->post($base . '/requests/' . $req->request_id . '/issue', ['issue' => [$line => '1']])->assertSessionHas('danger', 'This request is closed.');

        $this->post($base . '/items', ['item_id' => '', 'name' => 'Jasmine rice', 'sku' => '', 'category' => 'Food', 'unit' => 'kg', 'reorder_level' => '1', 'is_active' => '1'])
            ->assertSessionHas('danger', 'An item with that name already exists.');
        $this->post($base . '/items', ['item_id' => '', 'name' => 'Test basil', 'sku' => '', 'category' => 'Nonsense', 'unit' => '', 'reorder_level' => '2.5', 'is_active' => '1'])
            ->assertSessionHas('success', 'Item saved.');
        $basil = DB::table('inventory_items')->where('name', 'Test basil')->sole();
        $this->assertSame(['Other', 'pc', 2.5], [$basil->category, $basil->unit, (float) $basil->reorder_level]);
        $this->assertStringStartsWith('ITM-', $basil->sku);

        $this->post($base . '/adjust', ['kind' => 'count', 'item_id' => 'item-rice', 'storeroom_id' => $kitchen, 'counted' => (string) ($start - 10), 'reason' => ''])
            ->assertSessionHas('danger', 'Write the reason (for example: month-end count, spoiled, opening balance).');
        $this->post($base . '/adjust', ['kind' => 'count', 'item_id' => 'item-rice', 'storeroom_id' => $kitchen, 'counted' => (string) ($start - 10), 'reason' => 'Month-end count'])
            ->assertSessionHas('success', 'Removed 7 kg (₱364.00).');
        $this->assertEqualsWithDelta($start - 10, $onHand(), 0.0001);
        $this->post($base . '/adjust', ['kind' => 'count', 'item_id' => 'item-rice', 'storeroom_id' => $kitchen, 'counted' => (string) ($start - 10), 'reason' => 'Again'])
            ->assertSessionHas('success', 'The count matches the system. Nothing to change.');
        $this->post($base . '/adjust', ['kind' => 'opening', 'item_id' => $basil->item_id, 'storeroom_id' => $kitchen, 'qty' => '4', 'unit_cost' => '25', 'reason' => 'Go-live'])
            ->assertSessionHas('success', 'Opening stock of 4 pc added (₱100.00).');
        $this->assertDatabaseHas('fin_journal', ['source' => 'Opening stock', 'description' => 'Opening stock: Test basil']);
        $this->post($base . '/adjust', ['kind' => 'transfer', 'item_id' => $basil->item_id, 'storeroom_id' => $kitchen, 'to_storeroom_id' => $kitchen, 'qty' => '1', 'reason' => 'Move'])
            ->assertSessionHas('danger', 'Choose a different storeroom to move to, and the quantity.');

        foreach (['stock', 'requests', 'items', 'adjust', 'movements'] as $tab) {
            $this->get($base . '?tab=' . $tab)->assertInertia(fn (AssertableInertia $page) => $page->component('log1/logistics/inventory')->where('tab', $tab));
        }
        $this->get($base . '?tab=movements&item=' . $basil->item_id)->assertInertia(fn (AssertableInertia $page) => $page->where('data.total', 1));
        $this->get($base . '?tab=requests&id=' . $req->request_id)->assertInertia(fn (AssertableInertia $page) => $page->where('data.view.request.status', 'Rejected'));
    }

    public function test_log1_orders_quote_order_approve_and_receive(): void
    {
        $base = '/log1/logistics/orders';
        DB::table('erp_settings')->where('setting_key', 'po_approval_from')->update(['value' => '10000']);
        $filterStock = fn (): float => (float) DB::table('inventory_stock')->where('item_id', 'item-filter')->sum('qty');
        $startStock = $filterStock();

        $this->get($base . '.php?tab=ready')->assertStatus(308)->assertRedirect($base . '?tab=ready');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();

        $this->actingAs(User::findOrFail('user-procurement'));
        $this->get($base . '?pr=pr-3')->assertInertia(fn (AssertableInertia $page) => $page->component('log1/logistics/orders')->where('prView.needed', 1)->has('prView.quotes', 1));
        $this->post($base . '/requests/pr-3/quotes', ['supplier_id' => 'sup-produce', 'amount' => '0'])->assertSessionHas('danger', 'Choose the supplier and enter the quoted total (before VAT).');
        $this->post($base . '/requests/pr-3/quotes', ['supplier_id' => 'sup-produce', 'amount' => '12000', 'delivery_days' => '2', 'notes' => ''])
            ->assertSessionHas('success', 'Quotation from Fresh Harvest Produce saved.');
        $order = ['supplier_id' => 'sup-produce', 'notes' => '', 'expected_date' => date('Y-m-d', strtotime('+7 days')),
            'qty' => ['prl-3a' => '10', 'prl-3b' => '1'], 'price' => ['prl-3a' => '440', 'prl-3b' => '7000']];
        $this->post($base . '/requests/pr-3/order', $order)
            ->assertSessionHas('danger', 'CoolTech Aircon Services quoted lower. Write why you chose Fresh Harvest Produce (quality, delivery time…).');
        $this->post($base . '/requests/pr-3/order', array_replace($order, ['supplier_id' => 'sup-cool', 'price' => ['prl-3a' => '440', 'prl-3b' => '']]))
            ->assertSessionHas('danger', 'Enter the supplier\'s unit price for Kitchen hood deep cleaning (service).');
        $this->post($base . '/requests/pr-3/order', array_replace($order, ['supplier_id' => 'sup-cool']))
            ->assertSessionHas('success', fn (string $m) => str_ends_with($m, ' created. It is ₱11,400.00 before VAT, so the Finance Manager approves it before it is sent.'));
        $po = DB::table('purchase_orders')->where('pr_id', 'pr-3')->where('status', 'Pending approval')->sole();
        $this->assertSame([11400.0, 1368.0, 12768.0], [(float) $po->net_total, (float) $po->vat_total, (float) $po->total]);
        $this->assertSame('Ordered', DB::table('purchase_requests')->where('pr_id', 'pr-3')->value('status'));
        $this->assertDatabaseMissing('fin_budget_usage', ['source' => 'purchase_requests', 'source_id' => 'pr-3']);
        $this->assertDatabaseHas('fin_budget_usage', ['source' => 'purchase_orders', 'source_id' => $po->po_id, 'kind' => 'Committed', 'account_code' => '5300', 'amount' => 7000]);
        $this->post($base . '/' . $po->po_id . '/review', ['decision' => 'approve'])->assertForbidden();

        $this->actingAs(User::findOrFail('user-finmanager'));
        $this->post($base . '/' . $po->po_id . '/review', ['decision' => 'reject', 'note' => ''])->assertSessionHas('danger', 'Write why the PO is rejected.');
        $this->post($base . '/' . $po->po_id . '/review', ['decision' => 'approve', 'note' => ''])->assertSessionHas('success', $po->po_no . ' approved and issued.');
        $this->assertSame('Issued', DB::table('purchase_orders')->where('po_id', $po->po_id)->value('status'));

        $this->actingAs(User::findOrFail('user-inventory'));
        $kitchen = DB::table('storerooms')->where('name', 'Kitchen storeroom')->value('storeroom_id');
        $lines = DB::table('purchase_order_lines')->where('po_id', $po->po_id)->pluck('line_id', 'description');
        $filterLine = $lines['Aircon filter 1.5HP'];
        $serviceLine = $lines['Kitchen hood deep cleaning (service)'];
        $this->post($base . '/' . $po->po_id . '/receive', ['storeroom_id' => $kitchen, 'receive' => [$filterLine => '11']])
            ->assertSessionHas('danger', 'Aircon filter 1.5HP: only 10 pc left to receive on this PO.');
        $this->post($base . '/' . $po->po_id . '/receive', ['storeroom_id' => $kitchen, 'received_date' => date('Y-m-d'), 'receive' => [$filterLine => '4', $serviceLine => '1'],
            'delivery_receipt_no' => 'DR-77', 'quality_rating' => '4', 'notes' => ''])
            ->assertSessionHas('success', fn (string $m) => str_ends_with($m, " saved. Stock is updated and Finance was told to record the supplier's invoice."));
        $this->assertSame('Partially received', DB::table('purchase_orders')->where('po_id', $po->po_id)->value('status'));
        $this->assertEqualsWithDelta($startStock + 4, $filterStock(), 0.0001);
        $rr = DB::table('receiving_reports')->where('po_id', $po->po_id)->sole();
        $this->assertSame([8760.0, 4, 1], [(float) $rr->total_value, (int) $rr->quality_rating, (int) $rr->on_time]);
        $journal = DB::table('fin_journal')->where('source', 'Receiving')->where('source_id', $rr->rr_id)->sole();
        $jl = DB::table('fin_journal_lines')->where('entry_id', $journal->entry_id)->orderBy('account_code')->get()->map(fn ($l) => [$l->account_code, $l->department_id, (float) $l->debit, (float) $l->credit])->all();
        $this->assertSame([['1230', null, 1760.0, 0.0], ['2010', null, 0.0, 8760.0], ['5300', 'dept-kitchen', 7000.0, 0.0]], $jl);

        $this->actingAs(User::findOrFail('user-procurement'));
        $this->post($base . '/' . $po->po_id . '/cancel', ['note' => 'Too late'])->assertSessionHas('danger', 'Only a PO with nothing received yet can be cancelled.');
        $this->get($base . '?rr=' . $rr->rr_id)->assertInertia(fn (AssertableInertia $page) => $page->where('view.po.po_id', $po->po_id)->where('view.highlight', $rr->rr_id)->has('view.receipts', 1));
        foreach (['open', 'ready', 'all'] as $tab) {
            $this->get($base . '?tab=' . $tab)->assertInertia(fn (AssertableInertia $page) => $page->where('tab', $tab));
        }

        // A department head sees only their department's orders.
        $this->actingAs(User::findOrFail('user-manager'));
        $this->get($base . '?tab=all')->assertInertia(fn (AssertableInertia $page) => $page->where('orders', fn ($orders) => collect($orders)->every(fn ($o) => $o['department_id'] === 'dept-kitchen')));
        $other = DB::table('purchase_orders')->where('department_id', '<>', 'dept-kitchen')->value('po_id');
        if ($other) {
            $this->get($base . '?id=' . $other)->assertForbidden();
        }
    }

    public function test_log1_assets_issue_return_and_work_orders_post_parts_to_fin(): void
    {
        $base = '/log1/logistics/assets';
        $employeeId = DB::table('employees')->where('user_id', 'user-employee')->value('employee_id');
        $stock = DB::table('inventory_stock as s')->join('inventory_items as i', 'i.item_id', '=', 's.item_id')->where('i.is_active', 1)->where('s.qty', '>=', 1)
            ->select('s.item_id', 's.storeroom_id', 'i.name', 'i.unit')->first();

        $this->get($base . '.php?tab=maintenance&id=wo-1')->assertStatus(308)->assertRedirect($base . '?tab=maintenance&id=wo-1');
        $this->get($base)->assertRedirect('/index.php');

        // An employee sees only their own assets and can report a problem.
        $this->actingAs(User::findOrFail('user-employee'));
        $this->get($base)->assertInertia(fn (AssertableInertia $page) => $page->component('log1/logistics/assets')->where('tabs.register', 'My assets')
            ->where('data.assets', fn ($assets) => collect($assets)->every(fn ($a) => $a['holder'] !== null)));
        $this->post($base, ['name' => 'Laptop'])->assertForbidden();
        $this->post($base . '/work-orders', ['issue' => '', 'location' => ''])
            ->assertSessionHas('danger', 'Describe the problem and choose the asset or write the location (room number, outlet).');
        $this->post($base . '/work-orders', ['issue' => 'Lobby door squeaks', 'location' => 'Lobby', 'priority' => 'Low', 'type' => 'Preventive'])
            ->assertSessionHas('success', fn (string $m) => str_ends_with($m, ' sent to maintenance.'));
        $mine = DB::table('maintenance_orders')->where('issue', 'Lobby door squeaks')->sole();
        $this->assertSame(['Repair', 'Low', 'Open'], [$mine->type, $mine->priority, $mine->status]);
        $this->assertDatabaseHas('notifications', ['source_table' => 'maintenance_orders', 'source_id' => $mine->wo_id]);

        // The storekeeper registers an asset and issues it.
        $this->actingAs(User::findOrFail('user-inventory'));
        $this->post($base, ['name' => 'Test laptop', 'category' => 'Not a category'])->assertSessionHas('danger', 'Choose an active asset category.');
        $this->post($base, ['name' => 'Test laptop', 'category' => 'IT equipment', 'cost' => '42000', 'purchase_date' => 'not a date', 'maintenance_every_days' => '180', 'department_id' => 'dept-kitchen'])
            ->assertSessionHas('success', 'Asset saved.');
        $laptop = DB::table('assets')->where('name', 'Test laptop')->sole();
        $this->assertStringStartsWith('AST-', $laptop->asset_tag);
        $this->assertSame([null, 42000.0, date('Y-m-d', strtotime('+180 days')), 'In storage'], [$laptop->purchase_date, (float) $laptop->cost, $laptop->next_maintenance, $laptop->status]);
        $this->get($base . '?tab=register&id=' . $laptop->asset_id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.view.asset.asset_tag', $laptop->asset_tag)->has('employees')->where('assetPick', []));
        $this->post($base . '/' . $laptop->asset_id . '/issue', ['employee_id' => $employeeId, 'note' => 'With charger'])
            ->assertSessionHas('success', fn (string $m) => str_starts_with($m, $laptop->asset_tag . ' issued to '));
        $this->assertDatabaseHas('asset_assignments', ['asset_id' => $laptop->asset_id, 'employee_id' => $employeeId, 'returned_at' => null]);
        $this->post($base . '/' . $laptop->asset_id . '/issue', ['employee_id' => $employeeId])->assertSessionHas('danger', fn (string $m) => str_ends_with($m, '. Take it back first.'));
        $this->post($base, ['asset_id' => $laptop->asset_id, 'name' => 'Test laptop', 'category' => 'IT equipment', 'status' => 'Disposed'])
            ->assertSessionHas('danger', fn (string $m) => str_starts_with($m, 'Take the asset back from '));

        $this->actingAs(User::findOrFail('user-employee'))->get($base)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.assets', fn ($assets) => collect($assets)->pluck('asset_id')->contains($laptop->asset_id)));

        $this->actingAs(User::findOrFail('user-inventory'));
        $this->post($base . '/' . $laptop->asset_id . '/return', ['return_condition' => 'Lost', 'note' => 'Not returned'])
            ->assertSessionHas('warning', $laptop->asset_tag . ' recorded as lost. Add the value to the employee\'s final pay deductions in Separation if it applies.');
        $this->assertSame('Disposed', DB::table('assets')->where('asset_id', $laptop->asset_id)->value('status'));
        $this->post($base . '/' . $laptop->asset_id . '/issue', ['employee_id' => $employeeId])->assertSessionHas('danger', 'Asset not found.');

        // Maintenance works the seeded aircon repair: assign, use parts (FIN 5300), finish.
        $this->get($base . '?tab=maintenance&id=wo-1')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('data.view.order.wo_no', 'WO-0001')->where('data.view.canWork', true)->has('data.view.technicians'));
        $this->post($base . '/work-orders/wo-1/assign', ['assigned_to' => 'emp-inventory', 'priority' => 'Urgent'])->assertSessionHas('success', 'WO-0001 is in progress.');
        $this->assertSame(['emp-inventory', 'Urgent', 'In progress'], array_values((array) DB::table('maintenance_orders')->where('wo_id', 'wo-1')->select('assigned_to', 'priority', 'status')->first()));
        $this->post($base . '/work-orders/wo-1/parts', ['item_id' => $stock->item_id, 'storeroom_id' => $stock->storeroom_id, 'qty' => '0'])
            ->assertSessionHas('danger', 'Choose the part, the storeroom and the quantity used.');
        $this->post($base . '/work-orders/wo-1/parts', ['item_id' => $stock->item_id, 'storeroom_id' => $stock->storeroom_id, 'qty' => '1'])
            ->assertSessionHas('success', fn (string $m) => str_starts_with($m, '1 ' . $stock->unit . ' of ' . $stock->name . ' used (') && str_ends_with($m, ', charged to repairs).'));
        $cost = (float) DB::table('maintenance_orders')->where('wo_id', 'wo-1')->value('parts_cost');
        $this->assertGreaterThan(0, $cost);
        $entry = DB::table('fin_journal')->where('source', 'Maintenance parts')->where('description', 'Parts used on WO-0001')->sole();
        $this->assertDatabaseHas('fin_journal_lines', ['entry_id' => $entry->entry_id, 'account_code' => '5300', 'department_id' => 'dept-front', 'debit' => $cost]);
        $this->assertDatabaseHas('stock_movements', ['ref_type' => 'maintenance_orders', 'ref_id' => 'wo-1', 'type' => 'Issue']);
        $this->post($base . '/work-orders/wo-1/close', ['decision' => 'done', 'resolution' => ''])->assertSessionHas('danger', 'Write what was done.');
        $this->post($base . '/work-orders/wo-1/close', ['decision' => 'done', 'resolution' => 'Cleaned coil, replaced filter'])->assertSessionHas('success', 'WO-0001 completed.');
        $this->assertSame('Done', DB::table('maintenance_orders')->where('wo_id', 'wo-1')->value('status'));
        $this->post($base . '/work-orders/wo-1/assign', ['assigned_to' => ''])->assertSessionHas('danger', 'This work order is closed.');

        // Preventive: the aircon is due in 3 days; the work order moves the next date when done.
        $this->get($base . '?tab=preventive')->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'preventive')
            ->where('data.due', fn ($due) => collect($due)->contains(fn ($a) => $a['asset_id'] === 'asset-ac305' && (int) $a['open_pm'] === 0)));
        $this->post($base . '/work-orders', ['asset_id' => 'asset-ac305', 'type' => 'Preventive', 'priority' => 'Medium', 'issue' => 'Scheduled preventive maintenance'])
            ->assertSessionHas('success');
        $pm = DB::table('maintenance_orders')->where('asset_id', 'asset-ac305')->where('type', 'Preventive')->sole();
        $this->post($base . '/work-orders/' . $pm->wo_id . '/close', ['decision' => 'done', 'resolution' => 'Quarterly service'])->assertSessionHas('success');
        $this->assertSame(date('Y-m-d', strtotime('+90 days')), DB::table('assets')->where('asset_id', 'asset-ac305')->value('next_maintenance'));
        $this->get($base . '?tab=register&edit=new')->assertInertia(fn (AssertableInertia $page) => $page->where('editing.asset', fn ($a) => collect($a)->has('po_id'))->has('editing.categories'));
    }

    public function test_helpdesk_ticket_opens_purchase_and_stock_requests(): void
    {
        DB::table('helpdesk_tickets')->insert(['ticket_id' => 'tkt-test', 'ticket_no' => 'HD-TEST-1', 'requester_user_id' => 'user-manager', 'department_id' => 'dept-kitchen',
            'category_id' => DB::table('helpdesk_categories')->value('category_id'), 'priority' => 'Medium', 'title' => 'Fryer basket broken', 'description' => 'Needs a new basket',
            'response_due_at' => now()->addHour(), 'resolve_due_at' => now()->addDay()]);
        $kitchen = DB::table('storerooms')->where('name', 'Kitchen storeroom')->value('storeroom_id');

        $this->actingAs(User::findOrFail('user-employee'))->get('/log1/logistics/inventory?helpdesk_id=tkt-test')->assertStatus(403);
        $this->actingAs(User::findOrFail('user-manager'));
        $this->get('/log1/logistics/requests/create?helpdesk_id=tkt-test')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('helpdeskTicket.ticket_no', 'HD-TEST-1')->where('prefill.0.description', 'Fryer basket broken'));
        $this->get('/log1/logistics/inventory?helpdesk_id=tkt-test')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('tab', 'requests')->where('data.ticket.ticket_no', 'HD-TEST-1'));
        $this->post('/log1/logistics/inventory/requests', ['helpdesk_ticket_id' => 'tkt-test', 'storeroom_id' => $kitchen, 'purpose' => 'Helpdesk HD-TEST-1: Fryer basket broken',
            'lines' => [['item_id' => 'item-oil', 'qty' => '1']]])->assertSessionHas('success');
        $no = DB::table('stock_requests')->where('helpdesk_ticket_id', 'tkt-test')->value('request_no');
        $this->assertDatabaseHas('helpdesk_history', ['ticket_id' => 'tkt-test', 'event_type' => 'stock_request', 'new_value' => $no]);
    }

    public function test_core1_guest_profiles_and_feedback_preserve_the_existing_rules(): void
    {
        $base = '/core1/hotel/guests';
        $guest = 'guest-2';
        $reservation = 'res-2';
        $this->get($base . '.php?id=' . $guest)->assertStatus(308)->assertRedirect($base . '?id=' . $guest);
        $this->get($base)->assertRedirect('/index.php');
        $this->actingAs(User::findOrFail('user-employee'))->get($base)->assertForbidden();
        $this->post($base . '/' . $guest, ['vip' => true])->assertForbidden();

        config(['atiera.data_key' => 'base64:' . base64_encode(str_repeat('g', 32))]);
        $idNumber = 'TEST-ID-4832';
        $encrypted = app(FieldCrypto::class)->encrypt($idNumber);
        DB::table('hotel_guests')->where('guest_id', $guest)->update(['id_type' => 'Passport', 'id_number' => $encrypted]);
        $this->actingAs(User::findOrFail('user-frontdesk'));
        $this->get($base . '?q=john.miller')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('core1/hotel/guests')
            ->has('guests', 1)
            ->where('guests.0.guest_id', $guest)
            ->missing('guests.0.id_number'));
        $this->get($base . '?id=' . $guest)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('core1/hotel/guests')
            ->where('guest.masked_id', str_repeat("\u{2022}", strlen($idNumber) - 4) . '4832')
            ->missing('guest.id_number')
            ->where('stats.spent', 3200));

        $this->post($base . '/' . $guest, ['blacklisted' => true])
            ->assertSessionHas('danger', 'Write why the guest is blacklisted.');
        $this->post($base . '/' . $guest, ['email' => 'invalid'])
            ->assertSessionHas('danger', 'Enter a valid email address.');
        $this->post($base . '/' . $guest, [
            'email' => 'JOHN@EXAMPLE.TEST', 'vip' => true,
            'blacklisted' => true, 'blacklist_reason' => 'Documented hotel incident', 'customer_id' => 'cust-acme',
        ])->assertRedirect($base . '?id=' . $guest);
        $this->assertDatabaseHas('hotel_guests', [
            'guest_id' => $guest, 'first_name' => 'John', 'email' => 'john@example.test',
            'vip' => 1, 'blacklisted' => 1, 'blacklist_reason' => 'Documented hotel incident',
            'customer_id' => 'cust-acme', 'id_number' => $encrypted,
        ]);

        $feedback = $base . '/' . $guest . '/feedback';
        $this->post($feedback, ['reservation_id' => $reservation, 'rating' => 5])
            ->assertSessionHas('danger', 'Choose a finished stay and a rating from 1 to 5.');
        DB::table('hotel_reservations')->whereIn('reservation_id', [$reservation, 'res-4'])->update(['status' => 'Checked out']);
        $this->post($feedback, ['reservation_id' => 'res-4', 'rating' => 5])
            ->assertSessionHas('danger', 'Choose a finished stay and a rating from 1 to 5.');
        $this->post($feedback, ['reservation_id' => $reservation, 'rating' => 5, 'comments' => 'Helpful staff'])
            ->assertRedirect($base . '?id=' . $guest);
        $this->post($feedback, ['reservation_id' => $reservation, 'rating' => 4, 'comments' => 'Helpful reception'])
            ->assertRedirect($base . '?id=' . $guest);

        $this->assertSame(1, DB::table('hotel_feedback')->where('reservation_id', $reservation)->count());
        $row = DB::table('hotel_feedback')->where('reservation_id', $reservation)->first();
        $this->assertSame(4, (int) $row->rating);
        $this->assertSame('Staff', $row->source);
        $this->get($base . '?tab=feedback')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('core1/hotel/guests')->where('tab', 'feedback')
            ->where('feedback', fn ($rows) => collect($rows)->contains('feedback_id', $row->feedback_id)));
    }

    public function test_core1_rooms_show_occupancy_and_enforce_room_and_rate_permissions(): void
    {
        $base = '/core1/hotel/rooms';
        $this->get($base . '.php?tab=types&room=room-102')->assertStatus(308)
            ->assertRedirect($base . '?tab=types&room=room-102');
        $this->get($base)->assertRedirect('/index.php');

        $this->actingAs(User::findOrFail('user-frontdesk'));
        $this->get($base . '?tab=types')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('core1/hotel/rooms')
            ->where('tab', 'board')
            ->where('data.canOpenFolio', true)
            ->has('data.board.forecast', 7)
            ->where('data.board.floors', fn ($floors) => collect($floors)->pluck('rooms')->flatten(1)
                ->contains(fn ($room) => $room['room_no'] === 'D102' && $room['state'] === 'Occupied')));
        $this->post($base . '/types', ['name' => 'Unauthorized'])->assertForbidden();

        $this->actingAs(User::findOrFail('user-admin'));
        $typeInput = ['code' => 'ci-r', 'name' => 'CI Family Room', 'base_rate' => '6250.50', 'extra_person_rate' => '550.25', 'max_guests' => 4];
        $this->post($base . '/types', $typeInput)->assertRedirect($base . '?tab=types');
        $type = DB::table('hotel_room_types')->where('code', 'CIR')->first();
        $this->assertNotNull($type);
        $this->assertEquals(6250.50, (float) $type->base_rate);
        $this->post($base . '/types', $typeInput)->assertSessionHas('danger', 'Another room type already uses that code or name.');

        $roomInput = ['room_no' => 'CI-900', 'floor' => 9, 'type_id' => $type->type_id];
        $this->post($base . '/register', $roomInput)->assertSessionHas('success', 'Room CI-900 saved.');
        $room = DB::table('hotel_rooms')->where('room_no', 'CI-900')->first();
        $this->assertNotNull($room);
        $this->assertSame('Inspected', $room->housekeeping_status);
        $this->post($base . '/register', $roomInput)->assertSessionHas('danger', 'Room CI-900 already exists.');
        $this->get($base . '?tab=types&type=' . $type->type_id . '&room=' . $room->room_id)
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('data.editingRoom.room_no', 'CI-900')
                ->where('data.galleries.' . $type->type_id . '.cover', '/assets/site/photos/room-deluxe-1.jpg'));
        $this->post($base . '/register/' . $room->room_id, $roomInput + ['is_active' => false])->assertRedirect();
        $this->assertDatabaseHas('hotel_rooms', ['room_id' => $room->room_id, 'is_active' => 0, 'housekeeping_status' => 'Inspected']);

        $rate = ['type_id' => $type->type_id, 'name' => 'CI Holiday', 'start_date' => '2099-12-20', 'end_date' => '2099-12-24', 'rate' => '7000.50'];
        $this->post($base . '/rates', array_replace($rate, ['end_date' => '2099-12-19']))
            ->assertSessionHas('danger', 'Choose the room type, a name (for example Holy Week), the dates and the rate.');
        $this->post($base . '/rates', $rate)->assertRedirect($base . '?tab=rates');
        $rateId = DB::table('hotel_rates')->where('name', 'CI Holiday')->value('rate_id');
        $this->assertNotNull($rateId);
        $this->delete($base . '/rates/' . $rateId)->assertRedirect($base . '?tab=rates');
        $this->assertDatabaseMissing('hotel_rates', ['rate_id' => $rateId]);
        $this->post($base . '/revenue-department', ['department_id' => 'dept-finance'])->assertRedirect($base . '?tab=types');
        $this->assertDatabaseHas('erp_settings', ['setting_key' => 'hotel_department_id', 'value' => 'dept-finance']);
    }

    public function test_core1_room_photos_share_the_legacy_booking_format_and_are_scoped_to_the_room_type(): void
    {
        $disk = Storage::fake('legacy_private');
        config(['filesystems.disks.legacy_private.root' => $disk->path('')]);
        $this->actingAs(User::findOrFail('user-admin'));
        $base = '/core1/hotel/rooms';
        $type = 'rt-dlx';
        $photos = $base . '/types/' . $type . '/photos';

        $this->post($photos, ['photo' => UploadedFile::fake()->image('small.png', 100, 100)])
            ->assertSessionHas('danger', 'Use a JPG or PNG photo at least 800 by 500 pixels, so it looks sharp on the website.');
        $this->assertSame([], Storage::disk('legacy_private')->allFiles('site'));

        $this->post($photos, ['photo' => UploadedFile::fake()->image('room.png', 1900, 1200), 'caption' => 'Window'])
            ->assertRedirect($base . '?tab=types&type=' . $type);
        $photo = DB::table('site_photos')->where(['owner_type' => 'room_type', 'owner_id' => $type, 'caption' => 'Window'])->first();
        $this->assertNotNull($photo);
        $this->assertMatchesRegularExpression('~^site/\d{4}/[a-f0-9]{32}\.jpg$~', $photo->file);
        Storage::disk('legacy_private')->assertExists($photo->file);
        $size = getimagesize(Storage::disk('legacy_private')->path($photo->file));
        $this->assertSame(1800, $size[0]);
        $this->assertSame(IMAGETYPE_JPEG, $size[2]);
        $this->assertSame([$photo->file], Storage::disk('legacy_private')->allFiles('site'));

        $this->post($base . '/types/rt-std/photos/' . $photo->photo_id . '/first')->assertSessionHas('danger', 'Photo not found.');
        $this->post($photos . '/' . $photo->photo_id . '/first')->assertSessionHas('success', 'That photo is shown first now.');
        $this->get($base . '?tab=types&type=' . $type)->assertInertia(fn (AssertableInertia $page) => $page
            ->component('core1/hotel/rooms')
            ->where('data.galleries.rt-dlx.photos.0.url', '/booking/photo.php?f=' . rawurlencode($photo->file))
            ->where('data.galleries.rt-dlx.photos.0.id', $photo->photo_id));
        $this->delete($photos . '/' . $photo->photo_id)->assertSessionHas('info', 'Photo removed from the website.');
        $this->assertDatabaseMissing('site_photos', ['photo_id' => $photo->photo_id]);
    }

    public function test_adm_pages_read_the_existing_schema(): void
    {
        $this->actingAs(User::findOrFail('user-admin'));

        foreach (['facilities', 'legal', 'records', 'visitors'] as $page) {
            $this->get('/adm/administrative/' . $page)->assertOk();
        }
    }

    public function test_hr2_competency_library_keeps_permissions_categories_and_position_requirements(): void
    {
        $base = '/hr2/competency/library';
        $mysql = config('database.connections.mysql');
        $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
            require 'app/System/hr.php';
            $library = new Atiera\Hr2\Competency\LibraryService();
            echo json_encode([$library->all(), $library->requirements('pos-steward')], JSON_THROW_ON_ERROR);
            PHP,
        ], base_path('legacy'), [
            'APP_ENV' => 'local', 'LOCAL_DB_HOST' => $mysql['host'], 'LOCAL_DB_USER' => $mysql['username'],
            'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
        ]);
        $legacy->mustRun();
        [$legacyRows, $legacyRequirements] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $library = app(\App\Hr2\Competency\LibraryService::class);
        $this->assertEquals($legacyRows, $library->all());
        $this->assertEquals($legacyRequirements, $library->requirements('pos-steward'));
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $outsider = (new User)->forceFill(['user_id' => 'hr2-no-permission', 'username' => 'No permission', 'is_active' => true]);
        $this->actingAs($outsider)->get($base)->assertForbidden();
        $this->actingAs($employee)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false));
        $this->post($base, ['action' => 'save_competency', 'name' => 'Forbidden'])->assertForbidden();
        $this->actingAs($manager)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr2/competency/library')->where('canManage', false));
        $this->post($base, ['action' => 'delete_competency', 'competency_id' => 'unknown'])->assertForbidden();

        $name = 'Migration competency '.Str::uuid();
        $this->actingAs($admin)->from($base)->post($base, [
            'action' => 'save_competency', 'name' => '', 'category' => 'Core',
        ])->assertSessionHas('danger', 'Enter a competency name.');
        $this->post($base, ['action' => 'save_competency', 'name' => $name, 'category' => 'Unknown category'])
            ->assertSessionHas('danger', 'Choose an active competency category.');
        $this->post($base, ['action' => 'save_competency', 'name' => $name, 'category' => 'Core', 'description' => 'Guest care'])
            ->assertSessionHas('success', 'Competency saved.');
        $id = DB::table('competencies')->where('name', $name)->value('competency_id');
        $this->assertNotNull($id);
        $this->post($base, ['action' => 'save_competency', 'name' => $name, 'category' => 'Core'])
            ->assertSessionHas('danger', 'A competency with that name already exists.');
        DB::table('hr_configurable_types')->where('group_key', 'competency_category')->where('name', 'Core')->update(['is_active' => 0]);
        $this->get($base.'?edit='.$id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('editing.competency_id', $id)->where('categories', fn ($categories) => in_array('Core', $categories->all(), true)));
        $this->post($base, ['action' => 'save_competency', 'competency_id' => $id, 'name' => $name, 'category' => 'Core', 'description' => 'Updated'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('competencies', ['competency_id' => $id, 'description' => 'Updated']);
        $this->post($base, ['action' => 'save_competency', 'name' => $name.' new', 'category' => 'Core'])
            ->assertSessionHas('danger', 'Choose an active competency category.');

        $requirements = ['action' => 'save_requirements', 'position' => 'pos-steward'];
        $this->post($base, $requirements + ['level' => [$id => 3]])->assertSessionHas('success');
        $this->assertDatabaseHas('position_competencies', ['position_id' => 'pos-steward', 'competency_id' => $id, 'required_level' => 3]);
        $this->post($base, $requirements + ['level' => [$id => 5]])->assertSessionHas('success');
        $this->get($base.'?position=pos-steward')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('required.'.$id, 5));
        $this->post($base, $requirements + ['level' => [$id => 0]])->assertSessionHas('success');
        $this->assertDatabaseMissing('position_competencies', ['position_id' => 'pos-steward', 'competency_id' => $id]);
        $this->post($base, $requirements + ['level' => [$id => 4]])->assertSessionHas('success');
        $employeeId = DB::table('employees')->where('user_id', $employee->user_id)->value('employee_id');
        DB::table('competency_assessments')->insert([
            'assessment_id' => (string) Str::uuid(), 'employee_id' => $employeeId, 'competency_id' => $id,
            'level' => 2, 'assessed_by' => $admin->user_id, 'assessor_type' => 'HR',
        ]);
        $this->post($base, ['action' => 'delete_competency', 'competency_id' => $id])
            ->assertSessionHas('info', 'Competency deleted (with its requirements and ratings).');
        $this->assertDatabaseMissing('competencies', ['competency_id' => $id]);
        $this->assertDatabaseMissing('position_competencies', ['competency_id' => $id]);
        $this->assertDatabaseMissing('competency_assessments', ['competency_id' => $id]);
    }

    public function test_hr2_assessments_enforce_scope_preserve_ratings_and_notify_the_correct_people(): void
    {
        $base = '/hr2/competency/assessments';
        $employee = User::where('username', 'demo.employee')->firstOrFail();
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $employeeId = $employee->employee->employee_id;
        $department = $manager->employee->department_id;
        $mysql = config('database.connections.mysql');
        foreach ([$employee, $manager, $admin] as $viewer) {
            $legacy = new Process([PHP_BINARY, '-r', <<<'PHP'
                require 'tests/support/database-test.php';
                $me = db_as($argv[1]);
                $person = hr_employee($me['employee_id']);
                $service = new Atiera\Hr2\Competency\AssessmentService();
                echo json_encode([$service->latest($me['employee_id']), $service->competenciesFor($person['position_id']), $service->gapReport()], JSON_THROW_ON_ERROR);
                PHP,
                $viewer->username,
            ], base_path('legacy'), [
                'APP_ENV' => 'local', 'ATIERA_DB_TEST' => '1', 'LOCAL_DB_HOST' => $mysql['host'],
                'LOCAL_DB_USER' => $mysql['username'], 'LOCAL_DB_PASS' => $mysql['password'], 'LOCAL_DB_NAME' => $mysql['database'],
            ]);
            $legacy->mustRun();
            [$legacyLatest, $legacyCompetencies, $legacyGaps] = json_decode($legacy->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $service = app(\App\Hr2\Competency\AssessmentService::class);
            $this->assertEquals($legacyLatest, $service->latest($viewer->employee->employee_id));
            $this->assertEquals($legacyCompetencies, $service->competenciesFor($viewer->employee->position_id));
            $this->assertEquals($legacyGaps, $service->gapReport($viewer));
        }
        $this->assertSame($department, $employee->employee->department_id);
        $outside = DB::table('employees')->where('department_id', '<>', $department)->whereIn('status', [1, 2])->value('employee_id');
        $this->assertNotNull($outside);
        $competency = (string) Str::uuid();
        DB::table('competencies')->insert(['competency_id' => $competency, 'name' => 'Assessment parity '.Str::uuid(), 'category' => 'Core']);
        DB::table('position_competencies')->where('position_id', 'pos-steward')->delete();
        DB::table('position_competencies')->insert(['position_id' => 'pos-steward', 'competency_id' => $competency, 'required_level' => 4]);
        DB::table('employees')->whereIn('employee_id', [$employeeId, $outside])->update(['position_id' => 'pos-steward']);

        $this->actingAs($employee)->get($base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr2/competency/assessments')->where('assessorType', 'Self')->where('showGapReport', false)->has('gapReport', 0)->has('employees', 0));
        $this->get($base.'?employee='.$manager->employee->employee_id)->assertForbidden();
        $this->post($base, ['employee' => $outside, 'level' => [$competency => 5]])->assertForbidden();
        $this->post($base, ['level' => [$competency => 9, 'no-such-competency' => 3]])
            ->assertSessionHas('warning', 'Choose at least one rating.');
        $this->assertSame(0, DB::table('competency_assessments')->where('competency_id', $competency)->count());
        $this->post($base, ['level' => [$competency => 2, 'no-such-competency' => 3], 'assessor_type' => 'HR', 'notes' => str_repeat('a', 520)])
            ->assertSessionHas('success', '1 rating(s) saved as a Self assessment.');
        $self = DB::table('competency_assessments')->where('competency_id', $competency)->first();
        $this->assertSame('Self', $self->assessor_type);
        $this->assertSame($employeeId, $self->assessed_by);
        $this->assertSame(500, strlen($self->notes));
        DB::table('competency_assessments')->where('assessment_id', $self->assessment_id)->update(['assessed_at' => now()->subMinutes(3)]);
        $this->assertDatabaseHas('notifications', ['source_table' => 'competency_assessments', 'source_id' => $employeeId, 'recipient_id' => $manager->user_id, 'title' => 'Self-assessment submitted']);
        $this->assertDatabaseMissing('notifications', ['source_table' => 'competency_assessments', 'source_id' => $employeeId, 'recipient_id' => $admin->user_id, 'title' => 'Self-assessment submitted']);

        $this->actingAs($manager)->get($base.'?employee='.$outside)->assertForbidden();
        $this->post($base, ['employee' => $outside, 'level' => [$competency => 5]])->assertForbidden();
        $this->post($base, ['employee' => $employeeId, 'level' => [$competency => 3], 'assessor_type' => 'Self'])
            ->assertSessionHas('success', '1 rating(s) saved as a Manager assessment.');
        $this->assertDatabaseHas('competency_assessments', ['employee_id' => $employeeId, 'competency_id' => $competency, 'assessor_type' => 'Manager', 'assessed_by' => $manager->employee->employee_id, 'level' => 3]);
        DB::table('competency_assessments')->where('competency_id', $competency)->where('assessor_type', 'Manager')->update(['assessed_at' => now()->subMinutes(2)]);
        $name = DB::table('competencies')->where('competency_id', $competency)->value('name');
        $this->assertDatabaseHas('notifications', ['source_table' => 'competency_assessments', 'source_id' => $employeeId, 'recipient_id' => $employee->user_id,
            'title' => 'Your competencies were rated', 'message' => 'Your manager rated 1 competency. Below what your position needs: '.$name.'. Ask about training in HR2 Learning.']);
        $this->actingAs($employee)->post($base, ['level' => [$competency => 5]])->assertSessionHas('success');
        $this->actingAs($manager)->get($base.'?employee='.$employeeId)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('latest.'.$competency.'.self.level', 5)->where('latest.'.$competency.'.official.level', 3)
            ->where('gapReport', function ($rows) use ($employeeId, $outside): bool {
                $rows = collect($rows);
                return $rows->contains('employee_id', $employeeId) && ! $rows->contains('employee_id', $outside);
            })->where('employees', fn ($rows) => ! collect($rows)->contains('employee_id', $outside)));
        $this->actingAs($admin)->get($base.'?employee='.$outside)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('assessorType', 'HR'));
        $this->post($base, ['employee' => $employeeId, 'level' => [$competency => 5]])->assertSessionHas('success', '1 rating(s) saved as a HR assessment.');
        $this->get($base.'?employee='.$employeeId)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('latest.'.$competency.'.official.level', 5)
            ->where('gapReport', fn ($rows) => ! collect($rows)->contains('employee_id', $employeeId)));
        $this->assertDatabaseHas('notifications', ['source_table' => 'competency_assessments', 'source_id' => $employeeId, 'recipient_id' => $employee->user_id,
            'title' => 'Your competencies were rated', 'message' => 'HR rated 1 competency. All meet what your position needs.']);
    }

    public function test_hr1_demo_hiring_connects_the_careers_portal_to_hr3(): void
    {
        Mail::fake();
        Storage::fake('legacy_private');
        config(['atiera.data_key' => base64_encode(str_repeat('h', 32))]);
        $manager = User::where('username', 'demo.manager')->firstOrFail();
        $admin = User::where('username', 'demo.admin')->firstOrFail();
        $recruiter = User::where('username', 'demo.recruiter')->firstOrFail();
        $interviewer = User::where('username', 'demo.interviewer')->firstOrFail();
        $contract = DB::table('contract_types')->where('is_active', 1)->where('is_probationary', 1)->value('contract_type_id');
        $department = DB::table('employees')->where('user_id', $manager->user_id)->value('department_id');
        DB::table('fin_budgets')->updateOrInsert(
            ['fiscal_year' => now()->year, 'department_id' => $department, 'account_code' => '5100'],
            ['budget_id' => (string) Str::uuid(), 'amount' => 5000000],
        );
        $marker = 'MariaDB hiring parity '.Str::uuid();
        $requisitions = '/hr1/recruitment/requisitions';
        $this->actingAs($manager)->post($requisitions, [
            'position_id' => 'pos-steward', 'slots' => 1, 'salary_min' => 15000, 'salary_max' => 18000,
            'contract_type_id' => $contract, 'reason' => 'New', 'needed_by' => now()->addDays(14)->toDateString(),
            'justification' => $marker,
        ])->assertSessionHas('success');
        $requisition = DB::table('job_requisitions')->where('justification', $marker)->value('requisition_id');
        $this->assertNotNull($requisition);
        $this->post($requisitions.'/'.$requisition.'/review', ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($admin)->post($requisitions.'/'.$requisition.'/review', ['decision' => 'approve'])->assertSessionHas('success');
        $this->assertDatabaseHas('job_requisitions', ['requisition_id' => $requisition, 'status' => 'Approved']);
        $this->actingAs($recruiter)->post('/hr1/recruitment/postings', [
            'requisition_id' => $requisition, 'title' => $marker, 'description' => 'Help the kitchen.',
            'qualifications' => 'Willing to learn.', 'screening_questions' => 'Can you work weekends? | yes/no | Yes',
            'opens_at' => now()->toDateString(), 'publish' => '1',
        ])->assertSessionHas('success');
        $posting = DB::table('job_postings')->where('requisition_id', $requisition)->value('posting_id');
        $this->assertDatabaseHas('job_postings', ['posting_id' => $posting, 'status' => 'Published']);

        $email = 'parity.'.Str::uuid().'@example.test';
        $registered = $this->post('/careers/account', [
            'action' => 'register', 'first_name' => 'Parity', 'last_name' => 'Applicant', 'email' => $email,
            'password' => 'Password123!', 'password_confirm' => 'Password123!', 'consent' => '1',
        ])->assertRedirect('/careers/account?action=verify-pending');
        $token = $registered->getCookie('ATIERA_CAREERS', false)->getValue();
        $applicant = DB::table('applicants')->where('email', $email)->value('applicant_id');
        $verification = bin2hex(random_bytes(32));
        DB::table('applicants')->where('applicant_id', $applicant)->update([
            'verify_token_hash' => hash('sha256', $verification), 'verify_expires_at' => now()->addDay(),
        ]);
        $verified = $this->withUnencryptedCookie('ATIERA_CAREERS', $token)
            ->get('/careers/account?action=verify&token='.$verification)->assertRedirect('/careers');
        $token = $verified->getCookie('ATIERA_CAREERS', false)->getValue();
        $this->withUnencryptedCookie('ATIERA_CAREERS', $token)->post('/careers/apply', [
            'posting_id' => $posting, 'resume_source' => 'new', 'remember' => '0',
            'resume' => UploadedFile::fake()->createWithContent('resume.pdf', "%PDF-1.4\n%%EOF"),
            'answers' => ['Can you work weekends?' => 'No'],
        ])->assertSessionHas('success');
        $application = DB::table('applications')->where('applicant_id', $applicant)->first();
        $this->assertNotNull($application);
        $this->assertSame('New', $application->stage);
        $this->assertSame(['Can you work weekends?'], json_decode($application->answers, true)['knockout_flags']);
        $actions = '/hr1/applicants/application/actions';
        $base = ['application_id' => $application->application_id];
        $this->actingAs($recruiter)->post($actions, $base + ['action' => 'move', 'stage' => 'Shortlisted', 'note' => 'Good fit'])->assertSessionHas('success');
        $panelId = DB::table('employees')->where('user_id', $interviewer->user_id)->value('employee_id');
        $this->post($actions, $base + [
            'action' => 'schedule_interview', 'scheduled_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'panel' => [$panelId], 'round' => 'Initial', 'mode' => 'Onsite', 'location' => 'HR office',
        ])->assertSessionHas('success');
        $interview = DB::table('interviews')->where('application_id', $application->application_id)->value('interview_id');
        $this->assertDatabaseHas('visitors', ['source' => 'Interview', 'source_id' => $interview]);
        $this->actingAs($interviewer)->post('/hr1/applicants/interviews/scorecards', [
            'interview_id' => $interview, 'score' => 4, 'recommendation' => 'Hire', 'comments' => 'Good attitude',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('interviews', ['interview_id' => $interview, 'status' => 'Done']);
        $this->actingAs($recruiter)->post($actions, $base + [
            'action' => 'create_offer', 'position_id' => 'pos-steward', 'contract_type_id' => $contract,
            'salary_amount' => 16000, 'start_date' => now()->addDays(14)->toDateString(),
            'expires_at' => now()->addWeek()->toDateString(),
        ])->assertSessionHas('success');
        $offer = DB::table('job_offers')->where('application_id', $application->application_id)->value('offer_id');
        $this->post($actions, $base + ['action' => 'approve_offer', 'offer_id' => $offer])
            ->assertForbidden();
        $this->actingAs($admin)->post($actions, $base + ['action' => 'approve_offer', 'offer_id' => $offer])->assertSessionHas('success');
        $this->post('/careers/my-applications', $base + ['action' => 'accept_offer'])->assertSessionHas('success');
        $this->assertDatabaseHas('job_offers', ['offer_id' => $offer, 'status' => 'Accepted']);
        $this->actingAs($recruiter)->post($actions, $base + ['action' => 'hire'])->assertSessionHas('danger');

        $this->post('/careers/my-applications', $base + [
            'action' => 'upload_doc', 'doc_type' => 'SSS', 'id_number' => '123-456-789',
            'file' => UploadedFile::fake()->createWithContent('sss.pdf', "%PDF-1.4\n%%EOF"),
        ])->assertSessionHas('success');
        foreach (DB::table('applicant_documents')->where('application_id', $application->application_id)->get() as $document) {
            $this->post('/hr1/onboarding/requirements/review', [
                'document_id' => $document->document_id, 'decision' => $document->doc_type === 'SSS' ? 'verify' : 'waive',
            ])->assertSessionHas('success');
        }
        $this->post($actions, $base + ['action' => 'hire'])->assertSessionHas('success');
        $employee = DB::table('employees')->where('personal_email', $email)->first();
        $this->assertNotNull($employee);
        $this->assertDatabaseHas('applications', ['application_id' => $application->application_id, 'stage' => 'Hired', 'employee_id' => $employee->employee_id]);
        $this->assertDatabaseHas('users', ['user_id' => $employee->user_id, 'email' => $email]);
        $employeeRole = DB::table('roles')->where('name', 'Employee')->value('role_id');
        $this->assertDatabaseHas('user_roles', ['user_id' => $employee->user_id, 'role_id' => $employeeRole]);
        $this->assertSame('123-456-789', app(FieldCrypto::class)->decrypt(DB::table('employee_government_ids')->where('employee_id', $employee->employee_id)->value('sss_no')));
        $this->assertSame(2, DB::table('probation_reviews')->where('employee_id', $employee->employee_id)->count());
        $this->assertSame(2, DB::table('employee_documents')->where('employee_id', $employee->employee_id)->count());
        $templates = DB::table('onboarding_templates')->where('is_active', 1)->whereIn('department_id', ['', $department])->count();
        $this->assertGreaterThan(0, $templates);
        $this->assertSame($templates, DB::table('onboarding_tasks')->where('employee_id', $employee->employee_id)->count());
        $this->assertGreaterThan(0, DB::table('employee_leave_balance')->where('employee_id', $employee->employee_id)->count());
        $this->assertSame(DB::table('courses')->where('is_mandatory', 1)->where('status', 'Published')->count(), DB::table('course_enrollments')->where('employee_id', $employee->employee_id)->count());
        $this->assertDatabaseHas('job_postings', ['posting_id' => $posting, 'status' => 'Filled']);
        $this->post($actions, $base + ['action' => 'hire'])->assertSessionHas('info', 'This applicant was already hired.');
        $this->assertSame(1, DB::table('users')->where('email', $email)->count());
    }
}
