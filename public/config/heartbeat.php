<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
// Preserve the existing endpoint; configuration remains outside the web root.
require dirname(__DIR__, 2) . '/config/heartbeat.php';
