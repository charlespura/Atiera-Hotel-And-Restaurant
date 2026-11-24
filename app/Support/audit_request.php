<?php
/**
 * One line for endpoints that do not load bootstrap/app.php (APIs, mobile API, AJAX,
 * sign-in flows): records any change this request makes in the audit trail.
 * See app/Support/audit.php.
 */
require_once __DIR__ . '/audit.php';
hr3_audit_watch_request();
