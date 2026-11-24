<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// Preserve the existing endpoint; configuration remains outside the web root.
require dirname(__DIR__, 2) . '/config/mobile_heartbeat.php';
