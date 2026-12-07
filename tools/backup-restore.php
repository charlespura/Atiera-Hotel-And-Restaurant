<?php

/**
 * Database backups from the command line (app/Support/system/backup.php).
 *
 *   php tools/backup-restore.php list                             every backup, newest first
 *   php tools/backup-restore.php backup                           make a backup now
 *   php tools/backup-restore.php test [file]                      restore test (newest backup by default)
 *   php tools/backup-restore.php restore <file> <database> [--overwrite]
 *                                                                 load a backup into a database. Into the live
 *                                                                 database it needs --overwrite and makes a
 *                                                                 fresh backup of the current data first.
 *   php tools/backup-restore.php decrypt <file> <output.sql>      plain SQL, e.g. to import with phpMyAdmin
 *   php tools/backup-restore.php key                              print a new random key for BACKUP_KEY
 *
 * <file> is a name from "list" (daily/atiera_db-2026-11-29_020000.sql.gz.enc), or a path to a copy you
 * downloaded. The key in .env (BACKUP_KEY, else HR_DATA_KEY) must be the one used when it was made.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/Support/system/backup.php';
@set_time_limit(0);

$args = array_values(array_filter(array_slice($argv, 1), static fn ($a) => strncmp($a, '--', 2) !== 0));
$flags = array_values(array_filter(array_slice($argv, 1), static fn ($a) => strncmp($a, '--', 2) === 0));
$command = $args[0] ?? 'help';

$fail = static function (string $message): void {
    fwrite(STDERR, $message . "\n");
    exit(1);
};

try {
    switch ($command) {
        case 'list':
            $files = backup_list();
            if (!$files) {
                echo "No backups yet. Run: php tools/cron/backup-database.php\n";
                break;
            }
            foreach ($files as $file) {
                printf("%-7s %-48s %10s  %s\n", $file['folder'], $file['name'], backup_size($file['bytes']), date('Y-m-d H:i', $file['time']));
            }
            break;

        case 'backup':
            $entry = backup_run('command line');
            $entry['ok'] ? print('Saved storage/backups/' . $entry['file'] . ' (' . backup_size($entry['bytes']) . ")\n") : $fail('Backup failed: ' . $entry['error']);
            break;

        case 'test':
            $entry = backup_restore_test(isset($args[1]) ? backup_resolve($args[1], true) : null, 'command line');
            if (!$entry['ok']) {
                $fail('Restore test failed: ' . ($entry['error'] ?: implode("\n  ", $entry['problems'])));
            }
            echo 'Restore test passed for ' . $entry['file'] . ': ' . $entry['tables'] . ' tables, ' . number_format($entry['rows']) . " rows.\n";
            break;

        case 'restore':
            if (count($args) < 3) {
                $fail('Usage: php tools/backup-restore.php restore <file> <database> [--overwrite]');
            }
            $path = backup_resolve($args[1], true);
            $database = $args[2];
            $overwrite = in_array('--overwrite', $flags, true);
            if ($database === (string) backup_config()['db']) {
                if (!$overwrite) {
                    $fail("$database is the live database. Add --overwrite to replace everything in it with this backup.");
                }
                echo "Backing up the current $database first, so this restore can be undone…\n";
                $safety = backup_run('before restore');
                if (!$safety['ok']) {
                    $fail('The safety backup failed, so nothing was restored: ' . $safety['error']);
                }
                echo 'Safety backup: storage/backups/' . $safety['file'] . "\n";
            }
            $result = backup_restore($path, $database, $overwrite);
            echo 'Restored ' . count($result['manifest']['tables']) . ' tables (' . $result['statements'] . " statements) into $database.\n";
            if ($result['problems']) {
                $fail("But the check found problems:\n  " . implode("\n  ", $result['problems']));
            }
            echo "Every table has the same number of rows as in the backup.\n";
            break;

        case 'decrypt':
            if (count($args) < 3) {
                $fail('Usage: php tools/backup-restore.php decrypt <file> <output.sql>');
            }
            if (file_exists($args[2])) {
                $fail($args[2] . ' already exists.');
            }
            $out = fopen($args[2], 'xb');
            foreach (backup_read(backup_resolve($args[1], true), backup_key()) as $piece) {
                fwrite($out, $piece);
            }
            fclose($out);
            @chmod($args[2], 0600);
            echo 'Wrote ' . $args[2] . ' (' . backup_size((int) filesize($args[2])) . "). It is NOT encrypted: delete it when you are done.\n";
            break;

        case 'key':
            echo 'BACKUP_KEY=base64:' . base64_encode(random_bytes(32)) . "\n";
            echo "Put this line in .env and keep a copy somewhere safe off the server: without it the backups cannot be read.\n";
            break;

        default:
            echo "Commands: list | backup | test [file] | restore <file> <database> [--overwrite] | decrypt <file> <output.sql> | key\n";
    }
} catch (Throwable $error) {
    $fail($error->getMessage());
}
