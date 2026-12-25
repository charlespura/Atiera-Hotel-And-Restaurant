<?php

namespace App\System;

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;

/**
 * Scheduled jobs (legacy app/System/cron-status.php): when each one last ran and how it went, for Settings → Monitoring &
 * maintenance. Every job is an artisan command (App\Console\Commands\TrackedCommand) that saves "running" in
 * <data root>/logs/cron_status.json and, at the end, worked or failed with the last line it printed. Nothing is stored in
 * the database, so this works even when the database is down. The keys are the legacy ones, so the saved history stays.
 */
final class CronJobs
{
    /**
     * key => label, when, does, max_age (seconds after the last finished run before it counts as "late"), run_now (the
     * page offers Run now; not for the every-minute Discord job, which sends real DMs) and the artisan command.
     */
    public const JOBS = [
        'attendance_exceptions' => ['label' => 'Attendance check', 'when' => 'Every night after midnight', 'command' => 'hr3:attendance-exceptions',
            'does' => 'Absences, timesheets and attendance exceptions of the last 3 days', 'max_age' => 26 * 3600, 'run_now' => true],
        'backup_database' => ['label' => 'Database backup', 'when' => 'Every night', 'command' => 'backup:run',
            'does' => 'Encrypted copy of the database, then a restore test', 'max_age' => 26 * 3600, 'run_now' => true],
        'hr1_retention' => ['label' => 'Applicant data retention', 'when' => 'Every day', 'command' => 'hr1:retention',
            'does' => 'Deletes job applications rejected more than a year ago', 'max_age' => 26 * 3600, 'run_now' => true],
        'notification_reminders' => ['label' => 'Reminders and clean-up', 'when' => 'Every morning', 'command' => 'notifications:reminders',
            'does' => 'Onboarding reminders; deletes old notifications', 'max_age' => 26 * 3600, 'run_now' => true],
        'approval_escalations' => ['label' => 'Approval escalations', 'when' => 'Every morning', 'command' => 'approvals:escalate',
            'does' => 'Approvals waiting more than 3 days go to the company-wide approvers', 'max_age' => 26 * 3600, 'run_now' => true],
        'lost_found_expiry' => ['label' => 'Lost & Found hold dates', 'when' => 'Every morning', 'command' => 'lostfound:expire',
            'does' => 'Unclaimed found items past their hold date go to the disposal approvers', 'max_age' => 26 * 3600, 'run_now' => true],
        'loyalty_daily' => ['label' => 'Loyalty points', 'when' => 'Every morning', 'command' => 'loyalty:daily',
            'does' => 'Takes off expired points, gives birthday points and emails members before their points expire', 'max_age' => 26 * 3600, 'run_now' => true],
        'discord_notifications' => ['label' => 'Discord messages', 'when' => 'Every minute', 'command' => 'notifications:discord',
            'does' => 'Sends new notifications as Discord DMs', 'max_age' => 10 * 60, 'run_now' => false],
    ];

    public static function file(): string
    {
        return rtrim((string) config('atiera.data_root'), '/').'/logs/cron_status.json';
    }

    /**
     * Every job's last saved state: key => [ok, running, started_at, finished_at, seconds, message, by].
     *
     * @return array<mixed>
     */
    public static function all(): array
    {
        $raw = @file_get_contents(self::file());
        $data = $raw === false ? null : json_decode($raw, true);

        return is_array($data) ? $data : [];
    }

    /**
     * Merge $fields into one job's entry, under a file lock (the Discord job writes every minute).
     *
     * @param array<string, mixed> $fields
     */
    public static function save(string $key, array $fields): void
    {
        $dir = dirname(self::file());
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $handle = @fopen(self::file(), 'c+');
        if (! $handle) {
            return; // never let status keeping break the job itself
        }
        try {
            flock($handle, LOCK_EX);
            $data = json_decode((string) stream_get_contents($handle), true);
            $data = is_array($data) ? $data : [];
            $data[$key] = array_merge($data[$key] ?? [], $fields);
            ftruncate($handle, 0);
            rewind($handle);
            $precision = ini_set('serialize_precision', '-1');
            fwrite($handle, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if ($precision !== false) {
                ini_set('serialize_precision', $precision);
            }
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /** The last non-empty line of a job's output, shortened, without a "[2026-11-30 07:00:00] " prefix. */
    public static function lastLine(string $output): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $output) ?: []), static fn (string $value): bool => $value !== ''));
        $line = (string) preg_replace('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]\s*/', '', (string) ($lines[count($lines) - 1] ?? ''));

        return mb_strlen($line) > 300 ? mb_substr($line, 0, 297).'...' : $line;
    }

    /**
     * Run job $key now (System Health, Super Admin) and return [ok, message, seconds]; the command saves its own status.
     *
     * @return array<string, mixed>
     */
    public static function runNow(string $key, string $who): array
    {
        $job = self::JOBS[$key] ?? null;
        if (! $job || ! $job['run_now']) {
            return ['ok' => false, 'message' => __('This job cannot be run from the page.'), 'seconds' => 0.0];
        }
        $started = microtime(true);
        $output = new BufferedOutput;
        try {
            $code = Artisan::call($job['command'], ['--by' => $who], $output);
        } catch (Throwable $error) {
            return ['ok' => false, 'message' => self::lastLine($error->getMessage()), 'seconds' => round(microtime(true) - $started, 1)];
        }
        $entry = self::all()[$key] ?? [];
        $message = (string) ($entry['message'] ?? self::lastLine($output->fetch()));

        return ['ok' => $code === 0, 'message' => $message !== '' ? $message : 'Finished (nothing printed).', 'seconds' => round(microtime(true) - $started, 1)];
    }

    /**
     * never | running | ok | late | failed, with a short text ("late": worked last time but has not run within max_age).
     *
     * @param array<string, mixed> $job
     * @param array<mixed> $entry
     * @return array<string, string>
     */
    public static function health(array $job, ?array $entry, ?int $now = null): array
    {
        $now ??= time();
        if (! $entry || (empty($entry['finished_at']) && empty($entry['running']))) {
            return ['state' => 'never', 'text' => 'Not run yet'];
        }
        $started = isset($entry['started_at']) ? (int) strtotime((string) $entry['started_at']) : 0;
        if (! empty($entry['running'])) {
            return $now - $started > 7200 ? ['state' => 'failed', 'text' => 'Stopped before it finished'] : ['state' => 'running', 'text' => 'Running now'];
        }
        if (empty($entry['ok'])) {
            return ['state' => 'failed', 'text' => 'Failed'];
        }

        return $now - (int) strtotime((string) $entry['finished_at']) > (int) $job['max_age']
            ? ['state' => 'late', 'text' => 'Late: not run on schedule']
            : ['state' => 'ok', 'text' => 'Working'];
    }
}
