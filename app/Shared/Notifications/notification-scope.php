<?php

/**
 * Which notifications the signed-in user may see, open and mark as read: their own. Every notification is
 * personal (recipient_role 'employee', recipient_id = the user). The people who approve or do something are
 * chosen by permission when it is sent (hr_notify_permission() in app/System/hr.php, hr3_notify_approvers()).
 * Old shared "every admin" / "every manager" rows became personal copies (20261206_notification_upgrade.sql).
 *
 * What the bell shows on top of that follows the person's Bell switches (hr_notification_bell_filter()).
 */
require_once dirname(__DIR__, 2) . '/System/rbac.php';
require_once __DIR__ . '/notification-meta.php';
require_once __DIR__ . '/notification-preferences.php';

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
        'leave_requests' => ['/hr3/leave/leave.php', '/hr3/leave/assign-leave.php'],
        'employee_leave_balance' => $own ? ['/hr3/leave/leave-balance.php'] : ['/hr3/leave/employee-leave-balance.php', '/hr3/leave/leave-balance.php'],
        'employee_shift_requests' => ['/hr3/shift/req-shift.php'],
        'employee_schedules' => ['/hr3/shift/assign-shift.php'],
        'claims' => ['/hr3/claims/claims.php', '/hr3/claims/employee-claims-list.php'],
        'timesheet' => ['/hr3/timesheet/timesheet.php'],
        // Attendance exceptions: everyone sees their own scope on the Exceptions page (the old anomaly messages too).
        'attendance_exceptions' => ['/hr3/time-attendance/exceptions.php', '/hr3/time-attendance/time.php'],
        'attendance_anomalies' => ['/hr3/time-attendance/exceptions.php', '/hr3/time-attendance/time.php'],
        'attendance_corrections' => ['/hr3/time-attendance/corrections.php'],
        'timesheet_cutoffs' => ['/hr3/timesheet/cutoff.php', '/hr4/payroll/periods.php'],
        'overtime_requests' => ['/hr3/overtime/requests.php'],
        'ob_requests' => ['/hr3/overtime/official-business.php'],
        'document_requests' => ['/hr2/ess/documents.php'],
        'announcements' => ['/shared/announcements/board.php'],
        'facility_reservations' => ['/adm/administrative/facilities.php'],
        'visitors' => ['/adm/administrative/visitors.php'],
        // LOG1 and FIN
        'purchase_requests' => ['/log1/logistics/requests.php'],
        'purchase_orders' => ['/log1/logistics/orders.php'],
        'stock_requests' => ['/log1/logistics/inventory.php'],
        'maintenance_orders' => ['/log1/logistics/assets.php'],
        'assets' => ['/log1/logistics/assets.php'],
        'receiving_reports' => ['/fin/financials/payables.php', '/log1/logistics/orders.php'],
        'fin_vouchers' => ['/fin/financials/payables.php'],
        'fin_journal' => ['/fin/financials/ledger.php'],
        'hotel_reservations' => ['/core1/hotel/reservations.php'],
        'hotel_hk_tasks' => ['/core1/hotel/housekeeping.php'],
        'lost_items' => ['/core1/hotel/lost-found.php'],
        'lost_inquiries' => ['/core1/hotel/lost-found.php'],
        'hotel_feedback' => ['/core1/hotel/guests.php'],
        'rest_orders' => ['/log1/logistics/inventory.php', '/core2/restaurant/pos.php'],
        'fleet_trips' => ['/log2/fleet/trips.php'],
        'rest_table_bookings' => ['/core2/restaurant/tables.php'],
        'rest_qr_orders' => ['/core2/restaurant/qr.php'],
        'rest_events' => ['/core2/restaurant/banquets.php'],
        'suppliers' => ['/log1/logistics/suppliers.php'],
        'applicant_documents' => ['/hr1/onboarding/requirements.php'],
        'account_security' => ['/shared/user/security.php'],
        'security_alerts' => ['/shared/settings/security-alerts.php'],
        'approval_escalations' => ['/shared/approvals/inbox.php'],
        'approval_delegations' => ['/shared/approvals/inbox.php'],
        'helpdesk' => ['/shared/helpdesk/ticket.php'],
        // HR1 / HR2 / HR4
        'employees' => ['/hr1/onboarding/tasks.php', '/shared/employee/employee.php'],
        'applications' => ['/hr1/applicants/pipeline.php'],
        'interviews' => ['/hr1/applicants/interviews.php'],
        'job_offers' => ['/hr1/applicants/offers.php'],
        'job_requisitions' => ['/hr1/recruitment/requisitions.php'],
        'probation_reviews' => ['/hr1/performance/probation.php', '/hr2/ess/home.php'],
        'appraisals' => ['/hr1/performance/appraisals.php', '/hr1/performance/my-appraisal.php'],
        'my_appraisal' => ['/hr1/performance/my-appraisal.php'],
        'recognitions' => ['/hr1/recognition/wall.php'],
        'courses' => ['/hr2/learning/my-learning.php', '/hr2/learning/courses.php'],
        'training_sessions' => ['/hr2/learning/my-learning.php', '/hr2/ess/home.php'],
        'ess_change_requests' => ['/hr2/ess/profile-requests.php'],
        'employee_job_history' => ['/shared/employee/job-history.php', '/hr2/ess/home.php'],
        'payroll_periods' => ['/hr4/payroll/periods.php'],
        'payslips' => ['/hr2/ess/payslips.php'],
        'employee_bank_changes' => ['/shared/employee/government-ids.php'],
        'employee_loans' => $own ? ['/hr4/loans/my-loans.php'] : ['/hr4/loans/requests.php', '/hr4/loans/my-loans.php'],
        'compensation_adjustments' => ['/hr4/compensation/adjustments.php'],
        'benefit_enrollments' => ['/hr4/benefits/plans.php', '/hr4/benefits/my-benefits.php'],
        'diag_requests' => ['/hr4/diagnostics/requests.php'],
        'separations' => ['/hr4/separation/requests.php', '/hr2/ess/resign.php'],
        'onboarding_tasks' => ['/hr1/onboarding/tasks.php'],
        'competency_assessments' => ['/hr2/competency/assessments.php'],
        'succession_plans' => ['/hr2/succession/plans.php'],
        default => [],
    };
}

/** Whether the signed-in user may open a page: the module page's own permission check, or the page access gate rule. */
function hr_notification_page_allowed(string $path): bool
{
    // HR1/HR2/HR4 pages check these permissions themselves (any one is enough).
    $modulePages = [
        '/hr3/overtime/requests.php' => ['overtime.request', 'overtime.approve'],
        '/hr3/overtime/official-business.php' => ['ob.request', 'ob.approve'],
        '/hr3/time-attendance/corrections.php' => ['attendance.correction.request', 'attendance.correction.approve'],
        '/hr3/timesheet/cutoff.php' => ['timesheet.approve', 'payroll.run'],
        '/adm/administrative/facilities.php' => ['facility.reserve', 'facility.manage'],
        '/adm/administrative/visitors.php' => ['visitor.register', 'visitor.manage'],
        '/log1/logistics/requests.php' => ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order'],
        '/log1/logistics/orders.php' => ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage'],
        '/log1/logistics/inventory.php' => ['inventory.view', 'inventory.request', 'inventory.manage'],
        '/log1/logistics/assets.php' => ['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage'],
        '/fin/financials/payables.php' => ['payables.manage', 'disbursement.approve', 'disbursement.release'],
        '/fin/financials/ledger.php' => ['ledger.view', 'ledger.post'],
        '/shared/settings/security-alerts.php' => ['security.alerts.receive'],
        '/shared/helpdesk/ticket.php' => ['helpdesk.create', 'helpdesk.handle', 'helpdesk.admin'],
        '/core1/hotel/reservations.php' => ['reservation.manage'],
        '/core1/hotel/housekeeping.php' => ['housekeeping.view', 'housekeeping.manage'],
        '/core1/hotel/lost-found.php' => ['lostfound.report', 'lostfound.manage', 'lostfound.dispose'],
        '/core1/hotel/guests.php' => ['guest.manage'],
        '/core2/restaurant/pos.php' => ['pos.use', 'pos.supervise'],
        '/log2/fleet/trips.php' => ['trip.request', 'trip.dispatch', 'trip.drive'],
        '/hr2/ess/documents.php' => ['document.request', 'document.manage'],
        '/hr1/onboarding/tasks.php' => ['onboarding.task.view'],
        '/hr2/competency/assessments.php' => ['competency.assess'],
        '/hr2/succession/plans.php' => ['succession.plan.view'],
        '/hr1/applicants/pipeline.php' => ['recruitment.application.view'],
        '/hr1/applicants/interviews.php' => ['recruitment.interview.schedule', 'recruitment.interview.feedback'],
        '/hr1/applicants/offers.php' => ['recruitment.offer.create', 'recruitment.offer.approve'],
        '/hr1/recruitment/requisitions.php' => ['recruitment.requisition.create', 'recruitment.requisition.approve'],
        '/hr1/performance/probation.php' => ['probation.review.submit', 'probation.review.approve'],
        '/hr1/performance/appraisals.php' => ['performance.review', 'performance.manage'],
        '/hr1/performance/my-appraisal.php' => ['performance.self'],
        '/hr1/recognition/wall.php' => ['recognition.post'],
        '/hr2/learning/my-learning.php' => ['learning.course.enroll'],
        '/hr2/learning/courses.php' => ['learning.course.enroll', 'learning.course.manage'],
        '/hr2/ess/home.php' => ['ess.profile.update'],
        '/hr2/ess/profile-requests.php' => ['ess.profile.update', 'ess.request.approve'],
        '/hr2/ess/payslips.php' => ['payslip.view'],
        '/hr2/ess/resign.php' => ['separation.request'],
        '/shared/employee/job-history.php' => ['employee.view'],
        '/shared/employee/government-ids.php' => ['employee.sensitive.view'],
        '/hr4/payroll/periods.php' => ['payroll.run', 'payroll.approve', 'payroll.release'],
        '/hr4/compensation/adjustments.php' => ['compensation.manage', 'compensation.approve'],
        '/hr4/benefits/plans.php' => ['benefits.manage'],
        '/hr4/benefits/my-benefits.php' => ['benefits.enroll'],
        '/hr4/diagnostics/requests.php' => ['diagnostic.request', 'diagnostic.approve', 'diagnostic.bill'],
        '/hr4/separation/requests.php' => ['separation.clearance.sign', 'separation.approve'],
    ];
    if (isset($modulePages[$path])) {
        foreach ($modulePages[$path] as $permission) {
            if (hr_scope($permission) !== null) {
                return true;
            }
        }
        return false;
    }
    require_once dirname(__DIR__, 2) . '/System/page-access.php';
    $rule = hr_page_access_rules()[ltrim($path, '/')] ?? null;
    if ($rule === null) {
        return true;
    }
    return hr_page_rule_allows($rule);
}

/** The page (path inside the app, e.g. /hr3/leave/leave-balance.php) this notification opens for the signed-in user, or null. */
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
            if (in_array($source, ['diag_requests', 'helpdesk'], true) && preg_match('/^[0-9a-f-]{36}$/i', $sourceId)) {
                $path .= '?id=' . rawurlencode($sourceId);
            }
            // Lost & Found opens the item or the guest inquiry.
            if (in_array($source, ['lost_items', 'lost_inquiries'], true) && preg_match('/^[0-9a-f-]{36}$/i', $sourceId)) {
                $path .= ($source === 'lost_items' ? '?item=' : '?inquiry=') . rawurlencode($sourceId);
            }
            return $path;
        }
    }
    return null;
}
