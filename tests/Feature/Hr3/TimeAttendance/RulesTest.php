<?php

namespace Tests\Feature\Hr3\TimeAttendance;

use App\Hr3\TimeAttendance\RulesService;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class RulesTest extends TestCase
{
    private string $base = '/hr3/time-attendance/rules';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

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
            $table->string('first_name');
            $table->string('last_name');
        });
        Schema::create('payroll_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->string('value');
            $table->string('label')->nullable();
        });
        Schema::create('erp_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->string('value');
            $table->string('description')->nullable();
        });
        Schema::create('user_audit_logs', function (Blueprint $table) {
            $table->string('audit_id')->primary();
            $table->string('actor_user_id')->nullable();
            $table->string('target_user_id')->nullable();
            $table->string('action')->nullable();
            $table->string('action_group')->nullable();
            $table->string('module')->nullable();
            $table->string('description')->nullable();
            $table->string('status')->nullable();
            $table->string('actor_type')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_role')->nullable();
            $table->string('method')->nullable();
            $table->string('page')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->text('details')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        DB::table('permissions')->insert(['permission_id' => 'attendance', 'name' => 'attendance.correction.approve']);
    }

    private function user(string $scope): User
    {
        DB::table('users')->insert(['user_id' => $scope, 'username' => $scope]);
        DB::table('employees')->insert([
            'employee_id' => 'employee-'.$scope,
            'user_id' => $scope,
            'department_id' => 'department',
            'first_name' => 'Test',
            'last_name' => ucfirst($scope),
        ]);
        DB::table('roles')->insert(['role_id' => $scope, 'name' => $scope]);
        DB::table('user_roles')->insert(['role_id' => $scope, 'user_id' => $scope]);
        DB::table('role_permissions')->insert([
            'role_id' => $scope,
            'permission_id' => 'attendance',
            'scope' => $scope,
        ]);

        return User::findOrFail($scope);
    }

    private function input(array $overrides = []): array
    {
        $values = array_map('strval', RulesService::DEFAULTS);

        return array_merge([
            'action' => 'save',
            'roster_publish_from' => '2027-01-01',
        ], $values, $overrides);
    }

    public function test_only_company_wide_hr_can_open_or_save_rules(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        $this->actingAs($this->user('department'))->get($this->base)->assertForbidden();
        $this->post($this->base, $this->input())->assertForbidden();
        $this->assertDatabaseCount('payroll_settings', 0);

        $this->get($this->base.'.php')->assertStatus(308)->assertRedirect($this->base);
    }

    public function test_hr_sees_existing_defaults_and_can_save_shared_settings(): void
    {
        DB::table('payroll_settings')->insert([
            'setting_key' => 'attendance_grace_minutes',
            'value' => '8',
            'label' => 'Existing label',
        ]);
        $this->actingAs($this->user('all'));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/time-attendance/rules')
            ->where('values.attendance_grace_minutes', 8)
            ->where('values.attendance_early_minutes', RulesService::DEFAULTS['attendance_early_minutes'])
            ->where('publishFrom', '9999-12-31')
            ->has('groups.Clock-in'));

        $this->post($this->base, $this->input([
            'attendance_grace_minutes' => '9',
            'min_rest_hours' => '7.5',
            'default_rest_day' => '0',
        ]))->assertRedirect($this->base)->assertSessionHas('success');

        $this->assertDatabaseHas('payroll_settings', ['setting_key' => 'attendance_grace_minutes', 'value' => '9', 'label' => 'HR3: Grace before a clock-in is late']);
        $this->assertDatabaseHas('payroll_settings', ['setting_key' => 'min_rest_hours', 'value' => '7.5']);
        $this->assertDatabaseHas('payroll_settings', ['setting_key' => 'default_rest_day', 'value' => '0']);
        $this->assertDatabaseHas('erp_settings', ['setting_key' => 'roster_publish_from', 'value' => '2026-12-28']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'hr3.rules.update']);

        $legacyInput = $this->input(['attendance_grace_minutes' => '10']);
        unset($legacyInput['action']);
        $this->post($this->base.'.php', $legacyInput)
            ->assertRedirect($this->base)->assertSessionHas('success');
        $this->assertDatabaseHas('payroll_settings', ['setting_key' => 'attendance_grace_minutes', 'value' => '10']);
    }

    public function test_invalid_rules_are_rejected_without_writing_any_settings(): void
    {
        $this->actingAs($this->user('all'));
        $this->post($this->base, $this->input(['attendance_early_minutes' => '121']))
            ->assertSessionHasErrors('attendance_early_minutes');
        $this->post($this->base, $this->input(['min_rest_hours' => '7.3']))
            ->assertSessionHasErrors('min_rest_hours');
        $this->assertDatabaseCount('payroll_settings', 0);
        $this->assertDatabaseCount('erp_settings', 0);
    }
}
