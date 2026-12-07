<?php

namespace Atiera\Hr3\Shift;

use DateTimeImmutable;

/**
 * HR3 Roster: the week grid of one department and position for schedule managers, and "My schedule" (published weeks
 * only, app/Support/hr3/roster.php) for everyone else. Each cell is saved through hr3_schedule_save()
 * (app/Support/hr3/time.php: no shift on approved leave, none on a day with a clock-in or approved payroll, rest
 * between shifts, past days only by HR, rest-day work marked for payroll), and the employee is told once per week.
 *
 * Needs app/Support/hr3/time.php, app/Support/hr3/notifications.php and app/Support/hr3/roster.php.
 */
final class RosterService
{
    /** Monday of the week of a Y-m-d date (today when not a date). */
    public static function monday(string $date): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $day = $parsed && $parsed->format('Y-m-d') === $date ? $parsed : new DateTimeImmutable('today');
        return $day->modify('monday this week')->format('Y-m-d');
    }

    /** The week grid of one department and position: employees, cell values, notes, leave, holidays. */
    public function week(string $department, string $position, string $monday): array
    {
        $days = array_map(static fn ($i) => date('Y-m-d', strtotime("$monday +$i days")), range(0, 6));
        $out = ['days' => $days, 'employees' => [], 'cells' => [], 'notes' => [], 'restWork' => [], 'leave' => [], 'holidays' => []];
        if ($department === '' || $position === '') {
            return $out;
        }
        $out['employees'] = hr_all("SELECT employee_id, employee_code, department_id, CONCAT(first_name, ' ', last_name) AS fullname
                                      FROM employees WHERE department_id = ? AND position_id = ? ORDER BY first_name", [$department, $position]);
        $ids = array_map('strval', array_column($out['employees'], 'employee_id'));
        if (!$ids) {
            return $out;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (hr_all(
            "SELECT employee_id, work_date, shift_id, status, rest_day_work, notes FROM employee_schedules WHERE employee_id IN ($in) AND work_date BETWEEN ? AND ?",
            array_merge($ids, [$days[0], $days[6]])
        ) as $row) {
            $value = $row['status'] === 'rest_day' ? 'rest' : ($row['status'] === 'scheduled' ? (string) $row['shift_id'] : '');
            $out['cells'][$row['employee_id']][$row['work_date']] = $value;
            $out['notes'][$row['employee_id']][$row['work_date']] = (string) $row['notes'];
            if ((int) $row['rest_day_work'] === 1) {
                $out['restWork'][$row['employee_id']][$row['work_date']] = true;
            }
        }
        foreach (hr_all(
            "SELECT employee_id, start_date, end_date FROM leave_requests WHERE status = 'Approved' AND half_day IS NULL AND employee_id IN ($in) AND start_date <= ? AND end_date >= ?",
            array_merge($ids, [$days[6], $days[0]])
        ) as $row) {
            foreach ($days as $d) {
                if ($d >= $row['start_date'] && $d <= $row['end_date']) {
                    $out['leave'][$row['employee_id']][$d] = true;
                }
            }
        }
        foreach (hr_all("SELECT h.holiday_date, h.holiday_name, t.color_code, t.is_paid FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                          WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'", [$days[0], $days[6]]) as $row) {
            $out['holidays'][$row['holiday_date']] = $row;
        }
        return $out;
    }

    /** Locked: approved whole-day leave or an unpaid holiday (nothing can be scheduled). */
    public static function locked(array $week, string $employeeId, string $date): bool
    {
        $holiday = $week['holidays'][$date] ?? null;
        return !empty($week['leave'][$employeeId][$date]) || ($holiday && !(int) $holiday['is_paid']);
    }

    /** The schedule a notification link (?id=) points to (a schedule id, or an employee's latest schedule). */
    public function scheduleFor(string $id): ?array
    {
        return hr_one('SELECT es.employee_id, es.work_date, e.department_id, e.position_id FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id
                        WHERE es.schedule_id = ? OR es.employee_id = ? ORDER BY (es.schedule_id = ?) DESC, es.work_date DESC LIMIT 1', [$id, $id, $id]);
    }

    public function departmentExists(string $department): bool
    {
        return (bool) hr_val('SELECT 1 FROM departments WHERE department_id = ?', [$department]);
    }

    /**
     * Save the wanted cells ([employee][date] => '' | 'rest' | shift id) of $week. Cells of employees outside the
     * roster or the manager's scope, locked, unchanged or not a real value are skipped. Returns
     * ['saved' => n, 'errors' => [...], 'warnings' => [warning => true]].
     */
    public function saveCells(array $week, array $wanted): array
    {
        $people = array_column($week['employees'], null, 'employee_id');
        $shiftIds = array_column(hr_all('SELECT shift_id FROM shifts WHERE is_active = 1'), 'shift_id');
        $valid = static fn (string $v): bool => $v === '' || $v === 'rest' || in_array($v, $shiftIds, true);
        $saved = 0;
        $errors = [];
        $warnings = [];
        foreach ($wanted as $employeeId => $dates) {
            $person = $people[$employeeId] ?? null;
            if (!$person || !hr_can('schedule.manage', hr_target($person))) {
                continue; // not in this roster, or not your department
            }
            foreach ($dates as $date => $value) {
                if (!in_array($date, $week['days'], true) || !$valid($value) || self::locked($week, $employeeId, $date)
                    || $value === (string) ($week['cells'][$employeeId][$date] ?? '')) {
                    continue; // unchanged, locked or not a real value
                }
                $result = hr3_schedule_save($employeeId, $date, $value === '' ? null : $value);
                if (!$result['saved']) {
                    $errors[] = $person['fullname'] . ' ' . date('D M j', strtotime($date)) . ': ' . implode(' ', $result['errors']);
                    continue;
                }
                hr3_schedule_changed($employeeId, $date); // one message per employee and week, sent at the end
                app_audit('shift.schedule.save', ['description' => 'Schedule of ' . $date . ': ' . ($value === '' ? 'removed' : ($value === 'rest' ? 'rest day' : 'shift')),
                    'details' => ['employee_id' => $employeeId, 'work_date' => $date, 'shift_id' => $value === '' ? null : $value, 'rest_day_work' => $result['rest_day_work'], 'warnings' => $result['warnings']]]);
                foreach ($result['warnings'] as $w) {
                    $warnings[$w] = true;
                }
                $saved++;
            }
        }
        return ['saved' => $saved, 'errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * Save the changed notes ([employee][date] => text) of $week. A note alone is not a work day (status
     * 'unassigned', so no absence either). Returns how many were saved.
     */
    public function saveNotes(array $week, array $notes): int
    {
        $people = array_column($week['employees'], null, 'employee_id');
        $notesSaved = 0;
        foreach ($notes as $employeeId => $dates) {
            $person = $people[(string) $employeeId] ?? null;
            if (!$person || !hr_can('schedule.manage', hr_target($person))) {
                continue;
            }
            foreach ((array) $dates as $date => $note) {
                $note = mb_substr(trim((string) $note), 0, 500);
                if (!in_array((string) $date, $week['days'], true) || $note === (string) ($week['notes'][$employeeId][$date] ?? '')) {
                    continue;
                }
                hr_exec("INSERT INTO employee_schedules (employee_id, work_date, notes, status, created_at, updated_at) VALUES (?, ?, ?, 'unassigned', NOW(), NOW())
                         ON DUPLICATE KEY UPDATE notes = VALUES(notes), updated_at = NOW()", [(string) $employeeId, (string) $date, $note]);
                $notesSaved++;
            }
        }
        return $notesSaved;
    }

    /** The employee's linked Discord account, if any. */
    public function discordOf(string $employeeId): ?array
    {
        return hr_one('SELECT discord_id FROM employee_discord WHERE employee_id = ?', [$employeeId]);
    }

    /** Active shifts, earliest first. */
    public function activeShifts(): array
    {
        return hr_all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
    }

    /** Every shift by id (old schedules may use a switched-off shift). */
    public function allShifts(): array
    {
        return array_column(hr_all('SELECT shift_id, shift_code, name, start_time, end_time FROM shifts'), null, 'shift_id');
    }

    /** The departments a manager may pick: their own, or all by name. */
    public function departments(bool $ownDepartment, string $userDepartment): array
    {
        return $ownDepartment ? hr_all('SELECT department_id, name FROM departments WHERE department_id = ?', [$userDepartment]) : hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    /** The positions held in a department, by title. */
    public function positionsIn(string $department): array
    {
        return $department !== '' ? hr_all('SELECT DISTINCT p.position_id, p.title FROM positions p JOIN employees e ON e.position_id = p.position_id
                                           WHERE e.department_id = ? ORDER BY p.title', [$department]) : [];
    }

    /** Employees in the manager's scope, and how many of them are scheduled today and this week. */
    public function stats(): array
    {
        [$scopeSql, $scopeParams] = hr_scope_filter('schedule.manage', 'e');
        $today = date('Y-m-d');
        $sunday = date('Y-m-d', strtotime('sunday this week'));
        return hr_one("SELECT COUNT(*) AS employees,
                            COALESCE(SUM(EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date = ?)), 0) AS today,
                            COALESCE(SUM(EXISTS (SELECT 1 FROM employee_schedules es WHERE es.employee_id = e.employee_id AND es.work_date BETWEEN ? AND ?)), 0) AS week
                       FROM employees e WHERE $scopeSql", array_merge([$today, date('Y-m-d', strtotime('monday this week')), $sunday], $scopeParams)) ?: [];
    }

    /** The employee's published schedule rows of a month, by date. */
    public function mySchedule(string $employeeId, string $monthStart, string $monthEnd): array
    {
        $mine = [];
        foreach (hr_all('SELECT es.work_date, es.shift_id, es.status, es.notes, es.rest_day_work FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ? AND '
            . hr3_roster_published_sql('es'), [$employeeId, $monthStart, $monthEnd]) as $row) {
            $mine[$row['work_date']] = $row;
        }
        return $mine;
    }

    /** The days of a month the employee is on approved leave ([date => true]). */
    public function myLeave(string $employeeId, string $monthStart, string $monthEnd): array
    {
        $myLeave = [];
        foreach (hr_all("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date <= ? AND end_date >= ?", [$employeeId, $monthEnd, $monthStart]) as $row) {
            for ($d = max($row['start_date'], $monthStart); $d <= min($row['end_date'], $monthEnd); $d = date('Y-m-d', strtotime("$d +1 day"))) {
                $myLeave[$d] = true;
            }
        }
        return $myLeave;
    }

    /** The active holidays between two dates, by date. */
    public function holidaysBetween(string $from, string $to): array
    {
        return array_column(hr_all("SELECT h.holiday_date, h.holiday_name, t.color_code, t.is_paid FROM holidays h JOIN holiday_types t ON t.holiday_type_id = h.holiday_type_id
                                           WHERE h.holiday_date BETWEEN ? AND ? AND h.status = 'Active'", [$from, $to]), null, 'holiday_date');
    }
}
