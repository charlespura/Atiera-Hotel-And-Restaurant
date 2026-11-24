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

// Function to fetch data from online API
function fetchTimesheetsFromCloud() {
    $apiUrl = 'https://hr3.atierahotelandrestaurant.com/api/timesheetApiOnline.php';
    
    // Initialize cURL
    $ch = curl_init();
    
    // Set cURL options
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Set to true in production
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false); // Set to 2 in production
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    // Add headers if needed
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json'
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    // Execute request
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    
    curl_close($ch);
    
    // Check for errors
    if ($error) {
        throw new Exception("cURL Error: " . $error);
    }
    
    if ($httpCode != 200) {
        throw new Exception("API returned HTTP code: " . $httpCode);
    }
    
    // Decode JSON response
    $data = json_decode($response, true);
    
    // Check if JSON is valid
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Invalid JSON response from API");
    }
    
    return $data;
}

// Function to insert/update timesheets in local database
function syncTimesheetsToLocal($conn, $timesheets) {
    $inserted = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];
    
    // Check if timesheet_id column exists
    $checkColumn = $conn->query("SHOW COLUMNS FROM `timesheet` LIKE 'timesheet_id'");
    if (!$checkColumn || $checkColumn->num_rows == 0) {
        // If timesheet_id doesn't exist, we need to handle differently
        return [
            'success' => false,
            'message' => 'timesheet_id column not found in local table',
            'stats' => ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 1]
        ];
    }
    
    // Prepare INSERT statement with ON DUPLICATE KEY UPDATE
    $stmt = $conn->prepare("
        INSERT INTO `timesheet` (
            timesheet_id, 
            user_id, 
            schedule_id, 
            period_start, 
            period_end, 
            total_hours, 
            break_hours, 
            overtime_hours, 
            undertime_hours, 
            late_minutes, 
            break_violation, 
            status, 
            remarks, 
            sync_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            user_id = VALUES(user_id),
            schedule_id = VALUES(schedule_id),
            period_start = VALUES(period_start),
            period_end = VALUES(period_end),
            total_hours = VALUES(total_hours),
            break_hours = VALUES(break_hours),
            overtime_hours = VALUES(overtime_hours),
            undertime_hours = VALUES(undertime_hours),
            late_minutes = VALUES(late_minutes),
            break_violation = VALUES(break_violation),
            status = VALUES(status),
            remarks = VALUES(remarks),
            updated_at = CURRENT_TIMESTAMP(),
            sync_status = VALUES(sync_status)
    ");
    
    if (!$stmt) {
        throw new Exception("Failed to prepare statement: " . $conn->error);
    }
    
    // Bind parameters
    $stmt->bind_param(
        "sssssddddiisss", 
        $timesheet_id, 
        $user_id, 
        $schedule_id, 
        $period_start, 
        $period_end, 
        $total_hours, 
        $break_hours, 
        $overtime_hours, 
        $undertime_hours, 
        $late_minutes, 
        $break_violation, 
        $status, 
        $remarks, 
        $sync_status
    );
    
    foreach ($timesheets as $index => $timesheet) {
        try {
            // Extract and sanitize data
            $timesheet_id = isset($timesheet['timesheet_id']) ? $timesheet['timesheet_id'] : null;
            $user_id = isset($timesheet['user_id']) ? $timesheet['user_id'] : null;
            $schedule_id = isset($timesheet['schedule_id']) ? $timesheet['schedule_id'] : null;
            $period_start = isset($timesheet['period_start']) ? $timesheet['period_start'] : null;
            $period_end = isset($timesheet['period_end']) ? $timesheet['period_end'] : null;
            $total_hours = isset($timesheet['total_hours']) ? floatval($timesheet['total_hours']) : 0.00;
            $break_hours = isset($timesheet['break_hours']) ? floatval($timesheet['break_hours']) : 0.00;
            $overtime_hours = isset($timesheet['overtime_hours']) ? floatval($timesheet['overtime_hours']) : 0.00;
            $undertime_hours = isset($timesheet['undertime_hours']) ? floatval($timesheet['undertime_hours']) : 0.00;
            $late_minutes = isset($timesheet['late_minutes']) ? intval($timesheet['late_minutes']) : 0;
            $break_violation = isset($timesheet['break_violation']) ? intval($timesheet['break_violation']) : 0;
            $status = isset($timesheet['status']) ? $timesheet['status'] : 'Pending';
            $remarks = isset($timesheet['remarks']) ? $timesheet['remarks'] : null;
            $sync_status = 'synced';
            
            // Validate required fields
            if (!$timesheet_id || !$user_id || !$period_start || !$period_end) {
                $skipped++;
                $errors[] = "Row {$index}: Missing required fields";
                continue;
            }
            
            // Execute the statement
            if ($stmt->execute()) {
                if ($stmt->affected_rows == 1) {
                    $inserted++;
                } elseif ($stmt->affected_rows == 2) {
                    $updated++;
                } else {
                    $skipped++;
                }
            } else {
                $skipped++;
                $errors[] = "Row {$index}: " . $stmt->error;
            }
            
        } catch (Exception $e) {
            $skipped++;
            $errors[] = "Row {$index}: " . $e->getMessage();
        }
    }
    
    $stmt->close();
    
    return [
        'success' => true,
        'stats' => [
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'total_processed' => count($timesheets)
        ],
        'errors' => $errors
    ];
}

try {
    // Step 1: Fetch data from cloud API
    echo "Fetching data from cloud API...\n";
    $cloudData = fetchTimesheetsFromCloud();
    
    // Step 2: Process the data
    // The structure might vary, so let's handle different possible structures
    $timesheets = [];
    
    if (isset($cloudData['data']) && is_array($cloudData['data'])) {
        // If data is nested under 'data' key
        if (isset($cloudData['data']['timesheets'])) {
            $timesheets = $cloudData['data']['timesheets'];
        } else {
            $timesheets = $cloudData['data'];
        }
    } elseif (isset($cloudData['timesheets'])) {
        $timesheets = $cloudData['timesheets'];
    } elseif (is_array($cloudData) && isset($cloudData[0])) {
        $timesheets = $cloudData;
    } else {
        throw new Exception("Unexpected data structure from API");
    }
    
    if (empty($timesheets)) {
        echo json_encode([
            'success' => true,
            'message' => 'No timesheets found in cloud data',
            'data' => [
                'fetched' => 0,
                'synced' => 0,
                'stats' => ['inserted' => 0, 'updated' => 0, 'skipped' => 0]
            ]
        ], JSON_PRETTY_PRINT);
        exit();
    }
    
    echo "Fetched " . count($timesheets) . " timesheets from cloud\n";
    
    // Step 3: Sync to local database
    $syncResult = syncTimesheetsToLocal($conn, $timesheets);
    
    // Step 4: Return response
    echo json_encode([
        'success' => true,
        'message' => 'Sync completed successfully',
        'data' => [
            'fetched' => count($timesheets),
            'synced' => $syncResult['stats']['inserted'] + $syncResult['stats']['updated'],
            'stats' => $syncResult['stats'],
            'errors' => !empty($syncResult['errors']) ? $syncResult['errors'] : 'No errors'
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    // Handle errors
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error syncing timesheets: ' . $e->getMessage(),
        'data' => null
    ], JSON_PRETTY_PRINT);
} finally {
    // Close connection if it exists
    if (isset($conn) && $conn) {
        $conn->close();
    }
}
?>