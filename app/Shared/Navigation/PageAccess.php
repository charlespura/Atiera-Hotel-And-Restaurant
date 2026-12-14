<?php

namespace App\Shared\Navigation;

use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Which pages a person may open (legacy app/System/page-access.php and hr_notification_page_allowed() in
 * app/Shared/Notifications/notification-scope.php). Paths are the old addresses ("/hr3/leave/assign-leave.php"):
 * every one of them still opens, either the legacy page or a 308 to its Laravel page.
 *
 * Only permissions decide; role names are never checked.
 */
final class PageAccess
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    /** Module pages that check these permissions themselves (any one is enough). */
    private const MODULE_PAGES = [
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
        '/shared/helpdesk/sign-in-requests' => ['helpdesk.admin'],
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

    public function __construct(private Access $access) {}

    /** hr_page_access_rules(): page => [permission, minimum scope], ['any' => [...]] or ['admin_menu' => true]. */
    public static function rules(): array
    {
        // (Admin and Super Admin today). Admins-and-managers pages: that, or a department approver.
        $admins = ['user.manage', 'all'];
        $adminsAndManagers = ['admin_menu' => true]; // hr_admin_menu_scope() in rbac.php is 'all' or 'department'

        return [
            // Employee module (HR4 Core HCM): directory for department+ scope, changes for HR admins only
            'shared/employee/employee.php' => ['employee.view', 'department'],
            'shared/employee/view-personal-details.php' => ['employee.view', 'department'],
            'shared/employee/addemployee.php' => ['employee.edit', 'all'],
            'shared/employee/update-employee.php' => ['employee.edit', 'all'],
            'shared/employee/delete-employee.php' => ['employee.edit', 'all'],
            'shared/employee/department-type.php' => ['employee.edit', 'all'],
            'shared/employee/position-type.php' => ['employee.edit', 'all'],

            // Shift & schedule: own calendar and requests for everyone, management for department+
            'hr3/shift/assign-shift.php' => ['schedule.view', 'own'],
            'hr3/shift/req-shift.php' => ['schedule.request', 'own'],
            'hr3/shift/view-shift.php' => ['schedule.manage', 'department'],
            'hr3/shift/no-shift.php' => ['schedule.manage', 'department'],
            'hr3/shift/shift-auto-balance.php' => ['schedule.manage', 'department'],
            'hr3/shift/add-shift.php' => ['schedule.manage', 'department'],
            'hr3/shift/reqType.php' => ['schedule.manage', 'department'],
            'hr3/shift/status-type.php' => ['schedule.manage', 'department'],
            'hr3/shift/holiday.php' => ['schedule.manage', 'department'],
            'hr3/shift/publish.php' => ['schedule.manage', 'department'],

            // Leave: request and own balance for everyone; other people's balances for department+
            'hr3/leave/assign-leave.php' => ['leave.request', 'own'],
            'hr3/leave/leave.php' => ['leave.view', 'own'],
            'hr3/leave/leave-balance.php' => ['leave.view', 'own'],
            'hr3/leave/employee-leave-balance.php' => ['leave.view', 'department'],
            'hr3/leave/leave-type.php' => ['leave.approve', 'department'],
            'hr3/leave/calendar.php' => ['leave.view', 'department'],
            'hr3/leave/blackouts.php' => ['leave.approve', 'all'],

            // Claims: own claims for everyone; budgets and configuration for approvers
            'hr3/claims/view-assign-claim.php' => ['claims.view', 'own'],
            'hr3/claims/claims.php' => ['claims.view', 'own'],
            'hr3/claims/employee-claims-list.php' => ['claims.view', 'own'],
            'hr3/claims/employee-claims-detail.php' => ['claims.view', 'own'], // + per-record check in the page
            'hr3/claims/claims-view.php' => ['claims.approve', 'department'],
            'hr3/claims/eventType.php' => ['claims.approve', 'department'],
            'hr3/claims/expenses-type.php' => ['claims.approve', 'department'],
            'hr3/claims/claims-summary.php' => ['claims.approve', 'department'], // budgets as in claimsView; changes need 'all' (in the file)

            // Timesheet
            'hr3/timesheet/timesheet.php' => ['timesheet.view', 'own'],
            'hr3/timesheet/timesheet-report.php' => ['timesheet.view', 'department'],
            'hr3/timesheet/timesheet15day.php' => ['timesheet.approve', 'department'],
            'hr3/timesheet/dashboard2.php' => ['attendance.view', 'department'],
            'hr3/timesheet/manageAllowedLocation.php' => $admins,

            // Time & attendance: own log and exceptions for everyone (each sees their scope); the absence register and
            // the attendance rules for all scope. Corrections are checked in the page (request or approve).
            'hr3/time-attendance/time.php' => ['attendance.view', 'own'],
            'hr3/time-attendance/exceptions.php' => ['attendance.view', 'own'],
            'hr3/time-attendance/timeAnomaly.php' => ['attendance.view', 'own'],
            'hr3/time-attendance/absence-management.php' => ['attendance.view', 'all'],
            'hr3/time-attendance/rules.php' => ['attendance.correction.approve', 'all'],
            'hr3/time-check/set-office-location.php' => $admins,

            // Settings (same audience as the Settings tab bar)
            'shared/user/pdf-report-password.php' => $adminsAndManagers,
            'shared/settings/notification-management.php' => $adminsAndManagers,
            'shared/settings/email-notification.php' => ['user.manage', 'all'],
            'shared/settings/email-dashboard.php' => ['user.manage', 'all'],
            'shared/settings/system-health.php' => $admins,
            'shared/settings/discord-management-notification.php' => $admins,
            'shared/settings/module-name.php' => $admins,
            'shared/settings/session-timeout.php' => ['system.settings.manage', 'all'],
            'shared/settings/approval-rules.php' => ['system.settings.manage', 'all'],
            'shared/settings/chatbot-review.php' => ['chatbot.review', 'all'],

            // User management (same audience as the User Management tab bar)
            'shared/user/user-profile.php' => $adminsAndManagers,
            'shared/user/user-log.php' => $adminsAndManagers,
            'shared/user/create-user.php' => ['user.invite', 'department'], // managers: own department only (app/Shared/User/user-accounts.php)
            'shared/user/role-type.php' => ['role.assign', 'all'],
        ];
    }

    /**
     * app_page_exists(): a page this app answers, a Laravel page or an old address that redirects to one. The old
     * check read legacy/app/Http/routes.php and the files in legacy/public; every page there is a Laravel route now.
     */
    public function exists(string $path): bool
    {
        $path = ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        if ($path === '') {
            return false;
        }
        try {
            app(Router::class)->getRoutes()->match(Request::create('/'.$path));
        } catch (MethodNotAllowedHttpException) {
            return true; // a form endpoint: the page is there, just not for GET
        } catch (NotFoundHttpException) {
            return false;
        }

        return true;
    }

    /** hr_notification_page_allowed(): the module page's own permission check, or the page access rule. */
    public function allowed(User $user, string $path): bool
    {
        if (isset(self::MODULE_PAGES[$path])) {
            foreach (self::MODULE_PAGES[$path] as $permission) {
                if ($this->access->scope($user, $permission) !== null) {
                    return true;
                }
            }

            return false;
        }
        $rule = self::rules()[ltrim($path, '/')] ?? null;

        return $rule === null || $this->ruleAllows($user, $rule);
    }

    /** dash_link(): $path when the page exists and this person may open it, otherwise null. */
    public function link(User $user, string $path): ?string
    {
        if (! $this->exists($path)) {
            return null;
        }
        if ($this->access->for($user)['permissions'] !== [] && ! $this->allowed($user, (string) strtok($path, '?'))) {
            return null;
        }

        return $path;
    }

    /** hr_page_rule_allows(). */
    public function ruleAllows(User $user, array $rule): bool
    {
        if (! empty($rule['admin_menu'])) {
            return $this->adminMenuScope($user) !== 'own';
        }
        foreach ($rule['any'] ?? [$rule] as [$permission, $minimum]) {
            if ($this->atLeast($user, $permission, $minimum)) {
                return true;
            }
        }

        return false;
    }

    /** hr_admin_menu_scope(): 'all' manages user accounts company-wide, 'department' approves for a department. */
    public function adminMenuScope(User $user): string
    {
        if ($this->atLeast($user, 'user.manage', 'all')) {
            return 'all';
        }

        return $this->hr3Scope($user) === 'department' ? 'department' : 'own';
    }

    /** hr_hr3_scope(): 'all' approves leave AND manages schedules company-wide, 'department' either one for a department, else 'own'. */
    public function hr3Scope(User $user): string
    {
        $leave = $this->viewScope($user, 'leave.approve');
        $schedule = $this->viewScope($user, 'schedule.manage');

        return $leave === 'all' && $schedule === 'all' ? 'all' : ($leave !== 'own' || $schedule !== 'own' ? 'department' : 'own');
    }

    /** hr_scope_at_least(). */
    public function atLeast(User $user, string $permission, string $minimum): bool
    {
        $scope = $this->access->scope($user, $permission);

        return $scope !== null && self::RANK[$scope] >= self::RANK[$minimum];
    }

    /** hr_view_scope(): department scope without a department sees only their own. */
    private function viewScope(User $user, string $permission): string
    {
        $scope = $this->access->scope($user, $permission);
        if ($scope === 'department' && (string) ($this->access->for($user)['department_id'] ?? '') === '') {
            return 'own';
        }

        return $scope ?? 'own';
    }
}
