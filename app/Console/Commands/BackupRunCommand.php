<?php

namespace App\Console\Commands;

use App\System\Backup\Backup;

/** Nightly database backup (legacy tools/cron/backup-database.php): an encrypted copy, then a restore test of it. */
final class BackupRunCommand extends TrackedCommand
{
    protected $signature = 'backup:run {--no-restore-test : Skip the restore test} {--by=cron}';

    protected $description = 'Make an encrypted database backup, then prove it restores';

    protected string $jobKey = 'backup_database';

    protected function work(): void
    {
        @set_time_limit(0);
        $by = (string) $this->option('by');
        $backup = Backup::run($by);
        if (! $backup['ok']) {
            $this->stop('Backup FAILED: '.$backup['error']);
        }
        $this->say('Backup saved: storage/backups/'.$backup['file'].' ('.Backup::size($backup['bytes']).', '.$backup['tables'].' tables, '
            .number_format($backup['rows']).' rows, '.$backup['seconds'].' s)');
        if ($backup['weekly']) {
            $this->say("Also kept as this week's weekly copy.");
        }
        if ($backup['removed']) {
            $this->say('Removed '.$backup['removed'].' old cop'.($backup['removed'] === 1 ? 'y' : 'ies').'.');
        }
        foreach ($backup['warnings'] as $warning) {
            $this->say("Warning: $warning");
        }
        if ($this->option('no-restore-test')) {
            return;
        }
        $test = Backup::restoreTest(Backup::resolve($backup['file']), $by);
        if (! $test['ok']) {
            $this->stop('Restore test FAILED: '.($test['error'] ?: implode(' ', $test['problems'])));
        }
        $this->say('Restore test passed: '.$test['tables'].' tables and '.number_format($test['rows']).' rows came back in '.$test['database'].' ('.$test['seconds'].' s), which was emptied again.');
    }
}
