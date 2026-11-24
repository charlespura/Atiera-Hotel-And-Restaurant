<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require __DIR__ . '/search_index.php';
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';

$role = $_SESSION['roles'] ?? 'Employee';
$q = strtolower(trim($_GET['q'] ?? ''));

$results = [];

if ($q !== '') {
    foreach ($SEARCH_PAGES as $page) {

        // RBAC permission (new modules) or role-name check (existing HR3 pages)
        $allowed = isset($page['permission']) ? hr_can($page['permission']) : in_array($role, $page['roles']);
        if (!$allowed) {
            continue;
        }

        // Match title OR keywords
        if (
            str_contains(strtolower($page['title']), $q) ||
            array_filter($page['keywords'], fn($k) => str_contains($k, $q))
        ) {
            $results[] = [
                "title" => $page['title'],
                "url" => $page['url']
            ];
        }
    }
}

header('Content-Type: application/json');
echo json_encode($results);
