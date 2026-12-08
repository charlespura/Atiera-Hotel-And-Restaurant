<?php

/**
 * HR3 private files: leave attachments (medical certificates), claim receipts, clock-in / clock-out photos and
 * the face reference photos of the kiosk. They live under storage/private/hr (outside public/, so no address opens
 * them) and are shown only through public/include/hr3-file.php after a permission check.
 *
 *   Stored value   'private:<folder>/<year>/<32 hex>.<ext>' (faces: 'private:faces/<32 hex>.<ext>', one folder,
 *                  because the Python face service reads that folder only).
 *   Old values     paths into public/ from before (uploads/..., claims/uploads/..., absolute kiosk photo paths)
 *                  are still found and served the same way; tools/hr3-private-files.php moves them.
 */
require_once dirname(__DIR__) . '/Support/system/hr.php';

// Moved old files may also be Word documents (old leave and claim uploads allowed them).
const HR3_FILE_PATTERN = '~^(leave|claims|attendance)/\d{4}/[a-f0-9]{32}\.(pdf|jpe?g|png|docx?)$|^faces/[a-f0-9]{32}\.(jpe?g|png|webp)$~';

/** The folder the Python face service reads reference photos from (python/face_service settings.py). */
function hr3_face_dir(): string
{
    return hr_private_path('faces');
}

/** Old public folders that held these files (now closed to the web by .htaccess). */
function hr3_legacy_dirs(): array
{
    $p = APP_PUBLIC_ROOT;
    return [
        'leave' => [$p . '/uploads/leave_attachments'],
        'claims' => [$p . '/hr3/claims/uploads'],
        'attendance' => [$p . '/hr3/time-check/AtieraHr3/uploads/attenance/clock_in', $p . '/hr3/time-check/AtieraHr3/uploads/attenance/clock_out',
            $p . '/uploads/attenance/clock_in', $p . '/uploads/attenance/clock_out', $p . '/uploads/attendance/clock_in', $p . '/uploads/attendance/clock_out',
            $p . '/hr3/time-check/uploads/attendance/clock_in', $p . '/hr3/time-check/uploads/attendance/clock_out'],
        'faces' => [$p . '/uploads/reference_image', $p . '/hr3/time-check/uploads/reference_image'],
    ];
}

/** The file on disk for a stored value, or null. Old public paths are matched by file name inside the old folders. */
function hr3_file_abs(?string $stored, string $kind): ?string
{
    $stored = trim((string) $stored);
    if ($stored === '') {
        return null;
    }
    if (strncmp($stored, 'private:', 8) === 0) {
        $relative = substr($stored, 8);
        if (!preg_match(HR3_FILE_PATTERN, $relative)) {
            return null;
        }
        $file = hr_private_path($relative);
        return is_file($file) ? $file : null;
    }
    $name = basename(str_replace('\\', '/', $stored));
    if ($name === '' || $name === '.' || $name === '..' || !preg_match('/^[A-Za-z0-9._ -]+$/', $name)) {
        return null;
    }
    foreach (hr3_legacy_dirs()[$kind] ?? [] as $dir) {
        if (is_file($dir . '/' . $name)) {
            return $dir . '/' . $name;
        }
    }
    return null;
}

/** Store an uploaded leave attachment or claim receipt privately (PDF, JPG, PNG up to 5 MB). Returns the stored value. */
function hr3_store_upload(array $file, string $folder): string
{
    if (!in_array($folder, ['leave', 'claims'], true)) {
        throw new InvalidArgumentException('Unknown file folder.');
    }
    return 'private:' . hr_store_upload($file, $folder, ['pdf', 'jpg', 'jpeg', 'png']);
}

/** Store a camera photo (JPEG bytes) of a clock-in or clock-out. Returns the stored value. */
function hr3_store_photo(string $jpeg): string
{
    if ($jpeg === '' || (new finfo(FILEINFO_MIME_TYPE))->buffer($jpeg) !== 'image/jpeg') {
        throw new RuntimeException('The camera photo is not a JPEG image.');
    }
    $temp = tempnam(sys_get_temp_dir(), 'atiera-attendance-');
    if ($temp === false || file_put_contents($temp, $jpeg, LOCK_EX) === false) {
        if (is_string($temp)) {
            @unlink($temp);
        }
        throw new RuntimeException('The attendance photo could not be processed.');
    }
    try {
        // Re-encoding keeps only the pixels, so a clock-in photo is not virus-scanned (that would slow every clock-in).
        hr_normalize_uploaded_image($temp, 'jpg');
        $jpeg = (string) file_get_contents($temp);
    } finally {
        @unlink($temp);
    }
    $relative = 'attendance/' . date('Y') . '/' . bin2hex(random_bytes(16)) . '.jpg';
    $target = hr_private_path($relative);
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('The attendance photo folder cannot be created (storage/private/hr).');
    }
    if (file_put_contents($target, $jpeg, LOCK_EX) === false) {
        throw new RuntimeException('The attendance photo cannot be saved.');
    }
    return 'private:' . $relative;
}

/** Store a re-encoded, scanned face reference photo (JPG, PNG or WebP up to 5 MB) in the face service's folder. */
function hr3_store_face(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
        throw new RuntimeException('The photo upload failed. Please try again.');
    }
    if ((int) $file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('The photo is larger than 5 MB.');
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
    if (!isset($types[$mime])) {
        throw new RuntimeException('The photo must be a JPG, PNG or WebP image.');
    }
    hr_normalize_uploaded_image((string) $file['tmp_name'], $types[$mime]);
    hr_scan_uploaded_file((string) $file['tmp_name']);
    $dir = hr3_face_dir();
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('The face photo folder cannot be created (storage/private/hr/faces).');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
    if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('The photo could not be saved.');
    }
    return 'private:faces/' . $name;
}

/** Delete a stored private file (an old reference photo that was replaced). Old public files are left alone. */
function hr3_delete_stored(?string $stored, string $kind): void
{
    if (strncmp((string) $stored, 'private:', 8) === 0 && ($file = hr3_file_abs($stored, $kind)) !== null) {
        @unlink($file);
    }
}

/** The address that shows a stored file to whoever may see it. */
function hr3_file_url(string $kind, string $id): string
{
    return app_url('/include/hr3-file.php?kind=' . rawurlencode($kind) . '&id=' . rawurlencode($id));
}

/** Stream a file (call only after the permission check). Images and PDFs open in the browser. */
function hr3_send_file(string $file, string $downloadName): void
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file) ?: 'application/octet-stream';
    $allowed = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . (in_array($mime, $allowed, true) ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . filesize($file));
    header('Content-Disposition: ' . (in_array($mime, $allowed, true) ? 'inline' : 'attachment') . '; filename="'
        . preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) . ($extension !== '' ? '.' . $extension : '') . '"');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
    header('Cache-Control: private, no-store');
    readfile($file);
    exit;
}
