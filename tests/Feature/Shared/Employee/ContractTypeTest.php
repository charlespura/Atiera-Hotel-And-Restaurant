<?php

namespace Tests\Feature\Shared\Employee;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ContractTypeTest extends TestCase
{
    private string $base = '/shared/employee/contract-type';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::table('employees', fn (Blueprint $table) => $table->string('contract_type_id')->nullable());
        Schema::create('contract_types', function (Blueprint $table) {
            $table->string('contract_type_id')->primary();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->string('system_key')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_probationary')->default(false);
        });
        foreach (['job_requisitions', 'job_offers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->string('id')->primary();
                $table->string('contract_type_id')->nullable();
            });
        }
        DB::table('contract_types')->insert([
            ['contract_type_id' => 'prob', 'name' => 'Probationary', 'system_key' => 'probationary', 'is_active' => 1, 'is_probationary' => 1],
            ['contract_type_id' => 'reg', 'name' => 'Regular', 'system_key' => null, 'is_active' => 1, 'is_probationary' => 0],
        ]);
    }

    public function test_only_company_wide_editors_and_old_links(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs(Hr4Schema::user('dept', ['employee.edit' => 'department']))->get($this->base)->assertForbidden();
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all']))->get($this->base.'?edit=reg')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('shared/employee/contract-type')->has('types', 2)
                ->where('editing.name', 'Regular')->where('used', 0));
        $this->get('/shared/employee/contract-type.php?edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new');
    }

    public function test_add_change_delete_with_the_legacy_rules_and_audits(): void
    {
        $this->actingAs(Hr4Schema::user('hr', ['employee.edit' => 'all']));
        $this->post($this->base, ['action' => 'save', 'name' => ' Project-based ', 'is_active' => '1', 'is_probationary' => '0'])
            ->assertRedirect($this->base)->assertSessionHas('success', 'Employment type added.');
        $id = DB::table('contract_types')->where('name', 'Project-based')->value('contract_type_id');
        $this->post($this->base, ['action' => 'save', 'name' => 'Regular'])->assertSessionHas('danger', 'An employment type with that name already exists.');
        $this->post($this->base, ['action' => 'save', 'name' => ''])->assertSessionHas('danger', 'Employment type name is required.');
        $this->post($this->base, ['action' => 'save', 'contract_type_id' => 'prob', 'name' => 'Trial'])
            ->assertSessionHas('danger', 'This built-in type is required by an HR workflow and cannot be renamed.');
        $this->post($this->base, ['action' => 'save', 'contract_type_id' => 'prob', 'name' => 'Probationary', 'is_probationary' => '0'])
            ->assertSessionHas('success', 'Employment type updated.');
        $this->assertDatabaseHas('contract_types', ['contract_type_id' => 'prob', 'is_active' => 1, 'is_probationary' => 1]); // built-in settings fixed

        DB::table('employees')->insert(['employee_id' => 'e1', 'contract_type_id' => 'reg']);
        $this->post($this->base, ['action' => 'save', 'contract_type_id' => 'reg', 'name' => 'Regular', 'is_probationary' => '1', 'is_active' => '1'])
            ->assertSessionHas('danger', 'This type is already in use, so its probation workflow setting is locked.');
        $this->post($this->base, ['action' => 'delete', 'contract_type_id' => 'reg'])
            ->assertSessionHas('info', 'This type is already used, so it was deactivated instead of deleted.');
        $this->assertDatabaseHas('contract_types', ['contract_type_id' => 'reg', 'is_active' => 0]);
        $this->post($this->base, ['action' => 'delete', 'contract_type_id' => 'prob'])
            ->assertSessionHas('danger', 'This built-in type is required by an HR workflow and cannot be deleted.');
        $this->post($this->base, ['action' => 'delete', 'contract_type_id' => $id])->assertSessionHas('success', 'Employment type deleted.');
        $this->post($this->base, ['action' => 'delete', 'contract_type_id' => 'missing'])->assertSessionHas('danger', 'Employment type not found.');
        foreach (['create', 'update', 'deactivate', 'delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr1.contract_type.'.$action]);
        }
    }
}
