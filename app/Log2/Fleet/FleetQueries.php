<?php

namespace App\Log2\Fleet;

use App\Support\Db;
use App\Support\ListPage;

/**
 * The lists the trips, vehicles and costs pages read. A $where with $params comes from the controller's tab and scope.
 *
 * @phpstan-import-type Listed from ListPage
 */
final class FleetQueries
{
    /** @return array<int, array<string, mixed>> active drivers who are active employees, with their license expiry */
    public function activeDrivers(): array
    {
        return Db::all("SELECT d.employee_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.license_expiry FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id WHERE d.is_active = 1 AND e.status IN (1, 2) ORDER BY name");
    }

    /** @return array<int, array<string, mixed>> fuel bought on a trip */
    public function tripFuel(string $tripId): array
    {
        return Db::all('SELECT fuel_id, fuel_date, liters, amount, station FROM fleet_fuel_logs WHERE trip_id = ?', [$tripId]);
    }

    public function odometer(string $vehicleId): int
    {
        return (int) Db::val('SELECT odometer FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicleId]);
    }

    /** The first active trip type marked as the standard one, or '' when none is. */
    public function standardTripType(): string
    {
        return (string) (Db::val('SELECT name FROM hr_configurable_types WHERE group_key = ? AND behavior_key = ? AND is_active = 1 ORDER BY sort_order, name LIMIT 1', ['fleet_trip_type', 'standard']) ?: '');
    }

    /** @return array<int, array<string, mixed>> purchase orders still waiting for delivery, for a pick-up trip */
    public function openPurchaseOrders(): array
    {
        return Db::all("SELECT po.po_id, po.po_no, s.name FROM purchase_orders po JOIN suppliers s ON s.supplier_id = po.supplier_id WHERE po.status IN ('Issued', 'Partially received') ORDER BY po.po_no");
    }

    /**
     * One page of the trips on alias t, by departure time or newest first.
     *
     * @param  array<int, mixed>  $params
     * @return Listed
     */
    public function trips(string $where, array $params, bool $byDeparture, ListPage $list): array
    {
        $driver = "CONCAT(d.first_name, ' ', d.last_name)";
        $requester = "CONCAT(r.first_name, ' ', r.last_name)";

        return $list->read(
            "t.trip_id, t.trip_no, t.trip_type, t.purpose, t.pickup, t.destination, t.depart_at, t.return_at, t.status, v.plate_no, $driver AS driver_name, $requester AS requester",
            'fleet_trips t LEFT JOIN fleet_vehicles v ON v.vehicle_id = t.vehicle_id LEFT JOIN employees d ON d.employee_id = t.driver_id LEFT JOIN employees r ON r.employee_id = t.employee_id',
            $where, $params, $byDeparture ? 't.depart_at, t.trip_no' : 't.created_at DESC, t.trip_no DESC',
            ['t.trip_no', 't.trip_type', 't.purpose', 't.pickup', 't.destination', 'v.plate_no', $driver, $requester, 't.status'],
        );
    }

    public function tripsToApprove(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE status = 'Requested'");
    }

    public function tripsOnBoard(): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE status IN ('Approved', 'Dispatched')");
    }

    public function tripsForDriver(string $employeeId): int
    {
        return (int) Db::val("SELECT COUNT(*) FROM fleet_trips WHERE driver_id = ? AND status IN ('Approved', 'Dispatched')", [$employeeId]);
    }

    /** @return array{liters: float, amount: float} fuel bought for a vehicle since a day */
    public function fuelSince(string $vehicleId, string $since): array
    {
        $fuel = Db::one('SELECT COALESCE(SUM(liters), 0) liters, COALESCE(SUM(amount), 0) amount FROM fleet_fuel_logs WHERE vehicle_id = ? AND fuel_date >= ?', [$vehicleId, $since]);

        return ['liters' => (float) ($fuel['liters'] ?? 0), 'amount' => (float) ($fuel['amount'] ?? 0)];
    }

    /** @return array<int, array<string, mixed>> a vehicle's last 20 work orders */
    public function vehicleWorkOrders(string $vehicleId): array
    {
        return Db::all('SELECT wo_id, wo_no, issue, status, parts_cost, created_at FROM maintenance_orders WHERE vehicle_id = ? ORDER BY created_at DESC LIMIT 20', [$vehicleId]);
    }

    /** @return array<int, array<string, mixed>> vehicles with how many trips they have coming from a day, out of service last */
    public function vehicles(string $fromDay): array
    {
        return Db::all(
            "SELECT v.*, (SELECT COUNT(*) FROM fleet_trips t WHERE t.vehicle_id = v.vehicle_id AND t.status IN ('Approved', 'Dispatched') AND t.depart_at >= ?) AS upcoming
               FROM fleet_vehicles v ORDER BY CASE WHEN v.status = 'Out of service' THEN 1 ELSE 0 END, v.plate_no",
            [$fromDay],
        );
    }

    /** @return array<int, array<string, mixed>> drivers with their completed trips and kilometres */
    public function drivers(): array
    {
        return Db::all(
            "SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS name,
                    (SELECT COUNT(*) FROM fleet_trips t WHERE t.driver_id = d.employee_id AND t.status = 'Completed') AS trips,
                    (SELECT COALESCE(SUM(t.odometer_end - t.odometer_start), 0) FROM fleet_trips t WHERE t.driver_id = d.employee_id AND t.status = 'Completed') AS km
               FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id ORDER BY d.is_active DESC, name",
        );
    }

    /** @return array<int, array<string, mixed>> vehicle assets not yet disposed */
    public function vehicleAssets(): array
    {
        return Db::all("SELECT asset_id, asset_tag, name FROM assets WHERE category = 'Vehicle' AND status <> 'Disposed' ORDER BY asset_tag");
    }
}
