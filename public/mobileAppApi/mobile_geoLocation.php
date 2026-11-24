<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
/**
 * Mobile GeoLocation API
 * Verifies if user is within allowed radius of any office location
 * Returns success if location is valid, error otherwise
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';
updateMobileApiHeartbeat('Mobile GeoLocation API', 'success', null, 'mobile_geoLocation.php');

// --------------------
// Include databases
// --------------------
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn; // hr3_maindbhr3

// --------------------
// Get parameters from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;
$latitude = $_GET['latitude'] ?? $_POST['latitude'] ?? null;
$longitude = $_GET['longitude'] ?? $_POST['longitude'] ?? null;
$accuracy = $_GET['accuracy'] ?? $_POST['accuracy'] ?? null; // Optional: GPS accuracy in meters

// Validate required parameters
if (!$userId) {
    echo json_encode([
        'success' => false,
        'error' => 'User ID is required',
        'can_access' => false
    ]);
    exit();
}

if ($latitude === null || $longitude === null) {
    echo json_encode([
        'success' => false,
        'error' => 'Latitude and longitude are required',
        'can_access' => false
    ]);
    exit();
}

// Validate latitude and longitude format
if (!is_numeric($latitude) || !is_numeric($longitude)) {
    echo json_encode([
        'success' => false,
        'error' => 'Invalid latitude or longitude format',
        'can_access' => false
    ]);
    exit();
}

$latitude = floatval($latitude);
$longitude = floatval($longitude);
$accuracy = $accuracy ? floatval($accuracy) : null;

// --------------------
// Fetch all office locations
// --------------------
$locationsQuery = "SELECT id, office_name, latitude, longitude, allowed_radius FROM office_locations WHERE allowed_radius > 0";
$result = $mainConn->query($locationsQuery);

if (!$result) {
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . $mainConn->error,
        'can_access' => false
    ]);
    exit();
}

$locations = [];
while ($row = $result->fetch_assoc()) {
    $locations[] = [
        'id' => intval($row['id']),
        'office_name' => $row['office_name'],
        'latitude' => floatval($row['latitude']),
        'longitude' => floatval($row['longitude']),
        'allowed_radius' => intval($row['allowed_radius'])
    ];
}

if (empty($locations)) {
    echo json_encode([
        'success' => false,
        'error' => 'No office locations configured',
        'can_access' => false
    ]);
    exit();
}

// --------------------
// Function to calculate distance between two coordinates using Haversine formula
// --------------------
function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // Earth's radius in meters
    
    $latFrom = deg2rad($lat1);
    $lonFrom = deg2rad($lon1);
    $latTo = deg2rad($lat2);
    $lonTo = deg2rad($lon2);
    
    $latDelta = $latTo - $latFrom;
    $lonDelta = $lonTo - $lonFrom;
    
    $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
        cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));
    
    return $angle * $earthRadius;
}

// --------------------
// Check if user is within any office location
// --------------------
$nearestLocation = null;
$minDistance = PHP_FLOAT_MAX;
$withinAnyLocation = false;
$locationDetails = [];

foreach ($locations as $location) {
    $distance = calculateDistance(
        $latitude, 
        $longitude, 
        $location['latitude'], 
        $location['longitude']
    );
    
    // Track the nearest location
    if ($distance < $minDistance) {
        $minDistance = $distance;
        $nearestLocation = $location;
    }
    
    // Check if within allowed radius
    if ($distance <= $location['allowed_radius']) {
        $withinAnyLocation = true;
        $locationDetails[] = [
            'office_name' => $location['office_name'],
            'distance' => round($distance, 2),
            'allowed_radius' => $location['allowed_radius'],
            'within_radius' => true
        ];
    } else {
        $locationDetails[] = [
            'office_name' => $location['office_name'],
            'distance' => round($distance, 2),
            'allowed_radius' => $location['allowed_radius'],
            'within_radius' => false
        ];
    }
}

// --------------------
// Log this geolocation check for auditing (optional)
// --------------------
$logQuery = "INSERT INTO geo_location_logs (user_id, latitude, longitude, accuracy, within_radius, nearest_location_id, distance_to_nearest, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
$stmt = $mainConn->prepare($logQuery);
if ($stmt) {
    $withinRadiusInt = $withinAnyLocation ? 1 : 0;
    $nearestId = $nearestLocation ? $nearestLocation['id'] : null;
    $distanceToNearest = $nearestLocation ? calculateDistance(
        $latitude, 
        $longitude, 
        $nearestLocation['latitude'], 
        $nearestLocation['longitude']
    ) : null;
    
    $stmt->bind_param("sdddiid", 
        $userId, 
        $latitude, 
        $longitude, 
        $accuracy, 
        $withinRadiusInt, 
        $nearestId, 
        $distanceToNearest
    );
    $stmt->execute();
    $stmt->close();
}

// --------------------
// Prepare response
// --------------------
if ($withinAnyLocation) {
    // User is within allowed radius - grant access
    echo json_encode([
        'success' => true,
        'message' => 'Location verified successfully',
        'can_access' => true,
        'location_verified' => true,
        'nearest_location' => $nearestLocation ? [
            'office_name' => $nearestLocation['office_name'],
            'distance' => round($minDistance, 2),
            'allowed_radius' => $nearestLocation['allowed_radius']
        ] : null,
        'locations_checked' => $locationDetails,
        'timestamp' => date('Y-m-d H:i:s'),
        'user_id' => $userId
    ]);
} else {
    // User is outside all allowed radii - deny access
    $nearestLocationInfo = $nearestLocation ? 
        "Nearest location: {$nearestLocation['office_name']} is " . round($minDistance, 2) . " meters away (allowed: {$nearestLocation['allowed_radius']} meters)" : 
        "No nearby office locations found";
    
    echo json_encode([
        'success' => false,
        'error' => 'You are outside the allowed geofence area',
        'can_access' => false,
        'location_verified' => false,
        'nearest_location' => $nearestLocation ? [
            'office_name' => $nearestLocation['office_name'],
            'distance' => round($minDistance, 2),
            'allowed_radius' => $nearestLocation['allowed_radius']
        ] : null,
        'locations_checked' => $locationDetails,
        'message' => $nearestLocationInfo,
        'timestamp' => date('Y-m-d H:i:s'),
        'user_id' => $userId
    ]);
}

// Close database connection
$mainConn->close();
?>