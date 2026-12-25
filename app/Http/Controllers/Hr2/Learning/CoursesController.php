<?php

namespace App\Http\Controllers\Hr2\Learning;

use App\Exceptions\RuleViolation;
use App\Hr2\Learning\CourseService;
use App\Models\User;
use App\Support\Lookups;
use App\Support\Me;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CoursesController
{
    public function index(Request $request, CourseService $courses): Response
    {
        $me = Me::of(User::signedIn($request));
        $canManage = Gate::allows('learning.course.manage');
        $editId = $request->string('edit')->trim()->toString();
        $editing = $canManage && $editId !== '' ? $courses->find($editId) : null;

        return Inertia::render('hr2/learning/courses', [
            'courses' => $courses->catalog((string) ($me['employee_id'] ?? ''), $canManage),
            'canManage' => $canManage, 'canEnroll' => Gate::allows('learning.course.enroll'), 'editing' => $editing,
            'departments' => Lookups::departments(),
        ]);
    }

    public function act(Request $request, CourseService $courses): RedirectResponse
    {
        $action = $request->string('action')->toString();
        $courseId = $request->string('course_id')->trim()->toString();
        if ($action === 'enroll') {
            Gate::authorize('learning.course.enroll');
            $me = Me::of(User::signedIn($request));
            if ($courses->enroll($courseId, $me['employee_id'])) {
                return redirect('/hr2/learning/course?id='.rawurlencode($courseId));
            }

            return redirect('/hr2/learning/courses')->with('warning', __('This course is not available.'));
        }

        Gate::authorize('learning.course.manage');
        if ($action === 'save') {
            $request->validate([
                'title' => ['nullable', 'string', 'max:200'], 'description' => ['nullable', 'string'],
                'category' => ['nullable', 'string', 'max:64'], 'passing_score' => ['nullable', 'integer'],
                'status' => ['nullable', 'string'], 'is_mandatory' => ['nullable', 'boolean'],
            ]);
            try {
                $newId = $courses->save($courseId, (string) User::signedIn($request)->user_id, [
                    'title' => $request->string('title')->toString(), 'description' => $request->string('description')->toString(),
                    'category' => $request->string('category')->toString(), 'passing_score' => $request->input('passing_score', '70'),
                    'status' => $request->string('status')->toString(),
                ], $request->boolean('is_mandatory'));
            } catch (RuleViolation $exception) {
                return back()->withInput()->with('danger', $exception->getMessage());
            }
            if ($newId === null) {
                return redirect('/hr2/learning/courses')->with('success', __('Course saved.'));
            }

            return redirect('/hr2/learning/course?id='.rawurlencode($newId))->with('success', __('Course added. Add its lessons and quiz questions below.'));
        }
        if ($action === 'assign') {
            $count = $courses->assign($courseId, $request->string('department_id')->trim()->toString());

            return redirect('/hr2/learning/courses')->with('success', __(':value1 employee(s) enrolled.', ['value1' => $count]));
        }

        return redirect('/hr2/learning/courses');
    }
}
