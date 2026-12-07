<?php

/**
 * HR1 Probation reviews (/hr1/performance/probation.php through public/router.php, which signs the user in first): managers review new
 * hires at month 3 and 5; approvers approve or return them, and a final "Regularize" makes the employee Regular.
 * The rules are in app/Hr1/Performance/ProbationService.php; the page is resources/views/hr1/performance/probation.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Performance\ProbationService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require_any('probation.review.submit', 'probation.review.approve');

$me = hr_me();
$probation = new ProbationService();
$review = hr_get('review') !== '' || hr_is_post() ? $probation->find(hr_in('review')) : null;
$employee = $review ? hr_employee($review['employee_id']) : null;
if ($review && !hr_can('probation.review.submit', hr_target($review)) && !hr_can('probation.review.approve', hr_target($review))) {
    hr_forbidden();
}

if (hr_is_post() && $review) {
    hr_csrf_check();
    $action = hr_in('action');
    $self = hr_self(['review' => $review['review_id']]);
    if ($action === 'submit') {
        hr_require('probation.review.submit', hr_target($review));
        try {
            $probation->submit($review, $employee, $me, (int) hr_in('rating'), hr_in('recommendation'), hr_in('comments'));
            hr_flash('success', 'Review submitted for HR approval.');
        } catch (ValidationException $e) {
            hr_flash($e->getCode() === 1 ? 'warning' : 'danger', $e->getMessage());
        }
    }
    if (in_array($action, ['approve', 'return'], true)) {
        hr_require('probation.review.approve', hr_target($review));
        if ($review['status'] !== 'Submitted') {
            hr_flash('warning', 'This review is not waiting for approval.');
        } elseif ($review['reviewed_by'] === $me['user_id']) {
            hr_flash('danger', 'You wrote this review, so another approver must approve it.');
        } elseif ($action === 'return') {
            $probation->returnToManager($review);
            hr_flash('info', 'Review returned to the manager.');
        } else {
            [$type, $message, $link] = $probation->approve($review, $employee, $me);
            hr_flash($type, $message, $link);
        }
    }
    hr_redirect($self);
}

$tab = in_array(hr_get('tab'), ['due', 'submitted', 'all'], true) ? hr_get('tab') : (hr_can('probation.review.approve') ? 'submitted' : 'due');
$reviews = $probation->list($tab);
$summary = $review ? (json_decode((string) $review['attendance_summary'], true) ?: ProbationService::attendance($employee)) : null;

require APP_ROOT . '/resources/views/hr1/performance/probation.php';
