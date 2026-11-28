<?php
/**
 * Which bell notifications the signed-in user may see (and mark as read).
 *
 *   everyone        their own notifications (recipient_role 'employee', recipient_id = user)
 *   Manager         + department notifications (recipient_role 'manager', department_id = theirs)
 *   Admin / Super Admin / HR3 Admin
 *                   + shared admin notifications (recipient_role 'admin')
 *
 * HR1/HR2/HR4 events are sent per person to the users whose permissions cover them
 * (hr_notify_permission() in app/Support/hr.php), so they arrive as "own" notifications.
 */
require_once __DIR__ . '/rbac.php';

/** [SQL condition, bind types, params] for notifications visible to the current user. */
function hr_notification_scope(mysqli $mainConn): array
{
    $userId = (string) ($_SESSION['user_id'] ?? '');
    if ($userId === '') {
        return ['1 = 0', '', []];
    }
    $roles = $_SESSION['role_list'] ?? [];
    if (!$roles) {
        $roles = [(string) ($_SESSION['roles'] ?? 'Employee')]; // RBAC not loaded: legacy single role
    }

    // Respect the user's global "in-app notifications" switch for personal notifications.
    $inApp = 1;
    $pref = $mainConn->prepare('SELECT is_in_app_enabled FROM notification_preferences WHERE user_id = ? LIMIT 1');
    if ($pref) {
        $pref->bind_param('s', $userId);
        $pref->execute();
        $row = $pref->get_result()->fetch_assoc();
        if ($row) {
            $inApp = (int) $row['is_in_app_enabled'];
        }
        $pref->close();
    }

    $parts = [];
    $types = '';
    $params = [];
    if ($inApp) {
        $parts[] = "(recipient_role = 'employee' AND recipient_id = ?)";
        $types .= 's';
        $params[] = $userId;
    }
    if (array_intersect(['Super Admin', 'Admin', 'HR3 Admin'], $roles)) {
        $parts[] = "recipient_role = 'admin'";
    }
    if (in_array('Manager', $roles, true)) {
        $departmentId = $_SESSION['department_id'] ?? null;
        if ($departmentId) {
            $parts[] = "(recipient_role = 'manager' AND department_id = ?)";
            $types .= 's';
            $params[] = (string) $departmentId;
        }
    }
    return [$parts ? '(' . implode(' OR ', $parts) . ')' : '1 = 0', $types, $params];
}

/**
 * Pages a notification can open, by source table, in order of preference. The first page the
 * viewer may open is used, so approvers land on the work page and everyone else on their own
 * self-service page. $own: the notification was addressed to this person (not a shared
 * admin/manager notification).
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
        // Reviewers' messages are personal too: the anomaly report for whoever may open it, else their attendance.
        'attendance_anomalies' => ['/timeAndattendance/timeAnomaly.php', '/timeAndattendance/time.php'],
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
        'compensation_adjustments' => ['/compensation/adjustments.php'],
        'benefit_enrollments' => ['/benefits/plans.php', '/benefits/myBenefits.php'],
        'separations' => ['/separation/requests.php', '/ess/resign.php'],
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
        '/administrative/facilities.php' => ['facility.reserve', 'facility.manage'],
        '/administrative/visitors.php' => ['visitor.register', 'visitor.manage'],
        '/logistics/requests.php' => ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order'],
        '/logistics/orders.php' => ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage'],
        '/logistics/inventory.php' => ['inventory.view', 'inventory.request', 'inventory.manage'],
        '/logistics/assets.php' => ['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage'],
        '/financials/payables.php' => ['payables.manage', 'disbursement.approve', 'disbursement.release'],
        '/financials/ledger.php' => ['ledger.view', 'ledger.post'],
        '/hotel/reservations.php' => ['reservation.manage'],
        '/hotel/housekeeping.php' => ['housekeeping.view', 'housekeeping.manage'],
        '/hotel/guests.php' => ['guest.manage'],
        '/restaurant/pos.php' => ['pos.use', 'pos.supervise'],
        '/fleet/trips.php' => ['trip.request', 'trip.dispatch', 'trip.drive'],
        '/ess/documents.php' => ['document.request', 'document.manage'],
        '/onboarding/tasks.php' => ['onboarding.task.view'],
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
        '/payroll/periods.php' => ['payroll.run', 'payroll.approve', 'payroll.release'],
        '/compensation/adjustments.php' => ['compensation.manage', 'compensation.approve'],
        '/benefits/plans.php' => ['benefits.manage'],
        '/benefits/myBenefits.php' => ['benefits.enroll'],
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
    return isset($rule['roles']) ? hr_has_role(...$rule['roles']) : hr_scope_at_least($rule[0], $rule[1]);
}

/** The page (path inside the app, e.g. /leave/leaveBalance.php) this notification opens for the signed-in user, or null. */
function hr_notification_link(array $notification): ?string
{
    $own = ($notification['recipient_role'] ?? '') === 'employee'
        && (string) ($notification['recipient_id'] ?? '') === (string) ($_SESSION['user_id'] ?? '');
    foreach (hr_notification_targets(strtolower((string) ($notification['source_table'] ?? '')), $own) as $path) {
        if (hr_notification_page_allowed($path)) {
            return $path;
        }
    }
    return null;
}
