<?php

namespace Atiera\Hr3\Leave;

/**
 * HR3 Leave requests: the lists, one request, and who may see or cancel it. Filing, deciding and cancelling
 * follow the leave rules in app/Support/hr3/leave.php (docs/hr3-processes.md): hr3_leave_file(),
 * hr3_leave_decide() and hr3_leave_cancel() check the balance, the approver's scope and the status in one
 * transaction. Requests are never deleted.
 *
 * Needs app/Support/hr3/leave.php.
 */
final class LeaveRequestService
{
    private const SELECT = "SELECT lr.*, lt.leave_name, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department_name,
                                   CONCAT(a.first_name, ' ', a.last_name) AS approver_name
                              FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id JOIN employees e ON e.employee_id = lr.employee_id
                              LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN employees a ON a.employee_id = lr.approved_by";

    /** One request with the names the page shows. */
    public function find(int $id): ?array
    {
        return hr_one("SELECT lr.*, lt.leave_name, lt.balance_rule, e.department_id, e.user_id, CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
                              d.name AS department_name, CONCAT(a.first_name, ' ', a.last_name) AS approver_name, CONCAT(c.first_name, ' ', c.last_name) AS canceller_name
                         FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id JOIN employees e ON e.employee_id = lr.employee_id
                         LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN employees a ON a.employee_id = lr.approved_by
                         LEFT JOIN employees c ON c.employee_id = lr.cancelled_by
                        WHERE lr.leave_request_id = ?", [$id]);
    }

    /** The signed-in person's own leave. */
    public function isMine(array $leave): bool
    {
        return (string) ($_SESSION['employee_id'] ?? '') !== '' && (string) $leave['employee_id'] === (string) $_SESSION['employee_id'];
    }

    /** Your own leave, or leave in your approval or view scope. */
    public function isVisible(array $leave): bool
    {
        return $this->isMine($leave) || hr_can('leave.approve', hr_target($leave)) || hr_can('leave.view', hr_target($leave));
    }

    /** The same rule as hr3_leave_cancel(): pending, or approved before it starts, for the employee; any time for the approver. */
    public function canCancel(array $leave): bool
    {
        if (!in_array($leave['status'], ['Pending', 'Approved'], true)) {
            return false;
        }
        return hr3_can_decide('leave.approve', $leave)
            || ($this->isMine($leave) && ($leave['status'] === 'Pending' || $leave['start_date'] > date('Y-m-d')));
    }

    /** "2", "0.5 (AM)": the days a request counts. */
    public static function daysText(array $leave): string
    {
        return hr3_num((float) $leave['total_days']) . ($leave['half_day'] ? ' (' . $leave['half_day'] . ')' : '');
    }

    /**
     * File leave for $employeeId. $attachment is a stored upload (hr3_store_upload()) or null; it is removed again
     * when the request is refused. Returns hr3_leave_file()'s result: ok, errors, warnings, id, days, status.
     */
    public function file(string $employeeId, int $leaveTypeId, string $start, string $end, ?string $halfDay, string $reason, ?string $attachment): array
    {
        // Filed for someone else by their approver: approved at once. Your own leave goes to your approver.
        $result = hr3_leave_file([
            'employee_id' => $employeeId, 'leave_type_id' => $leaveTypeId,
            'start_date' => $start, 'end_date' => $end,
            'half_day' => $halfDay, 'reason' => mb_substr($reason, 0, 1000),
        ], $attachment, true);
        if (!$result['ok'] && $attachment) {
            hr3_delete_stored($attachment, 'leave');
        }
        return $result;
    }

    /** Approve or reject a pending request. Returns ['ok', 'message']. */
    public function decide(int $id, bool $approve, string $note): array
    {
        // hr3_leave_decide() checks the approver's scope, never your own leave, the status and the balance (one transaction).
        return hr3_leave_decide($id, $approve ? 'Approved' : 'Rejected', mb_substr($note, 0, 500));
    }

    /** Cancel a request the signed-in person can see. Returns ['ok', 'message']. */
    public function cancel(int $id, string $reason): array
    {
        $leave = $this->find($id);
        if (!$leave || !$this->isVisible($leave)) {
            return ['ok' => false, 'message' => 'Leave request not found.'];
        }
        $reason = mb_substr($reason, 0, 500);
        return hr3_leave_cancel($id, $reason !== '' ? $reason : ($this->isMine($leave) ? 'Cancelled by the employee' : 'Cancelled by the approver'));
    }

    /**
     * For an approver: the number waiting for them ('to_approve') and the page's figures (employees, pending,
     * upcoming, approved, rejected, total) within their leave.approve scope.
     */
    public function approverSummary(string $myEmployeeId): array
    {
        [$scopeWhere, $scopeParams] = hr_scope_filter('leave.approve', 'e');
        $count = static fn (string $where, array $params = []): int => (int) hr_val(
            "SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id WHERE $where AND $scopeWhere",
            [...$params, ...$scopeParams]
        );
        $toApprove = $count("lr.status = 'Pending' AND lr.employee_id <> ?", [$myEmployeeId]);
        return [
            'to_approve' => $toApprove,
            'stats' => [
                'employees' => (int) hr_val("SELECT COUNT(*) FROM employees e WHERE e.status IN (1, 2) AND $scopeWhere", $scopeParams),
                'pending' => $count("lr.status = 'Pending'"),
                'upcoming' => $count("lr.status = 'Approved' AND lr.start_date >= ?", [date('Y-m-d')]),
                'approved' => $count("lr.status = 'Approved'"),
                'rejected' => $count("lr.status = 'Rejected'"),
                'total' => $count('1 = 1'),
            ],
        ];
    }

    /** The requests of a tab: 'approve' (pending, not your own), 'all' (your scope) or 'mine'. */
    public function requests(string $tab, string $myEmployeeId): array
    {
        if ($tab === 'approve' || $tab === 'all') {
            [$scopeWhere, $scopeParams] = hr_scope_filter('leave.approve', 'e');
        }
        return match ($tab) {
            'approve' => hr_all(
                self::SELECT . " WHERE lr.status = 'Pending' AND lr.employee_id <> ? AND $scopeWhere ORDER BY lr.start_date, lr.created_at",
                [$myEmployeeId, ...$scopeParams]
            ),
            'all' => hr_all(self::SELECT . " WHERE $scopeWhere ORDER BY lr.created_at DESC", $scopeParams),
            default => hr_all(self::SELECT . ' WHERE lr.employee_id = ? ORDER BY lr.created_at DESC', [$myEmployeeId]),
        };
    }

    /** Blackout dates and short staffing on a pending request's days, for its approver (hr3_leave_coverage()). */
    public function coverageWarnings(array $leave): array
    {
        return hr3_leave_coverage($leave);
    }

    /** An employee's balances of a year, by leave type. */
    public function balances(string $employeeId, int $year): array
    {
        return hr_all('SELECT b.*, lt.leave_name FROM employee_leave_balance b JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                        WHERE b.employee_id = ? AND b.year = ? ORDER BY lt.leave_name', [$employeeId, $year]);
    }

    /**
     * Leave types for the file form, id => label. Your own leave: only the types you can file now (gender, days
     * left; pending requests reserve days). An approver filing for someone in their department: every type;
     * hr3_leave_validate() checks that person's gender, service and balance when it is filed.
     */
    public function typeOptions(?string $myEmployeeId, bool $canRequest, bool $isApprover): array
    {
        $options = [];
        if ($myEmployeeId && $canRequest) {
            foreach (hr3_leave_types_for($myEmployeeId) as $type) {
                $options[$type['leave_type_id']] = $type['leave_name'] . (isset($type['available']) ? ' · ' . hr3_num((float) $type['available']) . ' day(s) available' : '');
            }
        }
        if ($isApprover) {
            foreach (hr_all('SELECT leave_type_id, leave_name, gender FROM leave_types ORDER BY leave_name') as $type) {
                $options[$type['leave_type_id']] ??= $type['leave_name'] . ($type['gender'] !== 'Both' ? ' (' . strtolower($type['gender']) . ' employees)' : '');
            }
            asort($options);
        }
        return $options;
    }
}
