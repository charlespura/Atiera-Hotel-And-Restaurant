<?php

/**
 * ADM with the demo employee, manager and Administrative officer: facility bookings (future only, room size, never
 * two approved bookings at once, a rejection needs a note, cancelling), visitors (pre-registered by the host, checked
 * in and out by the front desk, the host is told) and records retention (disposed only after the retention date).
 * Everything is rolled back.
 *
 *   ATIERA_DB_TEST=1 php tests/database/administrative-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';

use Atiera\Adm\Administrative\FacilityService;
use Atiera\Adm\Administrative\RecordService;
use Atiera\Adm\Administrative\VisitorService;

db_test_run('ADM administrative', static function (): void {
    $facilities = new FacilityService();
    $room = hr_one("SELECT * FROM facilities WHERE is_active = 1 AND type = 'Room' AND capacity BETWEEN 5 AND 100 ORDER BY capacity LIMIT 1");
    db_check($room !== null, 'the demo has a meeting room');
    $day = date('Y-m-d', strtotime('+6 days'));
    hr_exec("UPDATE facility_reservations SET status = 'Cancelled' WHERE facility_id = ? AND DATE(start_at) = ? AND status IN ('Pending', 'Approved')", [$room['facility_id'], $day]);

    // 1. Bookings: an employee asks, the Administrative office decides.
    $employee = db_as('demo.employee');
    db_check(db_refuses(fn () => $facilities->reserve($employee, false, $room['facility_id'], date('Y-m-d', strtotime('-1 day')), '09:00', '10:00', '4', 'Test')), 'no booking in the past');
    db_check(db_refuses(fn () => $facilities->reserve($employee, false, $room['facility_id'], $day, '10:00', '09:00', '4', 'Test')), 'the end must be after the start');
    db_check(db_refuses(fn () => $facilities->reserve($employee, false, $room['facility_id'], $day, '09:00', '10:00', (string) ((int) $room['capacity'] + 1), 'Test')), 'no more people than the room holds');
    $facilities->reserve($employee, false, $room['facility_id'], $day, '09:00', '11:00', '4', 'Test: team meeting');
    $first = hr_val("SELECT reservation_id FROM facility_reservations WHERE facility_id = ? AND purpose = 'Test: team meeting'", [$room['facility_id']]);
    db_check(hr_val('SELECT status FROM facility_reservations WHERE reservation_id = ?', [$first]) === 'Pending', 'an employee\'s booking waits for approval');
    $manager = db_as('demo.manager');
    $facilities->reserve($manager, false, $room['facility_id'], $day, '10:00', '12:00', '4', 'Test: overlapping');
    $second = hr_val("SELECT reservation_id FROM facility_reservations WHERE facility_id = ? AND purpose = 'Test: overlapping'", [$room['facility_id']]);

    $office = db_as('demo.adminofficer');
    db_check($facilities->review($first, true, '', $office['user_id']) === 'Approved', 'the Administrative office approves the first booking');
    db_check(db_refuses(fn () => $facilities->review($second, true, '', $office['user_id'])), 'an overlapping booking cannot be approved too');
    db_check(db_refuses(fn () => $facilities->review($second, false, '', $office['user_id'])), 'a rejection needs a note');
    db_check($facilities->review($second, false, 'Room taken, try 1 PM', $office['user_id']) === 'Rejected', 'the overlapping booking is rejected with a note');
    $manager = db_as('demo.manager');
    db_check(db_refuses(fn () => $facilities->reserve($manager, false, $room['facility_id'], $day, '10:30', '11:30', '4', 'Test: again')), 'a new booking over an approved one is refused at once');
    db_check(db_refuses(fn () => $facilities->cancel($first, $manager['employee_id'], false)), 'only the requester or the office can cancel a booking');
    $employee = db_as('demo.employee');
    $facilities->cancel($first, $employee['employee_id'], false);
    db_check(hr_val('SELECT status FROM facility_reservations WHERE reservation_id = ?', [$first]) === 'Cancelled', 'the requester cancels their booking');

    // 2. Visitors: the host pre-registers, the front desk checks in and out, the host is told.
    $visitors = new VisitorService();
    $host = db_as('demo.manager');
    $in = static fn (array $over) => $over + ['visitor_name' => 'Test Visitor', 'purpose' => 'Supplier meeting', 'walk_in' => '0', 'id_type' => '',
        'expected_at' => date('Y-m-d\TH:i', strtotime('+2 hours')), 'host_employee_id' => '', 'company' => 'Test Co', 'phone' => '', 'badge_no' => ''];
    db_check(db_refuses(fn () => $visitors->register($host, false, $in(['purpose' => '']))), 'a visit needs a purpose');
    db_check(db_refuses(fn () => $visitors->register($host, false, $in(['expected_at' => date('Y-m-d\TH:i', strtotime('-3 hours'))]))), 'a pre-registration cannot be in the past');
    $visitors->register($host, false, $in([]));
    $visitId = hr_val("SELECT visit_id FROM visitors WHERE visitor_name = 'Test Visitor' AND host_employee_id = ?", [$host['employee_id']]);
    db_check($visitors->find($visitId)['status'] === 'Expected', 'the visitor is expected, with the manager as host');
    db_as('demo.adminofficer');
    db_check(db_refuses(fn () => $visitors->checkOut($visitors->find($visitId))), 'a visitor who is not inside cannot check out');
    $idType = hr_configurable_type_values('visitor_id_type')[0] ?? '';
    $visitors->checkIn($visitors->find($visitId), 'B-07', $idType);
    db_check($visitors->find($visitId)['status'] === 'Inside', 'the front desk checks the visitor in');
    db_check((bool) hr_val("SELECT 1 FROM notifications WHERE source_table = 'visitors' AND source_id = ? AND recipient_id = ?", [$visitId, $host['user_id']]), 'the host is told the visitor arrived');
    db_check(db_refuses(fn () => $visitors->checkIn($visitors->find($visitId), '', '')), 'a visitor cannot check in twice');
    $visitors->checkOut($visitors->find($visitId));
    db_check($visitors->find($visitId)['status'] === 'Left', 'checked out');

    // 3. Records retention: a document is disposed only after its retention date (test documents with no files).
    $records = new RecordService();
    db_as('demo.adminofficer');
    $keep = hr_uuid();
    $due = hr_uuid();
    foreach ([[$keep, date('Y-m-d', strtotime('+1 year'))], [$due, date('Y-m-d', strtotime('-1 day'))]] as [$id, $after]) {
        hr_exec(
            "INSERT INTO records_documents (document_id, title, category, access, retention_years, dispose_after, created_by) VALUES (?, 'Test: old memo', 'Memo', 'All staff', 1, ?, ?)",
            [$id, $after, hr_me()['user_id']]
        );
    }
    db_check(db_refuses(fn () => $records->dispose(hr_one('SELECT * FROM records_documents WHERE document_id = ?', [$keep]))), 'a document is kept until its retention date');
    db_check(in_array($due, array_column($records->dueForDisposal(), 'document_id'), true) && !in_array($keep, array_column($records->dueForDisposal(), 'document_id'), true), 'only documents past retention are listed for disposal');
    $records->dispose(hr_one('SELECT * FROM records_documents WHERE document_id = ?', [$due]));
    db_check(hr_val('SELECT status FROM records_documents WHERE document_id = ?', [$due]) === 'Disposed', 'the register keeps the disposed entry');
    db_check(db_refuses(fn () => $records->dispose(hr_one('SELECT * FROM records_documents WHERE document_id = ?', [$due]))), 'a document cannot be disposed twice');
});
