<?php

namespace App\Log2\Fleet;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use Illuminate\Support\Str;

/** LOG2 Vehicles and drivers: the fleet register, sending a vehicle to LOG1 maintenance and drivers' licenses. */
final class VehicleService
{
    public const STATUSES = ['Available', 'On trip', 'Under maintenance', 'Out of service'];

    public function __construct(private AuditTrail $audit, private BudgetGuard $numbers, private Notifier $notifier) {}

    /** @return array<string, mixed>|null */
    public function find(string $vehicleId): ?array
    {
        return Db::one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicleId]);
    }

    /**
     * Updates $id, or adds a vehicle when it is empty. A vehicle on a trip stays on it, and the odometer never goes down.
     *
     * @param array<mixed> $in
     * @return array{0: string, 1: string} vehicle id and plate
     */
    public function save(string $id, array $in): array
    {
        $plate = strtoupper((string) preg_replace('/[^A-Za-z0-9 -]/', '', (string) ($in['plate_no'] ?? '')));
        $name = mb_substr((string) ($in['name'] ?? ''), 0, 120);
        if ($plate === '' || $name === '') {
            throw new RuleViolation(__('Enter the plate number and a name (for example: Toyota Hiace).'));
        }
        if (Db::val('SELECT 1 FROM fleet_vehicles WHERE plate_no = ? AND vehicle_id <> ?', [$plate, $id])) {
            throw new RuleViolation(__(':value1 is already registered.', ['value1' => $plate]));
        }
        $old = $id !== '' ? $this->find($id) : null;
        $vehicleType = (string) ($in['type'] ?? '');
        $fuelType = (string) ($in['fuel_type'] ?? '');
        if ((! Lookups::typeIsActive('vehicle_type', $vehicleType) && (! $old || $old['type'] !== $vehicleType))
            || (! Lookups::typeIsActive('vehicle_fuel', $fuelType) && (! $old || $old['fuel_type'] !== $fuelType))) {
            throw new RuleViolation(__('Choose an active vehicle type and fuel type.'));
        }
        $values = [$plate, $name, $vehicleType, max(1, min(60, (int) ($in['seats'] ?? 4))), $fuelType, max(0, (int) ($in['odometer'] ?? 0)),
            ($in['or_cr_expiry'] ?? null) ?: null, ($in['insurance_expiry'] ?? null) ?: null, ($in['department_id'] ?? '') ?: null,
            ($in['asset_id'] ?? '') ?: null, mb_substr((string) ($in['notes'] ?? ''), 0, 500) ?: null];
        if ($old) {
            $wanted = (string) ($in['status'] ?? '');
            $status = in_array($wanted, self::STATUSES, true) && $wanted !== 'On trip' ? $wanted : $old['status'];
            if ($values[5] < (int) $old['odometer']) {
                throw new RuleViolation(__('The odometer cannot go down (last reading :value1 km).', ['value1' => number_format((int) $old['odometer'])]));
            }
            Db::exec(
                'UPDATE fleet_vehicles SET plate_no = ?, name = ?, type = ?, seats = ?, fuel_type = ?, odometer = ?, or_cr_expiry = ?, insurance_expiry = ?, department_id = ?, asset_id = ?, notes = ?, status = ? WHERE vehicle_id = ?',
                [...$values, $old['status'] === 'On trip' ? 'On trip' : $status, $id],
            );
        } else {
            $id = (string) Str::uuid();
            Db::exec('INSERT INTO fleet_vehicles (plate_no, name, type, seats, fuel_type, odometer, or_cr_expiry, insurance_expiry, department_id, asset_id, notes, vehicle_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$values, $id]);
        }
        $this->audit->log('log2.vehicle.save', ['plate' => $plate]);

        return [$id, $plate];
    }

    /**
     * Opens a LOG1 work order for the vehicle and takes it off the dispatch list; maintenance is told.
     *
     * @param array<string, string|null> $me
     * @return array{0: array, 1: string} vehicle and work order number
     * @return array{array<string, mixed>, mixed}
     */
    public function sendToMaintenance(string $vehicleId, string $issue, string $type, string $priority, array $me): array
    {
        $vehicle = $this->find($vehicleId);
        $issue = mb_substr($issue, 0, 500);
        if (! $vehicle || $issue === '') {
            throw new RuleViolation(__('Describe what needs fixing.'));
        }
        if ($vehicle['status'] === 'On trip') {
            throw new RuleViolation(__('The vehicle is on a trip. Finish the trip first.'));
        }
        if (! $me['employee_id']) {
            throw new RuleViolation(__('Your account needs an employee record.'));
        }
        $woId = (string) Str::uuid();
        $woNo = Db::tx(function () use ($woId, $vehicle, $issue, $me, $type, $priority): string {
            $no = $this->numbers->nextNumber('WO');
            Db::exec(
                'INSERT INTO maintenance_orders (wo_id, wo_no, asset_id, vehicle_id, location, department_id, employee_id, type, priority, issue) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$woId, $no, $vehicle['asset_id'], $vehicle['vehicle_id'], 'Vehicle '.$vehicle['plate_no'], $vehicle['department_id'], $me['employee_id'],
                    $type === 'Preventive' ? 'Preventive' : 'Repair', in_array($priority, ['Low', 'Medium', 'High', 'Urgent'], true) ? $priority : 'Medium', $issue],
            );
            Db::exec("UPDATE fleet_vehicles SET status = 'Under maintenance' WHERE vehicle_id = ?", [$vehicle['vehicle_id']]);

            return $no;
        });
        $this->notifier->permission('maintenance.manage', null, 'maintenance_orders', $woId, 'Vehicle '.$vehicle['plate_no'].' '.$woNo, $issue);

        return [$vehicle, $woNo];
    }

    /** Registers an employee as a driver, or updates their license. Returns the message. */
    public function saveDriver(string $employeeId, string $licenseNo, string $licenseType, ?string $expiry, bool $active, string $notes): string
    {
        $employee = Lookups::employee($employeeId);
        $license = strtoupper((string) preg_replace('/[^A-Za-z0-9-]/', '', $licenseNo));
        if (! $employee || $license === '' || ! $expiry) {
            throw new RuleViolation(__('Choose the employee and enter the license number and expiry.'));
        }
        $values = [$license, in_array($licenseType, ['Professional', 'Non-professional'], true) ? $licenseType : 'Professional', $expiry, $active ? 1 : 0, mb_substr($notes, 0, 255) ?: null];
        if (Db::val('SELECT 1 FROM fleet_drivers WHERE employee_id = ?', [$employee['employee_id']])) {
            Db::exec('UPDATE fleet_drivers SET license_no = ?, license_type = ?, license_expiry = ?, is_active = ?, notes = ? WHERE employee_id = ?', [...$values, $employee['employee_id']]);
        } else {
            Db::exec('INSERT INTO fleet_drivers (license_no, license_type, license_expiry, is_active, notes, employee_id) VALUES (?, ?, ?, ?, ?, ?)', [...$values, $employee['employee_id']]);
        }
        $this->audit->log('log2.driver.save', ['employee_id' => $employee['employee_id']], ['target_user_id' => $employee['user_id']]);
        $hasRole = Db::val("SELECT 1 FROM user_roles ur JOIN roles r ON r.role_id = ur.role_id WHERE ur.user_id = ? AND r.name = 'Driver'", [(string) $employee['user_id']]);

        return $employee['full_name'].' saved as a driver.'.($hasRole ? '' : ' Give their account the Driver role in Roles & Permissions so they can see their trips.');
    }

    /**
     * Registrations, insurance and licenses that expire within $days (or already have), soonest first.
     *
     * @return list<array<string, mixed>>
     */
    public function expiring(int $days = 30): array
    {
        $limit = date('Y-m-d', (int) strtotime("+$days days"));
        $rows = [];
        foreach (Db::all("SELECT plate_no, name, or_cr_expiry, insurance_expiry FROM fleet_vehicles WHERE status <> 'Out of service'") as $v) {
            foreach (['or_cr_expiry' => 'LTO registration', 'insurance_expiry' => 'Insurance'] as $column => $what) {
                if ($v[$column] && $v[$column] <= $limit) {
                    $rows[] = ['what' => $what, 'name' => $v['plate_no'].' '.$v['name'], 'date' => $v[$column]];
                }
            }
        }
        foreach (Db::all("SELECT d.license_expiry, CONCAT(e.first_name, ' ', e.last_name) AS name FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id WHERE d.is_active = 1 AND d.license_expiry <= ?", [$limit]) as $d) {
            $rows[] = ['what' => "Driver's license", 'name' => $d['name'], 'date' => $d['license_expiry']];
        }
        usort($rows, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return $rows;
    }
}
