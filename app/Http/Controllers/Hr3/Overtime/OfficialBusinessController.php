<?php

/**
 * HR3 Official business (OB) (/hr3/overtime/official-business.php through public/router.php, which signs the user in first). The rules are in
 * app/Hr3/Overtime/OfficialBusinessService.php; the page is resources/views/hr3/overtime/official-business.php.
 * Official business is work done outside the workplace (supplier visit, government office,
 * off-site event). Employees file it, their manager (or HR3 Admin) approves it.
 * Approved OB excuses the time: whole-day OB is not recorded as an absence
 * (hr3/time-attendance/cronjob-absence.php), an absence already recorded that day (OB filed on return, or approved
 * after the shift ended) is excused or made smaller (hr3_absences_cover_ob()), and payroll does not deduct late or undertime covered by
 * OB on that date (hr4_excused_hours()). Attendance records stay exactly as clocked.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr3\Overtime\OfficialBusinessService;

require_once APP_ROOT . '/app/Support/hr3/requests.php';
hr_require_any('ob.request', 'ob.approve');

$me = hr_me();
$officialBusiness = new OfficialBusinessService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'request') {
        hr_require('ob.request');
        try {
            hr_flash('success', $officialBusiness->file(
                $me,
                hr_date_in('work_date'),
                hr_in('whole_day') === '1',
                hr_in('start_time'),
                hr_in('end_time'),
                mb_substr(hr_in('destination'), 0, 200),
                mb_substr(hr_in('purpose'), 0, 500)
            ));
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
        }
    }

    if ($action === 'cancel') {
        if ($officialBusiness->cancel($me['employee_id'] ?? '', hr_in('request_id'))) {
            hr_flash('info', 'Official business request cancelled.');
        } else {
            hr_flash('warning', 'Only your own pending requests can be cancelled.');
        }
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $request = $officialBusiness->findPending(hr_in('request_id'));
        $note = mb_substr(hr_in('review_note'), 0, 500);
        if (!$request) {
            hr_flash('warning', 'This request is no longer pending.');
        } else {
            hr_require('ob.approve', hr_target($request));
            try {
                hr_flash('success', $officialBusiness->decide($me, $request, $action, $note));
            } catch (ValidationException $e) {
                hr_flash('danger', $e->getMessage());
            }
        }
    }
    hr_redirect(hr_self());
}

$mine = $officialBusiness->mine($me['employee_id'] ?? '');
$queue = [];
$decided = [];
if (hr_can('ob.approve')) {
    $queue = $officialBusiness->queue($me['employee_id'] ?? '');
    $decided = $officialBusiness->decided($me['employee_id'] ?? '');
}
$when = static fn (array $r) => $r['whole_day'] ? 'Whole day' : hr3_request_span($r);

require APP_ROOT . '/resources/views/hr3/overtime/official-business.php';
