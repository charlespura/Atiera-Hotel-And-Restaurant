<?php

namespace Tests\Feature\Shared\Settings;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class DeliverySettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['mail.default' => 'array', 'services.discord.bot_token' => 'bot-token']);
        Hr4Schema::access();
        Schema::table('employees', fn (Blueprint $t) => $t->string('personal_email')->nullable());
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('notification_id');
            foreach (['recipient_role', 'recipient_id', 'source_table', 'source_id', 'title', 'message', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('is_enabled')->default(true);
            $t->boolean('is_read')->default(false);
        });
        Schema::create('email_log', function (Blueprint $t) {
            $t->increments('log_id');
            foreach (['notification_id', 'recipient_email', 'recipient_id', 'recipient_role', 'subject', 'status', 'error_message', 'sent_at', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        Schema::create('employee_discord', function (Blueprint $t) {
            $t->string('employee_id');
            $t->string('discord_id');
            $t->string('username')->nullable();
            $t->dateTime('created_at')->nullable();
        });
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->string('user_id')->nullable();
            $t->string('employee_id')->nullable();
            $t->boolean('is_discord_enabled')->default(true);
        });
        Schema::create('discord_notification_log', function (Blueprint $t) {
            $t->integer('notification_id');
            $t->dateTime('sent_at');
            $t->string('status');
        });
        Schema::create('discord_log', function (Blueprint $t) {
            $t->increments('log_id');
            foreach (['notification_id', 'recipient_discord_id', 'recipient_id', 'recipient_role', 'subject', 'body', 'status', 'error_message', 'sent_at', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        DB::table('employees')->insert(['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'personal_email' => 'ana@home.test']);
        DB::table('employee_discord')->insert(['employee_id' => 'e-ana', 'discord_id' => '42', 'username' => 'ana#1']);
        DB::table('notifications')->insert([
            ['recipient_role' => 'employee', 'recipient_id' => 'u-ana', 'source_table' => 'leave_requests', 'source_id' => 'x', 'title' => 'Leave approved', 'message' => 'Yes', 'created_at' => '2026-12-14 06:00:00'],
            ['recipient_role' => 'employee', 'recipient_id' => 'u-ana', 'source_table' => 'claims', 'source_id' => 'y', 'title' => 'Claim paid', 'message' => 'Paid', 'created_at' => '2026-12-14 06:30:00'],
        ]);
        $this->travelTo('2026-12-14 07:00:00');
        Http::fake(['discord.com/api/v10/users/@me/channels' => Http::response(['id' => 'chan'], 200), 'discord.com/api/v10/channels/*' => Http::response([], 200)]);
    }

    public function test_email_settings_pages_and_send_now(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        $this->get('/shared/settings/email-notification')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/email-notification')
            ->where('mode', 'overview')->where('delivery.waiting', 2));
        $this->get('/shared/settings/email-notification?diagnose=1')->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'diagnose')
            ->where('diagnosis.employees.0.valid', true)->has('diagnosis.pending', 2)->where('diagnosis.pending.0.status', 'Employee not found'));
        $this->withSession(['step_up_until' => 0])->post('/shared/settings/email-notification/send')->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600])->post('/shared/settings/email-notification/send')
            ->assertSessionHas('success', 'Checked 2 notifications: 2 emails sent, 0 failed.');
        $this->get('/shared/settings/email-notification?view=1')->assertInertia(fn (AssertableInertia $page) => $page->where('mode', 'logs')->where('stats.sent', 2)->has('stats.recent_logs', 2));
        $this->getJson('/shared/settings/email-notification?stats=1')->assertJsonPath('success', true)->assertJsonPath('stats.sent', 2);
        $this->get('/shared/settings/email-notification.php?view=1')->assertStatus(308)->assertRedirect('/shared/settings/email-notification?view=1');

        $this->actingAs(Hr4Schema::user('u-mgr', ['user.manage' => 'department']));
        $this->get('/shared/settings/email-notification')->assertForbidden();
    }

    public function test_the_discord_console_and_job_send_once(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        $this->get('/shared/settings/discord-management-notification')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('shared/settings/discord-management-notification')->has('pending', 2)->has('users', 1)->where('total', 0));
        $first = (int) DB::table('notifications')->where('title', 'Leave approved')->value('notification_id');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post('/shared/settings/discord-management-notification/send', ['action' => 'selected', 'ids' => [$first]])
            ->assertSessionHas('success', 'Sent 1 notifications successfully. Failed: 0');
        $this->post('/shared/settings/discord-management-notification/send', ['action' => 'test', 'employee_id' => 'e-ana', 'message' => 'Hi'])
            ->assertSessionHas('success', 'Test message sent to Ana Cruz');
        $this->post('/shared/settings/discord-management-notification/send', ['action' => 'test', 'employee_id' => 'nobody'])
            ->assertSessionHas('danger', 'Employee not found or Discord not connected');

        // The every-minute job sends the other one once, then finds nothing.
        $this->artisan('notifications:discord')->expectsOutputToContain('Sent notification ID')->assertSuccessful();
        $this->assertSame(2, DB::table('discord_notification_log')->count());
        $this->artisan('notifications:discord')->expectsOutputToContain('No pending notifications to process')->assertSuccessful();
        $this->get('/shared/settings/process-discord-notifications-cron.php')->assertStatus(308)->assertRedirect('/shared/settings/discord-management-notification');
        $this->get('/shared/settings/module-name.php')->assertStatus(308)->assertRedirect('/shared/settings/system-status');
    }
}
