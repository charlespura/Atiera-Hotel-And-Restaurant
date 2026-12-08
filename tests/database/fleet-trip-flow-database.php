<?php

/**
 * LOG2 fleet trips with the demo employee, dispatcher and driver: request → approve with a vehicle and a driver
 * (seats, double booking) → start at the odometer → finish with fuel (posted to FIN) → a guest transfer whose fee
 * goes on the guest's CORE1 folio → cancelling only before the trip starts. Everything is rolled back.
 *
 *   ATIERA_DB_TEST=1 php tests/database/fleet-trip-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Log2/log2.php';
require_once APP_ROOT . '/app/Hr3/Staffing/workforce.php';

use Atiera\Log2\Fleet\TripService;

db_test_run('LOG2 fleet trips', static function (): void {
    $since = hr_val('SELECT NOW()');
    $trips = new TripService();
    $day = date('Y-m-d', strtotime('+1 day'));
    $vehicle = hr_one("SELECT * FROM fleet_vehicles WHERE status = 'Available' AND seats BETWEEN 2 AND 20 AND (or_cr_expiry IS NULL OR or_cr_expiry > ?)
                         AND (insurance_expiry IS NULL OR insurance_expiry > ?) ORDER BY seats LIMIT 1", [$day, $day]);
    $driver = hr_one('SELECT d.employee_id FROM fleet_drivers d JOIN employees e ON e.employee_id = d.employee_id JOIN users u ON u.user_id = e.user_id
                       WHERE d.is_active = 1 AND u.username = ?', ['demo.driver']);
    db_check($vehicle && $driver, 'the demo has an available vehicle and the demo driver');
    if (!$vehicle || !$driver) {
        return;
    }
    // Clear the demo's own trips for that vehicle and driver tomorrow (rolled back), so the clash checks below are ours.
    hr_exec("UPDATE fleet_trips SET status = 'Cancelled' WHERE status IN ('Requested', 'Approved') AND DATE(depart_at) = ? AND (vehicle_id = ? OR driver_id = ?)", [$day, $vehicle['vehicle_id'], $driver['employee_id']]);
    $trip = static fn (array $over) => $over + ['trip_type' => 'Staff trip', 'purpose' => 'Test: supplier visit', 'reservation_id' => '', 'po_id' => '', 'depart_date' => $day,
        'depart_time' => '09:00', 'return_date' => $day, 'return_time' => '12:00', 'pickup' => 'Hotel', 'destination' => 'Market', 'passengers' => '2', 'charge_amount' => ''];

    // 1. Requests.
    $employee = db_as('demo.employee');
    db_check(db_refuses(fn () => $trips->request($employee, null, $trip(['depart_date' => date('Y-m-d', strtotime('-1 day'))]), null)), 'no trip in the past');
    db_check(db_refuses(fn () => $trips->request($employee, null, $trip(['return_time' => '08:00']), null)), 'the return must be after the departure');
    db_check(db_refuses(fn () => $trips->request($employee, null, $trip(['destination' => '']), null)), 'a trip needs a destination');
    db_check(db_refuses(fn () => $trips->request($employee, null, $trip(['trip_type' => 'Guest transfer']), null)), 'a guest transfer needs the guest reservation');
    [$tripId, $tripNo] = $trips->request($employee, null, $trip([]), null);
    db_check(fleet_trip($tripId)['status'] === 'Requested' && str_starts_with($tripNo, 'TRP-'), 'the trip waits for the dispatcher');
    [$bigId] = $trips->request($employee, null, $trip(['passengers' => (string) ((int) $vehicle['seats'] + 1), 'depart_time' => '13:00', 'return_time' => '14:00']), null);

    // 2. The dispatcher assigns a vehicle and the driver: seats and double booking are checked.
    $dispatcher = db_as('demo.dispatcher');
    db_check(db_refuses(fn () => $trips->approve(fleet_trip($bigId), $vehicle['vehicle_id'], $driver['employee_id'], '', $dispatcher['user_id'])), 'more passengers than seats is refused');
    $trips->approve(fleet_trip($tripId), $vehicle['vehicle_id'], $driver['employee_id'], '', $dispatcher['user_id']);
    db_check(fleet_trip($tripId)['status'] === 'Approved', 'approved with a vehicle and a driver');
    db_check(db_refuses(fn () => $trips->approve(fleet_trip($tripId), $vehicle['vehicle_id'], $driver['employee_id'], '', $dispatcher['user_id'])), 'an approved trip cannot be approved again');
    [$clashId] = $trips->request($employee, null, $trip(['depart_time' => '10:00', 'return_time' => '11:00']), null);
    db_check(db_refuses(fn () => $trips->approve(fleet_trip($clashId), $vehicle['vehicle_id'], $driver['employee_id'], '', $dispatcher['user_id'])), 'the same vehicle cannot be on two trips at once');
    db_check(db_refuses(fn () => $trips->reject(fleet_trip($clashId), '', $dispatcher['user_id'])), 'a rejection needs a reason');
    $trips->reject(fleet_trip($clashId), 'Vehicle busy', $dispatcher['user_id']);

    // 3. The driver starts and finishes; fuel bought on the way is posted to FIN.
    db_as('demo.driver');
    $odometer = (int) $vehicle['odometer'];
    db_check(db_refuses(fn () => $trips->start(fleet_trip($tripId), (string) ($odometer - 1))), 'the odometer cannot go back');
    $trips->start(fleet_trip($tripId), (string) $odometer);
    db_check(hr_val('SELECT status FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicle['vehicle_id']]) === 'On trip', 'the vehicle is on the trip');
    db_check(db_refuses(fn () => $trips->cancel(fleet_trip($tripId), 'Too late')), 'a started trip cannot be cancelled');
    db_check(db_refuses(fn () => $trips->finish(fleet_trip($tripId), $odometer - 1, ['liters' => 0, 'amount' => 0, 'station' => '', 'receipt_no' => '', 'paid_from' => ''])), 'the final odometer cannot be lower');
    $trips->finish(fleet_trip($tripId), $odometer + 42, ['liters' => 20.0, 'amount' => 1300.0, 'station' => 'Petron', 'receipt_no' => 'OR-9', 'paid_from' => '1020']);
    db_check(fleet_trip($tripId)['status'] === 'Completed', 'the trip is completed');
    $after = hr_one('SELECT status, odometer FROM fleet_vehicles WHERE vehicle_id = ?', [$vehicle['vehicle_id']]);
    db_check($after['status'] === 'Available' && (int) $after['odometer'] === $odometer + 42, 'the vehicle is free again with the new odometer');
    db_check((bool) hr_val('SELECT 1 FROM fin_journal WHERE created_at >= ? AND description LIKE ?', [$since, '%' . $vehicle['plate_no'] . '%']), 'the fuel is posted to FIN');

    // 4. A guest transfer: its fee goes on the guest's folio.
    $res = hr_one("SELECT reservation_id FROM hotel_reservations WHERE status = 'Checked in' ORDER BY arrival LIMIT 1");
    db_check($res !== null, 'the demo has a guest in house');
    if ($res) {
        $employee = db_as('demo.employee');
        [$transferId] = $trips->request($employee, null, $trip(['trip_type' => 'Guest transfer', 'reservation_id' => $res['reservation_id'], 'depart_time' => '15:00', 'return_time' => '16:00']), 800.0);
        db_check((float) fleet_trip($transferId)['charge_amount'] === 800.0, 'the transfer fee is set on the request');
        $dispatcher = db_as('demo.dispatcher');
        $trips->approve(fleet_trip($transferId), $vehicle['vehicle_id'], $driver['employee_id'], '', $dispatcher['user_id']);
        db_as('demo.driver');
        $folioBefore = hotel_folio_balance($res['reservation_id']);
        $trips->start(fleet_trip($transferId), null);
        $trips->finish(fleet_trip($transferId), $odometer + 60, ['liters' => 0, 'amount' => 0, 'station' => '', 'receipt_no' => '', 'paid_from' => '']);
        db_check(abs(hotel_folio_balance($res['reservation_id']) - $folioBefore - 800) < 0.01, 'the transfer fee is on the guest folio');
    }

    // 5. Cancelling before the start.
    $employee = db_as('demo.employee');
    [$cancelId] = $trips->request($employee, null, $trip(['depart_time' => '17:00', 'return_time' => '18:00']), null);
    $trips->cancel(fleet_trip($cancelId), 'Not needed');
    db_check(fleet_trip($cancelId)['status'] === 'Cancelled', 'a requested trip can be cancelled');

    db_check(db_journal_balanced($since), 'every journal entry of the trips balances');
});
