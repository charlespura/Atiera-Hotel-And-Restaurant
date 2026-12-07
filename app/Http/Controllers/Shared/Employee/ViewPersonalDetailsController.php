<?php

/**
 * Employee → Employee details (/shared/employee/view-personal-details.php?id=, which signs the user in first; also
 * shown by update-employee.php): one employee's record. employee.edit for all departments changes it; others who may
 * view the employee get a read-only page. Data: app/Shared/Employee/EmployeeService.php; page:
 * resources/views/shared/employee/view-personal-details.php.
 */

use Atiera\Shared\Employee\EmployeeService;
use Atiera\Shared\Employee\OrganizationService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/shared/profile.php';

error_reporting(E_ALL);


function safe($value)
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

// Saving employee records needs RBAC employee.edit for all departments (Admin, Super Admin).
// Others who may view employees (managers, HR3 Admin, payroll) get a read-only page.
$canEditEmployee = hr_scope('employee.edit') === 'all';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$canEditEmployee) {
    http_response_code(403);
    exit('You do not have permission to edit employee records.');
}

$staff = new EmployeeService();
$organization = new OrganizationService();
$departments = $organization->departments();
$positions = $organization->positions();

// Initialize message variables
$message = '';
$messageType = '';

// -------------------------
// Handle form submission
// -------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id      = $_POST['employee_id'];
    $employee_code    = $_POST['employee_code'];
    $first_name       = $_POST['first_name'];
    $middle_name      = $_POST['middle_name'] ?? null;
    $last_name        = $_POST['last_name'];
    $preferred_name   = $_POST['preferred_name'] ?? null;
    $dob              = $_POST['dob'] ?? null;
    $gender           = $_POST['gender'] ?? null;
    $personal_email   = $_POST['personal_email'] ?? null;
    $phone            = $_POST['phone'] ?? null;
    $hire_date        = $_POST['hire_date'];
    $end_date         = $_POST['end_date'] ?? null;
    $department_id    = $_POST['department_id'];
    $position_id      = $_POST['position_id'];
    $contract_type_id = $_POST['contract_type_id'] ?? null;
    $status           = $_POST['status'];
    $salary_currency  = $_POST['salary_currency'] ?? null;
    $salary_amount    = $_POST['salary_amount'] ?? null;

    // Empty dates are stored as NULL.
    $dob = empty($dob) ? null : $dob;
    $end_date = empty($end_date) ? null : $end_date;
    $hire_date = empty($hire_date) ? null : $hire_date;

    [$message, $messageType] = $staff->update(compact(
        'employee_id',
        'employee_code',
        'first_name',
        'middle_name',
        'last_name',
        'preferred_name',
        'dob',
        'gender',
        'personal_email',
        'phone',
        'hire_date',
        'end_date',
        'department_id',
        'position_id',
        'contract_type_id',
        'status',
        'salary_currency',
        'salary_amount'
    ), $departments, $positions);
}

// -------------------------
// Show form (GET request)
// -------------------------
$employee_id = $_GET['id'] ?? $_POST['employee_id'] ?? '';
if (empty($employee_id)) {
    die("Invalid Employee ID");
}

$employee = $staff->find((string) $employee_id);

if (!$employee) {
    die("Employee not found.");
}
// Viewing follows the employee.view scope: a manager sees only their own department.
if (!empty($_SESSION['rbac_loaded']) && !hr_can('employee.view', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])) {
    http_response_code(403);
    exit('You do not have permission to view this employee.');
}

// Fetch the remaining dropdown data.
$contracts = $staff->contractTypesFor($employee['contract_type_id'] ?? null);
$statuses = $staff->statuses();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require APP_ROOT . '/resources/views/shared/employee/view-personal-details.php';
