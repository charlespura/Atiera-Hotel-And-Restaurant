<?php

namespace Tests\Feature\Exports;

use App\Support\FieldCrypto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ExportProtectionPageTest extends TestCase
{
    private string $base = '/shared/user/pdf-report-password';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        $this->root = ExportSchema::create();
        $this->travelTo('2026-12-12 10:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_admins_change_levels_and_look_up_a_lost_password(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all', 'report.password.manage' => 'all']));
        DB::table('report_exports')->insert([
            'export_id' => 'EXP-261212-ABCD', 'report_key' => 'payroll', 'report_label' => 'Payroll register', 'format' => 'pdf', 'protection' => 'confirm',
            'password_encrypted' => app(FieldCrypto::class)->encrypt('AAAA-BBBB-CCCC'), 'file_name' => 'p.pdf', 'file_path' => 'private/exports/202612/EXP-261212-ABCD.pdf',
            'exported_by' => 'u-pay', 'exported_by_name' => 'Pat Pay', 'created_at' => '2026-12-12 09:00:00', 'expires_at' => '2026-12-13 09:00:00',
        ]);
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/user/pdf-report-password')
            ->where('ready', true)->where('canManage', true)->where('reports.0.key', 'requisitions')->where('reports.0.where', 'Requisitions')
            ->where('recent.0.has_password', true)->where('recent.0.available', true)->where('revealed', null));

        $this->post($this->base, ['action' => 'save', 'level' => ['rooms' => 'password', 'requisitions' => 'none', 'nope' => 'none', 'guests' => 'weird']])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Export protection saved for 1 report(s).');
        $this->assertDatabaseHas('report_export_settings', ['report_key' => 'rooms', 'protection' => 'password', 'updated_by' => 'u-admin']);
        $this->assertSame(1, DB::table('report_export_settings')->count());
        $this->post($this->base, ['action' => 'save', 'level' => ['rooms' => 'password']])->assertSessionHas('info', 'Nothing changed.');

        $this->post($this->base, ['action' => 'reveal', 'export_id' => 'EXP-261212-ABCD'])->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('revealed.password', 'AAAA-BBBB-CCCC')->where('revealed.by', 'Pat Pay'));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'export.password.view']);
        $this->get($this->base.'?q=nothing')->assertInertia(fn (AssertableInertia $page) => $page->has('recent', 0));
    }

    public function test_managers_only_view_and_staff_cannot_open_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-mgr', ['leave.approve' => 'department']));
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-mgr', 'department_id' => 'd1', 'first_name' => 'M', 'last_name' => 'G']);
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false));
        $this->post($this->base, ['action' => 'save', 'level' => ['rooms' => 'none']])->assertForbidden();
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
        $this->get($this->base.'.php')->assertStatus(308);
    }
}
