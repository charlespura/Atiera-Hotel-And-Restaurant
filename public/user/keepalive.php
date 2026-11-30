<?php
/**
 * "Stay signed in" in the idle warning (assets/js/sidebar.js). Loading bootstrap/app.php is the whole job:
 * it checks the session (signed out → redirect, which fetch() reports as not ok) and resets the
 * inactivity timer (the Super Admin's setting, app/Support/session_timeout.php). POST only, so a link or a prefetch cannot keep a session alive.
 */
require_once __DIR__ . '/../../bootstrap/app.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false]);
    exit;
}
echo json_encode(['success' => true, 'idle_seconds' => hr3_idle_minutes() * 60]);
