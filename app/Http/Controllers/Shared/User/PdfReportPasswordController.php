<?php

/**
 * Settings > Export protection (formerly "PDF Report Passwords").
 * Admins choose, per report, whether exported PDF / Excel / CSV files get a one-time password,
 * and can look up the password of a recent export. Fixed shared passwords are no longer used.
 * See app/Support/system/export.php and docs/report-exports.md.
 * (/shared/user/pdf-report-password.php through public/router.php, which signs the user in first.)
 * The rules are in app/Shared/User/ExportProtectionService.php; the page is resources/views/shared/user/pdf-report-password.php.
 */

use Atiera\Shared\User\ExportProtectionService;

require_once APP_ROOT . '/app/Support/system/hr.php';

$canManage = hr_can('report.password.manage');
$exports = new ExportProtectionService();
$reports = $exports->reports();
$ready = true;
$revealed = null;

if (hr_is_post()) {
    hr_csrf_check();
    if (!$canManage) {
        hr_forbidden('Only administrators can change export protection.');
    }
    try {
        if (hr_in('action') === 'save') {
            $changed = $exports->save((array) ($_POST['level'] ?? []), $_SESSION['user_id']);
            if ($changed) {
                hr_flash('success', 'Export protection saved for ' . count($changed) . ' report(s).');
            } else {
                hr_flash('info', 'Nothing changed.');
            }
            hr_redirect(hr_self());
        }
        if (hr_in('action') === 'reveal') {
            $revealed = $exports->reveal(hr_in('export_id'));
        }
    } catch (Throwable $error) {
        error_log('Export protection page: ' . $error->getMessage());
        hr_flash('danger', 'Could not save. Import database/migrations/20261124_export_protection.sql first.');
        hr_redirect(hr_self());
    }
}

$levels = [];
$recent = [];
try {
    $levels = $exports->levels();
    $search = hr_get('q');
    $recent = $exports->recent($search);
} catch (Throwable $error) {
    $ready = false;
}
$modules = ['HR1' => 'HR1 · Talent Acquisition', 'HR2' => 'HR2 · Talent Development', 'HR3' => 'HR3 · Workforce', 'HR4' => 'HR4 · Compensation and HCM',
    'ESS' => 'Self-Service', 'ADM' => 'ADM · Administrative', 'CORE1' => 'CORE1 · Hotel', 'CORE2' => 'CORE2 · Restaurant', 'LOG1' => 'LOG1 · Logistics 1', 'LOG2' => 'LOG2 · Fleet', 'FIN' => 'FIN · Financials', 'SYS' => 'System'];
$levelTone = ['none' => 'neutral', 'password' => 'info', 'confirm' => 'purple'];

require APP_ROOT . '/resources/views/shared/user/pdf-report-password.php';
