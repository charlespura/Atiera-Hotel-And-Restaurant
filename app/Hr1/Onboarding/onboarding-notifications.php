<?php

/**
 * HR1 onboarding notifications (docs/hr3-notifications.md, "Onboarding").
 *
 * Every onboarding task belongs to an area (onboarding_tasks.owner_area). The people who do that
 * area's work are chosen by permission, like every other ATIERA notification (hr_notify_permission()):
 *
 *   HR1 → recruitment.hire        HR2 → learning.course.manage    HR3 → schedule.manage
 *   HR4 → payroll.run             IT  → user.manage               Department → the new hire's department head
 *
 * A failing notification is logged and never stops the action that caused it.
 */
require_once dirname(__DIR__, 2) . '/Support/system/hr.php';

/** [permission, hr_notify_permission() options] of the people who do an area's onboarding tasks. */
function hr_onboarding_area_owners(string $area): array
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

/** "A (Dec 3), B (Dec 5) and 2 more" from labels, at most $show of them. */
function hr_onboarding_list(array $labels, int $show = 3): string
{
    $shown = array_slice($labels, 0, $show);
    $more = count($labels) - count($shown);
    if ($more > 0) {
        return implode(', ', $shown) . " and $more more";
    }
    $last = array_pop($shown);
    return $shown ? implode(', ', $shown) . ' and ' . $last : (string) $last;
}

/** Employee name and department for onboarding messages, or null. */
function hr_onboarding_employee(string $employeeId): ?array
{
    return hr_one(
        "SELECT e.employee_id, e.department_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
           FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
          WHERE e.employee_id = ?",
        [$employeeId]
    );
}

/**
 * Tell each area about new onboarding tasks for one employee: one message per area.
 * $taskIds: only these tasks (a task added by hand); null = all open tasks (a new hire's checklist).
 * $exceptAreas: areas already told another way (the hire message already asks HR3 to set up the new hire).
 * Returns how many people were notified.
 */
function hr_notify_onboarding_assigned(string $employeeId, ?array $taskIds = null, array $exceptAreas = []): int
{
    try {
        $employee = hr_onboarding_employee($employeeId);
        if (!$employee) {
            return 0;
        }
        $sql = 'SELECT task_id, title, owner_area, due_date FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL';
        $params = [$employeeId];
        if ($taskIds !== null) {
            if (!$taskIds) {
                return 0;
            }
            $sql .= ' AND task_id IN (' . implode(', ', array_fill(0, count($taskIds), '?')) . ')';
            array_push($params, ...array_values($taskIds));
        }
        $byArea = [];
        foreach (hr_all($sql . ' ORDER BY due_date IS NULL, due_date, title', $params) as $task) {
            if (!in_array($task['owner_area'], $exceptAreas, true)) {
                $byArea[$task['owner_area']][] = $task['title'] . ($task['due_date'] ? ' (due ' . hr_date($task['due_date'], 'M j') . ')' : '');
            }
        }
        $who = $employee['name'] . ($employee['department_name'] ? ' (' . $employee['department_name'] . ')' : '');
        $notified = 0;
        foreach ($byArea as $area => $labels) {
            [$permission, $options] = hr_onboarding_area_owners($area);
            $notified += hr_notify_permission(
                $permission,
                $employee['department_id'],
                'onboarding_tasks',
                $employeeId,
                count($labels) === 1 ? 'New onboarding task' : count($labels) . ' new onboarding tasks',
                "Onboarding for $who: " . hr_onboarding_list($labels) . '.',
                $options
            );
        }
        return $notified;
    } catch (Throwable $error) {
        error_log('Onboarding notification failed: ' . $error->getMessage());
        return 0;
    }
}

/** When the last open task is completed, HR1 hears that onboarding is finished. */
function hr_notify_onboarding_finished(string $employeeId): int
{
    try {
        $counts = hr_one('SELECT COUNT(*) AS total, SUM(completed_at IS NULL) AS open FROM onboarding_tasks WHERE employee_id = ?', [$employeeId]);
        $employee = hr_onboarding_employee($employeeId);
        if (!$employee || !$counts || (int) $counts['total'] === 0 || (int) $counts['open'] > 0) {
            return 0;
        }
        return hr_notify_permission(
            'recruitment.hire',
            $employee['department_id'],
            'onboarding_tasks',
            $employeeId,
            'Onboarding finished',
            $employee['name'] . ($employee['department_name'] ? ' (' . $employee['department_name'] . ')' : '')
            . ' finished onboarding: all ' . (int) $counts['total'] . ' tasks are done.',
            ['alerts' => false, 'action' => false]
        );
    } catch (Throwable $error) {
        error_log('Onboarding notification failed: ' . $error->getMessage());
        return 0;
    }
}

/**
 * Daily reminder (tools/cron/notification-reminders.php): open onboarding tasks that are due tomorrow,
 * due today or overdue, one message per area and department.
 *
 *   - Email/Discord alerts only when a task is due tomorrow or became overdue yesterday.
 *   - Tasks that are only still overdue are listed again on Mondays, in the bell only, so nobody gets
 *     the same email every day.
 *   - At most one reminder per person, area and department a day, even if the job runs twice.
 *
 * Returns how many people were reminded.
 */
function hr_send_onboarding_reminders(?string $today = null): int
{
    $today ??= date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime("$today +1 day"));
    $yesterday = date('Y-m-d', strtotime("$today -1 day"));
    $isMonday = date('N', strtotime($today)) === '1';
    try {
        $rows = hr_all(
            "SELECT t.title, t.owner_area, t.due_date, e.employee_id, e.department_id,
                    CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
               FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
               LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE t.completed_at IS NULL AND t.due_date IS NOT NULL AND t.due_date <= ? AND e.status IN (1, 2)
              ORDER BY t.due_date, name, t.title",
            [$tomorrow]
        );
    } catch (Throwable $error) {
        error_log('Onboarding reminders failed: ' . $error->getMessage());
        return 0;
    }

    $groups = [];
    foreach ($rows as $row) {
        $key = $row['owner_area'] . '|' . ($row['department_id'] ?? '');
        $groups[$key] ??= ['area' => $row['owner_area'], 'department_id' => $row['department_id'], 'department' => $row['department_name'],
                           'people' => [], 'tasks' => 0, 'alert' => false, 'overdue' => 0];
        if ($row['due_date'] === $tomorrow) {
            $when = 'due tomorrow';
            $groups[$key]['alert'] = true;
        } elseif ($row['due_date'] === $today) {
            $when = 'due today';
        } else {
            $when = 'overdue since ' . hr_date($row['due_date'], 'M j');
            $groups[$key]['overdue']++;
            if ($row['due_date'] === $yesterday) {
                $groups[$key]['alert'] = true;
            }
        }
        $groups[$key]['people'][$row['employee_id']]['name'] = $row['name'];
        $groups[$key]['people'][$row['employee_id']]['tasks'][] = $row['title'] . " ($when)";
        $groups[$key]['tasks']++;
    }

    $reminded = 0;
    foreach ($groups as $group) {
        if (!$group['alert'] && !$isMonday) {
            continue;
        }
        [$permission, $options] = hr_onboarding_area_owners($group['area']);
        $count = $group['tasks'];
        // "Ella Cruz: Assign first shift (due tomorrow) and Enroll face (overdue since Dec 1); Juan Reyes: ..."
        $people = array_map(static fn ($person) => $person['name'] . ': ' . hr_onboarding_list($person['tasks'], 3), array_values($group['people']));
        $more = count($people) - 3;
        $list = implode('; ', array_slice($people, 0, 3)) . ($more > 0 ? "; and $more more " . ($more === 1 ? 'person' : 'people') : '');
        $title = $group['overdue'] ? ($count === 1 ? 'Onboarding task overdue' : "$count onboarding tasks need attention")
                                   : ($count === 1 ? 'Onboarding task due soon' : "$count onboarding tasks due soon");
        $where = $group['department'] ? ' in ' . $group['department'] : '';
        $reminded += hr_notify_permission(
            $permission,
            $group['department_id'],
            'onboarding_tasks',
            'reminder:' . $today . ':' . $group['area'] . ':' . ($group['department_id'] ?? ''),
            $title,
            'Onboarding' . $where . ' – ' . $list . '.',
            $options + ['once' => true, 'alerts' => $group['alert']]
        );
    }
    return $reminded;
}
