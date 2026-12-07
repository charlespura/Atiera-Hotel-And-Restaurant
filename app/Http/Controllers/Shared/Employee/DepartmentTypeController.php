<?php

/**
 * Employee → Department types (/shared/employee/department-type.php through public/router.php, which signs the user in first): add, change and
 * delete departments. Data: app/Shared/Employee/OrganizationService.php; page: resources/views/shared/employee/department-type.php.
 */

use Atiera\Shared\Employee\OrganizationService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);

$organization = new OrganizationService();

if (isset($_POST['add_department'])) {
    $organization->addDepartment((string) $_POST['code'], (string) $_POST['name'], (string) $_POST['description']);
    header('Location: department-type.php');
    exit;
}

if (isset($_POST['edit_department'])) {
    $organization->updateDepartment((string) $_POST['id'], (string) $_POST['code'], (string) $_POST['name'], (string) $_POST['description']);
    header('Location: department-type.php');
    exit;
}

// A POST with the form token (app/Support/system/csrf-guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $organization->deleteDepartment((string) $_POST['delete']);
    header('Location: department-type.php');
    exit;
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rows = $organization->allDepartments();

require APP_ROOT . '/resources/views/shared/employee/department-type.php';
