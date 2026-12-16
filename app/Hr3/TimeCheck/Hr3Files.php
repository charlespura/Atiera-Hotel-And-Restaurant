<?php

namespace App\Hr3\TimeCheck;

use App\Support\PrivateFile;
use RuntimeException;

/**
 * legacy app/Hr3/files.php, the parts the clock-in kiosk uses: where a stored HR3 file is on disk, and storing a
 * camera photo privately.
 *   Stored value  'private:<folder>/<year>/<32 hex>.<ext>' (faces: 'private:faces/<32 hex>.<ext>').
 *   Old values    paths into the old public folders, found by file name inside those folders.
 */
final class Hr3Files
{
    public const PATTERN = '~\A(?:(?:leave|claims|attendance)/\d{4}/[a-f0-9]{32}\.(?:pdf|jpe?g|png|docx?)|claims/\d{4}/[a-f0-9]{32}\.bin|faces/[a-f0-9]{32}\.(?:jpe?g|png|webp))\z~';

    /** @return array<string, list<string>> hr3_legacy_dirs(): the old public upload folders, now under public/ */
    public static function legacyDirs(): array
    {
        $p = public_path();

        return [
            'leave' => [$p.'/uploads/leave_attachments'],
            'claims' => [$p.'/hr3/claims/uploads', $p.'/claims/uploads', PrivateFile::path('legacy-claims')],
            'attendance' => [$p.'/hr3/time-check/AtieraHr3/uploads/attenance/clock_in', $p.'/hr3/time-check/AtieraHr3/uploads/attenance/clock_out',
                $p.'/uploads/attenance/clock_in', $p.'/uploads/attenance/clock_out', $p.'/uploads/attendance/clock_in', $p.'/uploads/attendance/clock_out',
                $p.'/hr3/time-check/uploads/attendance/clock_in', $p.'/hr3/time-check/uploads/attendance/clock_out'],
            'faces' => [$p.'/uploads/reference_image', $p.'/hr3/time-check/uploads/reference_image'],
        ];
    }

    /** hr3_face_dir(): the folder the Python face service reads reference photos from. */
    public static function faceDir(): string
    {
        return PrivateFile::path('faces');
    }

    /** hr3_file_abs(): the file on disk for a stored value, or null. */
    public static function abs(?string $stored, string $kind): ?string
    {
        $stored = trim((string) $stored);
        if ($stored === '') {
            return null;
        }
        if (str_starts_with($stored, 'private:')) {
            $relative = substr($stored, 8);
            if (! preg_match(self::PATTERN, $relative)) {
                return null;
            }
            $file = PrivateFile::path($relative);

            return is_file($file) ? $file : null;
        }
        $name = basename(str_replace('\\', '/', $stored));
        $pattern = $kind === 'claims' ? '/^[\pL\pM\pN._ ()-]+$/u' : '/^[A-Za-z0-9._ -]+$/';
        if ($name === '' || $name === '.' || $name === '..' || ! preg_match($pattern, $name)) {
            return null;
        }
        foreach (self::legacyDirs()[$kind] ?? [] as $dir) {
            $path = $dir.'/'.$name;
            if ($kind === 'claims') {
                $resolved = realpath($path);
                if ($resolved === false || ! self::matchesClaimPath($path, $resolved) || is_link($path)) {
                    continue;
                }
                $path = str_replace('\\', '/', $resolved);
            }
            if (is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function matchesClaimPath(string $path, string $resolved): bool
    {
        $path = str_replace('\\', '/', $path);
        $resolved = str_replace('\\', '/', $resolved);

        return DIRECTORY_SEPARATOR === '\\' ? strcasecmp($path, $resolved) === 0 : $path === $resolved;
    }

    /** hr3_store_photo(): a clock-in or clock-out camera photo (JPEG bytes), re-encoded and stored privately. */
    public static function storePhoto(string $jpeg): string
    {
        if ($jpeg === '' || (new \finfo(FILEINFO_MIME_TYPE))->buffer($jpeg) !== 'image/jpeg') {
            throw new RuntimeException('The camera photo is not a JPEG image.');
        }
        // Re-encoding keeps only the pixels, so a clock-in photo is not virus-scanned (that would slow every clock-in).
        $image = @imagecreatefromstring($jpeg);
        if ($image === false) {
            throw new RuntimeException('The attendance photo could not be processed.');
        }
        ob_start();
        $saved = imagejpeg($image, null, 90);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);
        if (! $saved || $jpeg === '') {
            throw new RuntimeException('The attendance photo could not be processed.');
        }
        $relative = 'attendance/'.date('Y').'/'.bin2hex(random_bytes(16)).'.jpg';
        $target = PrivateFile::path($relative);
        if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
            throw new RuntimeException('The attendance photo folder cannot be created (storage/private/hr).');
        }
        if (file_put_contents($target, $jpeg, LOCK_EX) === false) {
            throw new RuntimeException('The attendance photo cannot be saved.');
        }

        return 'private:'.$relative;
    }
}
