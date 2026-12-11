<?php

namespace Tests\Database;

use App\Hr4\Payroll\PayrollRateService;
use App\Hr4\Payroll\PayrollRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class Hr4PayrollRatesTest extends TestCase
{
    use Hr4Parity;

    private const SALARIES = [3000, 9999.99, 14749, 14750, 18000, 20250, 34750, 50000, 120000];

    private const TAXABLE = [-5, 0, 10416.99, 10417, 20000.33, 33333, 100000, 500000];

    private const ANNUAL = [0, 250000, 400000.5, 2000000, 9000000];

    public function test_contributions_and_tax_match_legacy_to_the_centavo(): void
    {
        $script = <<<'PHP'
            $out = ['statutory' => [], 'employer' => [], 'tax' => [], 'annual' => [], 'overlap' => [], 'night' => []];
            foreach ($args['salaries'] as $s) { $out['statutory'][] = hr4_statutory($s); $out['employer'][] = hr4_employer_shares($s); }
            foreach ($args['taxable'] as $t) { $out['tax'][] = hr4_withholding_tax($t); }
            foreach ($args['annual'] as $t) { $out['annual'][] = hr4_annual_tax($t); }
            $out['overlap'] = [hr4_overlap_days('2026-03-01', '2026-03-15', '2026-03-10', '2026-04-02'), hr4_overlap_days('2026-03-01', '2026-03-15', '2026-03-16', '2026-03-20'), hr4_overlap_days('2026-03-01', '2026-03-31', '2026-03-01', '2026-03-31')];
            $out['night'] = [hr4_night_hours(strtotime('2026-03-08 20:00'), strtotime('2026-03-09 07:30')), hr4_night_hours(strtotime('2026-03-08 08:00'), strtotime('2026-03-08 17:00')), hr4_night_hours(strtotime('2026-03-08 03:15'), strtotime('2026-03-08 23:45'))];
            $out['example'] = (new Atiera\Hr4\Payroll\PayrollRateService())->example(Atiera\Hr4\Payroll\PayrollRateService::EXAMPLE_SALARY);
            PHP;
        $expected = $this->legacy('demo.admin', $script, ['salaries' => self::SALARIES, 'taxable' => self::TAXABLE, 'annual' => self::ANNUAL], ['Hr4/hr4.php']);

        $rules = app(PayrollRules::class);
        $actual = ['statutory' => [], 'employer' => [], 'tax' => [], 'annual' => []];
        foreach (self::SALARIES as $s) {
            $actual['statutory'][] = $rules->statutory($s);
            $actual['employer'][] = $rules->employerShares($s);
        }
        foreach (self::TAXABLE as $t) {
            $actual['tax'][] = $rules->withholdingTax($t);
        }
        foreach (self::ANNUAL as $t) {
            $actual['annual'][] = $rules->annualTax($t);
        }
        $actual['overlap'] = [PayrollRules::overlapDays('2026-03-01', '2026-03-15', '2026-03-10', '2026-04-02'), PayrollRules::overlapDays('2026-03-01', '2026-03-15', '2026-03-16', '2026-03-20'), PayrollRules::overlapDays('2026-03-01', '2026-03-31', '2026-03-01', '2026-03-31')];
        $actual['night'] = [PayrollRules::nightHours(strtotime('2026-03-08 20:00'), strtotime('2026-03-09 07:30')), PayrollRules::nightHours(strtotime('2026-03-08 08:00'), strtotime('2026-03-08 17:00')), PayrollRules::nightHours(strtotime('2026-03-08 03:15'), strtotime('2026-03-08 23:45'))];
        $actual['example'] = app(PayrollRateService::class)->example(PayrollRateService::EXAMPLE_SALARY);

        $this->assertSame(json_encode($expected), json_encode($actual));
        $this->assertGreaterThan(0, $actual['tax'][4]);
    }

    public function test_saving_rates_matches_legacy_and_the_page_shows_the_same_tables(): void
    {
        $bracket = (string) DB::table('tax_brackets')->orderBy('lower_bound')->skip(1)->value('bracket_id');
        $annual = (string) DB::table('annual_tax_brackets')->orderBy('lower_bound')->skip(1)->value('bracket_id');
        $args = [
            'setting' => ['sss_employee_rate' => '0.045', 'overtime_multiplier' => 'abc', 'night_diff_rate' => '0.12'],
            'bracket' => [$bracket => ['lower' => '10500', 'base' => '0', 'rate' => '16'], 'nope' => ['lower' => '1', 'base' => '1', 'rate' => '1']],
            'annual' => [$annual => ['lower' => '255000', 'base' => 'x', 'rate' => '15']],
        ];
        $read = <<<'PHP'
            $out = [hr_all('SELECT setting_key, value FROM payroll_settings ORDER BY setting_key'), hr_all('SELECT * FROM tax_brackets ORDER BY lower_bound'), hr_all('SELECT * FROM annual_tax_brackets ORDER BY lower_bound')];
            PHP;
        $expected = $this->legacy('demo.admin', '(new Atiera\Hr4\Payroll\PayrollRateService())->save($args["setting"], $args["bracket"], $args["annual"]);'.$read, $args, ['Hr4/hr4.php']);

        $before = $this->legacy('demo.admin', $read.'$s = new Atiera\Hr4\Payroll\PayrollRateService(); $out[] = $s->settings(); $out[] = $s->taxBrackets(); $out[] = $s->annualTaxBrackets();', [], ['Hr4/hr4.php']);
        $this->actingAs(User::where('username', 'demo.admin')->firstOrFail())->get('/hr4/payroll/contributions')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/contributions')->where('canEdit', true)
                ->where('settings', array_map(static fn ($r) => $r + ['shown' => rtrim(rtrim($r['value'], '0'), '.')], $before[3]))
                ->where('brackets.1.lower_bound', $before[4][1]['lower_bound'])->where('annual.0.bracket_id', $before[5][0]['bracket_id']));

        $this->post('/hr4/payroll/contributions', $args)->assertSessionHas('success');
        $actual = [\App\Support\Db::all('SELECT setting_key, value FROM payroll_settings ORDER BY setting_key'), \App\Support\Db::all('SELECT * FROM tax_brackets ORDER BY lower_bound'), \App\Support\Db::all('SELECT * FROM annual_tax_brackets ORDER BY lower_bound')];
        $this->assertSame($expected, $actual);
        $this->assertNotSame($before[0], $actual[0]);
        $this->actingAs(User::where('username', 'demo.employee')->firstOrFail())->get('/hr4/payroll/contributions')->assertForbidden();
    }
}
