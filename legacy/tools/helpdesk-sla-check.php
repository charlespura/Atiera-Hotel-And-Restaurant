<?php

// Schedule every five minutes (Task Scheduler or cron). This script is intentionally CLI-only.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not found.');
}

require_once dirname(__DIR__) . '/bootstrap/paths.php';
require_once APP_ROOT . '/app/System/hr.php';

try {
    $lock = (int) hr_val("SELECT GET_LOCK('atiera_helpdesk_sla_check', 0)");
    if ($lock !== 1) {
        fwrite(STDOUT, "Helpdesk SLA check is already running.\n");
        exit(0);
    }
    $result = (new Atiera\Shared\Helpdesk\SlaService())->check();
    fwrite(STDOUT, sprintf("Helpdesk SLA check complete: %d warning(s), %d breach(es).\n", $result['warnings'], $result['breaches']));
} catch (Throwable $error) {
    fwrite(STDERR, 'Helpdesk SLA check failed: ' . $error->getMessage() . "\n");
    exit(1);
} finally {
    if (isset($lock) && $lock === 1) {
        hr_val("SELECT RELEASE_LOCK('atiera_helpdesk_sla_check')");
    }
}
