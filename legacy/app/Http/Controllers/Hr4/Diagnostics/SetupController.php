<?php

/**
 * HR4 Diagnostic Scheduling setup: partner clinic branches (the list the scheduling form offers and the
 * email the referral slip goes to), check-up packages, and the referral slip signatories and email copies.
 * (/hr4/diagnostics/setup.php through public/router.php, which signs the user in first.)
 * The rules are in app/Hr4/Diagnostics/SetupService.php; the page is resources/views/hr4/diagnostics/setup.php.
 */

use Atiera\Hr4\Diagnostics\SetupService;

require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
hr_require('diagnostic.setup');

$setup = new SetupService();

$tabs = ['branches' => 'Branch / location setup', 'packages' => 'Packages', 'signatories' => 'Signatories & email'];
$tab = isset($tabs[hr_in('tab')]) ? hr_in('tab') : 'branches';

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'save_branch') {
            hr_flash('success', $setup->saveBranch(array_combine(SetupService::BRANCH_FIELDS, array_map(static fn ($key) => hr_in($key), SetupService::BRANCH_FIELDS))));
        }

        if (in_array($action, ['activate', 'deactivate'], true)) {
            $message = $setup->setActive(hr_in('branch_id'), $action === 'activate');
            if ($message !== null) {
                hr_flash('success', $message);
            }
        }

        if ($action === 'save_package') {
            $setup->savePackage(hr_in('package_id'), hr_in('name'), hr_in('tests'), isset($_POST['is_active']));
            hr_flash('success', 'Package saved. New referral slips use it; slips already sent stay as they are.');
        }

        if ($action === 'save_signatories') {
            $fields = ['signatory_employee', 'cc_emails', 'alt_signatory_name', 'alt_signatory_title', 'clinic_inbox', 'bill_to'];
            $setup->saveSignatories(array_combine($fields, array_map(static fn ($key) => hr_in($key), $fields)), $_FILES);
            hr_flash('success', 'Signatories and email settings saved.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        if ($action === 'save_branch') {
            // Keep what was typed so the person can fix it instead of starting again.
            $_SESSION['diag_branch_form'] = array_map(static fn ($key) => hr_in($key), array_combine(SetupService::BRANCH_FIELDS, SetupService::BRANCH_FIELDS));
            hr_redirect(hr_self(['tab' => $tab] + (hr_in('branch_id') !== '' ? ['edit' => hr_in('branch_id')] : [])));
        }
    }
    hr_redirect(hr_self(['tab' => $tab]));
}

$activeCount = $setup->activeCount();
$search = mb_substr(hr_get('q'), 0, 80);
$statusFilter = in_array(hr_get('status'), ['active', 'inactive'], true) ? hr_get('status') : '';
$branches = $setup->branches($search, $statusFilter);
$editing = hr_get('edit') !== '' ? $setup->branch(hr_get('edit')) : null;
$branchForm = $_SESSION['diag_branch_form'] ?? ($editing ?: []);
unset($_SESSION['diag_branch_form']);
$regions = $setup->regions();
$packages = diag_packages(false);
$settings = $setup->settings();
$tierHelp = ['Manager' => 'Managers and up (salary grade SG-4+, or a Manager / Head / Director title)',
             'Supervisor' => 'Supervisors (SG-3, or a Supervisor / Sous Chef / Captain title)',
             'Staff' => 'Everyone else (rank-and-file, including food handlers)'];

require APP_ROOT . '/resources/views/hr4/diagnostics/setup.php';
