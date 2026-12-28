<?php

namespace App\Shared\Settings;

use App\Shared\Notifications\NotificationRoutes;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Notification management (legacy app/Shared/Settings/NotificationAlertService.php): the alerts switch of one
 * notification or of a whole department (notification_department_status, which also covers that department's existing
 * notifications), the filters, and who each notification is about and was sent to, looked up once per table for a
 * page of rows. "Alerts" are the email, Discord and pop-up messages; the bell always shows a notification.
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
        'helpdesk' => 'Helpdesk ticket', 'hotel_feedback' => 'Guest feedback', 'loyalty_members' => 'Loyalty member', 'facility_reservations' => 'Facility booking', 'purchase_requests' => 'Purchase request',
        'purchase_orders' => 'Purchase order', 'stock_requests' => 'Stock request', 'maintenance_orders' => 'Maintenance',
        'assets' => 'Asset', 'receiving_reports' => 'Delivery received', 'fin_vouchers' => 'Payment voucher',
        'fin_journal' => 'Journal entry', 'rest_orders' => 'Restaurant order', 'rest_qr_orders' => 'QR order', 'rest_events' => 'Banquet inquiry', 'suppliers' => 'Supplier accreditation',
        'applicant_documents' => 'Applicant document', 'fleet_trips' => 'Trip', 'account_security' => 'Sign-in security', 'security_alerts' => 'Security alert', 'test' => 'Test',
        'document_requests' => 'Document request', 'announcements' => 'Announcement', 'visitors' => 'Visitor',
        'applications' => 'Job application', 'interviews' => 'Interview', 'job_offers' => 'Job offer', 'job_requisitions' => 'Job requisition',
        'probation_reviews' => 'Probation review', 'appraisals' => 'Appraisal', 'my_appraisal' => 'My appraisal', 'recognitions' => 'Recognition',
        'courses' => 'Course', 'training_sessions' => 'Training session', 'ess_change_requests' => 'Profile change request',
        'employee_job_history' => 'Job change', 'payroll_periods' => 'Payroll', 'payslips' => 'Payslip', 'employee_bank_changes' => 'Bank account change',
        'employee_loans' => 'Loan or cash advance', 'approval_escalations' => 'Approval waiting too long', 'approval_delegations' => 'Backup approver',
        'compensation_adjustments' => 'Pay adjustment', 'benefit_enrollments' => 'Benefit enrollment', 'diag_requests' => 'Diagnostic check-up', 'separations' => 'Separation',
        'onboarding_tasks' => 'Onboarding task', 'competency_assessments' => 'Competency rating', 'succession_plans' => 'Succession plan',
    ];

    /** Notification source => [table, id column]: which employee the notification is about. */
    public const EMPLOYEE_SOURCES = [
        'employee_schedules' => ['employee_schedules', 'schedule_id'], 'leave_requests' => ['leave_requests', 'leave_request_id'],
        'employee_shift_requests' => ['employee_shift_requests', 'request_id'], 'employee_leave_balance' => ['employee_leave_balance', 'id'],
        'claims' => ['claims', 'claim_id'], 'attendance_anomalies' => ['attendance_anomalies', 'id'],
    ];

    public static function typeLabel(string $source): string
    {
        return self::TYPES[$source] ?? ucfirst(str_replace('_', ' ', $source));
    }

    /** Turns alerts on or off for a department: its switch and its existing notifications. */
    public function setDepartment(string $department, bool $on, string $adminId): void
    {
        [$sql, $params] = NotificationRoutes::departmentsSql([$department]);
        Db::tx(function () use ($department, $on, $adminId, $sql, $params): void {
            if (Db::val('SELECT 1 FROM notification_department_status WHERE department = ?', [$department])) {
                Db::exec('UPDATE notification_department_status SET is_enabled = ?, updated_by = ? WHERE department = ?', [$on ? 1 : 0, $adminId, $department]);
            } else {
                Db::exec('INSERT INTO notification_department_status (department, is_enabled, updated_by) VALUES (?, ?, ?)', [$department, $on ? 1 : 0, $adminId]);
            }
            Db::exec("UPDATE notifications SET is_enabled = ? WHERE $sql", [$on ? 1 : 0, ...$params]);
        });
    }

    /** Turns alerts on or off for one notification (it always stays in the bell). */
    public function setNotification(int $notificationId, bool $on): void
    {
        Db::exec('UPDATE notifications SET is_enabled = ? WHERE notification_id = ?', [$on ? 1 : 0, $notificationId]);
    }

    /**
     * app_notification_department_alerts(): department code => alerts on (on when the table is missing).
     *
     * @return array<string, bool>
     */
    public function departmentAlerts(): array
    {
        $on = array_fill_keys(array_keys(NotificationPreferenceService::DEPARTMENTS), true);
        try {
            foreach (Db::all('SELECT department, is_enabled FROM notification_department_status') as $row) {
                if (isset($on[$row['department']])) {
                    $on[$row['department']] = (bool) $row['is_enabled'];
                }
            }
        } catch (Throwable) {
            // not imported yet: alerts stay on
        }

        return $on;
    }

    /**
     * How many notifications each source has, sorted by the readable name.
     *
     * @return list<array<string, mixed>>
     */
    public function typeCounts(): array
    {
        $counts = Db::all('SELECT source_table, COUNT(*) AS n FROM notifications GROUP BY source_table');
        usort($counts, static fn (array $a, array $b): int => strcmp(self::typeLabel((string) $a['source_table']), self::typeLabel((string) $b['source_table'])));

        return $counts;
    }

    /**
     * The filters (type, department, alerts, read, days, q) as SQL: [conditions, parameters]. Unknown values are
     * ignored; q matches the title or the message (the legacy table search).
     *
     * @param array<string, string> $filters
     * @param list<array<string, mixed>> $typeCounts
     * @return array{0: list<string>, 1: list<mixed>}
     */
    public function where(array $filters, array $typeCounts, ?CarbonImmutable $now = null): array
    {
        $where = [];
        $params = [];
        if (in_array($filters['type'] ?? '', array_column($typeCounts, 'source_table'), true)) {
            $where[] = 'source_table = ?';
            $params[] = $filters['type'];
        }
        if (isset(NotificationPreferenceService::DEPARTMENTS[$filters['department'] ?? ''])) {
            [$sql, $departmentParams] = NotificationRoutes::departmentsSql([$filters['department']]);
            $where[] = $sql;
            array_push($params, ...$departmentParams);
        }
        if (in_array($filters['alerts'] ?? '', ['on', 'off'], true)) {
            $where[] = 'is_enabled = '.($filters['alerts'] === 'on' ? 1 : 0);
        }
        if (in_array($filters['read'] ?? '', ['read', 'unread'], true)) {
            $where[] = 'is_read = '.($filters['read'] === 'read' ? 1 : 0);
        }
        if (in_array($filters['days'] ?? '', ['7', '30', '90'], true)) {
            $where[] = 'created_at >= ?';
            $params[] = ($now ?? CarbonImmutable::now())->subDays((int) $filters['days'])->format('Y-m-d H:i:s');
        }
        if (($q = trim((string) ($filters['q'] ?? ''))) !== '') {
            $where[] = '(title LIKE ? OR message LIKE ?)';
            array_push($params, '%'.$q.'%', '%'.$q.'%');
        }

        return [$where, $params];
    }

    /**
     * @param list<mixed> $params
     * @param list<string> $where
     */
    public function count(array $where, array $params): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM notifications'.($where ? ' WHERE '.implode(' AND ', $where) : ''), $params);
    }

    /**
     * One page of notifications, newest first, with type, department, who it is about and who received it.
     *
     * @param list<mixed> $params
     * @param list<string> $where
     * @return list<array<string, mixed>>
     */
    public function page(array $where, array $params, int $limit, int $offset): array
    {
        $rows = Db::all('SELECT notification_id, source_table, source_id, recipient_id, title, message, is_read, is_enabled, created_at FROM notifications'
            .($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY created_at DESC, notification_id DESC LIMIT '.max(1, $limit).' OFFSET '.max(0, $offset), $params);
        [$about, $sentTo] = $this->recipients($rows);

        return array_map(static function (array $n) use ($about, $sentTo): array {
            $person = $about($n);

            return [
                'notification_id' => (int) $n['notification_id'],
                'title' => (string) $n['title'],
                'message' => (string) $n['message'],
                'type' => self::typeLabel((string) $n['source_table']),
                'department' => NotificationPreferenceService::DEPARTMENTS[NotificationRoutes::meta((string) $n['source_table'])['department']] ?? '',
                'about' => $person[0] ?? null,
                'about_department' => $person[1] ?? null,
                'sent_to' => $sentTo($n),
                'created_at' => (string) $n['created_at'],
                'is_read' => (bool) $n['is_read'],
                'is_enabled' => (bool) $n['is_enabled'],
            ];
        }, $rows);
    }

    /**
     * Who each notification of a page is about, and who received it (one query per table): [about(n): ?[name, department],
     * sentTo(n): string].
     *
     * @param list<array<string, mixed>> $notifications
     * @return array{\Closure, \Closure}
     */
    public function recipients(array $notifications): array
    {
        $employeeOf = [];
        $bySource = [];
        foreach ($notifications as $n) {
            $bySource[$n['source_table']][] = $n['source_id'];
        }
        foreach (self::EMPLOYEE_SOURCES as $source => [$table, $idColumn]) {
            foreach (self::lookup("SELECT $idColumn AS id, employee_id FROM $table WHERE $idColumn IN (%s)", $bySource[$source] ?? []) as $row) {
                $employeeOf["$source|{$row['id']}"] = $row['employee_id'];
            }
        }
        foreach ($bySource['employees'] ?? [] as $id) {
            $employeeOf["employees|$id"] = $id;
        }
        foreach ($bySource['employee_schedules'] ?? [] as $id) {
            if (preg_match('/^week:([^:]+):/', (string) $id, $match)) {
                $employeeOf["employee_schedules|$id"] = $match[1]; // one message per employee and week
            }
        }
        $timesheetUsers = [];
        foreach (self::lookup('SELECT timesheet_id AS id, user_id FROM timesheet WHERE timesheet_id IN (%s)', $bySource['timesheet'] ?? []) as $row) {
            $timesheetUsers["timesheet|{$row['id']}"] = $row['user_id'];
        }
        $recipientUsers = array_column($notifications, 'recipient_id');
        $people = [];
        $peopleByUser = [];
        // CONCAT_WS is not portable: the name is joined in PHP.
        $employeeSql = 'SELECT e.employee_id, e.user_id, e.first_name, e.last_name, d.name AS department
                          FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id WHERE %s IN (%%s)';
        $name = static fn (array $r): string => trim(implode(' ', array_filter([(string) ($r['first_name'] ?? ''), (string) ($r['last_name'] ?? '')], static fn (string $value): bool => $value !== '')));
        foreach (self::lookup(sprintf($employeeSql, 'e.employee_id'), array_values($employeeOf)) as $row) {
            $people[$row['employee_id']] = [$name($row), $row['department']];
        }
        foreach (self::lookup(sprintf($employeeSql, 'e.user_id'), array_merge(array_values($timesheetUsers), $recipientUsers)) as $row) {
            $peopleByUser[$row['user_id']] = [$name($row), $row['department']];
        }
        $usernames = array_column(self::lookup('SELECT user_id, username FROM users WHERE user_id IN (%s)', $recipientUsers), 'username', 'user_id');
        $about = static function (array $n) use ($employeeOf, $timesheetUsers, $people, $peopleByUser): ?array {
            $key = $n['source_table'].'|'.$n['source_id'];
            if (isset($employeeOf[$key], $people[$employeeOf[$key]])) {
                return $people[$employeeOf[$key]];
            }

            return isset($timesheetUsers[$key]) ? ($peopleByUser[$timesheetUsers[$key]] ?? null) : null;
        };
        $sentTo = static fn (array $n): string => $peopleByUser[$n['recipient_id']][0] ?? $usernames[$n['recipient_id']] ?? 'An employee';

        return [$about, $sentTo];
    }

    /**
     * Rows of "SELECT … WHERE column IN (…)" for a list of ids (none when the list is empty).
     *
     * @param list<mixed> $ids
     * @return list<array<string, mixed>>
     */
    private static function lookup(string $sql, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids), static fn (string $value): bool => $value !== '')));

        return $ids ? Db::all(sprintf($sql, implode(',', array_fill(0, count($ids), '?'))), $ids) : [];
    }
}
