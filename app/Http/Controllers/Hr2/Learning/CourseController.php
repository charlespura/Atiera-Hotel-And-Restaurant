<?php

/**
 * HR2 Course page (/hr2/learning/course.php through public/router.php, which signs the user in first): an enrolled employee reads the
 * lessons and takes the quiz; course managers add and remove lessons and quiz questions. The rules are in
 * app/Hr2/Learning/CourseService.php; the page is resources/views/hr2/learning/course.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr2\Learning\CourseService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('learning.course.enroll', 'learning.course.manage');

$me = hr_me();
$canManage = hr_can('learning.course.manage');
$courses = new CourseService();
$course = $courses->find(hr_in('id'));
if (!$course || ($course['status'] !== 'Published' && !$canManage)) {
    hr_forbidden('This course is not available.');
}
$courseId = $course['course_id'];
$self = hr_self(['id' => $courseId]);
$enrollment = $courses->enrollment($courseId, $me['employee_id'] ?? '');
$questions = $courses->questions($courseId);

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');

    if ($action === 'submit_quiz' && $enrollment && $enrollment['status'] !== 'Completed') {
        [$type, $message] = $courses->submitQuiz($course, $enrollment, $questions, (array) ($_POST['answer'] ?? []), $me);
        hr_flash($type, $message);
        hr_redirect($self);
    }

    if ($canManage) {
        if ($action === 'add_lesson' && $courses->addLesson($courseId, hr_in('title'), hr_in('content'), (int) hr_in('sort_order'))) {
            hr_flash('success', 'Lesson added.');
        }
        if ($action === 'add_question') {
            try {
                $courses->addQuestion($courseId, hr_in('question'), hr_in('choices'), (int) hr_in('correct'), count($questions) + 1);
                hr_flash('success', 'Question added.');
            } catch (ValidationException $e) {
                hr_flash('danger', $e->getMessage());
            }
        }
        if ($action === 'delete_lesson') {
            $courses->deleteLesson($courseId, hr_in('item_id'));
        }
        if ($action === 'delete_question') {
            $courses->deleteQuestion($courseId, hr_in('item_id'));
        }
    }
    hr_redirect($self);
}

$lessons = $courses->lessons($courseId);
$canTakeQuiz = $enrollment && $enrollment['status'] !== 'Completed';

require APP_ROOT . '/resources/views/hr2/learning/course.php';
