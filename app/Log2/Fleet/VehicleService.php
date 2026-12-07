<?php

namespace Atiera\Log2\Fleet;

use Atiera\Exceptions\ValidationException;

/**
 * LOG2 Vehicles and drivers: the fleet register, sending a vehicle to LOG1 maintenance, drivers' licenses, and
 * fuel purchases (posted to FIN). Needs app/Support/log2/log2.php, which the controllers load.
 */
final class VehicleService
{
    public const STATUSES = ['Available', 'On trip', 'Under maintenance', 'Out of service'];

    /**
     * Saves a vehicle ($in: plate_no, name, type, seats, fuel_type, odometer, or_cr_expiry, insurance_expiry,
     * department_id, asset_id, notes, status): updates $id, or adds one when it is empty. A vehicle on a trip
     * stays on it, and the odometer never goes down. Returns [vehicle id, plate].
     */
    public function save(string $id, array $in): array
    {
        $plate = strtoupper(preg_replace('/[^A-Za-z0-9 -]/', '', $in['plate_no']));
        $name = mb_substr($in['name'], 0, 120);
        if ($plate === '' || $name === '') {
            throw new ValidationException('Enter the plate number and a name (for example: Toyota Hiace).');
        }
        if (hr_val('SELECT 1 FROM fleet_vehicles WHERE plate_no = ? AND vehicle_id <> ?', [$plate, $id])) {
            throw new ValidationException("$plate is already registered.");
        }
        $old = $id !== '' ? hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$id]) : null;
        $vehicleType = $in['type'];
        $fuelType = $in['fuel_type'];
        if ((!hr_configurable_type_is_active('vehicle_type', $vehicleType) && (!$old || $old['type'] !== $vehicleType))
            || (!hr_configurable_type_is_active('vehicle_fuel', $fuelType) && (!$old || $old['fuel_type'] !== $fuelType))) {
            throw new ValidationException('Choose an active vehicle type and fuel type.');
        }
        $values = [$plate, $name, $vehicleType, max(1, min(60, (int) $in['seats'])),
            $fuelType, max(0, (int) $in['odometer']),
            $in['or_cr_expiry'], $in['insurance_expiry'], $in['department_id'] ?: null, $in['asset_id'] ?: null, mb_substr($in['notes'], 0, 500) ?: null];
        if ($old) {
            $status = in_array($in['status'], self::STATUSES, true) && $in['status'] !== 'On trip' ? $in['status'] : $old['status'];
            if ($values[5] < (int) $old['odometer']) {
                throw new ValidationException('The odometer cannot go down (last reading ' . number_format((int) $old['odometer']) . ' km).');
            }
            hr_exec(
                'UPDATE fleet_vehicles SET plate_no = ?, name = ?, type = ?, seats = ?, fuel_type = ?, odometer = ?, or_cr_expiry = ?, insurance_expiry = ?, department_id = ?, asset_id = ?, notes = ?, status = ? WHERE vehicle_id = ?',
                [...$values, $old['status'] === 'On trip' ? 'On trip' : $status, $id]
            );
        } else {
            $id = hr_uuid();
            hr_exec('INSERT INTO fleet_vehicles (plate_no, name, type, seats, fuel_type, odometer, or_cr_expiry, insurance_expiry, department_id, asset_id, notes, vehicle_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id]);
        }
        hr_audit('log2.vehicle.save', ['plate' => $plate]);
        return [$id, $plate];
    }

    public function find(string $vehicleId): ?array
    {
        return hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicleId]);
    }

    /**
     * Sends a vehicle to LOG1 maintenance: a work order ($type Preventive or Repair, $priority) and the vehicle
     * leaves the dispatch list; maintenance is told. Returns [vehicle, work order number].
     */
    public function sendToMaintenance(string $vehicleId, string $issue, string $type, string $priority, array $me): array
    {
        $vehicle = $this->find($vehicleId);
        $issue = mb_substr($issue, 0, 500);
        if (!$vehicle || $issue === '') {
            throw new ValidationException('Describe what needs fixing.');
        }
        if ($vehicle['status'] === 'On trip') {
            throw new ValidationException('The vehicle is on a trip. Finish the trip first.');
        }
        if (!$me['employee_id']) {
            throw new ValidationException('Your account needs an employee record.');
        }
        $woId = hr_uuid();
        $woNo = erp_tx(static function () use ($woId, $vehicle, $issue, $me, $type, $priority) {
            $no = erp_next_no('WO');
            hr_exec(
                "INSERT INTO maintenance_orders (wo_id, wo_no, asset_id, vehicle_id, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$woId, $no, $vehicle['asset_id'], $vehicle['vehicle_id'], 'Vehicle ' . $vehicle['plate_no'], $vehicle['department_id'], $me['employee_id'],
                 $type === 'Preventive' ? 'Preventive' : 'Repair', in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true) ? $priority : 'Medium', $issue]
            );
            hr_exec("UPDATE fleet_vehicles SET status = 'Under maintenance' WHERE vehicle_id = ?", [$vehicle['vehicle_id']]);
            return $no;
        });
        hr_notify_permission('maintenance.manage', null, 'maintenance_orders', $woId, 'Vehicle ' . $vehicle['plate_no'] . ' ' . $woNo, $issue);
        return [$vehicle, $woNo];
    }

    /** Registers an employee as a driver, or updates their license. Returns the message. */
    public function saveDriver(string $employeeId, string $licenseNo, string $licenseType, ?string $expiry, bool $active, string $notes): string
    {
        $employee = hr_employee($employeeId);
        $license = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $licenseNo));
        if (!$employee || $license === '' || !$expiry) {
            throw new ValidationException('Choose the employee and enter the license number and expiry.');
        }
        hr_exec(
            'INSERT INTO fleet_drivers (employee_id, license_no, license_type, license_expiry, is_active, notes) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE license_no = VALUES(license_no), license_type = VALUES(license_type), license_expiry = VALUES(license_expiry), is_active = VALUES(is_active), notes = VALUES(notes)',
            [$employee['employee_id'], $license, in_array($licenseType, ['Professional', 'Non-professional'], true) ? $licenseType : 'Professional', $expiry,
             $active ? 1 : 0, mb_substr($notes, 0, 255) ?: null]
        );
        hr_audit('log2.driver.save', ['employee_id' => $employee['employee_id']], $employee['user_id']);
        return $employee['full_name'] . ' saved as a driver.' . (!hr_val("SELECT 1 FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ? AND r.name = 'Driver'", [(string) $employee['user_id']])
            ? ' Give their account the Driver role in Roles & Permissions so they can see their trips.' : '');
    }

    /**
     * Records a fuel purchase (posted to FIN against the department's budget). $in: liters, amount, odometer,
     * station, receipt_no, paid_from, department_id. Returns the vehicle.
     */
    public function recordFuel(string $vehicleId, string $date, array $in): array
    {
        $vehicle = $this->find($vehicleId);
        if (!$vehicle) {
            throw new ValidationException('Choose the vehicle.');
        }
        if ($date > date('Y-m-d')) {
            throw new ValidationException('The fuel date cannot be in the future.');
        }
        $odometer = $in['odometer'] !== '' ? (int) $in['odometer'] : null;
        fleet_post_fuel(
            $vehicle,
            null,
            $date,
            erp_number($in['liters']),
            erp_number($in['amount']),
            $odometer,
            $in['station'],
            $in['receipt_no'],
            $in['paid_from'] ?: '1020',
            $in['department_id'] ?: null
        );
        hr_audit('log2.fuel.create', ['plate' => $vehicle['plate_no'], 'amount' => $in['amount']]);
        return $vehicle;
    }
}
