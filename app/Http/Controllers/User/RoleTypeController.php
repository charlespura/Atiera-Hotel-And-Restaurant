<?php

/**
 * Settings > Role types: add, edit and delete roles (only a role nobody has can be deleted).
 * (public/user/roleType.php, which signs the user in first; access is checked in app/Support/page_access.php.)
 * The rules are in app/Rbac/RoleTypeService.php; the page is resources/views/user/role-type.php.
 */

use Atiera\Rbac\RoleTypeService;

require_once APP_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)

error_reporting(E_ALL);

$roleTypes = new RoleTypeService();
$message = "";
$messageType = "";

// Handle Add Role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_role'])) {
    [$message, $messageType] = $roleTypes->add((string) $_POST['name'], (string) $_POST['description']);
}

// Handle Edit Role
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_role'])) {
    [$message, $messageType] = $roleTypes->update((string) $_POST['role_id'], (string) $_POST['name'], (string) $_POST['description']);
}

// Handle Delete Role
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    [$message, $messageType] = $roleTypes->delete((string) $_POST['delete']);
}

// Fetch roles
$roles = $roleTypes->all();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require APP_ROOT . '/resources/views/user/role-type.php';
