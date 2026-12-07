<?php

/**
 * HR1 Interviews (/hr1/applicants/interviews.php through public/router.php, which signs the user in first): the panel member's
 * scorecards and, for schedulers, the interviews in their scope. The rules are in
 * app/Hr1/Recruitment/InterviewService.php; the page is resources/views/hr1/applicants/interviews.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr1\Recruitment\InterviewService;

require_once APP_ROOT . '/app/Support/hr1/hr1.php';
hr_require_any('recruitment.interview.schedule', 'recruitment.interview.feedback');

$me = hr_me();
$interviewService = new InterviewService();

if (hr_is_post()) {
    hr_csrf_check();
    hr_require('recruitment.interview.feedback');
    try {
        hr_flash('success', $interviewService->submitScore(hr_in('interview_id'), $me['employee_id'], (int) hr_in('score'), hr_in('recommendation'), hr_in('comments')));
    } catch (ValidationException $e) {
        hr_flash($e->getCode() === 1 ? 'warning' : 'danger', $e->getMessage());
    }
    hr_redirect(hr_self());
}

$mine = $interviewService->mine((string) ($me['employee_id'] ?? ''));
$all = hr_can('recruitment.interview.schedule') ? $interviewService->scheduled() : [];

require APP_ROOT . '/resources/views/hr1/applicants/interviews.php';
