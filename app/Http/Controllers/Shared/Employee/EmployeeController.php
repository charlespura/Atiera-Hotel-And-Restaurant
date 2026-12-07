<?php

/**
 * Employee → View Employees (/shared/employee/employee.php through public/router.php, which signs the user in first): the staff list in the
 * viewer's employee.view scope (everyone, or their department), searchable by name and filtered by department and
 * position, with the result of a delete (delete-employee.php). Data: app/Shared/Employee/EmployeeService.php; page:
 * resources/views/shared/employee/employee.php.
 */

use Atiera\Shared\Employee\EmployeeService;
use Atiera\Shared\Employee\OrganizationService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);
require_once APP_ROOT . '/config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Employee Management');

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    exit;
}

$staff = new EmployeeService();
$organization = new OrganizationService();
$accessScope = hr_view_scope('employee.view'); // from permissions: 'all', 'department' or 'own'
$employeeId = $_SESSION['employee_id'] ?? null;

// A manager sees their own department.
$userDeptId = null;
if ($accessScope === 'department' && !empty($employeeId)) {
    $userDeptId = $staff->departmentOf((string) $employeeId);
}
$employees = $staff->search(
    $accessScope,
    empty($userDeptId) ? null : (string) $userDeptId,
    !empty($_GET['search_name']) ? (string) $_GET['search_name'] : '',
    !empty($_GET['department_id']) ? (string) $_GET['department_id'] : '',
    !empty($_GET['position_id']) ? (string) $_GET['position_id'] : ''
);

// The message from a delete: in the session (delete-employee.php) or the address.
$message = '';
$messageType = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $messageType = $_SESSION['message_type'] ?? 'success';
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'deleted') {
        $message = 'Employee(s) deleted successfully';
        $messageType = 'success';
    } elseif ($_GET['msg'] === 'error') {
        $message = 'Error deleting employee(s)';
        $messageType = 'error';
    } elseif ($_GET['msg'] === 'invalid') {
        $message = 'Invalid request - No employee selected';
        $messageType = 'error';
    }
}

// The search form.
$searchName = $_GET['search_name'] ?? '';
$departmentFilter = $_GET['department_id'] ?? '';
$positionFilter = $_GET['position_id'] ?? '';
$departmentOptions = $organization->departmentNames();
$positionOptions = $organization->positionTitles();

require APP_ROOT . '/resources/views/shared/employee/employee.php';
