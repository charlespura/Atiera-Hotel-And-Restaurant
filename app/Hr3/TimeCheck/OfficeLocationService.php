<?php

namespace App\Hr3\TimeCheck;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OfficeLocationService
{
    public const DEFAULT_POINT = ['latitude' => 14.5995, 'longitude' => 120.9842, 'allowed_radius' => 100];

    public function __construct(private AuditTrail $audit) {}

    /** @param array{office_name: string, latitude: string, longitude: string, allowed_radius: string} $input */
    public function save(int $id, array $input): string
    {
        $row = [
            'office_name' => mb_substr($input['office_name'], 0, 100),
            'latitude' => (float) $input['latitude'],
            'longitude' => (float) $input['longitude'],
            'allowed_radius' => (int) $input['allowed_radius'],
        ];
        if ($row['office_name'] === '' || $row['latitude'] == 0 || $row['longitude'] == 0
            || abs($row['latitude']) > 90 || abs($row['longitude']) > 180) {
            throw new RuleViolation(__('Enter an office name and valid GPS coordinates.'));
        }
        if ($row['allowed_radius'] < 1) {
            throw new RuleViolation(__('The radius must be at least 1 meter.'));
        }

        if ($id > 0) {
            $before = DB::table('office_locations')->where('id', $id)->first(['office_name', 'latitude', 'longitude', 'allowed_radius']);
            DB::table('office_locations')->where('id', $id)->update($row);
            $this->audit->log('attendance.office_location.update', ['id' => $id], [
                'description' => 'Changed the office location '.$row['office_name'],
                'before' => (array) $before,
                'after' => $row,
            ]);

            return 'Office location updated.';
        }

        DB::table('office_locations')->insert($row);
        $this->audit->log('attendance.office_location.create', ['name' => $row['office_name']], [
            'description' => 'Added the office location '.$row['office_name'],
            'after' => $row,
        ]);

        return 'Office location '.$row['office_name'].' added.';
    }

    public function delete(int $id): bool
    {
        $location = $this->find($id);
        if (! $location) {
            return false;
        }
        DB::table('office_locations')->where('id', $id)->delete();
        $this->audit->log('attendance.office_location.delete', ['id' => $id], [
            'description' => 'Deleted the office location '.$location['office_name'],
        ]);

        return true;
    }

    /** @return array{device_id: string, token: string} */
    public function registerKiosk(string $name, ?int $officeId, string $userId): array
    {
        $token = bin2hex(random_bytes(32));
        $id = (string) Str::uuid();
        DB::table('kiosk_devices')->insert([
            'device_id' => $id,
            'name' => mb_substr(trim($name) ?: 'Kiosk', 0, 100),
            'token_hash' => hash('sha256', $token),
            'office_location_id' => $officeId,
            'created_by' => $userId,
        ]);
        $this->audit->log('attendance.kiosk.register', ['device_id' => $id], [
            'description' => 'Registered kiosk device '.(mb_substr(trim($name) ?: 'Kiosk', 0, 100)),
        ]);

        return ['device_id' => $id, 'token' => $token];
    }

    public function revokeKiosk(string $deviceId): bool
    {
        $updated = DB::table('kiosk_devices')->where('device_id', $deviceId)->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
        if ($updated > 0) {
            $this->audit->log('attendance.kiosk.revoke', ['device_id' => $deviceId], [
                'description' => 'Revoked kiosk device',
            ]);
        }

        return $updated > 0;
    }

    public function saveNetwork(string $raw): void
    {
        $ips = trim(preg_replace('/[^0-9a-fA-F:.\/,\s]/', '', $raw) ?? '');
        DB::table('erp_settings')->updateOrInsert(
            ['setting_key' => 'attendance_office_ips'],
            [
                'value' => $ips,
                'description' => 'Clock-in only from these IP addresses or CIDR ranges (empty = any network)',
            ],
        );
        $this->audit->log('attendance.kiosk.network', ['ips' => $ips], [
            'description' => 'Office network for clock-in: '.($ips !== '' ? $ips : 'any'),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        return DB::table('office_locations')->orderByDesc('created_at')->get()->map(static fn ($row): array => (array) $row)->all();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = DB::table('office_locations')->where('id', $id)->first();

        return $row ? (array) $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function kiosks(): array
    {
        return DB::table('kiosk_devices as k')->leftJoin('office_locations as o', 'o.id', '=', 'k.office_location_id')
            ->orderByRaw('k.revoked_at IS NOT NULL')->orderByDesc('k.created_at')
            ->get([
                'k.device_id', 'k.name', 'k.office_location_id', 'k.created_at', 'k.last_used_at', 'k.revoked_at',
                'o.office_name',
            ])->map(static fn ($row): array => (array) $row)->all();
    }

    /** @return array<string, mixed>|null */
    public function currentKiosk(string $token, string $clientIp): ?array
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $device = DB::table('kiosk_devices')->where('token_hash', hash('sha256', $token))
            ->whereNull('revoked_at')->first();
        if (! $device) {
            return null;
        }
        if (! $device->last_used_at || strtotime((string) $device->last_used_at) < time() - 300) {
            DB::table('kiosk_devices')->where('device_id', $device->device_id)->update([
                'last_used_at' => now(),
                'last_ip' => $clientIp,
            ]);
        }

        return (array) $device;
    }

    public function officeIps(): string
    {
        return (string) (DB::table('erp_settings')->where('setting_key', 'attendance_office_ips')->value('value') ?? '');
    }
}
