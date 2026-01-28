<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

if (!isset($_POST['lat'], $_POST['lng'])) {
    http_response_code(400);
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
    exit;
}

// Haversine distance (meters)
function distance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat/2) ** 2 +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon/2) ** 2;

    return $earthRadius * (2 * atan2(sqrt($a), sqrt(1 - $a)));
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
        break; // stop once matched
    }
}

$_SESSION['geo_allowed'] = $allowed;

http_response_code($allowed ? 200 : 403);
