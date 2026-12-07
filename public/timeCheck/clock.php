<?php

/**
 * The old Face++ clock-in kiosk was retired: ATIERA clocks in with the local Python face service
 * (timeCheck/clockinPython.php, python/face_service), which sends no photo to any outside service.
 * This address stays so old bookmarks and kiosk shortcuts keep working.
 */
require_once dirname(__DIR__, 2) . '/app/Support/audit_request.php'; // audit trail (every entry point)
require_once dirname(__DIR__, 2) . '/app/Support/navigation.php';
$query = $_SERVER['QUERY_STRING'] ?? '';
header('Location: ' . app_url('/timeCheck/clockinPython.php') . ($query !== '' ? '?' . $query : ''), true, 301);
exit;
