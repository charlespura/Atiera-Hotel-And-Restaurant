<?php

namespace Tests\Feature\Hr4\Separation;

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SeparationTypesTest extends TestCase
{
    private string $base = '/hr4/separation/types';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::separation();
    }

    public function test_only_company_wide_separation_approvers_can_open_it(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('dept', ['separation.approve' => 'department']))->get($this->base)->assertForbidden();
        $this->post($this->base, ['action' => 'save', 'name' => 'Layoff'])->assertForbidden();
        $this->assertDatabaseCount('hr_separation_types', 0);
        $this->actingAs(Hr4Schema::user('all', ['separation.approve' => 'all']))->get($this->base.'?edit=new')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/separation/types')->where('editing', [])->where('types', []));
    }

    public function test_add_rename_delete_with_the_legacy_messages_and_audits(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['separation.approve' => 'all']));
        $this->post($this->base, ['action' => 'save', 'name' => ' Layoff ', 'is_active' => '1'])->assertRedirect($this->base)->assertSessionHas('success', 'Separation type added.');
        $id = DB::table('hr_separation_types')->value('separation_type_id');
        $this->assertDatabaseHas('hr_separation_types', ['separation_type_id' => $id, 'name' => 'Layoff', 'is_active' => 1]);
        $this->post($this->base, ['action' => 'save', 'separation_type_id' => $id, 'name' => 'Redundancy'])->assertSessionHas('success', 'Separation type updated.');
        $this->assertDatabaseHas('hr_separation_types', ['separation_type_id' => $id, 'name' => 'Redundancy', 'is_active' => 0]);
        $this->post($this->base, ['action' => 'delete', 'separation_type_id' => $id])->assertSessionHas('success', 'Separation type deleted.');
        $this->assertDatabaseCount('hr_separation_types', 0);
        foreach (['create', 'update', 'delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.separation_type.'.$action]);
        }
    }

    public function test_used_types_keep_their_name_and_workflow_types_stay(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['separation.approve' => 'all']));
        DB::table('hr_separation_types')->insert([
            ['separation_type_id' => 't1', 'name' => 'Termination', 'system_key' => null, 'is_active' => 1],
            ['separation_type_id' => 't2', 'name' => 'Resignation', 'system_key' => 'resignation', 'is_active' => 1],
        ]);
        DB::table('separations')->insert(['separation_id' => 's1', 'employee_id' => 'e1', 'type' => 'Termination', 'reason' => 'x']);
        $this->get($this->base.'?edit=t1')->assertInertia(fn (AssertableInertia $page) => $page->where('editingUsed', 1)
            ->where('types.0.name', 'Resignation')->where('types.1.used', 1));
        $this->post($this->base, ['action' => 'save', 'separation_type_id' => 't1', 'name' => 'Dismissal'])
            ->assertSessionHas('danger', 'This type is used by separation records, so its name is kept for history. Add a new type instead.');
        $this->post($this->base, ['action' => 'delete', 'separation_type_id' => 't1'])
            ->assertSessionHas('info', 'This type is used by separation records, so it was deactivated instead of deleted.');
        $this->assertDatabaseHas('hr_separation_types', ['separation_type_id' => 't1', 'is_active' => 0]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.separation_type.deactivate']);

        $this->post($this->base, ['action' => 'save', 'separation_type_id' => 't2', 'name' => 'Resignation'])->assertSessionHas('success', 'Separation type updated.');
        $this->assertDatabaseHas('hr_separation_types', ['separation_type_id' => 't2', 'is_active' => 1]);
        $this->post($this->base, ['action' => 'delete', 'separation_type_id' => 't2'])
            ->assertSessionHas('danger', 'This type is required by a Self-Service or HR workflow and cannot be removed.');
        $this->assertDatabaseHas('hr_separation_types', ['separation_type_id' => 't2']);
    }

    public function test_validation_messages_and_legacy_links(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['separation.approve' => 'all']));
        $this->post($this->base, ['action' => 'save', 'name' => ''])->assertSessionHas('danger', 'Separation type name is required.');
        $this->post($this->base, ['action' => 'save', 'separation_type_id' => 'missing', 'name' => 'X'])->assertSessionHas('danger', 'Separation type not found.');
        $this->post($this->base, ['action' => 'save', 'name' => 'Layoff']);
        $this->post($this->base, ['action' => 'save', 'name' => 'Layoff'])->assertSessionHas('danger', 'A separation type with that name already exists.');
        $this->post($this->base, ['action' => 'delete', 'separation_type_id' => 'missing'])->assertSessionHas('danger', 'Separation type not found.');
        $this->post($this->base, ['action' => 'other'])->assertSessionHasErrors('action');
        $this->get($this->base.'.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }
}
