<?php

namespace Tests\Feature\Hr3\TimeCheck;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

final class OfficeLocationTest extends TestCase
{
    private const BASE = '/hr3/time-check/set-office-location';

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
        Schema::create('office_locations', function (Blueprint $table) {
            $table->increments('id');
            $table->string('office_name');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 11, 8);
            $table->integer('allowed_radius')->default(100);
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('kiosk_devices', function (Blueprint $table) {
            $table->string('device_id')->primary();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->unsignedInteger('office_location_id')->nullable();
            $table->string('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestamp('revoked_at')->nullable();
        });
        Schema::create('erp_settings', function (Blueprint $table) {
            $table->string('setting_key')->primary();
            $table->text('value');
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
        DB::table('permissions')->insert(['permission_id' => 'user-manage', 'name' => 'user.manage']);
    }

    public function test_only_company_wide_admin_can_open_the_office_settings(): void
    {
        $this->get(self::BASE)->assertRedirect('/index.php');
        $this->actingAs($this->user('own'))->get(self::BASE)->assertForbidden();
        $this->actingAs($this->user('all'))->get(self::BASE.'.php')
            ->assertStatus(308)->assertRedirect(self::BASE);
    }

    public function test_office_location_can_be_saved_with_step_up_and_audit(): void
    {
        $this->actingAs($this->user('all'))->withSession(['step_up_until' => time() + 300])
            ->post(self::BASE, [
                'action' => 'save',
                'office_name' => 'Main Office',
                'latitude' => '14.6000',
                'longitude' => '120.9800',
                'allowed_radius' => '125',
            ])->assertRedirect(self::BASE)->assertSessionHas('success', 'Office location Main Office added.');

        $this->assertDatabaseHas('office_locations', [
            'office_name' => 'Main Office',
            'latitude' => 14.6,
            'longitude' => 120.98,
            'allowed_radius' => 125,
        ]);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'attendance.office_location.create']);
    }

    public function test_office_settings_require_step_up_before_any_change(): void
    {
        $this->from(self::BASE)->actingAs($this->user('all'))->post(self::BASE, [
            'action' => 'save',
            'office_name' => 'Main Office',
            'latitude' => '14.6000',
            'longitude' => '120.9800',
            'allowed_radius' => '125',
        ])->assertRedirect(route('shared.user.step-up.create', [
            'purpose' => 'change office locations kiosks or network settings',
            'intended' => self::BASE,
        ]));

        $this->assertDatabaseCount('office_locations', 0);
    }

    public function test_registered_kiosk_secret_is_raw_in_legacy_cookie_but_never_exposed_in_page_props(): void
    {
        $user = $this->user('all');
        $response = $this->actingAs($user)->withSession(['step_up_until' => time() + 300])->post(self::BASE, [
            'action' => 'register_kiosk',
            'kiosk_name' => 'Lobby kiosk',
            'kiosk_office_id' => '',
        ]);
        $response->assertRedirect(self::BASE);
        $cookie = collect($response->headers->getCookies())->first(
            static fn (Cookie $cookie): bool => $cookie->getName() === 'atiera_kiosk',
        );

        self::assertInstanceOf(Cookie::class, $cookie);
        $token = $cookie->getValue();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $this->assertDatabaseHas('kiosk_devices', [
            'name' => 'Lobby kiosk',
            'token_hash' => hash('sha256', $token),
        ]);

        $this->withUnencryptedCookie('atiera_kiosk', $token)->actingAs($user)->get(self::BASE)
            ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('hr3/time-check/office-locations')
            ->where('thisKiosk.name', 'Lobby kiosk')
            ->has('kiosks', 1)
            ->missing('kiosks.0.token_hash'));
    }

    public function test_network_setting_is_sanitized_and_invalid_coordinates_do_not_save(): void
    {
        $this->actingAs($this->user('all'))->withSession(['step_up_until' => time() + 300])
            ->post(self::BASE, ['action' => 'save_office_ips', 'office_ips' => '203.0.113.10, bad;192.168.1.0/24'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('erp_settings', [
            'setting_key' => 'attendance_office_ips',
            'value' => '203.0.113.10, bad192.168.1.0/24',
        ]);

        $this->post(self::BASE, [
            'action' => 'save',
            'office_name' => 'Invalid',
            'latitude' => '0',
            'longitude' => '20',
            'allowed_radius' => '100',
        ])->assertSessionHas('danger', 'Enter an office name and valid GPS coordinates.');
        $this->assertDatabaseMissing('office_locations', ['office_name' => 'Invalid']);
    }

    private function user(string $scope): User
    {
        $id = 'user-'.$scope;
        DB::table('users')->insert(['user_id' => $id, 'username' => $id]);
        DB::table('employees')->insert([
            'employee_id' => 'employee-'.$scope,
            'user_id' => $id,
            'department_id' => 'department',
            'first_name' => 'Test',
            'last_name' => ucfirst($scope),
        ]);
        DB::table('roles')->insert(['role_id' => $id, 'name' => $id]);
        DB::table('user_roles')->insert(['role_id' => $id, 'user_id' => $id]);
        DB::table('role_permissions')->insert([
            'role_id' => $id,
            'permission_id' => 'user-manage',
            'scope' => $scope,
        ]);

        return User::findOrFail($id);
    }
}
