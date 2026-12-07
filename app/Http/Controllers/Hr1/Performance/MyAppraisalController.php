<?php

/**
 * HR1 My appraisal (/hr1/performance/my-appraisal.php through public/router.php, which signs the user in first): the employee's side of
 * performance appraisals: self-review, then read and acknowledge the result. The rules are in
 * app/Hr1/Performance/SelfReviewService.php; the page is resources/views/hr1/performance/my-appraisal.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Performance\SelfReviewService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require('performance.self');

$me = hr_me();
if (empty($me['employee_id'])) {
    hr_forbidden('Your account is not linked to an employee record.');
}
$selfReview = new SelfReviewService();
$mine = $selfReview->mine($me['employee_id']);
$pick = hr_in('a') ?: ($mine[0]['appraisal_id'] ?? '');
$appraisal = $pick !== '' ? hr1_appraisal($pick) : null;
if ($appraisal && $appraisal['employee_id'] !== $me['employee_id']) {
    hr_forbidden();
}
$open = $appraisal && $appraisal['cycle_status'] === 'Open';
$approved = $appraisal && $appraisal['status'] === 'Approved';

if (hr_is_post() && $appraisal) {
    hr_csrf_check();
    $self = hr_self(['a' => $appraisal['appraisal_id']]);
    $action = hr_in('action');
    if ($action === 'self_review') {
        if ($appraisal['status'] !== 'Self-review' || !$open) {
            hr_flash('warning', 'Your self-review is not open.');
            hr_redirect($self);
        }
        try {
            $scores = is_array($_POST['score'] ?? null) ? $_POST['score'] : [];
            $selfReview->submit($appraisal, $scores, hr_in('self_comments'), $_SESSION['user_name'] ?? 'An employee');
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
            hr_redirect($self);
        }
        hr_flash('success', 'Self-review sent to your manager.');
    }
    if ($action === 'acknowledge') {
        if (!$approved || $appraisal['acknowledged_at']) {
            hr_flash('warning', 'Nothing to acknowledge.');
        } else {
            $selfReview->acknowledge($appraisal['appraisal_id'], hr_in('employee_remarks'));
            hr_flash('success', 'Thank you. Your acknowledgment is recorded.');
        }
    }
    hr_redirect($self);
}

require APP_ROOT . '/resources/views/hr1/performance/my-appraisal.php';
