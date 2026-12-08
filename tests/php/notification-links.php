<?php

// Offline: a bell notification never links to a page the viewer's role cannot open.
require dirname(__DIR__, 2) . '/bootstrap/paths.php';
require dirname(__DIR__, 2) . '/app/Shared/Notifications/notification-scope.php';

$checks = 0;
$check = static function (bool $pass, string $message) use (&$checks): void {
    $checks++;
    if (!$pass) {
        throw new LogicException($message);
    }
};
// $own: about this person; otherwise work waiting for them (needs_action = 1). Every notification is addressed to them.
$link = static fn (string $source, bool $own) => hr_notification_link([
    'source_table' => $source,
    'recipient_role' => 'employee',
    'recipient_id' => 'me',
    'needs_action' => $own ? 0 : 1,
]);

// An employee: own-scope self-service permissions only.
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Employee'], 'permissions' => [
    'leave.view' => 'own', 'leave.request' => 'own', 'attendance.view' => 'own', 'schedule.view' => 'own',
    'timesheet.view' => 'own', 'claims.view' => 'own', 'payslip.view' => 'own', 'learning.course.enroll' => 'own',
    'ess.profile.update' => 'own', 'benefits.enroll' => 'own', 'separation.request' => 'own',
]];
$check($link('employee_leave_balance', true) === '/hr3/leave/leave-balance.php', 'An employee\'s leave balance notification opens their own balance page.');
$check($link('employee_leave_balance', false) === '/hr3/leave/leave-balance.php', 'Without department scope the leave balance link falls back to the own page.');
$check(
    $link('attendance_exceptions', true) === '/hr3/time-attendance/exceptions.php' && $link('attendance_anomalies', true) === '/hr3/time-attendance/exceptions.php',
    'An employee\'s attendance exception (and an old anomaly message) opens Exceptions, which shows only their own.'
);
$check($link('attendance_corrections', true) === null, 'Without the correction permission there is no corrections link.');
$_SESSION['permissions'] += ['attendance.correction.request' => 'own'];
$check($link('attendance_corrections', true) === '/hr3/time-attendance/corrections.php', 'A decided correction opens Corrections.');
$check($link('timesheet_cutoffs', true) === null, 'Employees get no cut-off link.');
$check($link('payslips', true) === '/hr2/ess/payslips.php', 'A payslip notification opens My payslips.');
$check($link('benefit_enrollments', true) === '/hr4/benefits/my-benefits.php', 'Employees without benefits.manage land on My benefits.');
$check($link('separations', true) === '/hr2/ess/resign.php', 'Employees without clearance rights land on their resignation page.');
$check($link('probation_reviews', true) === '/hr2/ess/home.php', 'Regularization news opens Self-Service for employees.');
$check($link('overtime_requests', true) === null, 'Without overtime permissions there is no overtime link.');
$check($link('job_offers', false) === null && $link('payroll_periods', false) === null, 'No link to pages the employee cannot open.');
$check($link('unknown_table', true) === null, 'Unknown sources have no link.');
$check($link('facility_reservations', true) === null && $link('visitors', true) === null, 'Without Administrative permissions there is no booking or visitor link.');
$check($link('purchase_requests', true) === null && $link('fin_vouchers', false) === null && $link('fin_journal', false) === null, 'Without LOG1 or FIN permissions there is no purchasing or payment link.');
$_SESSION['permissions'] += ['maintenance.request' => 'own', 'asset.view' => 'own'];
$check($link('maintenance_orders', true) === '/log1/logistics/assets.php' && $link('assets', true) === '/log1/logistics/assets.php', 'Repair and issued-asset news opens LOG1 Assets for the employee.');

// An HR administrator with all scope.
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Admin', 'Employee'], 'permissions' => [
    'leave.view' => 'all', 'attendance.view' => 'all', 'benefits.manage' => 'all', 'benefits.enroll' => 'own',
    'separation.approve' => 'all', 'payroll.release' => 'all', 'recruitment.offer.approve' => 'all', 'overtime.approve' => 'all',
]];
$check($link('employee_leave_balance', false) === '/hr3/leave/employee-leave-balance.php', 'Leave balance work for HR opens the management page.');
$check($link('employee_leave_balance', true) === '/hr3/leave/leave-balance.php', 'An HR user\'s own balance notification still opens their own page.');
$check($link('attendance_exceptions', false) === '/hr3/time-attendance/exceptions.php', 'HR opens the Exceptions inbox.');
$check($link('benefit_enrollments', true) === '/hr4/benefits/plans.php', 'Benefit administrators land on the plans page to approve.');
$check($link('overtime_requests', true) === '/hr3/overtime/requests.php', 'Overtime notifications open the Overtime page.');
$_SESSION['permissions'] += ['facility.manage' => 'all', 'visitor.manage' => 'all'];
$check($link('facility_reservations', true) === '/adm/administrative/facilities.php' && $link('visitors', true) === '/adm/administrative/visitors.php', 'Booking and visitor notifications open the Administrative pages.');
$check($link('job_offers', true) === '/hr1/applicants/offers.php' && $link('payroll_periods', true) === '/hr4/payroll/periods.php', 'Approvers land on the page where they approve.');

// LOG1 / FIN: each person lands where they act.
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Finance'], 'permissions' => ['disbursement.release' => 'all', 'receivables.manage' => 'all']];
$check($link('fin_vouchers', true) === '/fin/financials/payables.php', 'Payment notifications open FIN Payables for the cashier.');
$_SESSION['permissions'] = ['payables.manage' => 'all'];
$check($link('receiving_reports', true) === '/fin/financials/payables.php', 'The accountant records the invoice for a received delivery.');
$_SESSION['permissions'] = ['inventory.manage' => 'all'];
$check($link('receiving_reports', true) === '/log1/logistics/orders.php' && $link('stock_requests', false) === '/log1/logistics/inventory.php', 'The storekeeper lands on receiving and issuing.');
$_SESSION['permissions'] = ['purchase.request' => 'department', 'purchase.approve' => 'department'];
$_SESSION['department_id'] = 'dept';
$check($link('purchase_requests', false) === '/log1/logistics/requests.php' && $link('purchase_orders', false) === null, 'Department heads open purchase requests, not purchase orders.');

// CORE1 / CORE2 / LOG2
$_SESSION['permissions'] = ['reservation.manage' => 'all', 'trip.request' => 'all'];
$check($link('hotel_reservations', false) === '/core1/hotel/reservations.php' && $link('fleet_trips', true) === '/log2/fleet/trips.php', 'Booking requests open Reservations; trip news opens Trips.');
$check($link('hotel_hk_tasks', true) === null && $link('rest_orders', false) === null, 'The front desk gets no housekeeping or POS links.');
$_SESSION['permissions'] = ['housekeeping.view' => 'own'];
$check($link('hotel_hk_tasks', true) === '/core1/hotel/housekeeping.php', 'A room attendant opens their housekeeping list.');

// HR1 onboarding, HR2 competency and succession: a notification about one employee opens that employee.
$uuid = '0b6f5c1e-2d3a-4b5c-8d9e-0f1a2b3c4d5e';
$_SESSION['permissions'] = ['onboarding.task.view' => 'department', 'competency.assess' => 'department', 'succession.plan.view' => 'department'];
$about = static fn (string $source, string $sourceId) => hr_notification_link(['source_table' => $source, 'source_id' => $sourceId, 'recipient_role' => 'employee', 'recipient_id' => 'me']);
$check($about('onboarding_tasks', $uuid) === '/hr1/onboarding/tasks.php?employee=' . $uuid, 'An onboarding task notification opens that new hire\'s checklist.');
$check($about('onboarding_tasks', 'reminder:2026-12-01:HR4:dept') === '/hr1/onboarding/tasks.php', 'A reminder for several people opens the onboarding list.');
$check($about('competency_assessments', $uuid) === '/hr2/competency/assessments.php?employee=' . $uuid && $about('succession_plans', $uuid) === '/hr2/succession/plans.php', 'Competency and succession notifications open their pages.');
$_SESSION['permissions'] = ['payslip.view' => 'own'];
$check($about('onboarding_tasks', $uuid) === null && $about('succession_plans', $uuid) === null, 'No onboarding or succession link without those permissions.');

// Every notification type has its own department tag, icon and colour; unknown types get the plain bell.
$targets = (new ReflectionFunction('hr_notification_targets'))->getFileName();
preg_match('/function hr_notification_targets.*?default => \[\],/s', file_get_contents($targets), $block);
preg_match_all("/^\s*'([a-z_]+)' =>/m", $block[0], $sources);
$check(count($sources[1]) > 40, 'Found the notification sources.');
foreach ($sources[1] as $source) {
    $meta = hr_notification_meta($source);
    $check($meta['icon'] !== 'bell' && $meta['module'] !== 'ATIERA', "$source has its own icon and department tag.");
    $check(in_array($meta['tone'], ['info', 'success', 'warning', 'danger', 'purple', 'accent', 'neutral'], true), "$source uses a known colour.");
}
$check(hr_notification_meta('LOG1_ignored_case_PURCHASE_REQUESTS')['icon'] === 'bell', 'Unknown sources get the plain bell.');
$check(hr_notification_meta('PURCHASE_REQUESTS')['department'] === 'LOG1', 'Source names are matched without case; the department code feeds the filter.');

// Someone else's notification never counts as "own", whatever its flag says (an HR user who may open both pages).
$_SESSION = ['user_id' => 'me', 'rbac_loaded' => true, 'role_list' => ['Admin', 'Employee'], 'permissions' => ['leave.view' => 'all']];
$check(hr_notification_link(['source_table' => 'employee_leave_balance', 'recipient_role' => 'employee', 'recipient_id' => 'someone-else', 'needs_action' => 0])
    === '/hr3/leave/employee-leave-balance.php', 'Only the addressee\'s own notification opens their own page.');

// Departments: every listed type belongs to a known department; the SQL helper covers "Other" with NOT IN.
// System-wide types labelled "ATIERA · …" (sign-in security) are listed on purpose and stay in "Other".
$departments = hr_notification_departments();
$systemWide = static fn (array $meta): bool => explode(' · ', $meta[0])[0] === 'ATIERA';
foreach (hr_notification_meta_map() as $source => $meta) {
    $check(isset($departments[hr_notification_department($source)]) && ($systemWide($meta) || hr_notification_department($source) !== 'ATIERA'), "$source belongs to a department.");
}
[$sql, $params] = hr_notification_departments_sql(['HR3']);
$check(str_contains($sql, 'source_table IN (') && in_array('leave_requests', $params, true) && !in_array('purchase_requests', $params, true), 'HR3 lists only HR3 types.');
[$sql, $params] = hr_notification_departments_sql(['ATIERA']);
$departmentTypes = count(array_filter(hr_notification_meta_map(), static fn (array $meta): bool => !$systemWide($meta)));
$check(str_contains($sql, 'source_table NOT IN (') && count($params) === $departmentTypes, '"Other" is every type not listed under a department.');
$check(hr_notification_departments_sql(['nonsense'])[0] === '1 = 0', 'Unknown departments match nothing.');

// Bell switches: off for everything hides every department; work still shows (needs_action, in the SQL filter).
$prefs = ['bell' => true, 'email' => true, 'discord' => true, 'departments' => array_fill_keys(array_keys($departments), ['bell' => true, 'email' => true, 'discord' => true])];
$check(app_notification_bell_hidden_departments($prefs) === [], 'Everything on hides nothing.');
$prefs['departments']['LOG1']['bell'] = false;
$check(app_notification_bell_hidden_departments($prefs) === ['LOG1'], 'One department off hides only that department.');
$prefs['bell'] = false;
$check(app_notification_bell_hidden_departments($prefs) === array_keys($departments), 'The bell off for everything hides every department.');

echo $checks . " notification link checks passed.\n";
