<?php

namespace Tests\Feature\Shared\Executive;

use App\Shared\Executive\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class DashboardTest extends TestCase
{
    private string $base = '/shared/executive/dashboard';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        $tables = [
            'fin_accounts' => ['account_code', 'type', 'is_cash:int', 'is_active:int'],
            'fin_journal' => ['entry_id', 'status', 'entry_date'],
            'fin_journal_lines' => ['entry_id', 'account_code', 'debit:dec', 'credit:dec', 'department_id'],
            'payroll_periods' => ['period_id', 'status', 'end_date'],
            'payslips' => ['period_id', 'gross_pay:dec', 'service_charge:dec', 'sss_er:dec', 'sss_ec:dec', 'philhealth_er:dec', 'pagibig_er:dec'],
            'hotel_rooms' => ['room_id', 'is_active:int', 'housekeeping_status'],
            'hotel_folio_items' => ['item_id', 'kind', 'source', 'posted_date', 'amount:dec', 'benefit_of', 'benefit_discount:dec'],
            'hotel_reservations' => ['status', 'arrival', 'departure'],
            'rest_orders' => ['status', 'covers:int', 'total:dec', 'service_charge:dec', 'closed_at'],
            'rest_table_bookings' => ['status', 'reserved_at'],
            'rest_events' => ['status', 'event_date', 'pax:int'],
            'attendance' => ['user_id', 'clock_in'],
            'leave_requests' => ['employee_id', 'status', 'start_date', 'end_date'],
            'fleet_trips' => ['status', 'depart_at'],
            'fleet_vehicles' => ['vehicle_id'],
            'fin_budgets' => ['fiscal_year:int', 'amount:dec'],
            'fin_budget_usage' => ['fiscal_year:int', 'kind', 'amount:dec'],
            'inventory_items' => ['item_id', 'name', 'is_active:int', 'reorder_level:dec'],
            'inventory_stock' => ['item_id', 'qty:dec'],
            'purchase_orders' => ['status', 'total:dec'],
            'maintenance_orders' => ['status'],
            'security_alerts' => ['severity', 'checked_at'],
            'erp_settings' => ['setting_key', 'value'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) {
                    [$col, $type] = array_pad(explode(':', $column), 2, 'string');
                    match ($type) {
                        'int' => $t->integer($col)->default(0),
                        'dec' => $t->decimal($col, 12, 2)->default(0),
                        default => $t->string($col)->nullable(),
                    };
                }
            });
        }
        DB::table('fin_accounts')->insert([
            ['account_code' => '1000', 'type' => 'Asset', 'is_cash' => 1, 'is_active' => 1],
            ['account_code' => '4000', 'type' => 'Revenue', 'is_cash' => 0, 'is_active' => 1],
            ['account_code' => '4100', 'type' => 'Revenue', 'is_cash' => 0, 'is_active' => 1],
            ['account_code' => '4300', 'type' => 'Revenue', 'is_cash' => 0, 'is_active' => 1],
        ]);
        DB::table('fin_journal')->insert([['entry_id' => 'j1', 'status' => 'Posted', 'entry_date' => '2026-12-05'], ['entry_id' => 'j2', 'status' => 'Posted', 'entry_date' => '2026-11-05'],
            ['entry_id' => 'j3', 'status' => 'Draft', 'entry_date' => '2026-12-05']]);
        DB::table('fin_journal_lines')->insert([
            ['entry_id' => 'j1', 'account_code' => '1000', 'debit' => 1500, 'credit' => 0],
            ['entry_id' => 'j1', 'account_code' => '4000', 'debit' => 0, 'credit' => 1000],
            ['entry_id' => 'j1', 'account_code' => '4100', 'debit' => 0, 'credit' => 400],
            ['entry_id' => 'j1', 'account_code' => '4300', 'debit' => 0, 'credit' => 100],
            ['entry_id' => 'j2', 'account_code' => '4000', 'debit' => 0, 'credit' => 500],
            ['entry_id' => 'j3', 'account_code' => '4000', 'debit' => 0, 'credit' => 9999],
        ]);
        DB::table('hotel_rooms')->insert([['room_id' => 'r1', 'is_active' => 1, 'housekeeping_status' => 'Clean'], ['room_id' => 'r2', 'is_active' => 1, 'housekeeping_status' => 'Out of order']]);
        DB::table('hotel_folio_items')->insert([['kind' => 'Room', 'source' => 'Room night', 'posted_date' => '2026-12-05', 'amount' => 1120], ['kind' => 'Room', 'source' => 'Room night', 'posted_date' => '2026-12-06', 'amount' => 1120]]);
        DB::table('payroll_periods')->insert(['period_id' => 'p1', 'status' => 'Released', 'end_date' => '2026-12-10']);
        DB::table('payslips')->insert(['period_id' => 'p1', 'gross_pay' => 300, 'service_charge' => 50, 'sss_er' => 10]);
        DB::table('inventory_items')->insert([['item_id' => 'i1', 'name' => 'Rice', 'is_active' => 1, 'reorder_level' => 5], ['item_id' => 'i2', 'name' => 'Oil', 'is_active' => 1, 'reorder_level' => 2]]);
        DB::table('inventory_stock')->insert([['item_id' => 'i1', 'qty' => 3], ['item_id' => 'i2', 'qty' => 9]]);
        DB::table('security_alerts')->insert(['severity' => 'High', 'checked_at' => null]);
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_the_period_follows_the_legacy_rules(): void
    {
        $s = app(DashboardService::class);
        $today = CarbonImmutable::parse('2026-12-12');
        $this->assertSame(['2026-12', '2026-12-01', '2026-12-12', '2026-11-01', '2026-11-12'], $s->period('', $today));
        $this->assertSame(['2026-10', '2026-10-01', '2026-10-31', '2026-09-01', '2026-09-30'], $s->period('2026-10', $today));
        $this->assertSame(['2027-02', '2027-02-01', '2027-02-01', '2027-01-01', '2027-01-01'], $s->period('2027-02', $today));
        $this->assertSame(['2026-03', '2026-03-01', '2026-03-31', '2026-02-01', '2026-02-28'], $s->period('2026-03', $today));
        $this->assertSame('2026-12', $s->period('2026-13', $today)[0]);
    }

    public function test_the_general_manager_sees_the_figures(): void
    {
        $this->actingAs(Hr4Schema::user('u-gm', ['executive.dashboard.view' => 'all', 'security.alerts.receive' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/executive/dashboard')
            ->where('month', '2026-12')->where('periodLabel', 'December 2026 (to Dec 12)')->where('compareLabel', 'Nov 1–Nov 12')
            ->where('figures.revenue', ['rooms' => 1000, 'fnb' => 400, 'banquets' => 0, 'other' => 100, 'total' => 1500])
            ->where('figures.revenueBefore.total', 500)
            ->where('figures.rooms.sold', 2)->where('figures.rooms.available', 24)->where('figures.rooms.revenue', 2000)->where('figures.rooms.adr', 1000)
            ->where('figures.rooms.occupancy', 8.3)->where('figures.labor', 260)->where('figures.laborPct', 17.3)
            ->where('figures.money.cash', 1500)->where('figures.logistics.low_stock', 1)->where('figures.today.out_of_order', 1)
            ->where('figures.highSecurityAlerts', 1)->has('figures.trend.labels', 30)->where('figures.trend.days.29', '2026-12-11')
            ->where('figures.trend.rooms.23', 1000)->where('figures.trend.occupancy.24', 50));
        $this->get($this->base.'.php?month=2026-11')->assertStatus(308)->assertRedirect($this->base.'?month=2026-11');
    }

    /** The senior/PWD discount comes off the rooms or the restaurant it was given on, and off the average room rate. */
    public function test_senior_and_pwd_discounts_come_off_the_sales_they_were_given_on(): void
    {
        DB::table('erp_settings')->insert(['setting_key' => 'hotel_department_id', 'value' => 'D-HOTEL']);
        DB::table('fin_accounts')->insert(['account_code' => '4800', 'type' => 'Revenue', 'is_cash' => 0, 'is_active' => 1]);
        DB::table('fin_journal')->insert(['entry_id' => 'j4', 'status' => 'Posted', 'entry_date' => '2026-12-06']);
        DB::table('fin_journal_lines')->insert([
            ['entry_id' => 'j4', 'account_code' => '4800', 'debit' => 200, 'credit' => 0, 'department_id' => 'D-HOTEL'],
            ['entry_id' => 'j4', 'account_code' => '4800', 'debit' => 30, 'credit' => 0, 'department_id' => 'D-REST'],
        ]);
        DB::table('hotel_folio_items')->insert([
            ['item_id' => 'night', 'kind' => 'Room', 'source' => 'Room night', 'posted_date' => '2026-12-06', 'amount' => 1120, 'benefit_of' => null, 'benefit_discount' => 0],
            ['item_id' => 'off', 'kind' => 'Senior/PWD discount', 'source' => 'Senior/PWD', 'posted_date' => '2026-12-06', 'amount' => -320, 'benefit_of' => 'night', 'benefit_discount' => 200],
        ]);
        $this->actingAs(Hr4Schema::user('u-gm', ['executive.dashboard.view' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('figures.revenue', ['rooms' => 800, 'fnb' => 370, 'banquets' => 0, 'other' => 100, 'total' => 1270])
            ->where('figures.trend.rooms.24', -200)->where('figures.trend.fnb.24', -30)
            ->where('figures.rooms.sold', 3)->where('figures.rooms.revenue', 2800)->where('figures.rooms.adr', 933.33));
    }

    public function test_others_cannot_open_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
    }
}
