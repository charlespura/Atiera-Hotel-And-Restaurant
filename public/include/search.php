<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require __DIR__ . '/search_index.php';
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once __DIR__ . '/../../app/Support/rbac.php';

// Old HR3 pages list role names; compare them with the role that page's module permissions mean.
$roleForUrl = static function (string $url): string {
    $path = (string) parse_url($url, PHP_URL_PATH);
    return hr3_role(hr3_page_module(implode('/', array_slice(explode('/', $path), -2))) ?? 'hr3');
};
$q = strtolower(trim($_GET['q'] ?? ''));

$results = [];

if ($q !== '') {
    foreach ($SEARCH_PAGES as $page) {
        // A malformed catalog entry should not turn every search into a PHP error.
        if (!isset($page['title'], $page['url'], $page['keywords']) ||
            !is_string($page['title']) || !is_string($page['url']) || !is_array($page['keywords'])) {
            continue;
        }

        // RBAC permission (new modules) or role-name check (existing HR3 pages)
        $allowed = isset($page['permission'])
            ? hr_can($page['permission'])
            : (isset($page['roles']) && is_array($page['roles']) && in_array($roleForUrl($page['url']), $page['roles'], true));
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
