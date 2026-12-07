<?php

/**
 * ADM Visitor management.
 *   visitor.register: pre-register your own visitors (you are the host); see and cancel them.
 *   visitor.manage:   front desk / Administrative office: today's board, walk-ins for any host,
 *                     check-in (badge, type of ID shown) and check-out, full visitor log.
 * The host is notified when their visitor checks in. Applicants with an on-site interview are
 * pre-registered automatically by HR1 (source = Interview). Only the type of ID is recorded,
 * never the ID number.
 * (/adm/administrative/visitors.php through public/router.php, which signs the user in first.)
 * The rules are in app/Adm/Administrative/VisitorService.php; the page is resources/views/adm/administrative/visitors.php.
 */

use Atiera\Adm\Administrative\VisitorService;
use Atiera\Exceptions\ValidationException;

require_once APP_ROOT . '/app/Support/system/hr.php';
hr_require_any('visitor.register', 'visitor.manage');

$me = hr_me();
$canManage = hr_can('visitor.manage');

$visitors = new VisitorService();

if (hr_is_post()) {
    hr_csrf_check();
    $action = hr_in('action');
    try {
        if ($action === 'register') {
            hr_require('visitor.register');
            hr_flash('success', $visitors->register($me, $canManage, ['visitor_name' => hr_in('visitor_name'), 'purpose' => hr_in('purpose'), 'walk_in' => hr_in('walk_in'),
                'id_type' => hr_in('id_type'), 'expected_at' => hr_in('expected_at'), 'host_employee_id' => hr_in('host_employee_id'), 'company' => hr_in('company'),
                'phone' => hr_in('phone'), 'badge_no' => hr_in('badge_no')]));
        }

        $v = in_array($action, ['check_in', 'check_out', 'cancel'], true) ? $visitors->find(hr_in('visit_id')) : null;
        if ($action === 'cancel') {
            $visitors->cancel($v, $me['employee_id'], $canManage);
            hr_flash('info', 'Visit cancelled.');
        }
        if ($action === 'check_in') {
            hr_require('visitor.manage');
            $visitors->checkIn($v, hr_in('badge_no'), hr_in('id_type'));
            hr_flash('success', $v['visitor_name'] . ' checked in. The host was notified.');
        }
        if ($action === 'check_out') {
            hr_require('visitor.manage');
            $visitors->checkOut($v);
            hr_flash('success', $v['visitor_name'] . ' checked out.');
        }
    } catch (ValidationException $error) {
        hr_flash($error->getCode() === 1 ? 'warning' : 'danger', $error->getMessage());
    }
    hr_redirect(hr_self(array_filter(['date' => hr_in('date')])));
}

$date = hr_date_in('date') ?: date('Y-m-d');
$board = $canManage ? $visitors->board($date) : [];
$inside = count(array_filter($board, static fn ($v) => $v['status'] === 'Inside'));
$mine = $visitors->mine($me['employee_id'] ?? '');
$q = hr_get('q');
$log = $canManage && $q !== '' ? $visitors->search($q) : [];
$hosts = $canManage ? $visitors->hosts() : [];
$time = static fn (?string $t) => $t ? date('g:i A', strtotime($t)) : '—';

require APP_ROOT . '/resources/views/adm/administrative/visitors.php';
