<?php

namespace Tests\Feature\System;

use App\Console\Commands\TrackedCommand;
use App\System\CronJobs;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The scheduled-job status (the old tests/php/cron-status.php): every listed job is a scheduled, tracked artisan
 * command, only the Discord job has no "Run now", and the status file merges per job. Uses its own data folder.
 */
final class CronJobsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/atiera-cron-'.bin2hex(random_bytes(4));
        config(['atiera.data_root' => $this->root]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->root.'/logs/*') ?: []);
        @rmdir($this->root.'/logs');
        @rmdir($this->root);
        parent::tearDown();
    }

    public function test_every_job_is_a_scheduled_tracked_command(): void
    {
        $commands = Artisan::all();
        $scheduled = array_map(static fn ($event) => (string) $event->command, app(Schedule::class)->events());
        foreach (CronJobs::JOBS as $key => $job) {
            $this->assertArrayHasKey($job['command'], $commands, "$key has its command");
            $this->assertInstanceOf(TrackedCommand::class, $commands[$job['command']], "$key records its status");
            $this->assertNotEmpty(array_filter($scheduled, static fn (string $line) => str_ends_with($line, ' '.$job['command'])), "$key is scheduled");
        }
        $this->assertSame(['discord_notifications'], array_keys(array_filter(CronJobs::JOBS, static fn ($job) => ! $job['run_now'])), 'only the Discord job cannot be run by hand');
    }

    public function test_messages_and_health(): void
    {
        $this->assertSame('Sent to 3 people.', CronJobs::lastLine("one\n\n[2026-11-30 07:00:00] Sent to 3 people.\n\n"));
        $this->assertSame(300, mb_strlen(CronJobs::lastLine(str_repeat('x', 500))), 'long messages are shortened to 300 characters');
        $this->assertSame('', CronJobs::lastLine(''));

        // Times carry their offset, so a job saved in UTC and a page in Manila agree.
        $now = (int) strtotime('2026-11-30T12:00:00+08:00');
        $this->assertSame('ok', CronJobs::health(['max_age' => 26 * 3600], ['ok' => true, 'finished_at' => '2026-11-29T17:00:00+00:00'], $now)['state']);
    }

    public function test_saving_merges_fields_per_job(): void
    {
        CronJobs::save('a', ['ok' => true, 'message' => 'one']);
        CronJobs::save('b', ['ok' => false]);
        CronJobs::save('a', ['seconds' => 0.3]);

        $this->assertSame(['ok' => true, 'message' => 'one', 'seconds' => 0.3], CronJobs::all()['a']);
        $this->assertSame(['ok' => false], CronJobs::all()['b']);
        $this->assertStringContainsString('"seconds": 0.3', (string) file_get_contents(CronJobs::file()), 'durations are saved as short numbers');
    }

    public function test_run_now_refuses_the_discord_job_and_unknown_keys(): void
    {
        $this->assertFalse(CronJobs::runNow('discord_notifications', 'Tester')['ok']);
        $this->assertFalse(CronJobs::runNow('../../public/index', 'Tester')['ok']);
    }
}
