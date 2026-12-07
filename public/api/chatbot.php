<?php

require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
/**
 * ATIERAbot endpoint: chat messages, answer feedback and confirmation of
 * prepared HR changes. All logic lives in the controller.
 * The older /api/chatbotApi.php?action=chatbot route forwards to the same controller.
 */
require dirname(__DIR__, 2) . '/app/Http/Controllers/Chat/AssistantController.php';
