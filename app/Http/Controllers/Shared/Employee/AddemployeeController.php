<?php

/**
 * Employee → Add Employee (/shared/employee/addemployee.php through public/router.php, which signs the user in first): the new-employee form,
 * checked and saved by app/Shared/Employee/NewEmployeeService.php, with an optional sign-in account. Page:
 * resources/views/shared/employee/addemployee.php.
 */

use Atiera\Shared\Employee\EmployeeService;
use Atiera\Shared\Employee\NewEmployeeService;
use Atiera\Shared\Employee\OrganizationService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)
require_once APP_ROOT . '/app/Support/shared/user-accounts.php'; // optional sign-in account for the new employee

error_reporting(E_ALL);

// Start session at the VERY BEGINNING before any output
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// Initialize variables
$errors = [];
$formData = [];
$message = '';
$messageType = '';

$organization = new OrganizationService();
$staff = new EmployeeService();
$departments = $organization->departments();
$positions = $organization->positions();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sanitize and store form data
    $formData = [
        'employee_code' => trim($_POST['employee_code'] ?? ''),
        'first_name' => trim($_POST['first_name'] ?? ''),
        'middle_name' => trim($_POST['middle_name'] ?? ''),
        'last_name' => trim($_POST['last_name'] ?? ''),
        'preferred_name' => trim($_POST['preferred_name'] ?? ''),
        'dob' => $_POST['dob'] ?? '',
        'gender' => $_POST['gender'] ?? '',
        'personal_email' => trim($_POST['personal_email'] ?? ''),
        'phone' => trim($_POST['phone'] ?? ''),
        'hire_date' => $_POST['hire_date'] ?? '',
        'end_date' => $_POST['end_date'] ?? '',
        'department_id' => $_POST['department_id'] ?? '',
        'position_id' => $_POST['position_id'] ?? '',
        'contract_type_id' => $_POST['contract_type_id'] ?? '',
        'status' => $_POST['status'] ?? '',
        'salary_currency' => trim(strtoupper($_POST['salary_currency'] ?? 'PHP')),
        'salary_amount' => trim($_POST['salary_amount'] ?? '')
    ];

    $errors = array_merge($errors, NewEmployeeService::validate($formData, $departments, $positions));
    if (empty($errors)) {
        [$message, $messageType] = (new NewEmployeeService())->create($formData, !empty($_POST['create_account']));
        if ($messageType === 'success') {
            $formData = []; // a fresh form for the next employee
        }
    } else {
        $message = "Please correct the errors below.";
        $messageType = "error";
    }
}

// Fetch the remaining dropdown data AFTER form processing but BEFORE HTML output.
$contracts = $staff->activeContractTypes();
$statuses = $staff->statuses();

require APP_ROOT . '/resources/views/shared/employee/addemployee.php';
