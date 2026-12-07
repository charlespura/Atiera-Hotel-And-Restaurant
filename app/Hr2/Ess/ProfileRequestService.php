<?php

namespace Atiera\Hr2\Ess;

use RuntimeException;

/**
 * Self-Service profile change requests (phone, personal email, emergency contact…). The employee asks
 * (app/Support/shared/profile.php checks and files it); a manager or HR approves (the change is applied) or rejects.
 */
final class ProfileRequestService
{
    /** A pending request, with the employee's department and user. */
    public function pending(string $id): ?array
    {
        $request = hr_one('SELECT r.*, e.department_id, e.user_id FROM ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.request_id = ?', [$id]);
        return $request && $request['status'] === 'Pending' ? $request : null;
    }

    /** Approves (and applies) or rejects someone else's request and tells them. */
    public function decide(array $request, bool $approve, array $me): void
    {
        if ($request['employee_id'] === $me['employee_id']) {
            throw new RuntimeException('You cannot approve your own request.');
        }
        hr_tx(function () use ($request, $approve, $me) {
            if ($approve) {
                profile_request_apply($request);
            }
            hr_exec(
                'UPDATE ess_change_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE request_id = ?',
                [$approve ? 'Approved' : 'Rejected', $me['user_id'], $request['request_id']]
            );
        });
        if ($request['user_id']) {
            hr_notify(
                'employee',
                $request['user_id'],
                null,
                'ess_change_requests',
                $request['request_id'],
                'Profile change ' . ($approve ? 'approved' : 'rejected'),
                profile_request_label($request['field_name']) . ' change was ' . ($approve ? 'approved' : 'rejected') . '.'
            );
        }
    }

    public function mine(string $employeeId): array
    {
        return hr_all('SELECT * FROM ess_change_requests WHERE employee_id = ? ORDER BY created_at DESC', [$employeeId]);
    }

    /** Pending requests of others within the approver's scope (a condition on e), oldest first. */
    public function queue(string $employeeId, string $where, array $params): array
    {
        return hr_all("SELECT r.*, CONCAT(e.first_name, ' ', e.last_name) AS name FROM ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id
                          WHERE r.status = 'Pending' AND r.employee_id <> ? AND $where ORDER BY r.created_at", [$employeeId, ...$params]);
    }
}
