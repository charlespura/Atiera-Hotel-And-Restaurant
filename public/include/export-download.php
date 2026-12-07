<?php

/** Download a password-protected export (from the "Export ready" page). Only its creator, for 24 hours. */
require_once __DIR__ . '/../../bootstrap/app.php';
require_once APP_ROOT . '/app/Support/system/export.php';

$id = (string) ($_GET['id'] ?? '');
$rows = preg_match('/^EXP-\d{6}-[A-Z0-9]{4}$/', $id)
    ? hr_export_sql('SELECT * FROM report_exports WHERE export_id = ? AND expires_at > NOW()', [$id])
    : [];
$export = $rows[0] ?? null;
if (!$export || $export['exported_by'] !== (string) $_SESSION['user_id']) {
    http_response_code(404);
    exit('This download link has expired or belongs to someone else. Export the report again.');
}
$file = $export['file_path'] ? app_storage_path($export['file_path']) : '';
if ($file === '' || !is_file($file)) {
    http_response_code(410);
    exit('This file is no longer on the server. Export the report again.');
}
hr_export_sql('UPDATE report_exports SET download_count = download_count + 1, last_downloaded_at = NOW() WHERE export_id = ?', [$id]);
app_audit('export.' . $export['report_key'] . '.download', [
    'module' => 'export',
    'description' => 'Downloaded ' . $export['report_label'] . ' · ' . $id,
    'details' => ['export_id' => $id, 'file' => $export['file_name']],
]);
hr_export_send($file, $export['file_name']);
exit;
