<?php

namespace Tests\Feature\Shared\Settings;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class NotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('notification_id');
            $t->string('recipient_role');
            $t->string('recipient_id')->nullable();
            $t->string('source_table');
            $t->string('source_id');
            $t->string('title');
            $t->text('message');
            $t->boolean('is_read')->default(false);
            $t->boolean('is_enabled')->default(true);
            $t->boolean('needs_action')->default(false);
            $t->dateTime('created_at');
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->boolean('is_in_app_enabled')->default(true);
            $t->boolean('is_email_enabled')->default(true);
            $t->boolean('is_discord_enabled')->default(true);
        });
        Schema::create('notification_department_preferences', function (Blueprint $t) {
            $t->string('user_id');
            $t->string('department');
            $t->boolean('is_in_app_enabled')->default(true);
            $t->boolean('is_email_enabled')->default(true);
            $t->boolean('is_discord_enabled')->default(true);
        });
        $n = fn (string $to, string $source, string $title, string $at, int $read = 0, int $action = 0) => [
            'recipient_role' => 'employee', 'recipient_id' => $to, 'source_table' => $source, 'source_id' => 'x', 'title' => $title,
            'message' => $title.'!', 'is_read' => $read, 'needs_action' => $action, 'created_at' => $at,
        ];
        DB::table('notifications')->insert([
            $n('u-ana', 'leave_requests', 'Leave approved', '2026-12-12 09:00:00'),
            $n('u-ana', 'purchase_requests', 'PR waiting', '2026-12-11 09:00:00', 0, 1),
            $n('u-ana', 'payslips', 'Payslip ready', '2026-12-10 09:00:00', 1),
            $n('u-ana', 'purchase_orders', 'PO info', '2026-12-09 09:00:00'),
            $n('u-ben', 'leave_requests', 'Not mine', '2026-12-12 09:00:00'),
        ]);
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_the_feed_pages_filters_and_hides_departments(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $this->get('/shared/settings/view-notification')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('shared/settings/view-notification')->where('unreadNotifications', 3));
        $this->get('/shared/settings/view-notification.php')->assertStatus(308);

        $this->getJson('/include/get-notifications.php?summary=1&limit=2')->assertOk()
            ->assertJsonPath('unread', 3)->assertJsonPath('has_more', true)->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.title', 'Leave approved')->assertJsonPath('items.0.module', 'HR3 · Leave')
            ->assertJsonPath('departments.LOG1.total', 2)->assertJsonPath('departments.LOG1.unread', 2)->assertJsonPath('departments.HR4.unread', 0);
        $second = (int) DB::table('notifications')->where('title', 'PR waiting')->value('notification_id');
        $this->getJson("/include/get-notifications.php?limit=2&before=$second")->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.title', 'Payslip ready')->assertJsonPath('has_more', false);
        $this->getJson('/include/get-notifications.php?department=LOG1&unread=1')->assertJsonCount(2, 'items');

        // LOG1 hidden from the bell: only the PR that needs action stays.
        DB::table('notification_department_preferences')->insert(['user_id' => 'u-ana', 'department' => 'LOG1', 'is_in_app_enabled' => 0]);
        $this->getJson('/include/get-notifications.php?summary=1')->assertJsonPath('unread', 2)->assertJsonCount(3, 'items')->assertJsonPath('departments.LOG1.total', 1);
    }

    public function test_marking_read_and_opening_only_touch_your_own(): void
    {
        $this->actingAs(Hr4Schema::user('u-ana'));
        $mine = (int) DB::table('notifications')->where('title', 'Leave approved')->value('notification_id');
        $other = (int) DB::table('notifications')->where('title', 'Not mine')->value('notification_id');
        $this->postJson('/shared/notifications/read', ['id' => $mine])->assertJson(['status' => 'success']);
        $this->postJson('/shared/notifications/read', ['id' => $other])->assertJson(['status' => 'error', 'message' => 'Notification not found']);
        $this->postJson('/shared/notifications/read', [])->assertJson(['message' => 'No ID provided']);
        $this->assertDatabaseHas('notifications', ['notification_id' => $other, 'is_read' => 0]);
        $this->postJson('/shared/notifications/read-all')->assertJson(['status' => 'success', 'count' => 2]);
        $this->assertDatabaseHas('notifications', ['notification_id' => $other, 'is_read' => 0]);

        $this->get("/include/open-notification.php?id=$other")->assertRedirect('/shared/settings/view-notification');
        $this->get('/include/open-notification.php')->assertRedirect('/shared/settings/view-notification');
        $this->get("/include/open-notification.php?id=$mine")->assertRedirect();
    }
}
