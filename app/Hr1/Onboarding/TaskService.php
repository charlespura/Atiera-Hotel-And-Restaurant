<?php

namespace App\Hr1\Onboarding;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class TaskService
{
    public const AREAS = ['HR1', 'HR2', 'HR3', 'HR4', 'IT', 'Department'];

    public function __construct(
        private Access $access,
        private Notifier $notifier,
    ) {}

    /** @return list<array<string, mixed>> */
    public function people(User $user, bool $showAll): array
    {
        [$scope, $params] = $this->access->scopeWhere($user, 'onboarding.task.view', 'e');

        return Db::all(
            'SELECT e.employee_id, CONCAT(e.first_name, \' \', e.last_name) AS name, e.hire_date, d.name AS department_name,
                    COUNT(t.task_id) AS total, SUM(t.completed_at IS NOT NULL) AS done,
                    SUM(t.completed_at IS NULL AND t.due_date < ?) AS overdue
               FROM onboarding_tasks t
               JOIN employees e ON e.employee_id = t.employee_id
               LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE '.$scope.'
              GROUP BY e.employee_id, e.first_name, e.last_name, e.hire_date, d.name
              '.($showAll ? '' : 'HAVING SUM(t.completed_at IS NULL) > 0').'
              ORDER BY e.hire_date DESC',
            [now()->toDateString(), ...$params],
        );
    }

    /** @return array<string, mixed>|null */
    public function employee(string $employeeId): ?array
    {
        return Db::one(
            'SELECT e.*, CONCAT(e.first_name, \' \', e.last_name) AS full_name, d.name AS department_name, p.title AS position_title
               FROM employees e
               LEFT JOIN departments d ON d.department_id = e.department_id
               LEFT JOIN positions p ON p.position_id = e.position_id
              WHERE e.employee_id = ?',
            [$employeeId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function tasks(string $employeeId): array
    {
        return Db::all(
            'SELECT t.*, u.username AS completed_by_name
               FROM onboarding_tasks t
               LEFT JOIN users u ON u.user_id = t.completed_by
              WHERE t.employee_id = ?
              ORDER BY t.completed_at IS NOT NULL, t.due_date, t.title',
            [$employeeId],
        );
    }

    public function complete(string $employeeId, string $taskId, User $user): void
    {
        $changed = LaravelDB::table('onboarding_tasks')
            ->where('task_id', $taskId)
            ->where('employee_id', $employeeId)
            ->whereNull('completed_at')
            ->update(['completed_at' => now(), 'completed_by' => $user->user_id]);

        if ($changed > 0) {
            $this->notifyFinished($employeeId);
        }
    }

    public function reopen(string $employeeId, string $taskId): void
    {
        LaravelDB::table('onboarding_tasks')
            ->where('task_id', $taskId)
            ->where('employee_id', $employeeId)
            ->update(['completed_at' => null, 'completed_by' => null]);
    }

    /** Complete the course-linked onboarding task when every published mandatory course is done. */
    public function completeLearningTask(string $employeeId, string $userId): void
    {
        $remaining = (int) Db::val("SELECT COUNT(*) FROM courses c LEFT JOIN course_enrollments x
            ON x.course_id = c.course_id AND x.employee_id = ?
            WHERE c.is_mandatory = 1 AND c.status = 'Published' AND (x.status IS NULL OR x.status <> 'Completed')", [$employeeId]);
        if ($remaining !== 0) {
            return;
        }

        $changed = LaravelDB::table('onboarding_tasks')
            ->where('employee_id', $employeeId)
            ->where('action_url', '/hr2/learning/my-learning.php')
            ->whereNull('completed_at')
            ->update(['completed_at' => now(), 'completed_by' => $userId]);
        if ($changed > 0) {
            $this->notifyFinished($employeeId);
        }
    }

    public function add(string $employeeId, string $title, string $area, ?string $dueDate): void
    {
        $title = trim($title);
        if ($title === '') {
            throw new RuleViolation(__('Enter a task title.'));
        }
        if (! $this->employee($employeeId)) {
            throw new RuleViolation(__('Employee not found.'));
        }

        $taskId = (string) Str::uuid();
        LaravelDB::table('onboarding_tasks')->insert([
            'task_id' => $taskId,
            'employee_id' => $employeeId,
            'title' => mb_substr($title, 0, 200),
            'owner_area' => in_array($area, self::AREAS, true) ? $area : 'Department',
            'due_date' => $dueDate,
        ]);

        $this->notifyAssigned($employeeId, $taskId);
    }

    private function notifyAssigned(string $employeeId, string $taskId): void
    {
        $employee = Db::one(
            'SELECT e.department_id, CONCAT(e.first_name, \' \', e.last_name) AS name, d.name AS department_name
               FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE e.employee_id = ?',
            [$employeeId],
        );
        $task = Db::one(
            'SELECT title, owner_area, due_date FROM onboarding_tasks WHERE task_id = ? AND employee_id = ?',
            [$taskId, $employeeId],
        );
        if (! $employee || ! $task) {
            return;
        }

        [$permission, $options] = $this->areaOwner((string) $task['owner_area']);
        $who = $employee['name'].($employee['department_name'] ? ' ('.$employee['department_name'].')' : '');
        $label = $task['title'].($task['due_date'] ? ' (due '.Carbon::parse($task['due_date'])->format('M j').')' : '');
        $this->notifier->permission(
            $permission,
            $employee['department_id'],
            'onboarding_tasks',
            $employeeId,
            'New onboarding task',
            'Onboarding for '.$who.': '.$label.'.',
            $options,
        );
    }

    /** hr_notify_onboarding_finished(): tell HR when every onboarding task of the employee is done (other pages close tasks too). */
    public function notifyIfFinished(string $employeeId): void
    {
        $this->notifyFinished($employeeId);
    }

    private function notifyFinished(string $employeeId): void
    {
        $counts = Db::one(
            'SELECT COUNT(*) AS total, SUM(completed_at IS NULL) AS open
               FROM onboarding_tasks WHERE employee_id = ?',
            [$employeeId],
        );
        if (! $counts || (int) $counts['total'] === 0 || (int) $counts['open'] > 0) {
            return;
        }

        $employee = Db::one(
            'SELECT e.department_id, CONCAT(e.first_name, \' \', e.last_name) AS name, d.name AS department_name
               FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE e.employee_id = ?',
            [$employeeId],
        );
        if (! $employee) {
            return;
        }

        $who = $employee['name'].($employee['department_name'] ? ' ('.$employee['department_name'].')' : '');
        $this->notifier->permission(
            'recruitment.hire',
            $employee['department_id'],
            'onboarding_tasks',
            $employeeId,
            'Onboarding finished',
            $who.' finished onboarding: all '.(int) $counts['total'].' tasks are done.',
            ['alerts' => false, 'action' => false],
        );
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function areaOwner(string $area): array
    {
        return match ($area) {
            'HR1' => ['recruitment.hire', []],
            'HR2' => ['learning.course.manage', []],
            'HR3' => ['schedule.manage', []],
            'HR4' => ['payroll.run', []],
            'IT' => ['user.manage', []],
            default => ['onboarding.task.complete', ['scope' => 'department']],
        };
    }
}
