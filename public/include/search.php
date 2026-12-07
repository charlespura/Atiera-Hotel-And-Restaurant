<?php

require_once __DIR__ . '/../../app/Support/system/audit-request.php'; // audit trail
session_start();
require __DIR__ . '/search-index.php';
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/system/rbac.php';

require_once __DIR__ . '/../../app/Support/system/page-access.php';
// An HR3 page is found when this person may open it: the entry's own "access", else the page gate's rule
// (hr_url_allowed() in app/Support/system/page-access.php).
$searchAllows = static fn (array $page): bool => isset($page['permission'])
    ? hr_can($page['permission'])
    : hr_url_allowed($page['url'], $page['access'] ?? null);
$q = strtolower(trim($_GET['q'] ?? ''));

$results = [];

if ($q !== '') {
    foreach ($SEARCH_PAGES as $page) {
        // A malformed catalog entry should not turn every search into a PHP error.
        if (!isset($page['title'], $page['url'], $page['keywords']) ||
            !is_string($page['title']) || !is_string($page['url']) || !is_array($page['keywords'])) {
            continue;
        }

        if (!$searchAllows($page)) {
            continue;
        }

        // Match title OR keywords
        if (
            str_contains(strtolower($page['title']), $q) ||
            array_filter($page['keywords'], fn ($k) => str_contains($k, $q))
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
