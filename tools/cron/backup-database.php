<?php

/**
 * Daily database backup (app/Support/system/backup.php): an encrypted copy of atiera_db in storage/backups/daily
 * (the newest 14 are kept, plus one copy per week for 8 weeks), then a restore test that loads the new copy
 * into a scratch database, checks every table's row count and removes it again.
 * The result shows on Settings → System status and Monitoring & Maintenance.
 *
 * Run once a day from cron, at a quiet hour (the database settings come from .env, as for every page):
 *   php tools/cron/backup-database.php                    back up, then test the restore
 *   php tools/cron/backup-database.php --no-restore-test  back up only
 *
 *   XAMPP (crontab -e):  0 2 * * * /Applications/XAMPP/bin/php /Applications/XAMPP/xamppfiles/htdocs/AtieraHotelAndRestaurant/tools/cron/backup-database.php
 *   cPanel (Cron Jobs):  0 2 * * * /usr/local/bin/php /home/<account>/<project>/tools/cron/backup-database.php
 * The exit code is 1 when the backup or the restore test fails, so cron can email you.
 */
if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/Support/system/cron-status.php';
cron_status_begin('backup_database'); // last run and result for Settings → Monitoring & maintenance
$args = array_slice($argv, 1);
require_once dirname(__DIR__, 2) . '/app/Support/system/backup.php';
@set_time_limit(0);

$backup = backup_run(cron_status_by());
if (!$backup['ok']) {
    cron_status_fail('Backup FAILED: ' . $backup['error']);
    fwrite(STDERR, 'Backup FAILED: ' . $backup['error'] . "\n");
    exit(1);
}
echo 'Backup saved: storage/backups/' . $backup['file'] . ' (' . backup_size($backup['bytes']) . ', ' . $backup['tables'] . ' tables, '
    . number_format($backup['rows']) . ' rows, ' . $backup['seconds'] . " s)\n";
if ($backup['weekly']) {
    echo "Also kept as this week's weekly copy.\n";
}
if ($backup['removed']) {
    echo 'Removed ' . $backup['removed'] . " old cop" . ($backup['removed'] === 1 ? 'y' : 'ies') . ".\n";
}
foreach ($backup['warnings'] as $warning) {
    echo "Warning: $warning\n";
}

if (in_array('--no-restore-test', $args, true)) {
    exit(0);
}
$test = backup_restore_test(backup_resolve($backup['file']), cron_status_by());
if (!$test['ok']) {
    cron_status_fail('Restore test FAILED: ' . ($test['error'] ?: implode(' ', $test['problems'])));
    fwrite(STDERR, 'Restore test FAILED: ' . ($test['error'] ?: implode("\n  ", $test['problems'])) . "\n");
    exit(1);
}
echo 'Restore test passed: ' . $test['tables'] . ' tables and ' . number_format($test['rows']) . ' rows came back in ' . $test['database'] . ' (' . $test['seconds'] . " s), which was emptied again.\n";
