<?php

namespace Tests\Feature\Shared\Settings;

use App\Shared\Notifications\NotificationRoutes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class NotificationManagementTest extends TestCase
{
    private string $base = '/shared/settings/notification-management';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('departments', function (Blueprint $t) {
            $t->string('department_id')->primary();
            $t->string('name');
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('notification_id');
            $t->string('recipient_id')->nullable();
            $t->string('source_table');
            $t->string('source_id');
            $t->string('title');
            $t->text('message');
            $t->boolean('is_read')->default(false);
            $t->boolean('is_enabled')->default(true);
            $t->dateTime('created_at');
        });
        Schema::create('notification_department_status', function (Blueprint $t) {
            $t->string('department')->primary();
            $t->boolean('is_enabled')->default(true);
            $t->string('updated_by')->nullable();
        });
        Schema::create('leave_requests', function (Blueprint $t) {
            $t->string('leave_request_id')->primary();
            $t->string('employee_id');
        });
        DB::table('departments')->insert(['department_id' => 'd1', 'name' => 'Kitchen']);
        DB::table('users')->insert(['user_id' => 'u-boss', 'username' => 'boss']);
        DB::table('employees')->insert([
            ['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'department_id' => 'd1', 'first_name' => 'Ana', 'last_name' => 'Cruz'],
            ['employee_id' => 'e-mgr', 'user_id' => 'u-mgr', 'department_id' => 'd1', 'first_name' => 'May', 'last_name' => 'Go'],
        ]);
        DB::table('leave_requests')->insert(['leave_request_id' => 'lr1', 'employee_id' => 'e-ana']);
        $this->travelTo('2026-12-12 10:00:00');
        $row = fn (string $source, string $id, string $to, string $title, string $at, int $read = 0) => [
            'recipient_id' => $to, 'source_table' => $source, 'source_id' => $id, 'title' => $title, 'message' => $title.' message',
            'is_read' => $read, 'is_enabled' => 1, 'created_at' => $at,
        ];
        foreach ([
            $row('leave_requests', 'lr1', 'u-mgr', 'Leave to approve', '2026-12-11 09:00:00'),
            $row('purchase_requests', 'pr1', 'u-boss', 'PR waiting', '2026-12-10 09:00:00', 1),
            $row('helpdesk', 'h1', 'u-gone', 'Ticket', '2026-10-01 09:00:00'),
        ] as $n) {
            DB::table('notifications')->insert($n);
        }
    }

    public function test_department_sql_matches_listed_and_other_types(): void
    {
        [$sql, $params] = NotificationRoutes::departmentsSql(['HR3']);
        $this->assertStringStartsWith('(source_table IN (', $sql);
        $this->assertContains('leave_requests', $params);
        [$sql, $params] = NotificationRoutes::departmentsSql(['ATIERA']);
        $this->assertStringStartsWith('(source_table NOT IN (', $sql);
        $this->assertNotContains('helpdesk', $params);
        $this->assertSame(['1 = 0', []], NotificationRoutes::departmentsSql(['Nope']));
    }

    public function test_admins_filter_and_switch_alerts(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        $this->get($this->base)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/notification-management')
            ->where('total', 3)->where('departmentOn.HR3', true)
            ->where('rows.0.title', 'Leave to approve')->where('rows.0.type', 'Leave request')->where('rows.0.department', 'HR3 · Workforce')
            ->where('rows.0.about', 'Ana Cruz')->where('rows.0.about_department', 'Kitchen')->where('rows.0.sent_to', 'May Go')
            ->where('rows.1.sent_to', 'boss')->where('rows.2.sent_to', 'An employee')->where('rows.2.department', 'Other')
            ->where('types.0.label', 'Helpdesk ticket (1)'));
        $this->get($this->base.'?department=HR3')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 1));
        $this->get($this->base.'?department=ATIERA')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 1)->where('rows.0.title', 'Ticket'));
        $this->get($this->base.'?days=7&read=unread')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 1));
        $this->get($this->base.'?q=PR+wait&type=bogus')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 1));

        $this->post($this->base.'?department=HR3', ['department' => 'HR3', 'alerts' => 'off'])->assertRedirect($this->base.'?department=HR3')
            ->assertSessionHas('success', 'Alerts for HR3 · Workforce are now off.');
        $this->assertDatabaseHas('notification_department_status', ['department' => 'HR3', 'is_enabled' => 0, 'updated_by' => 'u-admin']);
        $this->assertDatabaseHas('notifications', ['source_id' => 'lr1', 'is_enabled' => 0]);
        $this->assertDatabaseHas('notifications', ['source_id' => 'pr1', 'is_enabled' => 1]);
        $this->post($this->base, ['department' => 'HR3', 'alerts' => 'on'])->assertSessionHas('success', 'Alerts for HR3 · Workforce are now on.');
        $this->assertSame(1, DB::table('notification_department_status')->count());

        $id = (int) DB::table('notifications')->where('source_id', 'pr1')->value('notification_id');
        $this->post($this->base, ['notification_id' => $id, 'alerts' => 'off'])->assertSessionHas('success', 'Alerts are off for that notification. It still shows in the bell.');
        $this->assertDatabaseHas('notifications', ['notification_id' => $id, 'is_enabled' => 0]);
        $this->get($this->base.'?alerts=off')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 1)->where('rows.0.is_enabled', false));
        $this->get($this->base.'.php?read=read')->assertStatus(308)->assertRedirect($this->base.'?read=read');
    }

    public function test_managers_cannot_open_it(): void
    {
        $this->actingAs(Hr4Schema::user('u-mgr2', ['leave.approve' => 'department']));
        $this->get($this->base)->assertForbidden();
        $this->post($this->base, ['department' => 'HR3', 'alerts' => 'off'])->assertForbidden();
    }
}
