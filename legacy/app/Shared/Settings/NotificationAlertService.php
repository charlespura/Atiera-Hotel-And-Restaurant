<?php

namespace Atiera\Shared\Settings;

use mysqli;

/**
 * Notification Management (administrators): the alerts switch of one notification or of a whole department
 * (notification_department_status, which also covers that department's existing notifications), the filters,
 * and who each notification is about and was sent to, looked up once per table for a page of rows.
 */
final class NotificationAlertService
{
    /** Readable name of each notification source. */
    public const TYPES = [
        'employee_schedules' => 'Schedule', 'employee_shift_requests' => 'Shift request', 'leave_requests' => 'Leave request',
        'employee_leave_balance' => 'Leave balance', 'timesheet' => 'Timesheet', 'attendance_anomalies' => 'Attendance issue',
        'attendance_exceptions' => 'Attendance exception', 'attendance_corrections' => 'Attendance correction', 'timesheet_cutoffs' => 'Timesheet cut-off',
        'claims' => 'Claim', 'overtime_requests' => 'Overtime', 'ob_requests' => 'Official business', 'employees' => 'Employee record',
        'rest_table_bookings' => 'Table booking', 'hotel_reservations' => 'Room reservation', 'hotel_hk_tasks' => 'Housekeeping task',
        'lost_items' => 'Found item', 'lost_inquiries' => 'Lost item inquiry',
        'helpdesk' => 'Helpdesk ticket', 'hotel_feedback' => 'Guest feedback', 'facility_reservations' => 'Facility booking', 'purchase_requests' => 'Purchase request',
        'purchase_orders' => 'Purchase order', 'stock_requests' => 'Stock request', 'maintenance_orders' => 'Maintenance',
        'assets' => 'Asset', 'receiving_reports' => 'Delivery received', 'fin_vouchers' => 'Payment voucher',
        'fin_journal' => 'Journal entry', 'rest_orders' => 'Restaurant order', 'rest_qr_orders' => 'QR order', 'rest_events' => 'Banquet inquiry', 'suppliers' => 'Supplier accreditation', 'applicant_documents' => 'Applicant document', 'fleet_trips' => 'Trip', 'account_security' => 'Sign-in security', 'security_alerts' => 'Security alert', 'test' => 'Test',
        // HR1, HR2, HR4 and ADM
        'document_requests' => 'Document request', 'announcements' => 'Announcement', 'visitors' => 'Visitor',
        'applications' => 'Job application', 'interviews' => 'Interview', 'job_offers' => 'Job offer', 'job_requisitions' => 'Job requisition',
        'probation_reviews' => 'Probation review', 'appraisals' => 'Appraisal', 'my_appraisal' => 'My appraisal', 'recognitions' => 'Recognition',
        'courses' => 'Course', 'training_sessions' => 'Training session', 'ess_change_requests' => 'Profile change request',
        'employee_job_history' => 'Job change', 'payroll_periods' => 'Payroll', 'payslips' => 'Payslip', 'employee_bank_changes' => 'Bank account change', 'employee_loans' => 'Loan or cash advance', 'approval_escalations' => 'Approval waiting too long', 'approval_delegations' => 'Backup approver',
        'compensation_adjustments' => 'Pay adjustment', 'benefit_enrollments' => 'Benefit enrollment', 'diag_requests' => 'Diagnostic check-up', 'separations' => 'Separation',
        'onboarding_tasks' => 'Onboarding task', 'competency_assessments' => 'Competency rating', 'succession_plans' => 'Succession plan',
    ];

    /** Notification source => [table in the main database, its id column]: which employee the notification is about. */
    public const EMPLOYEE_SOURCES = [
        'employee_schedules' => ['employee_schedules', 'schedule_id'], 'leave_requests' => ['leave_requests', 'leave_request_id'],
        'employee_shift_requests' => ['employee_shift_requests', 'request_id'], 'employee_leave_balance' => ['employee_leave_balance', 'id'],
        'claims' => ['claims', 'claim_id'], 'attendance_anomalies' => ['attendance_anomalies', 'id'],
    ];

    public function __construct(private mysqli $db)
    {
        require_once APP_ROOT . '/app/Shared/Notifications/notification-preferences.php';
    }

    public static function typeLabel(string $source): string
    {
        return self::TYPES[$source] ?? ucfirst(str_replace('_', ' ', $source));
    }

    /** Turns alerts on or off for a department: its switch and its existing notifications. */
    public function setDepartment(string $department, int $on, string $adminId): void
    {
        $stmt = $this->db->prepare('INSERT INTO notification_department_status (department, is_enabled, updated_by) VALUES (?, ?, ?)
                                ON DUPLICATE KEY UPDATE is_enabled = VALUES(is_enabled), updated_by = VALUES(updated_by)');
        $stmt->bind_param('sis', $department, $on, $adminId);
        $stmt->execute();
        [$departmentSql, $departmentParams] = hr_notification_departments_sql([$department]);
        $stmt = $this->db->prepare("UPDATE notifications SET is_enabled = ? WHERE $departmentSql");
        $stmt->bind_param('i' . str_repeat('s', count($departmentParams)), $on, ...$departmentParams);
        $stmt->execute();
    }

    /** Turns alerts on or off for one notification (it always stays in the bell). */
    public function setNotification(int $notificationId, int $on): void
    {
        $stmt = $this->db->prepare('UPDATE notifications SET is_enabled = ? WHERE notification_id = ?');
        $stmt->bind_param('ii', $on, $notificationId);
        $stmt->execute();
    }

    /** Department code => alerts on. */
    public function departmentAlerts(): array
    {
        return app_notification_department_alerts($this->db);
    }

    /** How many notifications each source has, sorted by the readable name. */
    public function typeCounts(): array
    {
        $typeCounts = $this->db->query('SELECT source_table, COUNT(*) AS n FROM notifications GROUP BY source_table')->fetch_all(MYSQLI_ASSOC);
        usort($typeCounts, static fn ($a, $b) => strcmp(self::typeLabel($a['source_table']), self::typeLabel($b['source_table'])));

        return $typeCounts;
    }

    /** The filters (type, department, alerts, read, days) as SQL: [conditions, parameters]. Unknown values are ignored. */
    public function where(array $filters, array $departments, array $typeCounts): array
    {
        $where = [];
        $params = [];
        if (in_array($filters['type'] ?? '', array_column($typeCounts, 'source_table'), true)) {
            $where[] = 'source_table = ?';
            $params[] = $filters['type'];
        }
        if (isset($departments[$filters['department'] ?? ''])) {
            [$departmentSql, $departmentParams] = hr_notification_departments_sql([$filters['department']]);
            $where[] = $departmentSql;
            array_push($params, ...$departmentParams);
        }
        if (in_array($filters['alerts'] ?? '', ['on', 'off'], true)) {
            $where[] = 'is_enabled = ' . ($filters['alerts'] === 'on' ? 1 : 0);
        }
        if (in_array($filters['read'] ?? '', ['read', 'unread'], true)) {
            $where[] = 'is_read = ' . ($filters['read'] === 'read' ? 1 : 0);
        }
        if (in_array($filters['days'] ?? '', ['7', '30', '90'], true)) {
            $where[] = 'created_at >= NOW() - INTERVAL ' . (int) $filters['days'] . ' DAY';
        }

        return [$where, $params];
    }

    public function count(array $where, array $params): int
    {
        return (int) (hr_one('SELECT COUNT(*) AS n FROM notifications' . ($where ? ' WHERE ' . implode(' AND ', $where) : ''), $params)['n'] ?? 0);
    }

    /**
     * Who each notification of a page is about, and who received it (one query per table, for this page only):
     * [about(n): ?[name, department], sentTo(n): string].
     */
    public function recipients(array $notifications): array
    {
        $employeeOf = []; // "source|id" => employee_id
        $bySource = [];
        foreach ($notifications as $n) {
            $bySource[$n['source_table']][] = $n['source_id'];
        }
        foreach (self::EMPLOYEE_SOURCES as $source => [$table, $idColumn]) {
            foreach (self::lookup($this->db, "SELECT `$idColumn` AS id, employee_id FROM `$table` WHERE `$idColumn` IN (%s)", $bySource[$source] ?? []) as $row) {
                $employeeOf["$source|{$row['id']}"] = $row['employee_id'];
            }
        }
        foreach ($bySource['employees'] ?? [] as $id) {
            $employeeOf["employees|$id"] = $id;
        }
        foreach ($bySource['employee_schedules'] ?? [] as $id) {
            if (preg_match('/^week:([^:]+):/', (string) $id, $match)) {
                $employeeOf["employee_schedules|$id"] = $match[1]; // one message per employee and week (app/Hr3/notifications.php)
            }
        }
        $timesheetUsers = [];
        foreach (self::lookup($this->db, 'SELECT timesheet_id AS id, user_id FROM timesheet WHERE timesheet_id IN (%s)', $bySource['timesheet'] ?? []) as $row) {
            $timesheetUsers["timesheet|{$row['id']}"] = $row['user_id'];
        }
        $recipientUsers = array_column($notifications, 'recipient_id'); // every notification is personal
        $people = [];       // employee_id => [name, department]
        $peopleByUser = []; // user_id => [name, department]
        $employeeSql = "SELECT e.employee_id, e.user_id, TRIM(CONCAT_WS(' ', e.first_name, e.last_name)) AS name, d.name AS department
                          FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE %s IN (%%s)";
        foreach (self::lookup($this->db, sprintf($employeeSql, 'e.employee_id'), array_values($employeeOf)) as $row) {
            $people[$row['employee_id']] = [$row['name'], $row['department']];
        }
        foreach (self::lookup($this->db, sprintf($employeeSql, 'e.user_id'), array_merge(array_values($timesheetUsers), $recipientUsers)) as $row) {
            $peopleByUser[$row['user_id']] = [$row['name'], $row['department']];
        }
        $usernames = array_column(self::lookup($this->db, 'SELECT user_id, username FROM users WHERE user_id IN (%s)', $recipientUsers), 'username', 'user_id');
        $about = static function (array $n) use ($employeeOf, $timesheetUsers, $people, $peopleByUser): ?array {
            $key = $n['source_table'] . '|' . $n['source_id'];
            if (isset($employeeOf[$key], $people[$employeeOf[$key]])) {
                return $people[$employeeOf[$key]];
            }
            return isset($timesheetUsers[$key]) ? ($peopleByUser[$timesheetUsers[$key]] ?? null) : null;
        };
        $sentTo = static fn (array $n): string => $peopleByUser[$n['recipient_id']][0] ?? $usernames[$n['recipient_id']] ?? 'An employee';

        return [$about, $sentTo];
    }

    /** Rows of "SELECT … WHERE column IN (…)" for a list of ids (none when the list is empty). */
    private static function lookup(mysqli $db, string $sql, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), 'strlen')));
        if (!$ids) {
            return [];
        }
        $stmt = $db->prepare(sprintf($sql, implode(',', array_fill(0, count($ids), '?'))));
        $stmt->bind_param(str_repeat('s', count($ids)), ...$ids);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }
}
