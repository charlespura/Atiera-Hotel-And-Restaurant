<?php

namespace Atiera\Hr3\Shift;

/**
 * HR3 No shift: employees in the manager's scope with no schedule row (neither a shift nor a rest day) on a day of
 * the chosen dates. Read only: schedules are given in Roster or Auto-balance.
 */
final class NoShiftService
{
    public const MAX_DAYS = 62;

    /** Why the dates cannot be shown ('' when they can). */
    public static function rangeError(string $start, string $end): string
    {
        if ($end < $start) {
            return 'End date cannot be before start date.';
        }
        if ((strtotime($end) - strtotime($start)) / 86400 + 1 > self::MAX_DAYS) {
            return 'Choose at most ' . self::MAX_DAYS . ' days.';
        }
        return '';
    }

    /**
     * The employees with days missing between $start and $end, optionally of one department or one employee.
     * Returns ['dates' => [...], 'people' => [... with 'missing' => dates], 'byDate' => [date => people]].
     */
    public function missing(string $start, string $end, string $department, string $employee): array
    {
        [$scopeSql, $scopeParams] = hr_scope_filter('schedule.manage', 'e');
        $where = [$scopeSql];
        $params = $scopeParams;
        if ($department !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $department;
        }
        if ($employee !== '') {
            $where[] = 'e.employee_id = ?';
            $params[] = $employee;
        }

        $people = [];
        $byDate = [];
        $dates = [];
        for ($d = $start; $d <= $end; $d = date('Y-m-d', strtotime("$d +1 day"))) {
            $dates[] = $d;
        }
        $staff = hr_all("SELECT e.employee_id, e.first_name, e.last_name, e.employee_code, e.hire_date, d.name AS department_name, p.title AS position_title
                           FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions p ON p.position_id = e.position_id
                          WHERE " . implode(' AND ', $where) . ' ORDER BY d.name, e.first_name, e.last_name', $params);
        $scheduled = [];
        if ($staff) {
            $ids = array_map('strval', array_column($staff, 'employee_id'));
            foreach (hr_all(
                'SELECT employee_id, work_date FROM employee_schedules WHERE work_date BETWEEN ? AND ? AND employee_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
                array_merge([$start, $end], $ids)
            ) as $row) {
                $scheduled[$row['employee_id']][$row['work_date']] = true;
            }
        }
        foreach ($staff as $row) {
            $missing = array_values(array_filter($dates, static fn ($d) => empty($scheduled[$row['employee_id']][$d])));
            if (!$missing) {
                continue;
            }
            $row['missing'] = $missing;
            $people[] = $row;
            foreach ($missing as $d) {
                $byDate[$d][] = $row;
            }
        }
        ksort($byDate);
        return ['dates' => $dates, 'people' => $people, 'byDate' => $byDate];
    }

    /** Every department name by id. */
    public function departments(): array
    {
        return array_column(hr_all('SELECT department_id, name FROM departments ORDER BY name'), 'name', 'department_id');
    }
}
