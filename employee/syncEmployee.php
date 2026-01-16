<?php
// syncEmployee.php using mysqli

$apiUrl = "https://hr1.atierahotelandrestaurant.com/api/employees_departments_api.php";

// Database credentials
$dbHost = "localhost";
$dbName = "hr3_employeedbhr3";
$dbUser = "root";
$dbPass = "REMOVED_DB_PASSWORD"; // change if needed

// Connect to MySQL
$conn = mysqli_connect($dbHost, $dbUser, $dbPass, $dbName);
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Fetch API data
$employeesJson = file_get_contents($apiUrl);
if (!$employeesJson) {
    die("Failed to fetch API data.");
}

$employees = json_decode($employeesJson, true);
if (!$employees) {
    die("Invalid JSON data from API.");
}

foreach ($employees as $emp) {
    $employeeCode = $emp['employee_id'];

    // Check if employee exists
    $sql = "SELECT employee_id FROM employees WHERE employee_code = '" . mysqli_real_escape_string($conn, $employeeCode) . "'";
    $result = mysqli_query($conn, $sql);
    if (mysqli_num_rows($result) > 0) {
        continue; // Skip existing employees
    }

    // Department
    $departmentName = $emp['department_name'];
    $sql = "SELECT department_id FROM departments WHERE name = '" . mysqli_real_escape_string($conn, $departmentName) . "'";
    $result = mysqli_query($conn, $sql);
    if ($row = mysqli_fetch_assoc($result)) {
        $departmentId = $row['department_id'];
    } else {
        $departmentId = uniqid();
        $code = strtoupper(substr($departmentName,0,4));
        $sqlInsertDept = "INSERT INTO departments (department_id, code, name) VALUES ('$departmentId', '$code', '" . mysqli_real_escape_string($conn, $departmentName) . "')";
        mysqli_query($conn, $sqlInsertDept);
    }

    // Position
    $positionTitle = $emp['employment_details']['job_title'];
    $sql = "SELECT position_id FROM positions WHERE title = '" . mysqli_real_escape_string($conn, $positionTitle) . "'";
    $result = mysqli_query($conn, $sql);
    if ($row = mysqli_fetch_assoc($result)) {
        $positionId = $row['position_id'];
    } else {
        $positionId = uniqid();
        $code = strtoupper(substr($positionTitle,0,4));
        $sqlInsertPos = "INSERT INTO positions (position_id, code, title, department_id) VALUES ('$positionId', '$code', '" . mysqli_real_escape_string($conn, $positionTitle) . "', '$departmentId')";
        mysqli_query($conn, $sqlInsertPos);
    }

    // Contract Type
    $contractTypeName = $emp['employment_details']['employment_type'];
    $sql = "SELECT contract_type_id FROM contract_types WHERE name = '" . mysqli_real_escape_string($conn, $contractTypeName) . "'";
    $result = mysqli_query($conn, $sql);
    if ($row = mysqli_fetch_assoc($result)) {
        $contractTypeId = $row['contract_type_id'];
    } else {
        $contractTypeId = uniqid();
        $sqlInsertContract = "INSERT INTO contract_types (contract_type_id, name) VALUES ('$contractTypeId', '" . mysqli_real_escape_string($conn, $contractTypeName) . "')";
        mysqli_query($conn, $sqlInsertContract);
    }

    // Insert employee
    $employeeId = uniqid();
    $dob = $emp['date_of_birth'] ?? null;
    $hireDate = $emp['hire_date'] ?? null;
    $status = $emp['status'] === 'Active' ? 1 : 0;
    $salaryAmount = $emp['employment_details']['basic_salary'] ?? 0.00;

    $sqlInsertEmp = "
        INSERT INTO employees
        (employee_id, employee_code, first_name, middle_name, last_name, dob, gender, personal_email, phone, hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount)
        VALUES
        ('$employeeId', '$employeeCode', '" . mysqli_real_escape_string($conn, $emp['first_name']) . "',
         '" . mysqli_real_escape_string($conn, $emp['middle_name'] ?? '') . "',
         '" . mysqli_real_escape_string($conn, $emp['last_name']) . "',
         '$dob', '" . mysqli_real_escape_string($conn, $emp['gender'] ?? '') . "',
         '" . mysqli_real_escape_string($conn, $emp['email'] ?? '') . "',
         '" . mysqli_real_escape_string($conn, $emp['contact_number'] ?? '') . "',
         '$hireDate', '$departmentId', '$positionId', '$contractTypeId', $status, 'PHP', $salaryAmount
        )
    ";
    mysqli_query($conn, $sqlInsertEmp);

    echo "Added employee: {$emp['first_name']} {$emp['last_name']}\n";
}

echo "Employee sync completed.\n";

mysqli_close($conn);
?>
