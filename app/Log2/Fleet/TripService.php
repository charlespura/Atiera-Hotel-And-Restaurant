<?php

namespace App\Log2\Fleet;

use App\Core1\Hotel\Folio;
use App\Exceptions\RuleViolation;
use App\Fin\Financials\BudgetGuard;
use App\Fin\Financials\JournalPoster;
use App\Hr3\Staffing\Availability;
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Lookups;
use App\Support\Notifications\Notifier;
use App\Support\Settings;
use Illuminate\Support\Str;

/**
 * LOG2 Trips: request → approve with a vehicle and driver → dispatch → complete.
 * A finished guest transfer adds its fee to the guest's CORE1 folio. A driver on approved HR3 leave cannot be
 * assigned; a driver with no HR3 shift gets a warning.
 */
final class TripService
{
    public function __construct(
        private AuditTrail $audit,
        private BudgetGuard $numbers,
        private Notifier $notifier,
        private Settings $settings,
        private Availability $availability,
        private FuelService $fuel,
        private Folio $folio,
    ) {}

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        return Db::one(
            "SELECT t.*, v.plate_no, v.name AS vehicle_name, v.seats, CONCAT(r.first_name, ' ', r.last_name) AS requester, r.user_id AS requester_user_id,
                    CONCAT(d.first_name, ' ', d.last_name) AS driver_name, d.user_id AS driver_user_id, dep.name AS department_name, res.res_no, po.po_no
               FROM fleet_trips t LEFT JOIN fleet_vehicles v ON v.vehicle_id = t.vehicle_id LEFT JOIN employees r ON r.employee_id = t.employee_id
               LEFT JOIN employees d ON d.employee_id = t.driver_id LEFT JOIN departments dep ON dep.department_id = t.department_id
               LEFT JOIN hotel_reservations res ON res.reservation_id = t.reservation_id LEFT JOIN purchase_orders po ON po.po_id = t.po_id WHERE t.trip_id = ?",
            [$id],
        );
    }

    /** @return array<string, mixed>|null */
    public static function reservation(string $id): ?array
    {
        return Db::one(
            "SELECT r.*, CONCAT(g.first_name, ' ', g.last_name) AS guest_name, g.email AS guest_email, g.phone AS guest_phone, g.vip, g.blacklisted,
                    t.name AS type_name, t.code AS type_code, rm.room_no, c.name AS customer_name
               FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id JOIN hotel_room_types t ON t.type_id = r.type_id
               LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id LEFT JOIN fin_customers c ON c.customer_id = r.customer_id
              WHERE r.reservation_id = ?",
            [$id],
        );
    }

    public function transferFee(): float
    {
        $value = $this->settings->get('guest_transfer_fee', '1500');

        return is_numeric($value) ? (float) $value : 1500.0;
    }

    /**
     * A trip request; the dispatchers are told.
     *
     * @param array<string, mixed> $in
     * @param array<string, string|null> $me
     * @return array{0: string, 1: string} trip id and number
     */
    public function request(array $me, ?string $departmentId, array $in, ?float $chargeAmount): array
    {
        $in += ['trip_type' => '', 'purpose' => '', 'reservation_id' => '', 'po_id' => '', 'depart_date' => '', 'depart_time' => '', 'return_date' => '', 'return_time' => '', 'pickup' => '', 'destination' => '', 'passengers' => '1'];
        $in = array_map(static fn ($value): string => trim((string) $value), $in);
        $from = $in['depart_date'] && preg_match('/^\d{2}:\d{2}$/', $in['depart_time']) ? $in['depart_date'].' '.$in['depart_time'].':00' : null;
        $to = $in['return_date'] && preg_match('/^\d{2}:\d{2}$/', $in['return_time']) ? $in['return_date'].' '.$in['return_time'].':00' : null;
        $type = $in['trip_type'];
        if (! Lookups::typeIsActive('fleet_trip_type', $type)) {
            throw new RuleViolation(__('Choose an active trip type.'));
        }
        $isGuestTransfer = Lookups::typeBehavior('fleet_trip_type', $type) === 'guest_transfer';
        $purpose = mb_substr($in['purpose'], 0, 255);
        $res = $in['reservation_id'] !== '' ? self::reservation($in['reservation_id']) : null;
        $po = $in['po_id'] !== '' ? Db::one("SELECT po_id, po_no FROM purchase_orders WHERE po_id = ? AND status IN ('Issued', 'Partially received')", [$in['po_id']]) : null;
        if (! $me['employee_id']) {
            throw new RuleViolation(__('Your account needs an employee record to request a vehicle.'));
        }
        if (! $from || ! $to || $to <= $from || strtotime($from) < time() - 1800) {
            throw new RuleViolation(__('Enter a departure from now on and a return after it.'));
        }
        if ($purpose === '' || $in['pickup'] === '' || $in['destination'] === '') {
            throw new RuleViolation(__('Enter the purpose, the pickup point and the destination.'));
        }
        if ($isGuestTransfer && (! $res || ! in_array($res['status'], ['Confirmed', 'Checked in'], true))) {
            throw new RuleViolation(__('Choose the guest reservation for the transfer.'));
        }
        $id = (string) Str::uuid();
        $no = Db::tx(function () use ($id, $purpose, $type, $isGuestTransfer, $me, $departmentId, $res, $po, $from, $to, $in, $chargeAmount): string {
            $no = $this->numbers->nextNumber('TRP');
            Db::exec(
                'INSERT INTO fleet_trips (trip_id, trip_no, purpose, trip_type, employee_id, department_id, reservation_id, po_id, pickup, destination, depart_at, return_at, passengers, charge_amount, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $purpose, $type, $me['employee_id'], $departmentId ?: ($me['department_id'] ?? null), $res['reservation_id'] ?? null, $po['po_id'] ?? null,
                    mb_substr($in['pickup'], 0, 160), mb_substr($in['destination'], 0, 160), $from, $to, max(1, min(60, (int) $in['passengers'])),
                    $isGuestTransfer ? JournalPoster::round(max(0, $chargeAmount ?? $this->transferFee())) : 0, $me['user_id']],
            );

            return $no;
        });
        $this->notifier->permission('trip.dispatch', null, 'fleet_trips', $id, 'Trip request '.$no, $me['name'].': '.$purpose.' on '.date('M j', (int) strtotime($from)).' '.date('g:i A', (int) strtotime($from)).'.');

        return [$id, $no];
    }

    /**
     * An approved or dispatched trip of this vehicle (or driver) overlapping the time.
     *
     * @return array<string, mixed>|null
     */
    public function clash(string $column, string $id, string $from, string $to, ?string $exceptTrip = null): ?array
    {
        $column = $column === 'driver_id' ? 'driver_id' : 'vehicle_id';

        return Db::one(
            "SELECT trip_no, depart_at, return_at FROM fleet_trips WHERE $column = ? AND status IN ('Approved', 'Dispatched') AND depart_at < ? AND return_at > ? AND trip_id <> ? LIMIT 1",
            [$id, $to, $from, (string) $exceptTrip],
        );
    }

    /**
     * Why a vehicle cannot be dispatched on $date, or null.
     *
     * @param array<string, mixed> $vehicle
     */
    public static function vehicleProblem(array $vehicle, string $date): ?string
    {
        if (in_array($vehicle['status'], ['Under maintenance', 'Out of service'], true)) {
            return $vehicle['plate_no'].' is '.strtolower($vehicle['status']).'.';
        }
        if ($vehicle['or_cr_expiry'] && $vehicle['or_cr_expiry'] < $date) {
            return $vehicle['plate_no']."'s LTO registration expired on ".date('M j, Y', strtotime($vehicle['or_cr_expiry'])).'.';
        }
        if ($vehicle['insurance_expiry'] && $vehicle['insurance_expiry'] < $date) {
            return $vehicle['plate_no']."'s insurance expired on ".date('M j, Y', strtotime($vehicle['insurance_expiry'])).'.';
        }

        return null;
    }

    /** Why an employee cannot drive on $date, or null. */
    public static function driverProblem(string $employeeId, string $date): ?string
    {
        $driver = Db::one("SELECT d.*, CONCAT(e.first_name, ' ', e.last_name) AS name, e.status FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id WHERE d.employee_id = ?", [$employeeId]);
        if (! $driver || ! $driver['is_active'] || ! in_array((int) $driver['status'], [1, 2], true)) {
            return 'Choose an active registered driver.';
        }
        if ($driver['license_expiry'] < $date) {
            return $driver['name']."'s license expired on ".date('M j, Y', strtotime($driver['license_expiry'])).'.';
        }

        return null;
    }

    /**
     * Approves a requested trip with a vehicle and a driver. The requester and the driver are told.
     *
     * @param array<string, mixed> $trip
     * @return list<array{0: string, 1: string}> flash type and message
     */
    public function approve(array $trip, string $vehicleId, string $driverId, string $note, string $userId): array
    {
        if ($trip['status'] !== 'Requested') {
            throw new RuleViolation(__('This trip is not waiting for approval.'));
        }
        $vehicle = Db::one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicleId]);
        $day = substr($trip['depart_at'], 0, 10);
        if (! $vehicle) {
            throw new RuleViolation(__('Choose the vehicle.'));
        }
        if ($problem = self::vehicleProblem($vehicle, $day) ?? self::driverProblem($driverId, $day)) {
            throw new RuleViolation($problem);
        }
        if ((int) $trip['passengers'] > (int) $vehicle['seats']) {
            throw new RuleViolation(__(':value1 has :value2 seats for :value3 passengers.', ['value1' => $vehicle['plate_no'], 'value2' => (int) $vehicle['seats'], 'value3' => (int) $trip['passengers']]));
        }
        if ($clash = $this->clash('vehicle_id', $vehicle['vehicle_id'], $trip['depart_at'], $trip['return_at'], $trip['trip_id'])) {
            throw new RuleViolation(__(':value1 is on :value2 then.', ['value1' => $vehicle['plate_no'], 'value2' => $clash['trip_no']]));
        }
        if ($clash = $this->clash('driver_id', $driverId, $trip['depart_at'], $trip['return_at'], $trip['trip_id'])) {
            throw new RuleViolation(__('The driver is on :value1 then.', ['value1' => $clash['trip_no']]));
        }
        $availability = $this->availability->check($driverId, $trip['depart_at'], $trip['return_at']);
        if ($availability['block']) {
            throw new RuleViolation(__(':value1 Choose another driver.', ['value1' => $availability['block']]));
        }
        Db::exec(
            "UPDATE fleet_trips SET status = 'Approved', vehicle_id = ?, driver_id = ?, approved_by = ?, approved_at = ?, review_note = ? WHERE trip_id = ?",
            [$vehicle['vehicle_id'], $driverId, $userId, date('Y-m-d H:i:s'), mb_substr($note, 0, 255) ?: null, $trip['trip_id']],
        );
        $driver = Lookups::employee($driverId);
        foreach (array_filter([$trip['requester_user_id'], $driver['user_id'] ?? null]) as $notifyUserId) {
            $this->notifier->user('employee', $notifyUserId, null, 'fleet_trips', $trip['trip_id'], $trip['trip_no'].' approved',
                $vehicle['plate_no'].' with '.$driver['full_name'].', '.date('M j', strtotime($trip['depart_at'])).' '.date('g:i A', strtotime($trip['depart_at'])).' from '.$trip['pickup'].'.');
        }
        $this->audit->log('log2.trip.approve', ['trip_no' => $trip['trip_no'], 'vehicle' => $vehicle['plate_no']]);
        $flashes = [['success', $trip['trip_no'].' approved: '.$vehicle['plate_no'].' with '.$driver['full_name'].'.']];
        if ($availability['warn']) {
            $flashes[] = ['warning', $availability['warn']];
        }

        return $flashes;
    }

    /**
     * Rejects a requested trip with a note; the requester is told.
     *
     * @param array<string, mixed> $trip
     */
    public function reject(array $trip, string $note, string $userId): void
    {
        if ($trip['status'] !== 'Requested' || $note === '') {
            throw new RuleViolation(__('Write why the trip is rejected.'));
        }
        Db::exec("UPDATE fleet_trips SET status = 'Rejected', review_note = ?, approved_by = ?, approved_at = ? WHERE trip_id = ?", [mb_substr($note, 0, 255), $userId, date('Y-m-d H:i:s'), $trip['trip_id']]);
        if ($trip['requester_user_id']) {
            $this->notifier->user('employee', $trip['requester_user_id'], null, 'fleet_trips', $trip['trip_id'], $trip['trip_no'].' rejected', $note);
        }
    }

    /**
     * Starts an approved trip at an odometer reading (null: the vehicle's last reading).
     *
     * @param array<string, mixed> $trip
     */
    public function start(array $trip, ?string $odometer): void
    {
        if ($trip['status'] !== 'Approved') {
            throw new RuleViolation(__('Only an approved trip can start.'));
        }
        $vehicle = Db::one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$trip['vehicle_id']]);
        $odo = (int) ($odometer ?? (string) $vehicle['odometer']);
        if ($odo < (int) $vehicle['odometer']) {
            throw new RuleViolation(__('The odometer cannot be lower than the last reading (:value1 km).', ['value1' => number_format((int) $vehicle['odometer'])]));
        }
        Db::tx(function () use ($trip, $odo): void {
            Db::exec("UPDATE fleet_trips SET status = 'Dispatched', odometer_start = ?, started_at = ? WHERE trip_id = ?", [$odo, date('Y-m-d H:i:s'), $trip['trip_id']]);
            Db::exec("UPDATE fleet_vehicles SET status = 'On trip', odometer = ? WHERE vehicle_id = ?", [$odo, $trip['vehicle_id']]);
        });
    }

    /**
     * Finishes a started trip at the final odometer, with the fuel bought on the way ($fuel: liters, amount,
     * station, receipt_no, paid_from); a guest transfer's fee goes on the guest folio. Returns the message.
     *
     * @param array<string, float|string> $fuel
     * @param array<string, mixed> $trip
     */
    public function finish(array $trip, int $odoEnd, array $fuel, string $actor): string
    {
        if ($trip['status'] !== 'Dispatched') {
            throw new RuleViolation(__('This trip has not started.'));
        }
        if ($odoEnd < (int) $trip['odometer_start']) {
            throw new RuleViolation(__('The final odometer must be at least :value1 km.', ['value1' => number_format((int) $trip['odometer_start'])]));
        }
        $charged = Db::tx(function () use ($trip, $odoEnd, $fuel, $actor): bool {
            Db::exec("UPDATE fleet_trips SET status = 'Completed', odometer_end = ?, completed_at = ? WHERE trip_id = ?", [$odoEnd, date('Y-m-d H:i:s'), $trip['trip_id']]);
            Db::exec("UPDATE fleet_vehicles SET status = 'Available', odometer = CASE WHEN odometer > ? THEN odometer ELSE ? END WHERE vehicle_id = ?", [$odoEnd, $odoEnd, $trip['vehicle_id']]);
            $vehicle = Db::one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$trip['vehicle_id']]);
            if ($fuel['liters'] > 0) {
                $this->fuel->post($vehicle, $trip['trip_id'], date('Y-m-d'), (float) $fuel['liters'], (float) $fuel['amount'], $odoEnd,
                    (string) $fuel['station'], (string) $fuel['receipt_no'], (string) (($fuel['paid_from'] ?? '') ?: '1020'), $trip['department_id'], $actor);
            }
            if (Lookups::typeBehavior('fleet_trip_type', $trip['trip_type']) === 'guest_transfer' && $trip['reservation_id'] && (float) $trip['charge_amount'] > 0) {
                $res = self::reservation($trip['reservation_id']);
                if ($res && in_array($res['status'], ['Confirmed', 'Checked in'], true)) {
                    $this->folio->post($res, 'Transport', 'Transfer '.$trip['trip_no'].': '.$trip['pickup'].' → '.$trip['destination'],
                        (float) $trip['charge_amount'], ['source' => 'fleet_trips', 'source_id' => $trip['trip_id']]);

                    return true;
                }
            }

            return false;
        });
        $this->audit->log('log2.trip.complete', ['trip_no' => $trip['trip_no'], 'km' => $odoEnd - (int) $trip['odometer_start']]);

        return $trip['trip_no'].' completed: '.number_format($odoEnd - (int) $trip['odometer_start']).' km.'
            .($charged ? ' The transfer fee of '.Format::money($trip['charge_amount']).' is on the guest folio.' : '');
    }

    /**
     * Cancels a trip that has not started.
     *
     * @param array<string, mixed> $trip
     */
    public function cancel(array $trip, string $note): void
    {
        if (! in_array($trip['status'], ['Requested', 'Approved'], true)) {
            throw new RuleViolation(__('Only a trip that has not started can be cancelled.'));
        }
        Db::exec("UPDATE fleet_trips SET status = 'Cancelled', review_note = COALESCE(NULLIF(?, ''), review_note) WHERE trip_id = ?", [mb_substr($note, 0, 255), $trip['trip_id']]);
    }
}
