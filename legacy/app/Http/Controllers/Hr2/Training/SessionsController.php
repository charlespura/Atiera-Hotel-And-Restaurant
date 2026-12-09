<?php

/**
 * HR2 Training sessions (/hr2/training/sessions.php through public/router.php, which signs the user in first): create a session (its
 * ADM room and FIN training budget), add participants (HR3 leave and shifts), mark attendance, complete or
 * cancel. The rules are in app/Hr2/Training/SessionService.php; the page is resources/views/hr2/training/sessions.php.
 */

use Atiera\Exceptions\ValidationException;
use Atiera\Hr2\Training\SessionService;

require_once APP_ROOT . '/app/Hr3/Staffing/workforce.php'; // hr.php + FIN budget helpers + HR3 leave check
hr_require_any('training.session.manage', 'training.attendance.mark');

$me = hr_me();
$canManage = hr_can('training.session.manage');
$training = new SessionService();
$session = hr_in('id') !== '' ? $training->find(hr_in('id')) : null;

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    if ($action === 'create') {
        hr_require('training.session.manage');
        $in = ['estimated_cost' => hr_num('estimated_cost')];
        foreach (['title', 'description', 'trainer', 'location', 'starts_at', 'ends_at', 'capacity', 'facility_id', 'department_id', 'budget_reason'] as $field) {
            $in[$field] = hr_in($field);
        }
        try {
            [$id, $message] = $training->create($me, $in);
        } catch (ValidationException $e) {
            hr_flash('danger', $e->getMessage());
            hr_redirect(hr_self());
        }
        hr_flash('success', $message);
        hr_redirect(hr_self(['id' => $id]));
    }
    if (!$session) {
        hr_redirect(hr_self());
    }
    $self = hr_self(['id' => $session['session_id']]);
    if ($action === 'add_participants') {
        hr_require('training.session.manage');
        foreach ($training->addParticipants($session, array_values(array_filter((array) ($_POST['employees'] ?? []), 'is_string'))) as [$type, $message]) {
            hr_flash($type, $message);
        }
    }
    if ($action === 'remove') {
        hr_require('training.session.manage');
        $training->removeParticipant($session['session_id'], hr_in('employee_id'));
    }
    if ($action === 'attendance') {
        hr_require('training.attendance.mark');
        $training->markAttendance($session['session_id'], (array) ($_POST['attendance'] ?? []));
        hr_flash('success', 'Attendance saved.');
    }
    if (in_array($action, ['complete', 'cancel'], true)) {
        hr_require('training.session.manage');
        $training->close($session, $action);
        hr_flash('success', 'Session ' . ($action === 'complete' ? 'completed. The cost stays committed until Finance records the trainer\'s bill.' : 'cancelled. Its room booking and budget commitment were released.'));
    }
    hr_redirect($self);
}

$participants = $session ? $training->participants($session['session_id']) : [];
$conflicts = $session ? SessionService::shiftConflicts($session, array_column($participants, 'employee_id')) : [];
$sessions = $training->all();

require APP_ROOT . '/resources/views/hr2/training/sessions.php';
