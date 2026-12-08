<?php

/**
 * "My approvals": everything waiting for the signed-in person's decision, from every department
 * (/shared/approvals/inbox.php, the dashboard card, the GM dashboard and tools/cron/approval-escalations.php).
 *
 * Each source is one kind of request: the permission that decides it, the notification source table (it gives
 * the department label and the page that opens, app/Shared/Notifications/notification-scope.php) and a query returning
 *   id, employee_id, department_id, requester (user id), who, what, amount, since
 * The inbox only lists and links: the decision is made on the module's own page, with its own rules.
 * Scope follows RBAC (hr_scope_filter): department approvers see their department, company-wide approvers all.
 * Nobody sees their own requests. Backup approvers get the approver's permissions (rbac.php), so the same
 * query shows what they cover.
 */
require_once dirname(__DIR__, 2) . '/System/hr.php';
require_once dirname(__DIR__) . '/Notifications/notification-scope.php';

/** key => [label, permission, notification source, SQL]. */
function approval_sources(): array
{
    $name = "CONCAT(e.first_name, ' ', e.last_name)";
    $emp = 'e.employee_id, e.department_id, e.user_id AS requester, ' . $name . ' AS who';
    return [
        // HR3 workforce
        'leave' => ['Leave requests', 'leave.approve', 'leave_requests',
            "SELECT lr.leave_request_id AS id, $emp, CONCAT(COALESCE(lt.leave_name, 'Leave'), ': ', DATE_FORMAT(lr.start_date, '%b %e'),
                    IF(lr.end_date <> lr.start_date, CONCAT(' – ', DATE_FORMAT(lr.end_date, '%b %e')), ''), ' · ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM lr.total_days)), ' day(s)') AS what,
                    NULL AS amount, lr.created_at AS since
               FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id LEFT JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
              WHERE lr.status = 'Pending'"],
        'overtime' => ['Overtime', 'overtime.approve', 'overtime_requests',
            "SELECT o.request_id AS id, $emp, CONCAT(DATE_FORMAT(o.work_date, '%b %e'), ' · ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM o.hours)), ' h · ', LEFT(o.reason, 80)) AS what,
                    NULL AS amount, o.created_at AS since
               FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.status = 'Pending'"],
        'ob' => ['Official business', 'ob.approve', 'ob_requests',
            "SELECT o.request_id AS id, $emp, CONCAT(DATE_FORMAT(o.work_date, '%b %e'), ' · ', o.destination) AS what, NULL AS amount, o.created_at AS since
               FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.status = 'Pending'"],
        // Claims (app/Hr3/Claims/claims.php): the department manager endorses, then Finance / Admin approves.
        'claims' => ['Claims to endorse', 'claims.approve', 'claims',
            "SELECT c.claim_id AS id, $emp, CONCAT('Claim ', c.reference_id) AS what, c.total_amount AS amount, COALESCE(c.submitted_at, c.created_at) AS since
               FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.status = 'Submitted'"],
        'claims_final' => ['Claims to approve', 'claims.approve', 'claims',
            "SELECT c.claim_id AS id, $emp, CONCAT('Claim ', c.reference_id, IF(c.endorsed_by IS NULL, '', ' · endorsed')) AS what, c.total_amount AS amount,
                    COALESCE(c.endorsed_at, c.submitted_at, c.created_at) AS since, c.endorsed_by AS endorser
               FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.status = 'Endorsed'", ['min_scope' => 'all']],
        'timesheets' => ['Timesheets', 'timesheet.approve', 'timesheet',
            "SELECT t.timesheet_id AS id, $emp, CONCAT('Timesheet ', DATE_FORMAT(t.period_start, '%b %e'), ' · ', ROUND(t.total_hours, 1), ' h') AS what, NULL AS amount, t.created_at AS since
               FROM timesheet t JOIN employees e ON e.user_id = t.user_id WHERE t.status = 'Pending'"],
        // Attendance (app/Hr3/TimeAttendance/exceptions.php): corrections, and exceptions waiting for the manager (their own
        // items, and an employee's item once they explained it) or for HR (company-wide approvers only).
        'attendance_corrections' => ['Attendance corrections', 'attendance.correction.approve', 'attendance_corrections',
            "SELECT c.correction_id AS id, e.employee_id, e.department_id, c.requested_by AS requester, $name AS who,
                    CONCAT(DATE_FORMAT(c.work_date, '%b %e'), ' · ', LEFT(c.reason, 80)) AS what, NULL AS amount, c.created_at AS since
               FROM attendance_corrections c JOIN employees e ON e.employee_id = c.employee_id WHERE c.status = 'Pending'"],
        'attendance_exceptions' => ['Attendance exceptions', 'attendance.correction.approve', 'attendance_exceptions',
            "SELECT x.exception_id AS id, $emp, CONCAT(DATE_FORMAT(x.work_date, '%b %e'), ' · ', x.summary) AS what, NULL AS amount, x.created_at AS since
               FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
              WHERE x.severity <> 'info' AND ((x.owner = 'manager' AND x.status IN ('Open', 'Explained')) OR (x.owner = 'employee' AND x.status = 'Explained'))"],
        'attendance_exceptions_hr' => ['Attendance exceptions for HR', 'attendance.correction.approve', 'attendance_exceptions',
            "SELECT x.exception_id AS id, $emp, CONCAT(DATE_FORMAT(x.work_date, '%b %e'), ' · ', x.summary) AS what, NULL AS amount, x.created_at AS since
               FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
              WHERE x.owner = 'hr' AND x.status IN ('Open', 'Explained')", ['min_scope' => 'all']],
        'shift_requests' => ['Shift requests', 'schedule.manage', 'employee_shift_requests',
            "SELECT r.request_id AS id, $emp, CONCAT('Shift request for ', DATE_FORMAT(r.request_date, '%b %e')) AS what, NULL AS amount, r.created_at AS since
               FROM employee_shift_requests r JOIN employees e ON e.employee_id = r.employee_id JOIN request_statuses s ON s.status_id = r.status_id
              WHERE s.status_name = 'pending' AND (r.peer_status IS NULL OR r.peer_status = 'Accepted')"], // a swap waits for the co-worker first
        // HR1 / HR2
        'requisitions' => ['Manpower requests', 'recruitment.requisition.approve', 'job_requisitions',
            "SELECT q.requisition_id AS id, NULL AS employee_id, q.department_id, q.requested_by AS requester, d.name AS who,
                    CONCAT(q.slots, ' × ', COALESCE(p.title, 'position')) AS what, NULL AS amount, q.created_at AS since
               FROM job_requisitions q LEFT JOIN departments d ON d.department_id = q.department_id LEFT JOIN positions p ON p.position_id = q.position_id
              WHERE q.status = 'Pending'"],
        'offers' => ['Job offers', 'recruitment.offer.approve', 'job_offers',
            "SELECT o.offer_id AS id, NULL AS employee_id, jr.department_id, o.created_by AS requester, CONCAT(ap.first_name, ' ', ap.last_name) AS who,
                    CONCAT('Offer: ', COALESCE(p.title, 'position')) AS what, o.salary_amount AS amount, o.created_at AS since
               FROM job_offers o JOIN applications a ON a.application_id = o.application_id JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
               LEFT JOIN positions p ON p.position_id = o.position_id WHERE o.status = 'Pending Approval'"],
        'probation' => ['Probation reviews', 'probation.review.approve', 'probation_reviews',
            "SELECT r.review_id AS id, $emp, CONCAT('Month-', r.review_month, ' review · ', COALESCE(r.recommendation, '')) AS what, NULL AS amount, r.submitted_at AS since
               FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id WHERE r.status = 'Submitted'"],
        'appraisal_review' => ['Appraisals to rate', 'performance.review', 'appraisals',
            "SELECT a.appraisal_id AS id, $emp, 'Self-review done: rate the appraisal' AS what, NULL AS amount, COALESCE(a.self_submitted_at, a.created_at) AS since
               FROM appraisals a JOIN employees e ON e.employee_id = a.employee_id WHERE a.status = 'Manager review'"],
        'appraisal_approve' => ['Appraisals to approve', 'performance.manage', 'appraisals',
            "SELECT a.appraisal_id AS id, $emp, CONCAT('Rated ', COALESCE(a.overall_rating, '')) AS what, NULL AS amount, a.submitted_at AS since
               FROM appraisals a JOIN employees e ON e.employee_id = a.employee_id WHERE a.status = 'Submitted'"],
        'profile_changes' => ['Profile changes', 'ess.request.approve', 'ess_change_requests',
            "SELECT r.request_id AS id, $emp, CONCAT('Change ', REPLACE(r.field_name, '_', ' ')) AS what, NULL AS amount, r.created_at AS since
               FROM ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.status = 'Pending'"],
        'documents' => ['Document requests', 'document.manage', 'document_requests',
            "SELECT r.request_id AS id, $emp, r.doc_type AS what, NULL AS amount, r.created_at AS since
               FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.status = 'Pending'"],
        // HR4
        'salary' => ['Salary adjustments', 'compensation.approve', 'compensation_adjustments',
            "SELECT c.adjustment_id AS id, e.employee_id, e.department_id, c.requested_by AS requester, $name AS who,
                    CONCAT('From ', FORMAT(c.current_salary, 2), ' to ', FORMAT(c.proposed_salary, 2)) AS what, c.proposed_salary AS amount, c.created_at AS since
               FROM compensation_adjustments c JOIN employees e ON e.employee_id = c.employee_id WHERE c.status = 'Pending'"],
        'benefits' => ['Benefit enrollments', 'benefits.manage', 'benefit_enrollments',
            "SELECT b.enrollment_id AS id, $emp, COALESCE(p.name, 'Benefit plan') AS what, NULL AS amount, b.requested_at AS since
               FROM benefit_enrollments b JOIN employees e ON e.employee_id = b.employee_id LEFT JOIN benefit_plans p ON p.plan_id = b.plan_id WHERE b.status = 'Pending'"],
        'separations' => ['Resignations and separations', 'separation.approve', 'separations',
            "SELECT s.separation_id AS id, $emp, CONCAT(s.type, ' · last day ', DATE_FORMAT(s.last_day, '%b %e, %Y')) AS what, NULL AS amount, s.created_at AS since
               FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE s.status = 'Pending'"],
        'checkups' => ['Check-up schedules', 'diagnostic.approve', 'diag_requests',
            "SELECT r.request_id AS id, $emp, CONCAT(r.ref_no, ' · ', DATE_FORMAT(r.schedule_date, '%b %e')) AS what, NULL AS amount, r.created_at AS since
               FROM diag_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.status = 'For Approval'"],
        'loans' => ['Loans and cash advances', 'loan.approve', 'employee_loans',
            "SELECT l.loan_id AS id, $emp, CONCAT(l.loan_type, ' ', l.loan_no) AS what, l.principal AS amount, l.created_at AS since
               FROM employee_loans l JOIN employees e ON e.employee_id = l.employee_id WHERE l.status = 'Pending'"],
        'payroll' => ['Payroll to approve', 'payroll.approve', 'payroll_periods',
            "SELECT pp.period_id AS id, NULL AS employee_id, NULL AS department_id, pp.computed_by AS requester, 'Payroll' AS who, pp.name AS what,
                    (SELECT SUM(ps.net_pay) FROM payslips ps WHERE ps.period_id = pp.period_id) AS amount, pp.computed_at AS since
               FROM payroll_periods pp WHERE pp.status = 'Computed'"],
        // ADM, LOG1, FIN
        'facilities' => ['Facility reservations', 'facility.manage', 'facility_reservations',
            "SELECT r.reservation_id AS id, $emp, CONCAT(f.name, ' · ', DATE_FORMAT(r.start_at, '%b %e %l:%i %p')) AS what, NULL AS amount, r.created_at AS since
               FROM facility_reservations r JOIN employees e ON e.employee_id = r.employee_id JOIN facilities f ON f.facility_id = r.facility_id WHERE r.status = 'Pending'"],
        'purchase_requests' => ['Purchase requests', 'purchase.approve', 'purchase_requests',
            "SELECT r.pr_id AS id, r.employee_id, r.department_id, r.created_by AS requester, COALESCE(d.name, 'Department') AS who, CONCAT(r.pr_no, ' · ', LEFT(r.purpose, 80)) AS what,
                    r.estimated_total AS amount, r.created_at AS since
               FROM purchase_requests r LEFT JOIN departments d ON d.department_id = r.department_id WHERE r.status = 'Pending'"],
        'budget_checks' => ['Budget checks', 'budget.check', 'purchase_requests',
            "SELECT r.pr_id AS id, NULL AS employee_id, NULL AS department_id, r.created_by AS requester, COALESCE(d.name, 'Department') AS who, CONCAT(r.pr_no, ' · ', LEFT(r.purpose, 80)) AS what,
                    r.estimated_total AS amount, COALESCE(r.manager_at, r.created_at) AS since
               FROM purchase_requests r LEFT JOIN departments d ON d.department_id = r.department_id WHERE r.status = 'Budget check'"],
        'purchase_orders' => ['Purchase orders', 'purchase.po.approve', 'purchase_orders',
            "SELECT o.po_id AS id, NULL AS employee_id, NULL AS department_id, o.created_by AS requester, COALESCE(s.name, 'Supplier') AS who, o.po_no AS what, o.total AS amount, o.created_at AS since
               FROM purchase_orders o LEFT JOIN suppliers s ON s.supplier_id = o.supplier_id WHERE o.status = 'Pending approval'"],
        'stock_requests' => ['Stock requests', 'inventory.manage', 'stock_requests',
            "SELECT r.request_id AS id, NULL AS employee_id, NULL AS department_id, NULL AS requester, COALESCE(d.name, 'Department') AS who, CONCAT(r.request_no, ' · ', LEFT(r.purpose, 80)) AS what,
                    NULL AS amount, r.created_at AS since
               FROM stock_requests r LEFT JOIN departments d ON d.department_id = r.department_id WHERE r.status = 'Pending'"],
        'vouchers' => ['Payments to approve', 'disbursement.approve', 'fin_vouchers',
            "SELECT v.voucher_id AS id, NULL AS employee_id, NULL AS department_id, v.prepared_by AS requester, v.payee_name AS who, CONCAT(v.voucher_no, ' · ', LEFT(v.description, 80)) AS what,
                    v.net_amount AS amount, v.created_at AS since
               FROM fin_vouchers v WHERE v.status = 'Pending approval'"],
        'vouchers_second' => ['Payments to approve (second approval)', 'disbursement.approve', 'fin_vouchers',
            "SELECT v.voucher_id AS id, NULL AS employee_id, NULL AS department_id, v.prepared_by AS requester, v.approved_by AS prior_approver,
                    v.payee_name AS who, CONCAT(v.voucher_no, ' · ', LEFT(v.description, 80)) AS what,
                    v.net_amount AS amount, COALESCE(v.approved_at, v.created_at) AS since
               FROM fin_vouchers v WHERE v.status = 'Pending 2nd approval'", ['second_approver' => true]],
        'releases' => ['Payments to release', 'disbursement.release', 'fin_vouchers',
            "SELECT v.voucher_id AS id, NULL AS employee_id, NULL AS department_id, v.approved_by AS requester, v.payee_name AS who, CONCAT(v.voucher_no, ' · ', LEFT(v.description, 80)) AS what,
                    v.net_amount AS amount, COALESCE(v.approved_at, v.created_at) AS since
               FROM fin_vouchers v WHERE v.status = 'Approved'"],
        'journal' => ['Journal entries to post', 'ledger.approve', 'fin_journal',
            "SELECT j.entry_id AS id, NULL AS employee_id, NULL AS department_id, j.created_by AS requester, 'Manual entry' AS who, CONCAT(j.entry_no, ' · ', LEFT(j.description, 80)) AS what,
                    NULL AS amount, j.created_at AS since
               FROM fin_journal j WHERE j.status = 'Draft'"],
        // CORE1, CORE2, LOG2
        'booking_requests' => ['Room booking requests', 'reservation.manage', 'hotel_reservations',
            "SELECT r.reservation_id AS id, NULL AS employee_id, NULL AS department_id, NULL AS requester, CONCAT(g.first_name, ' ', g.last_name) AS who,
                    CONCAT(r.res_no, ' · ', DATE_FORMAT(r.arrival, '%b %e'), ' – ', DATE_FORMAT(r.departure, '%b %e')) AS what, r.stay_total AS amount, r.created_at AS since
               FROM hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id WHERE r.status = 'Request'"],
        'lost_found_disposals' => ['Lost & Found disposals', 'lostfound.dispose', 'lost_items',
            "SELECT i.item_id AS id, NULL AS employee_id, NULL AS department_id, i.disposal_proposed_by AS requester, i.tag_no AS who,
                    CONCAT(i.category, ' · ', LEFT(i.description, 60), ' · ', COALESCE(i.disposal_reason, '')) AS what, i.cash_amount AS amount, i.disposal_proposed_at AS since
               FROM lost_items i WHERE i.status = 'For disposal'"],
        'table_requests' => ['Table requests', 'table.manage', 'rest_table_bookings',
            "SELECT b.booking_id AS id, NULL AS employee_id, NULL AS department_id, NULL AS requester, b.guest_name AS who,
                    CONCAT(b.booking_no, ' · ', b.party_size, ' guests · ', DATE_FORMAT(b.reserved_at, '%b %e %l:%i %p')) AS what, NULL AS amount, b.created_at AS since
               FROM rest_table_bookings b WHERE b.status = 'Requested'"],
        'trips' => ['Vehicle trips', 'trip.dispatch', 'fleet_trips',
            "SELECT t.trip_id AS id, t.employee_id, t.department_id, t.created_by AS requester, COALESCE(d.name, 'Trip') AS who,
                    CONCAT(t.trip_no, ' · ', t.destination, ' · ', DATE_FORMAT(t.depart_at, '%b %e %l:%i %p')) AS what, NULL AS amount, t.created_at AS since
               FROM fleet_trips t LEFT JOIN departments d ON d.department_id = t.department_id WHERE t.status = 'Requested'"],
        'applicant_documents' => ['Applicant documents', 'onboarding.document.verify', 'applicant_documents',
            "SELECT d.document_id AS id, NULL AS employee_id, jr.department_id, NULL AS requester, CONCAT(ap.first_name, ' ', ap.last_name) AS who,
                    CONCAT(COALESCE(p.title, 'Applicant'), ' · ', d.doc_type) AS what, NULL AS amount, d.updated_at AS since
               FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id JOIN applicants ap ON ap.applicant_id = a.applicant_id
               JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id LEFT JOIN positions p ON p.position_id = jr.position_id
              WHERE d.status = 'Submitted' AND a.stage NOT IN ('Rejected', 'Withdrawn', 'Hired')"],
        'suppliers' => ['Supplier accreditation', 'supplier.manage', 'suppliers',
            "SELECT s.supplier_id AS id, NULL AS employee_id, NULL AS department_id, s.created_by AS requester, s.name AS who,
                    CONCAT(s.code, ' · accreditation') AS what, NULL AS amount, s.created_at AS since
               FROM suppliers s WHERE s.status = 'Pending'"],
        'rest_events' => ['Banquet inquiries', 'banquet.manage', 'rest_events',
            "SELECT r.event_id AS id, NULL AS employee_id, NULL AS department_id, r.created_by AS requester, c.name AS who,
                    CONCAT(r.event_no, ' · ', r.event_name, ' · ', DATE_FORMAT(r.event_date, '%b %e')) AS what, r.total AS amount, r.created_at AS since
               FROM rest_events r JOIN fin_customers c ON c.customer_id = r.customer_id WHERE r.status = 'Inquiry'"],
    ];
}

/**
 * Items waiting for the signed-in person, grouped by source: [key => ['label', 'permission', 'source', 'department',
 * 'link', 'items' => [...]]]. $limit per source; 'count' holds the full number.
 */
function approvals_for_me(int $limit = 50): array
{
    $me = hr_me();
    $groups = [];
    foreach (approval_sources() as $key => $definition) {
        [$label, $permission, $source, $sql] = $definition;
        $options = $definition[4] ?? [];
        if (!hr_can($permission) || (($options['min_scope'] ?? null) === 'all' && hr_scope($permission) !== 'all')) {
            continue;
        }
        [$where, $params] = hr_scope_filter($permission, 'q');
        $base = "FROM ($sql) q WHERE $where AND (q.employee_id IS NULL OR q.employee_id <> ?) AND (q.requester IS NULL OR q.requester <> ?)";
        $args = [...$params, (string) ($me['employee_id'] ?? ''), (string) ($me['user_id'] ?? '')];
        if (!empty($options['second_approver'])) {
            $base .= ' AND (q.prior_approver IS NULL OR q.prior_approver <> ?)';
            $args[] = (string) ($me['user_id'] ?? '');
        }
        if (($options['min_scope'] ?? null) === 'all' && strpos($sql, 'AS endorser') !== false) {
            $base .= ' AND (q.endorser IS NULL OR q.endorser <> ?)'; // whoever endorsed a claim does not give the final approval
            $args[] = (string) ($me['employee_id'] ?? '');
        }
        try {
            $count = (int) hr_val("SELECT COUNT(*) $base", $args);
            if ($count === 0) {
                continue;
            }
            $items = hr_all("SELECT q.* $base ORDER BY q.since LIMIT " . max(1, $limit), $args);
        } catch (Throwable $error) {
            error_log("Approvals: $key skipped: " . $error->getMessage()); // module not installed on this database
            continue;
        }
        $groups[$key] = ['label' => $label, 'permission' => $permission, 'source' => $source, 'count' => $count,
            'department' => hr_notification_meta($source)['department'], 'link' => approvals_link($source), 'items' => $items];
    }
    return $groups;
}

/** The page where this kind of request is decided, for the signed-in person (same choice as the bell). */
function approvals_link(string $source): ?string
{
    // Where the decision buttons are, when that differs from where the bell opens (leave.php is only the menu).
    $decide = [
        'leave_requests' => '/hr3/leave/assign-leave.php',
        'applicant_documents' => '/hr1/onboarding/requirements.php',
        'suppliers' => '/log1/logistics/suppliers.php',
        'rest_events' => '/core2/restaurant/banquets.php',
    ][$source] ?? null;
    if ($source === 'lost_items' && hr_can('lostfound.dispose')) {
        return app_url('/core1/hotel/lost-found.php?tab=disposal');
    }
    if ($decide && hr_notification_page_allowed($decide)) {
        return app_url($decide);
    }
    $path = hr_notification_link(['source_table' => $source, 'recipient_role' => 'employee', 'recipient_id' => $_SESSION['user_id'] ?? '', 'needs_action' => 1]);
    return $path ? app_url($path) : null;
}

/** Whole days an item has waited. */
function approvals_age(?string $since): int
{
    return $since ? max(0, (int) floor((time() - strtotime($since)) / 86400)) : 0;
}

function approvals_escalation_days(): int
{
    $days = (int) (hr_val("SELECT value FROM erp_settings WHERE setting_key = 'approval_escalation_days'") ?? 3);
    return max(1, min(30, $days));
}

/* ----------------------------------------------------------------------------------------------
 * Backup approvers
 * -------------------------------------------------------------------------------------------- */

/** The approval permissions a user holds and their widest scope: [permission => scope]. */
function approvals_permissions_of(string $userId): array
{
    $rows = hr_all("SELECT p.name, rp.scope FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id
                      JOIN permissions p ON p.permission_id = rp.permission_id WHERE ur.user_id = ?", [$userId]);
    $out = [];
    foreach ($rows as $row) {
        if (in_array($row['name'], HR_APPROVAL_PERMISSIONS, true) && $row['scope'] !== 'own'
            && (!isset($out[$row['name']]) || HR_SCOPE_RANK[$row['scope']] > HR_SCOPE_RANK[$out[$row['name']]])) {
            $out[$row['name']] = $row['scope'];
        }
    }
    return $out;
}

/**
 * People an approver may name as backup: active staff in the approver's department (they receive the approver's
 * department approvals), or people who already approve one of the same kinds of request company-wide (HR3 Admin
 * for a manager's leave, for example). Anyone else would receive nothing they could use.
 */
function approvals_backup_choices(string $approverUserId): array
{
    $approver = hr_one('SELECT e.department_id FROM employees e WHERE e.user_id = ?', [$approverUserId]);
    $permissions = array_keys(approvals_permissions_of($approverUserId)) ?: ['-'];
    $marks = implode(', ', array_fill(0, count($permissions), '?'));
    $department = (string) ($approver['department_id'] ?? '');
    return hr_all("SELECT DISTINCT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name, e.department_id = ? AS same_department
                     FROM users u JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
                    WHERE u.is_active = 1 AND e.status IN (1, 2) AND u.user_id <> ?
                      AND (e.department_id = ? OR u.user_id IN (
                            SELECT ur.user_id FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id
                             WHERE rp.scope = 'all' AND p.name IN ($marks)))
                    ORDER BY same_department DESC, name", [$department, $approverUserId, $department, ...$permissions]);
}

/** Why $backup cannot cover for $approver, or null. */
function approvals_backup_error(string $approverUserId, string $backupUserId): ?string
{
    if ($approverUserId === $backupUserId) {
        return 'Choose someone else as your backup.';
    }
    if (!in_array($backupUserId, array_column(approvals_backup_choices($approverUserId), 'user_id'), true)) {
        return 'The backup must be active staff in the same department, or someone who already approves the same kind of requests company-wide.';
    }
    return null;
}

/** All backups, for HR: approver, backup, dates, and whether it is active today. */
function approvals_delegations(): array
{
    return hr_all("SELECT d.*, CONCAT(ea.first_name, ' ', ea.last_name) AS approver_name, da.name AS approver_department, CONCAT(eb.first_name, ' ', eb.last_name) AS backup_name,
                          (SELECT MAX(lr.end_date) FROM leave_requests lr WHERE lr.employee_id = ea.employee_id AND lr.status = 'Approved' AND CURDATE() BETWEEN lr.start_date AND lr.end_date) AS on_leave_until
                     FROM approval_delegations d
                     JOIN employees ea ON ea.user_id = d.approver_user_id LEFT JOIN departments da ON da.department_id = ea.department_id
                     JOIN employees eb ON eb.user_id = d.backup_user_id
                    ORDER BY approver_name");
}

/** Users who approve anything (department or company-wide), for HR's "set a backup" list. */
function approvals_approvers(): array
{
    return hr_all("SELECT DISTINCT u.user_id, CONCAT(e.first_name, ' ', e.last_name) AS name, d.name AS department_name
                     FROM users u JOIN employees e ON e.user_id = u.user_id LEFT JOIN departments d ON d.department_id = e.department_id
                     JOIN user_roles ur ON ur.user_id = u.user_id JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.permission_id = rp.permission_id
                    WHERE u.is_active = 1 AND rp.scope IN ('department', 'all') AND p.name IN ('" . implode("', '", HR_APPROVAL_PERMISSIONS) . "')
                    ORDER BY name");
}
