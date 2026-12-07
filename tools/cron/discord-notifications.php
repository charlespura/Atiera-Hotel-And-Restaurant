<?php

/**
 * Discord job (docs/hr3-notifications.md, "Discord job"): sends new notifications as Discord DMs, each once.
 * Run it every minute from the server's cron:
 *   * * * * * php /path/to/AtieraHotelAndRestaurant/tools/cron/discord-notifications.php
 *   php tools/cron/discord-notifications.php --local    (XAMPP localhost settings)
 * The old web address (shared/settings/process-discord-notifications-cron.php) now works only for a signed-in HR administrator.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/Support/system/cron-status.php';
cron_status_begin('discord_notifications'); // last run and result for Settings → Monitoring & maintenance
if (in_array('--local', array_slice($argv, 1), true)) {
    // The database config chooses local settings from the host name.
    $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'localhost';
}
chdir(__DIR__);
echo '[' . date('Y-m-d H:i:s') . "] Discord job\n";
require dirname(__DIR__, 2) . '/public/shared/settings/process-discord-notifications-cron.php';
