<?php

/**
 * HR2 My learning (/hr2/learning/my-learning.php through public/router.php, which signs the user in first): the employee's courses,
 * certificates and training sessions; they rate a session they attended. The rules are in
 * app/Hr2/Learning/MyLearningService.php; the page is resources/views/hr2/learning/my-learning.php.
 */

use Atiera\Hr2\Learning\MyLearningService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require('learning.course.enroll');

$me = hr_me();
$learning = new MyLearningService();

if (hr_is_post()) {
    hr_csrf_check();
    $updated = $learning->rate($me['employee_id'], hr_in('session_id'), (int) hr_in('rating'), hr_in('feedback'));
    hr_flash($updated ? 'success' : 'warning', $updated ? 'Thanks for your feedback.' : 'You can rate a session after you are marked present.');
    hr_redirect(hr_self());
}

// Printable certificate: the owner or a course manager.
if (hr_get('cert') !== '') {
    $cert = $learning->certificate(hr_get('cert'));
    if (!$cert || ($cert['employee_id'] !== $me['employee_id'] && !hr_can('learning.course.manage'))) {
        hr_forbidden('Certificate not found.');
    }
}

$enrollments = $learning->enrollments($me['employee_id'] ?? '');
$sessions = $learning->sessions($me['employee_id'] ?? '');

require APP_ROOT . '/resources/views/hr2/learning/my-learning.php';
