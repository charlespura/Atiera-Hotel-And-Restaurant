<?php

namespace App\Hr3\Shift;

use App\Models\User;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use Carbon\CarbonImmutable;

final class AutoBalanceService
{
    public function __construct(
        private RosterService $roster,
        private AuditTrail $audit,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function activeShifts(): array
    {
        return Db::all(
            "SELECT shift_id, shift_code, name, start_time, end_time
               FROM shifts WHERE is_active = 1 AND shift_id NOT LIKE 'shift-%'
              ORDER BY is_overnight, start_time, shift_id",
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function departments(bool $ownDepartment, string $userDepartment): array
    {
        return $ownDepartment
            ? Db::all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment])
            : Db::all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** @return array<int, array<string, mixed>> */
    public function positionsIn(string $department): array
    {
        return $department !== '' ? Db::all(
            'SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id AND e.department_id = p.department_id
              WHERE e.department_id = ? AND e.status = 1 ORDER BY p.title',
            [$department],
        ) : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function staff(string $department, string $position): array
    {
        return Lookups::positionMatches($department, $position) ? Db::all(
            "SELECT employee_id, first_name, last_name, CONCAT(first_name, ' ', last_name) AS fullname
               FROM employees
              WHERE department_id = ? AND position_id = ? AND status = 1
              ORDER BY first_name, last_name, employee_id",
            [$department, $position],
        ) : [];
    }

    /**
     * @param  list<string>  $shiftIds
     * @return array{ok: bool, message: string, plan?: array<string, mixed>}
     */
    public function balance(
        User $user,
        string $departmentId,
        string $positionId,
        string $startDate,
        int $durationDays,
        bool $replace,
        array $shiftIds,
        bool $preview = false,
        ?string $expected = null,
    ): array {
        $start = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $startDate), null, false);
        if (
            $departmentId === ''
            || $positionId === ''
            || ! $start
            || $start->format('Y-m-d') !== $startDate
            || $durationDays < 1
            || $durationDays > 31
        ) {
            return ['ok' => false, 'message' => __('Please choose the department, position, valid start date and a duration from 1 to 31 days.')];
        }
        if ($startDate < CarbonImmutable::today()->toDateString()) {
            return ['ok' => false, 'message' => __('Auto-balance plans from today forward. Past schedules are corrected by HR one day at a time.')];
        }

        $selected = array_fill_keys($shiftIds, true);
        $chosen = array_values(array_filter(
            $this->activeShifts(),
            static fn (array $shift): bool => isset($selected[(string) $shift['shift_id']]),
        ));
        if ($chosen === []) {
            return ['ok' => false, 'message' => __('Choose at least one active, non-demo shift to rotate through.')];
        }

        $employees = $this->staff($departmentId, $positionId);
        if ($employees === []) {
            return ['ok' => false, 'message' => __('No active employees found for this department and position.')];
        }

        $firstMonday = $start->startOfWeek();
        $changes = [];
        foreach ($employees as $index => $employee) {
            $restWeekday = ($index % 7) + 1;
            for ($offset = 0; $offset < $durationDays; $offset++) {
                $day = $start->addDays($offset);
                $week = intdiv((int) $firstMonday->diffInDays($day), 7);
                $shift = $chosen[($index + $week) % count($chosen)];
                $changes[] = [
                    'employee_id' => (string) $employee['employee_id'],
                    'date' => $day->toDateString(),
                    'value' => $day->dayOfWeekIso === $restWeekday ? 'rest' : (string) $shift['shift_id'],
                ];
            }
        }

        $counts = $this->roster->autoBalanceSchedule($user, $changes, $replace, $preview, $expected);
        if ($preview) {
            $shiftLabels = [];
            foreach ($this->roster->allShifts() as $id => $shift) {
                $shiftLabels[$id] = $shift['shift_code'].' ('.substr($shift['start_time'], 0, 5).'–'.substr($shift['end_time'], 0, 5).')';
            }

            return ['ok' => true, 'message' => '', 'plan' => $counts + ['shiftLabels' => $shiftLabels]];
        }
        if ($counts['stale']) {
            return ['ok' => false, 'message' => __('The roster or scheduling rules changed since the preview. Generate a new preview before applying.')];
        }
        $this->audit->log('shift.autobalance', [
            'department_id' => $departmentId,
            'position_id' => $positionId,
            'start_date' => $startDate,
            'duration_days' => $durationDays,
            'replace_existing' => $replace,
            'shift_ids' => array_column($chosen, 'shift_id'),
            'shift_count' => $counts['shift'],
            'rest_count' => $counts['rest'],
            'kept_count' => $counts['kept'],
            'skipped_count' => $counts['skipped'],
        ], [
            'description' => "Auto-balanced $durationDays day(s) from $startDate",
        ]);

        $message = "Auto-balance done from $startDate for $durationDays days: {$counts['shift']} shift(s), {$counts['rest']} rest day(s)";
        if ($counts['kept'] > 0) {
            $message .= ", {$counts['kept']} day(s) already scheduled kept";
        }
        if ($counts['skipped'] > 0) {
            $message .= ', '.$counts['skipped'].' skipped ('.implode(' ', array_keys($counts['reasons'])).')';
        }
        $message .= '.';

        return ['ok' => $counts['skipped'] === 0 || $counts['changes'] > 0, 'message' => $message];
    }
}
