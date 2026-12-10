<?php

namespace Tests\Feature\Hr3\Shift;

use App\Hr3\Shift\HolidayService;
use Illuminate\Support\Str;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class HolidaysTest extends TestCase
{
    private string $base = '/hr3/shift/holiday';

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
        Schema::create('holiday_types', function (Blueprint $table) {
            $table->string('holiday_type_id')->primary();
            $table->string('type_name');
            $table->text('description')->nullable();
            $table->string('color_code');
            $table->boolean('is_paid');
            $table->string('pay_rule');
        });
        Schema::create('holidays', function (Blueprint $table) {
            $table->string('holiday_id')->primary();
            $table->string('holiday_type_id');
            $table->string('holiday_name');
            $table->date('holiday_date');
            $table->text('description')->nullable();
            $table->boolean('is_recurring_yearly');
            $table->string('status');
            $table->string('created_by');
        });
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('UUID', fn () => (string) Str::uuid());
        $pdo->sqliteCreateFunction('YEAR', fn ($date) => (int) substr($date, 0, 4));
        $pdo->sqliteCreateFunction('MONTH', fn ($date) => (int) substr($date, 5, 2));
        $pdo->sqliteCreateFunction('DATEDIFF', fn ($a, $b) => (int) ((strtotime($a) - strtotime($b)) / 86400));
        DB::statement('CREATE TABLE DUAL (dummy INTEGER)');
        DB::table('DUAL')->insert(['dummy' => 1]);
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

    private function typeInput(array $overrides = []): array
    {
        return array_merge(['action' => 'save_type', 'type_name' => 'Regular', 'description' => 'Regular holiday',
            'color_code' => '#123abc', 'is_paid' => '1', 'pay_rule' => 'regular'], $overrides);
    }

    private function holidayInput(string $typeId, array $overrides = []): array
    {
        return array_merge(['action' => 'save_holiday', 'holiday_type_id' => $typeId, 'holiday_name' => 'Fixed holiday',
            'holiday_date' => '2024-12-25', 'description' => 'Fixed date', 'is_recurring_yearly' => '1', 'status' => 'Active'], $overrides);
    }

    private function createType(): string
    {
        $this->post($this->base, $this->typeInput())->assertSessionHas('success', 'Holiday type added.');

        return DB::table('holiday_types')->value('holiday_type_id');
    }

    public function test_permissions_protect_both_tabs_and_all_mutations(): void
    {
        $this->get($this->base)->assertRedirect('/index.php');
        foreach (['none', 'own'] as $scope) {
            $this->actingAs($this->user($scope))->get($this->base)->assertForbidden();
        }
        $this->actingAs($this->user('department'));
        foreach (['holidays', 'types'] as $tab) {
            $this->get($this->base.'?tab='.$tab.'&edit=new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
                ->component('hr3/shift/holiday')->where('canEdit', false)->where('editing', null)->where('tab', $tab));
        }
        foreach (['save_type', 'delete_type', 'save_holiday', 'delete_holiday', 'copy_recurring'] as $action) {
            $this->post($this->base, ['action' => $action])->assertForbidden();
        }
        $this->assertDatabaseCount('holidays', 0);
        $this->assertDatabaseCount('holiday_types', 0);
    }

    public function test_hr_can_manage_holidays_and_types_with_the_existing_pay_rules_and_audits(): void
    {
        $this->actingAs($this->user('all'));
        $id = $this->createType();
        $this->post($this->base, $this->typeInput(['type_id' => $id, 'type_name' => 'Special', 'pay_rule' => 'special', 'is_paid' => '']))
            ->assertSessionHas('success', 'Holiday type updated.');
        $this->post($this->base, $this->holidayInput($id))->assertRedirect($this->base.'?year=2024')->assertSessionHas('success', 'Holiday added.');
        $holidayId = DB::table('holidays')->value('holiday_id');
        $this->get($this->base.'?year=2024')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('holidays.0.pay_rule', 'special')->where('holidays.0.type_is_paid', 0)->where('types.0.used', 1)
            ->where('payRules', HolidayService::PAY_RULES));
        $this->post($this->base, $this->holidayInput($id, ['holiday_id' => $holidayId, 'status' => 'Inactive', 'is_recurring_yearly' => '', 'holiday_date' => '2025-01-02']))
            ->assertSessionHas('success', 'Holiday updated.');
        $this->assertDatabaseHas('holidays', ['holiday_id' => $holidayId, 'status' => 'Inactive', 'is_recurring_yearly' => 0, 'created_by' => 'all']);
        $this->post($this->base, ['action' => 'delete_type', 'type_id' => $id])->assertSessionHas('danger', 'This holiday type is used by holidays, so it is kept. Change or delete those holidays first.');
        $this->assertDatabaseCount('holiday_types', 1);
        $this->post($this->base, ['action' => 'delete_holiday', 'holiday_id' => $holidayId])->assertSessionHas('success', 'Holiday deleted.');
        $this->post($this->base, ['action' => 'delete_type', 'type_id' => $id])->assertSessionHas('success', 'Holiday type deleted.');
        $this->assertDatabaseCount('holidays', 0);
        $this->assertDatabaseCount('holiday_types', 0);
        foreach (['holiday_type.create', 'holiday_type.update', 'holiday.create', 'holiday.update', 'holiday.delete', 'holiday_type.delete'] as $action) {
            $this->assertDatabaseHas('user_audit_logs', ['action' => 'schedule.'.$action]);
        }
    }

    public function test_recurring_copy_skips_leap_days_inactive_nonrecurring_and_duplicate_names(): void
    {
        $this->actingAs($this->user('all'));
        $id = $this->createType();
        foreach ([
            ['holiday_name' => 'Copy me'],
            ['holiday_name' => 'Leap', 'holiday_date' => '2024-02-29'],
            ['holiday_name' => 'Inactive', 'status' => 'Inactive'],
            ['holiday_name' => 'One time', 'is_recurring_yearly' => ''],
            ['holiday_name' => 'Exists'],
            ['holiday_name' => 'Exists', 'holiday_date' => '2025-07-01'],
        ] as $row) {
            $this->post($this->base, $this->holidayInput($id, $row))->assertSessionHas('success');
        }
        $this->post($this->base, ['action' => 'copy_recurring', 'year' => 2024])->assertRedirect($this->base.'?year=2025')
            ->assertSessionHas('success', fn ($message) => str_starts_with($message, '1 holiday(s) copied to 2025.'));
        $this->assertDatabaseHas('holidays', ['holiday_name' => 'Copy me', 'holiday_date' => '2025-12-25', 'status' => 'Active', 'created_by' => 'all']);
        $this->assertSame(2, DB::table('holidays')->whereYear('holiday_date', 2025)->count());
        $this->post($this->base, ['action' => 'copy_recurring', 'year' => 2024])->assertSessionHas('success', fn ($message) => str_starts_with($message, '0 holiday(s) copied'));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'schedule.holiday.copy']);
    }

    public function test_filters_statistics_next_holiday_editing_and_legacy_links(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->startOfDay());
        $this->actingAs($this->user('all'));
        $id = $this->createType();
        foreach ([['holiday_date' => '2026-01-01'], ['holiday_date' => '2026-12-25'], ['holiday_date' => '2026-12-31', 'status' => 'Inactive'], ['holiday_date' => '2027-01-01']] as $row) {
            $this->post($this->base, $this->holidayInput($id, $row));
        }
        $this->get($this->base.'?year=2026&month=12')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->has('holidays', 2)->where('stats.total', 3)->where('stats.this_month', 2)->where('stats.upcoming', 1)
            ->where('next.holiday_date', '2026-12-25')->where('next.days', 15));
        $this->get($this->base.'?year=1999&tab=invalid&month=13')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('year', 2026)->where('tab', 'holidays')->has('holidays', 3));
        $this->get($this->base.'?tab=types&edit='.$id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('editing.holiday_type_id', $id));
        $this->get($this->base.'?edit=new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('editing', []));
        $this->get($this->base.'.php?tab=types&edit=new')->assertStatus(308)->assertRedirect($this->base.'?edit=new&tab=types');
        $this->head($this->base.'.php?year=2024')->assertStatus(308)->assertRedirect($this->base.'?year=2024');
        $this->travelBack();
    }

    public function test_validation_defaults_missing_types_and_safe_empty_states(): void
    {
        $this->actingAs($this->user('all'))->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('next', null)->has('holidays', 0));
        $this->post($this->base, $this->typeInput(['type_name' => '']))->assertSessionHas('danger', 'Type name is required.');
        $this->post($this->base, $this->typeInput(['color_code' => 'invalid', 'pay_rule' => 'invalid']))->assertSessionHas('success');
        $id = DB::table('holiday_types')->value('holiday_type_id');
        $this->assertDatabaseHas('holiday_types', ['color_code' => '#3b82f6', 'pay_rule' => 'none']);
        $this->post($this->base, $this->holidayInput('missing'))->assertSessionHas('danger', 'Enter the holiday name, date and type.');
        $this->post($this->base, $this->holidayInput($id, ['holiday_date' => '2025-02-29']))->assertSessionHasErrors('holiday_date');
        $this->post($this->base, $this->holidayInput($id, ['holiday_name' => '']))->assertSessionHas('danger');
        $this->post($this->base, ['action' => 'delete_type', 'type_id' => 'missing'])->assertSessionHas('danger', 'Holiday type not found.');
        $this->post($this->base, ['action' => 'copy_recurring', 'year' => 0])->assertSessionHasErrors('year');
        $this->post($this->base, ['action' => 'invalid'])->assertSessionHasErrors('action');
        $this->assertDatabaseCount('holidays', 0);
    }
}
