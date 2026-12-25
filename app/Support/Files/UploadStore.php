<?php

namespace App\Support\Files;

use App\Exceptions\RuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;
use ZipArchive;

/**
 * Validates and stores private staff documents on the private_files disk (the legacy-compatible private directory).
 * Face photos (storeFace) still go straight to the folder the Python face service reads.
 */
final class UploadStore
{
    private const MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    /** @param list<string> $allowedExtensions */
    public function store(
        UploadedFile $file,
        string $folder,
        array $allowedExtensions = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'],
        int $maxBytes = 5 * 1024 * 1024,
    ): string {
        if (! $file->isValid()) {
            throw new RuleViolation(__('The upload failed. Please try again.'));
        }
        if ((int) $file->getSize() > $maxBytes) {
            throw new RuleViolation(__('The file is larger than :value1 MB.', ['value1' => round($maxBytes / 1048576)]));
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'doc') {
            throw new RuleViolation(__('Legacy .doc files are not accepted. Save the document as .docx and upload it again.'));
        }
        $allowed = array_values(array_filter(
            array_map(static fn (string $value): string => strtolower($value), $allowedExtensions),
            static fn (string $value): bool => $value !== 'doc',
        ));
        if (! in_array($extension, $allowed, true) || ! isset(self::MIME_TYPES[$extension])) {
            throw new RuleViolation(__('Allowed file types: :value1.', ['value1' => strtoupper(implode(', ', $allowed))]));
        }

        $path = $file->getRealPath();
        if (! is_string($path) || $path === '') {
            throw new RuleViolation(__('The uploaded file could not be read. Please try again.'));
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        if (! in_array($mime, self::MIME_TYPES[$extension], true)) {
            throw new RuleViolation(__('The file content does not match its type. Please upload a real :value1 file.', ['value1' => strtoupper($extension)]));
        }

        if ($extension === 'pdf') {
            $this->validatePdf($path);
        } elseif ($extension === 'docx') {
            $this->validateDocx($path);
        } else {
            $this->normalizeImage($path);
        }
        $this->scan($path);

        $folder = preg_replace('/[^a-z]/', '', strtolower($folder)) ?? '';
        if ($folder === '') {
            throw new RuleViolation(__('The upload category is invalid.'));
        }
        $relative = $folder.'/'.date('Y').'/'.bin2hex(random_bytes(16)).'.'.$extension;
        try {
            // The private_files disk creates the year folder itself and throws on failure ('throw' => true).
            $saved = Storage::disk('private_files')->putFileAs(dirname($relative), $file, basename($relative));
        } catch (Throwable $exception) {
            Log::error('Private upload could not be saved.', ['exception' => $exception]);
            $saved = false;
        }
        if ($saved === false) {
            throw new RuleViolation(__('Could not save the file. Please try again.'));
        }

        return $relative;
    }

    /** Reject PDF scripts, launch actions, and embedded files before preserving the document. */
    public function validatePdf(string $path): void
    {
        $contents = @file_get_contents($path);
        if (! is_string($contents) || ! str_starts_with($contents, '%PDF-')) {
            throw new RuleViolation(__('This is not a readable PDF file.'));
        }
        $inspection = $contents;
        if (function_exists('gzuncompress') && preg_match_all('~stream\r?\n(.*?)\r?\nendstream~s', $contents, $streams)) {
            $expanded = 0;
            foreach ($streams[1] as $stream) {
                $remaining = 50 * 1048576 - $expanded;
                if ($remaining <= 0) {
                    throw new RuleViolation(__('This PDF has streams that expand beyond 50 MB. Save a smaller, plain PDF and upload it again.'));
                }
                $decoded = @gzuncompress($stream, $remaining);
                if (! is_string($decoded) && function_exists('gzinflate')) {
                    $decoded = @gzinflate($stream, $remaining);
                }
                if (is_string($decoded)) {
                    $expanded += strlen($decoded);
                    $inspection .= "\n".$decoded;
                }
            }
        }
        $inspection = preg_replace_callback('~#([0-9a-f]{2})~i', static fn (array $match): string => chr((int) hexdec($match[1])), $inspection) ?? $inspection;
        if (preg_match('~/(?:JavaScript|JS|Launch|EmbeddedFiles?)\b~i', $inspection)) {
            throw new RuleViolation(__('This PDF contains scripts or hidden files. Save it again as a plain PDF and upload that.'));
        }
    }

    /** Reject macro-enabled or oversized DOCX archives. */
    public function validateDocx(string $path): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuleViolation(__('DOCX uploads need the PHP ZIP extension enabled.'));
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuleViolation(__('This DOCX file is damaged. Save it again in Word and upload it.'));
        }
        try {
            if ($zip->numFiles > 500) {
                throw new RuleViolation(__('This DOCX contains too many internal files. Save a clean copy in Word and upload it.'));
            }
            $expanded = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = (string) ($stat['name'] ?? '');
                if (preg_match('~(^|/)vbaProject\.bin$~i', $name)) {
                    throw new RuleViolation(__('Macro-enabled documents are not accepted. Save a macro-free .docx copy and upload it.'));
                }
                $expanded += (int) ($stat['size'] ?? 0);
                if ($expanded > 50 * 1048576) {
                    throw new RuleViolation(__('This DOCX expands beyond 50 MB. Save a smaller copy and upload it.'));
                }
            }
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
                throw new RuleViolation(__('This file is not a valid DOCX document.'));
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * hr3_store_face(): a clock-in reference photo (JPG, PNG or WebP, up to 5 MB), cleaned and virus-scanned, stored as
     * 'private:faces/<32 hex>.<ext>' in the folder the Python face service reads (Hr3Files::faceDir()).
     */
    public function storeFace(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        if (! $file->isValid() || ! is_string($path) || $path === '') {
            throw new RuleViolation(__('The photo upload failed. Please try again.'));
        }
        if ((int) $file->getSize() > 5 * 1024 * 1024) {
            throw new RuleViolation(__('The photo is larger than 5 MB.'));
        }
        $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        if (! isset($types[$mime])) {
            throw new RuleViolation(__('The photo must be a JPG, PNG or WebP image.'));
        }
        $this->normalizeImage($path, true);
        $this->scan($path);
        $relative = 'faces/'.bin2hex(random_bytes(16)).'.'.$types[$mime];
        $destination = $this->privatePath($relative);
        if (! is_dir(dirname($destination)) && ! @mkdir(dirname($destination), 0755, true) && ! is_dir(dirname($destination))) {
            throw new RuleViolation(__('The face photo folder cannot be created (storage/private/hr/faces).'));
        }
        try {
            $file->move(dirname($destination), basename($destination));
        } catch (Throwable $exception) {
            Log::error('Face photo could not be saved.', ['exception' => $exception]);
            throw new RuleViolation(__('The photo could not be saved.'));
        }

        return 'private:'.$relative;
    }

    /** Resolve a previously stored path after the caller has checked permissions. */
    public function resolve(string $relative): string
    {
        if (! preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.(pdf|docx?|jpe?g|png)$~', $relative)) {
            abort(404, 'File not found.');
        }
        $disk = Storage::disk('private_files');
        if (! $disk->exists($relative)) {
            abort(404, 'File not found.');
        }

        return $disk->path($relative);
    }

    private function privatePath(string $relative): string
    {
        return rtrim((string) config('filesystems.disks.private_files.root', storage_path('private/hr')), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($relative, '/\\'));
    }

    private function normalizeImage(string $path, bool $webp = false): void
    {
        $size = @getimagesize($path);
        $webpType = $webp && defined('IMAGETYPE_WEBP') ? IMAGETYPE_WEBP : -1;
        if (! $size || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, $webpType], true)
            || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > 40000000) {
            throw new RuleViolation(__('That image is invalid or too large to process. Please save it as a JPG or PNG and try again.'));
        }
        if (! function_exists('imagecreatefromjpeg') || ! function_exists('imagecreatefrompng')
            || ($size[2] === $webpType && ! function_exists('imagecreatefromwebp'))) {
            throw new RuleViolation(__('Photo uploads need the PHP GD extension enabled so hidden photo data can be removed.'));
        }
        $image = match ($size[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            $webpType => @imagecreatefromwebp($path),
            default => @imagecreatefromjpeg($path),
        };
        if (! $image) {
            throw new RuleViolation(__('That image could not be read. Please upload a JPG or PNG photo.'));
        }
        if ($size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($path);
            $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
                3 => imagerotate($image, 180, 0),
                6 => imagerotate($image, -90, 0),
                8 => imagerotate($image, 90, 0),
                default => null,
            };
            if ($rotated) {
                imagedestroy($image);
                $image = $rotated;
            }
        }
        if ($size[2] === IMAGETYPE_PNG) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
        $saved = match ($size[2]) {
            IMAGETYPE_PNG => imagepng($image, $path, 6),
            $webpType => imagewebp($image, $path, 90),
            default => imagejpeg($image, $path, 90),
        };
        imagedestroy($image);
        if (! $saved) {
            throw new RuleViolation(__('Could not clean the photo before saving it. Please try again.'));
        }
    }

    private function scan(string $path): void
    {
        $scanner = null;
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $candidate = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'clamdscan';
            if (is_executable($candidate)) {
                $scanner = $candidate;
                break;
            }
        }
        if ($scanner === null || ! function_exists('proc_open')) {
            return;
        }

        $process = @proc_open([$scanner, '--fdpass', '--no-summary', '--infected', $path], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            Log::notice('ClamAV scanner could not start; the upload was not scanned.');

            return;
        }
        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status === 1) {
            throw new RuleViolation(__('The uploaded file was flagged by the virus scanner. Choose a clean file.'));
        }
        if ($status !== 0) {
            Log::notice('ClamAV scan did not finish; the upload was not scanned.', ['output' => trim((string) $stderr.' '.(string) $stdout)]);
        }
    }
}
