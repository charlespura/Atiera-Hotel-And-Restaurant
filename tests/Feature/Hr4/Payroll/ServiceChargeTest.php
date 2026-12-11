<?php

namespace Tests\Feature\Hr4\Payroll;

use App\Hr4\Payroll\ServiceChargeRules;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ServiceChargeTest extends TestCase
{
    private string $base = '/hr4/payroll/service-charge';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::serviceCharge();
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Restaurant'], ['department_id' => 'd2', 'name' => 'Front office']]);
        DB::table('positions')->insert([
            ['position_id' => 'pos-server', 'title' => 'Server', 'department_id' => 'd1', 'is_managerial' => 0],
            ['position_id' => 'pos-manager', 'title' => 'Restaurant manager', 'department_id' => 'd1', 'is_managerial' => 1],
            ['position_id' => 'pos-clerk', 'title' => 'Clerk', 'department_id' => null, 'is_managerial' => 0],
        ]);
        DB::table('employees')->insert([
            ['employee_id' => 'e1', 'user_id' => 'u1', 'employee_code' => 'EMP-1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'department_id' => 'd1', 'position_id' => 'pos-server', 'status' => '1'],
            ['employee_id' => 'e2', 'user_id' => 'u2', 'employee_code' => 'EMP-2', 'first_name' => 'Ben', 'last_name' => 'Reyes', 'department_id' => 'd1', 'position_id' => 'pos-manager', 'status' => '1'],
            ['employee_id' => 'e3', 'user_id' => 'u3', 'employee_code' => 'EMP-3', 'first_name' => 'Cy', 'last_name' => 'Lim', 'department_id' => 'd2', 'position_id' => 'pos-server', 'status' => '1'],
            ['employee_id' => 'e4', 'user_id' => 'u4', 'employee_code' => 'EMP-4', 'first_name' => 'Di', 'last_name' => 'Go', 'department_id' => 'd2', 'position_id' => 'pos-clerk', 'status' => '3'],
        ]);
        DB::table('payroll_periods')->insert([
            ['period_id' => 'p1', 'name' => 'Oct 1-15', 'start_date' => '2026-10-01', 'end_date' => '2026-10-15', 'pay_date' => '2026-10-15', 'status' => 'Released'],
            ['period_id' => 'p2', 'name' => 'Oct 16-31', 'start_date' => '2026-10-16', 'end_date' => '2026-10-31', 'pay_date' => '2026-10-31', 'status' => 'Computed'],
        ]);
        DB::table('service_charge_pools')->insert([
            ['period_id' => 'p1', 'collected' => 1000, 'available' => 1000, 'distributed' => 999.99, 'carried' => 0.01, 'covered_count' => 2, 'total_days' => 3, 'per_day' => 333.3333],
            ['period_id' => 'p2', 'collected' => 500, 'available' => 500.01, 'distributed' => 500, 'carried' => 0.01, 'covered_count' => 1, 'total_days' => 2.5, 'per_day' => 200.004],
        ]);
        DB::table('payslips')->insert([
            ['payslip_id' => 's1', 'period_id' => 'p1', 'employee_id' => 'e1', 'service_charge' => 666.66, 'service_charge_days' => 2],
            ['payslip_id' => 's2', 'period_id' => 'p1', 'employee_id' => 'e3', 'service_charge' => 333.33, 'service_charge_days' => 1],
            ['payslip_id' => 's3', 'period_id' => 'p1', 'employee_id' => 'e2', 'service_charge' => 0, 'service_charge_days' => 0],
        ]);
        DB::table('rest_orders')->insert([
            ['order_id' => 'o1', 'status' => 'Paid', 'closed_at' => '2026-10-05 20:00:00', 'service_charge_net' => 800],
            ['order_id' => 'o2', 'status' => 'Charged to room', 'closed_at' => date('Y-m-d').' 09:00:00', 'service_charge_net' => 150.25],
            ['order_id' => 'o3', 'status' => 'Open', 'closed_at' => null, 'service_charge_net' => 99],
        ]);
        DB::table('rest_events')->insert([
            ['event_id' => 'v1', 'status' => 'Completed', 'event_date' => '2026-10-10', 'service_charge_net' => 200],
            ['event_id' => 'v2', 'status' => 'Booked', 'event_date' => '2026-10-11', 'service_charge_net' => 50],
        ]);
        DB::table('erp_settings')->insert([
            ['setting_key' => 'service_charge_rate', 'value' => '0.075'],
            ['setting_key' => 'service_charge_order_types', 'value' => 'Dine-in, Room service,Banquets'],
        ]);
    }

    public function test_access_and_the_old_address(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none', ['fin.reports.view' => 'all']))->get($this->base)->assertForbidden();
        $this->get($this->base.'.php?period=p2')->assertStatus(308)->assertRedirect($this->base.'?period=p2');
        $this->actingAs(Hr4Schema::user('runner', ['payroll.run' => 'all']))->post($this->base, ['action' => 'settings', 'rate_percent' => '5'])->assertForbidden();
        $this->assertSame('0.075', DB::table('erp_settings')->where('setting_key', 'service_charge_rate')->value('value'));
    }

    public function test_the_page_shows_pools_shares_and_settings(): void
    {
        $this->actingAs(Hr4Schema::user('runner', ['payroll.run' => 'all']))->get($this->base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/service-charge')->where('canEdit', false)
                ->where('ratePercent', '7.5')->where('orderTypes', ['Dine-in', 'Room service'])->where('banquets', true)
                ->where('allOrderTypes', ['Dine-in', 'Room service', 'Take-out'])->where('maxRate', 20)
                ->where('collectedThisMonth', 150.25)
                // Everything closed (1,150.25) minus what regular payrolls shared (999.99).
                ->where('waiting', 150.26)
                ->where('pools.0.period_id', 'p2')->where('pools.0.days_shown', '2.5')->where('pools.1.days_shown', '3')
                ->where('selected.period_id', 'p2')->where('shares', [])
                ->where('positions.0.title', 'Restaurant manager')->where('positions.1.department_name', null)->where('positions.1.people', 0)
                ->where('positions.2.title', 'Server')->where('positions.2.people', 2));
        $this->get($this->base.'?period=p1')->assertInertia(fn (AssertableInertia $page) => $page->where('selected.name', 'Oct 1-15')
            ->where('shares.0.name', 'Cy Lim')->where('shares.1.name', 'Ana Cruz')->where('shares.1.days_shown', '2')->where('shares.1.position_title', 'Server')->has('shares', 2));
        $this->get($this->base.'?period=nope')->assertInertia(fn (AssertableInertia $page) => $page->where('selected', null)->where('shares', []));
    }

    public function test_the_payroll_approver_saves_settings_and_managerial_positions(): void
    {
        $this->actingAs(Hr4Schema::user('approver', ['payroll.approve' => 'all']));
        $this->post($this->base.'?period=p1', ['action' => 'settings', 'rate_percent' => '35', 'order_types' => ['Take-out', 'Banquets', 'Dine-in']])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Service charge settings saved. Open restaurant bills use them the next time they change; closed bills keep theirs.');
        $this->assertSame(['service_charge_banquets' => '0', 'service_charge_order_types' => 'Take-out,Dine-in', 'service_charge_rate' => '0.2'],
            DB::table('erp_settings')->where('setting_key', 'like', 'service_charge%')->orderBy('setting_key')->pluck('value', 'setting_key')->all());
        $this->post($this->base, ['action' => 'settings', 'rate_percent' => 'abc', 'banquets' => '1']);
        $this->assertSame('0', DB::table('erp_settings')->where('setting_key', 'service_charge_rate')->value('value'));
        $this->assertSame('', DB::table('erp_settings')->where('setting_key', 'service_charge_order_types')->value('value'));

        $this->post($this->base, ['action' => 'positions', 'managerial' => ['pos-clerk' => '1', 'pos-server' => '0']])
            ->assertRedirect($this->base)->assertSessionHas('success', '2 position(s) changed. Recompute open payrolls to apply it.');
        $this->assertSame(['pos-clerk'], DB::table('positions')->where('is_managerial', 1)->pluck('position_id')->all());
        $this->assertSame(2, DB::table('user_audit_logs')->whereIn('action', ['hr4.service_charge.settings'])->count());
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.service_charge.positions']);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->where('ratePercent', '0')
            ->where('orderTypes', [])->where('banquets', false));
    }

    public function test_shares_are_split_by_days_worked_and_rounded_down(): void
    {
        DB::table('attendance')->insert([
            ['attendance_id' => 'a1', 'user_id' => 'u1', 'clock_in' => '2026-10-16 08:00:00', 'clock_out' => '2026-10-16 17:00:00'],
            ['attendance_id' => 'a2', 'user_id' => 'u1', 'clock_in' => '2026-10-16 18:00:00', 'clock_out' => '2026-10-16 20:00:00'],
            ['attendance_id' => 'a3', 'user_id' => 'u1', 'clock_in' => '2026-10-17 08:00:00', 'clock_out' => null],
            ['attendance_id' => 'a4', 'user_id' => 'u3', 'clock_in' => '2026-10-20 08:00:00', 'clock_out' => '2026-10-20 17:00:00'],
            ['attendance_id' => 'a5', 'user_id' => 'u3', 'clock_in' => '2026-10-31 22:00:00', 'clock_out' => '2026-11-01 06:00:00'],
            ['attendance_id' => 'a6', 'user_id' => 'u2', 'clock_in' => '2026-10-20 08:00:00', 'clock_out' => '2026-10-20 17:00:00'],
            ['attendance_id' => 'a7', 'user_id' => 'u3', 'clock_in' => '2026-11-01 08:00:00', 'clock_out' => '2026-11-01 17:00:00'],
        ]);
        $rules = app(ServiceChargeRules::class);
        $period = ['period_id' => 'p2', 'start_date' => '2026-10-16', 'end_date' => '2026-10-31'];
        $result = $rules->distribution($period, [['employee_id' => 'e1', 'user_id' => 'u1'], ['employee_id' => 'e2', 'user_id' => 'u2'], ['employee_id' => 'e3', 'user_id' => 'u3'], ['employee_id' => 'e4', 'user_id' => null]]);
        // Available: 1,000 collected by Oct 31 minus 999.99 shared by Oct 1-15; e2 is managerial.
        $this->assertSame(['e1' => ['amount' => 0.0, 'days' => 1.0], 'e3' => ['amount' => 0.0, 'days' => 2.0]], $result['shares']);
        $this->assertSame(['period_id' => 'p2', 'collected' => 0.0, 'available' => 0.01, 'distributed' => 0.0, 'carried' => 0.01, 'covered_count' => 2,
            'total_days' => 3.0, 'per_day' => 0.0033], $result['pool']);

        DB::table('rest_orders')->insert(['order_id' => 'o4', 'status' => 'Paid', 'closed_at' => '2026-10-25 12:00:00', 'service_charge_net' => 100]);
        $result = $rules->distribution($period, [['employee_id' => 'e1', 'user_id' => 'u1'], ['employee_id' => 'e3', 'user_id' => 'u3']]);
        $this->assertSame([33.33, 66.67], [$result['shares']['e1']['amount'], $result['shares']['e3']['amount']]);
        $this->assertSame([100.01, 100.0, 0.01], [$result['pool']['available'], $result['pool']['distributed'], $result['pool']['carried']]);
        $this->assertSame([], $rules->distribution($period, [])['shares']);
    }
}
