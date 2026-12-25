<?php

namespace App\Http\Controllers\Hr2\Learning;

use App\Exceptions\RuleViolation;
use App\Hr2\Learning\CourseService;
use App\Models\User;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CourseController
{
    public function show(Request $request, CourseService $courses): Response|RedirectResponse
    {
        $me = Me::of(User::signedIn($request));
        $canManage = Gate::allows('learning.course.manage');
        $course = $courses->find($request->string('id')->trim()->toString());
        abort_unless($course && ($course['status'] === 'Published' || $canManage), 403, 'This course is not available.');
        $courseId = (string) $course['course_id'];
        $enrollment = $courses->enrollment($courseId, (string) ($me['employee_id'] ?? ''));
        $canTakeQuiz = $enrollment && $enrollment['status'] !== 'Completed';
        $self = '/hr2/learning/course?id='.rawurlencode($courseId);

        if ($request->isMethod('post')) {
            $action = $request->string('action')->toString();
            if ($action === 'submit_quiz' && $canTakeQuiz) {
                $request->validate(['answer' => ['nullable', 'array']]);
                [$type, $message] = $courses->submitQuiz($course, $enrollment, $courses->questions($courseId),
                    $request->input('answer', []), $me);

                return redirect($self)->with($type, $message);
            }

            if ($canManage) {
                if ($action === 'add_lesson') {
                    $request->validate(['title' => ['nullable', 'string', 'max:200'], 'content' => ['nullable', 'string'], 'sort_order' => ['nullable', 'integer']]);
                    if ($courses->addLesson($courseId, $request->string('title')->toString(), $request->string('content')->toString(), (int) $request->input('sort_order', 0))) {
                        return redirect($self)->with('success', __('Lesson added.'));
                    }
                }
                if ($action === 'add_question') {
                    $request->validate(['question' => ['nullable', 'string', 'max:500'], 'choices' => ['nullable', 'string'], 'correct' => ['nullable', 'integer', 'between:1,10']]);
                    try {
                        $courses->addQuestion($courseId, $request->string('question')->toString(), $request->string('choices')->toString(),
                            (int) $request->input('correct', 0), count($courses->questions($courseId)) + 1);

                        return redirect($self)->with('success', __('Question added.'));
                    } catch (RuleViolation $exception) {
                        return redirect($self)->with('danger', $exception->getMessage());
                    }
                }
                if ($action === 'delete_lesson') {
                    $courses->deleteLesson($courseId, $request->string('item_id')->trim()->toString());
                }
                if ($action === 'delete_question') {
                    $courses->deleteQuestion($courseId, $request->string('item_id')->trim()->toString());
                }
            }

            return redirect($self);
        }

        $questions = ($canTakeQuiz || $canManage) ? $courses->questions($courseId) : [];
        foreach ($questions as &$question) {
            $question['choices'] = json_decode((string) $question['choices'], true) ?: [];
        }
        unset($question);
        if (! $canManage) {
            foreach ($questions as &$question) {
                unset($question['correct_index']);
            }
            unset($question);
        }

        return Inertia::render('hr2/learning/course', [
            'course' => $course, 'courseId' => $courseId, 'enrollment' => $enrollment,
            'lessons' => $courses->lessons($courseId), 'questions' => $questions,
            'canManage' => $canManage, 'canEnroll' => Gate::allows('learning.course.enroll'), 'canTakeQuiz' => (bool) $canTakeQuiz,
        ]);
    }
}
