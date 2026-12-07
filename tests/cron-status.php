<?php

/**
 * Offline checks for the scheduled-job status (app/Support/cron_status.php). No database; it uses its own status
 * file in the temp folder and runs small throwaway jobs, so storage/logs/cron_status.json is never touched.
 *
 *   php tests/cron-status.php
 */
$dir = sys_get_temp_dir() . '/atiera-cron-status-' . getmypid();
@mkdir($dir, 0775, true);
$statusFile = $dir . '/status.json';
define('HR3_CRON_STATUS_FILE', $statusFile);
require dirname(__DIR__) . '/app/Support/cron_status.php';

$checks = 0;
function expect_cron(bool $pass, string $message): void
{
    global $checks;
    $checks++;
    if (!$pass) {
        throw new LogicException("Cron status check $checks: $message");
    }
}

try {
    // Every job the README schedules is listed, has its file, and only Discord has no "Run now".
    $jobs = cron_jobs();
    foreach ($jobs as $key => $job) {
        expect_cron(is_file(dirname(__DIR__) . "/tools/cron/$key.php"), "tools/cron/$key.php exists");
        $source = (string) file_get_contents(dirname(__DIR__) . "/tools/cron/$key.php");
        expect_cron(str_contains($source, "cron_status_begin('$key')"), "$key records its status");
        $guard = $job['run_now'] ? "if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {" : "if (PHP_SAPI !== 'cli') {";
        expect_cron(str_contains($source, $guard), "$key still answers 404 to a plain web request" . ($job['run_now'] ? '' : ' (command line only)'));
    }
    expect_cron(array_keys(array_filter($jobs, static fn ($j) => !$j['run_now'])) === ['discord_notifications'], 'only the Discord job cannot be run by hand');

    // Messages: the last printed line, without the [date] prefix, shortened.
    expect_cron(cron_status_last_line("one\n\n[2026-11-30 07:00:00] Sent to 3 people.\n\n") === 'Sent to 3 people.', 'last line without the time stamp');
    expect_cron(mb_strlen(cron_status_last_line(str_repeat('x', 500))) === 300, 'long messages are shortened to 300 characters');
    expect_cron(cron_status_last_line('') === '', 'no output gives an empty message');

    // Health: never, running, stopped, failed, late and working.
    $daily = ['max_age' => 26 * 3600];
    $now = (int) strtotime('2026-11-30T12:00:00+08:00');
    expect_cron(cron_job_health($daily, null, $now)['state'] === 'never', 'no entry: not run yet');
    expect_cron(cron_job_health($daily, ['running' => true, 'started_at' => '2026-11-30T11:30:00+08:00'], $now)['state'] === 'running', 'started 30 min ago: running');
    expect_cron(cron_job_health($daily, ['running' => true, 'started_at' => '2026-11-30T08:00:00+08:00'], $now)['state'] === 'failed', 'still running 4 h later: stopped');
    expect_cron(cron_job_health($daily, ['ok' => false, 'finished_at' => '2026-11-30T01:00:00+08:00'], $now)['state'] === 'failed', 'failed run');
    expect_cron(cron_job_health($daily, ['ok' => true, 'finished_at' => '2026-11-28T01:00:00+08:00'], $now)['state'] === 'late', 'worked 2.5 days ago: late');
    expect_cron(cron_job_health($daily, ['ok' => true, 'finished_at' => '2026-11-30T01:00:00+08:00'], $now)['state'] === 'ok', 'worked last night: working');
    // Times carry their offset, so a job saved in UTC and a page in Manila agree.
    expect_cron(cron_job_health($daily, ['ok' => true, 'finished_at' => '2026-11-29T17:00:00+00:00'], $now)['state'] === 'ok', 'UTC time compared correctly');

    // Saving merges fields per job.
    cron_status_save('a', ['ok' => true, 'message' => 'one']);
    cron_status_save('b', ['ok' => false]);
    cron_status_save('a', ['seconds' => 0.3]);
    $all = cron_status_all();
    expect_cron($all['a'] === ['ok' => true, 'message' => 'one', 'seconds' => 0.3] && $all['b'] === ['ok' => false], 'entries are merged per job');
    expect_cron(str_contains((string) file_get_contents($statusFile), '"seconds": 0.3'), 'durations are saved as short numbers');

    // "Run now" refuses the Discord job and unknown keys.
    expect_cron(!cron_status_run_now('discord_notifications', 'Tester')['ok'], 'Discord cannot be run by hand');
    expect_cron(!cron_status_run_now('../../public/index', 'Tester')['ok'], 'an unknown job is refused');

    // Command-line runs, as cron does them: worked, failed with exit 1, PHP fatal error, dry run.
    $php = PHP_BINARY;
    $support = var_export(dirname(__DIR__) . '/app/Support/cron_status.php', true);
    $file = var_export($statusFile, true);
    $run = static function (string $key, string $body, string $args = '') use ($php, $support, $file, $dir): int {
        $script = "$dir/$key.php";
        file_put_contents($script, "<?php\ndefine('HR3_CRON_STATUS_FILE', $file);\nrequire $support;\ncron_status_begin('$key');\n$body\n");
        exec(escapeshellarg($php) . ' ' . escapeshellarg($script) . ($args !== '' ? ' ' . $args : '') . ' 2>/dev/null', $out, $code);
        return $code;
    };
    expect_cron($run('works', 'echo "first\n"; echo "[2026-11-30 07:00:00] 5 sent.\n";') === 0, 'a working job exits 0');
    expect_cron($run('fails', 'cron_status_fail("Backup FAILED: disk full"); exit(1);') === 1, 'a failing job still exits 1');
    $run('fatal', 'echo "starting\n"; undefined_function_here();');
    $run('dry', 'echo "would do it\n";', '--dry-run');
    $run('who', 'echo "run by " . cron_status_by() . "\n";');
    $all = cron_status_all();
    expect_cron(cron_status_by() === 'cron', 'nothing running: "cron"');
    expect_cron($all['who']['message'] === 'run by cron', 'a scheduled run is labelled "cron" (the backup job passes this on)');
    expect_cron($all['works']['ok'] === true && $all['works']['message'] === '5 sent.' && $all['works']['running'] === false && $all['works']['by'] === 'cron', 'worked: ok, last line, finished');
    expect_cron($all['fails']['ok'] === false && $all['fails']['message'] === 'Backup FAILED: disk full', 'failed: reason saved');
    expect_cron($all['fatal']['ok'] === false && str_starts_with($all['fatal']['message'], 'Stopped with a PHP error'), 'PHP fatal error counts as failed');
    expect_cron(!isset($all['dry']), 'a dry run is not saved as the last run');
} finally {
    array_map('unlink', glob("$dir/*") ?: []);
    @rmdir($dir);
}

echo "$checks cron status checks passed.\n";
