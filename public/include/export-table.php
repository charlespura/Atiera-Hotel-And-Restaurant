<?php

/**
 * PDF / Excel export of a table on screen (buttons added by public/assets/js/table-export.js).
 * The browser sends the rows the person is looking at; protection, watermark, register and
 * audit entry are applied here (app/Support/system/export.php). Only pages listed in
 * hr_export_reports() can be exported this way.
 */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/system/export.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    exit('Use the PDF or Excel button above a table.');
}
$token = $_POST['_token'] ?? '';
if (!is_string($token) || empty($_SESSION['hr_csrf']) || !hash_equals($_SESSION['hr_csrf'], $token)) {
    http_response_code(400);
    exit('This page expired. Go back, refresh the page and export again.');
}
$raw = $_POST['payload'] ?? '';
if (!is_string($raw) || strlen($raw) > 8 * 1024 * 1024) {
    http_response_code(413);
    exit('This table is too large to export at once. Narrow the filters and try again.');
}
$payload = json_decode($raw, true);
if (!is_array($payload) || !is_array($payload['columns'] ?? null) || !is_array($payload['rows'] ?? null)) {
    http_response_code(400);
    exit('The export data was not understood. Refresh the page and try again.');
}

// The page the table is on, as a path under public/ (e.g. "hr3/time-attendance/time.php").
$base = app_url('');
$path = (string) parse_url((string) ($payload['page'] ?? ''), PHP_URL_PATH);
if ($base !== '' && strpos($path, $base . '/') === 0) {
    $path = substr($path, strlen($base));
}
$page = ltrim($path, '/');
$referer = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
if ($referer !== '' && substr($referer, -strlen('/' . $page)) !== '/' . $page) {
    http_response_code(400);
    exit('Export from the page that shows the table.');
}
$report = hr_export_report_for_page($page);
if (!$report) {
    http_response_code(400);
    exit('This table cannot be exported.');
}
[$key, $definition] = $report;

$columns = array_slice(array_values($payload['columns']), 0, 60);
$rows = [];
foreach (array_slice($payload['rows'], 0, 10000) as $row) {
    if (is_array($row)) {
        $rows[] = array_slice(array_values($row), 0, count($columns));
    }
}
$title = hr_export_text($payload['title'] ?? '') ?: $definition[0];
$filters = [];
foreach (array_slice((array) ($payload['filters'] ?? []), 0, 12, true) as $name => $value) {
    if (is_scalar($value)) {
        $filters[mb_substr(hr_export_text($name), 0, 40)] = mb_substr(hr_export_text($value), 0, 120);
    }
}

$export = hr_export_begin($key, (string) ($payload['format'] ?? 'pdf'), $definition[0]);
hr_export_table($export, $title, $columns, $rows, ['filters' => $filters, 'page' => $page]);
