<?php

/**
 * Lost & Found hold dates (app/Core1/Hotel/LostFoundService.php): every item still in storage whose hold date has
 * passed (180 days after it was found, perishables 1 day; erp_settings lostfound_hold_days and
 * lostfound_perishable_days) is proposed for disposal. The approvers (lostfound.dispose) see it in their bell and in
 * My approvals, and decide the method with a witness, or keep it 30 more days. Items matched to an owner are not
 * touched: the desk is already giving them back.
 *
 * Run once a day, in the morning (database settings from .env, as for every page):
 *   php tools/cron/lost-found-expiry.php
 *   php tools/cron/lost-found-expiry.php --dry-run    only list what would be proposed
 */
if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/System/cron-status.php';
cron_status_begin('lost_found_expiry'); // last run and result for Settings → Monitoring & maintenance
$dryRun = in_array('--dry-run', array_slice($argv ?? [], 1), true);
require_once dirname(__DIR__, 2) . '/app/System/hr.php';
require_once APP_ROOT . '/app/Core1/core1.php';

$lostFound = new Atiera\Core1\Hotel\LostFoundService();
$proposed = 0;
foreach ($lostFound->expired() as $row) {
    echo ($dryRun ? '[dry-run] ' : '') . "{$row['tag_no']}: {$row['category']} · " . mb_strimwidth($row['description'], 0, 60, '…') . "\n";
    if ($dryRun) {
        continue;
    }
    try {
        $lostFound->proposeDisposal($lostFound->find($row['item_id']), null, '');
        $proposed++;
    } catch (Atiera\Exceptions\ValidationException $error) {
        echo "  skipped: {$error->getMessage()}\n"; // changed while the job ran
    }
}
echo ($dryRun ? 'Dry run: ' : '') . "$proposed unclaimed item(s) proposed for disposal.\n";
