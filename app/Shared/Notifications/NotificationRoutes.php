<?php

namespace App\Shared\Notifications;

use App\Models\User;
use App\Shared\Navigation\PageAccess;
use App\Shared\Settings\NotificationPreferenceService;

/**
 * What each notification type looks like and which page it opens (legacy app/Shared/Notifications/notification-meta.php
 * and hr_notification_targets() / hr_notification_link() in notification-scope.php). The bell, My approvals and the
 * dashboard use the same answer.
 */
final class NotificationRoutes
{
    public function __construct(private PageAccess $pages) {}

    /**
     * Notification type (source table) => [department tag, Lucide icon, colour tone].
     *
     * @return array<string, array{string, string, string}>
     */
    public static function metaMap(): array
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
            'loyalty_members' => ['CORE1 · Loyalty', 'award', 'info'],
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
            'sign_in_help' => ['ATIERA · Helpdesk', 'life-buoy', 'warning'],
        ];
    }

    /**
     * hr_notification_meta(): module tag, department code, icon and tone of a notification type.
     *
     * @return array<string, mixed>
     */
    public static function meta(string $source): array
    {
        [$module, $icon, $tone] = self::metaMap()[strtolower($source)] ?? ['ATIERA', 'bell', 'neutral'];

        return ['module' => $module, 'department' => explode(' · ', $module)[0], 'icon' => $icon, 'tone' => $tone];
    }

    /**
     * hr_notification_departments_sql(): SQL condition and parameters for "the notification's type belongs to one of
     * $departments" (codes of NotificationPreferenceService::DEPARTMENTS). 'ATIERA' matches every type not listed under
     * another department, so a new type still matches it. $column must be a trusted column name.
     *
     * @param  list<string>  $departments
     * @return array{0: string, 1: list<string>}
     */
    public static function departmentsSql(array $departments, string $column = 'source_table'): array
    {
        $departments = array_values(array_intersect(array_keys(NotificationPreferenceService::DEPARTMENTS), $departments));
        if (! $departments) {
            return ['1 = 0', []];
        }
        $listed = [];
        $in = [];
        foreach (self::metaMap() as $source => [$module]) {
            $department = explode(' · ', $module)[0];
            if ($department !== 'ATIERA') {
                $listed[] = $source;
            }
            if ($department !== 'ATIERA' && in_array($department, $departments, true)) {
                $in[] = $source;
            }
        }
        $parts = [];
        $params = [];
        if ($in) {
            $parts[] = "$column IN (".implode(',', array_fill(0, count($in), '?')).')';
            array_push($params, ...$in);
        }
        if (in_array('ATIERA', $departments, true)) {
            $parts[] = "$column NOT IN (".implode(',', array_fill(0, count($listed), '?')).')';
            array_push($params, ...$listed);
        }

        return ['('.implode(' OR ', $parts).')', $params];
    }

    /**
     * hr_notification_targets(): pages a notification can open, in order of preference. $own: the notification is
     * about this person, not work waiting for them.
     *
     * @return list<string>
     */
    public static function targets(string $source, bool $own): array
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
            'loyalty_members' => ['/core1/hotel/loyalty.php'],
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
            'sign_in_help' => ['/shared/helpdesk/sign-in-requests'],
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

    /**
     * hr_notification_link(): the page this notification opens for $user, or null.
     *
     * @param array<string, mixed> $notification
     */
    public function link(User $user, array $notification): ?string
    {
        $own = ($notification['recipient_role'] ?? '') === 'employee'
            && (string) ($notification['recipient_id'] ?? '') === (string) $user->user_id
            && empty($notification['needs_action']);
        $source = strtolower((string) ($notification['source_table'] ?? ''));
        $targets = self::targets($source, $own);
        // A manager-approved void or discount opens the POS sales tab, which lists the day's manager actions.
        $posAction = $source === 'rest_orders' && preg_match('/^(Voided |Discount approved )/', (string) ($notification['title'] ?? '')) === 1;
        if ($posAction) {
            $targets = ['/core2/restaurant/pos.php'];
        }
        foreach ($targets as $path) {
            if ($this->pages->allowed($user, $path)) {
                // Onboarding and competency notifications about one employee open that employee's page.
                $sourceId = (string) ($notification['source_id'] ?? '');
                if (in_array($source, ['onboarding_tasks', 'competency_assessments'], true)
                    && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $sourceId)) {
                    $path .= '?employee='.rawurlencode($sourceId);
                }
                // A diagnostic check-up notification opens that request.
                if (in_array($source, ['diag_requests', 'helpdesk'], true) && preg_match('/^[0-9a-f-]{36}$/i', $sourceId)) {
                    $path .= '?id='.rawurlencode($sourceId);
                }
                // Lost & Found opens the item or the guest inquiry.
                if (in_array($source, ['lost_items', 'lost_inquiries'], true) && preg_match('/^[0-9a-f-]{36}$/i', $sourceId)) {
                    $path .= ($source === 'lost_items' ? '?item=' : '?inquiry=').rawurlencode($sourceId);
                }

                return $posAction ? $path.'?tab=sales' : $path;
            }
        }

        return null;
    }
}
