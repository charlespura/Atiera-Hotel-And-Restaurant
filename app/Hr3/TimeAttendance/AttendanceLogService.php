<?php

namespace Atiera\Hr3\TimeAttendance;

/**
 * HR3 Attendance log: break in / break out on the employee's open attendance, the attendance records table
 * (server-side DataTables, app/Support/system/datatables.php), today's figures and the employee's own attendance.
 * Clock times are fixed in Corrections (hr3_correction_file()), not here.
 *
 * Needs app/Support/hr3/time.php, app/Support/hr3/files.php and app/Support/system/datatables.php.
 */
final class AttendanceLogService
{
    /** The list filters of the records table. */
    public const FILTERS = ['all', 'late', 'missing_clock_out', 'break_violation', 'no_photo'];

    /**
     * Break in or out ($action 'break_in' or 'break_out') on the employee's open attendance, inside the shift
     * hours, when the shift allows a break. Returns [flash type, message], or null when there is nothing to record.
     */
    public function takeBreak(string $employeeId, string $action): ?array
    {
        $attendance = hr_one("SELECT a.attendance_id, a.break_in, a.break_out, a.clock_in, s.work_date, s.shift_id, sh.start_time, sh.end_time, sh.break_minutes
                                FROM attendance a
                                JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                                JOIN employees e ON s.employee_id = e.employee_id
                                JOIN shifts sh ON s.shift_id = sh.shift_id
                               WHERE e.employee_id = ? AND a.clock_out IS NULL
                               ORDER BY a.clock_in DESC LIMIT 1", [$employeeId]);
        if (!$attendance) {
            return null;
        }
        $clockInDate = date('Y-m-d', strtotime($attendance['clock_in']));
        $shiftStart = strtotime($clockInDate . ' ' . $attendance['start_time']);
        $shiftEnd = strtotime($clockInDate . ' ' . $attendance['end_time']);
        if ($attendance['start_time'] > $attendance['end_time']) {
            $shiftEnd += 24 * 3600;
        }
        $nowTimestamp = time();
        $breakAllowed = (int) $attendance['break_minutes'];
        if ($nowTimestamp < $shiftStart || $nowTimestamp > $shiftEnd) {
            return ['danger', 'Cannot record break outside shift hours.'];
        }
        if ($action === 'break_in' && !$attendance['break_in']) {
            if ($breakAllowed === 0) {
                return ['danger', 'This shift does not allow a break.'];
            }
            hr_exec('UPDATE attendance SET break_in = ? WHERE attendance_id = ? LIMIT 1', [date('Y-m-d H:i:s'), $attendance['attendance_id']]);
            return ['success', 'Break started.'];
        }
        if ($action === 'break_out' && $attendance['break_in'] && !$attendance['break_out']) {
            if ($breakAllowed === 0) {
                return ['danger', 'This shift does not allow a break.'];
            }
            $breakDurationMinutes = ($nowTimestamp - strtotime($attendance['break_in'])) / 60;
            $breakViolation = 0;
            $overMinutes = 0;
            if ($breakDurationMinutes > $breakAllowed) {
                $breakViolation = 1;
                $overMinutes = round($breakDurationMinutes - $breakAllowed, 2);
            }
            hr_exec(
                'UPDATE attendance SET break_out = ?, break_violation = ?, break_over_minutes = ? WHERE attendance_id = ? LIMIT 1',
                [date('Y-m-d H:i:s'), $breakViolation, (float) $overMinutes, $attendance['attendance_id']]
            );
            return [$breakViolation ? 'danger' : 'success', $breakViolation ? "Break exceeded allowed {$breakAllowed} minutes by {$overMinutes} minutes." : 'Break ended.'];
        }
        return null;
    }

    /**
     * One page of the attendance records table from $listFrom to $listTo, filtered by $attendanceFilter (see
     * FILTERS); $dtScope 'department' limits it to the department of $employeeId. Returns what hr_dt_send() sends.
     */
    public function table(string $listFrom, string $listTo, string $attendanceFilter, string $dtScope, string $employeeId): array
    {
        $dtFrom = $listFrom;
        $dtTo = $listTo;
        $dtWhere = 's.work_date BETWEEN ? AND ?';
        $dtParams = [$dtFrom, $dtTo];
        $lateGrace = max(0, (int) hr3_rules()['grace']);
        $lateSql = "sh.start_time IS NOT NULL AND a.clock_in IS NOT NULL AND a.clock_in > DATE_ADD(CONCAT(s.work_date, ' ', sh.start_time), INTERVAL {$lateGrace} MINUTE)";
        // No clock-out only counts as missing once the shift has ended (overnight shifts end the next day);
        // without a shift end time, once the work date is over. Before that the person is still working.
        $missingOutSql = "a.clock_out IS NULL AND (CASE WHEN sh.end_time IS NULL THEN s.work_date < CURDATE()
            ELSE NOW() > DATE_ADD(CONCAT(s.work_date, ' ', sh.end_time), INTERVAL IF(sh.is_overnight = 1 OR sh.end_time <= sh.start_time, 1, 0) DAY) END)";
        if ($attendanceFilter === 'late') {
            $dtWhere .= " AND ($lateSql)";
        } elseif ($attendanceFilter === 'missing_clock_out') {
            $dtWhere .= " AND ($missingOutSql)";
        } elseif ($attendanceFilter === 'break_violation') {
            $dtWhere .= ' AND a.break_violation = 1';
        } elseif ($attendanceFilter === 'no_photo') {
            $dtWhere .= " AND (NULLIF(a.clock_in_image, '') IS NULL OR NULLIF(a.clock_out_image, '') IS NULL)";
        }
        if ($dtScope === 'department') {
            $dtWhere .= ' AND e.department_id = ?';
            $dtParams[] = (string) (hr_one('SELECT department_id FROM employees WHERE employee_id = ?', [$employeeId])['department_id'] ?? '');
        }
        $statusSql = "CASE WHEN ($missingOutSql) THEN 'Missing out' WHEN a.break_violation = 1 THEN 'Break over' WHEN ($lateSql) THEN CONCAT('Late ', CEIL(TIMESTAMPDIFF(SECOND, CONCAT(s.work_date, ' ', sh.start_time), a.clock_in) / 60), 'm') WHEN a.clock_out IS NULL THEN 'Working' ELSE 'On time' END";
        $dtTime = static fn ($value): string => !empty($value) ? date('H:i', strtotime((string) $value)) : '—';
        $dtDate = static fn ($value): string => !empty($value) ? date('D, M j', strtotime((string) $value)) : '—';
        $dtHours = static function ($value): string {
            if ($value === null || $value === '') {
                return '—';
            }
            $minutes = max(0, (int) round((float) $value * 60));
            return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'm';
        };
        // Photos are private files served through include/hr3-file.php and enlarged in the page's dialog.
        $dtPhoto = static function (array $row, string $kind): string {
            if (empty($row[$kind . '_image'])) {
                $label = $kind === 'clock_in' ? 'Clock-in photo missing' : 'Clock-out photo missing';
                return '<span class="attendance-photo-placeholder" aria-label="' . $label . '" title="' . $label . '"></span>';
            }
            $url = htmlspecialchars(hr3_file_url($kind, (string) $row['attendance_id']), ENT_QUOTES, 'UTF-8');
            $label = $kind === 'clock_in' ? 'Clock-in photo' : 'Clock-out photo';
            return '<a class="attendance-photo-link" href="' . $url . '" data-attendance-photo="' . $url . '" data-photo-label="' . $label
                . '" aria-label="View ' . $label . '"><img src="' . $url . '" loading="lazy" alt="' . $label . '"></a>';
        };
        return hr_dt_query(
            'e.employee_id, e.first_name, e.last_name, d.name AS department_name, p.title AS position, s.work_date, sh.start_time, a.attendance_id,
             a.clock_in, a.clock_out, a.break_in, a.break_out, a.break_violation, a.break_over_minutes, a.clock_in_image, a.clock_out_image,
             a.hours_worked, a.remarks, (' . $missingOutSql . ') AS missing_out',
            'attendance a JOIN employee_schedules s ON a.schedule_id = s.schedule_id
             JOIN employees e ON s.employee_id = e.employee_id LEFT JOIN departments d ON e.department_id = d.department_id
             LEFT JOIN positions p ON e.position_id = p.position_id LEFT JOIN shifts sh ON s.shift_id = sh.shift_id',
            $dtWhere,
            $dtParams,
            [
                ['order' => 'e.last_name, e.first_name', 'search' => "CONCAT_WS(' ', e.first_name, e.last_name, e.employee_id, d.name, p.title)"],
                ['order' => 's.work_date', 'search' => 's.work_date'],
                ['order' => 'a.clock_in', 'search' => 'a.clock_in'],
                ['order' => 'a.break_in', 'search' => 'a.break_in'],
                ['order' => 'a.hours_worked', 'search' => null],
                ['order' => "CASE WHEN ($missingOutSql) THEN 0 WHEN a.break_violation = 1 THEN 1 WHEN ($lateSql) THEN 2 WHEN a.clock_out IS NULL THEN 3 ELSE 4 END", 'search' => "CONCAT(($statusSql), ' ', COALESCE(a.remarks, ''))"],
                ['order' => null, 'search' => null],
            ],
            's.work_date DESC, e.employee_id',
            static function (array $row) use ($dtTime, $dtDate, $dtHours, $dtPhoto, $lateGrace): array {
                $e = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
                $employeeMeta = array_values(array_filter([(string) ($row['position'] ?? ''), (string) ($row['department_name'] ?? '')], static fn ($value) => trim($value) !== ''));
                $employee = '<span class="attendance-employee-name" title="ID: ' . $e($row['employee_id']) . '"><strong>'
                    . $e(trim((string) $row['first_name'] . ' ' . (string) $row['last_name'])) . '</strong></span>';
                if ($employeeMeta) {
                    $employee .= '<small class="hr-muted attendance-employee-meta">' . $e(implode(' · ', $employeeMeta)) . '</small>';
                }
                if (trim((string) ($row['remarks'] ?? '')) !== '') {
                    $employee .= '<details class="attendance-remarks"><summary>Remarks</summary><span>' . nl2br($e($row['remarks'])) . '</span></details>';
                }

                $timeIn = $dtTime($row['clock_in'] ?? null);
                $timeOut = $dtTime($row['clock_out'] ?? null);
                $overnight = !empty($row['clock_in']) && !empty($row['clock_out'])
                    && date('Y-m-d', strtotime((string) $row['clock_out'])) > date('Y-m-d', strtotime((string) $row['clock_in']));
                $time = '<span class="attendance-time">' . $e($timeIn) . ' → ' . $e($timeOut)
                    . ($overnight ? ' <small class="attendance-next-day">+1d</small>' : '') . '</span>';

                $break = '<span class="hr-muted">—</span>';
                if (!empty($row['break_in']) || !empty($row['break_out'])) {
                    $breakIn = $dtTime($row['break_in'] ?? null);
                    $breakOut = $dtTime($row['break_out'] ?? null);
                    $duration = '';
                    if (!empty($row['break_in']) && !empty($row['break_out'])) {
                        $durationMinutes = max(0, (int) round((strtotime((string) $row['break_out']) - strtotime((string) $row['break_in'])) / 60));
                        $duration = ' (' . $durationMinutes . ' min)';
                    }
                    $break = '<span class="attendance-time">' . $e($breakIn) . ' → ' . $e($breakOut) . $e($duration) . '</span>';
                }

                $lateMinutes = 0;
                if (!empty($row['clock_in']) && !empty($row['start_time'])) {
                    $shiftStart = strtotime((string) $row['work_date'] . ' ' . (string) $row['start_time']);
                    $clockIn = strtotime((string) $row['clock_in']);
                    if ($clockIn > $shiftStart + $lateGrace * 60) {
                        $lateMinutes = (int) ceil(($clockIn - $shiftStart) / 60);
                    }
                }
                if (!empty($row['missing_out'])) {
                    $status = '<span class="hr-badge hr-badge-danger attendance-status-missing">Missing out</span>';
                } elseif (!empty($row['break_violation'])) {
                    $over = (int) round((float) ($row['break_over_minutes'] ?? 0));
                    $status = '<span class="hr-badge hr-badge-danger" title="Break exceeded by ' . $over . ' min">Break over</span>';
                } elseif ($lateMinutes > 0) {
                    $status = '<span class="hr-badge hr-badge-warning attendance-status-late">Late ' . $lateMinutes . 'm</span>';
                } elseif (empty($row['clock_out'])) {
                    $status = '<span class="hr-badge hr-badge-info">Working</span>';
                } else {
                    $status = '<span class="hr-badge hr-badge-success">On time</span>';
                }

                return [
                    $employee,
                    $e($dtDate($row['work_date'] ?? null)),
                    $time,
                    $break,
                    $e($dtHours($row['hours_worked'] ?? null)),
                    $status,
                    '<span class="attendance-photo-pair">' . $dtPhoto($row, 'clock_in') . $dtPhoto($row, 'clock_out') . '</span>',
                ];
            }
        );
    }

    public function departmentOf(string $employeeId)
    {
        return hr_val('SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1', [$employeeId]);
    }

    /** Today's figures, for everyone or ($departmentId) one department: employees, schedules, clock-ins, hours. */
    public function today(?string $departmentId): array
    {
        $deptFilter = $departmentId !== null ? ' AND e.department_id = ? ' : '';
        $deptParams = $departmentId !== null ? [$departmentId] : [];
        $today = date('Y-m-d');
        return [
            'employees' => hr_val("SELECT COUNT(*) FROM employees e WHERE 1=1 $deptFilter", $deptParams) ?? 0,
            'scheduled' => hr_val("SELECT COUNT(*) FROM employee_schedules es JOIN employees e ON e.employee_id = es.employee_id WHERE es.work_date = ? $deptFilter", array_merge([$today], $deptParams)) ?? 0,
            'attendance' => hr_val("SELECT COUNT(*) FROM attendance a JOIN employee_schedules es ON a.schedule_id = es.schedule_id JOIN employees e ON e.employee_id = es.employee_id
                                     WHERE es.work_date = ? $deptFilter", array_merge([$today], $deptParams)) ?? 0,
            'hours' => round((float) (hr_val("SELECT SUM(a.hours_worked) FROM attendance a JOIN employee_schedules es ON a.schedule_id = es.schedule_id JOIN employees e ON e.employee_id = es.employee_id
                                               WHERE es.work_date = ? $deptFilter", array_merge([$today], $deptParams)) ?? 0), 2),
        ];
    }

    /** The employee's attendance, newest first. */
    public function mine(string $employeeId): array
    {
        return hr_all("SELECT s.work_date, a.attendance_id, a.clock_in, a.clock_out, a.break_in, a.break_out, a.hours_worked, a.remarks
                         FROM attendance a
                         JOIN users u ON a.user_id = u.user_id
                         JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                         JOIN employees e ON s.employee_id = e.employee_id
                        WHERE e.employee_id = ?
                        ORDER BY s.work_date DESC, a.clock_in DESC", [$employeeId]);
    }

    /** The employee's latest attendance (clock and break times), or []. */
    public function latest(string $employeeId): array
    {
        return hr_one('SELECT a.clock_in, a.clock_out, a.break_in, a.break_out FROM attendance a JOIN employee_schedules s ON a.schedule_id = s.schedule_id
                        WHERE s.employee_id = ? ORDER BY a.clock_in DESC LIMIT 1', [$employeeId]) ?? [];
    }

    /** Seconds worked so far on $latest, less the break. */
    public static function workedSeconds(array $latest): int
    {
        $worked = 0;
        if (!empty($latest['clock_in'])) {
            $worked = (strtotime($latest['clock_out'] ?: 'now') - strtotime($latest['clock_in']));
            if (!empty($latest['break_in'])) {
                $worked -= strtotime($latest['break_out'] ?: 'now') - strtotime($latest['break_in']);
            }
        }
        return $worked;
    }
}
