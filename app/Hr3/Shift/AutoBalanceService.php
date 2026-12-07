<?php

namespace Atiera\Hr3\Shift;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Shift auto-balance: a real rotation, checked by the HR3 schedule rules (app/Support/hr3/time.php).
 *   * every employee gets one rest day a week, staggered so each day keeps about the same number of people;
 *   * each week everyone moves forward one shift (morning -> afternoon -> night), so the chosen shifts get an even
 *     share of the people and nobody changes shift in the middle of a week;
 *   * a day that would leave less than min_rest_hours of rest becomes a rest day instead;
 *   * approved leave, days with a clock-in, approved payroll and (unless $replace) days that are already scheduled are
 *     left as they are. Demo and inactive shifts are not offered.
 *
 * Needs app/Support/hr3/time.php and app/Support/hr3/notifications.php (schedule change messages).
 */
final class AutoBalanceService
{
    /** Active shifts that can be balanced (no demo shifts), day shifts first. */
    public function activeShifts(): array
    {
        return hr_all("SELECT * FROM shifts WHERE is_active = 1 AND shift_id NOT LIKE 'shift-%' ORDER BY is_overnight, start_time");
    }

    /** Active employees of one department and position, by name. */
    public function staff(string $department, string $position): array
    {
        return $department !== '' && $position !== ''
            ? hr_all('SELECT employee_id, first_name, last_name FROM employees WHERE department_id = ? AND position_id = ? AND status = 1 ORDER BY first_name, last_name', [$department, $position])
            : [];
    }

    /**
     * Balance $durationDays days from $startDate over the $chosen shifts. Returns the flash type and message; throws
     * ValidationException when the choice is incomplete, in the past, or finds nobody.
     */
    public function balance(string $departmentId, string $positionId, string $startDate, int $durationDays, bool $replace, array $chosen): array
    {
        if (!$departmentId || !$positionId || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !$durationDays || !$chosen) {
            throw new ValidationException('Please choose the department, position, start date, number of days and at least one shift.');
        }
        if ($startDate < date('Y-m-d')) {
            throw new ValidationException('Auto-balance plans from today forward. Past schedules are corrected by HR one day at a time.');
        }
        $employees = $this->staff($departmentId, $positionId);
        if (!$employees) {
            throw new ValidationException('No employees found for this department and position.');
        }
        $k = count($chosen);
        $firstMonday = strtotime('monday this week', strtotime($startDate));
        $counts = ['shift' => 0, 'rest' => 0, 'kept' => 0, 'skipped' => 0];
        $reasons = [];

        foreach ($employees as $index => $emp) {
            $emp_id = $emp['employee_id'];
            $restWeekday = ($index % 7) + 1; // 1 = Monday ... 7 = Sunday, staggered
            $existing = hr3_schedule_rows($emp_id, $startDate, date('Y-m-d', strtotime("$startDate +" . ($durationDays - 1) . ' days')));
            for ($i = 0; $i < $durationDays; $i++) {
                $date = date('Y-m-d', strtotime("$startDate +$i days"));
                if (!$replace && hr3_day_kind($existing[$date] ?? null) !== 'none') {
                    $counts['kept']++;
                    continue;
                }
                $week = intdiv((int) ((strtotime($date) - $firstMonday) / 86400), 7);
                $shift = $chosen[($index + $week) % $k];
                $value = (int) date('N', strtotime($date)) === $restWeekday ? 'rest' : $shift['shift_id'];
                $saved = hr3_schedule_save($emp_id, $date, $value);
                if (!$saved['saved'] && $value !== 'rest') {
                    // Too little rest after the previous shift (a change of shift at the week boundary): rest day instead.
                    $restError = (bool) array_filter($saved['errors'], static fn ($e) => strpos($e, 'of rest') !== false);
                    $saved = $restError ? hr3_schedule_save($emp_id, $date, 'rest') : $saved;
                    $value = 'rest';
                }
                if (!$saved['saved']) {
                    $counts['skipped']++;
                    $reasons[$saved['errors'][0] ?? 'Skipped'] = true;
                    continue;
                }
                hr3_schedule_changed($emp_id, $date); // one message per employee and week
                if ($value === 'rest') {
                    $counts['rest']++;
                    continue;
                }
                $counts['shift']++;
            }
        }

        // Employees hear about their new shifts through the schedule notifications (bell, email, Discord by the cron).
        app_audit('shift.autobalance', ['description' => "Auto-balanced $durationDays day(s) from $startDate", 'details' => ['department_id' => $departmentId, 'position_id' => $positionId] + $counts]);
        return [$counts['skipped'] && !$counts['shift'] ? 'danger' : 'success', "Auto-balance done from $startDate for $durationDays days: {$counts['shift']} shift(s), {$counts['rest']} rest day(s)"
            . ($counts['kept'] ? ", {$counts['kept']} day(s) already scheduled kept" : '')
            . ($counts['skipped'] ? ", {$counts['skipped']} skipped (" . implode(' ', array_keys($reasons)) . ')' : '') . '.'];
    }

    /** The departments a manager may pick: their own, or all by name. */
    public function departments(bool $ownDepartment, string $userDepartment): array
    {
        return $ownDepartment ? hr_all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment]) : hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** The positions held by active employees of a department, by title. */
    public function positionsIn(string $department): array
    {
        return $department !== '' ? hr_all('SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id
                                           WHERE e.department_id = ? AND e.status = 1 ORDER BY p.title', [$department]) : [];
    }
}
