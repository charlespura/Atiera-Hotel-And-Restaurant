<?php

namespace App\Console\Commands;

use App\Hr3\TimeCheck\Hr3Files;
use App\Support\Db;
use App\Support\PrivateFile;
use Illuminate\Console\Command;

/**
 * Move HR3 files that are still in the old public folders into private storage (legacy tools/hr3-private-files.php):
 * leave attachments, claim receipts, clock-in / clock-out photos and face reference photos. Each file is copied,
 * checked, written to the database as 'private:...', then the public copy is deleted once no row points to it.
 * Rows whose file no longer exists are reported and left as they are (the pages show "no file"). Without --apply it
 * only shows what would move.
 */
final class Hr3PrivateFilesCommand extends Command
{
    protected $signature = 'hr3:private-files {--apply : Move the files (without it nothing changes)}';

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

        foreach (self::TARGETS as [$kind, $table, $key, $column, $folder]) {
            $rows = Db::all("SELECT $key AS id, $column AS stored FROM $table WHERE $column IS NOT NULL AND $column <> '' AND $column NOT LIKE 'private:%'");
            $moved = $missing = $skipped = 0;
            foreach ($rows as $row) {
                $source = Hr3Files::abs((string) $row['stored'], $kind);
                if ($source === null) {
                    $missing++;

                    continue;
                }
                $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
                if (! in_array($extension, self::ALLOWED, true) || ($kind === 'faces' && ! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true))) {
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
                if (! copy($source, $target) || sha1_file($source) !== sha1_file($target)) {
                    @unlink($target);
                    $err->writeln("copy failed for $source");
                    $skipped++;

                    continue;
                }
                Db::exec("UPDATE $table SET $column = ? WHERE $key = ? AND $column = ?", ['private:'.$relative, $row['id'], $row['stored']]);
                // Several rows may share one old file (copied attendance): delete it only when no row still points to it.
                if ((int) Db::val("SELECT COUNT(*) FROM $table WHERE $column = ?", [$row['stored']]) === 0) {
                    @unlink($source);
                }
                $moved++;
            }
            $this->line(sprintf('%-18s %-16s %s %d, missing file %d, skipped %d', $table, $column, $apply ? 'moved' : 'would move', $moved, $missing, $skipped));
            $totals['moved'] += $moved;
            $totals['missing'] += $missing;
            $totals['skipped'] += $skipped;
        }

        // Photos left in the old folders that no database row points to (old test shots): reported, never deleted.
        $orphans = 0;
        foreach (Hr3Files::legacyDirs() as $dirs) {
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

        return self::SUCCESS;
    }
}
