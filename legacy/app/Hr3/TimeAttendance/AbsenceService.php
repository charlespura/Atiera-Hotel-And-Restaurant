<?php

namespace Atiera\Hr3\TimeAttendance;

use Atiera\Exceptions\ValidationException;
use Throwable;

/**
 * HR3 Absences: the absences found by the detection (hr3_detect_absences(), also run hourly by
 * cronjob-absence.php) and the ones HR records by hand, with the list and today's figures for the page.
 * Deciding an absence is hr3_absence_decide() (app/Hr3/TimeAttendance/exceptions.php), shared with Exceptions.
 *
 * Needs app/Hr3/TimeAttendance/exceptions.php and app/Hr3/time.php.
 */
final class AbsenceService
{
    /** The filters the list keeps in the address. */
    public const FILTERS = ['employee_id', 'date_from', 'date_to', 'status', 'absence_type', 'auto_detected'];
    public const STATUSES = ['Recorded', 'Reviewed', 'Approved', 'Rejected', 'Excused'];
    public const TYPES = ['Unexcused' => 'Unexcused', 'Excused' => 'Excused', 'Sick-No-Cert' => 'Sick (No Cert)', 'Emergency' => 'Emergency', 'Approved Leave' => 'Approved Leave'];
    public const TYPE_TONES = ['Unexcused' => 'hr-badge-danger', 'Excused' => 'hr-badge-success', 'Sick-No-Cert' => 'hr-badge-warning', 'Emergency' => 'hr-badge-warning', 'Approved Leave' => 'hr-badge-info'];

    /**
     * Record an absence by hand for $employeeId on $date: only on a scheduled shift with no clock-in (the detection
     * does the same every day). Throws ValidationException when it cannot be recorded.
     */
    public function record(string $employeeId, string $date, string $reason, ?string $userId): void
    {
        $schedule = hr_one("SELECT es.schedule_id FROM employee_schedules es WHERE es.employee_id = ? AND es.work_date = ? AND es.status = 'scheduled' AND es.shift_id IS NOT NULL", [$employeeId, $date]);
        if (!$schedule) {
            throw new ValidationException('There is no scheduled shift on that date: an absence needs a work day.');
        }
        if (hr_val('SELECT 1 FROM attendance WHERE schedule_id = ? AND clock_in IS NOT NULL', [$schedule['schedule_id']])) {
            throw new ValidationException('The employee clocked in that day: correct the attendance instead.');
        }
        if (hr_val('SELECT 1 FROM absences WHERE schedule_id = ?', [$schedule['schedule_id']])) {
            throw new ValidationException('That absence is already recorded.');
        }
        if (hr3_locked($date)) {
            throw new ValidationException('The payroll for that date is approved.');
        }
        hr_exec("INSERT INTO absences (schedule_id, employee_id, absence_date, absence_type, days, reason, auto_detected, status, reviewed_by, reviewed_at)
                 VALUES (?, ?, ?, 'Unexcused', 1, ?, 0, 'Recorded', ?, NOW())", [$schedule['schedule_id'], $employeeId, $date, $reason, $userId]);
    }

    /**
     * Run the absence detection from $start to $end (swapped when reversed; at most 92 days, a quarter, so a typo
     * cannot scan years). Returns [flash type, message].
     */
    public function detect(?string $start, ?string $end): array
    {
        if (!$start || !$end) {
            return ['danger', 'Please select start and end dates.'];
        }
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }
        if ((strtotime($end) - strtotime($start)) / 86400 > 92) {
            $start = date('Y-m-d', strtotime("$end -92 days"));
        }
        try {
            $detected = hr3_detect_absences($start, $end);
            app_audit('attendance.absence.detect', ['description' => "Detected absences from $start to $end ($detected found)", 'details' => ['start' => $start, 'end' => $end, 'detected' => $detected]]);
            return ['success', $detected > 0 ? "Absence detection completed: $detected absences found." : 'Absence detection completed. No new absences found.'];
        } catch (Throwable $error) {
            error_log('Absence detection failed: ' . $error->getMessage());
            return ['danger', 'Absence detection failed. See the server log.'];
        }
    }

    /**
     * The absences matching $filters (see FILTERS; employee_id matches a name or an ID), newest first. Managers
     * ($scope 'department') see their department $departmentId.
     */
    public function list(array $filters, string $scope, string $departmentId): array
    {
        $where = [];
        $params = [];
        $search = (string) ($filters['employee_id'] ?? '');
        if ($search !== '') { // name or ID
            $where[] = "(a.employee_id LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
            array_push($params, "%$search%", "%$search%");
        }
        if (($filters['date_from'] ?? '') !== '') {
            $where[] = 'a.absence_date >= ?';
            $params[] = $filters['date_from'];
        }
        if (($filters['date_to'] ?? '') !== '') {
            $where[] = 'a.absence_date <= ?';
            $params[] = $filters['date_to'];
        }
        if (($filters['status'] ?? '') !== '') {
            $where[] = 'a.status = ?';
            $params[] = $filters['status'];
        }
        if (($filters['absence_type'] ?? '') !== '') {
            $where[] = 'a.absence_type = ?';
            $params[] = $filters['absence_type'];
        }
        if (($filters['auto_detected'] ?? '') !== '') {
            $where[] = 'a.auto_detected = ?';
            $params[] = (int) $filters['auto_detected'];
        }
        if ($scope === 'department' && $departmentId) { // managers: their department
            $where[] = 'e.department_id = ?';
            $params[] = $departmentId;
        }

        return hr_all("SELECT a.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, e.employee_code, d.name AS department_name,
                              p.title AS position_title, es.work_date AS scheduled_date, lr.leave_request_id, lr.status AS leave_status, lr.reason AS leave_reason
                         FROM absences a
                         LEFT JOIN employees e ON a.employee_id = e.employee_id
                         LEFT JOIN departments d ON e.department_id = d.department_id
                         LEFT JOIN positions p ON e.position_id = p.position_id
                         LEFT JOIN employee_schedules es ON a.schedule_id = es.schedule_id
                         LEFT JOIN leave_requests lr ON a.employee_id = lr.employee_id AND a.absence_date BETWEEN lr.start_date AND lr.end_date AND lr.status = 'Approved'
                        " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . '
                        ORDER BY a.absence_date DESC, a.created_at DESC', $params);
    }

    /** Today at a glance: active employees, shifts scheduled, clock-ins and minutes worked. */
    public function today(string $date): array
    {
        return [
            'employees' => (int) hr_val('SELECT COUNT(*) FROM employees WHERE status = 1'),
            'scheduled' => (int) hr_val("SELECT COUNT(*) FROM employee_schedules WHERE work_date = ? AND status = 'scheduled'", [$date]),
            'attendance' => (int) hr_val('SELECT COUNT(*) FROM attendance WHERE DATE(clock_in) = ?', [$date]),
            'minutes' => (int) hr_val('SELECT SUM(TIMESTAMPDIFF(MINUTE, clock_in, clock_out)) FROM attendance WHERE DATE(clock_in) = ? AND clock_out IS NOT NULL', [$date]),
        ];
    }

    /** The absence $absenceId being decided: from the list $absences when it is there, else from the database. */
    public function forDecision(array $absences, string $absenceId): ?array
    {
        $deciding = null;
        foreach ($absences as $row) {
            if ((string) $row['absence_id'] === $absenceId) {
                $deciding = $row;
            }
        }
        return $deciding ?? hr_one("SELECT a.*, CONCAT(e.first_name, ' ', e.last_name) AS employee_name FROM absences a LEFT JOIN employees e ON e.employee_id = a.employee_id WHERE a.absence_id = ?", [$absenceId]);
    }

    /** Active employees for the manual absence form: employee_id => "Name (CODE)". */
    public function employeeOptions(): array
    {
        $map = [];
        foreach (hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name, employee_code FROM employees WHERE status = 1 ORDER BY first_name") as $emp) {
            $map[(string) $emp['employee_id']] = $emp['full_name'] . ' (' . $emp['employee_code'] . ')';
        }
        return $map;
    }

    /** leave_type_id => leave name. */
    public function leaveTypes(): array
    {
        return array_column(hr_all('SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name'), 'leave_name', 'leave_type_id');
    }
}
