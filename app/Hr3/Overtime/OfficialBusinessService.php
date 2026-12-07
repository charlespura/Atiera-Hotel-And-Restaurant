<?php

namespace Atiera\Hr3\Overtime;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Official business (OB): filing, cancelling and deciding a request, and the lists the page shows.
 * Approved OB excuses the time: an absence already recorded that day is excused or made smaller
 * (hr3_absences_cover_ob()), and payroll does not deduct late or undertime covered by OB. Attendance records
 * stay exactly as clocked.
 *
 * Needs app/Support/hr3/requests.php.
 */
final class OfficialBusinessService
{
    public const MAX_HOURS = 16;

    /**
     * File official business for the signed-in person $me on $date: the whole scheduled shift (a standard
     * 08:00-17:00 day when none is scheduled) or $from to $to ("HH:MM"). Returns the success message; throws
     * ValidationException when the request is refused.
     */
    public function file(array $me, ?string $date, bool $wholeDay, string $from, string $to, string $destination, string $purpose): string
    {
        $start = $end = false;
        if ($date && $wholeDay) {
            // Whole day = the scheduled shift, or a standard day when no shift is scheduled.
            $shift = !empty($me['employee_id']) ? hr3_shift_on($me['employee_id'], $date) : null;
            $start = strtotime($date . ' ' . ($shift['start_time'] ?? '08:00:00'));
            $end = strtotime($date . ' ' . ($shift['end_time'] ?? '17:00:00'));
        } elseif ($date && preg_match('/^\d{2}:\d{2}$/', $from) && preg_match('/^\d{2}:\d{2}$/', $to)) {
            $start = strtotime($date . ' ' . $from);
            $end = strtotime($date . ' ' . $to);
        }
        if ($start !== false && $end !== false && $end <= $start) {
            $end += 86400;
        }
        $breakHours = $wholeDay ? (($shift['break_minutes'] ?? 60) / 60) : 0;
        $hours = $start !== false && $end !== false ? round(max(0, ($end - $start) / 3600 - $breakHours), 2) : 0;
        $today = strtotime(date('Y-m-d'));
        $error = null;
        if (empty($me['employee_id'])) {
            $error = 'Your account is not linked to an employee record. Please contact HR.';
        } elseif (!$date || $start === false || $end === false) {
            $error = 'Enter the date, and either tick "Whole day" or enter the start and end time.';
        } elseif (strtotime($date) < $today - HR3_REQUEST_MAX_DAYS_BACK * 86400) {
            $error = 'Official business older than ' . HR3_REQUEST_MAX_DAYS_BACK . ' days cannot be filed here. Please talk to your manager.';
        } elseif (strtotime($date) > $today + HR3_REQUEST_MAX_DAYS_AHEAD * 86400) {
            $error = 'You can file official business up to ' . HR3_REQUEST_MAX_DAYS_AHEAD . ' days ahead.';
        } elseif ($hours < 0.5 || $hours > self::MAX_HOURS) {
            $error = 'Official business must be between 30 minutes and ' . self::MAX_HOURS . ' hours.';
        } elseif ($destination === '' || $purpose === '') {
            $error = 'Enter where you are going and why.';
        } elseif (hr3_request_locked($date)) {
            $error = 'Payroll for this date is already approved, so official business can no longer be filed for it.';
        } elseif (hr_val(
            "SELECT 1 FROM ob_requests WHERE employee_id = ? AND status IN ('Pending', 'Approved') AND start_at < ? AND end_at > ?",
            [$me['employee_id'], date('Y-m-d H:i:s', $end), date('Y-m-d H:i:s', $start)]
        )) {
            $error = 'You already have official business filed for part of this time.';
        }
        if ($error) {
            throw new ValidationException($error);
        }

        $id = hr_uuid();
        $late = $start < time();
        hr_exec(
            'INSERT INTO ob_requests (request_id, employee_id, work_date, whole_day, start_at, end_at, hours, destination, purpose, filed_late, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $me['employee_id'], $date, $wholeDay ? 1 : 0, date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), $hours, $destination, $purpose, $late ? 1 : 0, $me['user_id']]
        );
        hr_notify_permission(
            'ob.approve',
            $me['department_id'],
            'ob_requests',
            $id,
            'Official business request',
            $me['name'] . ' filed official business on ' . hr_date($date) . ' (' . ($wholeDay ? 'whole day' : hr3_hours($hours)) . ') at ' . $destination . '.'
        );
        return 'Official business sent for approval: ' . hr_date($date) . ', ' . ($wholeDay ? 'whole day' : hr3_hours($hours)) . '.';
    }

    /** Cancel one of $employeeId's own pending requests. False when it is not theirs or no longer pending. */
    public function cancel(string $employeeId, string $requestId): bool
    {
        $request = hr_one('SELECT * FROM ob_requests WHERE request_id = ? AND employee_id = ?', [$requestId, $employeeId]);
        if (!$request || $request['status'] !== 'Pending') {
            return false;
        }
        hr_exec("UPDATE ob_requests SET status = 'Cancelled' WHERE request_id = ? AND status = 'Pending'", [$request['request_id']]);
        return true;
    }

    /** A request still waiting for a decision, with the employee's department, account and name; null otherwise. */
    public function findPending(string $requestId): ?array
    {
        $request = hr_one("SELECT o.*, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name
                             FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.request_id = ?", [$requestId]);
        return $request && $request['status'] === 'Pending' ? $request : null;
    }

    /**
     * Approve or reject a pending request ($action 'approve' or 'reject'; a rejection needs a $note). The caller
     * has checked the approver's scope. Approving excuses an absence already recorded that day. Returns the
     * success message; throws ValidationException when refused.
     */
    public function decide(array $me, array $request, string $action, string $note): string
    {
        if ($request['employee_id'] === $me['employee_id']) {
            throw new ValidationException('You cannot approve your own official business.');
        }
        if (hr3_request_locked($request['work_date'])) {
            throw new ValidationException('Payroll for this date is already approved, so this request can no longer change.');
        }
        if ($action === 'reject' && $note === '') {
            throw new ValidationException('Add a short note so the employee knows why it was rejected.');
        }
        $status = $action === 'approve' ? 'Approved' : 'Rejected';
        hr_exec(
            "UPDATE ob_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE request_id = ? AND status = 'Pending'",
            [$status, $me['user_id'], $note ?: null, $request['request_id']]
        );
        if ($action === 'approve') {
            require_once APP_ROOT . '/app/Support/hr3/time.php';
            hr3_absences_cover_ob($request['request_id']); // an absence already recorded that day is excused
        }
        hr_audit('hr3.ob.' . $action, ['request_id' => $request['request_id'], 'employee_id' => $request['employee_id'],
            'work_date' => $request['work_date'], 'hours' => (float) $request['hours']], $request['user_id']);
        if ($request['user_id']) {
            hr_notify(
                'employee',
                $request['user_id'],
                null,
                'ob_requests',
                $request['request_id'],
                'Official business ' . strtolower($status),
                'Your official business on ' . hr_date($request['work_date']) . ' was ' . strtolower($status) . ($note ? ": $note" : '.')
            );
        }
        return $request['name'] . "'s official business " . strtolower($status) . '.';
    }

    /** The employee's own requests, newest first. */
    public function mine(string $employeeId): array
    {
        return hr_all('SELECT * FROM ob_requests WHERE employee_id = ? ORDER BY work_date DESC, start_at DESC', [$employeeId]);
    }

    /** Pending requests in the approver's scope (not their own), each with the day's shift and clock times ('context'). */
    public function queue(string $myEmployeeId): array
    {
        [$where, $params] = hr_scope_filter('ob.approve');
        $queue = hr_all(
            "SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.user_id, d.name AS department_name
                           FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id LEFT JOIN departments d ON d.department_id = e.department_id
                          WHERE o.status = 'Pending' AND o.employee_id <> ? AND $where ORDER BY o.work_date, o.start_at",
            [$myEmployeeId, ...$params]
        );
        foreach ($queue as &$row) {
            $row['context'] = hr3_day_context($row['employee_id'], $row['user_id'], $row['work_date']);
        }
        unset($row);
        return $queue;
    }

    /** Requests the approver's scope decided in the last 30 days (not their own), newest first, at most 30. */
    public function decided(string $myEmployeeId): array
    {
        [$where, $params] = hr_scope_filter('ob.approve');
        return hr_all("SELECT o.*, CONCAT(e.first_name, ' ', e.last_name) AS name
                         FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id
                        WHERE o.status IN ('Approved', 'Rejected') AND o.employee_id <> ? AND o.reviewed_at >= NOW() - INTERVAL 30 DAY AND $where
                        ORDER BY o.reviewed_at DESC LIMIT 30", [$myEmployeeId, ...$params]);
    }
}
