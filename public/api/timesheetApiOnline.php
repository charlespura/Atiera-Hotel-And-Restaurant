<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set headers for JSON response
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Include database connection
include __DIR__ . '/../../config/database/main.php';

// Check if connection was successful
if (!isset($conn) || !$conn) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed',
        'data' => null
    ]);
    exit();
}

try {
    // Query to fetch all timesheets
    $query = "SELECT * FROM `timesheet` ORDER BY `period_start` DESC, `created_at` DESC";
    
    // Execute query
    $result = $conn->query($query);
    
    // Check if query was successful
    if (!$result) {
        throw new Exception("Query failed: " . $conn->error);
    }
    
    // Fetch all rows as associative array
    $timesheets = [];
    while ($row = $result->fetch_assoc()) {
        // Convert numeric values to proper types
        $row['total_hours'] = floatval($row['total_hours']);
        $row['break_hours'] = floatval($row['break_hours']);
        $row['overtime_hours'] = floatval($row['overtime_hours']);
        $row['undertime_hours'] = floatval($row['undertime_hours']);
        $row['late_minutes'] = intval($row['late_minutes']);
        $row['break_violation'] = (bool)$row['break_violation'];
        
        $timesheets[] = $row;
    }
    
    // Get total count
    $countQuery = "SELECT COUNT(*) as total FROM `timesheet`";
    $countResult = $conn->query($countQuery);
    $totalCount = $countResult ? $countResult->fetch_assoc()['total'] : count($timesheets);
    
    // Return successful response
    echo json_encode([
        'success' => true,
        'message' => 'Timesheets retrieved successfully',
        'data' => [
            'timesheets' => $timesheets,
            'total' => intval($totalCount),
            'count' => count($timesheets)
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    // Handle errors
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error fetching timesheets: ' . $e->getMessage(),
        'data' => null
    ]);
} finally {
    // Close connection if it exists
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>