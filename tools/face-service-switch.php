<?php

/**
 * Asked every few seconds by python/face_service/watch.sh (the helper macOS starts at sign-in, see
 * python/face_service/install-autostart.sh): prints "on" or "off", the ON/OFF switch on Settings → System Health,
 * and records that the helper is alive, so the page can say when it is not installed.
 * Prints "unknown" and exits 1 when the database cannot be reached; the helper then leaves the service as it is.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/Support/system/db.php';
require_once dirname(__DIR__) . '/app/Hr3/TimeCheck/face-service.php';

$db = hr_db_try();
if (!$db) {
    echo "unknown\n";
    exit(1);
}
try {
    hr3_face_helper_check_in($db);
} catch (Throwable $error) {
    fwrite(STDERR, 'face_service_switch: ' . $error->getMessage() . "\n");
}
echo hr3_face_service_enabled($db) ? "on\n" : "off\n";
