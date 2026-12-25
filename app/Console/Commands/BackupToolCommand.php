<?php

namespace App\Console\Commands;

use App\System\Backup\Backup;
use Illuminate\Console\Command;
use Throwable;

/**
 * Database backups from the command line (legacy tools/backup-restore.php):
 *   php artisan backup:tool list                                  every backup, newest first
 *   php artisan backup:tool test [file]                           restore test (newest backup by default)
 *   php artisan backup:tool restore <file> <database> [--overwrite]
 *                                                                 into the live database it needs --overwrite and
 *                                                                 makes a fresh backup of the current data first
 *   php artisan backup:tool decrypt <file> <output.sql>           plain SQL, e.g. to import with phpMyAdmin
 *   php artisan backup:tool key                                   print a new random key for BACKUP_KEY
 * Making a backup is php artisan backup:run. <file> is a name from "list" or a path to a downloaded copy.
 */
final class BackupToolCommand extends Command
{
    protected $signature = 'backup:tool {action=help} {file?} {target?} {--overwrite}';

    protected $description = 'List, test, restore or decrypt database backups; print a new backup key';

    public function handle(): int
    {
        @set_time_limit(0);
        try {
            switch ($this->argument('action')) {
                case 'list':
                    $files = Backup::all();
                    if (! $files) {
                        $this->line('No backups yet. Run: php artisan backup:run');
                        break;
                    }
                    foreach ($files as $file) {
                        $this->line(sprintf('%-7s %-48s %10s  %s', $file['folder'], $file['name'], Backup::size($file['bytes']), date('Y-m-d H:i', $file['time'])));
                    }
                    break;
                case 'test':
                    $file = $this->argument('file');
                    $entry = Backup::restoreTest(is_string($file) ? Backup::resolve($file, true) : null, 'command line');
                    if (! $entry['ok']) {
                        return $this->failWith('Restore test failed: '.($entry['error'] ?: implode("\n  ", $entry['problems'])));
                    }
                    $this->line('Restore test passed for '.$entry['file'].': '.$entry['tables'].' tables, '.number_format($entry['rows']).' rows.');
                    break;
                case 'restore':
                    [$file, $database] = [$this->argument('file'), $this->argument('target')];
                    if (! is_string($file) || ! is_string($database)) {
                        return $this->failWith('Usage: php artisan backup:tool restore <file> <database> [--overwrite]');
                    }
                    $path = Backup::resolve($file, true);
                    $overwrite = (bool) $this->option('overwrite');
                    if ($database === Backup::config()['db']) {
                        if (! $overwrite) {
                            return $this->failWith("$database is the live database. Add --overwrite to replace everything in it with this backup.");
                        }
                        $this->line("Backing up the current $database first, so this restore can be undone…");
                        $safety = Backup::run('before restore');
                        if (! $safety['ok']) {
                            return $this->failWith('The safety backup failed, so nothing was restored: '.$safety['error']);
                        }
                        $this->line('Safety backup: storage/backups/'.$safety['file']);
                    }
                    $result = Backup::restore($path, $database, $overwrite);
                    $this->line('Restored '.count($result['manifest']['tables']).' tables ('.$result['statements']." statements) into $database.");
                    if ($result['problems']) {
                        return $this->failWith("But the check found problems:\n  ".implode("\n  ", $result['problems']));
                    }
                    $this->line('Every table has the same number of rows as in the backup.');
                    break;
                case 'decrypt':
                    [$file, $output] = [$this->argument('file'), $this->argument('target')];
                    if (! is_string($file) || ! is_string($output)) {
                        return $this->failWith('Usage: php artisan backup:tool decrypt <file> <output.sql>');
                    }
                    if (file_exists($output)) {
                        return $this->failWith($output.' already exists.');
                    }
                    $out = fopen($output, 'xb');
                    if ($out === false) {
                        throw new \RuntimeException('Cannot create '.$output.'.');
                    }
                    foreach (Backup::read(Backup::resolve($file, true), Backup::key()) as $piece) {
                        fwrite($out, $piece);
                    }
                    fclose($out);
                    @chmod($output, 0600);
                    $this->line('Wrote '.$output.' ('.Backup::size((int) filesize($output)).'). It is NOT encrypted: delete it when you are done.');
                    break;
                case 'key':
                    $this->line('BACKUP_KEY=base64:'.base64_encode(random_bytes(32)));
                    $this->line('Put this line in .env and keep a copy somewhere safe off the server: without it the backups cannot be read.');
                    break;
                default:
                    $this->line('Actions: list | test [file] | restore <file> <database> [--overwrite] | decrypt <file> <output.sql> | key');
            }
        } catch (Throwable $error) {
            return $this->failWith($error->getMessage());
        }

        return self::SUCCESS;
    }

    private function failWith(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
