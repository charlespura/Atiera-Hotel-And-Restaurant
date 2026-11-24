<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/../../app/Support/employee_sync.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your session has expired. Please sign in again.']);
    exit;
}
session_write_close();

// Keep notices and legacy connection output out of the JSON response.
ob_start();
set_error_handler(static function ($severity, $message, $file, $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$inserted = 0;
$skipped = 0;
$conn = null;

try {
    $apiUrl = 'https://hr1.atierahotelandrestaurant.com/api/hr4_api.php';
    $employees = hr3_fetch_employee_feed($apiUrl);

    // Strict mysqli errors are caught below, including connection failures.
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require __DIR__ . '/../../config/database/employee.php';
    ini_set('display_errors', 0);

    foreach ($employees as $emp) {
        $employeeCode = mysqli_real_escape_string($conn, $emp['employee_id']);

        // Skip existing employee
        $sql = "SELECT employee_id FROM employees WHERE employee_code = '$employeeCode'";
        $result = mysqli_query($conn, $sql);
        if (mysqli_num_rows($result) > 0) {
            $skipped++;
            continue;
        }

        // ------------------ Department ------------------
        $departmentName = mysqli_real_escape_string($conn, trim($emp['department_name']));
        $departmentId = mysqli_real_escape_string($conn, (string) $emp['department_id']);

        // First check if department with this ID exists
        $result = mysqli_query($conn, "SELECT department_id FROM departments WHERE department_id = '$departmentId'");
        if (mysqli_num_rows($result) == 0) {
            // Check if department with same name exists (case-insensitive)
            $checkNameSql = "SELECT department_id, code FROM departments WHERE LOWER(TRIM(name)) = LOWER('$departmentName')";
            $nameCheck = mysqli_query($conn, $checkNameSql);

            if (mysqli_num_rows($nameCheck) > 0) {
                // Department exists with same name, use that ID
                $existingDept = mysqli_fetch_assoc($nameCheck);
                $departmentId = $existingDept['department_id'];
            } else {
                // Generate unique department code
                $code = strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $departmentName), 0, 4));
                if (empty($code)) $code = 'DEPT';

                $originalCode = $code;
                $counter = 1;
                while (mysqli_num_rows(mysqli_query($conn, "SELECT department_id FROM departments WHERE code='$code'")) > 0) {
                    $code = $originalCode . $counter;
                    $counter++;
                }
                mysqli_query($conn, "INSERT INTO departments (department_id, code, name) VALUES ('$departmentId', '$code', '$departmentName')");
            }
        }

        // ------------------ Position ------------------
        $positionTitle = mysqli_real_escape_string($conn, trim($emp['employment_details']['job_title']));

        // First check if position exists with exact title in this department
        $result = mysqli_query($conn, "SELECT position_id FROM positions WHERE LOWER(TRIM(title)) = LOWER('$positionTitle') AND department_id = '$departmentId'");
        if ($row = mysqli_fetch_assoc($result)) {
            $positionId = $row['position_id'];
        } else {
            // Check if position exists with similar title in this department (case-insensitive)
            $similarSql = "SELECT position_id FROM positions WHERE LOWER(TRIM(title)) LIKE LOWER('%$positionTitle%') AND department_id = '$departmentId'";
            $similarResult = mysqli_query($conn, $similarSql);

            if ($similarRow = mysqli_fetch_assoc($similarResult)) {
                $positionId = $similarRow['position_id'];
            } else {
                // Check if position exists with same title in any department
                $anyDeptSql = "SELECT position_id, department_id FROM positions WHERE LOWER(TRIM(title)) = LOWER('$positionTitle')";
                $anyDeptResult = mysqli_query($conn, $anyDeptSql);

                if ($anyDeptRow = mysqli_fetch_assoc($anyDeptResult)) {
                    // Position exists in another department, create new one for this department
                    $positionId = uniqid();
                    $code = strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $positionTitle), 0, 4));
                    if (empty($code)) $code = 'POS';

                    $originalCode = $code;
                    $counter = 1;
                    while (mysqli_num_rows(mysqli_query($conn, "SELECT position_id FROM positions WHERE code='$code'")) > 0) {
                        $code = $originalCode . $counter;
                        $counter++;
                    }
                    mysqli_query($conn, "INSERT INTO positions (position_id, code, title, department_id) VALUES ('$positionId', '$code', '$positionTitle', '$departmentId')");
                } else {
                    // Completely new position
                    $positionId = uniqid();
                    $code = strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $positionTitle), 0, 4));
                    if (empty($code)) $code = 'POS';

                    $originalCode = $code;
                    $counter = 1;
                    while (mysqli_num_rows(mysqli_query($conn, "SELECT position_id FROM positions WHERE code='$code'")) > 0) {
                        $code = $originalCode . $counter;
                        $counter++;
                    }
                    mysqli_query($conn, "INSERT INTO positions (position_id, code, title, department_id) VALUES ('$positionId', '$code', '$positionTitle', '$departmentId')");
                }
            }
        }

        // ------------------ Contract Type ------------------
        $contractTypeName = mysqli_real_escape_string($conn, trim($emp['employment_details']['employment_type']));

        // Check case-insensitive
        $result = mysqli_query($conn, "SELECT contract_type_id FROM contract_types WHERE LOWER(TRIM(name)) = LOWER('$contractTypeName')");
        if ($row = mysqli_fetch_assoc($result)) {
            $contractTypeId = $row['contract_type_id'];
        } else {
            $contractTypeId = uniqid();
            mysqli_query($conn, "INSERT INTO contract_types (contract_type_id, name) VALUES ('$contractTypeId', '$contractTypeName')");
        }

        // ------------------ Employee Status ------------------
        $statusName = mysqli_real_escape_string($conn, trim($emp['status'] ?? 'Active'));

        // Check case-insensitive
        $result = mysqli_query($conn, "SELECT status_id FROM employee_statuses WHERE LOWER(TRIM(name)) = LOWER('$statusName')");
        if ($row = mysqli_fetch_assoc($result)) {
            $status = $row['status_id'];
        } else {
            // Default to Active (assuming ID 1 exists)
            $status = 1;
        }

        // ------------------ Employee ------------------
        $employeeId = uniqid();
        $dob = !empty($emp['date_of_birth']) ? "'" . mysqli_real_escape_string($conn, $emp['date_of_birth']) . "'" : "NULL";
        $hireDate = !empty($emp['hire_date']) ? "'" . mysqli_real_escape_string($conn, $emp['hire_date']) . "'" : "NULL";
        $salaryAmount = !empty($emp['employment_details']['basic_salary']) ? floatval($emp['employment_details']['basic_salary']) : 0.00;

        $firstName = mysqli_real_escape_string($conn, $emp['first_name']);
        $middleName = mysqli_real_escape_string($conn, $emp['middle_name'] ?? '');
        $lastName = mysqli_real_escape_string($conn, $emp['last_name']);
        $gender = mysqli_real_escape_string($conn, $emp['gender'] ?? '');
        $email = mysqli_real_escape_string($conn, $emp['email'] ?? '');
        $phone = mysqli_real_escape_string($conn, $emp['contact_number'] ?? '');

        $sqlInsertEmp = "INSERT INTO employees
            (employee_id, employee_code, first_name, middle_name, last_name, dob, gender, personal_email, phone, hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount)
            VALUES
            ('$employeeId', '$employeeCode', '$firstName', '$middleName', '$lastName', $dob, '$gender', '$email', '$phone', $hireDate, '$departmentId', '$positionId', '$contractTypeId', $status, 'PHP', $salaryAmount)";

        mysqli_query($conn, $sqlInsertEmp);
        $inserted++;
    }

    $statusCode = 200;
    $payload = [
        'success' => true,
        'message' => "Employee sync completed. $inserted imported; $skipped existing employees skipped.",
        'counts' => ['inserted' => $inserted, 'skipped' => $skipped],
    ];
} catch (Throwable $error) {
    $upstreamFailure = $error instanceof RuntimeException && $error->getCode() === 502;
    $statusCode = $upstreamFailure ? 502 : 500;
    $payload = [
        'success' => false,
        'message' => $upstreamFailure
            ? $error->getMessage()
            : 'Employee sync could not finish. Please try again later or contact your administrator.',
        'counts' => ['inserted' => $inserted, 'skipped' => $skipped],
    ];
    if (!$upstreamFailure) {
        error_log('Employee sync failed: ' . $error->getMessage());
    }
} finally {
    if ($conn instanceof mysqli) {
        $conn->close();
    }
    restore_error_handler();
    ini_set('display_errors', 0);
    ob_end_clean();
}

http_response_code($statusCode);
echo json_encode($payload);
