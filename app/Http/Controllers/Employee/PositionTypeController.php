<?php

/**
 * Employee → Position types (public/employee/positionType.php, which signs the user in first): add, change and delete
 * positions, each for one department or for all. Data: app/Employee/OrganizationService.php; page:
 * resources/views/employee/position-type.php.
 */

use Atiera\Employee\OrganizationService;

require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);

$organization = new OrganizationService();
$departments = $organization->departmentNames();
$departmentIds = array_column($departments, 'department_id');
// The position's department: one of the departments, otherwise every department (null).
$postedDepartment = static function () use ($departmentIds): ?string {
    $departmentId = trim((string) ($_POST['department_id'] ?? ''));
    return $departmentId !== '' && in_array($departmentId, $departmentIds, true) ? $departmentId : null;
};

if (isset($_POST['add_position'])) {
    $organization->addPosition((string) $_POST['code'], (string) $_POST['title'], (string) $_POST['grade'], (float) $_POST['default_hours_per_week'], $postedDepartment());
    header('Location: positionType.php');
    exit;
}

if (isset($_POST['edit_position'])) {
    $organization->updatePosition((string) $_POST['id'], (string) $_POST['code'], (string) $_POST['title'], (string) $_POST['grade'], (float) $_POST['default_hours_per_week'], $postedDepartment());
    header('Location: positionType.php');
    exit;
}

// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $organization->deletePosition((string) $_POST['delete']);
    header('Location: positionType.php');
    exit;
}
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rows = $organization->allPositions();

require APP_ROOT . '/resources/views/employee/position-type.php';
