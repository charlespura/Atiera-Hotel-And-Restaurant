<?php

namespace Atiera\Hr3\Shift;

/**
 * HR3 Shift requests: the lists and one request, with who may see it. Filing, deciding, the co-worker's answer to a
 * swap and cancelling follow the rules in app/Support/hr3/shift-requests.php (hr3sr_file(), hr3sr_decide(),
 * hr3sr_peer(), hr3sr_cancel()). Requests are cancelled while pending, never deleted.
 *
 * Needs app/Support/hr3/shift-requests.php.
 */
final class ShiftRequestService
{
    public const TYPE_LABELS = ['day_off' => 'Change of rest day', 'swap' => 'Swap with a co-worker', 'extra_shift' => 'Extra shift'];

    private const SELECT = "SELECT r.*, rt.type_name AS request_type, rt.behavior_key AS request_behavior, rs.status_name AS status, s.shift_code, s.name AS shift_name, s.start_time, s.end_time,
                  CONCAT(e.first_name, ' ', e.last_name) AS employee_name, d.name AS department, e.department_id,
                  CONCAT(w.first_name, ' ', w.last_name) AS swap_name
             FROM employee_shift_requests r
             JOIN employees e ON e.employee_id = r.employee_id
             LEFT JOIN departments d ON d.department_id = e.department_id
             LEFT JOIN employees w ON w.employee_id = r.swap_employee_id
             LEFT JOIN shifts s ON s.shift_id = r.shift_id
             LEFT JOIN request_types rt ON rt.type_id = r.request_type_id
             LEFT JOIN request_statuses rs ON rs.status_id = r.status_id";

    /**
     * Cancel the given pending requests (decided ones stay for the record). Returns ['ok' => bool, 'message' => text]
     * like the other shift request rules.
     */
    public function cancel(array $ids): array
    {
        $done = 0;
        $last = '';
        foreach ($ids as $one) {
            $r = hr3sr_cancel($one);
            $done += $r['ok'] ? 1 : 0;
            $last = $r['message'];
        }
        return ['ok' => $done > 0, 'message' => $done > 1 ? "$done requests cancelled." : ($last ?: 'Nothing was cancelled.')];
    }

    /** One request with its type, status, shift and names. */
    public function find(string $requestId): ?array
    {
        return hr_one(self::SELECT . ' WHERE r.request_id = ?', [$requestId]);
    }

    /** The employee's own requests and the swaps asked of them, newest first. */
    public function mine(string $employeeId): array
    {
        return hr_all(self::SELECT . ' WHERE r.employee_id = ? OR r.swap_employee_id = ? ORDER BY r.created_at DESC', [$employeeId, $employeeId]);
    }

    /** Every request in the approver's scope, newest first. */
    public function scoped(): array
    {
        [$scopeSql, $scopeParams] = hr_scope_filter('schedule.manage', 'e');
        return hr_all(self::SELECT . " WHERE $scopeSql ORDER BY r.created_at DESC", $scopeParams);
    }

    /** Your own request, a swap asked of you, or a request in your approval scope. */
    public static function isVisible(array $r, string $me, bool $isApprover): bool
    {
        return (string) $r['employee_id'] === $me || (string) ($r['swap_employee_id'] ?? '') === $me || ($isApprover && hr_can('schedule.manage', hr_target($r)));
    }

    /** A swap the co-worker has not accepted yet. */
    public static function waitsForPeer(array $r): bool
    {
        return hr3sr_type((string) $r['request_type'], $r['request_behavior'] ?? null) === 'swap' && $r['peer_status'] !== 'Accepted';
    }

    /** Active request types by name. */
    public function requestTypes(): array
    {
        return hr_all('SELECT type_name, behavior_key FROM request_types WHERE is_active = 1 ORDER BY type_name');
    }

    /** Active shifts, earliest first. */
    public function activeShifts(): array
    {
        return hr_all('SELECT shift_id, shift_code, name AS shift_name, start_time, end_time FROM shifts WHERE is_active = 1 ORDER BY start_time');
    }

    /** Working co-workers of the employee's department, by first name. */
    public function coworkers(string $employeeId): array
    {
        return hr_all("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees
                      WHERE status IN (1, 2) AND department_id = (SELECT department_id FROM employees WHERE employee_id = ?) AND employee_id <> ?
                      ORDER BY first_name", [$employeeId, $employeeId]);
    }
}
