<?php

/**
 * Escalation of approvals that wait too long (app/Shared/Approvals/approvals.php).
 * Every request waiting more than approval_escalation_days (default 3) is sent to the people who approve
 * that kind of request company-wide (scope "all"), so it does not stall when the department approver is away
 * or has no backup. Each item is escalated once; it shows in their bell and in My approvals.
 *
 * Run once a day, in the morning (database settings from .env, as for every page):
 *   php tools/cron/approval-escalations.php
 *   php tools/cron/approval-escalations.php --dry-run    only list what would be escalated
 */
if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/Support/system/cron-status.php';
cron_status_begin('approval_escalations'); // last run and result for Settings → Monitoring & maintenance
$dryRun = in_array('--dry-run', array_slice($argv, 1), true);
require_once dirname(__DIR__, 2) . '/app/Shared/Approvals/approvals.php';

$days = approvals_escalation_days();
$sent = 0;
$items = 0;
foreach (approval_sources() as $key => [$label, $permission, $source, $sql]) {
    try {
        $late = hr_all("SELECT q.* FROM ($sql) q WHERE q.since < NOW() - INTERVAL ? DAY ORDER BY q.since LIMIT 500", [$days]);
    } catch (Throwable $error) {
        continue; // module not installed on this database
    }
    foreach ($late as $item) {
        $items++;
        $age = approvals_age($item['since']);
        $line = sprintf('%s: %s · %s has waited %d days.', $label, $item['who'] ?? '—', $item['what'] ?? '', $age);
        echo ($dryRun ? '[dry-run] ' : '') . $line . "\n";
        if (!$dryRun) {
            $sent += hr_notify_permission(
                $permission,
                $item['department_id'],
                'approval_escalations',
                mb_substr($key . ':' . $item['id'], 0, 100),
                'Waiting ' . $age . ' days: ' . strtolower($label),
                $line . ' The usual approver has not decided it. Open My approvals.',
                ['scope' => 'all', 'once' => true]
            );
        }
    }
}
echo "$items request(s) waiting more than $days days" . ($dryRun ? '' : "; $sent notification(s) sent") . ".\n";
