<?php

/**
 * HR3 Overtime requests (/hr3/overtime/requests.php through public/router.php, which signs the user in first). The rules are in
 * app/Hr3/Overtime/OvertimeRequestService.php; the page is resources/views/hr3/overtime/requests.php.
 * Employees file overtime before working it (or within 7 days after, in an emergency; marked "filed late").
 * Managers approve their department, HR3 Admin everyone; nobody approves their own request.
 * HR4 payroll pays only approved overtime (payroll setting overtime_requires_approval), so a request
 * can no longer change once the payroll period for its date is approved or released.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Overtime\OvertimeRequestService;

require_once APP_ROOT . '/app/Support/hr3/requests.php';
hr_require_any('overtime.request', 'overtime.approve');

const OT_MAX_DAYS_BACK = OvertimeRequestService::MAX_DAYS_BACK;
const OT_MAX_DAYS_AHEAD = OvertimeRequestService::MAX_DAYS_AHEAD;
const OT_MAX_HOURS = OvertimeRequestService::MAX_HOURS;

function overtime_span(array $row): string
{
    return hr3_request_span($row);
}

function overtime_hours(float $hours): string
{
    return hr3_hours($hours);
}

$me = hr_me();
$overtime = new OvertimeRequestService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'request') {
        hr_require('overtime.request');
        try {
            hr_flash('success', $overtime->file($me, hr_date_in('work_date'), hr_in('start_time'), hr_in('end_time'), mb_substr(hr_in('reason'), 0, 500)));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }

    if ($action === 'cancel') {
        if ($overtime->cancel($me['employee_id'] ?? '', hr_in('request_id'))) {
            hr_flash('info', 'Overtime request cancelled.');
        } else {
            hr_flash('warning', 'Only your own pending requests can be cancelled.');
        }
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $request = $overtime->findPending(hr_in('request_id'));
        $note = mb_substr(hr_in('review_note'), 0, 500);
        if (!$request) {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('overtime.approve', hr_target($request));
            try {
                hr_flash('success', $overtime->decide($me, $request, $action, $note));
            } catch (ValidationException $e) {
                hr_flash('danger', $e->getMessage());
            }
        }
    }
    hr_redirect(hr_self());
}

$mine = $overtime->mine($me['employee_id'] ?? '');
$myMonth = $overtime->approvedThisMonth($me['employee_id'] ?? '');

$queue = [];
$decided = [];
if (hr_can('overtime.approve')) {
    $queue = $overtime->queue($me['employee_id'] ?? '');
    $decided = $overtime->decided($me['employee_id'] ?? '');
}
$multiplier = hr_setting('overtime_multiplier', 1.25);
$approvalNeeded = hr_setting('overtime_requires_approval', 0) >= 1;

require APP_ROOT . '/resources/views/hr3/overtime/requests.php';
