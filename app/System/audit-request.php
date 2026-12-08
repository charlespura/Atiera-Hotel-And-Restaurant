<?php

/**
 * One line for endpoints that do not load bootstrap/app.php (APIs, AJAX, sign-in flows):
 *  - ends a session that passed the Super Admin's idle timeout (app/System/session-timeout.php), first, so an
 *    endpoint never runs for a timed-out session;
 *  - refuses a change request from a signed-in session that has no valid form token (app/System/csrf-guard.php);
 *  - records any change this request makes in the audit trail (app/System/audit.php).
 */
require_once __DIR__ . '/session-timeout.php';
app_idle_check_endpoint();
require_once __DIR__ . '/csrf-guard.php';
app_csrf_guard();
require_once __DIR__ . '/audit.php';
app_audit_watch_request();
