<?php

/**
 * Scheduled jobs (tools/cron/*.php): when each one last ran and how it went, for Settings → Monitoring & maintenance.
 *
 * Every job calls cron_status_begin('<key>') right after its command-line check. That saves "running" in
 * storage/logs/cron_status.json, copies the job's output as it is printed, and at the end saves the result:
 * failed when the job called cron_status_fail() or stopped on a PHP fatal error, otherwise worked, with the
 * last line the job printed as the message. Nothing is stored in the database, so this works even when the
 * database is down (that is when a failed job matters most).
 *
 * A Super Admin (system.settings.manage) can also run a job from the page: cron_status_run_now() runs the same
 * script inside the web request and saves the result the same way, with the person's name as "run by".
 */

require_once dirname(__DIR__, 2) . '/bootstrap/paths.php';

/**
 * The jobs the README asks you to schedule: key (= file name without .php) => settings.
 *   label     shown on the page
 *   when      when cron should run it (as written in the README)
 *   max_age   seconds after the last finished run before the job counts as "late" (cron probably stopped)
 *   run_now   whether the page offers "Run now" (not for the every-minute Discord job: it sends real DMs)
 */
/** The job's file: the ID "attendance_exceptions" (kept, it names the saved status) is tools/cron/attendance-exceptions.php. */
function cron_job_file(string $key): string
{
    return APP_ROOT . '/tools/cron/' . str_replace('_', '-', $key) . '.php';
}

function cron_jobs(): array
{
    return [
        'attendance_exceptions' => ['label' => 'Attendance check', 'when' => 'Every night after midnight',
            'does' => 'Absences, timesheets and attendance exceptions of the last 3 days', 'max_age' => 26 * 3600, 'run_now' => true],
        'backup_database' => ['label' => 'Database backup', 'when' => 'Every night',
            'does' => 'Encrypted copy of the database, then a restore test', 'max_age' => 26 * 3600, 'run_now' => true],
        'hr1_retention' => ['label' => 'Applicant data retention', 'when' => 'Every day',
            'does' => 'Deletes job applications rejected more than a year ago', 'max_age' => 26 * 3600, 'run_now' => true],
        'notification_reminders' => ['label' => 'Reminders and clean-up', 'when' => 'Every morning',
            'does' => 'Onboarding reminders; deletes old notifications', 'max_age' => 26 * 3600, 'run_now' => true],
        'approval_escalations' => ['label' => 'Approval escalations', 'when' => 'Every morning',
            'does' => 'Approvals waiting more than 3 days go to the company-wide approvers', 'max_age' => 26 * 3600, 'run_now' => true],
        'lost_found_expiry' => ['label' => 'Lost & Found hold dates', 'when' => 'Every morning',
            'does' => 'Unclaimed found items past their hold date go to the disposal approvers', 'max_age' => 26 * 3600, 'run_now' => true],
        'discord_notifications' => ['label' => 'Discord messages', 'when' => 'Every minute',
            'does' => 'Sends new notifications as Discord DMs', 'max_age' => 10 * 60, 'run_now' => false],
    ];
}

function cron_status_file(): string
{
    return defined('HR3_CRON_STATUS_FILE') ? HR3_CRON_STATUS_FILE : APP_ROOT . '/storage/logs/cron_status.json'; // tests use their own file
}

/** Every job's last saved state: key => [ok, running, started_at, finished_at, seconds, message, by]. */
function cron_status_all(): array
{
    $raw = @file_get_contents(cron_status_file());
    $data = $raw === false ? null : json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** Merge $fields into one job's entry, under a file lock (the Discord job writes every minute). */
function cron_status_save(string $key, array $fields): void
{
    $dir = dirname(cron_status_file());
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $handle = @fopen(cron_status_file(), 'c+');
    if (!$handle) {
        return; // never let status keeping break the job itself
    }
    try {
        flock($handle, LOCK_EX);
        $data = json_decode((string) stream_get_contents($handle), true);
        $data = is_array($data) ? $data : [];
        $data[$key] = array_merge($data[$key] ?? [], $fields);
        ftruncate($handle, 0);
        rewind($handle);
        $precision = ini_set('serialize_precision', '-1'); // 0.3, not 0.29999999999999999
        fwrite($handle, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        if ($precision !== false) {
            ini_set('serialize_precision', $precision);
        }
        fflush($handle);
        flock($handle, LOCK_UN);
    } finally {
        fclose($handle);
    }
}

/** The last non-empty line of a job's output, shortened, as the message shown on the page. */
function cron_status_last_line(string $output): string
{
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $output) ?: []), 'strlen'));
    $line = (string) ($lines[count($lines) - 1] ?? '');
    $line = preg_replace('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]\s*/', '', $line); // drop "[2026-11-30 07:00:00] "
    return mb_strlen($line) > 300 ? mb_substr($line, 0, 297) . '...' : $line;
}

/** Set while a job runs: key, who started it, start time, captured output, failure message. */
function &cron_status_current(): array
{
    static $current = [];
    return $current;
}

/**
 * Start keeping the status of job $key. From the command line it also saves the result when the script ends.
 * When the page runs the job (cron_status_run_now) the page saves the result instead.
 */
function cron_status_begin(string $key): void
{
    $current = &cron_status_current();
    if (!empty($current['web'])) {
        return;
    }
    if (in_array('--dry-run', (array) ($GLOBALS['argv'] ?? []), true)) {
        return; // a dry run changes nothing, so it is not the job's last run
    }
    $current = ['key' => $key, 'by' => 'cron', 'start' => microtime(true), 'output' => '', 'failed' => null, 'web' => false];
    cron_status_save($key, ['running' => true, 'started_at' => date('c'), 'by' => 'cron']);

    // Copy the output as it is printed (chunk size 1 keeps cron's log in real time).
    ob_start(static function (string $buffer) {
        $current = &cron_status_current();
        $current['output'] = substr(($current['output'] ?? '') . $buffer, -4000);
        return $buffer;
    }, 1);

    register_shutdown_function(static function () {
        $current = &cron_status_current();
        if (empty($current['key'])) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        $error = error_get_last();
        $fatal = $error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
        $message = $current['failed']
            ?? ($fatal ? 'Stopped with a PHP error: ' . cron_status_last_line((string) $error['message']) : cron_status_last_line($current['output']));
        cron_status_save($current['key'], [
            'running' => false,
            'ok' => $current['failed'] === null && !$fatal,
            'finished_at' => date('c'),
            'seconds' => round(microtime(true) - $current['start'], 1),
            'message' => $message !== '' ? $message : 'Finished (nothing printed).',
            'by' => $current['by'],
        ]);
    });
}

/** Who started the running job: "cron", or the person's name when they pressed Run now. */
function cron_status_by(): string
{
    $current = &cron_status_current();
    return (string) ($current['by'] ?? 'cron');
}

/**
 * The job failed: remember why. From the command line the script then exits with code 1 as before; when the
 * page runs the job it throws, so the page can show the reason instead of stopping halfway.
 */
function cron_status_fail(string $message): void
{
    $current = &cron_status_current();
    $current['failed'] = cron_status_last_line($message);
    if (!empty($current['web'])) {
        throw new RuntimeException($current['failed']);
    }
}

/**
 * Run job $key now, inside this web request, and save the result with $who as "run by".
 * Returns ['ok' => bool, 'message' => string, 'seconds' => float].
 */
function cron_status_run_now(string $key, string $who): array
{
    $job = cron_jobs()[$key] ?? null;
    if (!$job || !$job['run_now']) {
        return ['ok' => false, 'message' => 'This job cannot be run from the page.', 'seconds' => 0.0];
    }
    $file = cron_job_file($key);
    if (!is_file($file)) {
        return ['ok' => false, 'message' => 'The job file ' . substr($file, strlen(APP_ROOT) + 1) . ' is missing.', 'seconds' => 0.0];
    }
    if (!defined('APP_CRON_WEB_RUN')) {
        define('APP_CRON_WEB_RUN', true); // lets the script past its "command line only" check
    }
    $current = &cron_status_current();
    $current = ['key' => $key, 'by' => $who, 'start' => microtime(true), 'output' => '', 'failed' => null, 'web' => true];
    cron_status_save($key, ['running' => true, 'started_at' => date('c'), 'by' => $who]);

    $ok = true;
    $level = ob_get_level();
    ob_start();
    try {
        (static function (string $file): void {
            $argv = [$file]; // the scripts read their options from $argv; a page run uses the defaults
            $argc = 1;
            require $file;
        })($file);
    } catch (Throwable $e) {
        $ok = false;
        $current['failed'] ??= cron_status_last_line($e->getMessage());
    }
    $output = '';
    while (ob_get_level() > $level) {
        $output = ob_get_clean() . $output;
    }
    $ok = $ok && $current['failed'] === null;
    $message = $current['failed'] ?? cron_status_last_line($output);
    $seconds = round(microtime(true) - $current['start'], 1);
    cron_status_save($key, [
        'running' => false, 'ok' => $ok, 'finished_at' => date('c'), 'seconds' => $seconds,
        'message' => $message !== '' ? $message : 'Finished (nothing printed).', 'by' => $who,
    ]);
    $current = [];
    return ['ok' => $ok, 'message' => $message !== '' ? $message : 'Finished (nothing printed).', 'seconds' => $seconds];
}

/**
 * What the page shows for one job: state never | running | ok | late | failed, and a short text.
 * "late" means it worked last time but has not run within max_age: cron is probably not set up or stopped.
 */
function cron_job_health(array $job, ?array $entry, ?int $now = null): array
{
    $now ??= time();
    if (!$entry || (empty($entry['finished_at']) && empty($entry['running']))) {
        return ['state' => 'never', 'text' => 'Not run yet'];
    }
    $started = isset($entry['started_at']) ? (int) strtotime((string) $entry['started_at']) : 0;
    if (!empty($entry['running'])) {
        // Still "running" two hours later: the script was killed before it could save its result.
        return $now - $started > 7200
            ? ['state' => 'failed', 'text' => 'Stopped before it finished']
            : ['state' => 'running', 'text' => 'Running now'];
    }
    if (empty($entry['ok'])) {
        return ['state' => 'failed', 'text' => 'Failed'];
    }
    $finished = (int) strtotime((string) $entry['finished_at']);
    if ($now - $finished > (int) $job['max_age']) {
        return ['state' => 'late', 'text' => 'Late: not run on schedule'];
    }
    return ['state' => 'ok', 'text' => 'Working'];
}
