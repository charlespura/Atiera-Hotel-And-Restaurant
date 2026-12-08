<?php

/**
 * Location step of the clock-in kiosk (app/Hr3/TimeCheck/kiosk.php). The browser sends its position and its accuracy;
 * it is accepted inside an office radius when the accuracy is believable, and stays valid for KIOSK_GEO_MINUTES
 * (not the whole browser session). Registered kiosks and the office network are checked by verify-python.php too.
 */
require_once __DIR__ . '/../../../app/Support/system/audit-request.php'; // audit trail
session_start();
require_once dirname(__DIR__, 3) . '/app/Hr3/TimeCheck/kiosk.php';

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['lat'], $_POST['lng']) || !is_numeric($_POST['lat']) || !is_numeric($_POST['lng'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing coordinates']);
    exit;
}

// At most 10 location checks per 10 minutes from one browser session.
$tries = array_values(array_filter((array) ($_SESSION['geo_tries'] ?? []), static fn ($at) => is_int($at) && $at > time() - 600));
if (count($tries) >= 10) {
    http_response_code(429);
    echo json_encode(['status' => 'denied', 'message' => 'Too many location checks. Please wait a few minutes.']);
    exit;
}
$tries[] = time();
$_SESSION['geo_tries'] = $tries;

$userLat = (float) $_POST['lat'];
$userLng = (float) $_POST['lng'];
$accuracy = isset($_POST['accuracy']) && is_numeric($_POST['accuracy']) ? (float) $_POST['accuracy'] : null;

/** Haversine distance in meters. */
function geo_distance(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
    return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

$offices = hr_all('SELECT id, latitude, longitude, allowed_radius FROM office_locations');
if (!$offices) {
    http_response_code(500);
    echo json_encode(['error' => 'No office locations configured']);
    exit;
}

// A registered kiosk may only be used at its own office (when one is set).
$kiosk = kiosk_current();
$allowed = false;
$reason = 'You are not in the office location';
foreach ($offices as $office) {
    if ($kiosk && !empty($kiosk['office_location_id']) && (int) $kiosk['office_location_id'] !== (int) $office['id']) {
        continue;
    }
    $radius = (float) $office['allowed_radius'];
    if (geo_distance($userLat, $userLng, (float) $office['latitude'], (float) $office['longitude']) > $radius) {
        continue;
    }
    // A position this unsure could be anywhere around the office: not good enough to clock in.
    if ($accuracy === null || $accuracy <= 0 || $accuracy > max(100.0, $radius * 2)) {
        $reason = 'The location is not precise enough. Turn on precise location (GPS or Wi-Fi) and try again.';
        continue;
    }
    $allowed = true;
    break;
}

$_SESSION['geo_allowed'] = $allowed;
$_SESSION['geo_checked_at'] = $allowed ? time() : 0;

if ($allowed) {
    http_response_code(200);
    echo json_encode(['status' => 'allowed']);
} else {
    http_response_code(403);
    echo json_encode(['status' => 'denied', 'message' => $reason]);
}
