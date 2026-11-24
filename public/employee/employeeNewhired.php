<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
/**
 * Sync HR1 Onboarding API employees to HR3 DB (Insert Only New Employees)
 * Auto-creates missing departments, positions, and contract types
 * Robust FK handling to avoid foreign key errors
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Include employee DB connection
include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;

// HR1 API endpoint
$apiUrl = "https://hr1.atierahotelandrestaurant.com/api/api_onboarding.php?endpoint=employees";

// ----------------------
// Fetch API data
// ----------------------
function fetchApi($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        die("cURL error: " . curl_error($ch));
    }

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($httpCode !== 200) {
        die("API request failed with HTTP code $httpCode");
    }

    curl_close($ch);

    $data = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        die("Invalid JSON from API: " . json_last_error_msg());
    }

    return $data;
}

$employees = fetchApi($apiUrl);
if (empty($employees)) {
    die("No employees returned from API");
}

// ----------------------
// Helper functions
// ----------------------
function getDepartmentId($empConn, $deptName) {
    $deptName = trim($deptName);
    if (empty($deptName)) return null;

    $stmt = $empConn->prepare("SELECT department_id FROM departments WHERE TRIM(name)=? LIMIT 1");
    $stmt->bind_param("s", $deptName);
    $stmt->execute();
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found) {
        $id = uniqid();
        $code = "DEPT" . rand(100,999);
        $stmt2 = $empConn->prepare("INSERT INTO departments (department_id, code, name) VALUES (?, ?, ?)");
        $stmt2->bind_param("sss", $id, $code, $deptName);
        if (!$stmt2->execute()) {
            die("Failed to create department '$deptName': " . $stmt2->error);
        }
        $stmt2->close();
        echo "Created department: $deptName\n";
    }

    return $id;
}

function getPositionId($empConn, $title) {
    $title = trim($title);
    if (empty($title)) return null;

    $stmt = $empConn->prepare("SELECT position_id FROM positions WHERE TRIM(title)=? LIMIT 1");
    $stmt->bind_param("s", $title);
    $stmt->execute();
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();

    if (!$found) {
        $id = uniqid();
        $code = "POS" . rand(100,999);
        $stmt2 = $empConn->prepare("INSERT INTO positions (position_id, code, title) VALUES (?, ?, ?)");
        $stmt2->bind_param("sss", $id, $code, $title);
        if (!$stmt2->execute()) {
            die("Failed to create position '$title': " . $stmt2->error);
        }
        $stmt2->close();
        echo "Created position: $title\n";
    }

    return $id;
}

function getContractTypeId($empConn, $typeName = 'Permanent') {
    $typeName = trim($typeName);
    if (empty($typeName)) $typeName = 'Permanent';

    // Check existing
    $stmt = $empConn->prepare("SELECT contract_type_id FROM contract_types WHERE TRIM(name)=? LIMIT 1");
    $stmt->bind_param("s", $typeName);
    $stmt->execute();
    $stmt->bind_result($id);
    $found = $stmt->fetch();
    $stmt->close();

    if ($found && !empty($id)) return $id;

    // Insert if not found
    $id = uniqid(); // generate UUID-like
    $stmt2 = $empConn->prepare("INSERT INTO contract_types (contract_type_id, name, description) VALUES (?, ?, ?)");
    $stmt2->bind_param("sss", $id, $typeName, $typeName);
    if (!$stmt2->execute()) {
        // If duplicate (race), fetch again
        $stmt3 = $empConn->prepare("SELECT contract_type_id FROM contract_types WHERE TRIM(name)=? LIMIT 1");
        $stmt3->bind_param("s", $typeName);
        $stmt3->execute();
        $stmt3->bind_result($id);
        $stmt3->fetch();
        $stmt3->close();
    }
    $stmt2->close();

    // Final check
    $stmt4 = $empConn->prepare("SELECT contract_type_id FROM contract_types WHERE contract_type_id=? LIMIT 1");
    $stmt4->bind_param("s", $id);
    $stmt4->execute();
    $stmt4->store_result();
    if ($stmt4->num_rows === 0) die("Contract type '$typeName' was not inserted properly!");
    $stmt4->close();

    return $id;
}


function employeeExists($empConn, $email) {
    $email = trim($email);
    if (empty($email)) return false;

    $stmt = $empConn->prepare("SELECT 1 FROM employees WHERE personal_email=? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    $exists = $stmt->num_rows > 0;
    $stmt->close();
    return $exists;
}

// ----------------------
// Insert employees
// ----------------------
foreach ($employees as $emp) {
    $email = trim($emp['Email'] ?? '');
    if (empty($email)) {
        echo "Skipping employee with missing email.\n";
        continue;
    }

    if (employeeExists($empConn, $email)) {
        echo "Employee {$emp['First_Name']} {$emp['Last_Name']} already exists, skipping.\n";
        continue;
    }

    // Required fields
    $employee_id   = uniqid();
    $employee_code = "EMP" . rand(1000, 9999);
    $first_name    = $emp['First_Name'] ?? '';
    $last_name     = $emp['Last_Name'] ?? '';
    $hire_date     = $emp['Date_Hired'] ?? date('Y-m-d');
    $status        = ($emp['Employment_Status'] ?? '') === 'Active' ? 1 : 2;

    // Foreign keys
    $department_id    = getDepartmentId($empConn, $emp['Department'] ?? '');
    $position_id      = getPositionId($empConn, $emp['Position'] ?? '');
    $contract_type_id = getContractTypeId($empConn, $emp['Contract_Type'] ?? 'Permanent');

    if (!$department_id || !$position_id || !$contract_type_id) {
        echo "Skipping {$first_name} {$last_name}: missing FK (department, position, or contract type).\n";
        continue;
    }

    $salary_currency = 'PHP';
    $salary_amount   = 0.00;

    $stmt = $empConn->prepare("
        INSERT INTO employees (
            employee_id, employee_code, first_name, last_name, personal_email,
            hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "ssssssssissd",
        $employee_id, $employee_code, $first_name, $last_name, $email,
        $hire_date, $department_id, $position_id, $contract_type_id, $status, $salary_currency, $salary_amount
    );

    if (!$stmt->execute()) {
        echo "Error inserting $first_name $last_name: " . $stmt->error . "\n";
    } else {
        echo "Inserted $first_name $last_name\n";
    }

    $stmt->close();
}

echo "Sync complete.\n";
?>
