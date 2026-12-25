<?php

namespace Tests\Feature\Shared\Executive;

use App\Shared\Executive\LiveOffice;
use App\Shared\Executive\Presence;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class LiveOfficeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::table('user_audit_logs', function (Blueprint $t) {
            foreach (['actor_name', 'actor_role', 'action_group', 'module', 'status'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::table('departments', fn (Blueprint $t) => $t->string('code')->nullable());
        Schema::table('employees', function (Blueprint $t) {
            $t->string('preferred_name')->nullable();
            $t->string('gender')->nullable();
        });
        Schema::create('positions', function (Blueprint $t) {
            $t->string('position_id')->primary();
            $t->string('title');
            $t->boolean('is_managerial')->default(false);
        });
        Schema::create('attendance', function (Blueprint $t) {
            $t->string('user_id');
            $t->dateTime('clock_in');
            $t->dateTime('clock_out')->nullable();
            $t->dateTime('break_in')->nullable();
            $t->dateTime('break_out')->nullable();
        });
        Schema::create('leave_requests', function (Blueprint $t) {
            $t->string('employee_id');
            $t->string('status');
            $t->date('start_date');
            $t->date('end_date');
        });
        Schema::create('user_presence', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->string('page');
            $t->string('module');
            $t->dateTime('opened_at');
            $t->dateTime('seen_at');
        });
        DB::table('departments')->insert([['department_id' => 'd-fnb', 'name' => 'Food & Beverage', 'code' => 'FNB'], ['department_id' => 'd-fin', 'name' => 'Finance', 'code' => 'FIN']]);
        DB::table('positions')->insert(['position_id' => 'p-cook', 'title' => 'Line Cook']);
        DB::table('employees')->insert([
            ['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'department_id' => 'd-fnb', 'position_id' => 'p-cook', 'first_name' => 'Ana', 'preferred_name' => 'Annie', 'last_name' => 'Cruz', 'gender' => 'Female', 'status' => '1'],
            ['employee_id' => 'e-ben', 'user_id' => 'u-ben', 'department_id' => 'd-fin', 'position_id' => null, 'first_name' => 'Ben', 'preferred_name' => null, 'last_name' => 'Uy', 'gender' => 'Male', 'status' => '1'],
        ]);
        DB::table('attendance')->insert(['user_id' => 'u-ana', 'clock_in' => '2026-12-12 08:00:00']);
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_scene_rules(): void
    {
        $this->assertSame('Save schedule', LiveOffice::actionText('shift.save_schedule.save'));
        $this->assertSame('Approve request', LiveOffice::actionText('leave.request.approve'));
        $this->assertSame('log2', LiveOffice::departmentZone('Logistics 2 Fleet'));
        $this->assertSame('core2', LiveOffice::departmentZone('Food & Beverage', 'FNB'));
        $this->assertSame('adm', LiveOffice::departmentZone(null));
        $this->assertNull(LiveOffice::scene(['action' => 'user.keepalive'], 'adm'));
        $this->assertNull(LiveOffice::scene(['action' => 'leave.request.create', 'status' => 'failed'], 'adm'));
        $this->assertSame(['kind' => 'arrive', 'zone' => 'hr3', 'spot' => 'kiosk', 'anim' => 'scan', 'text' => 'Clocked in', 'handoff' => null, 'item' => null],
            LiveOffice::scene(['action' => 'time-check.clock_in', 'module' => 'time-check'], 'core2'));
        $this->assertSame(['kind' => 'work', 'zone' => 'core2', 'spot' => 'tables', 'anim' => 'serve', 'text' => 'Create order · CORE2 Restaurant', 'handoff' => null, 'item' => 'tray'],
            LiveOffice::scene(['action' => 'restaurant.order.create', 'module' => 'restaurant'], 'core2'));
        $this->assertSame('hr3', LiveOffice::scene(['action' => 'leave.request.create', 'module' => 'leave'], 'core2')['handoff']);
        $this->assertSame('stamp', LiveOffice::scene(['action' => 'payroll.period.approve', 'module' => 'payroll'], 'hr4')['anim']);
        $this->assertSame('fin', LiveOffice::scene(['action' => 'payroll.period.approve', 'module' => 'payroll'], 'hr4')['handoff']);
        $this->assertNull(LiveOffice::pageZone('shared/user/profile.php', 'user'));
        $this->assertNull(LiveOffice::pageZone('hr3/timesheet/dashboard.php', 'timesheet'));
        $this->assertSame('fin', LiveOffice::pageZone('hr4/payroll/remittances.php', 'payroll'));
        $this->assertSame('hr1', LiveOffice::pageZone('hr1/recognition/wall.php', 'recognition'));
        $this->assertSame('Recognition wall', LiveOffice::pageTitle('hr1/recognition/wall.php', 'recognition'));
        $this->assertSame('Restaurant tables and bookings', LiveOffice::pageTitle('core2/restaurant/tables.php', 'restaurant'));
        $this->assertSame('Night audit · CORE1 Hotel', LiveOffice::pageTitle('core1/hotel/night-audit.php', 'hotel'));
        $this->assertSame('recognition', Presence::module('hr1/recognition/wall.php'));
        $this->assertSame('settings', Presence::module('shared/settings/view-notification.php'));
        $this->assertSame('hr1/recognition/wall.php', Presence::page(Request::create('/hr1/recognition/wall?x=1')));
    }

    public function test_presence_is_saved_on_page_loads_and_the_feed_shows_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-gm', ['executive.dashboard.view' => 'all']));
        DB::table('employees')->insert(['employee_id' => 'e-gm', 'user_id' => 'u-gm', 'department_id' => 'd-fin', 'first_name' => 'Gina', 'last_name' => 'Ma', 'status' => '1']);
        // Ana has the Finance reports open for a minute: she is shown walking to FIN.
        app(Presence::class)->save('u-ana', 'fin/financials/reports.php', 'financials', now()->subMinute()->toImmutable());
        DB::table('user_audit_logs')->insert([
            ['audit_id' => 'a1', 'actor_user_id' => 'u-ana', 'action' => 'restaurant.order.create', 'module' => 'restaurant', 'details' => '{}', 'created_at' => '2026-12-12 09:00:00'],
            ['audit_id' => 'a2', 'actor_user_id' => null, 'action' => 'booking.reservation.create', 'module' => 'booking', 'details' => '{}', 'created_at' => '2026-12-12 09:30:00'],
        ]);

        $first = $this->getJson('/shared/executive/live-office/feed')->assertOk()->assertJsonPath('ok', true)->assertJsonPath('cursor', '2026-12-12 09:30:00|a2')
            ->assertJsonPath('recent.0.text', 'Create order · CORE2 Restaurant')->assertJsonPath('recent.0.name', 'Annie Cruz')
            ->assertJsonPath('recent.1.online', true)->assertJsonPath('recent.1.name', 'Website')
            ->assertJsonPath('viewing.e-ana.zone', 'fin')->assertJsonPath('counts.e-ana', 1)->json();
        // Rooms, tables, vehicles and stock come with the first load; what cannot be read is empty (FloorBoardTest)
        $this->assertSame(['rooms' => [], 'tables' => [], 'vehicles' => [], 'stock' => null], $first['floor']);
        $ana = collect($first['staff'])->firstWhere('id', 'e-ana');
        $this->assertEquals(['zone' => 'core2', 'status' => 'in', 'female' => true, 'role' => 'Line Cook'], array_intersect_key($ana, array_flip(['zone', 'status', 'female', 'role'])));
        $this->assertEquals(['zone' => 'fin', 'status' => 'none'], array_intersect_key(collect($first['staff'])->firstWhere('id', 'e-ben'), array_flip(['zone', 'status'])));

        DB::table('user_audit_logs')->insert(['audit_id' => 'a3', 'actor_user_id' => 'u-ana', 'action' => 'leave.request.create', 'module' => 'leave', 'details' => '{}', 'created_at' => '2026-12-12 09:45:00']);
        $this->getJson('/shared/executive/live-office-feed.php?cursor='.rawurlencode('2026-12-12 09:30:00|a2'))->assertOk()
            ->assertJsonPath('cursor', '2026-12-12 09:45:00|a3')->assertJsonCount(1, 'events')->assertJsonPath('events.0.handoff', 'hr3')->assertJsonPath('status.e-ana', 'in')
            ->assertJsonMissingPath('floor');
        $this->getJson('/shared/executive/live-office/feed?floor=1&cursor='.rawurlencode('2026-12-12 09:45:00|a3'))->assertOk()->assertJsonPath('floor.rooms', []);

        // Opening the Live Office page itself notes it (executive pages keep the person at their desk).
        $this->withoutVite();
        $page = $this->get('/shared/executive/live-office')->assertOk()->viewData('page');
        $this->assertSame('shared/executive/live-office', $page['component']);
        $this->assertSame('/shared/executive/live-office/feed', $page['props']['config']['feed']);
        $this->assertDatabaseHas('user_presence', ['user_id' => 'u-gm', 'page' => 'shared/executive/live-office.php', 'module' => 'executive']);
        $this->getJson('/shared/executive/live-office/feed');
        $this->assertDatabaseHas('user_presence', ['user_id' => 'u-gm', 'page' => 'shared/executive/live-office.php']);
        $this->get('/shared/executive/live-office.php')->assertStatus(308);
    }

    public function test_others_cannot_open_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get('/shared/executive/live-office')->assertForbidden();
        $this->getJson('/shared/executive/live-office/feed')->assertForbidden();
    }
}
