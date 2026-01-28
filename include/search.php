<?php
session_start();
require __DIR__ . '/search_index.php';

$role = $_SESSION['roles'] ?? 'Employee';
$q = strtolower(trim($_GET['q'] ?? ''));

$results = [];

if ($q !== '') {
    foreach ($SEARCH_PAGES as $page) {

        // Role check
        if (!in_array($role, $page['roles'])) {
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
