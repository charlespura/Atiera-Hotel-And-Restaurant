<?php

namespace Tests\Feature\Shared\Settings;

use App\Shared\Notifications\EmailDelivery;
use App\System\CronJobs;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class SystemPagesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->root = sys_get_temp_dir().'/atiera-data-'.bin2hex(random_bytes(4));
        config(['atiera.data_root' => $this->root, 'mail.default' => 'array']);
        Hr4Schema::access();
        foreach (['system_settings' => ['setting_key', 'setting_value', 'updated_by'], 'erp_settings' => ['setting_key', 'value', 'description'],
            'lost_items' => ['item_id', 'tag_no', 'category', 'description', 'status', 'hold_until']] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $c) {
                    $t->string($c)->nullable();
                }
            });
        }
        $this->travelTo('2026-12-14 07:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_admins_see_both_pages_and_managers_do_not(): void
    {
        $this->actingAs(Hr4Schema::user('u-admin', ['user.manage' => 'all']));
        $this->get('/shared/settings/system-status')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/system-status')
            ->has('departments', 12)->where('backups.state', 'off')->where('settings.2.0', 'HR_DATA_KEY'));
        $this->get('/shared/settings/system-health')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('shared/settings/system-health')
            ->where('database.ok', true)->has('jobs', 7)->where('jobs.0.state', 'never')->where('jobs.6.run_now', false)->where('canManage', false)
            ->where('face.state', fn ($state) => is_string($state)));
        $this->get('/shared/settings/module-name.php')->assertStatus(308)->assertRedirect('/shared/settings/system-status');
        $this->get('/shared/settings/system-health.php')->assertStatus(308);

        $this->post('/shared/settings/system-health', ['action' => 'cron', 'job' => 'lost_found_expiry'])
            ->assertSessionHas('danger', 'Only the Super Admin can run a scheduled job from here.');
        $this->post('/shared/settings/system-health', ['action' => 'face_off'])->assertSessionHas('danger', 'Only the Super Admin can turn face recognition on or off.');
        $this->withSession(['step_up_until' => 0])->post('/shared/settings/system-health', ['action' => 'download'])->assertRedirectContains('/shared/user/step-up');
        $this->withSession(['step_up_until' => time() + 600])->post('/shared/settings/system-health', ['action' => 'download'])->assertSessionHas('danger', 'There is no backup to download yet.');

        $this->actingAs(Hr4Schema::user('u-mgr', ['leave.approve' => 'department']));
        $this->get('/shared/settings/system-health')->assertForbidden();
        $this->get('/shared/settings/system-status')->assertForbidden();
    }

    public function test_the_super_admin_runs_a_job_and_flips_face_recognition(): void
    {
        $this->actingAs(Hr4Schema::user('u-super', ['user.manage' => 'all', 'system.settings.manage' => 'all']));
        $this->post('/shared/settings/system-health', ['action' => 'cron', 'job' => 'discord_notifications'])->assertSessionHas('danger', 'That job cannot be run from this page.');
        $this->post('/shared/settings/system-health', ['action' => 'cron', 'job' => 'lost_found_expiry'])
            ->assertRedirect('/shared/settings/system-health#scheduled-jobs')->assertSessionHas('success', 'Lost & Found hold dates worked: 0 unclaimed item(s) proposed for disposal.');
        $this->assertSame('u-super', CronJobs::all()['lost_found_expiry']['by']);
        $this->assertDatabaseHas('user_audit_logs', ['action' => 'system.cron.run']);

        $this->post('/shared/settings/system-health', ['action' => 'face_off'])->assertSessionHas('success');
        $this->assertDatabaseHas('system_settings', ['setting_key' => 'face_service_enabled', 'setting_value' => '0', 'updated_by' => 'u-super']);
        $this->post('/shared/settings/system-health', ['action' => 'face_on']);
        $this->assertDatabaseHas('system_settings', ['setting_key' => 'face_service_enabled', 'setting_value' => '1']);
        $this->artisan('face:switch')->expectsOutput('on')->assertSuccessful();
        $this->assertDatabaseHas('system_settings', ['setting_key' => 'face_service_helper_seen']);
    }

    public function test_email_delivery_follows_preferences_and_logs_every_attempt(): void
    {
        Schema::create('notifications', function (Blueprint $t) {
            $t->increments('notification_id');
            foreach (['recipient_role', 'recipient_id', 'department_id', 'source_table', 'source_id', 'title', 'message', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
            $t->boolean('is_enabled')->default(true);
            $t->boolean('is_read')->default(false);
        });
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        Schema::table('employees', fn (Blueprint $t) => $t->string('personal_email')->nullable());
        Schema::create('email_log', function (Blueprint $t) {
            $t->increments('log_id');
            foreach (['notification_id', 'recipient_email', 'recipient_id', 'recipient_role', 'subject', 'status', 'error_message', 'sent_at', 'created_at'] as $c) {
                $t->string($c)->nullable();
            }
        });
        foreach (['notification_preferences', 'notification_department_preferences'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->string('user_id');
                if ($table === 'notification_department_preferences') {
                    $t->string('department');
                }
                foreach (['is_in_app_enabled', 'is_email_enabled', 'is_discord_enabled'] as $c) {
                    $t->boolean($c)->default(true);
                }
            });
        }
        DB::table('users')->insert([['user_id' => 'u-ana', 'username' => 'ana', 'email' => 'ana@work.test'], ['user_id' => 'u-ben', 'username' => 'ben', 'email' => null]]);
        DB::table('employees')->insert([['employee_id' => 'e-ana', 'user_id' => 'u-ana', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'personal_email' => 'ana@home.test'],
            ['employee_id' => 'e-ben', 'user_id' => 'u-ben', 'first_name' => 'Ben', 'last_name' => 'Uy', 'personal_email' => null]]);
        DB::table('notification_department_preferences')->insert(['user_id' => 'u-ana', 'department' => 'LOG1', 'is_email_enabled' => 0]);
        $n = fn (string $to, string $source, string $at) => ['recipient_role' => 'employee', 'recipient_id' => $to, 'source_table' => $source, 'source_id' => 'x',
            'title' => 'T '.$source, 'message' => 'M', 'is_enabled' => 1, 'created_at' => $at];
        DB::table('notifications')->insert([$n('u-ana', 'leave_requests', '2026-12-14 06:00:00'), $n('u-ana', 'purchase_requests', '2026-12-14 06:01:00'),
            $n('u-ben', 'leave_requests', '2026-12-14 06:02:00'), $n('u-ana', 'claims', '2026-12-10 06:00:00')]);

        $result = app(EmailDelivery::class)->process();
        $this->assertSame(['processed' => 3, 'sent' => 1, 'failed' => 0, 'pending' => 2], array_intersect_key($result, array_flip(['processed', 'sent', 'failed', 'pending'])));
        $this->assertSame(['sent', 'pending', 'pending', 'pending', 'pending'], DB::table('email_log')->orderBy('log_id')->pluck('status')->all());
        $this->assertSame('ana@home.test', DB::table('email_log')->where('status', 'sent')->value('recipient_email'));
        $this->assertSame('Email is off for this person (Notification Preferences)', DB::table('email_log')->where('recipient_id', 'e-ana')->where('status', 'pending')->value('error_message'));
        $this->assertSame('Employee found but no email address. Please update employee record.', DB::table('email_log')->where('recipient_id', 'e-ben')->value('error_message'));
        $this->assertSame(0, app(EmailDelivery::class)->process()['processed']); // nothing is emailed twice
        $content = app(EmailDelivery::class)->content(['name' => 'Ana', 'role' => 'employee'], ['notification_id' => 7, 'source_table' => 'leave_requests', 'title' => 'Approved', 'message' => 'Yes', 'created_at' => '2026-12-14 06:00:00']);
        $this->assertStringContainsString('/include/open-notification.php?id=7', $content['html']);
        $this->assertStringContainsString('View leave request', $content['html']);
    }
}
