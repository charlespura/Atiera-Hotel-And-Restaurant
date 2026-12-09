<?php

namespace Atiera\Hr3\TimeCheck;

use Atiera\Exceptions\ValidationException;

/**
 * HR3 Office locations and the clock-in network: where clock-in may happen. An office location is a point and an
 * allowed radius in meters (clock-in checked by location, geo-location.php, is accepted inside one of them); the
 * office network is a list of IP addresses or CIDR ranges (empty = any network). Kiosk devices are in
 * app/Hr3/TimeCheck/kiosk.php.
 */
final class OfficeLocationService
{
    /** Where the map starts when there is no office location yet (Manila). */
    public const DEFAULT_POINT = ['latitude' => 14.5995, 'longitude' => 120.9842, 'allowed_radius' => 100];

    /**
     * Add an office location ($id 0) or change one. $input holds the form values office_name, latitude, longitude
     * and allowed_radius. Returns the success message; throws ValidationException when the values are wrong.
     */
    public function save(int $id, array $input): string
    {
        $row = [
            'office_name' => mb_substr($input['office_name'], 0, 100),
            'latitude' => (float) $input['latitude'],
            'longitude' => (float) $input['longitude'],
            'allowed_radius' => (int) $input['allowed_radius'],
        ];
        $error = match (true) {
            $row['office_name'] === '' || $input['latitude'] === '' || $input['longitude'] === '' || $input['allowed_radius'] === '' => 'Office name, latitude, longitude and radius are required.',
            $row['latitude'] == 0 || $row['longitude'] == 0 || abs($row['latitude']) > 90 || abs($row['longitude']) > 180 => 'Invalid GPS coordinates.',
            $row['allowed_radius'] < 1 => 'The radius must be at least 1 meter.',
            default => null,
        };
        if ($error) {
            throw new ValidationException($error);
        }
        if ($id) {
            $before = hr_one('SELECT office_name, latitude, longitude, allowed_radius FROM office_locations WHERE id = ?', [$id]);
            hr_exec('UPDATE office_locations SET office_name = ?, latitude = ?, longitude = ?, allowed_radius = ? WHERE id = ?', [...array_values($row), $id]);
            app_audit('attendance.office_location.update', ['description' => 'Changed the office location ' . $row['office_name'], 'details' => ['id' => $id],
                'before' => $before ?: [], 'after' => $row]);
            return 'Office location updated.';
        }
        hr_exec('INSERT INTO office_locations (office_name, latitude, longitude, allowed_radius) VALUES (?, ?, ?, ?)', array_values($row));
        app_audit('attendance.office_location.create', ['description' => 'Added the office location ' . $row['office_name'], 'after' => $row]);
        return 'Office location ' . $row['office_name'] . ' added.';
    }

    /** Delete office location $id. False when there is no such location. */
    public function delete(int $id): bool
    {
        $location = $this->find($id);
        if (!$location) {
            return false;
        }
        hr_exec('DELETE FROM office_locations WHERE id = ?', [$id]);
        app_audit('attendance.office_location.delete', ['description' => 'Deleted the office location ' . $location['office_name'], 'details' => ['id' => $id]]);
        return true;
    }

    /** Save the office network for clock-in ($raw: IP addresses or CIDR ranges; anything else is dropped). */
    public function saveNetwork(string $raw): void
    {
        $ips = trim(preg_replace('/[^0-9a-fA-F:.\/,\s]/', '', $raw));
        hr_exec("INSERT INTO erp_settings (setting_key, value, description) VALUES ('attendance_office_ips', ?, 'Clock-in only from these IP addresses or CIDR ranges (empty = any network)')
                 ON DUPLICATE KEY UPDATE value = VALUES(value)", [$ips]);
        app_audit('attendance.kiosk.network', ['description' => 'Office network for clock-in: ' . ($ips !== '' ? $ips : 'any'), 'details' => ['ips' => $ips]]);
    }

    public function find(int $id): ?array
    {
        return hr_one('SELECT * FROM office_locations WHERE id = ?', [$id]);
    }

    /** Every office location, newest first. */
    public function all(): array
    {
        return hr_all('SELECT * FROM office_locations ORDER BY created_at DESC');
    }

    /** Every kiosk device with its office, active ones first. */
    public function kiosks(): array
    {
        return hr_all('SELECT k.*, o.office_name FROM kiosk_devices k LEFT JOIN office_locations o ON o.id = k.office_location_id ORDER BY k.revoked_at IS NOT NULL, k.created_at DESC');
    }
}
