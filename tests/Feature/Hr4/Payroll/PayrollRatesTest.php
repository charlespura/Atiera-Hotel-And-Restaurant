<?php

namespace Tests\Feature\Hr4\Payroll;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class PayrollRatesTest extends TestCase
{
    private string $base = '/hr4/payroll/contributions';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::payroll();
        DB::table('payroll_settings')->insert([
            ['setting_key' => 'sss_employee_rate', 'value' => '0.0500', 'label' => 'SSS employee rate'],
            ['setting_key' => 'sss_msc_max', 'value' => '35000.0000', 'label' => 'SSS maximum salary credit'],
        ]);
        DB::table('tax_brackets')->insert([
            ['bracket_id' => 'b1', 'lower_bound' => '0.00', 'base_tax' => '0.00', 'rate' => '0.0000'],
            ['bracket_id' => 'b2', 'lower_bound' => '10417.00', 'base_tax' => '0.00', 'rate' => '0.1500'],
        ]);
        DB::table('annual_tax_brackets')->insert([
            ['bracket_id' => 'a1', 'lower_bound' => '0.00', 'base_tax' => '0.00', 'rate' => '0.0000'],
            ['bracket_id' => 'a2', 'lower_bound' => '250000.00', 'base_tax' => '0.00', 'rate' => '0.1500'],
        ]);
    }

    public function test_payroll_runners_read_the_rates_and_only_approvers_change_them(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);

        $this->actingAs(Hr4Schema::user('runner', ['payroll.run' => 'all']))->get($this->base)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/payroll/contributions')->where('canEdit', false)
                ->where('settings.0.setting_key', 'sss_employee_rate')->where('settings.0.shown', '0.05')->where('settings.1.shown', '35000')
                ->where('brackets.1.rate_percent', '15')->where('annual.1.bracket_id', 'a2')->where('annual.1.rate_percent', '15')->where('example', 18000)
                // 18,000 a month: SSS 18,000 × 5% ÷ 2; PhilHealth and Pag-IBIG on their default bases and rates.
                ->where('statutory', ['sss' => 450, 'philhealth' => 225, 'pagibig' => 100])
                ->where('employer', ['msc' => 18000, 'sss_er' => 900, 'sss_ec' => 15, 'philhealth_er' => 225, 'pagibig_er' => 100])
                // Taxable 9,000 − 775 = 8,225 is under the first taxed bracket.
                ->where('tax', 0));
        $this->post($this->base, ['setting' => ['sss_employee_rate' => '0.06']])->assertForbidden();
        $this->assertDatabaseHas('payroll_settings', ['setting_key' => 'sss_employee_rate', 'value' => '0.0500']);
    }

    public function test_approvers_save_settings_and_brackets_skipping_values_that_are_not_numbers(): void
    {
        $this->actingAs(Hr4Schema::user('approver', ['payroll.approve' => 'all']));
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true));
        $this->post($this->base, [
            'setting' => ['sss_employee_rate' => '0.045', 'sss_msc_max' => 'lots'],
            'bracket' => ['b2' => ['lower' => '10000', 'base' => '0', 'rate' => '20'], 'b1' => ['lower' => '0', 'base' => 'x', 'rate' => '0']],
            'annual' => ['a2' => ['lower' => '260000', 'base' => '10', 'rate' => '15']],
        ])->assertRedirect($this->base)->assertSessionHas('success', 'Rates saved. Recompute open payroll periods to apply them.');
        $this->assertEquals(0.045, (float) DB::table('payroll_settings')->where('setting_key', 'sss_employee_rate')->value('value'));
        $this->assertEquals(35000, (float) DB::table('payroll_settings')->where('setting_key', 'sss_msc_max')->value('value'));
        $this->assertEquals([10000.0, 0.0, 0.2], array_map('floatval', array_values((array) DB::table('tax_brackets')->where('bracket_id', 'b2')->first(['lower_bound', 'base_tax', 'rate']))));
        $this->assertEquals([260000.0, 10.0, 0.15], array_map('floatval', array_values((array) DB::table('annual_tax_brackets')->where('bracket_id', 'a2')->first(['lower_bound', 'base_tax', 'rate']))));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.payroll.rates_update']);
        $this->get($this->base)->assertInertia(fn (AssertableInertia $page) => $page->where('statutory.sss', 405)
            ->where('brackets.1.rate_percent', '20'));
    }
}
