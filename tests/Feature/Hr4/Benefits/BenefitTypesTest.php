<?php

namespace Tests\Feature\Hr4\Benefits;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class BenefitTypesTest extends TestCase
{
    private string $base = '/hr4/benefits/types';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('hr_benefit_types', function (Blueprint $table) {
            $table->string('benefit_type_id')->primary();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('benefit_plans', function (Blueprint $table) {
            $table->string('plan_id')->primary();
            $table->string('name');
            $table->string('type');
        });
    }

    public function test_only_company_wide_benefits_managers_can_open_it(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('none'))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('dept', ['benefits.manage' => 'department']))->get($this->base)->assertForbidden();
        $this->post($this->base, ['action' => 'save', 'name' => 'Dental'])->assertForbidden();
        $this->assertDatabaseCount('hr_benefit_types', 0);
        $this->actingAs(Hr4Schema::user('all', ['benefits.manage' => 'all']))->get($this->base.'?edit=new')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr4/benefits/types')->where('editing', [])->where('types', []));
    }

    public function test_add_rename_delete_with_the_legacy_messages_and_audits(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['benefits.manage' => 'all']));
        $this->post($this->base, ['action' => 'save', 'name' => ' Dental ', 'is_active' => '1'])->assertRedirect($this->base)->assertSessionHas('success', 'Benefit type added.');
        $id = DB::table('hr_benefit_types')->value('benefit_type_id');
        $this->assertDatabaseHas('hr_benefit_types', ['benefit_type_id' => $id, 'name' => 'Dental', 'is_active' => 1]);
        $this->post($this->base, ['action' => 'save', 'benefit_type_id' => $id, 'name' => 'Dental care'])->assertSessionHas('success', 'Benefit type updated.');
        $this->assertDatabaseHas('hr_benefit_types', ['benefit_type_id' => $id, 'name' => 'Dental care', 'is_active' => 0]);
        $this->post($this->base, ['action' => 'delete', 'benefit_type_id' => $id])->assertSessionHas('success', 'Benefit type deleted.');
        $this->assertDatabaseCount('hr_benefit_types', 0);
        foreach (['create', 'update', 'delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.benefit_type.'.$action]);
        }
    }

    public function test_a_type_used_by_plans_keeps_its_name_and_is_deactivated(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['benefits.manage' => 'all']));
        DB::table('hr_benefit_types')->insert(['benefit_type_id' => 't1', 'name' => 'HMO', 'is_active' => 1]);
        DB::table('benefit_plans')->insert(['plan_id' => 'p1', 'name' => 'Gold', 'type' => 'HMO']);
        $this->get($this->base.'?edit=t1')->assertInertia(fn (AssertableInertia $page) => $page->where('editingUsed', 1)->where('types.0.used', 1));
        $this->post($this->base, ['action' => 'save', 'benefit_type_id' => 't1', 'name' => 'Health'])
            ->assertSessionHas('danger', 'This type is used by benefit plans, so its name is kept for those records. Add a new type instead.');
        $this->post($this->base, ['action' => 'delete', 'benefit_type_id' => 't1'])
            ->assertSessionHas('info', 'This type is used by benefit plans, so it was deactivated instead of deleted.');
        $this->assertDatabaseHas('hr_benefit_types', ['benefit_type_id' => 't1', 'is_active' => 0]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr4.benefit_type.deactivate']);
    }

    public function test_validation_messages_and_legacy_links(): void
    {
        $this->actingAs(Hr4Schema::user('all', ['benefits.manage' => 'all']));
        $this->post($this->base, ['action' => 'save', 'name' => ''])->assertSessionHas('danger', 'Benefit type name is required.');
        $this->post($this->base, ['action' => 'save', 'benefit_type_id' => 'missing', 'name' => 'X'])->assertSessionHas('danger', 'Benefit type not found.');
        $this->post($this->base, ['action' => 'save', 'name' => 'Rice']);
        $this->post($this->base, ['action' => 'save', 'name' => 'Rice'])->assertSessionHas('danger', 'A benefit type with that name already exists.');
        $this->post($this->base, ['action' => 'delete', 'benefit_type_id' => 'missing'])->assertSessionHas('danger', 'Benefit type not found.');
        $this->post($this->base, ['action' => 'other'])->assertSessionHasErrors('action');
        $this->get($this->base.'.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }
}
