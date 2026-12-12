<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * hr_send_private_file(): HR files kept outside public/ (legacy/storage/private/hr), sent after the caller's
 * permission check. Only names the upload code writes are accepted (kind/year/32 hex characters); PDFs and images
 * open in the browser, Word files download.
 */
final class PrivateFile
{
    public static function path(string $relative): string
    {
        return rtrim((string) config('filesystems.disks.legacy_private.root', base_path('legacy/storage/private/hr')), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relative, '/\\'));
    }

    public static function send(string $relative, string $downloadName): BinaryFileResponse
    {
        abort_unless((bool) preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.(pdf|docx?|jpe?g|png)$~', $relative), 404, 'File not found.');
        $path = self::path($relative);
        abort_unless(is_file($path), 404, 'File not found.');
        $extension = pathinfo($relative, PATHINFO_EXTENSION);
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName).'.'.$extension;
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        return in_array($extension, ['pdf', 'jpg', 'jpeg', 'png'], true)
            ? response()->file($path, $headers + ['Content-Disposition' => 'inline; filename="'.$safeName.'"'])
            : response()->download($path, $safeName, $headers);
    }
}
