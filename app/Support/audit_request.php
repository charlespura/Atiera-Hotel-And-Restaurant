<?php
/**
 * One line for endpoints that do not load bootstrap/app.php (APIs, AJAX, sign-in flows):
 *  - ends a session that passed the Super Admin's idle timeout (app/Support/session_timeout.php), first, so an
 *    endpoint never runs for a timed-out session;
 *  - refuses a change request from a signed-in session that has no valid form token (app/Support/csrf_guard.php);
 *  - records any change this request makes in the audit trail (app/Support/audit.php).
 */
require_once __DIR__ . '/session_timeout.php';
hr3_idle_check_endpoint();
require_once __DIR__ . '/csrf_guard.php';
hr3_csrf_guard();
require_once __DIR__ . '/audit.php';
hr3_audit_watch_request();
