<?php

namespace App\Http\Controllers\Hr1\Onboarding;

use App\Exceptions\RuleViolation;
use App\Hr1\Onboarding\TaskService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TasksController
{
    public function __construct(
        private TaskService $tasks,
        private Access $access,
    ) {}

    public function legacy(Request $request): RedirectResponse
    {
        return to_route('hr1.onboarding.tasks.index', $request->query());
    }

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $viewScope = $this->access->scope($user, 'onboarding.task.view');
        abort_unless($viewScope !== null, 403);

        $employeeId = $request->string('employee')->trim()->toString();
        if ($employeeId === '' && $viewScope === 'own') {
            $employeeId = (string) ($this->access->for($user)['employee_id'] ?? '');
        }
        $employee = $employeeId !== '' ? $this->tasks->employee($employeeId) : null;
        if ($employeeId !== '' && ! $employee) {
            return redirect('/hr1/onboarding/tasks')->with('warning', __('Employee not found.'));
        }

        $target = $employee ? [
            'employee_id' => (string) $employee['employee_id'],
            'department_id' => (string) ($employee['department_id'] ?? ''),
            'assigned_employee_ids' => [],
        ] : null;
        if ($employee) {
            abort_unless($this->access->can($user, 'onboarding.task.view', $target), 403);
        }

        return Inertia::render('hr1/onboarding/tasks', [
            'people' => $this->tasks->people($user, $request->boolean('all')),
            'employee' => $employee,
            'tasks' => $employee ? $this->tasks->tasks($employeeId) : [],
            'showAll' => $request->boolean('all'),
            'canComplete' => $target !== null && $this->access->can($user, 'onboarding.task.complete', $target),
            'canAdd' => $target !== null
                && in_array($this->access->scope($user, 'onboarding.task.complete'), ['department', 'all'], true)
                && $this->access->can($user, 'onboarding.task.complete', $target),
            'canManageTemplates' => $this->access->scope($user, 'onboarding.template.manage') !== null,
            'areas' => TaskService::AREAS,
        ]);
    }

    public function act(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user, 401);
        $input = $request->validate([
            'employee_id' => ['required', 'string', 'max:36'],
            'action' => ['required', 'string', 'in:complete,reopen,add'],
            'task_id' => ['nullable', 'string', 'max:36'],
            'title' => ['nullable', 'string', 'max:1000'],
            'owner_area' => ['nullable', 'string', 'max:30'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $employee = $this->tasks->employee($input['employee_id']);
        abort_if(! $employee, 404);
        $target = [
            'employee_id' => (string) $employee['employee_id'],
            'department_id' => (string) ($employee['department_id'] ?? ''),
            'assigned_employee_ids' => [],
        ];
        abort_unless($this->access->can($user, 'onboarding.task.view', $target), 403);

        try {
            if ($input['action'] === 'add') {
                $canAdd = in_array($this->access->scope($user, 'onboarding.task.complete'), ['department', 'all'], true)
                    && $this->access->can($user, 'onboarding.task.complete', $target);
                abort_unless($canAdd, 403);
                $this->tasks->add(
                    (string) $employee['employee_id'],
                    (string) ($input['title'] ?? ''),
                    (string) ($input['owner_area'] ?? ''),
                    $input['due_date'] ?? null,
                );

                return back()->with('success', __('Task added.'));
            }

            abort_unless($this->access->can($user, 'onboarding.task.complete', $target), 403);
            if (empty($input['task_id'])) {
                throw new RuleViolation(__('Choose an onboarding task.'));
            }
            if ($input['action'] === 'complete') {
                $this->tasks->complete((string) $employee['employee_id'], $input['task_id'], $user);
            } else {
                $this->tasks->reopen((string) $employee['employee_id'], $input['task_id']);
            }

            return back()->with('success', ($input['action'] === 'complete' ? __('Task completed.') : __('Task reopened.')));
        } catch (RuleViolation $exception) {
            return back()->with('danger', $exception->getMessage());
        }
    }
}
