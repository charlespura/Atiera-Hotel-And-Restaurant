<?php

namespace App\Hr3\Staffing;

use App\Support\Db;
use Carbon\CarbonImmutable;

/** Shared shift and approved leave checks for employee assignments across departments. */
final class Availability
{
    /** @var array<string, array{block: ?string, warn: ?string, state: string, shift: ?string}> */
    private array $cache = [];

    /** @return array<string, mixed>|null */
    public function leave(string $employeeId, string $fromDate, ?string $toDate = null): ?array
    {
        return Db::one(
            "SELECT l.start_date, l.end_date, l.half_day, COALESCE(t.leave_name, 'Leave') AS leave_type
               FROM leave_requests l LEFT JOIN leave_types t ON t.leave_type_id = l.leave_type_id
              WHERE l.employee_id = ? AND l.status = 'Approved' AND l.start_date <= ? AND l.end_date >= ?
              ORDER BY l.half_day IS NOT NULL LIMIT 1",
            [$employeeId, $toDate ?? $fromDate, $fromDate],
        );
    }

    /** @return array<string, mixed>|null */
    public function shift(string $employeeId, string $from, string $to): ?array
    {
        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);
        foreach (Db::all(
            'SELECT es.work_date, s.name, s.start_time, s.end_time, s.is_overnight
               FROM employee_schedules es JOIN shifts s ON s.shift_id = es.shift_id
              WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?',
            [$employeeId, $start->subDay()->toDateString(), $end->toDateString()],
        ) as $row) {
            $shiftStart = CarbonImmutable::parse($row['work_date'] . ' ' . $row['start_time']);
            $shiftEnd = CarbonImmutable::parse($row['work_date'] . ' ' . $row['end_time']);
            if ((bool) $row['is_overnight'] || $shiftEnd <= $shiftStart) {
                $shiftEnd = $shiftEnd->addDay();
            }
            if ($start < $shiftEnd && $end > $shiftStart) {
                $row['label'] = $row['name'] . ' ' . substr((string) $row['start_time'], 0, 5) . '–' . substr((string) $row['end_time'], 0, 5);

                return $row;
            }
        }

        return null;
    }

    /**
     * Whole-day approved leave blocks an assignment. Half-day leave and missing shifts warn only,
     * because assignments can be overtime and schedules may be incomplete.
     *
     * @return array{block: ?string, warn: ?string, state: string, shift: ?string}
     */
    public function check(string $employeeId, string $from, string $to, string $name = ''): array
    {
        $key = $employeeId . '|' . $from . '|' . $to . '|' . $name;
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        if ($name === '') {
            $employee = Db::one('SELECT first_name, last_name FROM employees WHERE employee_id = ?', [$employeeId]);
            $name = $employee
                ? trim((string) $employee['first_name'] . ' ' . (string) $employee['last_name'])
                : 'This employee';
        }
        $leave = $this->leave($employeeId, substr($from, 0, 10), substr($to, 0, 10));
        if ($leave !== null && empty($leave['half_day'])) {
            $dates = CarbonImmutable::parse($leave['start_date'])->format('M j');
            if ($leave['end_date'] !== $leave['start_date']) {
                $dates .= '–' . CarbonImmutable::parse($leave['end_date'])->format('M j');
            }

            return $this->cache[$key] = [
                'block' => $name . ' is on approved ' . $leave['leave_type'] . ' (' . $dates . ') in HR3.',
                'warn' => null,
                'state' => 'on_leave',
                'shift' => null,
            ];
        }

        $shift = $this->shift($employeeId, $from, $to);
        if ($leave !== null) {
            return $this->cache[$key] = [
                'block' => null,
                'warn' => $name . ' has a half-day (' . $leave['half_day'] . ') ' . $leave['leave_type'] . ' that day.',
                'state' => 'half_day',
                'shift' => $shift['label'] ?? null,
            ];
        }
        if ($shift === null) {
            return $this->cache[$key] = [
                'block' => null,
                'warn' => $name . ' has no HR3 shift at that time, so this counts as overtime. Add it in Shift & Schedule if needed.',
                'state' => 'no_shift',
                'shift' => null,
            ];
        }

        return $this->cache[$key] = [
            'block' => null,
            'warn' => null,
            'state' => 'on_shift',
            'shift' => $shift['label'],
        ];
    }

    /**
     * Present employee choices on-shift first and mark leave and overtime states for UI rendering.
     *
     * @param array<string|int, string> $people employee id => display name
     * @return list<array{id: string, name: string, label: string, selected: bool, disabled: bool, check: array<string, mixed>}>
     */
    public function options(array $people, string $from, string $to, string|int|null $selected = null): array
    {
        $order = ['on_shift' => 0, 'half_day' => 1, 'no_shift' => 2, 'on_leave' => 3];
        $rows = [];
        foreach ($people as $id => $name) {
            $id = (string) $id;
            $check = $this->check($id, $from, $to, (string) $name);
            $suffix = match ($check['state']) {
                'on_shift' => ' · on shift ' . $check['shift'],
                'half_day' => ' · half-day leave',
                'no_shift' => ' · no shift (overtime)',
                default => ' · ON LEAVE',
            };
            $rows[] = [
                'id' => $id,
                'name' => (string) $name,
                'label' => (string) $name . $suffix,
                'selected' => (string) $selected === $id,
                'disabled' => $check['state'] === 'on_leave',
                'check' => $check,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [
            $order[$a['check']['state']],
            $a['name'],
        ] <=> [
            $order[$b['check']['state']],
            $b['name'],
        ]);

        return $rows;
    }

    public function clearCache(): void
    {
        $this->cache = [];
    }
}
