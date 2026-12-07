<?php

/**
 * Move HR3 files that are still in public folders into private storage (app/Support/hr3/files.php):
 * leave attachments, claim receipts, clock-in / clock-out photos and face reference photos.
 * Each file is copied, checked, written to the database as 'private:...', then the public copy is deleted.
 * Database rows whose file no longer exists are reported and left as they are (the pages show "no file").
 *
 *   php tools/hr3_private_files.php           show what would move (nothing changes)
 *   php tools/hr3_private_files.php --apply   move them
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
putenv('HR3_AUDIT_DISABLED=1');
require_once dirname(__DIR__) . '/app/Support/hr3/files.php';

$apply = in_array('--apply', $argv, true);
$targets = [
    // kind, table, key, column, private folder
    ['leave', 'leave_requests', 'leave_request_id', 'attachment', 'leave'],
    ['claims', 'claim_attachments', 'attachment_id', 'file_path', 'claims'],
    ['attendance', 'attendance', 'attendance_id', 'clock_in_image', 'attendance'],
    ['attendance', 'attendance', 'attendance_id', 'clock_out_image', 'attendance'],
    ['faces', 'users', 'user_id', 'reference_image', 'faces'],
];
$allowed = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx', 'webp'];
$totals = ['moved' => 0, 'missing' => 0, 'skipped' => 0];

foreach ($targets as [$kind, $table, $key, $column, $folder]) {
    $rows = hr_all("SELECT $key AS id, $column AS stored FROM $table WHERE $column IS NOT NULL AND $column <> '' AND $column NOT LIKE 'private:%'");
    $moved = $missing = $skipped = 0;
    foreach ($rows as $row) {
        $source = hr3_file_abs((string) $row['stored'], $kind);
        if ($source === null) {
            $missing++;
            continue;
        }
        $extension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if (!in_array($extension, $allowed, true) || ($kind === 'faces' && !in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true))) {
            $skipped++;
            fwrite(STDERR, "skip $table.$column {$row['id']}: .$extension is not an allowed type\n");
            continue;
        }
        $relative = $folder === 'faces'
            ? 'faces/' . bin2hex(random_bytes(16)) . '.' . $extension
            : $folder . '/' . date('Y', filemtime($source) ?: time()) . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
        if (!$apply) {
            $moved++;
            continue;
        }
        $target = hr_private_path($relative);
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
            fwrite(STDERR, "cannot create " . dirname($target) . "\n");
            exit(1);
        }
        if (!copy($source, $target) || sha1_file($source) !== sha1_file($target)) {
            @unlink($target);
            fwrite(STDERR, "copy failed for $source\n");
            $skipped++;
            continue;
        }
        hr_exec("UPDATE $table SET $column = ? WHERE $key = ? AND $column = ?", ['private:' . $relative, $row['id'], $row['stored']]);
        // Several rows may share one old file (copied attendance): delete it only when no row still points to it.
        $stillUsed = (int) hr_val("SELECT COUNT(*) FROM $table WHERE $column = ?", [$row['stored']]);
        if ($stillUsed === 0) {
            @unlink($source);
        }
        $moved++;
    }
    printf("%-18s %-16s %s %d, missing file %d, skipped %d\n", $table, $column, $apply ? 'moved' : 'would move', $moved, $missing, $skipped);
    $totals['moved'] += $moved;
    $totals['missing'] += $missing;
    $totals['skipped'] += $skipped;
}

// Photos left in the old folders that no database row points to (old test shots): reported, never deleted.
$orphans = 0;
foreach (hr3_legacy_dirs() as $dirs) {
    foreach ($dirs as $dir) {
        foreach (is_dir($dir) ? (glob($dir . '/*') ?: []) : [] as $file) {
            if (is_file($file) && basename($file) !== '.htaccess') {
                $orphans++;
            }
        }
    }
}
echo ($apply ? 'Done' : 'Dry run (add --apply to move)') . ": {$totals['moved']} file(s), {$totals['missing']} row(s) whose file is missing, "
    . "{$totals['skipped']} skipped. $orphans file(s) are still in the old public folders"
    . ($apply ? ' (no row points to them; the web cannot open them; delete them by hand when you are sure).' : '.') . "\n";
