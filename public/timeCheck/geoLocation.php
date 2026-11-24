<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
include __DIR__ . '/../../config/database/main.php';

header('Content-Type: application/json');

if (!isset($_POST['lat'], $_POST['lng'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing coordinates']);
    exit;
}

$userLat = floatval($_POST['lat']);
$userLng = floatval($_POST['lng']);

$result = mysqli_query(
    $conn,
    "SELECT latitude, longitude, allowed_radius FROM office_locations"
);

if (!$result || mysqli_num_rows($result) === 0) {
    http_response_code(500);
    echo json_encode(['error' => 'No office locations configured']);
    exit;
}

// Haversine distance formula (meters)
function distance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat/2) * sin($dLat/2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon/2) * sin($dLon/2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

$allowed = false;

while ($office = mysqli_fetch_assoc($result)) {
    $dist = distance(
        $userLat,
        $userLng,
        $office['latitude'],
        $office['longitude']
    );

    if ($dist <= $office['allowed_radius']) {
        $allowed = true;
        break;
    }
}

$_SESSION['geo_allowed'] = $allowed;

if ($allowed) {
    http_response_code(200);
    echo json_encode(['status' => 'allowed']);
} else {
    http_response_code(403);
    echo json_encode(['status' => 'denied', 'message' => 'You are not in the office location']);
}
?>