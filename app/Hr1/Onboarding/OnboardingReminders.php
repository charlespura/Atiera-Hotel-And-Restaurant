<?php

namespace App\Hr1\Onboarding;

use App\Support\Db;
use App\Support\Notifications\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Onboarding reminders (legacy hr_send_onboarding_reminders() in app/Hr1/Onboarding/onboarding-notifications.php), sent by
 * the morning job (php artisan notifications:reminders):
 *   - Email/Discord alerts only when a task is due tomorrow or became overdue yesterday.
 *   - Tasks that are only still overdue are listed again on Mondays, in the bell only.
 *   - At most one reminder per person, area and department a day, even if the job runs twice.
 */
final class OnboardingReminders
{
    public function __construct(private Notifier $notifier) {}

    /**
     * hr_onboarding_area_owners(): [permission, options] of the people who do an area's tasks.
     *
     * @return array{string, array<string, string>}
     */
    public static function areaOwners(string $area): array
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

    /**
     * "A (Dec 3), B (Dec 5) and 2 more" from labels, at most $show of them.
     *
     * @param list<string> $labels
     */
    public static function list(array $labels, int $show = 3): string
    {
        $shown = array_slice($labels, 0, $show);
        $more = count($labels) - count($shown);
        if ($more > 0) {
            return implode(', ', $shown)." and $more more";
        }
        $last = array_pop($shown);

        return $shown ? implode(', ', $shown).' and '.$last : (string) $last;
    }

    /** Returns how many people were reminded. */
    public function send(?string $today = null): int
    {
        $day = CarbonImmutable::parse($today ?? date('Y-m-d'));
        $today = $day->format('Y-m-d');
        $tomorrow = $day->addDay()->format('Y-m-d');
        $yesterday = $day->subDay()->format('Y-m-d');
        $isMonday = $day->format('N') === '1';
        try {
            $rows = Db::all('SELECT t.title, t.owner_area, t.due_date, e.employee_id, e.department_id, e.first_name, e.last_name, d.name AS department_name
                               FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
                               LEFT JOIN departments d ON d.department_id = e.department_id
                              WHERE t.completed_at IS NULL AND t.due_date IS NOT NULL AND t.due_date <= ? AND e.status IN (1, 2)
                              ORDER BY t.due_date, e.first_name, e.last_name, t.title', [$tomorrow]);
        } catch (Throwable $error) {
            Log::error('Onboarding reminders failed: '.$error->getMessage());

            return 0;
        }
        $groups = [];
        foreach ($rows as $row) {
            $due = substr((string) $row['due_date'], 0, 10);
            $name = $row['first_name'].' '.$row['last_name'];
            $key = $row['owner_area'].'|'.($row['department_id'] ?? '');
            $groups[$key] ??= ['area' => $row['owner_area'], 'department_id' => $row['department_id'], 'department' => $row['department_name'],
                'people' => [], 'tasks' => 0, 'alert' => false, 'overdue' => 0];
            if ($due === $tomorrow) {
                $when = 'due tomorrow';
                $groups[$key]['alert'] = true;
            } elseif ($due === $today) {
                $when = 'due today';
            } else {
                $when = 'overdue since '.CarbonImmutable::parse($due)->format('M j');
                $groups[$key]['overdue']++;
                if ($due === $yesterday) {
                    $groups[$key]['alert'] = true;
                }
            }
            $groups[$key]['people'][$row['employee_id']]['name'] = $name;
            $groups[$key]['people'][$row['employee_id']]['tasks'][] = $row['title']." ($when)";
            $groups[$key]['tasks']++;
        }

        $reminded = 0;
        foreach ($groups as $group) {
            if (! $group['alert'] && ! $isMonday) {
                continue;
            }
            [$permission, $options] = self::areaOwners((string) $group['area']);
            $count = $group['tasks'];
            $people = array_map(static fn (array $person): string => $person['name'].': '.self::list($person['tasks'], 3), array_values($group['people']));
            $more = count($people) - 3;
            $list = implode('; ', array_slice($people, 0, 3)).($more > 0 ? "; and $more more ".($more === 1 ? 'person' : 'people') : '');
            $title = $group['overdue'] ? ($count === 1 ? 'Onboarding task overdue' : "$count onboarding tasks need attention")
                : ($count === 1 ? 'Onboarding task due soon' : "$count onboarding tasks due soon");
            $where = $group['department'] ? ' in '.$group['department'] : '';
            $reminded += $this->notifier->permission($permission, $group['department_id'], 'onboarding_tasks',
                'reminder:'.$today.':'.$group['area'].':'.($group['department_id'] ?? ''), $title, 'Onboarding'.$where.' – '.$list.'.',
                $options + ['once' => true, 'alerts' => $group['alert']]);
        }

        return $reminded;
    }
}
