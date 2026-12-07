<?php

/**
 * HR2 Course catalog (/hr2/learning/courses.php through public/router.php, which signs the user in first): employees enrol; course
 * managers add and edit courses and assign them to a department. The rules are in
 * app/Hr2/Learning/CourseService.php; the page is resources/views/hr2/learning/courses.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr2\Learning\CourseService;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('learning.course.enroll', 'learning.course.manage');

$me = hr_me();
$canManage = hr_can('learning.course.manage');
$catalog = new CourseService();

$formError = '';
$formValues = [];
$formCourseId = '';
if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    $courseId = hr_in('course_id');
    if ($action === 'enroll') {
        hr_require('learning.course.enroll');
        if ($catalog->enroll($courseId, $me['employee_id'])) {
            hr_redirect(app_url('/hr2/learning/course.php?id=' . rawurlencode($courseId)));
        }
    }
    if ($action === 'save' && $canManage) {
        $formCourseId = $courseId;
        foreach (['title', 'description', 'category', 'passing_score', 'status'] as $field) {
            $formValues[$field] = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
        }
        $formValues['is_mandatory'] = isset($_POST['is_mandatory']);
        try {
            $in = ['title' => hr_in('title'), 'description' => hr_in('description'), 'category' => hr_in('category'),
                'passing_score' => hr_in('passing_score', '70'), 'status' => hr_in('status')];
            $newId = $catalog->save($courseId, (string) $me['user_id'], $in, isset($_POST['is_mandatory']));
            if ($newId === null) {
                // An edit stays on the catalog, where the change was made.
                hr_flash('success', 'Course saved.');
                hr_redirect(hr_self());
            }
            // A new course has no lessons yet, so open its page to add them.
            hr_flash('success', 'Course added. Add its lessons and quiz questions below.');
            hr_redirect(app_url('/hr2/learning/course.php?id=' . rawurlencode($newId)));
        } catch (ValidationException $e) {
            $formError = $e->getMessage();
        }
    }
    if ($action === 'assign' && $canManage) {
        $count = $catalog->assign($courseId, hr_in('department_id'));
        hr_flash('success', "$count employee(s) enrolled.");
    }
    if ($action !== 'save' || $formError === '') {
        hr_redirect(hr_self());
    }
}

$courses = $catalog->catalog($me['employee_id'] ?? '', $canManage);
$editing = $canManage && $formCourseId !== '' ? hr_one('SELECT * FROM courses WHERE course_id = ?', [$formCourseId]) : null;
$courseForm = $formValues ?: ($editing ?? []);
// Values for the edit modal (hr_edit_attrs): Add and Edit fill the same form.
$courseValues = static fn (array $c): array => ['course_id' => $c['course_id'] ?? '', 'title' => $c['title'] ?? '', 'description' => $c['description'] ?? '',
    'category' => $c['category'] ?? '', 'passing_score' => (string) ($c['passing_score'] ?? 70), 'status' => $c['status'] ?? 'Draft', 'is_mandatory' => (int) ($c['is_mandatory'] ?? 0)];

require APP_ROOT . '/resources/views/hr2/learning/courses.php';
