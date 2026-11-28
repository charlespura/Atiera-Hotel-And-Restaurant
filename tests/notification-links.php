<?php
// Offline: a bell notification never links to a page the viewer's role cannot open.
require __DIR__ . '/../bootstrap/paths.php';
require __DIR__ . '/../app/Support/notification_scope.php';

$checks = 0;
$check = static function (bool $pass, string $message) use (&$checks): void {
    $checks++;
    if (!$pass) {
        throw new LogicException($message);
    }
};
$link = static fn (string $source, bool $own) => hr_notification_link([
    'source_table' => $source,
    'recipient_role' => $own ? 'employee' : 'admin',
    'recipient_id' => $own ? 'me' : null,
]);

// An employee: own-scope self-service permissions only.
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Employee'], 'permissions' => [
    'leave.view' => 'own', 'leave.request' => 'own', 'attendance.view' => 'own', 'schedule.view' => 'own',
    'timesheet.view' => 'own', 'claims.view' => 'own', 'payslip.view' => 'own', 'learning.course.enroll' => 'own',
    'ess.profile.update' => 'own', 'benefits.enroll' => 'own', 'separation.request' => 'own',
]];
$check($link('employee_leave_balance', true) === '/leave/leaveBalance.php', 'An employee\'s leave balance notification opens their own balance page.');
$check($link('employee_leave_balance', false) === '/leave/leaveBalance.php', 'Without department scope the leave balance link falls back to the own page.');
$check($link('attendance_anomalies', true) === '/timeAndattendance/time.php', 'An employee\'s anomaly opens their own attendance, not the all-employees anomaly page.');
$check($link('payslips', true) === '/ess/payslips.php', 'A payslip notification opens My payslips.');
$check($link('benefit_enrollments', true) === '/benefits/myBenefits.php', 'Employees without benefits.manage land on My benefits.');
$check($link('separations', true) === '/ess/resign.php', 'Employees without clearance rights land on their resignation page.');
$check($link('probation_reviews', true) === '/ess/home.php', 'Regularization news opens Self-Service for employees.');
$check($link('overtime_requests', true) === null, 'Without overtime permissions there is no overtime link.');
$check($link('job_offers', false) === null && $link('payroll_periods', false) === null, 'No link to pages the employee cannot open.');
$check($link('unknown_table', true) === null, 'Unknown sources have no link.');
$check($link('facility_reservations', true) === null && $link('visitors', true) === null, 'Without Administrative permissions there is no booking or visitor link.');
$check($link('purchase_requests', true) === null && $link('fin_vouchers', false) === null && $link('fin_journal', false) === null, 'Without LOG1 or FIN permissions there is no purchasing or payment link.');
$_SESSION['permissions'] += ['maintenance.request' => 'own', 'asset.view' => 'own'];
$check($link('maintenance_orders', true) === '/logistics/assets.php' && $link('assets', true) === '/logistics/assets.php', 'Repair and issued-asset news opens LOG1 Assets for the employee.');

// An HR administrator with all scope.
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Admin', 'Employee'], 'permissions' => [
    'leave.view' => 'all', 'attendance.view' => 'all', 'benefits.manage' => 'all', 'benefits.enroll' => 'own',
    'separation.approve' => 'all', 'payroll.release' => 'all', 'recruitment.offer.approve' => 'all', 'overtime.approve' => 'all',
]];
$check($link('employee_leave_balance', false) === '/leave/employeeLeaveBalance.php', 'Shared leave balance notifications open the management page for HR.');
$check($link('employee_leave_balance', true) === '/leave/leaveBalance.php', 'An HR user\'s own balance notification still opens their own page.');
$check($link('attendance_anomalies', false) === '/timeAndattendance/timeAnomaly.php', 'HR opens the anomaly report.');
$check($link('benefit_enrollments', true) === '/benefits/plans.php', 'Benefit administrators land on the plans page to approve.');
$check($link('overtime_requests', true) === '/overtime/requests.php', 'Overtime notifications open the Overtime page.');
$_SESSION['permissions'] += ['facility.manage' => 'all', 'visitor.manage' => 'all'];
$check($link('facility_reservations', true) === '/administrative/facilities.php' && $link('visitors', true) === '/administrative/visitors.php', 'Booking and visitor notifications open the Administrative pages.');
$check($link('job_offers', true) === '/applicants/offers.php' && $link('payroll_periods', true) === '/payroll/periods.php', 'Approvers land on the page where they approve.');

// LOG1 / FIN: each person lands where they act.
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Finance'], 'permissions' => ['disbursement.release' => 'all', 'receivables.manage' => 'all']];
$check($link('fin_vouchers', true) === '/financials/payables.php', 'Payment notifications open FIN Payables for the cashier.');
$_SESSION['permissions'] = ['payables.manage' => 'all'];
$check($link('receiving_reports', true) === '/financials/payables.php', 'The accountant records the invoice for a received delivery.');
$_SESSION['permissions'] = ['inventory.manage' => 'all'];
$check($link('receiving_reports', true) === '/logistics/orders.php' && $link('stock_requests', false) === '/logistics/inventory.php', 'The storekeeper lands on receiving and issuing.');
$_SESSION['permissions'] = ['purchase.request' => 'department', 'purchase.approve' => 'department'];
$_SESSION['department_id'] = 'dept';
$check($link('purchase_requests', false) === '/logistics/requests.php' && $link('purchase_orders', false) === null, 'Department heads open purchase requests, not purchase orders.');

// CORE1 / CORE2 / LOG2
$_SESSION['permissions'] = ['reservation.manage' => 'all', 'trip.request' => 'all'];
$check($link('hotel_reservations', false) === '/hotel/reservations.php' && $link('fleet_trips', true) === '/fleet/trips.php', 'Booking requests open Reservations; trip news opens Trips.');
$check($link('hotel_hk_tasks', true) === null && $link('rest_orders', false) === null, 'The front desk gets no housekeeping or POS links.');
$_SESSION['permissions'] = ['housekeeping.view' => 'own'];
$check($link('hotel_hk_tasks', true) === '/hotel/housekeeping.php', 'A room attendant opens their housekeeping list.');

echo $checks . " notification link checks passed.\n";
