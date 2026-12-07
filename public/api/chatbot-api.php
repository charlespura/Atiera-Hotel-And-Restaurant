<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/system/navigation.php';

/**
 * Older route for the chat widget. The widget now calls /api/chatbot.php; this keeps old links and clients working
 * by sending the same two actions to the same controller (sign-in, form token and RBAC checks included).
 *
 * Until 2026-11-29 this file was also the retired mobile app's "Unified Mobile API": about 40 actions (approve
 * leave, pay claims, save schedules, …) that trusted a user_id sent in the request, with no sign-in. They were
 * removed with the mobile app (docs/login-security.md); every one of them exists in the web app with its own checks.
 */
if (in_array($_GET['action'] ?? '', ['chatbot', 'confirm_hr_action'], true) || in_array($_POST['action'] ?? '', ['chatbot', 'confirm_hr_action'], true)) {
    require dirname(__DIR__) . '/../app/Http/Controllers/Chat/AssistantController.php';
    exit;
}

http_response_code(410);
header('Content-Type: application/json');
echo json_encode(['success' => false, 'error' => 'This API was retired with the mobile app. Use the ATIERA web app.']);
