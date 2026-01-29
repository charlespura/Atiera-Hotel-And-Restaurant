<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$apiUrl = "https://hr1.atierahotelandrestaurant.com/api/hr4_api.php";
include __DIR__ .'/../dbconnection/dbEmployee.php';

// Fetch API data
$employeesJson = file_get_contents($apiUrl);
if (!$employeesJson) {
    echo "Failed to fetch API data.\n";
    exit;
}

$employees = json_decode($employeesJson, true);
if (!$employees) {
    echo "Invalid JSON data from API.\n";
    exit;
}

foreach ($employees as $emp) {
    $employeeCode = mysqli_real_escape_string($conn, $emp['employee_id']);

    // Skip existing employee
    $sql = "SELECT employee_id FROM employees WHERE employee_code = '$employeeCode'";
    $result = mysqli_query($conn, $sql);
    if (mysqli_num_rows($result) > 0) {
        continue;
    }

    // ------------------ Department ------------------
    $departmentName = mysqli_real_escape_string($conn, $emp['department_name']);
    $departmentId = $emp['department_id'];

    $result = mysqli_query($conn, "SELECT department_id FROM departments WHERE department_id = '$departmentId'");
    if (!mysqli_fetch_assoc($result)) {
        // Generate unique department code
        $code = strtoupper(substr($departmentName, 0, 4));
        $originalCode = $code;
        $counter = 1;
        while (mysqli_num_rows(mysqli_query($conn, "SELECT department_id FROM departments WHERE code='$code'")) > 0) {
            $code = $originalCode . $counter;
            $counter++;
        }
        mysqli_query($conn, "INSERT INTO departments (department_id, code, name) VALUES ('$departmentId', '$code', '$departmentName')");
    }

    // ------------------ Position ------------------
    $positionTitle = mysqli_real_escape_string($conn, $emp['employment_details']['job_title']);
    $result = mysqli_query($conn, "SELECT position_id FROM positions WHERE title = '$positionTitle' AND department_id = '$departmentId'");
    if ($row = mysqli_fetch_assoc($result)) {
        $positionId = $row['position_id'];
    } else {
        $positionId = uniqid();
        $code = strtoupper(substr($positionTitle, 0, 4));
        $originalCode = $code;
        $counter = 1;
        while (mysqli_num_rows(mysqli_query($conn, "SELECT position_id FROM positions WHERE code='$code'")) > 0) {
            $code = $originalCode . $counter;
            $counter++;
        }
        mysqli_query($conn, "INSERT INTO positions (position_id, code, title, department_id) VALUES ('$positionId', '$code', '$positionTitle', '$departmentId')");
    }

    // ------------------ Contract Type ------------------
    $contractTypeName = mysqli_real_escape_string($conn, $emp['employment_details']['employment_type']);
    $result = mysqli_query($conn, "SELECT contract_type_id FROM contract_types WHERE name = '$contractTypeName'");
    if ($row = mysqli_fetch_assoc($result)) {
        $contractTypeId = $row['contract_type_id'];
    } else {
        $contractTypeId = uniqid();
        mysqli_query($conn, "INSERT INTO contract_types (contract_type_id, name) VALUES ('$contractTypeId', '$contractTypeName')");
    }

    // ------------------ Employee Status ------------------
    $statusName = mysqli_real_escape_string($conn, $emp['status'] ?? 'Active');
    $result = mysqli_query($conn, "SELECT status_id FROM employee_statuses WHERE name = '$statusName'");
    if ($row = mysqli_fetch_assoc($result)) {
        $status = $row['status_id'];
    } else {
        $status = 1; // default to Active
    }

    // ------------------ Employee ------------------
    $employeeId = uniqid();
    $dob = $emp['date_of_birth'] ?? null;
    $hireDate = $emp['hire_date'] ?? null;
    $salaryAmount = $emp['employment_details']['basic_salary'] ?? 0.00;

    $firstName = mysqli_real_escape_string($conn, $emp['first_name']);
    $middleName = mysqli_real_escape_string($conn, $emp['middle_name'] ?? '');
    $lastName = mysqli_real_escape_string($conn, $emp['last_name']);
    $gender = mysqli_real_escape_string($conn, $emp['gender'] ?? '');
    $email = mysqli_real_escape_string($conn, $emp['email'] ?? '');
    $phone = mysqli_real_escape_string($conn, $emp['contact_number'] ?? '');

    $sqlInsertEmp = "INSERT INTO employees
        (employee_id, employee_code, first_name, middle_name, last_name, dob, gender, personal_email, phone, hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount)
        VALUES
        ('$employeeId', '$employeeCode', '$firstName', '$middleName', '$lastName', '$dob', '$gender', '$email', '$phone', '$hireDate', '$departmentId', '$positionId', '$contractTypeId', $status, 'PHP', $salaryAmount)";

    mysqli_query($conn, $sqlInsertEmp);
}

echo "Employee sync completed.\n";
mysqli_close($conn);
