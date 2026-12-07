<?php

/**
 * HR1 data retention (Data Privacy Act): deletes applications that were Rejected or Withdrawn
 * more than 1 year ago, their uploaded files, and applicant accounts left with no applications
 * (with the resume and cover letter saved on their careers profile).
 * Hired applicants are kept (their records live on in the employee 201 file).
 *
 * Run daily from cron:
 *   php tools/cron/hr1-retention.php            (live server database settings)
 *   php tools/cron/hr1-retention.php --local    (XAMPP localhost settings)
 *   add --dry-run to only print what would be deleted
 */
if (PHP_SAPI !== 'cli' && !defined('APP_CRON_WEB_RUN')) {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__, 2) . '/app/Support/system/cron-status.php';
cron_status_begin('hr1_retention'); // last run and result for Settings → Monitoring & maintenance
$args = array_slice($argv, 1);
if (in_array('--local', $args, true)) {
    // The database config chooses local settings from the host name.
    $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = 'localhost';
}
$dryRun = in_array('--dry-run', $args, true);

require_once dirname(__DIR__, 2) . '/app/Support/system/hr.php';

$old = hr_all(
    "SELECT a.application_id, a.reference_no, a.resume_path, a.cover_letter_path, a.applicant_id
       FROM applications a
      WHERE a.stage IN ('Rejected', 'Withdrawn') AND a.employee_id IS NULL
        AND a.updated_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)"
);
$files = 0;
foreach ($old as $app) {
    $paths = array_merge(array_filter([$app['resume_path'], $app['cover_letter_path']]), array_column(hr_all('SELECT file_path FROM applicant_documents WHERE application_id = ? AND file_path IS NOT NULL', [$app['application_id']]), 'file_path'));
    echo ($dryRun ? '[dry-run] ' : '') . "Deleting {$app['reference_no']} (" . count($paths) . " file(s))\n";
    if ($dryRun) {
        continue;
    }
    foreach ($paths as $relative) {
        $path = hr_private_path($relative);
        if (preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.[a-z]+$~', $relative) && is_file($path) && unlink($path)) {
            $files++;
        }
    }
    hr_exec('DELETE FROM applications WHERE application_id = ?', [$app['application_id']]); // cascades history, interviews, offers, documents
}
// Applicant accounts with no applications left, and the resume / cover letter saved on their profile.
$emptyAccounts = hr_all(
    'SELECT ap.applicant_id, ap.resume_path, ap.cover_letter_path FROM applicants ap LEFT JOIN applications a ON a.applicant_id = ap.applicant_id
      WHERE a.application_id IS NULL AND ap.created_at < DATE_SUB(NOW(), INTERVAL 1 YEAR)'
);
$accounts = 0;
foreach ($dryRun ? [] : $emptyAccounts as $account) {
    foreach (array_filter([$account['resume_path'], $account['cover_letter_path']]) as $relative) {
        $path = hr_private_path($relative);
        if (preg_match('~^[a-z]+/\d{4}/[a-f0-9]{32}\.[a-z]+$~', $relative) && is_file($path) && unlink($path)) {
            $files++;
        }
    }
    $accounts += hr_exec('DELETE FROM applicants WHERE applicant_id = ?', [$account['applicant_id']]);
}
echo sprintf("%s%d application(s), %d file(s), %d empty applicant account(s) removed.\n", $dryRun ? '[dry-run] ' : '', $dryRun ? 0 : count($old), $files, $accounts);
