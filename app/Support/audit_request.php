<?php
/**
 * One line for endpoints that do not load bootstrap/app.php (APIs, AJAX, sign-in flows):
 *  - refuses a change request from a signed-in session that has no valid form token (app/Support/csrf_guard.php);
 *  - records any change this request makes in the audit trail (app/Support/audit.php).
 */
require_once __DIR__ . '/csrf_guard.php';
hr3_csrf_guard();
require_once __DIR__ . '/audit.php';
hr3_audit_watch_request();
