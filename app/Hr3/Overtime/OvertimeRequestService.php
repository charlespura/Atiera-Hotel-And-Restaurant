<?php

namespace Atiera\Hr3\Overtime;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Overtime requests: filing, cancelling and deciding a request, and the lists the page shows.
 * Employees file overtime before working it (or within HR3_REQUEST_MAX_DAYS_BACK days after, marked "filed late");
 * nobody decides their own request, and a request can no longer change once payroll for its date is approved.
 *
 * Needs app/Support/hr3/requests.php.
 */
final class OvertimeRequestService
{
    public const MAX_DAYS_BACK = HR3_REQUEST_MAX_DAYS_BACK;
    public const MAX_DAYS_AHEAD = HR3_REQUEST_MAX_DAYS_AHEAD;
    public const MAX_HOURS = 12;

    /**
     * File overtime for the signed-in person $me on $date from $from to $to ("HH:MM"; an end before the start
     * ends after midnight). Returns the success message; throws ValidationException when the request is refused.
     */
    public function file(array $me, ?string $date, string $from, string $to, string $reason): string
    {
        $start = $date && preg_match('/^\d{2}:\d{2}$/', $from) ? strtotime("$date $from") : false;
        $end = $date && preg_match('/^\d{2}:\d{2}$/', $to) ? strtotime("$date $to") : false;
        if ($start !== false && $end !== false && $end <= $start) {
            $end += 86400; // ends after midnight
        }
        $hours = $start !== false && $end !== false ? round(($end - $start) / 3600, 2) : 0;
        $today = strtotime(date('Y-m-d'));
        $error = null;
        if (empty($me['employee_id'])) {
            $error = 'Your account is not linked to an employee record. Please contact HR.';
        } elseif (!$date || $start === false || $end === false) {
            $error = 'Enter the date and the start and end time.';
        } elseif (strtotime($date) < $today - self::MAX_DAYS_BACK * 86400) {
            $error = 'Overtime older than ' . self::MAX_DAYS_BACK . ' days cannot be filed here. Please talk to your manager.';
        } elseif (strtotime($date) > $today + self::MAX_DAYS_AHEAD * 86400) {
            $error = 'You can file overtime up to ' . self::MAX_DAYS_AHEAD . ' days ahead.';
        } elseif ($hours < 0.5 || $hours > self::MAX_HOURS) {
            $error = 'Overtime must be between 30 minutes and ' . self::MAX_HOURS . ' hours.';
        } elseif ($reason === '') {
            $error = 'Tell your approver why the overtime is needed.';
        } elseif (hr3_request_locked($date)) {
            $error = 'Payroll for this date is already approved, so overtime can no longer be filed for it.';
        } elseif (hr_val(
            "SELECT 1 FROM overtime_requests WHERE employee_id = ? AND status IN ('Pending', 'Approved') AND start_at < ? AND end_at > ?",
            [$me['employee_id'], date('Y-m-d H:i:s', $end), date('Y-m-d H:i:s', $start)]
        )) {
            $error = 'You already have overtime filed for part of this time.';
        }
        if ($error) {
            throw new ValidationException($error);
        }

        $id = hr_uuid();
        $late = $start < time();
        hr_exec(
            'INSERT INTO overtime_requests (request_id, employee_id, work_date, start_at, end_at, hours, reason, filed_late, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $date, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), $hours, $reason, $late ? 1 : 0, $me['user_id']]
        );
        hr_notify_permission(
            'overtime.approve',
            $me['department_id'],
            'overtime_requests',
            $id,
            'Overtime request',
            $me['name'] . ' requests ' . hr3_hours($hours) . ' overtime on ' . hr_date($date) . ($late ? ' (filed after the overtime started).' : '.')
        );
        return 'Overtime request sent: ' . hr3_hours($hours) . ' on ' . hr_date($date) . '. It is paid only after approval.';
    }

    /** Cancel one of $employeeId's own pending requests. False when it is not theirs or no longer pending. */
    public function cancel(string $employeeId, string $requestId): bool
    {
        $request = hr_one('SELECT * FROM overtime_requests WHERE request_id = ? AND employee_id = ?', [$requestId, $employeeId]);
        if (!$request || $request['status'] !== 'Pending') {
            return false;
        }
        hr_exec("UPDATE overtime_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);
        return true;
    }

    /** A request still waiting for a decision, with the employee's department, account and name; null otherwise. */
    public function findPending(string $requestId): ?array
    {
        $request = hr_one("SELECT o.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                             FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.request_id = ?", [$requestId]);
        return $request && $request['status'] === 'Pending' ? $request : null;
    }

    /**
     * Approve or reject a pending request ($action 'approve' or 'reject'; a rejection needs a $note). The caller
     * has checked the approver's scope. Returns the success message; throws ValidationException when refused.
     */
    public function decide(array $me, array $request, string $action, string $note): string
    {
        if ($request['employee_id'] === $me['employee_id']) {
            throw new ValidationException('You cannot approve your own overtime.');
        }
        if (hr3_request_locked($request['work_date'])) {
            throw new ValidationException('Payroll for this date is already approved, so this request can no longer change.');
        }
        if ($action === 'reject' && $note === '') {
            throw new ValidationException('Add a short note so the employee knows why it was rejected.');
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        hr_exec(
            "UPDATE overtime_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ? AND status = 'Pending'",
            [$status, $me['user_id'], $note ?: null, $request['request_id']]
        );
        hr_audit('hr3.overtime.' . $action, ['request_id' => $request['request_id'], 'employee_id' => $request['employee_id'],
            'work_date' => $request['work_date'], 'hours' => (float) $request['hours']], $request['user_id']);
        if ($request['user_id']) {
            hr_notify(
                'employee',
                $request['user_id'],
                null,
                'overtime_requests',
                $request['request_id'],
                'Overtime ' . strtolower($status),
                'Your ' . hr3_hours((float) $request['hours']) . ' overtime on ' . hr_date($request['work_date']) . ' was ' . strtolower($status) . ($note ? ": $note" : '.')
            );
        }
        return $request['name'] . "'s overtime " . strtolower($status) . '.';
    }

    /** The employee's own requests, newest first. */
    public function mine(string $employeeId): array
    {
        return hr_all('SELECT * FROM overtime_requests WHERE employee_id = ? ORDER BY work_date DESC, start_at DESC', [$employeeId]);
    }

    /** Approved overtime hours of the employee this month. */
    public function approvedThisMonth(string $employeeId): float
    {
        return (float) hr_val(
            "SELECT COALESCE(SUM(hours), 0) FROM overtime_requests WHERE employee_id = ? AND status = 'Approved' AND work_date BETWEEN ? AND ?",
            [$employeeId, date('Y-m-01'), date('Y-m-t')]
        );
    }

    /**
     * Pending requests in the approver's scope (not their own), each with the day's shift and clock times
     * ('context') and the overtime actually clocked ('clocked_ot') to compare with the hours asked for.
     */
    public function queue(string $myEmployeeId): array
    {
        [$where, $params] = hr_scope_filter('overtime.approve');
        $queue = hr_all(
            "SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, d.name AS department_name
                           FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                          WHERE o.status = 'Pending' AND o.employee_id <> ? AND $where ORDER BY o.work_date, o.start_at",
            [$myEmployeeId, ...$params]
        );
        foreach ($queue as &$row) {
            $row['context'] = hr3_day_context($row['employee_id'], $row['user_id'], $row['work_date']);
            $row['clocked_ot'] = hr3_clocked_overtime($row['user_id'], $row['work_date']);
        }
        unset($row);
        return $queue;
    }

    /** Requests the approver's scope decided in the last 30 days (not their own), newest first, at most 30. */
    public function decided(string $myEmployeeId): array
    {
        [$where, $params] = hr_scope_filter('overtime.approve');
        return hr_all("SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name
                         FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id
                        WHERE o.status IN ('Approved', 'Rejected') AND o.employee_id <> ? AND o.reviewed_at >= NOW() - INTERVAL 30 DAY AND $where
                        ORDER BY o.reviewed_at DESC LIMIT 30", [$myEmployeeId, ...$params]);
    }
}
