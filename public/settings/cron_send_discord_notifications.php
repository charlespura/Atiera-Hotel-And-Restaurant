<?php

require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
/**
 * Old name of the Discord notification job, kept so an existing cron entry keeps working.
 * Its own copy had an empty send function, so it never delivered a message (it only logged failures).
 * There is now one Discord job: process_discord_notifications_cron.php.
 */
require __DIR__ . '/process_discord_notifications_cron.php';
