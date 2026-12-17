<?php

namespace Tests\Feature\Shared\Settings;

use App\Shared\Settings\ConfigurableTypeService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ConfigurableTypesTest extends TestCase
{
    private string $base = '/shared/settings/configurable-types';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('hr_configurable_types', function (Blueprint $t) {
            $t->string('type_id')->primary();
            $t->string('group_key');
            $t->string('name');
            $t->string('description')->nullable();
            $t->string('behavior_key')->nullable();
            $t->string('system_key')->nullable();
            $t->boolean('is_active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->unique(['group_key', 'name']);
        });
        Schema::create('fleet_vehicles', function (Blueprint $t) {
            $t->string('vehicle_id')->primary();
            $t->string('type')->nullable();
            $t->string('fuel_type')->nullable();
        });
        Schema::create('request_types', function (Blueprint $t) {
            $t->string('type_id')->primary();
            $t->string('type_name')->unique();
            $t->text('description')->nullable();
            $t->string('behavior_key')->nullable();
            $t->boolean('is_active')->default(true);
            $t->dateTime('updated_at')->nullable();
        });
        Schema::create('employee_shift_requests', function (Blueprint $t) {
            $t->string('request_id')->primary();
            $t->string('request_type_id');
        });
        DB::table('hr_configurable_types')->insert([
            ['type_id' => 't-van', 'group_key' => 'vehicle_type', 'name' => 'Van', 'description' => null, 'behavior_key' => null, 'system_key' => null, 'is_active' => 1, 'sort_order' => 10],
            ['type_id' => 't-bus', 'group_key' => 'vehicle_type', 'name' => 'Bus', 'description' => null, 'behavior_key' => null, 'system_key' => null, 'is_active' => 1, 'sort_order' => 20],
            ['type_id' => 'sr-swap', 'group_key' => 'shift_request_type', 'name' => 'Swap', 'description' => 'Swap', 'behavior_key' => 'swap', 'system_key' => 'swap', 'is_active' => 1, 'sort_order' => 10],
        ]);
        DB::table('request_types')->insert(['type_id' => 'sr-swap', 'type_name' => 'Swap', 'behavior_key' => 'swap', 'is_active' => 1]);
        DB::table('fleet_vehicles')->insert(['vehicle_id' => 'v1', 'type' => 'Van']);
    }

    public function test_all_module_paths_resolve_to_their_group_and_old_links_redirect(): void
    {
        $groups = ConfigurableTypeService::GROUPS;
        $this->actingAs(Hr4Schema::user('u-manager', array_fill_keys(array_column($groups, 'permission'), 'all')));
        $this->assertSame('/adm/administrative/legal-types', $groups['legal_type']['path']);
        foreach ($groups as $key => $spec) {
            $this->get($this->base.'?group='.$key)->assertRedirect($spec['path']);
            $this->get($spec['path'])->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('shared/settings/configurable-types')
                ->where('group', $key)
                ->where('paths.'.$key, $spec['path']));
        }
    }

    public function test_module_path_restricts_writes_and_keeps_legacy_posts_working(): void
    {
        $this->actingAs(Hr4Schema::user('u-fleet', ['vehicle.manage' => 'all']));
        $this->get('/adm/administrative/legal-types')->assertForbidden();
        $this->post('/adm/administrative/legal-types', ['action' => 'save', 'name' => 'Test'])->assertForbidden();
        $this->get('/log2/fleet/fuel-types?group=vehicle_type')->assertRedirect('/log2/fleet/fuel-types');
        $this->post('/log2/fleet/fuel-types', ['group' => 'vehicle_type', 'action' => 'remove', 'type_id' => 't-bus'])->assertStatus(422);
        $this->assertDatabaseHas('hr_configurable_types', ['type_id' => 't-bus']);
        $this->post($this->base.'?group=vehicle_fuel', ['action' => 'save', 'name' => 'Electric'])
            ->assertRedirect('/log2/fleet/fuel-types')->assertSessionHas('success');
        $this->assertDatabaseHas('hr_configurable_types', ['group_key' => 'vehicle_fuel', 'name' => 'Electric']);
    }

    public function test_vehicle_types_add_rename_and_remove(): void
    {
        $this->actingAs(Hr4Schema::user('u-fleet', ['vehicle.manage' => 'all']));
        $this->get($this->base)->assertRedirect('/log2/fleet/vehicle-types');
        $this->get('/log2/fleet/vehicle-types')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/configurable-types')
            ->where('group', 'vehicle_type')->where('groups', ['vehicle_type' => 'Vehicle types', 'vehicle_fuel' => 'Vehicle fuel types', 'fleet_trip_type' => 'Fleet trip types'])
            ->where('types.0.name', 'Van')->where('types.0.used', 1)->where('types.1.used', 0)->where('related', []));
        $this->get($this->base.'?group=shift_request_type')->assertForbidden();

        $post = fn (array $data) => $this->post('/log2/fleet/vehicle-types', $data + ['group' => 'vehicle_type']);
        $post(['action' => 'save', 'type_id' => '', 'name' => 'Bus', 'is_active' => '1'])->assertSessionHasErrors(['type' => 'A type with that name already exists in this dropdown.']);
        $post(['action' => 'save', 'type_id' => '', 'name' => '  '])->assertSessionHasErrors(['type' => 'Type name is required.']);
        $post(['action' => 'save', 'type_id' => '', 'name' => 'Truck', 'is_active' => '1'])->assertRedirect('/log2/fleet/vehicle-types')->assertSessionHas('success', 'Dropdown type added.');
        $this->assertDatabaseHas('hr_configurable_types', ['group_key' => 'vehicle_type', 'name' => 'Truck', 'is_active' => 1, 'sort_order' => 30]);

        $post(['action' => 'save', 'type_id' => 't-van', 'name' => 'Minivan', 'sort_order' => '5', 'is_active' => '1'])->assertSessionHas('success', 'Dropdown type updated.');
        $this->assertDatabaseHas('fleet_vehicles', ['vehicle_id' => 'v1', 'type' => 'Minivan']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'configurable_type.update']);

        $post(['action' => 'remove', 'type_id' => 't-van'])->assertSessionHas('info', 'This type is in use, so it was deactivated and kept in history.');
        $this->assertDatabaseHas('hr_configurable_types', ['type_id' => 't-van', 'is_active' => 0]);
        $post(['action' => 'remove', 'type_id' => 't-bus'])->assertSessionHas('success', 'Unused type deleted.');
        $this->assertDatabaseMissing('hr_configurable_types', ['type_id' => 't-bus']);
        $post(['action' => 'remove', 'type_id' => 'gone'])->assertSessionHas('danger', 'Type not found.');
        $this->get($this->base.'.php?group=vehicle_fuel')->assertStatus(308)->assertRedirect($this->base.'?group=vehicle_fuel');
    }

    public function test_shift_request_types_keep_their_mirror_table_and_built_in_rules(): void
    {
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-sup', 'department_id' => 'd1', 'first_name' => 'S', 'last_name' => 'U']);
        $this->actingAs(Hr4Schema::user('u-sup', ['schedule.manage' => 'department']));
        $this->get($this->base)->assertRedirect('/hr3/shift/request-types');
        $this->get('/hr3/shift/request-types')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('group', 'shift_request_type')
            ->where('shell.configuration.paths.shift_status', '/hr3/shift/status-type')
            ->missing('shell.configuration.paths.loan_types')
            ->where('spec.inactiveBehaviors', ['half_day'])->where('types.0.system', true)
            ->where('shell.configuration.paths.shifts', '/hr3/shift/add-shift')
            ->where('shell.configuration.paths.holiday_types', '/hr3/shift/holiday?tab=types')
            ->where('related', []));
        $post = fn (array $data) => $this->post('/hr3/shift/request-types', $data + ['group' => 'shift_request_type']);
        $post(['action' => 'save', 'type_id' => 'sr-swap', 'name' => 'Trade'])->assertSessionHasErrors(['type' => 'This built-in type is required by a system workflow and cannot be renamed or deactivated.']);
        $post(['action' => 'remove', 'type_id' => 'sr-swap'])->assertSessionHas('danger', 'This built-in type is required by a system workflow and cannot be removed.');

        $post(['action' => 'save', 'type_id' => '', 'name' => 'Half day', 'description' => 'Leave', 'behavior_key' => 'half_day', 'is_active' => '1'])->assertSessionHas('success');
        $id = (string) DB::table('hr_configurable_types')->where('name', 'Half day')->value('type_id');
        $this->assertDatabaseHas('hr_configurable_types', ['type_id' => $id, 'is_active' => 0, 'behavior_key' => 'half_day']);
        $this->assertDatabaseHas('request_types', ['type_id' => $id, 'type_name' => 'Half day', 'is_active' => 0, 'description' => 'Leave', 'behavior_key' => 'half_day']);

        $post(['action' => 'save', 'type_id' => '', 'name' => 'Extra', 'behavior_key' => 'extra_shift', 'is_active' => '1'])->assertSessionHas('success');
        $extra = (string) DB::table('hr_configurable_types')->where('name', 'Extra')->value('type_id');
        DB::table('employee_shift_requests')->insert(['request_id' => 'q1', 'request_type_id' => $extra]);
        $post(['action' => 'save', 'type_id' => $extra, 'name' => 'Extra shift', 'behavior_key' => 'day_off', 'is_active' => '1'])
            ->assertSessionHasErrors(['type' => 'This type is already used, so its workflow classification is locked.']);
        $post(['action' => 'save', 'type_id' => $extra, 'name' => 'Extra shift', 'behavior_key' => 'extra_shift', 'is_active' => '1'])->assertSessionHas('success');
        $this->assertDatabaseHas('request_types', ['type_id' => $extra, 'type_name' => 'Extra shift']);
        $post(['action' => 'remove', 'type_id' => $extra])->assertSessionHas('info');
        $this->assertDatabaseHas('request_types', ['type_id' => $extra, 'is_active' => 0]);
        $post(['action' => 'remove', 'type_id' => $id])->assertSessionHas('success', 'Unused type deleted.');
        $this->assertDatabaseMissing('request_types', ['type_id' => $id]);
    }

    public function test_dedicated_type_editors_share_navigation_and_keep_their_own_permissions(): void
    {
        $editors = ConfigurableTypeService::EDITORS;
        $user = Hr4Schema::user('u-editors', array_fill_keys(array_column($editors, 'permission'), 'all'));
        $this->actingAs($user);
        foreach ($editors as $key => $editor) {
            $request = \Illuminate\Http\Request::create($editor['path']);
            $shell = new \App\Shared\Navigation\Shell($user, $request, app(\App\Support\Access::class), app('router'));
            $data = $shell->toArray();
            $this->assertSame($key, $data['configuration']['group']);
            $this->assertTrue($data['configuration']['dedicated']);
            $this->assertSame('Configurable Types', $data['title']);
            $this->assertCount(count($editors), array_intersect_key($data['configuration']['paths'], $editors));
        }
    }

    public function test_each_type_has_one_known_icon_in_the_type_menu_and_on_its_module_tab(): void
    {
        $types = ConfigurableTypeService::GROUPS + ConfigurableTypeService::EDITORS;
        preg_match_all("/^\\s+'?([a-z0-9-]+)'?: [A-Z]/m", (string) file_get_contents(resource_path('js/components/shell/tab-icon.tsx')), $known);
        $user = Hr4Schema::user('u-icons', array_fill_keys(array_column($types, 'permission'), 'all'));
        $this->actingAs($user);

        $shell = new \App\Shared\Navigation\Shell($user, \Illuminate\Http\Request::create('/log2/fleet/trip-types'), app(\App\Support\Access::class), app('router'));
        $icons = $shell->toArray()['configuration']['icons'];
        $nav = new \App\Shared\Navigation\NavAccess($user, app(\App\Support\Access::class), app('router'));
        $tabIcons = [];
        foreach ((new \App\Shared\Navigation\ModuleTabs($nav, \Illuminate\Http\Request::create('/shared/dashboard')))->catalog() as [, $tabs]) {
            foreach ($tabs as $tab) {
                $tabIcons[(string) $tab[0]][] = $tab[2];
            }
        }

        foreach ($types as $key => $spec) {
            $this->assertContains($spec['icon'], $known[1], "$key needs an icon from tab-icon.tsx");
            $this->assertSame($spec['icon'], $icons[$key], $key);
            foreach ($tabIcons[$spec['path']] ?? [] as $tabIcon) {
                $this->assertSame($spec['icon'], $tabIcon, "$key shows another icon on its module tab");
            }
        }
        $this->assertSame('badge-check', $icons['shift_status']);
        $this->assertSame(['route'], $tabIcons['/log2/fleet/trip-types']);
    }

    public function test_loan_manager_can_open_the_workspace_without_a_generic_type_permission(): void
    {
        $this->actingAs(Hr4Schema::user('u-loans', ['loan.manage' => 'all']));
        $this->get($this->base)->assertRedirect('/hr4/loans/types');
        $this->get('/hr3/shift/status-type')->assertForbidden();
    }

    public function test_people_without_a_group_cannot_open_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get($this->base)->assertForbidden();
    }
}
