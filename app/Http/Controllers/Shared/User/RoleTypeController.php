<?php

/**
 * Settings > Role types: add, edit and delete roles (only a role nobody has can be deleted).
 * (/shared/user/role-type.php through public/router.php, which signs the user in first; access is checked in app/Support/system/page-access.php.)
 * The rules are in app/Shared/Rbac/RoleTypeService.php; the page is resources/views/shared/user/role-type.php.
 */

use Atiera\Shared\Rbac\RoleTypeService;

require_once APP_ROOT . '/app/Support/system/hr.php'; // page shell (hr_head, hr_shell_open)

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
// A POST with the form token (app/Support/system/csrf-guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    [$message, $messageType] = $roleTypes->delete((string) $_POST['delete']);
}

// Fetch roles
$roles = $roleTypes->all();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require APP_ROOT . '/resources/views/shared/user/role-type.php';
