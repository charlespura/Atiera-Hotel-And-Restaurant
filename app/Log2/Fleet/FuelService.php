<?php

namespace App\Log2\Fleet;

use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use Illuminate\Support\Str;

/** Fuel purchases (Dr 5600 for the department, Cr the cash account) and the LOG2 transport cost figures. */
final class FuelService
{
    public function __construct(private JournalPoster $journal, private BudgetGuard $budgets, private AuditTrail $audit) {}

    /**
     * Vehicles that can take fuel, labelled as the legacy option list labels them.
     *
     * @return list<array<string, mixed>>
     */
    public function vehicleOptions(): array
    {
        return array_map(static fn (array $v): array => [
            'value' => $v['vehicle_id'],
            'label' => $v['plate_no'].' · '.$v['name'].' · '.$v['seats'].' seats'.($v['status'] !== 'Available' ? ' · '.$v['status'] : ''),
        ], Db::all("SELECT vehicle_id, plate_no, name, seats, status FROM fleet_vehicles WHERE status <> 'Out of service' ORDER BY plate_no"));
    }

    /** @return list<array<string, mixed>> */
    public function cashAccounts(): array
    {
        return Db::all('SELECT account_code, name FROM fin_accounts WHERE is_cash = 1 AND is_active = 1 ORDER BY account_code');
    }

    /**
     * Record fuel bought for a vehicle from the Fuel log form.
     *
     * @param  array<string, mixed>  $in  liters, amount, odometer, station, receipt_no, paid_from, department_id
     * @return array<string, mixed>
     */
    public function record(string $vehicleId, string $date, array $in, string $actor): array
    {
        $vehicle = Db::one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicleId]);
        if (! $vehicle) {
            throw new RuleViolation(__('Choose the vehicle.'));
        }
        if ($date > date('Y-m-d')) {
            throw new RuleViolation(__('The fuel date cannot be in the future.'));
        }
        $odometer = ($in['odometer'] ?? '') !== '' ? (int) $in['odometer'] : null;
        $this->post(
            $vehicle,
            null,
            $date,
            (float) $in['liters'],
            (float) $in['amount'],
            $odometer,
            (string) ($in['station'] ?? ''),
            (string) ($in['receipt_no'] ?? ''),
            ($in['paid_from'] ?? '') ?: '1020',
            ($in['department_id'] ?? '') ?: null,
            $actor,
        );
        $this->audit->log('log2.fuel.create', ['plate' => $vehicle['plate_no'], 'amount' => $in['amount']]);

        return $vehicle;
    }

    /**
     * The one place fuel is written: the log row, its FIN journal entry, the budget actual and the odometer.
     *
     * @param array<string, mixed> $vehicle
     */
    public function post(array $vehicle, ?string $tripId, string $date, float $liters, float $amount, ?int $odometer, string $station, string $receipt, string $paidFrom, ?string $departmentId, string $actor): string
    {
        if ($liters <= 0 || $amount <= 0) {
            throw new RuleViolation(__('Enter the liters and the amount paid.'));
        }
        if (! Db::val('SELECT 1 FROM fin_accounts WHERE account_code = ? AND is_cash = 1 AND is_active = 1', [$paidFrom])) {
            throw new RuleViolation(__('Choose the cash account the fuel was paid from.'));
        }
        $departmentId = $departmentId ?: ($vehicle['department_id'] ?: null);

        return Db::tx(function () use ($vehicle, $tripId, $date, $liters, $amount, $odometer, $station, $receipt, $paidFrom, $departmentId, $actor): string {
            $id = (string) Str::uuid();
            Db::exec(
                'INSERT INTO fleet_fuel_logs (fuel_id, vehicle_id, trip_id, fuel_date, liters, amount, odometer, station, receipt_no, paid_from, department_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $vehicle['vehicle_id'], $tripId, $date, round($liters, 2), JournalPoster::round($amount), $odometer,
                    mb_substr($station, 0, 120) ?: null, mb_substr($receipt, 0, 40) ?: null, $paidFrom, $departmentId, $actor],
            );
            $this->journal->post(
                'Fuel',
                $id,
                $date,
                'Fuel '.$vehicle['plate_no'].' · '.self::qty($liters).' L'.($station !== '' ? ' · '.$station : ''),
                [JournalPoster::debit('5600', $amount, $departmentId, $vehicle['plate_no']), JournalPoster::credit($paidFrom, $amount, null, $receipt ?: 'Fuel')],
                'Posted',
                $actor,
                late: true,
            );
            if ($departmentId) {
                $this->budgets->record('fleet_fuel_logs', $id, 'Actual', (int) substr($date, 0, 4), $departmentId, ['5600' => $amount]);
            }
            if ($odometer && $odometer > (int) $vehicle['odometer']) {
                Db::exec('UPDATE fleet_vehicles SET odometer = ? WHERE vehicle_id = ?', [$odometer, $vehicle['vehicle_id']]);
            }

            return $id;
        });
    }

    /** @return list<array<string, mixed>> */
    public function log(string $from, string $to): array
    {
        return Db::all(
            'SELECT f.fuel_id, f.fuel_date, f.liters, f.amount, f.station, f.receipt_no, v.plate_no, d.name AS department_name, t.trip_no
               FROM fleet_fuel_logs f JOIN fleet_vehicles v ON v.vehicle_id = f.vehicle_id LEFT JOIN departments d ON d.department_id = f.department_id
               LEFT JOIN fleet_trips t ON t.trip_id = f.trip_id WHERE f.fuel_date BETWEEN ? AND ? ORDER BY f.fuel_date DESC, f.created_at DESC',
            [$from, $to],
        );
    }

    /** @return array<string, mixed> */
    public function costs(string $from, string $to): array
    {
        $vehicles = Db::all(
            "SELECT v.vehicle_id, v.plate_no, v.name,
                    (SELECT COUNT(*) FROM fleet_trips t WHERE t.vehicle_id = v.vehicle_id AND t.status = 'Completed' AND DATE(t.completed_at) BETWEEN ? AND ?) AS trips,
                    (SELECT COALESCE(SUM(t.odometer_end - t.odometer_start), 0) FROM fleet_trips t WHERE t.vehicle_id = v.vehicle_id AND t.status = 'Completed' AND DATE(t.completed_at) BETWEEN ? AND ?) AS km,
                    (SELECT COALESCE(SUM(f.liters), 0) FROM fleet_fuel_logs f WHERE f.vehicle_id = v.vehicle_id AND f.fuel_date BETWEEN ? AND ?) AS liters,
                    (SELECT COALESCE(SUM(f.amount), 0) FROM fleet_fuel_logs f WHERE f.vehicle_id = v.vehicle_id AND f.fuel_date BETWEEN ? AND ?) AS fuel,
                    (SELECT COALESCE(SUM(w.parts_cost), 0) FROM maintenance_orders w WHERE w.vehicle_id = v.vehicle_id AND DATE(w.created_at) BETWEEN ? AND ?) AS repairs
               FROM fleet_vehicles v ORDER BY v.plate_no",
            [$from, $to, $from, $to, $from, $to, $from, $to, $from, $to],
        );
        $vehicles = array_map(static fn (array $v): array => [
            'vehicle_id' => $v['vehicle_id'],
            'plate_no' => $v['plate_no'],
            'name' => $v['name'],
            'trips' => (int) $v['trips'],
            'km' => (int) $v['km'],
            'liters' => (float) $v['liters'],
            'fuel' => (float) $v['fuel'],
            'repairs' => (float) $v['repairs'],
        ], $vehicles);
        $totalCost = array_sum(array_column($vehicles, 'fuel')) + array_sum(array_column($vehicles, 'repairs'));
        $totalKm = array_sum(array_column($vehicles, 'km'));

        return [
            'vehicles' => $vehicles,
            'byDepartment' => array_map(static fn (array $row): array => ['name' => $row['name'], 'count' => (int) $row['n'], 'amount' => (float) $row['amount']], Db::all(
                'SELECT d.name, COUNT(*) n, SUM(f.amount) amount FROM fleet_fuel_logs f LEFT JOIN departments d ON d.department_id = f.department_id WHERE f.fuel_date BETWEEN ? AND ? GROUP BY f.department_id, d.name ORDER BY amount DESC',
                [$from, $to],
            )),
            'byType' => array_map(static fn (array $row): array => ['trip_type' => $row['trip_type'], 'count' => (int) $row['n'], 'km' => (int) $row['km']], Db::all(
                "SELECT trip_type, COUNT(*) n, COALESCE(SUM(odometer_end - odometer_start), 0) km FROM fleet_trips WHERE status = 'Completed' AND DATE(completed_at) BETWEEN ? AND ? GROUP BY trip_type",
                [$from, $to],
            )),
            'revenue' => (float) Db::val("SELECT COALESCE(SUM(amount), 0) FROM hotel_folio_items WHERE source = 'fleet_trips' AND posted_date BETWEEN ? AND ?", [$from, $to]),
            'totalCost' => round($totalCost, 2),
            'totalKm' => $totalKm,
        ];
    }

    /** Quantity without trailing zeros, as LOG1 and LOG2 show it (up to three decimals). */
    public static function qty(int|float|string $qty): string
    {
        return rtrim(rtrim(number_format((float) $qty, 3, '.', ','), '0'), '.');
    }
}
