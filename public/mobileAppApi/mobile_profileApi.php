
<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);
// Include mobile heartbeat file
// Include mobile heartbeat file
require_once __DIR__ . '/../../config/mobile_heartbeat.php';

// Update heartbeat for this mobile API endpoint with PHP filename
updateMobileApiHeartbeat('Mobile Profile API', 'success', null, 'mobile_profileApi.php');
// Enable CORS for mobile app access
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");
header("Access-Control-Allow-Headers: Content-Type");

// --------------------
// Database configurations
// --------------------
$baseUrl = "http://" . $_SERVER['HTTP_HOST'] . dirname(dirname($_SERVER['PHP_SELF'])) . "/";
$uploadBasePath = dirname(dirname(__FILE__)) . "/";

// --------------------
// Include database connections
// --------------------
include __DIR__ . '/../../config/database/employee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';     // Users DB
$userConn = $conn;

// --------------------
// Get user_id from request
// --------------------
$userId = $_GET['user_id'] ?? $_POST['user_id'] ?? null;

if (!$userId) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'User ID is required',
        'message' => 'Please provide user_id parameter'
    ]);
    exit();
}

// --------------------
// Validate user_id format
// --------------------
if (!preg_match('/^[a-f0-9]{13}$/', $userId)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid User ID format'
    ]);
    exit();
}

// --------------------
// Helper function to get image URL
// --------------------
function getImageUrl($imagePath, $defaultImage = 'default-avatar.png') {
    global $baseUrl, $uploadBasePath;
    
    if (empty($imagePath) || $imagePath === 'NULL') {
        return $baseUrl . 'uploads/' . $defaultImage;
    }
    
    // Check if file exists locally
    $fullPath = $uploadBasePath . $imagePath;
    
    if (file_exists($fullPath) && is_file($fullPath)) {
        // Return full URL for the image
        return $baseUrl . $imagePath;
    }
    
    // Return default if file doesn't exist
    return $baseUrl . 'uploads/' . $defaultImage;
}

// --------------------
// Helper function to fetch related data with prepared statements
// --------------------
function fetchDepartment($conn, $departmentId) {
    if (!$departmentId) return null;
    
    $stmt = $conn->prepare("SELECT department_id, code, name, description FROM departments WHERE department_id = ?");
    $stmt->bind_param("s", $departmentId);
    $stmt->execute();
    $result = $stmt->get_result();
    $department = $result->fetch_assoc();
    $stmt->close();
    
    return $department ?: null;
}

function fetchPosition($conn, $positionId) {
    if (!$positionId) return null;
    
    $stmt = $conn->prepare("SELECT position_id, code, title, grade, default_hours_per_week, department_id FROM positions WHERE position_id = ?");
    $stmt->bind_param("s", $positionId);
    $stmt->execute();
    $result = $stmt->get_result();
    $position = $result->fetch_assoc();
    $stmt->close();
    
    return $position ?: null;
}

function fetchContractType($conn, $contractTypeId) {
    if (!$contractTypeId) return null;
    
    $stmt = $conn->prepare("SELECT contract_type_id, name, description FROM contract_types WHERE contract_type_id = ?");
    $stmt->bind_param("s", $contractTypeId);
    $stmt->execute();
    $result = $stmt->get_result();
    $contract = $result->fetch_assoc();
    $stmt->close();
    
    return $contract ?: null;
}

// --------------------
// Fetch user info from users table
// --------------------
$userQuery = $userConn->prepare("
    SELECT 
        user_id,
        username,
        email,
        reference_image,
        face_token,
        is_active,
        is_system,
        last_login,
        created_at,
        is_verified,
        consent_accepted_at,
        remember_token,
        two_factor_enabled,
        two_factor_secret,
        failed_login_attempts,
        last_failed_login
    FROM users 
    WHERE user_id = ?
");

$userQuery->bind_param("s", $userId);
$userQuery->execute();
$userResult = $userQuery->get_result();
$userData = $userResult->fetch_assoc();
$userQuery->close();

if (!$userData) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => 'User not found',
        'message' => 'No user found with the provided ID'
    ]);
    exit();
}

// Get profile image URL
$profileImageUrl = getImageUrl($userData['reference_image']);

// --------------------
// Fetch employee info from employees table
// --------------------
$employeeQuery = $empConn->prepare("
    SELECT 
        employee_id,
        employee_code,
        first_name,
        middle_name,
        last_name,
        preferred_name,
        dob,
        gender,
        personal_email,
        phone,
        hire_date,
        end_date,
        department_id,
        position_id,
        contract_type_id,
        status,
        salary_currency,
        salary_amount,
        created_at,
        updated_at
    FROM employees 
    WHERE user_id = ?
");

$employeeQuery->bind_param("s", $userId);
$employeeQuery->execute();
$employeeResult = $employeeQuery->get_result();
$employeeData = $employeeResult->fetch_assoc();
$employeeQuery->close();

// --------------------
// Initialize response structure
// --------------------
$response = [
    'success' => true,
    'user' => [
        'user_id' => $userData['user_id'],
        'username' => $userData['username'],
        'email' => $userData['email'],
        'profile_image' => [
            'path' => $userData['reference_image'],
            'url' => $profileImageUrl,
            'exists' => file_exists($uploadBasePath . ($userData['reference_image'] ?: ''))
        ],
        'face_token' => $userData['face_token'],
        'is_active' => (bool)$userData['is_active'],
        'is_system_user' => (bool)$userData['is_system'],
        'last_login' => $userData['last_login'],
        'account_created' => $userData['created_at'],
        'is_verified' => (bool)$userData['is_verified'],
        'consent_accepted' => $userData['consent_accepted_at'],
        'two_factor_enabled' => (bool)$userData['two_factor_enabled'],
        'failed_login_attempts' => (int)$userData['failed_login_attempts'],
        'last_failed_login' => $userData['last_failed_login']
    ],
    'employee' => null,
    'employment_details' => null,
    'summary' => [
        'has_employee_record' => false,
        'is_active_employee' => false,
        'is_currently_employed' => false,
        'has_profile_image' => !empty($userData['reference_image'])
    ]
];

// --------------------
// If employee exists, fetch all related data
// --------------------
if ($employeeData) {
    // Prepare names
    $fullName = trim($employeeData['first_name'] . ' ' . 
                   ($employeeData['middle_name'] ? $employeeData['middle_name'] . ' ' : '') . 
                   $employeeData['last_name']);
    
    $displayName = $employeeData['preferred_name'] ?: $employeeData['first_name'];
    
    // Fetch related data
    $department = fetchDepartment($empConn, $employeeData['department_id']);
    $position = fetchPosition($empConn, $employeeData['position_id']);
    $contractType = fetchContractType($empConn, $employeeData['contract_type_id']);
    
    // Calculate employment status
    $isCurrentlyEmployed = false;
    if ($employeeData['hire_date']) {
        $hireDate = strtotime($employeeData['hire_date']);
        $endDate = $employeeData['end_date'] ? strtotime($employeeData['end_date']) : null;
        $currentTime = time();
        
        $isCurrentlyEmployed = ($hireDate <= $currentTime) && 
                              (!$endDate || $endDate > $currentTime);
    }
    
    // Build employee response
    $response['employee'] = [
        'employee_id' => $employeeData['employee_id'],
        'employee_code' => $employeeData['employee_code'],
        'first_name' => $employeeData['first_name'],
        'middle_name' => $employeeData['middle_name'],
        'last_name' => $employeeData['last_name'],
        'preferred_name' => $employeeData['preferred_name'],
        'full_name' => $fullName,
        'display_name' => $displayName,
        'date_of_birth' => $employeeData['dob'],
        'gender' => $employeeData['gender'],
        'personal_email' => $employeeData['personal_email'],
        'phone' => $employeeData['phone'],
        'contact_info' => [
            'email' => $employeeData['personal_email'] ?: $userData['email'],
            'phone' => $employeeData['phone'],
            'work_email' => $userData['email']
        ]
    ];
    
    // Build employment details
    $response['employment_details'] = [
        'hire_date' => $employeeData['hire_date'],
        'end_date' => $employeeData['end_date'],
        'status' => (int)$employeeData['status'],
        'status_text' => $employeeData['status'] == 1 ? 'Active' : 'Inactive',
        'salary' => [
            'currency' => $employeeData['salary_currency'] ?: 'PHP',
            'amount' => (float)$employeeData['salary_amount'],
            'formatted' => ($employeeData['salary_currency'] ?: 'PHP') . ' ' . 
                          number_format($employeeData['salary_amount'], 2)
        ],
        'record_created' => $employeeData['created_at'],
        'last_updated' => $employeeData['updated_at']
    ];
    
    // Add department details if exists
    if ($department) {
        $response['employment_details']['department'] = [
            'department_id' => $department['department_id'],
            'code' => $department['code'],
            'name' => $department['name'],
            'description' => $department['description']
        ];
    } else {
        $response['employment_details']['department'] = null;
    }
    
    // Add position details if exists
    if ($position) {
        $response['employment_details']['position'] = [
            'position_id' => $position['position_id'],
            'code' => $position['code'],
            'title' => $position['title'],
            'grade' => $position['grade'],
            'default_hours_per_week' => (float)$position['default_hours_per_week'],
            'department_id' => $position['department_id']
        ];
        
        // If position has different department than employee, fetch it
        if ($position['department_id'] && $position['department_id'] !== $employeeData['department_id']) {
            $positionDepartment = fetchDepartment($empConn, $position['department_id']);
            if ($positionDepartment) {
                $response['employment_details']['position']['department'] = [
                    'department_id' => $positionDepartment['department_id'],
                    'code' => $positionDepartment['code'],
                    'name' => $positionDepartment['name']
                ];
            }
        }
    } else {
        $response['employment_details']['position'] = null;
    }
    
    // Add contract type details if exists
    if ($contractType) {
        $response['employment_details']['contract_type'] = [
            'contract_type_id' => $contractType['contract_type_id'],
            'name' => $contractType['name'],
            'description' => $contractType['description']
        ];
    } else {
        $response['employment_details']['contract_type'] = null;
    }
    
    // Update summary
    $response['summary']['has_employee_record'] = true;
    $response['summary']['is_active_employee'] = $employeeData['status'] == 1;
    $response['summary']['is_currently_employed'] = $isCurrentlyEmployed;
    
    // Calculate age if DOB exists
    if ($employeeData['dob']) {
        $dob = new DateTime($employeeData['dob']);
        $today = new DateTime();
        $age = $dob->diff($today)->y;
        $response['employee']['age'] = $age;
    }
    
    // Calculate tenure if hire date exists
    if ($employeeData['hire_date']) {
        $hireDate = new DateTime($employeeData['hire_date']);
        $today = new DateTime();
        $tenure = $hireDate->diff($today);
        
        $response['employment_details']['tenure'] = [
            'years' => $tenure->y,
            'months' => $tenure->m,
            'days' => $tenure->d,
            'total_months' => ($tenure->y * 12) + $tenure->m,
            'formatted' => $tenure->y . ' years, ' . $tenure->m . ' months'
        ];
    }
}

// --------------------
// Close database connections
// --------------------
if ($empConn) $empConn->close();
if ($userConn) $userConn->close();

// --------------------
// Return JSON response
// --------------------
echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);