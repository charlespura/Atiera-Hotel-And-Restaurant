<?php

/**
 * HR4 Diagnostic Scheduling: the New Scheduling Form. The employee picks a clinic and a date; name, age,
 * gender, position, cost center, mobile number and email come from their employee profile.
 * With ?id= it edits the employee's own Returned request and resubmits it for approval.
 * (/hr4/diagnostics/new.php through public/router.php, which signs the user in first.)
 * The rules are in app/Hr4/Diagnostics/RequestService.php; the page is resources/views/hr4/diagnostics/new.php.
 */

use Atiera\Hr4\Diagnostics\RequestService;

require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
hr_require('diagnostic.request');

$me = hr_me();
$requests = new RequestService();
$profile = diag_profile($me['employee_id']);
$editing = null;
if (hr_in('id') !== '') {
    $editing = diag_request(hr_in('id'));
    if (!$editing || !diag_is_mine($editing) || $editing['status'] !== DIAG_RETURNED) {
        hr_flash('warning', 'Only your own returned request can be edited.');
        hr_redirect(app_url('/hr4/diagnostics/requests.php'));
    }
}
$open = $profile && !$editing ? $requests->openRequest($profile['employee_id']) : null;
$branches = $requests->activeBranches();
$branchLabel = static fn (array $b) => $b['name'] . ' (' . $b['code'] . ')';

if (hr_is_post()) {
    hr_csrf_check();
    try {
        [$id, $ref] = $requests->submit($profile, $editing, $open, hr_in('branch'), hr_date_in('schedule_date'), hr_in('mobile'), hr_in('email'), $me);
        hr_flash('success', ($editing ? 'Request resubmitted' : 'Request submitted') . ': ' . $ref . '. HR will review it; you will be notified.');
        hr_redirect(app_url('/hr4/diagnostics/requests.php') . '?id=' . rawurlencode($id));
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
        $_SESSION['diag_form'] = ['branch' => hr_in('branch'), 'schedule_date' => hr_in('schedule_date'), 'mobile' => hr_in('mobile'), 'email' => hr_in('email')];
        hr_redirect(hr_self($editing ? ['id' => $editing['request_id']] : []));
    }
}

// Values to show: what was just typed (after an error), the returned request, or the profile.
$old = $_SESSION['diag_form'] ?? [];
unset($_SESSION['diag_form']);
$currentBranch = $editing ? $requests->branchName($editing['branch_id']) : null;
$form = [
    'branch' => $old['branch'] ?? ($currentBranch ? $branchLabel($currentBranch) : ''),
    'schedule_date' => $old['schedule_date'] ?? ($editing ? (($editing['proposed_date'] ?: $editing['schedule_date']) >= date('Y-m-d') ? ($editing['proposed_date'] ?: $editing['schedule_date']) : '') : ''),
    'mobile' => $old['mobile'] ?? ($editing['mobile'] ?? $profile['mobile'] ?? ''),
    'email' => $old['email'] ?? ($editing['email'] ?? $profile['email'] ?? ''),
];
$package = $profile ? diag_package_for_tier($profile['tier']) : null;
$blocked = !$profile || $profile['missing'] || $open || !$branches;

require APP_ROOT . '/resources/views/hr4/diagnostics/new.php';
