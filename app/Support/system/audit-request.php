<?php

/**
 * One line for endpoints that do not load bootstrap/app.php (APIs, AJAX, sign-in flows):
 *  - ends a session that passed the Super Admin's idle timeout (app/Support/system/session-timeout.php), first, so an
 *    endpoint never runs for a timed-out session;
 *  - refuses a change request from a signed-in session that has no valid form token (app/Support/system/csrf-guard.php);
 *  - records any change this request makes in the audit trail (app/Support/system/audit.php).
 */
require_once dirname(__DIR__) . '/system/session-timeout.php';
app_idle_check_endpoint();
require_once dirname(__DIR__) . '/system/csrf-guard.php';
app_csrf_guard();
require_once dirname(__DIR__) . '/system/audit.php';
app_audit_watch_request();
