<?php

namespace App\Console\Commands;

use App\Support\Db;
use App\Support\PrivateFile;

/**
 * Applicant data retention (legacy tools/cron/hr1-retention.php): applications rejected or withdrawn more than a year ago
 * (never hired) are deleted with their files, then applicant accounts older than a year with no application left.
 */
final class ApplicantRetentionCommand extends TrackedCommand
{
    protected $signature = 'hr1:retention {--dry-run} {--by=cron}';

    protected $description = 'Delete job applications rejected or withdrawn more than a year ago';

    protected string $jobKey = 'hr1_retention';

    private const FILE = '~^[a-z]+/\d{4}/[a-f0-9]{32}\.[a-z]+$~';

    protected function work(): void
    {
        $dryRun = $this->dryRun();
        $yearAgo = now()->subYear()->format('Y-m-d H:i:s');
        $old = Db::all("SELECT a.application_id, a.reference_no, a.resume_path, a.cover_letter_path, a.applicant_id FROM applications a
                         WHERE a.stage IN ('Rejected', 'Withdrawn') AND a.employee_id IS NULL AND a.updated_at < ?", [$yearAgo]);
        $files = 0;
        foreach ($old as $app) {
            $paths = array_merge(array_filter([$app['resume_path'], $app['cover_letter_path']]),
                array_column(Db::all('SELECT file_path FROM applicant_documents WHERE application_id = ? AND file_path IS NOT NULL', [$app['application_id']]), 'file_path'));
            $this->say(($dryRun ? '[dry-run] ' : '')."Deleting {$app['reference_no']} (".count($paths).' file(s))');
            if ($dryRun) {
                continue;
            }
            $files += $this->deleteFiles($paths);
            Db::exec('DELETE FROM applications WHERE application_id = ?', [$app['application_id']]); // cascades history, interviews, offers, documents
        }
        $accounts = 0;
        if (! $dryRun) {
            foreach (Db::all('SELECT ap.applicant_id, ap.resume_path, ap.cover_letter_path FROM applicants ap LEFT JOIN applications a ON a.applicant_id = ap.applicant_id
                                WHERE a.application_id IS NULL AND ap.created_at < ?', [$yearAgo]) as $account) {
                $files += $this->deleteFiles(array_filter([$account['resume_path'], $account['cover_letter_path']]));
                $accounts += Db::exec('DELETE FROM applicants WHERE applicant_id = ?', [$account['applicant_id']]);
            }
        }
        $this->say(sprintf('%s%d application(s), %d file(s), %d empty applicant account(s) removed.', $dryRun ? '[dry-run] ' : '', $dryRun ? 0 : count($old), $files, $accounts));
    }

    /** @param array<int, string|null> $paths */
    private function deleteFiles(array $paths): int
    {
        $deleted = 0;
        foreach ($paths as $relative) {
            $relative = (string) $relative;
            $path = PrivateFile::path($relative);
            if (preg_match(self::FILE, $relative) && is_file($path) && unlink($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
