<?php

/**
 * HR4 Diagnostic Scheduling: the schedule requests list and one request's page (?id=), with the action for
 * each step: HR approves or returns; HR confirms the clinic's endorsement, reschedules or changes the clinic;
 * the employee cancels a returned request or uploads the routing slip after the check-up; HR encodes the SOA.
 * The process and its rules: app/Hr4/Diagnostics/diagnostics.php and docs/diagnostic-scheduling.md.
 * (/hr4/diagnostics/requests.php through public/router.php, which signs the user in first.)
 * The steps are in app/Hr4/Diagnostics/RequestService.php; the page is resources/views/hr4/diagnostics/requests.php.
 */

use Atiera\Hr4\Diagnostics\RequestService;

require_once APP_ROOT . '/app/Hr4/Diagnostics/diagnostics.php';
hr_require_any('diagnostic.request', 'diagnostic.approve', 'diagnostic.bill');

$me = hr_me();
$requests = new RequestService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $request = diag_request(hr_in('request_id'));
    if (!$request || !diag_can_view($request)) {
        hr_flash('danger', 'That request was not found.');
        hr_redirect(hr_self());
    }
    $id = $request['request_id'];
    $target = hr_target($request);
    try {
        switch ($action) {
            case 'approve':
                hr_require('diagnostic.approve', $target);
                $_SESSION['diag_receipt'] = $requests->approve($request, hr_in('remarks'), hr_in('package_id'), $me);
                break;

            case 'return':
                hr_require('diagnostic.approve', $target);
                hr_flash('success', $requests->returnToEmployee($request, hr_in('remarks')));
                break;

            case 'confirm':
                hr_require('diagnostic.approve', $target);
                hr_flash('success', $requests->confirm($request, hr_in('remarks'), $me));
                break;

            case 'reschedule':
                hr_require('diagnostic.approve', $target);
                hr_flash('success', $requests->reschedule($request, hr_date_in('new_date'), hr_in('mode'), hr_in('reason'), $me));
                break;

            case 'change_branch':
                hr_require('diagnostic.approve', $target);
                $newDate = hr_in('new_date') !== '' ? hr_date_in('new_date') : $request['schedule_date'];
                $_SESSION['diag_receipt'] = $requests->changeBranch($request, hr_in('branch_id'), $newDate, hr_in('reason'));
                break;

            case 'cancel':
                hr_flash('info', $requests->cancel($request));
                break;

            case 'complete':
                $requests->complete($request, hr_date_in('actual_date'), $_FILES['routing_slip'] ?? null);
                hr_flash('success', 'Thank you! Your check-up is recorded as completed. HR will handle the clinic\'s billing.');
                break;

            case 'bill':
                hr_require('diagnostic.bill', $target);
                hr_flash('success', $requests->bill($request, hr_in('soa_ref'), hr_date_in('soa_date'), hr_num('soa_amount'), hr_date_in('soa_due_date'), $me));
                break;

            default:
                hr_flash('warning', 'Unknown action.');
        }
    } catch (RuntimeException $error) {
        hr_flash('danger', $error->getMessage());
    }
    hr_redirect(hr_self(['id' => $id]));
}

/* ---------- One request ---------- */
$view = null;
if (hr_get('id') !== '' || hr_get('ref') !== '') {
    $view = hr_get('id') !== '' ? diag_request(hr_get('id')) : diag_request_by_ref(hr_get('ref'));
    if (!$view || !diag_can_view($view)) {
        hr_flash('danger', 'That request was not found, or it is not yours to view.');
        hr_redirect(hr_self());
    }
}

if ($view) {
    $mine = diag_is_mine($view);
    $target = hr_target($view);
    $canApprove = hr_can('diagnostic.approve', $target) && !$mine;
    $canBill = hr_can('diagnostic.bill', $target);
    $events = diag_events($view['request_id']);
    $receipt = ($_SESSION['diag_receipt']['id'] ?? null) === $view['request_id'] ? $_SESSION['diag_receipt'] : null;
    unset($_SESSION['diag_receipt']);
    $profile = $view['status'] === DIAG_FOR_APPROVAL ? diag_profile($view['employee_id']) : null;
    $autoPackage = $profile ? diag_package_for_tier($profile['tier']) : null;
    $packages = $canApprove && $view['status'] === DIAG_FOR_APPROVAL ? diag_packages() : [];
    $branches = $canApprove && $view['status'] === DIAG_PENDING
        ? $requests->otherBranches($view['branch_id']) : [];
    $step = diag_step($view['status']);
}

/* ---------- The list ---------- */
if (!$view) {
    $search = mb_substr(hr_get('q'), 0, 80);
    $status = in_array(hr_get('status'), DIAG_STATUSES, true) ? hr_get('status') : '';
    [$counts, $rows] = $requests->list($status, $search, hr_can('diagnostic.approve'));
}
$canRequest = hr_can('diagnostic.request');

require APP_ROOT . '/resources/views/hr4/diagnostics/requests.php';
