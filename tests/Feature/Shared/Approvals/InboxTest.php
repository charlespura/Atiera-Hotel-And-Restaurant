<?php

namespace Tests\Feature\Shared\Approvals;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class InboxTest extends TestCase
{
    private string $base = '/shared/approvals/inbox';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$p) => implode('', array_map(fn ($v) => (string) $v, $p)));
        Schema::create('approval_delegations', function (Blueprint $t) {
            $t->string('approver_user_id')->primary();
            $t->string('backup_user_id');
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->string('set_by')->nullable();
        });
        Schema::create('erp_settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('value')->nullable();
        });
        Schema::create('leave_requests', function (Blueprint $t) {
            $t->id();
            $t->string('employee_id');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('status');
        });
        DB::table('departments')->insert([['department_id' => 'd1', 'name' => 'Kitchen'], ['department_id' => 'd2', 'name' => 'Hotel']]);
        foreach ([['u-mgr', 'd1', 'Mia', 'Manager'], ['u-cook', 'd1', 'Cy', 'Cook'], ['u-far', 'd2', 'Far', 'Away']] as [$u, $d, $f, $l]) {
            DB::table('employees')->insert(['employee_id' => 'e-'.$u, 'user_id' => $u, 'department_id' => $d, 'first_name' => $f, 'last_name' => $l, 'status' => '1']);
        }
    }

    public function test_an_approver_names_a_backup_from_their_department(): void
    {
        $this->actingAs(Hr4Schema::user('u-mgr', ['leave.approve' => 'department']));
        Hr4Schema::user('u-cook');
        Hr4Schema::user('u-far');
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/approvals/inbox')->where('isApprover', true)
            ->where('total', 0)->has('choices', 1)->where('choices.0.user_id', 'u-cook')->where('canManage', false));
        $this->post($this->base, ['action' => 'set_backup', 'backup_user_id' => 'u-far'])
            ->assertSessionHas('danger', 'The backup must be active staff in the same department, or someone who already approves the same kind of requests company-wide.');
        $this->post($this->base, ['action' => 'set_backup', 'backup_user_id' => 'u-cook', 'starts_on' => '2026-12-20'])
            ->assertSessionHas('danger', 'Give both dates, or leave both empty (the backup then covers only while you are on approved leave).');
        $this->post($this->base, ['action' => 'set_backup', 'backup_user_id' => 'u-cook'])->assertRedirect($this->base)
            ->assertSessionHas('success', 'Cy Cook is now the backup approver for you.');
        $this->assertDatabaseHas('approval_delegations', ['approver_user_id' => 'u-mgr', 'backup_user_id' => 'u-cook', 'set_by' => 'u-mgr']);
        $this->post($this->base, ['action' => 'set_backup', 'approver_user_id' => 'u-far', 'backup_user_id' => 'u-cook'])->assertForbidden();
        $this->post($this->base, ['action' => 'remove_backup'])->assertSessionHas('info', 'Backup approver removed.');
        $this->assertDatabaseCount('approval_delegations', 0);
        $this->get('/shared/approvals/inbox.php')->assertStatus(308);
    }

    public function test_hr_sees_and_sets_everyones_backups(): void
    {
        Hr4Schema::user('u-mgr', ['leave.approve' => 'department']);
        Hr4Schema::user('u-cook');
        DB::table('approval_delegations')->insert(['approver_user_id' => 'u-mgr', 'backup_user_id' => 'u-cook', 'starts_on' => date('Y-m-d'), 'ends_on' => date('Y-m-d', strtotime('+3 days'))]);
        $this->actingAs(Hr4Schema::user('hr', ['approval.delegate.manage' => 'all']))->get($this->base)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', true)->has('delegations', 1)->where('delegations.0.active', true)
                ->where('approvers.0.user_id', 'u-mgr')->where('isApprover', false));
        $this->post($this->base, ['action' => 'remove_backup', 'approver_user_id' => 'u-mgr'])->assertSessionHas('info', 'Backup approver removed.');
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'approvals.backup.remove', 'target_user_id' => 'u-mgr']);
    }
}
