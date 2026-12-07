<?php

namespace Atiera\Hr3\Shift;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Shift request statuses. The shift request rules (app/Support/hr3/shift-requests.php) look up pending,
 * approved, rejected and cancelled by name, so those four are built in: their description and active flag can
 * change, never their name, and they are never deleted. A status used by a shift request is kept for the record.
 */
final class RequestStatusService
{
    public const SYSTEM = ['pending', 'approved', 'rejected', 'cancelled'];

    public function find(string $statusId): ?array
    {
        return hr_one('SELECT * FROM request_statuses WHERE status_id = ?', [$statusId]);
    }

    /** Every status, newest first, with how many shift requests use it ('used'). */
    public function all(): array
    {
        return hr_all('SELECT s.*, (SELECT COUNT(*) FROM employee_shift_requests r WHERE r.status_id = s.status_id) AS used FROM request_statuses s ORDER BY s.created_at DESC');
    }

    /** One of the four statuses the shift request rules use. */
    public static function isSystem(array $status): bool
    {
        return in_array(strtolower($status['status_name']), self::SYSTEM, true);
    }

    /**
     * Add a status ($before null) or change $before ($id is the posted status_id). A built-in status keeps its name.
     * Returns the success message; throws ValidationException when refused.
     */
    public function save(?array $before, string $id, string $name, string $description, bool $active): string
    {
        $row = [
            'status_name' => $before && self::isSystem($before) ? $before['status_name'] : $name,
            'description' => $description,
            'is_active' => $active ? 1 : 0,
        ];
        if ($row['status_name'] === '') {
            throw new ValidationException('Status name is required.');
        }
        if (hr_val('SELECT 1 FROM request_statuses WHERE status_name = ? AND status_id <> ?', [$row['status_name'], $id])) {
            throw new ValidationException('A status with the same name already exists.');
        }
        if ($before) {
            hr_exec('UPDATE request_statuses SET status_name = ?, description = ?, is_active = ?, updated_at = NOW() WHERE status_id = ?', [...array_values($row), $id]);
            app_audit('schedule.request_status.update', ['description' => 'Changed the shift request status ' . $row['status_name'], 'details' => ['status_id' => $id],
                'before' => array_intersect_key($before, $row), 'after' => $row]);
            return 'Status updated.';
        }
        hr_exec('INSERT INTO request_statuses (status_id, status_name, description, is_active, created_at, updated_at) VALUES (UUID(), ?, ?, ?, NOW(), NOW())', array_values($row));
        app_audit('schedule.request_status.create', ['description' => 'Added the shift request status ' . $row['status_name']]);
        return 'Status ' . $row['status_name'] . ' added.';
    }

    /** Delete a status that is neither built in nor used. Throws ValidationException when refused. */
    public function delete(?array $before, string $id): void
    {
        if (!$before) {
            throw new ValidationException('Status not found.');
        }
        if (self::isSystem($before)) {
            throw new ValidationException('Pending, approved, rejected and cancelled are used by the shift request process and can\'t be deleted.');
        }
        if (hr_val('SELECT 1 FROM employee_shift_requests WHERE status_id = ? LIMIT 1', [$id])) {
            throw new ValidationException('This status is used by shift requests, so it is kept for the record. Make it inactive instead.');
        }
        hr_exec('DELETE FROM request_statuses WHERE status_id = ?', [$id]);
        app_audit('schedule.request_status.delete', ['description' => 'Deleted the shift request status ' . $before['status_name'], 'details' => ['status_id' => $id]]);
    }
}
