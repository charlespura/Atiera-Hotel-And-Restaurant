<?php

namespace Atiera\Log2\Fleet;

use Atiera\Exceptions\ValidationException;

/**
 * LOG2 Trips: request → approve with a vehicle and driver → dispatch → complete.
 * A finished guest transfer adds its fee to the guest's CORE1 folio (Cr 4300 Other operating revenue).
 * HR3: a driver on approved leave cannot be assigned; a driver with no HR3 shift then gets a warning.
 * Needs app/Support/log2/log2.php and app/Support/hr3/workforce.php, which the controller loads.
 */
final class TripService
{
    /**
     * A trip request ($in: trip_type, purpose, reservation_id, po_id, depart_date, depart_time, return_date,
     * return_time, pickup, destination, passengers, charge_amount); the dispatchers are told.
     * Returns [trip id, trip number]; throws when the request is refused.
     */
    public function request(array $me, ?string $departmentId, array $in, ?float $chargeAmount): array
    {
        $from = $in['depart_date'] && preg_match('/^\d{2}:\d{2}$/', $in['depart_time']) ? $in['depart_date'] . ' ' . $in['depart_time'] . ':00' : null;
        $to = $in['return_date'] && preg_match('/^\d{2}:\d{2}$/', $in['return_time']) ? $in['return_date'] . ' ' . $in['return_time'] . ':00' : null;
        $type = $in['trip_type'];
        if (!hr_configurable_type_is_active('fleet_trip_type', $type)) {
            throw new ValidationException('Choose an active trip type.');
        }
        $isGuestTransfer = hr_configurable_type_behavior('fleet_trip_type', $type) === 'guest_transfer';
        $purpose = mb_substr($in['purpose'], 0, 255);
        $res = $in['reservation_id'] !== '' ? hotel_reservation($in['reservation_id']) : null;
        $po = $in['po_id'] !== '' ? hr_one("SELECT po_id, po_no FROM purchase_orders WHERE po_id = ? AND status IN ('Issued', 'Partially received')", [$in['po_id']]) : null;
        if (!$me['employee_id']) {
            throw new ValidationException('Your account needs an employee record to request a vehicle.');
        }
        if (!$from || !$to || $to <= $from || strtotime($from) < time() - 1800) {
            throw new ValidationException('Enter a departure from now on and a return after it.');
        }
        if ($purpose === '' || $in['pickup'] === '' || $in['destination'] === '') {
            throw new ValidationException('Enter the purpose, the pickup point and the destination.');
        }
        if ($isGuestTransfer && (!$res || !in_array($res['status'], ['Confirmed', 'Checked in'], true))) {
            throw new ValidationException('Choose the guest reservation for the transfer.');
        }
        $id = hr_uuid();
        $no = erp_tx(static function () use ($id, $purpose, $type, $isGuestTransfer, $me, $departmentId, $res, $po, $from, $to, $in, $chargeAmount) {
            $no = erp_next_no('TRP');
            hr_exec(
                'INSERT INTO fleet_trips (trip_id, trip_no, purpose, trip_type, employee_id, department_id, reservation_id, po_id, pickup, destination, depart_at, return_at, passengers, charge_amount, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $no, $purpose, $type, $me['employee_id'], $departmentId ?: ($_SESSION['department_id'] ?? null), $res['reservation_id'] ?? null, $po['po_id'] ?? null,
                 mb_substr($in['pickup'], 0, 160), mb_substr($in['destination'], 0, 160), $from, $to, max(1, min(60, (int) $in['passengers'])),
                 $isGuestTransfer ? fin_round(max(0, $chargeAmount ?? erp_amount_setting('guest_transfer_fee', 1500))) : 0, $me['user_id']]
            );
            return $no;
        });
        hr_notify_permission('trip.dispatch', null, 'fleet_trips', $id, 'Trip request ' . $no, $me['name'] . ': ' . $purpose . ' on ' . hr_date($from, 'M j') . ' ' . date('g:i A', strtotime($from)) . '.');
        return [$id, $no];
    }

    /**
     * Approves a requested trip with a vehicle and a driver: the vehicle must have the seats, be free, registered
     * and insured; the driver registered, licensed, free and not on leave. The requester and the driver are told.
     * Returns the flashes, each [type, message].
     */
    public function approve(array $trip, string $vehicleId, string $driverId, string $note, string $userId): array
    {
        if ($trip['status'] !== 'Requested') {
            throw new ValidationException('This trip is not waiting for approval.');
        }
        $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicleId]);
        $day = substr($trip['depart_at'], 0, 10);
        if (!$vehicle) {
            throw new ValidationException('Choose the vehicle.');
        }
        if ($problem = fleet_vehicle_problem($vehicle, $day) ?? fleet_driver_problem($driverId, $day)) {
            throw new ValidationException($problem);
        }
        if ((int) $trip['passengers'] > (int) $vehicle['seats']) {
            throw new ValidationException($vehicle['plate_no'] . ' has ' . (int) $vehicle['seats'] . ' seats for ' . (int) $trip['passengers'] . ' passengers.');
        }
        if ($clash = fleet_clash('vehicle_id', $vehicle['vehicle_id'], $trip['depart_at'], $trip['return_at'], $trip['trip_id'])) {
            throw new ValidationException($vehicle['plate_no'] . ' is on ' . $clash['trip_no'] . ' then.');
        }
        if ($clash = fleet_clash('driver_id', $driverId, $trip['depart_at'], $trip['return_at'], $trip['trip_id'])) {
            throw new ValidationException('The driver is on ' . $clash['trip_no'] . ' then.');
        }
        $availability = wf_check($driverId, $trip['depart_at'], $trip['return_at']);
        if ($availability['block']) {
            throw new ValidationException($availability['block'] . ' Choose another driver.');
        }
        hr_exec(
            "UPDATE fleet_trips SET status = 'Approved', vehicle_id = ?, driver_id = ?, approved_by = ?, approved_at = NOW(), review_note = ? WHERE trip_id = ?",
            [$vehicle['vehicle_id'], $driverId, $userId, mb_substr($note, 0, 255) ?: null, $trip['trip_id']]
        );
        $driver = hr_employee($driverId);
        foreach (array_filter([$trip['requester_user_id'], $driver['user_id'] ?? null]) as $notifyUserId) {
            hr_notify(
                'employee',
                $notifyUserId,
                null,
                'fleet_trips',
                $trip['trip_id'],
                $trip['trip_no'] . ' approved',
                $vehicle['plate_no'] . ' with ' . $driver['full_name'] . ', ' . hr_date($trip['depart_at'], 'M j') . ' ' . date('g:i A', strtotime($trip['depart_at'])) . ' from ' . $trip['pickup'] . '.'
            );
        }
        hr_audit('log2.trip.approve', ['trip_no' => $trip['trip_no'], 'vehicle' => $vehicle['plate_no']]);
        $flashes = [['success', $trip['trip_no'] . ' approved: ' . $vehicle['plate_no'] . ' with ' . $driver['full_name'] . '.']];
        if ($availability['warn']) {
            $flashes[] = ['warning', $availability['warn']];
        }
        return $flashes;
    }

    /** Rejects a requested trip with a note; the requester is told. */
    public function reject(array $trip, string $note, string $userId): void
    {
        if ($trip['status'] !== 'Requested' || $note === '') {
            throw new ValidationException('Write why the trip is rejected.');
        }
        hr_exec("UPDATE fleet_trips SET status = 'Rejected', review_note = ?, approved_by = ?, approved_at = NOW() WHERE trip_id = ?", [mb_substr($note, 0, 255), $userId, $trip['trip_id']]);
        if ($trip['requester_user_id']) {
            hr_notify('employee', $trip['requester_user_id'], null, 'fleet_trips', $trip['trip_id'], $trip['trip_no'] . ' rejected', $note);
        }
    }

    /** Starts an approved trip at an odometer reading ($odometer null: the vehicle's last reading). */
    public function start(array $trip, ?string $odometer): void
    {
        if ($trip['status'] !== 'Approved') {
            throw new ValidationException('Only an approved trip can start.');
        }
        $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$trip['vehicle_id']]);
        $odo = (int) ($odometer ?? (string) $vehicle['odometer']);
        if ($odo < (int) $vehicle['odometer']) {
            throw new ValidationException('The odometer cannot be lower than the last reading (' . number_format((int) $vehicle['odometer']) . ' km).');
        }
        erp_tx(static function () use ($trip, $odo) {
            hr_exec("UPDATE fleet_trips SET status = 'Dispatched', odometer_start = ?, started_at = NOW() WHERE trip_id = ?", [$odo, $trip['trip_id']]);
            hr_exec("UPDATE fleet_vehicles SET status = 'On trip', odometer = ? WHERE vehicle_id = ?", [$odo, $trip['vehicle_id']]);
        });
    }

    /**
     * Finishes a started trip at the final odometer, with the fuel bought on the way ($fuel: liters, amount,
     * station, receipt_no, paid_from); a guest transfer's fee goes on the guest folio. Returns the message.
     */
    public function finish(array $trip, int $odoEnd, array $fuel): string
    {
        if ($trip['status'] !== 'Dispatched') {
            throw new ValidationException('This trip has not started.');
        }
        if ($odoEnd < (int) $trip['odometer_start']) {
            throw new ValidationException('The final odometer must be at least ' . number_format((int) $trip['odometer_start']) . ' km.');
        }
        $charged = erp_tx(static function () use ($trip, $odoEnd, $fuel) {
            hr_exec("UPDATE fleet_trips SET status = 'Completed', odometer_end = ?, completed_at = NOW() WHERE trip_id = ?", [$odoEnd, $trip['trip_id']]);
            hr_exec("UPDATE fleet_vehicles SET status = 'Available', odometer = GREATEST(odometer, ?) WHERE vehicle_id = ?", [$odoEnd, $trip['vehicle_id']]);
            $vehicle = hr_one('SELECT * FROM fleet_vehicles WHERE vehicle_id = ?', [$trip['vehicle_id']]);
            if ($fuel['liters'] > 0) {
                fleet_post_fuel(
                    $vehicle,
                    $trip['trip_id'],
                    date('Y-m-d'),
                    $fuel['liters'],
                    $fuel['amount'],
                    $odoEnd,
                    $fuel['station'],
                    $fuel['receipt_no'],
                    $fuel['paid_from'] ?: '1020',
                    $trip['department_id']
                );
            }
            $charged = false;
            if (hr_configurable_type_behavior('fleet_trip_type', $trip['trip_type']) === 'guest_transfer' && $trip['reservation_id'] && (float) $trip['charge_amount'] > 0) {
                $res = hotel_reservation($trip['reservation_id']);
                if ($res && in_array($res['status'], ['Confirmed', 'Checked in'], true)) {
                    hotel_folio_post(
                        $res,
                        'Transport',
                        'Transfer ' . $trip['trip_no'] . ': ' . $trip['pickup'] . ' → ' . $trip['destination'],
                        (float) $trip['charge_amount'],
                        ['source' => 'fleet_trips', 'source_id' => $trip['trip_id']]
                    );
                    $charged = true;
                }
            }
            return $charged;
        });
        hr_audit('log2.trip.complete', ['trip_no' => $trip['trip_no'], 'km' => $odoEnd - (int) $trip['odometer_start']]);
        return $trip['trip_no'] . ' completed: ' . number_format($odoEnd - (int) $trip['odometer_start']) . ' km.' . ($charged ? ' The transfer fee of ' . hr_money($trip['charge_amount']) . ' is on the guest folio.' : '');
    }

    /** Cancels a trip that has not started. */
    public function cancel(array $trip, string $note): void
    {
        if (!in_array($trip['status'], ['Requested', 'Approved'], true)) {
            throw new ValidationException('Only a trip that has not started can be cancelled.');
        }
        hr_exec("UPDATE fleet_trips SET status = 'Cancelled', review_note = COALESCE(NULLIF(?, ''), review_note) WHERE trip_id = ?", [mb_substr($note, 0, 255), $trip['trip_id']]);
    }

    /** The tabs the user sees, with their counts. */
    public function tabs(array $me, bool $canDispatch): array
    {
        $tabs = [];
        if ($canDispatch) {
            $tabs['queue'] = ['To approve', (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE status = 'Requested'")];
            $tabs['board'] = ['Dispatch board', (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE status IN ('Approved', 'Dispatched')")];
        }
        if (hr_can('trip.drive')) {
            $tabs['driver'] = ['My driving', (int) hr_val("SELECT COUNT(*) FROM fleet_trips WHERE driver_id = ? AND status IN ('Approved', 'Dispatched')", [$me['employee_id'] ?? ''])];
        }
        if (hr_can('trip.request')) {
            $tabs['mine'] = [hr_scope('trip.request') === 'own' ? 'My requests' : 'Requests', null];
        }
        if ($canDispatch) {
            $tabs['all'] = ['All trips', null];
        }
        return $tabs;
    }
}
