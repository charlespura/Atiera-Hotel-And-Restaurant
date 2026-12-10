<?php

namespace Tests\Feature\Hr3\Shift;

use App\Hr3\Shift\ShiftService;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class ShiftDefinitionsTest extends TestCase
{
    private string $base = '/hr3/shift/add-shift';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::connection()->getPdo()->sqliteCreateFunction('CURDATE', fn () => now()->toDateString());
        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('username');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->string('role_id')->primary();
            $table->string('name');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('permission_id')->primary();
            $table->string('name');
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('permission_id');
            $table->string('scope');
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->string('role_id');
            $table->string('user_id');
        });
        Schema::create('employees', function (Blueprint $table) {
            $table->string('employee_id')->primary();
            $table->string('user_id')->nullable();
            $table->string('department_id')->nullable();
        });
        Schema::create('shifts', function (Blueprint $table) {
            $table->string('shift_id')->primary();
            $table->string('shift_code')->unique();
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            $table->integer('break_minutes')->default(0);
            $table->boolean('is_overnight')->default(false);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('employee_schedules', function (Blueprint $table) {
            $table->string('schedule_id')->primary();
            $table->string('shift_id');
            $table->date('work_date');
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action');
            $table->text('details');
            $table->timestamp('created_at')->nullable();
        });
        DB::table('permissions')->insert(['permission_id' => 'schedule', 'name' => 'schedule.manage']);
    }

    private function user(string $scope): User
    {
        DB::table('users')->insert(['user_id' => $scope, 'username' => $scope]);
        DB::table('roles')->insert(['role_id' => $scope, 'name' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $scope, 'user_id' => $scope]);
        if ($scope !== 'none') {
            DB::table('role_permissions')->insert(['role_id' => $scope, 'permission_id' => 'schedule', 'scope' => $scope]);
        }

        return User::findOrFail($scope);
    }

    private function input(array $overrides = []): array
    {
        return array_merge(['action' => 'save', 'shift_code' => 'DAY', 'name' => 'Day shift', 'start_time' => '08:00',
            'end_time' => '17:00', 'break_minutes' => 60, 'is_overnight' => ''], $overrides);
    }

    public function test_scopes_protect_the_page_and_every_mutation(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        foreach (['none', 'own'] as $scope) {
            $this->actingAs($this->user($scope))->get($this->base)->assertForbidden();
        }
        $this->actingAs($this->user('department'))->get($this->base.'?edit=new')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('hr3/shift/add-shift')->where('canEdit', false)->where('editing', null));
        foreach (['save', 'toggle_active', 'delete'] as $action) {
            $this->post($this->base, $this->input(['action' => $action]))->assertForbidden();
        }
        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_hr_can_create_edit_switch_and_delete_shifts_with_named_audits(): void
    {
        $this->actingAs($this->user('all'))->get($this->base.'?edit=new')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canEdit', true)->where('editing', []));
        $this->post($this->base, $this->input())->assertSessionHas('success', 'Shift added.');
        $shift = app(ShiftService::class)->all()[0];
        $id = $shift['shift_id'];
        $this->assertSame(32, strlen($id));
        $this->post($this->base, $this->input(['shift_id' => $id, 'shift_code' => 'NIGHT', 'start_time' => '22:00', 'end_time' => '06:00', 'is_overnight' => '1']))
            ->assertSessionHas('success', 'Shift updated.');
        $this->assertDatabaseHas('shifts', ['shift_id' => $id, 'is_overnight' => 1, 'start_time' => '22:00']);
        foreach ([0, 1] as $active) {
            $this->post($this->base, ['action' => 'toggle_active', 'shift_id' => $id])->assertSessionHas('success');
            $this->assertDatabaseHas('shifts', ['shift_id' => $id, 'is_active' => $active]);
        }
        $this->post($this->base, ['action' => 'delete', 'shift_id' => $id])->assertSessionHas('success', 'Shift deleted.');
        $this->assertDatabaseCount('shifts', 0);
        foreach (['create', 'update', 'off', 'on', 'delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'schedule.shift.'.$action]);
        }
    }

    public function test_worked_shift_times_are_frozen_but_renaming_and_switching_off_remain_allowed(): void
    {
        $this->actingAs($this->user('all'))->post($this->base, $this->input());
        $id = DB::table('shifts')->value('shift_id');
        DB::table('employee_schedules')->insert(['schedule_id' => 'past', 'shift_id' => $id, 'work_date' => now()->subDay()->toDateString()]);
        foreach (['start_time' => '09:00', 'end_time' => '18:00', 'break_minutes' => 30, 'is_overnight' => '1'] as $field => $value) {
            $this->post($this->base, $this->input(['shift_id' => $id, $field => $value]))->assertSessionHas('warning')->assertRedirect($this->base.'?edit='.$id);
        }
        $this->assertDatabaseHas('shifts', ['shift_id' => $id, 'start_time' => '08:00', 'end_time' => '17:00', 'break_minutes' => 60, 'is_overnight' => 0]);
        $this->post($this->base, $this->input(['shift_id' => $id, 'name' => 'Renamed']))->assertSessionHas('success', 'Shift updated.');
        $this->post($this->base, ['action' => 'delete', 'shift_id' => $id])->assertSessionHas('warning');
        $this->post($this->base, ['action' => 'toggle_active', 'shift_id' => $id])->assertSessionHas('success', 'Shift switched off.');
        $this->assertDatabaseHas('shifts', ['shift_id' => $id, 'name' => 'Renamed', 'is_active' => 0]);
        $this->assertDatabaseCount('employee_schedules', 1);
    }

    public function test_future_assignments_allow_time_changes_but_prevent_deletion(): void
    {
        $this->actingAs($this->user('all'))->post($this->base, $this->input());
        $id = DB::table('shifts')->value('shift_id');
        DB::table('employee_schedules')->insert(['schedule_id' => 'future', 'shift_id' => $id, 'work_date' => now()->addDay()->toDateString()]);
        $this->post($this->base, $this->input(['shift_id' => $id, 'start_time' => '09:00']))->assertSessionHas('success', 'Shift updated.');
        $this->post($this->base, ['action' => 'delete', 'shift_id' => $id])->assertSessionHas('warning');
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('shifts.0.used', 1));
    }

    public function test_required_fields_duplicate_codes_missing_records_and_old_links(): void
    {
        $this->actingAs($this->user('all'));
        $this->get($this->base.'.php?edit=new&from=notification')->assertStatus(308)->assertRedirect($this->base.'?edit=new&from=notification');
        $this->post($this->base, $this->input(['name' => '']))->assertSessionHas('danger', 'Please fill in all required fields.');
        $this->post($this->base, $this->input());
        $this->post($this->base, $this->input())->assertSessionHas('danger', 'Another shift already uses the code DAY.');
        foreach (['delete', 'toggle_active'] as $action) {
            $this->post($this->base, ['action' => $action, 'shift_id' => 'missing'])->assertSessionHas('danger', 'Shift not found.');
        }
        $this->post($this->base, ['action' => 'invalid'])->assertSessionHasErrors('action');
        $this->assertDatabaseCount('shifts', 1);
    }
}
