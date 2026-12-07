<?php

/**
 * Which notifications the signed-in user may see, open and mark as read: their own. Every notification is
 * personal (recipient_role 'employee', recipient_id = the user). The people who approve or do something are
 * chosen by permission when it is sent (hr_notify_permission() in app/Support/hr.php, hr3_notify_approvers()).
 * Old shared "every admin" / "every manager" rows became personal copies (20261206_notification_upgrade.sql).
 *
 * What the bell shows on top of that follows the person's Bell switches (hr_notification_bell_filter()).
 */
require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/notification_meta.php';
require_once __DIR__ . '/notification_preferences.php';

/** [SQL condition, bind types, params] for the notifications addressed to the current user. */
function hr_notification_scope(mysqli $mainConn): array
{
    $userId = (string) ($_SESSION['user_id'] ?? '');
    if ($userId === '') {
        return ['1 = 0', '', []];
    }
    return ["(recipient_role = 'employee' AND recipient_id = ?)", 's', [$userId]];
}

/**
 * [SQL condition, bind types, params]: what the bell and the notifications page show of the user's own
 * notifications. Departments the person turned the bell off for are left out, except work waiting for them
 * (needs_action = 1), which always shows. Opening a notification from an email works either way.
 */
function hr_notification_bell_filter(mysqli $mainConn): array
{
    $userId = (string) ($_SESSION['user_id'] ?? '');
    $hidden = $userId === '' ? [] : app_notification_bell_hidden_departments(app_notification_user_preferences($mainConn, $userId));
    if (!$hidden) {
        return ['1 = 1', '', []];
    }
    [$sql, $params] = hr_notification_departments_sql($hidden);
    $work = hr_notification_has_action_column($mainConn) ? 'needs_action = 1 OR ' : '';
    return ["($work NOT $sql)", str_repeat('s', count($params)), $params];
}

/** Whether 20261206_notification_upgrade.sql has added notifications.needs_action (checked once per request). */
function hr_notification_has_action_column(mysqli $mainConn): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $result = $mainConn->query("SHOW COLUMNS FROM notifications LIKE 'needs_action'");
            $has = $result && $result->num_rows > 0;
        } catch (Throwable $error) {
            $has = false;
        }
    }
    return $has;
}

/**
 * Pages a notification can open, by source table, in order of preference. The first page the
 * viewer may open is used, so approvers land on the work page and everyone else on their own
 * self-service page. $own: the notification is about this person, not work waiting for them
 * (needs_action = 0).
 */
function hr_notification_targets(string $source, bool $own): array
{
    return match ($source) {
        // Workforce modules (written by the shared PHP notification service)
        'leave_requests' => ['/leave/leave.php', '/leave/assignLeave.php'],
        'employee_leave_balance' => $own ? ['/leave/leaveBalance.php'] : ['/leave/employeeLeaveBalance.php', '/leave/leaveBalance.php'],
        'employee_shift_requests' => ['/shift/reqShift.php'],
        'employee_schedules' => ['/shift/assignShift.php'],
        'claims' => ['/claims/claims.php', '/claims/employee_claims_list.php'],
        'timesheet' => ['/timesheet/timesheet.php'],
        // Attendance exceptions: everyone sees their own scope on the Exceptions page (the old anomaly messages too).
        'attendance_exceptions' => ['/timeAndattendance/exceptions.php', '/timeAndattendance/time.php'],
        'attendance_anomalies' => ['/timeAndattendance/exceptions.php', '/timeAndattendance/time.php'],
        'attendance_corrections' => ['/timeAndattendance/corrections.php'],
        'timesheet_cutoffs' => ['/timesheet/cutoff.php', '/payroll/periods.php'],
        'overtime_requests' => ['/overtime/requests.php'],
        'ob_requests' => ['/overtime/officialBusiness.php'],
        'document_requests' => ['/ess/documents.php'],
        'announcements' => ['/announcements/board.php'],
        'facility_reservations' => ['/administrative/facilities.php'],
        'visitors' => ['/administrative/visitors.php'],
        // LOG1 and FIN
        'purchase_requests' => ['/logistics/requests.php'],
        'purchase_orders' => ['/logistics/orders.php'],
        'stock_requests' => ['/logistics/inventory.php'],
        'maintenance_orders' => ['/logistics/assets.php'],
        'assets' => ['/logistics/assets.php'],
        'receiving_reports' => ['/financials/payables.php', '/logistics/orders.php'],
        'fin_vouchers' => ['/financials/payables.php'],
        'fin_journal' => ['/financials/ledger.php'],
        'hotel_reservations' => ['/hotel/reservations.php'],
        'hotel_hk_tasks' => ['/hotel/housekeeping.php'],
        'hotel_feedback' => ['/hotel/guests.php'],
        'rest_orders' => ['/logistics/inventory.php', '/restaurant/pos.php'],
        'fleet_trips' => ['/fleet/trips.php'],
        'rest_table_bookings' => ['/restaurant/tables.php'],
        'rest_qr_orders' => ['/restaurant/qr.php'],
        'rest_events' => ['/restaurant/banquets.php'],
        'suppliers' => ['/logistics/suppliers.php'],
        'applicant_documents' => ['/onboarding/requirements.php'],
        'account_security' => ['/user/security.php'],
        'security_alerts' => ['/settings/security_alerts.php'],
        'approval_escalations' => ['/approvals/inbox.php'],
        'approval_delegations' => ['/approvals/inbox.php'],
        // HR1 / HR2 / HR4
        'employees' => ['/onboarding/tasks.php', '/employee/employee.php'],
        'applications' => ['/applicants/pipeline.php'],
        'interviews' => ['/applicants/interviews.php'],
        'job_offers' => ['/applicants/offers.php'],
        'job_requisitions' => ['/recruitment/requisitions.php'],
        'probation_reviews' => ['/performance/probation.php', '/ess/home.php'],
        'appraisals' => ['/performance/appraisals.php', '/performance/myAppraisal.php'],
        'my_appraisal' => ['/performance/myAppraisal.php'],
        'recognitions' => ['/recognition/wall.php'],
        'courses' => ['/learning/myLearning.php', '/learning/courses.php'],
        'training_sessions' => ['/learning/myLearning.php', '/ess/home.php'],
        'ess_change_requests' => ['/ess/profileRequests.php'],
        'employee_job_history' => ['/employee/jobHistory.php', '/ess/home.php'],
        'payroll_periods' => ['/payroll/periods.php'],
        'payslips' => ['/ess/payslips.php'],
        'employee_bank_changes' => ['/employee/governmentIds.php'],
        'employee_loans' => $own ? ['/loans/myLoans.php'] : ['/loans/requests.php', '/loans/myLoans.php'],
        'compensation_adjustments' => ['/compensation/adjustments.php'],
        'benefit_enrollments' => ['/benefits/plans.php', '/benefits/myBenefits.php'],
        'diag_requests' => ['/diagnostics/requests.php'],
        'separations' => ['/separation/requests.php', '/ess/resign.php'],
        'onboarding_tasks' => ['/onboarding/tasks.php'],
        'competency_assessments' => ['/competency/assessments.php'],
        'succession_plans' => ['/succession/plans.php'],
        default => [],
    };
}

/** Whether the signed-in user may open a page: the module page's own permission check, or the page access gate rule. */
function hr_notification_page_allowed(string $path): bool
{
    // HR1/HR2/HR4 pages check these permissions themselves (any one is enough).
    $modulePages = [
        '/overtime/requests.php' => ['overtime.request', 'overtime.approve'],
        '/overtime/officialBusiness.php' => ['ob.request', 'ob.approve'],
        '/timeAndattendance/corrections.php' => ['attendance.correction.request', 'attendance.correction.approve'],
        '/timesheet/cutoff.php' => ['timesheet.approve', 'payroll.run'],
        '/administrative/facilities.php' => ['facility.reserve', 'facility.manage'],
        '/administrative/visitors.php' => ['visitor.register', 'visitor.manage'],
        '/logistics/requests.php' => ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order'],
        '/logistics/orders.php' => ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage'],
        '/logistics/inventory.php' => ['inventory.view', 'inventory.request', 'inventory.manage'],
        '/logistics/assets.php' => ['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage'],
        '/financials/payables.php' => ['payables.manage', 'disbursement.approve', 'disbursement.release'],
        '/financials/ledger.php' => ['ledger.view', 'ledger.post'],
        '/settings/security_alerts.php' => ['security.alerts.receive'],
        '/hotel/reservations.php' => ['reservation.manage'],
        '/hotel/housekeeping.php' => ['housekeeping.view', 'housekeeping.manage'],
        '/hotel/guests.php' => ['guest.manage'],
        '/restaurant/pos.php' => ['pos.use', 'pos.supervise'],
        '/fleet/trips.php' => ['trip.request', 'trip.dispatch', 'trip.drive'],
        '/ess/documents.php' => ['document.request', 'document.manage'],
        '/onboarding/tasks.php' => ['onboarding.task.view'],
        '/competency/assessments.php' => ['competency.assess'],
        '/succession/plans.php' => ['succession.plan.view'],
        '/applicants/pipeline.php' => ['recruitment.application.view'],
        '/applicants/interviews.php' => ['recruitment.interview.schedule', 'recruitment.interview.feedback'],
        '/applicants/offers.php' => ['recruitment.offer.create', 'recruitment.offer.approve'],
        '/recruitment/requisitions.php' => ['recruitment.requisition.create', 'recruitment.requisition.approve'],
        '/performance/probation.php' => ['probation.review.submit', 'probation.review.approve'],
        '/performance/appraisals.php' => ['performance.review', 'performance.manage'],
        '/performance/myAppraisal.php' => ['performance.self'],
        '/recognition/wall.php' => ['recognition.post'],
        '/learning/myLearning.php' => ['learning.course.enroll'],
        '/learning/courses.php' => ['learning.course.enroll', 'learning.course.manage'],
        '/ess/home.php' => ['ess.profile.update'],
        '/ess/profileRequests.php' => ['ess.profile.update', 'ess.request.approve'],
        '/ess/payslips.php' => ['payslip.view'],
        '/ess/resign.php' => ['separation.request'],
        '/employee/jobHistory.php' => ['employee.view'],
        '/employee/governmentIds.php' => ['employee.sensitive.view'],
        '/payroll/periods.php' => ['payroll.run', 'payroll.approve', 'payroll.release'],
        '/compensation/adjustments.php' => ['compensation.manage', 'compensation.approve'],
        '/benefits/plans.php' => ['benefits.manage'],
        '/benefits/myBenefits.php' => ['benefits.enroll'],
        '/diagnostics/requests.php' => ['diagnostic.request', 'diagnostic.approve', 'diagnostic.bill'],
        '/separation/requests.php' => ['separation.clearance.sign', 'separation.approve'],
    ];
    if (isset($modulePages[$path])) {
        foreach ($modulePages[$path] as $permission) {
            if (hr_scope($permission) !== null) {
                return true;
            }
        }
        return false;
    }
    require_once __DIR__ . '/page_access.php';
    $rule = hr_page_access_rules()[ltrim($path, '/')] ?? null;
    if ($rule === null) {
        return true;
    }
    return hr_page_rule_allows($rule);
}

/** The page (path inside the app, e.g. /leave/leaveBalance.php) this notification opens for the signed-in user, or null. */
function hr_notification_link(array $notification): ?string
{
    $own = ($notification['recipient_role'] ?? '') === 'employee'
        && (string) ($notification['recipient_id'] ?? '') === (string) ($_SESSION['user_id'] ?? '')
        && empty($notification['needs_action']);
    $source = strtolower((string) ($notification['source_table'] ?? ''));
    foreach (hr_notification_targets($source, $own) as $path) {
        if (hr_notification_page_allowed($path)) {
            // Onboarding and competency notifications about one employee open that employee's page.
            $sourceId = (string) ($notification['source_id'] ?? '');
            if (in_array($source, ['onboarding_tasks', 'competency_assessments'], true)
                && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $sourceId)) {
                $path .= '?employee=' . rawurlencode($sourceId);
            }
            // A diagnostic check-up notification opens that request.
            if ($source === 'diag_requests' && preg_match('/^[0-9a-f-]{36}$/i', $sourceId)) {
                $path .= '?id=' . rawurlencode($sourceId);
            }
            return $path;
        }
    }
    return null;
}
