<?php

namespace Atiera\Hr1\Onboarding;

use Atiera\Exceptions\ValidationException;

/**
 * HR1 Onboarding tasks: each new hire's checklist. Completing the last open task tells HR1, and a task added by
 * hand tells the people who do that area's work (app/Hr1/Onboarding/onboarding-notifications.php).
 *
 * Needs app/Hr1/Onboarding/onboarding-notifications.php.
 */
final class TaskService
{
    public const AREAS = ['HR1', 'HR2', 'HR3', 'HR4', 'IT', 'Department'];

    /** Complete task $taskId of $employeeId as $userId; finishing the last open task tells HR1. */
    public function complete(string $employeeId, string $taskId, $userId): void
    {
        $completed = hr_exec(
            'UPDATE onboarding_tasks SET completed_at = NOW(), completed_by = ? WHERE task_id = ? AND employee_id = ? AND completed_at IS NULL',
            [$userId, $taskId, $employeeId]
        );
        if ($completed) {
            hr_notify_onboarding_finished($employeeId); // only when this was the last open task
        }
    }

    public function reopen(string $employeeId, string $taskId): void
    {
        hr_exec('UPDATE onboarding_tasks SET completed_at = NULL, completed_by = NULL WHERE task_id = ? AND employee_id = ?', [$taskId, $employeeId]);
    }

    /** Add a task for $employeeId ($area unknown = Department) and tell the people who do that area's work. */
    public function add(string $employeeId, string $title, string $area, ?string $dueDate): void
    {
        if ($title === '') {
            throw new ValidationException('Enter a task title.');
        }
        $taskId = hr_uuid();
        hr_exec(
            'INSERT INTO onboarding_tasks (task_id, employee_id, title, owner_area, due_date) VALUES (?, ?, ?, ?, ?)',
            [$taskId, $employeeId, mb_substr($title, 0, 200), in_array($area, self::AREAS, true) ? $area : 'Department', $dueDate]
        );
        hr_notify_onboarding_assigned($employeeId, [$taskId]); // the people who do that area's work
    }

    /**
     * New hires in the signed-in person's scope with their task counts, newest hire first; only the ones with open
     * tasks unless $showAll.
     */
    public function people(bool $showAll): array
    {
        [$where, $params] = hr_scope_filter('onboarding.task.view');
        return hr_all(
            "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, e.hire_date, d.name AS department_name,
                    COUNT(t.task_id) AS total, SUM(t.completed_at IS NOT NULL) AS done,
                    SUM(t.completed_at IS NULL AND t.due_date < CURDATE()) AS overdue
               FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
               LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE $where GROUP BY e.employee_id " . ($showAll ? '' : 'HAVING done < total') . '
              ORDER BY e.hire_date DESC',
            $params
        );
    }

    /** The employee's tasks, open ones first by due date. */
    public function tasks(string $employeeId): array
    {
        return hr_all(
            "SELECT t.*, u.username AS completed_by_name FROM onboarding_tasks t LEFT JOIN users u ON u.user_id = t.completed_by
              WHERE t.employee_id = ? ORDER BY t.completed_at IS NOT NULL, t.due_date, t.title",
            [$employeeId]
        );
    }
}
