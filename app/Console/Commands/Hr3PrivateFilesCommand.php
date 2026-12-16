<?php

namespace App\Console\Commands;

use App\Hr3\TimeCheck\Hr3Files;
use App\Support\Db;
use App\Support\PrivateFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Move HR3 files that are still in the old public folders into private storage (legacy tools/hr3-private-files.php):
 * leave attachments, claim receipts, clock-in / clock-out photos and face reference photos. Each file is copied,
 * checked, written to the database as 'private:...', then the public copy is deleted once no row points to it.
 * Rows whose file no longer exists are reported and left as they are (the pages show "no file"). Without --apply it
 * only shows what would move.
 */
final class Hr3PrivateFilesCommand extends Command
{
    protected $signature = 'hr3:private-files
        {--claims-only : Process only claim receipts}
        {--apply : Move the files (without it nothing changes)}';

    protected $description = 'Move HR3 uploads still in public folders into private storage';

    /** kind, table, key, column, private folder */
    private const TARGETS = [
        ['leave', 'leave_requests', 'leave_request_id', 'attachment', 'leave'],
        ['claims', 'claim_attachments', 'attachment_id', 'file_path', 'claims'],
        ['attendance', 'attendance', 'attendance_id', 'clock_in_image', 'attendance'],
        ['attendance', 'attendance', 'attendance_id', 'clock_out_image', 'attendance'],
        ['faces', 'users', 'user_id', 'reference_image', 'faces'],
    ];

    private const ALLOWED = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'webp'];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $totals = ['moved' => 0, 'missing' => 0, 'skipped' => 0];
        $err = $this->getOutput()->getErrorStyle();
        $claimSources = [];
        $claimFailed = false;

        foreach (self::TARGETS as [$kind, $table, $key, $column, $folder]) {
            if ($this->option('claims-only') && $kind !== 'claims') {
                continue;
            }
            $rows = Db::all("SELECT $key AS id, $column AS stored FROM $table WHERE $column IS NOT NULL AND $column <> '' AND $column NOT LIKE 'private:%'");
            $moved = $missing = $skipped = 0;
            foreach ($rows as $row) {
                $source = Hr3Files::abs((string) $row['stored'], $kind);
                if ($source === null) {
                    $missing++;

                    continue;
                }
                $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
                if ($kind === 'claims') {
                    $claimSources[$source] = true;
                    if (! in_array($extension, ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'], true)) {
                        $extension = 'bin';
                    }
                }
                if (($kind !== 'claims' && ! in_array($extension, self::ALLOWED, true))
                    || ($kind === 'faces' && ! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true))) {
                    $skipped++;
                    $err->writeln("skip $table.$column {$row['id']}: .$extension is not an allowed type");

                    continue;
                }
                $relative = $folder === 'faces'
                    ? 'faces/'.bin2hex(random_bytes(16)).'.'.$extension
                    : $folder.'/'.date('Y', filemtime($source) ?: time()).'/'.bin2hex(random_bytes(16)).'.'.$extension;
                if (! $apply) {
                    $moved++;

                    continue;
                }
                $target = PrivateFile::path($relative);
                if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                    $this->error('cannot create '.dirname($target));

                    return self::FAILURE;
                }
                $hash = hash_file('sha256', $source);
                if ($hash === false || ! copy($source, $target) || $hash !== hash_file('sha256', $target)) {
                    @unlink($target);
                    $claimFailed = $claimFailed || $kind === 'claims';
                    $err->writeln("copy failed for $source");
                    $skipped++;

                    continue;
                }
                $updated = Db::exec("UPDATE $table SET $column = ? WHERE $key = ? AND $column = ?", ['private:'.$relative, $row['id'], $row['stored']]);
                if ($updated !== 1) {
                    @unlink($target);
                    $claimFailed = $claimFailed || $kind === 'claims';
                    $skipped++;

                    continue;
                }
                // Several rows may share one old file (copied attendance): delete it only when no row still points to it.
                if ($kind !== 'claims' && (int) Db::val("SELECT COUNT(*) FROM $table WHERE $column = ?", [$row['stored']]) === 0) {
                    @unlink($source);
                }
                $moved++;
            }
            $this->line(sprintf('%-18s %-16s %s %d, missing file %d, skipped %d', $table, $column, $apply ? 'moved' : 'would move', $moved, $missing, $skipped));
            $totals['moved'] += $moved;
            $totals['missing'] += $missing;
            $totals['skipped'] += $skipped;
        }

        // Recheck every remaining legacy row before removing copies, including alternate spellings of a path.
        if ($apply) {
            $protected = [];
            foreach (Db::all("SELECT file_path FROM claim_attachments WHERE file_path IS NOT NULL AND file_path NOT LIKE 'private:%'") as $row) {
                $source = Hr3Files::abs((string) $row['file_path'], 'claims');
                if ($source !== null) {
                    $protected[$source] = true;
                }
            }
        }
        $archived = 0;
        foreach (Hr3Files::legacyDirs()['claims'] as $directory) {
            if (! is_dir($directory)) {
                continue;
            }
            $resolved = realpath($directory);
            if (is_link($directory) || $resolved === false || ! Hr3Files::matchesClaimPath($directory, $resolved)) {
                $this->error('A legacy claim directory resolves outside its configured path.');
                $claimFailed = true;

                continue;
            }
            foreach (File::allFiles($resolved, true) as $file) {
                if (in_array($file->getFilename(), ['.gitkeep', '.gitignore', '.htaccess'], true)) {
                    continue;
                }
                $path = $file->getPathname();
                $resolvedFile = realpath($path);
                $source = str_replace('\\', '/', (string) $resolvedFile);
                if ($file->isLink() || $resolvedFile === false || ! Hr3Files::matchesClaimPath($path, $resolvedFile) || isset($protected[$source])) {
                    $claimFailed = true;

                    continue;
                }
                if (! $apply) {
                    $archived += (int) ! isset($claimSources[$source]);

                    continue;
                }
                if (! isset($claimSources[$source])) {
                    if (! $this->archiveClaim($source)) {
                        $claimFailed = true;
                        $this->error('Could not archive a legacy claim file.');

                        continue;
                    }
                    $archived++;
                }
                if (is_file($source) && ! @unlink($source)) {
                    $claimFailed = true;
                    $this->error('Could not remove a legacy claim copy.');
                }
            }
        }
        if ($archived > 0) {
            $this->info(($apply ? 'Archived' : 'Would archive')." $archived unreferenced claim file(s) in private storage.");
        }
        if ($claimFailed) {
            $this->error('Some legacy claim files could not be moved.');
        }

        // Photos left in the old folders that no database row points to (old test shots): reported, never deleted.
        $orphans = 0;
        foreach ($this->option('claims-only') ? [] : Hr3Files::legacyDirs() as $kind => $dirs) {
            if ($kind === 'claims') {
                continue;
            }
            foreach ($dirs as $dir) {
                foreach (is_dir($dir) ? (glob($dir.'/*') ?: []) : [] as $file) {
                    if (is_file($file) && basename($file) !== '.htaccess') {
                        $orphans++;
                    }
                }
            }
        }
        $this->line(($apply ? 'Done' : 'Dry run (add --apply to move)').": {$totals['moved']} file(s), {$totals['missing']} row(s) whose file is missing, "
            ."{$totals['skipped']} skipped. $orphans file(s) are still in the old public folders"
            .($apply ? ' (no row points to them; the web cannot open them; delete them by hand when you are sure).' : '.'));

        return $claimFailed ? self::FAILURE : self::SUCCESS;
    }

    private function archiveClaim(string $source): bool
    {
        $hash = hash_file('sha256', $source);
        if ($hash === false) {
            return false;
        }
        $target = PrivateFile::path('archived-claims/'.$hash);
        File::ensureDirectoryExists(dirname($target));
        if (is_file($target)) {
            return $hash === hash_file('sha256', $target);
        }

        $temporary = $target.'.'.bin2hex(random_bytes(8));
        try {
            return copy($source, $temporary) && $hash === hash_file('sha256', $temporary)
                && rename($temporary, $target);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
