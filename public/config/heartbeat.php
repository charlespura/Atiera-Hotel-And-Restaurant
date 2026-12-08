<?php

require_once dirname(__DIR__, 2) . '/app/System/audit-request.php'; // audit trail
// Preserve the existing endpoint; configuration remains outside the web root.
require dirname(__DIR__, 2) . '/config/heartbeat.php';
