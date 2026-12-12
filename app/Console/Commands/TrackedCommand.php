<?php

namespace App\Console\Commands;

use App\System\CronJobs;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * A scheduled job whose last run shows on System Health (legacy cron_status_begin() / cron_status_fail()). Subclasses
 * set $jobKey, add "{--by=cron}" (and "{--dry-run}" when they have one) to their signature, write lines with say() and
 * call fail() to stop with a reason. A dry run changes nothing, so it is not saved as the job's last run.
 */
abstract class TrackedCommand extends Command
{
    protected string $jobKey = '';

    /** @var list<string> */
    private array $said = [];

    abstract protected function work(): void;

    public function handle(): int
    {
        $dryRun = $this->hasOption('dry-run') && $this->option('dry-run');
        $by = $this->hasOption('by') ? (string) $this->option('by') : 'cron';
        $started = microtime(true);
        if (! $dryRun) {
            CronJobs::save($this->jobKey, ['running' => true, 'started_at' => date('c'), 'by' => $by]);
        }
        $failed = null;
        try {
            $this->work();
        } catch (Throwable $error) {
            $failed = CronJobs::lastLine($error->getMessage());
            $this->error($failed);
        }
        if (! $dryRun) {
            $message = $failed ?? CronJobs::lastLine(implode("\n", $this->said));
            CronJobs::save($this->jobKey, [
                'running' => false, 'ok' => $failed === null, 'finished_at' => date('c'), 'seconds' => round(microtime(true) - $started, 1),
                'message' => $message !== '' ? $message : 'Finished (nothing printed).', 'by' => $by,
            ]);
        }

        return $failed === null ? self::SUCCESS : self::FAILURE;
    }

    protected function say(string $line): void
    {
        $this->said[] = $line;
        $this->line($line);
    }

    protected function stop(string $message): never
    {
        throw new RuntimeException($message);
    }

    protected function dryRun(): bool
    {
        return $this->hasOption('dry-run') && (bool) $this->option('dry-run');
    }
}
