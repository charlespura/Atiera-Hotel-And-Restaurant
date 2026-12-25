<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Access;
use App\Support\Db;
use Carbon\CarbonImmutable;

final class NoShiftService
{
    public const MAX_DAYS = 62;

    public function __construct(private Access $access) {}

    public static function rangeError(string $start, string $end): string
    {
        if ($end < $start) {
            return 'End date cannot be before start date.';
        }
        if ((strtotime($end) - strtotime($start)) / 86400 + 1 > self::MAX_DAYS) {
            return 'Choose at most '.self::MAX_DAYS.' days.';
        }

        return '';
    }

    /** @return array<string, array<mixed>> */
    public function missing(User $user, string $start, string $end, string $department, string $employee): array
    {
        [$scopeSql, $params] = $this->access->scopeWhere($user, 'schedule.manage', 'e');
        $where = [$scopeSql];
        if ($department !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $department;
        }
        if ($employee !== '') {
            $where[] = 'e.employee_id = ?';
            $params[] = $employee;
        }

        $dates = [];
        for ($date = $start; $date <= $end; $date = CarbonImmutable::parse($date)->addDay()->toDateString()) {
            $dates[] = $date;
        }
        $staff = Db::all(
            'SELECT e.employee_id, e.first_name, e.last_name, e.employee_code, e.hire_date,
                    d.name AS department_name, p.title AS position_title
               FROM employees e
               LEFT JOIN departments d ON d.department_id = e.department_id
               LEFT JOIN positions p ON p.position_id = e.position_id
              WHERE '.implode(' AND ', $where).'
              ORDER BY d.name, e.first_name, e.last_name',
            $params,
        );

        $scheduled = [];
        $ids = array_map('strval', array_column($staff, 'employee_id'));
        if ($ids !== []) {
            foreach (Db::all(
                'SELECT employee_id, work_date FROM employee_schedules
                  WHERE work_date BETWEEN ? AND ? AND employee_id IN ('.implode(',', array_fill(0, count($ids), '?')).')',
                [$start, $end, ...$ids],
            ) as $row) {
                $scheduled[$row['employee_id']][$row['work_date']] = true;
            }
        }

        $people = [];
        $byDate = [];
        foreach ($staff as $person) {
            $missing = array_values(array_filter($dates, static fn (string $date): bool => empty($scheduled[$person['employee_id']][$date])));
            if ($missing === []) {
                continue;
            }
            $person['missing'] = $missing;
            $people[] = $person;
            foreach ($missing as $date) {
                $byDate[$date][] = $person;
            }
        }
        ksort($byDate);

        return ['dates' => $dates, 'people' => $people, 'byDate' => $byDate];
    }

    /** @return array<mixed> */
    public function departments(): array
    {
        return array_column(Db::all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
    }

    /** @return list<array<string, mixed>> */
    public function employeeOptions(User $user): array
    {
        [$scopeSql, $params] = $this->access->scopeWhere($user, 'schedule.manage', 'e');

        return Db::all(
            "SELECT e.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS full_name, d.name AS department_name
               FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id
              WHERE $scopeSql
              ORDER BY e.first_name, e.last_name",
            $params,
        );
    }
}
