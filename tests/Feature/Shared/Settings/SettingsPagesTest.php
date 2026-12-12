<?php

namespace Tests\Feature\Shared\Settings;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SettingsPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Hr4Schema::access();
        Schema::create('erp_settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('value')->nullable();
        });
    }

    public function test_approval_limits_need_step_up_and_valid_numbers(): void
    {
        DB::table('erp_settings')->insert(['setting_key' => 'fin_dual_approval_amount', 'value' => '250000']);
        $this->actingAs(Hr4Schema::user('u-admin', ['system.settings.manage' => 'all']));
        $this->get('/shared/settings/approval-rules')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/approval-rules')
            ->has('rules', 4)->has('groups', 3)->where('values.fin_dual_approval_amount', '250000.00')->where('values.pos_discount_manager_percent', '10.00'));
        $valid = ['fin_dual_approval_amount' => '500000', 'pos_discount_manager_percent' => '15', 'hotel_discount_manager_amount' => '2000', 'hotel_discount_manager_percent' => '0'];

        $this->withSession(['step_up_until' => 0])->post('/shared/settings/approval-rules', $valid)->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post('/shared/settings/approval-rules', ['pos_discount_manager_percent' => '150'] + $valid)
            ->assertSessionHas('danger', 'Restaurant discount manager approval above (% of subtotal) must be between 0.00 and 100.00.');
        $this->post('/shared/settings/approval-rules', ['hotel_discount_manager_amount' => 'x'] + $valid)
            ->assertSessionHas('danger', 'Enter a number for every approval limit.');
        $this->post('/shared/settings/approval-rules', $valid)->assertRedirect('/shared/settings/approval-rules')
            ->assertSessionHas('success', 'Payment and manager approval limits saved.');
        $this->assertSame('500000.00', DB::table('erp_settings')->where('setting_key', 'fin_dual_approval_amount')->value('value'));
        $this->assertSame('0.00', DB::table('erp_settings')->where('setting_key', 'hotel_discount_manager_percent')->value('value'));
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'system.approval_rules.update']);

        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get('/shared/settings/approval-rules')->assertForbidden();
        $this->get('/shared/settings/approval-rules.php')->assertStatus(308)->assertRedirect('/shared/settings/approval-rules');
    }

    public function test_security_alerts_list_high_first_and_can_be_checked(): void
    {
        Schema::create('security_alerts', function (Blueprint $t) {
            $t->string('alert_id')->primary();
            $t->string('rule_key');
            $t->string('severity');
            $t->string('actor_user_id')->nullable();
            $t->string('target_user_id')->nullable();
            $t->string('summary');
            $t->text('details')->nullable();
            $t->string('dedupe_key')->nullable();
            $t->string('checked_by')->nullable();
            $t->dateTime('checked_at')->nullable();
            $t->dateTime('created_at');
        });
        $this->actingAs(Hr4Schema::user('u-sec', ['security.alerts.receive' => 'all', 'audit.view' => 'all']));
        Hr4Schema::user('u-bad');
        DB::table('security_alerts')->insert([
            ['alert_id' => 'm1', 'rule_key' => 'many_failed_logins', 'severity' => 'Medium', 'actor_user_id' => 'u-bad', 'target_user_id' => null, 'summary' => 'Five failed sign-ins', 'details' => '{"count":5}', 'dedupe_key' => 'k', 'created_at' => '2026-12-12 10:00:00'],
            ['alert_id' => 'h1', 'rule_key' => 'role_escalation', 'severity' => 'High', 'actor_user_id' => 'u-bad', 'target_user_id' => 'u-sec', 'summary' => 'Gave Super Admin', 'details' => null, 'dedupe_key' => null, 'created_at' => '2026-12-11 10:00:00'],
        ]);
        $this->get('/shared/settings/security-alerts')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/security-alerts')
            ->where('highOpen', 1)->where('canAudit', true)->has('alerts', 2)->where('alerts.0.alert_id', 'h1')->where('alerts.0.actor_name', 'u-bad')
            ->where('alerts.0.target_name', 'u-sec')->where('alerts.0.details', '[]')->where('alerts.1.details', "{\n    \"count\": 5\n}")->missing('alerts.1.dedupe_key'));
        $this->post('/shared/settings/security-alerts', ['action' => 'check', 'alert_id' => 'h1'])->assertSessionHas('success', 'Alert marked as checked.');
        $this->assertDatabaseHas('security_alerts', ['alert_id' => 'h1', 'checked_by' => 'u-sec']);
        $this->get('/shared/settings/security-alerts')->assertInertia(fn (AssertableInertia $page) => $page->where('highOpen', 0)->has('alerts', 1));
        $this->get('/shared/settings/security-alerts?open=0')->assertInertia(fn (AssertableInertia $page) => $page->where('onlyOpen', false)->has('alerts', 2)
            ->where('alerts.0.checker_name', 'u-sec'));

        $this->actingAs(User::findOrFail('u-bad'));
        $this->get('/shared/settings/security-alerts')->assertForbidden();
    }

    public function test_email_dashboard_counts_for_company_wide_user_managers(): void
    {
        $this->travelTo('2026-12-12 15:00:00');
        Schema::create('notifications', function (Blueprint $t) {
            $t->id('notification_id');
            $t->string('title');
            $t->string('source_table');
            $t->boolean('is_enabled')->default(true);
            $t->dateTime('created_at');
        });
        Schema::create('email_log', function (Blueprint $t) {
            $t->id('log_id');
            $t->unsignedBigInteger('notification_id')->nullable();
            $t->string('recipient_email')->nullable();
            $t->string('recipient_role')->nullable();
            $t->string('subject');
            $t->string('status')->default('pending');
            $t->text('error_message')->nullable();
            $t->dateTime('created_at');
        });
        DB::table('notifications')->insert([
            ['title' => 'Leave approved', 'source_table' => 'leave_requests', 'is_enabled' => 1, 'created_at' => '2026-12-12 09:00:00'],
            ['title' => 'Waiting', 'source_table' => 'leave_requests', 'is_enabled' => 1, 'created_at' => '2026-12-12 10:00:00'],
            ['title' => 'Old', 'source_table' => 'leave_requests', 'is_enabled' => 1, 'created_at' => '2026-12-10 10:00:00'],
        ]);
        DB::table('email_log')->insert([
            ['notification_id' => 1, 'recipient_email' => 'a@example.test', 'recipient_role' => 'employee', 'subject' => 's', 'status' => 'sent', 'error_message' => null, 'created_at' => '2026-12-12 09:01:00'],
            ['notification_id' => null, 'recipient_email' => 'b@example.test', 'recipient_role' => 'employee', 'subject' => 's', 'status' => 'failed', 'error_message' => 'SMTP down', 'created_at' => '2026-12-09 09:01:00'],
            ['notification_id' => null, 'recipient_email' => 'c@example.test', 'recipient_role' => 'employee', 'subject' => 's', 'status' => 'sent', 'error_message' => null, 'created_at' => '2026-11-01 09:01:00'],
        ]);
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        $this->get('/shared/settings/email-dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/email-dashboard')
            ->where('pending', 1)->where('stats.today', ['total' => 1, 'sent' => 1, 'failed' => 0])->where('stats.week', ['total' => 2, 'sent' => 1, 'failed' => 1])
            ->has('stats.latest', 3)->where('stats.latest.0.notification_title', 'Leave approved'));
        $this->actingAs(Hr4Schema::user('u-dept', ['user.manage' => 'department']));
        $this->get('/shared/settings/email-dashboard')->assertForbidden();
    }

    public function test_the_session_timeout_is_saved_after_step_up(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['system.settings.manage' => 'all', 'security.2fa.required' => 'all']));
        $this->get('/shared/settings/session-timeout')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/session-timeout')
            ->where('ready', false)->where('current', 15)->where('strictRoles', ['u-admin']));
        Schema::create('system_settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('setting_value');
            $t->string('updated_by')->nullable();
        });
        DB::table('system_settings')->insert(['setting_key' => 'session_idle_minutes', 'setting_value' => '25']);
        $this->get('/shared/settings/session-timeout')->assertInertia(fn (AssertableInertia $page) => $page->where('ready', true)->where('current', 25)
            ->where('choices', [5, 10, 15, 20, 25, 30, 45, 60]));

        $this->withSession(['step_up_until' => 0])->post('/shared/settings/session-timeout', ['minutes' => '30'])->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600]);
        $this->post('/shared/settings/session-timeout', ['minutes' => '90'])->assertSessionHas('danger', 'Choose between 5 and 60 minutes.');
        $this->post('/shared/settings/session-timeout', ['minutes' => '30'])->assertRedirect('/shared/settings/session-timeout')
            ->assertSessionHas('success', "Session timeout set to 30 minutes. It applies from each person's next page.");
        $this->assertDatabaseHas('system_settings', ['setting_key' => 'session_idle_minutes', 'setting_value' => '30', 'updated_by' => 'u-admin']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'settings.idle_timeout_changed']);
        $this->post('/shared/settings/session-timeout', ['minutes' => '30'])->assertSessionHas('info', 'Nothing changed.');

        $this->actingAs(Hr4Schema::user('u-staff'));
        $this->get('/shared/settings/session-timeout')->assertForbidden();
        $this->get('/shared/settings/session-timeout.php')->assertStatus(308);
    }

    public function test_notification_preferences_save_switches_and_keep_discord_when_not_connected(): void
    {
        Hr4Schema::shared();
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        Schema::create('notification_preferences', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->string('employee_id')->nullable();
            foreach (['is_email_enabled', 'is_in_app_enabled', 'is_discord_enabled'] as $c) {
                $t->boolean($c)->default(true);
            }
        });
        $this->actingAs(Hr4Schema::user('u-me'));
        DB::table('users')->where('user_id', 'u-me')->update(['email' => 'me@example.test']);
        DB::table('employees')->insert(['employee_id' => 'e-me', 'user_id' => 'u-me', 'first_name' => 'Me', 'last_name' => 'Self', 'status' => '1']);
        DB::table('notification_preferences')->insert(['user_id' => 'u-me', 'is_email_enabled' => 1, 'is_in_app_enabled' => 1, 'is_discord_enabled' => 0]);

        $this->get('/shared/settings/notification-preferences')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/notification-preferences')
            ->where('prefs.discord', false)->where('prefs.departments.HR1.bell', true)->where('discordConnected', false)->where('signInEmail', 'me@example.test')
            ->has('departments', 13)->where('departments.0', ['code' => 'HR1', 'chip' => 'HR1', 'name' => 'Talent Acquisition'])
            ->where('departments.2', ['code' => 'Self-Service', 'chip' => '', 'name' => 'Self-Service']));

        // No department table yet: the "everything" switches are still saved.
        $this->post('/shared/settings/notification-preferences', ['all' => ['bell' => '1', 'discord' => '1']])
            ->assertSessionHas('warning', 'Your switches for everything are saved. The per-department switches need the 20261206_notification_upgrade.sql migration.');
        $this->assertDatabaseHas('notification_preferences', ['user_id' => 'u-me', 'employee_id' => 'e-me', 'is_in_app_enabled' => 1, 'is_email_enabled' => 0, 'is_discord_enabled' => 0]);

        Schema::create('notification_department_preferences', function (Blueprint $t) {
            $t->string('user_id');
            $t->string('department');
            foreach (['is_email_enabled', 'is_in_app_enabled', 'is_discord_enabled'] as $c) {
                $t->boolean($c)->default(true);
            }
            $t->primary(['user_id', 'department']);
        });
        $this->post('/shared/settings/notification-preferences', ['all' => ['bell' => '1', 'email' => '1'], 'dept' => ['HR1' => ['bell' => '1'], 'FIN' => ['email' => '1', 'bell' => '1']]])
            ->assertRedirect('/shared/settings/notification-preferences')->assertSessionHas('success', 'Your notification preferences are saved.');
        $this->assertSame(13, DB::table('notification_department_preferences')->count());
        $this->assertDatabaseHas('notification_department_preferences', ['department' => 'HR1', 'is_in_app_enabled' => 1, 'is_email_enabled' => 0, 'is_discord_enabled' => 1]);
        $this->assertDatabaseHas('notification_department_preferences', ['department' => 'CORE1', 'is_in_app_enabled' => 0, 'is_email_enabled' => 0]);
        $this->get('/shared/settings/notification-preferences')->assertInertia(fn (AssertableInertia $page) => $page->where('prefs.email', true)
            ->where('prefs.departments.FIN.email', true)->where('prefs.departments.HR1.email', false));
        $this->get('/shared/settings/notification-preferences.php')->assertStatus(308);
    }
}
