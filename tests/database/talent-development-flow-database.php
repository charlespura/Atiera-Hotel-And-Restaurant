<?php

/**
 * HR2 with the demo trainer, employee, manager and Administrative officer: a training session (ADM room booking,
 * room size and double booking, FIN training budget committed and released, capacity, attendance), competency
 * ratings (self, then the manager's official rating), and a Self-Service profile change (the employee asks, someone
 * else approves, the record changes). Everything is rolled back.
 *
 *   ATIERA_DB_TEST=1 php tests/database/talent-development-flow-database.php
 */
require_once dirname(__DIR__) . '/support/database-test.php';
require_once APP_ROOT . '/app/Hr3/Staffing/workforce.php';
require_once APP_ROOT . '/app/Shared/User/profile.php';

use Atiera\Fin\Financials\BudgetService;
use Atiera\Hr2\Competency\AssessmentService;
use Atiera\Hr2\Ess\ProfileRequestService;
use Atiera\Hr2\Training\SessionService;

db_test_run('HR2 talent development', static function (): void {
    $sessions = new SessionService();
    $room = hr_one("SELECT * FROM facilities WHERE is_active = 1 AND type = 'Room' AND capacity BETWEEN 5 AND 100 ORDER BY capacity LIMIT 1");
    db_check($room !== null, 'the demo has a training room');
    $day = date('Y-m-d', strtotime('+5 days'));
    hr_exec("UPDATE facility_reservations SET status = 'Cancelled' WHERE facility_id = ? AND DATE(start_at) = ? AND status IN ('Pending', 'Approved')", [$room['facility_id'], $day]);

    // Finance gives the trainer's department room in its training budget (5800).
    $trainer = db_as('demo.trainer');
    db_as('demo.finmanager');
    $year = (int) substr($day, 0, 4);
    $current = (float) hr_val("SELECT amount FROM fin_budgets WHERE fiscal_year = ? AND department_id = ? AND account_code = '5800'", [$year, $trainer['department_id']]);
    (new BudgetService())->save($year, $trainer['department_id'], '5800', $current + 100000, 'test', hr_me()['user_id']);

    // 1. A training session books its room and commits its cost.
    $trainer = db_as('demo.trainer');
    $form = ['title' => 'Test: food safety', 'description' => '', 'trainer' => 'Chef', 'location' => '', 'starts_at' => $day . 'T09:00', 'ends_at' => $day . 'T12:00',
        'capacity' => '2', 'facility_id' => $room['facility_id'], 'estimated_cost' => 2000.0, 'department_id' => '', 'budget_reason' => ''];
    db_check(db_refuses(fn () => $sessions->create($trainer, ['ends_at' => $day . 'T08:00'] + $form)), 'the session must end after it starts');
    db_check(db_refuses(fn () => $sessions->create($trainer, ['capacity' => (string) ((int) $room['capacity'] + 1)] + $form)), 'no more people than the room holds');
    [$sessionId] = $sessions->create($trainer, $form);
    $session = $sessions->find($sessionId);
    db_check(hr_val('SELECT status FROM facility_reservations WHERE reservation_id = ?', [$session['facility_reservation_id']]) === 'Pending', 'the room waits for the Administrative office (ADM)');
    db_check((float) hr_val("SELECT COALESCE(SUM(amount), 0) FROM fin_budget_usage WHERE source = 'training_sessions' AND source_id = ? AND kind = 'Committed'", [$sessionId]) === 2000.0, 'the cost is committed in the training budget (FIN)');

    // The Administrative office approves the room; a second session cannot take it at the same time.
    db_as('demo.adminofficer');
    hr_exec("UPDATE facility_reservations SET status = 'Approved' WHERE reservation_id = ?", [$session['facility_reservation_id']]);
    $trainer = db_as('demo.trainer');
    db_check(db_refuses(fn () => $sessions->create($trainer, ['title' => 'Test: clash', 'starts_at' => $day . 'T10:00', 'ends_at' => $day . 'T11:00'] + $form)), 'a booked room cannot be booked twice');

    // 2. Participants: capacity, then attendance.
    $people = array_column(hr_all("SELECT e.employee_id FROM employees e JOIN users u ON u.user_id = e.user_id WHERE u.username IN ('demo.employee', 'demo.cook', 'demo.server') ORDER BY u.username"), 'employee_id');
    $flashes = $sessions->addParticipants($session, $people);
    db_check(in_array('danger', array_column($flashes, 0), true) && !hr_val('SELECT 1 FROM training_participants WHERE session_id = ?', [$sessionId]), 'three people do not fit a session of two: nobody is added');
    $sessions->addParticipants($session, array_slice($people, 0, 2));
    db_check((int) hr_val('SELECT COUNT(*) FROM training_participants WHERE session_id = ?', [$sessionId]) === 2, 'two participants are added');
    $sessions->markAttendance($sessionId, [$people[0] => 'Present', $people[1] => 'Absent', 'not-in-session' => 'Present']);
    db_check(hr_val('SELECT attendance FROM training_participants WHERE session_id = ? AND employee_id = ?', [$sessionId, $people[0]]) === 'Present', 'attendance is marked');

    // 3. Cancelling releases the room and the budget.
    $sessions->close($sessions->find($sessionId), 'cancel');
    db_check(hr_val('SELECT status FROM facility_reservations WHERE reservation_id = ?', [$session['facility_reservation_id']]) === 'Cancelled', 'cancelling releases the room');
    db_check(!hr_val("SELECT 1 FROM fin_budget_usage WHERE source = 'training_sessions' AND source_id = ?", [$sessionId]), 'cancelling releases the budget');

    // 4. Competencies: the employee rates themselves, the manager gives the official rating.
    $assessments = new AssessmentService();
    $employee = db_as('demo.employee');
    $person = hr_employee($employee['employee_id']);
    $competencies = array_column(hr_all('SELECT competency_id FROM competencies ORDER BY name LIMIT 2'), 'competency_id');
    db_check(count($competencies) === 2, 'the demo has competencies');
    $saved = $assessments->rate($employee['employee_id'], $person, $employee, 'Self', [$competencies[0] => '4', $competencies[1] => '9', 'no-such' => '3'], '');
    db_check($saved === 1, 'only valid ratings (1 to 5, known competency) are saved');
    $manager = db_as('demo.manager');
    $assessments->rate($employee['employee_id'], $person, $manager, 'Manager', [$competencies[0] => '3'], 'Needs practice');
    $latest = $assessments->latest($employee['employee_id']);
    db_check((int) ($latest[$competencies[0]]['self']['level'] ?? 0) === 4 && (int) ($latest[$competencies[0]]['official']['level'] ?? 0) === 3, 'the self and the official rating are both kept');

    // 5. Self-Service: a profile change is approved by someone else and applied.
    $requests = new ProfileRequestService();
    $employee = db_as('demo.employee');
    db_check(profile_request_submit($employee, 'phone', '12345', '')[0] === 'danger', 'a mobile number needs 11 digits');
    db_check(profile_request_submit($employee, 'phone', '09998887777', 'New SIM')[0] === 'success', 'the employee files a change');
    db_check(profile_request_submit($employee, 'phone', '09998887776', '')[0] === 'warning', 'one pending request per detail');
    $requestId = hr_val("SELECT request_id FROM ess_change_requests WHERE employee_id = ? AND field_name = 'phone' AND status = 'Pending'", [$employee['employee_id']]);
    db_check(db_refuses(fn () => $requests->decide($requests->pending($requestId), true, $employee)), 'nobody approves their own change');
    $requests->decide($requests->pending($requestId), true, db_as('demo.manager'));
    db_check(hr_val('SELECT phone FROM employees WHERE employee_id = ?', [$employee['employee_id']]) === '09998887777', 'the approved change is on the employee record');
    db_check(hr_val('SELECT phone FROM user_profiles WHERE user_id = ?', [$employee['user_id']]) === '09998887777', 'and on the account');
});
