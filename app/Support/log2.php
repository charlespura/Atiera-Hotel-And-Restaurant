<?php
/**
 * LOG2 Fleet helpers: trip clash checks, vehicle and driver checks (registration, insurance, license),
 * document expiry, and fuel posting (Dr 5600 Transportation and fuel for the department, Cr cash; also counted
 * as actual spending against the department's FIN budget). Guest transfers add their fee to the CORE1 folio.
 */
require_once __DIR__ . '/core1.php';

const FLEET_VEHICLE_TYPES = ['Van', 'Car', 'SUV', 'Pickup', 'Truck', 'Motorcycle', 'Bus'];
const FLEET_TRIP_TYPES = ['Guest transfer', 'Staff trip', 'Supplier pickup', 'Delivery', 'Other'];

function fleet_trip(string $id): ?array
{
    return hr_one("SELECT t.*, v.plate_no, v.name AS vehicle_name, v.seats, CONCAT(r.first_name, ' ', r.last_name) AS requester, r.user_id AS requester_user_id,
                          CONCAT(d.first_name, ' ', d.last_name) AS driver_name, d.user_id AS driver_user_id, dep.name AS department_name, res.res_no, po.po_no
                     FROM fleet_trips t LEFT JOIN fleet_vehicles v ON v.vehicle_id = t.vehicle_id LEFT JOIN employees r ON r.employee_id = t.employee_id
                     LEFT JOIN employees d ON d.employee_id = t.driver_id LEFT JOIN departments dep ON dep.department_id = t.department_id
                     LEFT JOIN hotel_reservations res ON res.reservation_id = t.reservation_id LEFT JOIN purchase_orders po ON po.po_id = t.po_id WHERE t.trip_id = ?", [$id]);
}

/** An approved or dispatched trip of this vehicle (or driver) overlapping the time. */
function fleet_clash(string $column, string $id, string $from, string $to, ?string $exceptTrip = null): ?array
{
    $column = $column === 'driver_id' ? 'driver_id' : 'vehicle_id';
    return hr_one("SELECT trip_no, depart_at, return_at FROM fleet_trips WHERE $column = ? AND status IN ('Approved', 'Dispatched') AND depart_at < ? AND return_at > ? AND trip_id <> ? LIMIT 1",
        [$id, $to, $from, (string) $exceptTrip]);
}

/** Why a vehicle cannot be dispatched on $date, or null. */
function fleet_vehicle_problem(array $vehicle, string $date): ?string
{
    if (in_array($vehicle['status'], ['Under maintenance', 'Out of service'], true)) {
        return $vehicle['plate_no'] . ' is ' . strtolower($vehicle['status']) . '.';
    }
    if ($vehicle['or_cr_expiry'] && $vehicle['or_cr_expiry'] < $date) {
        return $vehicle['plate_no'] . "'s LTO registration expired on " . hr_date($vehicle['or_cr_expiry']) . '.';
    }
    if ($vehicle['insurance_expiry'] && $vehicle['insurance_expiry'] < $date) {
        return $vehicle['plate_no'] . "'s insurance expired on " . hr_date($vehicle['insurance_expiry']) . '.';
    }
    return null;
}

/** Why an employee cannot drive on $date, or null. */
function fleet_driver_problem(string $employeeId, string $date): ?string
{
    $driver = hr_one("SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.status FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id WHERE d.employee_id = ?", [$employeeId]);
    if (!$driver || !$driver['is_active'] || !in_array((int) $driver['status'], [1, 2], true)) {
        return 'Choose an active registered driver.';
    }
    if ($driver['license_expiry'] < $date) {
        return $driver['name'] . "'s license expired on " . hr_date($driver['license_expiry']) . '.';
    }
    return null;
}

/** Registration, insurance and licenses that expire within $days (or already expired). */
function fleet_expiring(int $days = 30): array
{
    $limit = date('Y-m-d', strtotime("+$days days"));
    $rows = [];
    foreach (hr_all("SELECT plate_no, name, or_cr_expiry, insurance_expiry FROM fleet_vehicles WHERE status <> 'Out of service'") as $v) {
        foreach (['or_cr_expiry' => 'LTO registration', 'insurance_expiry' => 'Insurance'] as $col => $what) {
            if ($v[$col] && $v[$col] <= $limit) {
                $rows[] = ['what' => $what, 'name' => $v['plate_no'] . ' ' . $v['name'], 'date' => $v[$col]];
            }
        }
    }
    foreach (hr_all("SELECT d.license_expiry, CONCAT(e.first_name, ' ', e.last_name) AS name FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id WHERE d.is_active = 1 AND d.license_expiry <= ?", [$limit]) as $d) {
        $rows[] = ['what' => "Driver's license", 'name' => $d['name'], 'date' => $d['license_expiry']];
    }
    usort($rows, static fn ($a, $b) => strcmp($a['date'], $b['date']));
    return $rows;
}

/** Record fuel: journal Dr 5600 (department) Cr the cash account, plus actual budget use. Returns the fuel id. */
function fleet_post_fuel(array $vehicle, ?string $tripId, string $date, float $liters, float $amount, ?int $odometer, string $station, string $receipt, string $paidFrom, ?string $departmentId): string
{
    if ($liters <= 0 || $amount <= 0) {
        throw new RuntimeException('Enter the liters and the amount paid.');
    }
    if (!fin_is_cash_account($paidFrom)) {
        throw new RuntimeException('Choose the cash account the fuel was paid from.');
    }
    $departmentId = $departmentId ?: ($vehicle['department_id'] ?: null);
    return erp_tx(static function () use ($vehicle, $tripId, $date, $liters, $amount, $odometer, $station, $receipt, $paidFrom, $departmentId) {
        $id = hr_uuid();
        hr_exec('INSERT INTO fleet_fuel_logs (fuel_id, vehicle_id, trip_id, fuel_date, liters, amount, odometer, station, receipt_no, paid_from, department_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $vehicle['vehicle_id'], $tripId, $date, round($liters, 2), fin_round($amount), $odometer, mb_substr($station, 0, 120) ?: null, mb_substr($receipt, 0, 40) ?: null, $paidFrom, $departmentId, $_SESSION['user_id'] ?? '']);
        fin_post('Fuel', $id, $date, 'Fuel ' . $vehicle['plate_no'] . ' · ' . log_qty($liters) . ' L' . ($station ? ' · ' . $station : ''),
            [fin_dr('5600', $amount, $departmentId, $vehicle['plate_no']), fin_cr($paidFrom, $amount, null, $receipt ?: 'Fuel')], 'Posted', $_SESSION['user_id'] ?? null);
        if ($departmentId) {
            fin_budget_record('fleet_fuel_logs', $id, 'Actual', (int) substr($date, 0, 4), $departmentId, ['5600' => $amount]);
        }
        if ($odometer && $odometer > (int) $vehicle['odometer']) {
            hr_exec('UPDATE fleet_vehicles SET odometer = ? WHERE vehicle_id = ?', [$odometer, $vehicle['vehicle_id']]);
        }
        return $id;
    });
}

function fleet_vehicle_options($selected = null, bool $blank = true): string
{
    $map = [];
    foreach (hr_all("SELECT vehicle_id, plate_no, name, seats, status FROM fleet_vehicles WHERE status <> 'Out of service' ORDER BY plate_no") as $v) {
        $map[$v['vehicle_id']] = $v['plate_no'] . ' · ' . $v['name'] . ' · ' . $v['seats'] . ' seats' . ($v['status'] !== 'Available' ? ' · ' . $v['status'] : '');
    }
    return hr_options_map($map, $selected, $blank, 'Select vehicle…');
}

function fleet_driver_options($selected = null): string
{
    $map = [];
    foreach (hr_all("SELECT d.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.license_expiry FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id
                      WHERE d.is_active = 1 AND e.status IN (1, 2) ORDER BY name") as $d) {
        $map[$d['employee_id']] = $d['name'] . ($d['license_expiry'] < date('Y-m-d') ? ' · license expired' : '');
    }
    return hr_options_map($map, $selected, true, 'Select driver…');
}
