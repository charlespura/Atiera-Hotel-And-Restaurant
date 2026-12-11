<?php

namespace Tests\Database;

use App\Hr4\Payroll\ServiceChargeRules;
use App\Hr4\Payroll\ServiceChargeService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4ServiceChargeTest extends TestCase
{
    use Hr4Parity;

    public function test_collection_sharing_and_the_page_lists_match_legacy(): void
    {
        $args = $this->rows();
        $script = <<<'PHP'
            foreach ($args['seed'] as [$sql, $params]) {
                hr_exec($sql, $params);
            }
            $service = new Atiera\Hr4\Payroll\ServiceChargeService();
            $out = ['rate' => sc_rate(), 'types' => sc_order_types(), 'banquets' => sc_applies_to_banquets(), 'collected' => []];
            foreach ($args['ranges'] as [$from, $to]) {
                $out['collected'][] = sc_collected($from, $to);
            }
            $out['days'] = sc_days_worked(array_column($args['employees'], 'user_id'), '2026-08-16', '2026-08-31');
            $out['first'] = sc_distribution($args['first'], $args['employees']);
            sc_save_pool($out['first']['pool']);
            foreach ($out['first']['shares'] as $employee => $share) {
                hr_exec('UPDATE payslips SET service_charge = ?, service_charge_days = ? WHERE period_id = ? AND employee_id = ?', [$share['amount'], $share['days'], $args['first']['period_id'], $employee]);
            }
            $out['second'] = sc_distribution($args['second'], $args['employees']);
            sc_save_pool($out['second']['pool']);
            $out['waiting'] = sc_waiting();
            $out['pools'] = array_map(fn ($p) => array_diff_key($p, ['computed_at' => 1]), $service->pools());
            $out['pool'] = $service->pool($args['first']['period_id']);
            $out['shares'] = $service->shares($args['first']['period_id']);
            $out['positions'] = $service->positions();
            $out['percent'] = $service->ratePercent();
            PHP;
        $expected = $this->legacy('demo.admin', $script, $args, ['Hr4/hr4.php']);

        foreach ($args['seed'] as [$sql, $params]) {
            DB::statement($sql, $params);
        }
        $rules = app(ServiceChargeRules::class);
        $service = app(ServiceChargeService::class);
        $actual = ['rate' => $rules->rate(), 'types' => $rules->orderTypes(), 'banquets' => $rules->appliesToBanquets(), 'collected' => []];
        foreach ($args['ranges'] as [$from, $to]) {
            $actual['collected'][] = $rules->collected($from, $to);
        }
        $actual['days'] = $rules->daysWorked(array_column($args['employees'], 'user_id'), '2026-08-16', '2026-08-31');
        $actual['first'] = $rules->distribution($args['first'], $args['employees']);
        $rules->savePool($actual['first']['pool']);
        foreach ($actual['first']['shares'] as $employee => $share) {
            DB::update('UPDATE payslips SET service_charge = ?, service_charge_days = ? WHERE period_id = ? AND employee_id = ?', [$share['amount'], $share['days'], $args['first']['period_id'], $employee]);
        }
        $actual['second'] = $rules->distribution($args['second'], $args['employees']);
        $rules->savePool($actual['second']['pool']);
        $actual['waiting'] = $rules->waiting();
        $actual['pools'] = $service->pools();
        $actual['pool'] = $service->pool($args['first']['period_id']);
        $actual['shares'] = $service->shares($args['first']['period_id']);
        $actual['positions'] = $service->positions();
        $actual['percent'] = $service->ratePercent();

        unset($expected['pool']['computed_at'], $actual['pool']['computed_at'], $expected['pool']['created_at'], $actual['pool']['created_at']);
        $this->assertSame(json_decode(json_encode($expected), true), json_decode(json_encode($actual), true));

        // The rows reach every rule: two covered people share by days worked, the manager gets nothing, a remainder carries.
        $this->assertSame(['7.5', ['Dine-in', 'Take-out'], false], [$actual['percent'], $actual['types'], $actual['banquets']]);
        $this->assertCount(2, $actual['first']['shares']);
        $this->assertGreaterThan(0, $actual['first']['pool']['carried']);
        $this->assertGreaterThan(0, $actual['second']['pool']['distributed']);
        $this->assertCount(2, $actual['shares']);

        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/payroll/service-charge?period='.$args['first']['period_id'])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/service-charge')->where('canEdit', true)
                ->where('selected.period_id', $args['first']['period_id'])->where('shares.0.name', $actual['shares'][0]['name'])
                ->where('ratePercent', '7.5')->where('waiting', fn ($waiting) => (float) $waiting === $actual['waiting']));
    }

    public function test_saving_settings_and_managerial_positions_matches_legacy(): void
    {
        $positions = DB::table('positions')->orderBy('title')->limit(3)->pluck('position_id')->all();
        $args = ['managerial' => [$positions[0], $positions[2], 'no-such-position']];
        $read = '$out[] = hr_all("SELECT setting_key, value FROM erp_settings WHERE setting_key LIKE \'service_charge%\' ORDER BY setting_key"); $out[] = hr_all("SELECT position_id, is_managerial FROM positions ORDER BY position_id");';
        $script = '$s = new Atiera\Hr4\Payroll\ServiceChargeService(); $out = []; $s->saveSettings(12.345, ["Room service", "Banquets", "Take-out"], true); $out[] = $s->saveManagerialPositions($args["managerial"]); '.$read;
        $expected = $this->legacy('demo.admin', $script, $args, ['Hr4/hr4.php']);

        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail());
        $this->post('/hr4/payroll/service-charge', ['action' => 'settings', 'rate_percent' => '12.345', 'order_types' => ['Room service', 'Banquets', 'Take-out'], 'banquets' => '1'])->assertRedirect('/hr4/payroll/service-charge');
        $this->post('/hr4/payroll/service-charge', ['action' => 'positions', 'managerial' => array_fill_keys($args['managerial'], '1')])
            ->assertSessionHas('success', $expected[0].' position(s) changed. Recompute open payrolls to apply it.');
        $actual = [$expected[0], \App\Support\Db::all("SELECT setting_key, value FROM erp_settings WHERE setting_key LIKE 'service_charge%' ORDER BY setting_key"), \App\Support\Db::all('SELECT position_id, is_managerial FROM positions ORDER BY position_id')];
        $this->assertSame($expected, $actual);
        $this->assertGreaterThan(0, $expected[0]);
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/payroll/service-charge')->assertForbidden();
    }

    /** Settings, bills, a banquet, attendance and two August payrolls, as statements run the same way on both sides. */
    private function rows(): array
    {
        $people = DB::select('SELECT employee_id, user_id, position_id FROM employees WHERE user_id IS NOT NULL ORDER BY employee_id LIMIT 4');
        $this->assertCount(4, $people);
        $schedule = (string) DB::table('employee_schedules')->value('schedule_id');
        $outlet = (string) DB::table('rest_outlets')->value('outlet_id');
        $admin = (string) DB::table('users')->where('username', 'demo.admin')->value('user_id');
        $employees = array_map(static fn ($p) => ['employee_id' => $p->employee_id, 'user_id' => $p->user_id], $people);
        $employees[] = ['employee_id' => 'no-user', 'user_id' => null];
        $attendance = [];
        foreach ([[0, '2026-08-03 08:00'], [0, '2026-08-04 08:00'], [0, '2026-08-04 13:00'], [1, '2026-08-05 08:00'], [1, '2026-08-06 08:00'], [1, '2026-08-07 08:00'],
            [2, '2026-08-05 08:00'], [3, '2026-08-08 08:00'], [1, '2026-08-20 08:00'], [3, '2026-08-21 08:00'], [3, '2026-08-31 23:00']] as $i => [$who, $in]) {
            $attendance[] = ['INSERT INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_out) VALUES (?, ?, ?, ?, ?)',
                ["att-sc-$i", $schedule, $people[$who]->user_id, "$in:00", $i === 7 ? null : date('Y-m-d H:i:s', strtotime("$in +4 hours"))]];
        }

        return [
            'employees' => $employees,
            'first' => ['period_id' => 'pp-sc-1', 'start_date' => '2026-08-01', 'end_date' => '2026-08-15'],
            'second' => ['period_id' => 'pp-sc-2', 'start_date' => '2026-08-16', 'end_date' => '2026-08-31'],
            'ranges' => [[null, '2026-08-15'], ['2026-08-01', '2026-08-15'], ['2026-08-16', '2026-08-31'], [null, '2026-12-31']],
            'seed' => [
                ["UPDATE erp_settings SET value = CASE setting_key WHEN 'service_charge_rate' THEN '0.075' WHEN 'service_charge_order_types' THEN 'Dine-in,Take-out , Banquets' ELSE '0' END WHERE setting_key IN ('service_charge_rate', 'service_charge_order_types', 'service_charge_banquets')", []],
                ['UPDATE positions SET is_managerial = CASE WHEN position_id = ? THEN 1 ELSE 0 END', [$people[2]->position_id]],
                ['UPDATE employees SET position_id = (SELECT position_id FROM positions WHERE position_id <> ? ORDER BY position_id LIMIT 1) WHERE employee_id IN (?, ?, ?)', [$people[2]->position_id, $people[0]->employee_id, $people[1]->employee_id, $people[3]->employee_id]],
                ["INSERT INTO rest_orders (order_id, order_no, outlet_id, opened_by, status, closed_at, service_charge_net) VALUES
                    ('ord-sc-1', 'SC-PARITY-1', ?, ?, 'Paid', '2026-08-02 19:00:00', 1000.08), ('ord-sc-2', 'SC-PARITY-2', ?, ?, 'Charged to room', '2026-08-15 23:30:00', 333.33),
                    ('ord-sc-3', 'SC-PARITY-3', ?, ?, 'Void', '2026-08-10 10:00:00', 50), ('ord-sc-4', 'SC-PARITY-4', ?, ?, 'Paid', '2026-08-20 12:00:00', 99.99)", [$outlet, $admin, $outlet, $admin, $outlet, $admin, $outlet, $admin]],
                ["UPDATE rest_events SET status = 'Completed', event_date = '2026-08-09', service_charge_net = 250.5", []],
                ["INSERT INTO payroll_periods (period_id, name, start_date, end_date, pay_date, status) VALUES ('pp-sc-1', 'Parity Aug 1-15', '2026-08-01', '2026-08-15', '2026-08-15', 'Released'), ('pp-sc-2', 'Parity Aug 16-31', '2026-08-16', '2026-08-31', '2026-08-31', 'Computed')", []],
                ["INSERT INTO payslips (payslip_id, period_id, employee_id) VALUES ('ps-sc-1', 'pp-sc-1', ?), ('ps-sc-2', 'pp-sc-1', ?), ('ps-sc-3', 'pp-sc-1', ?), ('ps-sc-4', 'pp-sc-1', ?)", array_column(array_slice($employees, 0, 4), 'employee_id')],
                ...$attendance,
            ],
        ];
    }
}
