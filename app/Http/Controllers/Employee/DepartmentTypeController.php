<?php

/**
 * Employee → Department types (public/employee/departmentType.php, which signs the user in first): add, change and
 * delete departments. Data: app/Employee/OrganizationService.php; page: resources/views/employee/department-type.php.
 */

use Atiera\Employee\OrganizationService;

require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);

$organization = new OrganizationService();

if (isset($_POST['add_department'])) {
    $organization->addDepartment((string) $_POST['code'], (string) $_POST['name'], (string) $_POST['description']);
    header('Location: departmentType.php');
    exit;
}

if (isset($_POST['edit_department'])) {
    $organization->updateDepartment((string) $_POST['id'], (string) $_POST['code'], (string) $_POST['name'], (string) $_POST['description']);
    header('Location: departmentType.php');
    exit;
}

// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $organization->deleteDepartment((string) $_POST['delete']);
    header('Location: departmentType.php');
    exit;
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rows = $organization->allDepartments();

require APP_ROOT . '/resources/views/employee/department-type.php';
