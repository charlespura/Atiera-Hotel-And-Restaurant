<?php

/**
 * Public photo of the guest website: a room type, outlet or landing-page photo that staff uploaded.
 * Only files registered in site_photos under private storage site/ are served; nothing else can be read here.
 */
require_once __DIR__ . '/../../bootstrap/paths.php';
require_once APP_ROOT . '/app/Support/core1/site.php';

$file = (string) ($_GET['f'] ?? '');
if (!preg_match('~^site/\d{4}/[a-f0-9]{32}\.jpg$~', $file) || !hr_val('SELECT 1 FROM site_photos WHERE file = ? LIMIT 1', [$file])) {
    http_response_code(404);
    exit('Photo not found.');
}
$path = hr_private_path($file);
if (!is_file($path)) {
    http_response_code(404);
    exit('Photo not found.');
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
readfile($path);
