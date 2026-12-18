<?php

namespace App\Hr3\Shift;

use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Facades\DB as LaravelDB;
use Illuminate\Support\Str;

final class RequestStatusService
{
    private const SYSTEM = ['pending', 'approved', 'rejected', 'cancelled'];

    public function __construct(private AuditTrail $audit) {}

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return Db::all(
            'SELECT s.*, (SELECT COUNT(*) FROM employee_shift_requests r WHERE r.status_id = s.status_id) AS used
               FROM request_statuses s ORDER BY s.created_at DESC',
        );
    }

    /** @return array<string, mixed>|null */
    public function find(string $statusId): ?array
    {
        return Db::one('SELECT * FROM request_statuses WHERE status_id = ?', [$statusId]);
    }

    /** @param array<string, mixed> $status */
    public static function isSystem(array $status): bool
    {
        return in_array(strtolower((string) ($status['status_name'] ?? '')), self::SYSTEM, true);
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function save(string $statusId, string $name, string $description, bool $active): array
    {
        return LaravelDB::transaction(function () use ($statusId, $name, $description, $active): array {
            $beforeRow = $statusId !== ''
                ? LaravelDB::table('request_statuses')->where('status_id', $statusId)->lockForUpdate()->first()
                : null;
            if ($statusId !== '' && ! $beforeRow) {
                return ['ok' => false, 'message' => __('Status not found.')];
            }

            $before = $beforeRow ? (array) $beforeRow : null;
            $statusName = $before && self::isSystem($before)
                ? (string) $before['status_name']
                : trim($name);
            if ($statusName === '') {
                return ['ok' => false, 'message' => __('Status name is required.')];
            }
            if (mb_strlen($statusName) > 32) {
                return ['ok' => false, 'message' => __('Status name must be 32 characters or fewer.')];
            }
            if (LaravelDB::table('request_statuses')
                ->whereRaw('LOWER(status_name) = LOWER(?)', [$statusName])
                ->where('status_id', '<>', $statusId)
                ->exists()) {
                return ['ok' => false, 'message' => __('A status with the same name already exists.')];
            }

            $row = [
                'status_name' => $statusName,
                'description' => mb_substr(trim($description), 0, 255),
                'is_active' => $active ? 1 : 0,
            ];
            if ($before) {
                LaravelDB::table('request_statuses')->where('status_id', $statusId)->update($row + ['updated_at' => now()]);
                $this->audit->log('schedule.request_status.update', [
                    'status_id' => $statusId,
                    'before' => array_intersect_key($before, $row),
                    'after' => $row,
                ], ['description' => 'Changed the shift request status '.$statusName]);

                return ['ok' => true, 'message' => __('Status updated.')];
            }

            LaravelDB::table('request_statuses')->insert($row + [
                'status_id' => (string) Str::uuid(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->audit->log('schedule.request_status.create', [
                'status_name' => $statusName,
            ], ['description' => 'Added the shift request status '.$statusName]);

            return ['ok' => true, 'message' => 'Status '.$statusName.' added.'];
        });
    }

    /** @return array{ok: bool, message: string} */
    public function delete(string $statusId): array
    {
        return LaravelDB::transaction(function () use ($statusId): array {
            $statusRow = LaravelDB::table('request_statuses')->where('status_id', $statusId)->lockForUpdate()->first();
            if (! $statusRow) {
                return ['ok' => false, 'message' => __('Status not found.')];
            }
            $status = (array) $statusRow;
            if (self::isSystem($status)) {
                return ['ok' => false, 'message' => __('Pending, approved, rejected and cancelled are used by the shift request process and can\'t be deleted.')];
            }
            if (LaravelDB::table('employee_shift_requests')->where('status_id', $statusId)->exists()) {
                return ['ok' => false, 'message' => __('This status is used by shift requests, so it is kept for the record. Make it inactive instead.')];
            }

            LaravelDB::table('request_statuses')->where('status_id', $statusId)->delete();
            $this->audit->log('schedule.request_status.delete', [
                'status_id' => $statusId,
            ], ['description' => 'Deleted the shift request status '.$status['status_name']]);

            return ['ok' => true, 'message' => __('Status deleted.')];
        });
    }
}
