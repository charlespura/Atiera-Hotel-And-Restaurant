<?php

namespace Tests\Feature\System;

use App\Hr1\Onboarding\OnboardingReminders;
use App\System\Backup\Backup;
use App\System\Backup\BackupWriter;
use App\System\CronJobs;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Hr4\Hr4Schema;
use Tests\TestCase;

final class ScheduledJobsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->root = sys_get_temp_dir().'/atiera-data-'.bin2hex(random_bytes(4));
        config(['atiera.data_root' => $this->root, 'atiera.backup_key' => 'base64:'.base64_encode(str_repeat('k', 32)), 'mail.default' => 'array']);
        Hr4Schema::access();
        Hr4Schema::shared();
        Schema::create('lost_items', function (Blueprint $t) {
            $t->string('item_id')->primary();
            $t->string('tag_no');
            $t->string('category');
            $t->string('description');
            $t->string('status');
            $t->date('hold_until');
        });
        Schema::create('erp_settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('value')->nullable();
            $t->string('description')->nullable();
        });
        Schema::create('system_settings', function (Blueprint $t) {
            $t->string('setting_key')->primary();
            $t->string('setting_value')->nullable();
            $t->string('updated_by')->nullable();
        });
        $this->travelTo('2026-12-14 07:00:00'); // a Monday
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_job_health_and_last_line(): void
    {
        $job = CronJobs::JOBS['approval_escalations'];
        $now = strtotime('2026-12-14 07:00:00');
        $this->assertSame('never', CronJobs::health($job, null, $now)['state']);
        $this->assertSame('running', CronJobs::health($job, ['running' => true, 'started_at' => '2026-12-14T06:30:00+08:00'], $now)['state']);
        $this->assertSame('Stopped before it finished', CronJobs::health($job, ['running' => true, 'started_at' => '2026-12-14T03:00:00+08:00'], $now)['text']);
        $this->assertSame('failed', CronJobs::health($job, ['ok' => false, 'finished_at' => '2026-12-14T06:00:00+08:00'], $now)['state']);
        $this->assertSame('late', CronJobs::health($job, ['ok' => true, 'finished_at' => '2026-12-12T06:00:00+08:00'], $now)['state']);
        $this->assertSame('ok', CronJobs::health($job, ['ok' => true, 'finished_at' => '2026-12-14T06:00:00+08:00'], $now)['state']);
        $this->assertSame('Done.', CronJobs::lastLine("first\n[2026-11-30 07:00:00] Done.\n\n"));
    }

    public function test_a_job_saves_its_status_and_a_dry_run_does_not(): void
    {
        DB::table('lost_items')->insert([
            ['item_id' => 'i1', 'tag_no' => 'LF-1', 'category' => 'Bag', 'description' => 'Blue bag', 'status' => 'In storage', 'hold_until' => '2026-12-01'],
            ['item_id' => 'i2', 'tag_no' => 'LF-2', 'category' => 'Phone', 'description' => 'Phone', 'status' => 'In storage', 'hold_until' => '2027-01-01'],
        ]);
        $this->artisan('lostfound:expire --dry-run')->expectsOutputToContain('[dry-run] LF-1: Bag')->expectsOutputToContain('Dry run: 0 unclaimed item(s)')->assertSuccessful();
        $this->assertArrayNotHasKey('lost_found_expiry', CronJobs::all());

        $this->artisan('approvals:escalate --by=Tester')->assertSuccessful();
        $saved = CronJobs::all()['approval_escalations'];
        $this->assertTrue($saved['ok']);
        $this->assertFalse($saved['running']);
        $this->assertSame('Tester', $saved['by']);
        $this->assertStringContainsString('request(s) waiting more than 3 days', $saved['message']);

        $this->artisan('hr3:attendance-exceptions 2026-13-01')->assertFailed();
        $this->assertSame('Dates must use YYYY-MM-DD.', CronJobs::all()['attendance_exceptions']['message']);
    }

    public function test_backup_files_round_trip_and_reject_damage(): void
    {
        Backup::prepareFolders();
        $path = Backup::dir('daily/atiera_db-2026-12-14_020000.sql.gz.enc');
        $writer = new BackupWriter($path, Backup::key());
        $writer->write("CREATE TABLE t (id int);\n".Backup::STATEMENT_END."\n");
        $writer->write(str_repeat("INSERT INTO t VALUES (1);\n", 3).Backup::STATEMENT_END."\n");
        $writer->write(Backup::MANIFEST_PREFIX.json_encode(['tables' => ['t' => 1]])."\n");
        $writer->close();

        $statements = Backup::statements(Backup::read($path, Backup::key()));
        $this->assertSame(['CREATE TABLE t (id int)', rtrim(str_repeat("INSERT INTO t VALUES (1);\n", 3), ";\n")], iterator_to_array($statements, false));
        $this->assertSame(['tables' => ['t' => 1]], $statements->getReturn());
        $this->assertSame('daily', Backup::all()[0]['folder']);
        $this->assertSame($path, Backup::resolve('atiera_db-2026-12-14_020000.sql.gz.enc'));

        $bytes = file_get_contents($path);
        file_put_contents($path, substr($bytes, 0, -5));
        try {
            iterator_to_array(Backup::read($path, Backup::key()));
            $this->fail('A cut-off file was accepted.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('cut off', $error->getMessage());
        }
        $this->expectExceptionMessage('This backup was encrypted with a different key.');
        file_put_contents($path, $bytes);
        iterator_to_array(Backup::read($path, str_repeat('x', 32)));
    }

    public function test_backup_health_rules(): void
    {
        $now = strtotime('2026-12-14 07:00:00');
        $this->assertSame('off', Backup::health([], $now, [])['state']);
        $files = [['time' => $now - 3600]];
        $ok = Backup::health(['backup' => ['ok' => true], 'restore_test' => ['ok' => true, 'at' => date('c', $now - 3600)]], $now, $files);
        $this->assertSame(['state' => 'ok', 'messages' => []], array_intersect_key($ok, ['state' => 1, 'messages' => 1]));
        $old = Backup::health(['backup' => ['ok' => true]], $now, [['time' => $now - 40 * 3600]]);
        $this->assertSame(['The newest backup is more than a day and a half old. Is the daily job running?', 'No restore test has run yet.'], $old['messages']);
    }

    public function test_reminders_cleanup_and_email_delivery(): void
    {
        Schema::create('onboarding_tasks', function (Blueprint $t) {
            $t->string('employee_id');
            $t->string('title');
            $t->string('owner_area');
            $t->date('due_date')->nullable();
            $t->dateTime('completed_at')->nullable();
        });
        DB::table('departments')->insert(['department_id' => 'd1', 'name' => 'Kitchen']);
        DB::table('employees')->insert(['employee_id' => 'e1', 'user_id' => 'u-new', 'department_id' => 'd1', 'first_name' => 'Ella', 'last_name' => 'Cruz', 'status' => '1']);
        DB::table('onboarding_tasks')->insert([
            ['employee_id' => 'e1', 'title' => 'Assign first shift', 'owner_area' => 'HR3', 'due_date' => '2026-12-15', 'completed_at' => null],
            ['employee_id' => 'e1', 'title' => 'Enroll face', 'owner_area' => 'HR3', 'due_date' => '2026-12-01', 'completed_at' => null],
        ]);
        Hr4Schema::user('u-hr3', ['schedule.manage' => 'all']);
        $this->assertSame(1, app(OnboardingReminders::class)->send('2026-12-14'));
        $row = DB::table('notifications')->where('recipient_id', 'u-hr3')->first();
        $this->assertSame('2 onboarding tasks need attention', $row->title);
        $this->assertSame('Onboarding in Kitchen – Ella Cruz: Enroll face (overdue since Dec 1) and Assign first shift (due tomorrow).', $row->message);
        $this->assertSame(0, app(OnboardingReminders::class)->send('2026-12-14')); // once a day
        $this->assertSame('A, B and 2 more', OnboardingReminders::list(['A', 'B', 'C', 'D'], 2));
    }
}
