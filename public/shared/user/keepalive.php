<?php

/**
 * "Stay signed in" in the idle warning, and the activity ping (assets/js/sidebar.js). Loading bootstrap/app.php is
 * the whole job: it checks the session (signed out → redirect, which fetch() reports as not ok) and resets the
 * inactivity timer (the Super Admin's setting, app/Support/system/session-timeout.php). The reply carries this person's
 * current limit, so open tabs follow a changed setting. POST only, checked before the bootstrap touches the session,
 * so a link or a prefetch cannot keep a session alive.
 */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(['success' => false]);
    exit;
}
require_once __DIR__ . '/../../../bootstrap/app.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['success' => true, 'idle_seconds' => app_idle_minutes() * 60]);
