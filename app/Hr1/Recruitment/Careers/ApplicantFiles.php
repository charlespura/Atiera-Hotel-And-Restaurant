<?php

namespace App\Hr1\Recruitment\Careers;

use App\Exceptions\RuleViolation;
use App\Models\Applicant;
use App\Support\Files\UploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class ApplicantFiles
{
    public function __construct(private UploadStore $uploads) {}

    public function store(UploadedFile $file, string $folder): string
    {
        $this->checkBudget($file->getSize() ?: 0);

        return $this->track($this->uploads->store($file, $folder, ['pdf', 'docx'], 5 * 1024 * 1024));
    }

    public function storeRequirement(UploadedFile $file): string
    {
        $this->checkBudget($file->getSize() ?: 0);

        return $this->track($this->uploads->store($file, 'requirements', ['pdf', 'jpg', 'jpeg', 'png'], 5 * 1024 * 1024));
    }

    public function copy(string $relative, string $folder): string
    {
        $source = $this->resolve($relative);
        $this->checkBudget((int) filesize($source));
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        $folder = preg_replace('/[^a-z]/', '', strtolower($folder)) ?: '';
        if ($folder === '') {
            throw new RuleViolation(__('The upload category is invalid.'));
        }
        $copy = $folder.'/'.date('Y').'/'.bin2hex(random_bytes(16)).'.'.$extension;
        $root = rtrim((string) config('filesystems.disks.private_files.root'), DIRECTORY_SEPARATOR);
        $target = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $copy);
        File::ensureDirectoryExists(dirname($target), 0775, true);
        if (! @copy($source, $target)) {
            throw new RuleViolation(__('Could not attach your saved file. Please try again.'));
        }

        return $this->track($copy);
    }

    public function resolve(string $relative): string
    {
        if (! preg_match('~^(?:applicantprofile|resumes|coverletters|requirements)/\d{4}/[a-f0-9]{32}\.(?:pdf|docx|jpg|jpeg|png)$~', $relative)) {
            abort(404, 'File not found.');
        }

        return $this->uploads->resolve($relative);
    }

    public function delete(?string $relative): void
    {
        if (! is_string($relative) || $relative === '') {
            return;
        }
        try {
            $this->resolve($relative); // only names the upload code writes; a missing file stops here
            Storage::disk('private_files')->delete($relative);
            $pending = request()->attributes->get('careers.pending_uploads', []);
            unset($pending[$relative]);
            request()->attributes->set('careers.pending_uploads', $pending);
        } catch (HttpExceptionInterface) {
        } catch (\Throwable $exception) {
            Log::warning('An applicant file could not be deleted.', ['path' => $relative, 'exception' => $exception]);
        }
    }

    private function track(string $relative): string
    {
        $pending = request()->attributes->get('careers.pending_uploads', []);
        $pending[$relative] = (int) filesize($this->resolve($relative));
        request()->attributes->set('careers.pending_uploads', $pending);

        return $relative;
    }

    public function checkBudget(int $incomingBytes, ?string $excludePath = null): void
    {
        $applicant = auth('applicant')->user();
        if (! $applicant instanceof Applicant) {
            throw new RuleViolation(__('Sign in to the careers portal before uploading a file.'));
        }
        $applicantId = $applicant->applicant_id;
        $bucket = 'careers:upload:'.hash('sha256', (string) request()->ip());
        if (RateLimiter::tooManyAttempts($bucket, 20)) {
            throw new RuleViolation(__('You have uploaded the maximum number of files for this hour. Please try again later.'));
        }
        RateLimiter::hit($bucket, 3600);
        $rows = DB::select(
            'SELECT path FROM (
                SELECT resume_path AS path FROM applicants WHERE applicant_id = ?
                UNION ALL SELECT cover_letter_path FROM applicants WHERE applicant_id = ?
                UNION ALL SELECT resume_path FROM applications WHERE applicant_id = ?
                UNION ALL SELECT cover_letter_path FROM applications WHERE applicant_id = ?
                UNION ALL SELECT d.file_path FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id WHERE a.applicant_id = ?
            ) files WHERE path IS NOT NULL AND path <> \'\'',
            [$applicantId, $applicantId, $applicantId, $applicantId, $applicantId],
        );
        $paths = [];
        foreach ($rows as $row) {
            $path = (string) $row->path;
            if ($path !== '' && $path !== $excludePath) {
                $paths[$path] = true;
            }
        }
        $bytes = 0;
        foreach (array_keys($paths) as $path) {
            try {
                $bytes += (int) filesize($this->resolve($path));
            } catch (\Throwable) {
            }
        }
        // Files created earlier in this request may not yet have database rows.
        $pending = request()->attributes->get('careers.pending_uploads', []);
        foreach ($pending as $path => $size) {
            if (! isset($paths[$path])) {
                $bytes += $size;
                $paths[$path] = true;
            }
        }
        if (count($paths) >= 20) {
            throw new RuleViolation(__('You can keep up to 20 files in your careers account. Remove an old file before uploading another.'));
        }
        if ($bytes + max(0, $incomingBytes) > 30 * 1024 * 1024) {
            throw new RuleViolation(__('Your careers files can use up to 30 MB in total. Remove an old file or choose a smaller file.'));
        }
    }

    public function displayName(UploadedFile $file): string
    {
        $name = preg_replace('/[^\pL\pN ._()-]/u', '_', basename($file->getClientOriginalName())) ?: 'document';

        return mb_substr($name, 0, 120);
    }
}
