<?php
// mobile_Geofencing.php
// API endpoint for mobile app geolocation verification
// This should be called before allowing clock in/out

// Allow cross-origin requests from mobile app
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

// Handle preflight OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed. Use POST.'
    ]);
    exit;
}

// Include database connection
include __DIR__ . '/../dbconnection/mainDb.php';

// Get JSON input from mobile app
$input = json_decode(file_get_contents('php://input'), true);

// If JSON parsing fails, try regular POST parameters
if (!$input) {
    $input = $_POST;
}

// Log received data for debugging
error_log("GeoLocation request received: " . print_r($input, true));

// Validate required parameters
if (!isset($input['lat']) || !isset($input['lng'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Missing coordinates. Please provide lat and lng parameters.'
    ]);
    exit;
}

// Get parameters with validation
$userLat = floatval($input['lat']);
$userLng = floatval($input['lng']);
$userId = isset($input['user_id']) ? intval($input['user_id']) : null;
$action = isset($input['action']) ? $input['action'] : 'verify';
$accuracy = isset($input['accuracy']) ? floatval($input['accuracy']) : null;

// Validate coordinates format
if ($userLat < -90 || $userLat > 90 || $userLng < -180 || $userLng > 180) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid coordinates format'
    ]);
    exit;
}

// Optional: Validate user authentication token
$token = isset($input['token']) ? $input['token'] : '';
$userData = null;

if ($userId && !empty($token)) {
    $token = mysqli_real_escape_string($conn, $token);
    $userCheck = mysqli_query($conn, 
        "SELECT id, employee_id, full_name FROM users 
         WHERE id = $userId AND api_token = '$token' AND status = 'active'"
    );
    
    if (!$userCheck || mysqli_num_rows($userCheck) === 0) {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'error' => 'Invalid authentication'
        ]);
        exit;
    }
    
    $userData = mysqli_fetch_assoc($userCheck);
}

// Fetch all active office locations
$result = mysqli_query($conn, 
    "SELECT id, office_name, latitude, longitude, allowed_radius, address 
     FROM office_locations 
     WHERE status = 1 OR status IS NULL"
);

if (!$result) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Database error: ' . mysqli_error($conn)
    ]);
    exit;
}

if (mysqli_num_rows($result) === 0) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => 'No office locations configured in the system'
    ]);
    exit;
}

// Haversine distance formula
function calculateDistance($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    
    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

$isAllowed = false;
$nearestOffice = null;
$minDistance = PHP_FLOAT_MAX;
$matchingOffices = [];

while ($office = mysqli_fetch_assoc($result)) {
    $officeLat = floatval($office['latitude']);
    $officeLng = floatval($office['longitude']);
    $allowedRadius = floatval($office['allowed_radius']);
    
    $distance = calculateDistance($userLat, $userLng, $officeLat, $officeLng);
    
    // Apply accuracy buffer
    $effectiveRadius = $allowedRadius;
    if ($accuracy !== null && $accuracy > 0) {
        $effectiveRadius = $allowedRadius + ($accuracy * 0.5);
    }
    
    if ($distance < $minDistance) {
        $minDistance = $distance;
        $nearestOffice = [
            'id' => $office['id'],
            'name' => $office['office_name'],
            'distance' => round($distance, 2),
            'allowed_radius' => $allowedRadius,
            'address' => $office['address'] ?? ''
        ];
    }
    
    if ($distance <= $effectiveRadius) {
        $isAllowed = true;
        $matchingOffices[] = [
            'id' => $office['id'],
            'name' => $office['office_name'],
            'distance' => round($distance, 2),
            'allowed_radius' => $allowedRadius,
            'address' => $office['address'] ?? ''
        ];
    }
}

date_default_timezone_set('Asia/Manila');
$currentTime = date('Y-m-d H:i:s');
$currentTimestamp = time();

$response = [
    'success' => true,
    'allowed' => $isAllowed,
    'status' => $isAllowed ? 'approved' : 'denied',
    'timestamp' => $currentTimestamp,
    'server_time' => $currentTime,
    'user_location' => [
        'latitude' => $userLat,
        'longitude' => $userLng,
        'accuracy' => $accuracy
    ]
];

if ($isAllowed) {
    $response['message'] = 'Location verified. You can proceed with ' . $action . '.';
    $response['accessible_offices'] = $matchingOffices;
    
    if (count($matchingOffices) === 1) {
        $response['primary_office'] = $matchingOffices[0];
    }
    
    http_response_code(200);
    
    if ($userId && $userData) {
        $officeId = $matchingOffices[0]['id'] ?? null;
        $logLat = mysqli_real_escape_string($conn, $userLat);
        $logLng = mysqli_real_escape_string($conn, $userLng);
        $logAction = mysqli_real_escape_string($conn, $action);
        
        mysqli_query($conn, 
            "INSERT INTO geolocation_logs 
             (user_id, employee_id, full_name, latitude, longitude, office_id, action, status, created_at) 
             VALUES 
             ($userId, '{$userData['employee_id']}', '{$userData['full_name']}', 
              '$logLat', '$logLng', " . ($officeId ?: 'NULL') . ", 
              '$logAction', 'approved', NOW())"
        );
    }
    
} else {
    $response['message'] = 'You are not within any office location. ' . ucfirst($action) . ' denied.';
    
    if ($nearestOffice) {
        $distanceOutside = round($minDistance - $nearestOffice['allowed_radius'], 2);
        $response['nearest_office'] = $nearestOffice;
        $response['nearest_office']['distance_outside'] = $distanceOutside;
        
        $bearing = calculateBearing($userLat, $userLng, 
            $nearestOffice['lat'] ?? $officeLat, 
            $nearestOffice['lng'] ?? $officeLng);
        $response['direction_hint'] = getDirectionText($bearing);
        
        $response['suggestion'] = 'Move closer to ' . $nearestOffice['name'] . 
                                  ' (you are ' . $distanceOutside . 
                                  ' meters outside the allowed radius)';
    }
    
    http_response_code(403);
    
    if ($userId && $userData) {
        $logLat = mysqli_real_escape_string($conn, $userLat);
        $logLng = mysqli_real_escape_string($conn, $userLng);
        $logAction = mysqli_real_escape_string($conn, $action);
        
        mysqli_query($conn, 
            "INSERT INTO geolocation_logs 
             (user_id, employee_id, full_name, latitude, longitude, action, status, created_at) 
             VALUES 
             ($userId, '{$userData['employee_id']}', '{$userData['full_name']}', 
              '$logLat', '$logLng', '$logAction', 'denied', NOW())"
        );
    }
}

echo json_encode($response);
exit;

function calculateBearing($lat1, $lon1, $lat2, $lon2) {
    $dLon = deg2rad($lon2 - $lon1);
    $lat1 = deg2rad($lat1);
    $lat2 = deg2rad($lat2);
    
    $y = sin($dLon) * cos($lat2);
    $x = cos($lat1) * sin($lat2) - sin($lat1) * cos($lat2) * cos($dLon);
    $bearing = rad2deg(atan2($y, $x));
    
    return fmod(($bearing + 360), 360);
}

function getDirectionText($bearing) {
    $directions = ['North', 'Northeast', 'East', 'Southeast', 'South', 'Southwest', 'West', 'Northwest'];
    return $directions[round($bearing / 45) % 8];
}
?>