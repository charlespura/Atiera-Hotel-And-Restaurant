<?php

/**
 * What each notification type looks like and which department it belongs to.
 * No dependencies on purpose: the shared writer, the older HR3 pages, the email and Discord jobs and the bell
 * all include it, and some of them must not load hr.php or the RBAC helpers.
 */

/** Departments in the order the bell filter, the preferences grid and Notification Management list them. */
function hr_notification_departments(): array
{
    return [
        'HR1' => 'HR1 · Talent Acquisition',
        'HR2' => 'HR2 · Talent Development',
        'Self-Service' => 'Self-Service',
        'HR3' => 'HR3 · Workforce',
        'HR4' => 'HR4 · Compensation and HCM',
        'ADM' => 'ADM · Administrative',
        'Announcements' => 'Announcements',
        'LOG1' => 'LOG1 · Logistics 1',
        'FIN' => 'FIN · Financials',
        'CORE1' => 'CORE1 · Hotel',
        'CORE2' => 'CORE2 · Restaurant',
        'LOG2' => 'LOG2 · Fleet',
        'ATIERA' => 'Other',
    ];
}

/** Notification type (source table) => [department tag, Lucide icon, colour tone]. */
function hr_notification_meta_map(): array
{
    return [
        // HR1 Talent Acquisition
        'job_requisitions' => ['HR1 · Recruitment', 'clipboard-list', 'info'],
        'applications' => ['HR1 · Recruitment', 'user-plus', 'info'],
        'interviews' => ['HR1 · Recruitment', 'messages-square', 'purple'],
        'job_offers' => ['HR1 · Recruitment', 'handshake', 'success'],
        'employees' => ['HR1 · Onboarding', 'users', 'accent'],
        'onboarding_tasks' => ['HR1 · Onboarding', 'list-checks', 'warning'],
        'applicant_documents' => ['HR1 · Onboarding', 'file-check', 'warning'],
        'probation_reviews' => ['HR1 · Performance', 'shield-check', 'purple'],
        'appraisals' => ['HR1 · Performance', 'target', 'purple'],
        'my_appraisal' => ['HR1 · Performance', 'target', 'purple'],
        'recognitions' => ['HR1 · Recognition', 'award', 'success'],
        // HR2 Talent Development
        'competency_assessments' => ['HR2 · Competency', 'gauge', 'info'],
        'courses' => ['HR2 · Learning', 'graduation-cap', 'info'],
        'training_sessions' => ['HR2 · Training', 'presentation', 'info'],
        'succession_plans' => ['HR2 · Succession', 'network', 'purple'],
        'ess_change_requests' => ['Self-Service', 'user-cog', 'accent'],
        'document_requests' => ['Self-Service', 'file-text', 'accent'],
        // HR3 Workforce
        'employee_schedules' => ['HR3 · Schedule', 'calendar-days', 'info'],
        'employee_shift_requests' => ['HR3 · Schedule', 'calendar-clock', 'warning'],
        'leave_requests' => ['HR3 · Leave', 'plane', 'purple'],
        'employee_leave_balance' => ['HR3 · Leave', 'scale', 'accent'],
        'claims' => ['HR3 · Claims', 'receipt', 'purple'],
        'timesheet' => ['HR3 · Timesheets', 'clock', 'success'],
        'attendance_anomalies' => ['HR3 · Attendance', 'triangle-alert', 'danger'],
        'attendance_exceptions' => ['HR3 · Attendance', 'triangle-alert', 'danger'],
        'attendance_corrections' => ['HR3 · Attendance', 'pencil-line', 'warning'],
        'timesheet_cutoffs' => ['HR3 · Timesheets', 'lock', 'success'],
        'overtime_requests' => ['HR3 · Overtime', 'timer', 'warning'],
        'ob_requests' => ['HR3 · Official business', 'briefcase', 'warning'],
        // HR4 Compensation and HCM
        'employee_job_history' => ['HR4 · Employees', 'history', 'accent'],
        'employee_bank_changes' => ['HR4 · Employees', 'landmark', 'warning'],
        'payroll_periods' => ['HR4 · Payroll', 'wallet', 'success'],
        'payslips' => ['HR4 · Payroll', 'banknote', 'success'],
        'employee_loans' => ['HR4 · Loans', 'hand-coins', 'warning'],
        'compensation_adjustments' => ['HR4 · Compensation', 'trending-up', 'success'],
        'benefit_enrollments' => ['HR4 · Benefits', 'heart-pulse', 'danger'],
        'diag_requests' => ['HR4 · Diagnostics', 'stethoscope', 'info'],
        'separations' => ['HR4 · Separation', 'log-out', 'danger'],
        // ADM Administrative
        'facility_reservations' => ['ADM · Facilities', 'building-2', 'accent'],
        'visitors' => ['ADM · Visitors', 'user-check', 'accent'],
        'announcements' => ['Announcements', 'megaphone', 'info'],
        // LOG1 Logistics and FIN Financials
        'purchase_requests' => ['LOG1 · Purchasing', 'shopping-cart', 'warning'],
        'suppliers' => ['LOG1 · Purchasing', 'store', 'warning'],
        'purchase_orders' => ['LOG1 · Purchasing', 'file-check', 'warning'],
        'stock_requests' => ['LOG1 · Inventory', 'package', 'warning'],
        'receiving_reports' => ['LOG1 · Inventory', 'package-check', 'success'],
        'maintenance_orders' => ['LOG1 · Assets', 'wrench', 'danger'],
        'assets' => ['LOG1 · Assets', 'laptop', 'accent'],
        'fin_vouchers' => ['FIN · Payables', 'banknote', 'success'],
        'fin_journal' => ['FIN · Ledger', 'book-open', 'success'],
        // CORE1 Hotel, CORE2 Restaurant, LOG2 Fleet
        'hotel_reservations' => ['CORE1 · Reservations', 'bed-double', 'info'],
        'hotel_hk_tasks' => ['CORE1 · Housekeeping', 'sparkles', 'info'],
        'lost_items' => ['CORE1 · Lost & Found', 'search', 'info'],
        'lost_inquiries' => ['CORE1 · Lost & Found', 'search', 'info'],
        'hotel_feedback' => ['CORE1 · Guests', 'star', 'warning'],
        'rest_orders' => ['CORE2 · Restaurant', 'utensils', 'warning'],
        'rest_table_bookings' => ['CORE2 · Restaurant', 'calendar-check', 'info'],
        'rest_events' => ['CORE2 · Restaurant', 'party-popper', 'info'],
        'rest_qr_orders' => ['CORE2 · Restaurant', 'qr-code', 'warning'],
        'fleet_trips' => ['LOG2 · Fleet', 'car', 'accent'],
        // Sign-in & security (app/System/login-security.php): new sign-ins, 2FA and passkey changes
        'account_security' => ['ATIERA · Security', 'shield-alert', 'danger'],
        'security_alerts' => ['ATIERA · Security', 'shield-alert', 'danger'],
        // My approvals (app/Shared/Approvals/approvals.php): escalations and backup approver changes
        'approval_escalations' => ['ATIERA · Approvals', 'inbox', 'warning'],
        'approval_delegations' => ['ATIERA · Approvals', 'user-check', 'info'],
        // Helpdesk (app/Shared/Helpdesk): requests between departments, SLA warnings and breaches
        'helpdesk' => ['ATIERA · Helpdesk', 'life-buoy', 'info'],
    ];
}

/**
 * How the bell shows a notification: department tag (e.g. "LOG1 · Purchasing"), department code for
 * the filter, Lucide icon and colour tone (info, success, warning, danger, purple, accent, neutral).
 * Decided here, on the server, so every department looks the same in the bell and on the notifications page.
 */
function hr_notification_meta(string $source): array
{
    [$module, $icon, $tone] = hr_notification_meta_map()[strtolower($source)] ?? ['ATIERA', 'bell', 'neutral'];
    return ['module' => $module, 'department' => explode(' · ', $module)[0], 'icon' => $icon, 'tone' => $tone];
}

/** Department code of a notification type: 'HR3', 'LOG1', … or 'ATIERA' for anything not listed. */
function hr_notification_department(string $source): string
{
    return hr_notification_meta($source)['department'];
}

/** The notification types of one department ('ATIERA' has none: it is everything not listed). */
function hr_notification_department_sources(string $department): array
{
    $sources = [];
    foreach (hr_notification_meta_map() as $source => [$module]) {
        if (explode(' · ', $module)[0] === $department) {
            $sources[] = $source;
        }
    }
    return $sources;
}

/**
 * SQL condition (and its string parameters) for "the notification's type belongs to one of $departments".
 * Handles 'ATIERA' (types that are not listed) with NOT IN, so a new type nobody listed yet still matches it.
 * $column must be a trusted column name. Returns ['1 = 0', []] for an empty list.
 */
function hr_notification_departments_sql(array $departments, string $column = 'source_table'): array
{
    $departments = array_values(array_intersect(array_keys(hr_notification_departments()), $departments));
    if (!$departments) {
        return ['1 = 0', []];
    }
    // Types listed under another department; ATIERA's own listed types (account_security) stay in "Other".
    $listed = array_keys(array_filter(hr_notification_meta_map(), static fn ($meta) => explode(' · ', $meta[0])[0] !== 'ATIERA'));
    $in = [];
    foreach ($departments as $department) {
        if ($department !== 'ATIERA') {
            array_push($in, ...hr_notification_department_sources($department));
        }
    }
    $parts = [];
    $params = [];
    if ($in) {
        $parts[] = "$column IN (" . implode(',', array_fill(0, count($in), '?')) . ')';
        array_push($params, ...$in);
    }
    if (in_array('ATIERA', $departments, true)) {
        $parts[] = "$column NOT IN (" . implode(',', array_fill(0, count($listed), '?')) . ')';
        array_push($params, ...$listed);
    }
    return ['(' . implode(' OR ', $parts) . ')', $params];
}
