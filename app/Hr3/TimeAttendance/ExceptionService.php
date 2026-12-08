<?php

namespace Atiera\Hr3\TimeAttendance;

/**
 * HR3 Attendance exceptions: the inbox of attendance problems, compared with the schedule. The detection and the
 * decisions are in app/Hr3/TimeAttendance/exceptions.php; this class runs a check for a date range and reads the list.
 *
 * Needs app/Hr3/TimeAttendance/exceptions.php.
 */
final class ExceptionService
{
    public const STATUS_TONES = ['Open' => 'warning', 'Explained' => 'info', 'Resolved' => 'success', 'Dismissed' => 'neutral'];
    public const SEVERITY_TONES = ['serious' => 'danger', 'action' => 'warning', 'info' => 'neutral'];
    public const SEVERITY_LABELS = ['serious' => 'Serious', 'action' => 'Needs action', 'info' => 'For information'];
    public const OWNER_LABELS = ['employee' => 'the employee', 'manager' => 'the manager', 'hr' => 'HR'];

    /**
     * Check attendance from $from to $to (at most today, and at most 62 days): new absences, timesheets and
     * exceptions. Returns the success message.
     */
    public function recheck(?string $from, ?string $to): string
    {
        $from ??= date('Y-m-d', strtotime('-14 days'));
        $to = min($to ?? date('Y-m-d'), date('Y-m-d'));
        if ((strtotime($to) - strtotime($from)) / 86400 > 62) {
            $from = date('Y-m-d', strtotime("$to -62 days"));
        }
        $absences = hr3_detect_absences($from, $to);
        hr3_timesheet_sync(['from' => $from, 'to' => $to]);
        $result = hr3_exceptions_scan($from, $to);
        hr_audit('attendance.exception.check', ['from' => $from, 'to' => $to] + $result, null, ['description' => "Checked attendance from $from to $to"]);
        return sprintf(
            'Checked %s to %s: %d new, %d updated, %d closed because the record is now right%s.',
            hr_date($from, 'M j'),
            hr_date($to, 'M j'),
            $result['new'],
            $result['updated'],
            $result['fixed'],
            $absences ? ", $absences new absence(s)" : ''
        );
    }

    /**
     * The exceptions the signed-in person may see (attendance.view scope) matching $filters (status open, closed or
     * all; type; from; to; department; q, a name or code), the ones to act on first.
     */
    public function rows(array $filters): array
    {
        [$scopeWhere, $params] = hr_scope_filter('attendance.view', 'e');
        $where = [$scopeWhere, 'x.work_date BETWEEN ? AND ?'];
        $params = [...$params, $filters['from'], $filters['to']];
        $where[] = ['open' => "x.status IN ('Open', 'Explained')", 'closed' => "x.status IN ('Resolved', 'Dismissed')", 'all' => '1 = 1'][$filters['status']];
        if ($filters['type'] !== '') {
            $where[] = 'x.type = ?';
            $params[] = $filters['type'];
        }
        if ($filters['department'] !== '') {
            $where[] = 'e.department_id = ?';
            $params[] = $filters['department'];
        }
        if ($filters['q'] !== '') {
            $where[] = "(CONCAT(e.first_name, ' ', e.last_name) LIKE ? OR e.employee_code LIKE ?)";
            $params[] = '%' . $filters['q'] . '%';
            $params[] = '%' . $filters['q'] . '%';
        }
        return hr_all("SELECT x.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.employee_code, e.department_id, e.user_id, d.name AS department_name,
                              u.username AS resolved_by_name, a.attendance_id
                         FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                         LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN users u ON u.user_id = x.resolved_by
                         LEFT JOIN attendance a ON a.schedule_id = x.schedule_id
                        WHERE " . implode(' AND ', $where) . "
                        ORDER BY FIELD(x.status, 'Explained', 'Open', 'Resolved', 'Dismissed'), FIELD(x.severity, 'serious', 'action', 'info'), x.work_date DESC, name", $params);
    }

    public function departments(): array
    {
        return hr_all('SELECT department_id, name FROM departments ORDER BY name');
    }

    public function leaveTypes(): array
    {
        return hr_all('SELECT leave_type_id, leave_name FROM leave_types ORDER BY leave_name');
    }
}
