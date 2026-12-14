<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use App\Hr3\TimeCheck\Hr3Files;
use App\Http\Controllers\Shared\DashboardController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;

/**
 * Main's page frame for the React pages: the sidebar (main's resources/views/layouts/navigation.php), the
 * "Module | Tab" heading and the module tabs (hr_shell_open()), and the phone shortcuts. Shared as the `shell` prop.
 */
final class Shell
{
    public const DASHBOARD = '/shared/dashboard';

    /** Pages that are not React pages: the sidebar opens them with a full page load. */
    private const FULL_LOAD = ['/shared/executive/live-office', '/hr3/time-check/clockin-python.php', '/careers', '/booking'];

    /** main's short names for the phone bottom bar. */
    private const SHORT_NAMES = [
        'Dashboard' => 'Home', 'Announcements' => 'News', 'Employee' => 'Staff', 'Live Office' => 'Office',
        'Time & Attendance' => 'Time', 'Shift & Schedule' => 'Shift', 'Claims & Reimbursement' => 'Claims',
        'Leave Management' => 'Leave', 'Timesheet & Cut-off' => 'Timesheet', 'Purchase Orders' => 'Orders',
        'Documents' => 'Docs', 'General Ledger' => 'Ledger', 'Fuel & Costs' => 'Fuel', 'Audit Trail' => 'Audit',
        'Kitchen Display' => 'Kitchen', 'Menu & Recipes' => 'Menu', 'Banquets & Events' => 'Events',
        'Rooms & Rates' => 'Rooms', 'Guests & Feedback' => 'Guests', 'Documents & Records' => 'Records',
        'Payables & Payments' => 'Payables', 'Financial Reports' => 'Reports', 'Purchase Requests' => 'Requests',
        'Assets & Maintenance' => 'Assets', 'Vehicles & Drivers' => 'Vehicles', 'User Management' => 'Users',
        'Roles & Permissions' => 'Roles', 'Overtime & OB' => 'Overtime',
        'GM Dashboard' => 'GM', 'My Approvals' => 'Approvals', 'Loans & Advances' => 'Loans',
        'Government Remittances' => 'Remittances', 'HR Analytics' => 'HR data', 'Diagnostic Scheduling' => 'Check-ups',
    ];

    /** Page => [heading, module]: the hr_shell_open() call of each page on main. */
    private const PAGES = [
        '/adm/administrative/facilities' => ['Facilities | Bookings', 'adm_facilities'],
        '/adm/administrative/records' => ['Documents & Records | Records', 'adm_records'],
        '/adm/administrative/visitors' => ['Visitors | Visitor log', 'adm_visitors'],
        '/core1/hotel/frontdesk' => ['Front Desk', 'core1_frontdesk'],
        '/core1/hotel/guests' => ['Guests & Feedback', 'core1_guests'],
        '/core1/hotel/housekeeping' => ['Housekeeping', 'core1_housekeeping'],
        '/core1/hotel/lost-found' => ['Lost & Found', 'core1_lostfound'],
        '/core1/hotel/reservations' => ['Reservations', 'core1_reservations'],
        '/core1/hotel/rooms' => ['Rooms & Rates', 'core1_rooms'],
        '/core1/hotel/website' => ['Website', null],
        '/core2/restaurant/banquets' => ['Banquets & Events', 'core2_banquets'],
        '/core2/restaurant/kitchen' => ['Kitchen Display', null],
        '/core2/restaurant/menu' => ['Menu & Recipes', 'core2_menu'],
        '/core2/restaurant/pos' => ['POS', 'core2_pos'],
        '/core2/restaurant/qr' => ['QR Orders', 'core2_qr'],
        '/core2/restaurant/tables' => ['Tables', 'core2_tables'],
        '/fin/financials/budgets' => ['Budgets', null],
        '/fin/financials/ledger' => ['General Ledger', 'fin_ledger'],
        '/fin/financials/payables' => ['Payables & Payments', 'fin_payables'],
        '/fin/financials/receivables' => ['Receivables', 'fin_receivables'],
        '/fin/financials/reports' => ['Financial Reports', 'fin_reports'],
        '/hr1/applicants/application' => ['Applicants', 'applicants'],
        '/hr1/applicants/interviews' => ['Applicants', 'applicants'],
        '/hr1/applicants/offers' => ['Applicants', 'applicants'],
        '/hr1/applicants/pipeline' => ['Applicants', 'applicants'],
        '/hr1/onboarding/requirements' => ['Onboarding', 'onboarding'],
        '/hr1/onboarding/tasks' => ['Onboarding', 'onboarding'],
        '/hr1/onboarding/templates' => ['Onboarding', 'onboarding'],
        '/hr1/performance/appraisals' => ['Performance Appraisals', 'performance'],
        '/hr1/performance/my-appraisal' => ['My Appraisal', 'performance'],
        '/hr1/performance/probation' => ['Probation Reviews', 'performance'],
        '/hr1/recognition/wall' => ['Recognition', 'recognition'],
        '/hr1/recruitment/postings' => ['Recruitment', 'recruitment'],
        '/hr1/recruitment/requisitions' => ['Recruitment', 'recruitment'],
        '/hr2/competency/assessments' => ['Competencies', 'competency'],
        '/hr2/competency/library' => ['Competencies', 'competency'],
        '/hr2/ess/documents' => ['Self-Service', 'ess'],
        '/hr2/ess/home' => ['Self-Service', 'ess'],
        '/hr2/ess/profile-requests' => ['Self-Service', 'ess'],
        '/hr2/ess/resign' => ['Self-Service', 'ess'],
        '/hr2/learning/course' => ['Learning (LMS)', 'learning'],
        '/hr2/learning/courses' => ['Learning (LMS)', 'learning'],
        '/hr2/learning/my-learning' => ['Learning (LMS)', 'learning'],
        '/hr2/succession/plans' => ['Succession', 'succession'],
        '/hr2/training/sessions' => ['Training', 'training'],
        '/hr3/claims/claims' => ['Claims and reimbursement', 'claims'],
        '/hr3/claims/claims-view' => ['Claims and reimbursement', 'claims'],
        '/hr3/claims/employee-claims-detail' => ['Claims and reimbursement', 'claims'],
        '/hr3/claims/employee-claims-list' => ['Claims and reimbursement', 'claims'],
        '/hr3/claims/expenses-type' => ['Claims and reimbursement', 'claims'],
        '/hr3/claims/view-assign-claim' => ['Claims and reimbursement', 'claims'],
        '/hr3/leave/assign-leave' => ['Leave management', 'leave'],
        '/hr3/leave/blackouts' => ['Leave management', 'leave'],
        '/hr3/leave/calendar' => ['Leave management', 'leave'],
        '/hr3/leave/employee-leave-balance' => ['Leave management', 'leave'],
        '/hr3/leave/leave-balance' => ['Leave management', 'leave'],
        '/hr3/leave/leave-type' => ['Leave management', 'leave'],
        '/hr3/overtime/official-business' => ['Overtime & OB', 'overtime'],
        '/hr3/overtime/requests' => ['Overtime', 'overtime'],
        '/hr3/shift/add-shift' => ['Shift and schedule', 'shift'],
        '/hr3/shift/assign-shift' => ['Shift and schedule', 'shift'],
        '/hr3/shift/holiday' => ['Shift and schedule', 'shift'],
        '/hr3/shift/no-shift' => ['Shift and schedule', 'shift'],
        '/hr3/shift/pdfreport' => ['Shift and schedule', 'shift'],
        '/hr3/shift/publish' => ['Shift & Schedule | Publish roster', 'shift'],
        '/hr3/shift/req-shift' => ['Shift and schedule', 'shift'],
        '/hr3/shift/shift-auto-balance' => ['Shift and schedule', 'shift'],
        '/hr3/shift/status-type' => ['Shift and schedule', 'shift'],
        '/hr3/shift/view-shift' => ['Shift and schedule', 'shift'],
        '/hr3/staffing/planner' => ['Shift & Schedule | Staffing planner', 'shift'],
        '/hr3/time-attendance/absence-management' => ['Time and attendance', 'attendance'],
        '/hr3/time-attendance/corrections' => ['Time & Attendance | Corrections', 'attendance'],
        '/hr3/time-attendance/exceptions' => ['Time & Attendance | Exceptions', 'attendance'],
        '/hr3/time-attendance/rules' => ['Time & Attendance | Attendance rules', 'attendance'],
        '/hr3/time-attendance/time' => ['Time and attendance', 'attendance'],
        '/hr3/time-check/set-office-location' => ['Time and attendance', 'attendance'],
        '/hr3/timesheet/cutoff' => ['Timesheet | Close the cut-off', 'timesheet'],
        self::DASHBOARD => ['Dashboard', null],
        '/hr3/timesheet/timesheet' => ['Timesheet', 'timesheet'],
        '/hr3/timesheet/timesheet-report' => ['Timesheet', 'timesheet'],
        '/hr3/timesheet/timesheet15day' => ['Timesheet', 'timesheet'],
        '/hr4/analytics/overview' => ['HR Analytics', 'analytics'],
        '/hr4/benefits/my-benefits' => ['Self-Service', 'ess'],
        '/hr4/benefits/plans' => ['Benefits', 'benefits'],
        '/hr4/benefits/types' => ['Benefits', 'benefits'],
        '/hr4/compensation/adjustments' => ['Compensation', 'compensation'],
        '/hr4/compensation/grades' => ['Compensation', 'compensation'],
        '/hr4/diagnostics/new' => ['Digital Diagnostic Scheduling', 'diagnostics'],
        '/hr4/diagnostics/reports' => ['Digital Diagnostic Scheduling', 'diagnostics'],
        '/hr4/diagnostics/requests' => ['Digital Diagnostic Scheduling', 'diagnostics'],
        '/hr4/diagnostics/setup' => ['Digital Diagnostic Scheduling', 'diagnostics'],
        '/hr4/loans/my-loans' => ['My loans and cash advances', 'ess'],
        '/hr4/loans/requests' => ['Loans and cash advances', 'loans'],
        '/hr4/loans/types' => ['Loans and cash advances', 'loans'],
        '/hr4/payroll/contributions' => ['Payroll', 'payroll'],
        '/hr4/payroll/periods' => ['Payroll', 'payroll'],
        '/hr4/payroll/service-charge' => ['Payroll', 'payroll'],
        '/hr4/separation/requests' => ['Separation', 'separation'],
        '/hr4/separation/types' => ['Separation', 'separation'],
        '/log1/logistics/assets' => ['Assets & Maintenance', 'log1_assets'],
        '/log1/logistics/documents' => ['Logistics Documents', null],
        '/log1/logistics/inventory' => ['Inventory', 'log1_inventory'],
        '/log1/logistics/orders' => ['Purchase Orders', 'log1_orders'],
        '/log1/logistics/requests' => ['Purchase Requests', 'log1_requests'],
        '/log1/logistics/suppliers' => ['Suppliers', 'logistics'],
        '/log2/fleet/costs' => ['Fuel & Costs', 'log2_costs'],
        '/log2/fleet/vehicles' => ['Vehicles & Drivers', 'log2_vehicles'],
        '/shared/announcements/board' => ['Announcements', 'announcements'],
        '/shared/approvals/inbox' => ['My approvals', null],
        '/shared/employee/addemployee' => ['Employee | Add Employee', 'employee'],
        '/shared/employee/contract-type' => ['Employment Types', 'employee'],
        '/shared/employee/department-type' => ['Department Types', 'employee'],
        '/shared/employee/employee' => ['Employee', 'employee'],
        '/shared/employee/position-type' => ['Position Types', 'employee'],
        '/shared/executive/dashboard' => ['GM dashboard', null],
        '/shared/executive/live-office' => ['Live Office', null],
        '/shared/helpdesk/admin' => ['Helpdesk | Categories and SLA', 'shared_helpdesk'],
        '/shared/helpdesk/dashboard' => ['Helpdesk | Dashboard', 'shared_helpdesk'],
        '/shared/helpdesk/my-tickets' => ['Helpdesk | My requests', 'shared_helpdesk'],
        '/shared/helpdesk/new' => ['Helpdesk | New request', 'shared_helpdesk'],
        '/shared/helpdesk/queue' => ['Helpdesk | Department queue', 'shared_helpdesk'],
        '/shared/helpdesk/sign-in-requests' => ['Helpdesk | Sign-in requests', 'shared_helpdesk'],
        '/shared/helpdesk/ticket' => ['Helpdesk', 'shared_helpdesk'],
        '/shared/rbac/assignments' => ['Roles & Permissions', 'rbac'],
        '/shared/rbac/audit-trail' => ['Roles & Permissions', 'rbac'],
        '/shared/rbac/matrix' => ['Roles & Permissions', 'rbac'],
        '/shared/rbac/roles' => ['Roles & Permissions', 'rbac'],
        '/shared/settings/approval-rules' => ['Approval limits', 'settings'],
        '/shared/settings/chatbot-review' => ['Settings | ATIERAbot Review', 'settings'],
        '/shared/settings/configurable-types' => ['Configurable Types', 'settings'],
        '/shared/settings/email-dashboard' => ['Settings | Email Dashboard', 'settings'],
        '/shared/settings/system-status' => ['Settings | System status', 'settings'],
        '/shared/settings/notification-management' => ['Settings | Notification Management', 'settings'],
        '/shared/settings/notification-preferences' => ['Settings | Notification Preferences', 'settings'],
        '/shared/settings/security-alerts' => ['Security alerts', 'settings'],
        '/shared/settings/session-timeout' => ['Settings | Session Timeout', 'settings'],
        '/shared/settings/view-notification' => ['Settings | Notifications', 'settings'],
        '/shared/user/change-password' => ['Change Password', 'users'],
        '/shared/user/create-user' => ['Create account', 'users'],
        '/shared/user/pdf-report-password' => ['Settings | Export Protection', 'settings'],
        '/shared/user/profile' => ['User Management | Profile', 'users'],
        '/shared/user/role-type' => ['User Management | Role Types', 'users'],
        '/shared/user/security' => ['Sign-in & security', null],
        '/shared/user/setting' => ['Settings', 'settings'],
        '/shared/user/user-log' => ['User Management | Login Logs', 'users'],
        '/shared/user/user-profile' => ['User Management | Profile', 'users'],
        // Pages main did not have.
        '/shared/settings/email-notification' => ['Settings | Email settings', 'settings'],
        '/shared/settings/system-health' => ['Settings | Monitoring & maintenance', 'settings'],
        '/shared/settings/discord-management-notification' => ['Settings | Discord', 'settings'],
        '/shared/user/quick-signin' => ['Approve a sign-in', null],
        '/shared/user/step-up' => ['Confirm it is you', null],
        '/shared/help' => ['Help', null],
        '/log1/logistics/requests/create' => ['Purchase Requests | New request', 'log1_requests'],
        '/_migration/preview' => ['Migration preview', null],
    ];

    private NavAccess $access;

    private ModuleTabs $tabs;

    /** @var array<string, mixed> */
    private array $me;

    public function __construct(private readonly User $user, private readonly Request $request, Access $access, Router $router)
    {
        $this->me = $access->for($user);
        $this->access = new NavAccess($user, $access, $router);
        $this->tabs = new ModuleTabs($this->access, $request);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $path = '/' . trim($this->request->path(), '/');
        $path = preg_replace('/\.php$/', '', $path) ?? $path;
        [$sections, $mobile] = $this->sidebar($path);
        [$title, $module] = $this->heading($path);

        return [
            'dashboard' => self::DASHBOARD,
            'sections' => $sections,
            'mobile' => $mobile,
            'title' => $title,
            'module' => $module !== null ? $this->tabs->moduleLabel($module) : null,
            'tabs' => $module !== null ? $this->tabs->tabs($module, $path) : [],
            'account' => $this->account(),
        ];
    }

    /** @return array{0: ?string, 1: ?string} the "Module | Tab" heading and the module key */
    private function heading(string $path): array
    {
        [$heading, $module] = $this->pageFor($path);
        if ($heading === null) {
            return [null, null];
        }
        // hr_shell_open(): a heading without " | " follows the active module tab.
        if ($module !== null && !str_contains($heading, ' | ')) {
            $active = $this->tabs->activeLabel($module, $path);
            if ($active !== null) {
                $heading = $this->tabs->moduleLabel($module) . ' | ' . $active;
            }
        }

        return [$heading, $module];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function pageFor(string $path): array
    {
        $own = $this->access->scope('employee.view') === 'own';
        switch ($path) {
            case '/shared/employee/job-history':
                return ['Employee', $own ? 'ess' : 'employee'];
            case '/shared/employee/government-ids':
                $self = $this->request->query('employee_id') === null || $own;

                return $self ? ['Self-Service', 'ess'] : ['Employee', 'employee'];
            case '/shared/employee/view-personal-details':
                return [$this->access->can('employee.edit') ? 'Employee | Edit Employee' : 'Employee | Employee Details', 'employee'];
            case '/hr2/ess/payslips':
                return ['Self-Service', 'ess'];
            case '/hr4/payroll/remittances':
                return $this->request->query('module') === 'fin' ? ['Government Remittances', 'fin_remittances'] : ['Payroll', 'payroll'];
            case '/log2/fleet/trips':
                return ['Trips', 'log2_trips'];
            case '/adm/administrative/legal':
                return ['Legal | Legal items', 'adm_legal'];
        }
        // A record page under a list (/log1/logistics/requests/PR-1) takes the list's heading.
        for ($candidate = $path; $candidate !== '' && $candidate !== '/'; $candidate = dirname($candidate)) {
            if (isset(self::PAGES[$candidate])) {
                return self::PAGES[$candidate];
            }
        }

        return [null, null];
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} sections and phone shortcuts */
    private function sidebar(string $path): array
    {
        $sections = [];
        foreach ($this->sections() as $heading => $links) {
            $links = array_values(array_filter($links, fn (array $link): bool => $link[4] && $this->access->pageExists((string) $link[1])));
            foreach ($links as $index => $link) {
                $links[$index][1] = $this->tabs->landing((string) $link[1]);
            }
            if ($links !== []) {
                $sections[$heading] = $links;
            }
        }

        // Only one link is current: the longest matching prefix wins (on a tie, the first in the sidebar).
        $match = static function (string $patterns) use ($path): int {
            $best = 0;
            foreach (explode('|', $patterns) as $pattern) {
                if ($pattern !== '' && str_contains($path, $pattern)) {
                    $best = max($best, strlen($pattern));
                }
            }

            return $best;
        };
        $activeLabel = null;
        $activeLength = 0;
        foreach ($sections as $links) {
            foreach ($links as $link) {
                $length = $match((string) $link[3]);
                if ($length > $activeLength) {
                    [$activeLabel, $activeLength] = [$link[0], $length];
                }
            }
        }
        $isActive = static fn (array $link): bool => $match((string) $link[3]) > 0 && ($activeLabel === null || $link[0] === $activeLabel);

        $out = [];
        $mobile = null;
        foreach ($sections as $heading => $links) {
            $parts = explode('·', $heading, 2);
            $items = [];
            $current = false;
            $activeIndex = null;
            foreach ($links as $index => $link) {
                $active = $isActive($link);
                $current = $current || $active;
                if ($active && $activeIndex === null) {
                    $activeIndex = $index;
                }
                $items[] = [
                    'label' => (string) $link[0],
                    'short' => self::SHORT_NAMES[$link[0]] ?? (string) $link[0],
                    'href' => (string) $link[1],
                    'icon' => (string) $link[2],
                    'active' => $active,
                    'reload' => in_array(strtok((string) $link[1], '?'), self::FULL_LOAD, true),
                ];
            }
            $out[] = [
                'key' => strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $heading), '-')),
                'heading' => $heading,
                'code' => count($parts) === 2 ? trim($parts[0]) : '',
                'name' => trim(count($parts) === 2 ? $parts[1] : $heading),
                'current' => $current,
                'links' => $items,
            ];
            // Phone shortcuts: up to five links of the current page's section, around the current one.
            if ($mobile === null && $activeIndex !== null) {
                $start = count($items) > 5 ? max(0, min($activeIndex - 2, count($items) - 5)) : 0;
                $mobile = array_slice($items, $start, 5);
            }
        }
        if ($mobile === null) {
            foreach ($out as $section) {
                if ($section['code'] === 'HR3') {
                    $mobile = array_slice($section['links'], 0, 5);
                }
            }
        }

        return [$out, $mobile ?? array_slice($out[0]['links'] ?? [], 0, 5)];
    }

    /** main's $sidebarSections: heading => [label, landing page, icon, active-path prefixes, visible?]. */
    private function sections(): array
    {
        $a = $this->access;
        $hr3 = [
            ['Shift & Schedule', '/hr3/shift/assign-shift', 'calendar', '/hr3/shift/|/hr3/staffing/', true],
            ['Time & Attendance', '/hr3/time-attendance/time', 'clock', '/hr3/time-attendance/|/hr3/time-check/', true],
            ['Leave Management', '/hr3/leave/assign-leave', 'leave', '/hr3/leave/', true],
            ['Timesheet & Cut-off', '/hr3/timesheet/timesheet', 'file', '/hr3/timesheet/timesheet|/hr3/timesheet/cutoff', true],
            ['Claims & Reimbursement', '/hr3/claims/view-assign-claim', 'wallet', '/hr3/claims/', true],
        ];
        return [
            'Workspace' => [
                ['Dashboard', self::DASHBOARD, 'home', self::DASHBOARD, true],
                ['GM Dashboard', '/shared/executive/dashboard', 'chart', '/shared/executive/dashboard', $a->any('executive.dashboard.view')],
                ['Live Office', '/shared/executive/live-office', 'building', '/shared/executive/live-office', $a->any('executive.dashboard.view')],
                ['Announcements', '/shared/announcements/board', 'megaphone', '/shared/announcements/', true],
                ['Helpdesk', '/shared/helpdesk/my-tickets', 'life-buoy', '/shared/helpdesk/', $a->any('helpdesk.create', 'helpdesk.handle', 'helpdesk.admin')],
                ['My Approvals', '/shared/approvals/inbox', 'inbox', '/shared/approvals/', $a->approves()],
                ['Employee', '/shared/employee/employee', 'users', '/shared/employee/', $a->manages('employee.view')],
            ],
            'HR1 · Talent Acquisition' => [
                ['Recruitment', '/hr1/recruitment/requisitions', 'briefcase', '/hr1/recruitment/', $a->any('recruitment.requisition.create', 'recruitment.requisition.approve', 'recruitment.job.manage')],
                ['Applicants', '/hr1/applicants/pipeline', 'user-search', '/hr1/applicants/', $a->any('recruitment.application.view')],
                ['Onboarding', '/hr1/onboarding/tasks', 'list-check', '/hr1/onboarding/', $a->manages('onboarding.task.view')],
                ['Performance', $a->any('performance.review', 'performance.manage') ? '/hr1/performance/appraisals' : ($a->any('probation.review.submit', 'probation.review.approve') ? '/hr1/performance/probation' : '/hr1/performance/my-appraisal'),
                    'award', '/hr1/performance/', $a->any('performance.review', 'performance.manage', 'performance.self', 'probation.review.submit', 'probation.review.approve')],
                ['Recognition', '/hr1/recognition/wall', 'star', '/hr1/recognition/', $a->any('recognition.post')],
            ],
            'HR2 · Talent Development' => [
                ['Competencies', '/hr2/competency/library', 'target', '/hr2/competency/', $a->any('competency.assess', 'competency.manage')],
                ['Learning', '/hr2/learning/courses', 'book', '/hr2/learning/', $a->any('learning.course.enroll', 'learning.course.manage')],
                ['Training', '/hr2/training/sessions', 'graduation', '/hr2/training/', $a->any('training.session.manage', 'training.attendance.mark')],
                ['Succession', '/hr2/succession/plans', 'trending', '/hr2/succession/', $a->any('succession.plan.view')],
                ['Self-Service', '/hr2/ess/home', 'id-card', '/hr2/ess/|/hr4/benefits/my-benefits|/hr4/loans/my-loans|/hr1/performance/my-appraisal|/shared/employee/government-ids', $a->any('ess.profile.update')],
            ],
            'HR3 · Workforce' => [
                $hr3[0], $hr3[1], $hr3[2],
                ['Overtime & OB', '/hr3/overtime/requests', 'timer', '/hr3/overtime/', $a->any('overtime.request', 'overtime.approve', 'ob.request', 'ob.approve')],
                $hr3[3], $hr3[4],
            ],
            'HR4 · Compensation and HCM' => [
                ['Payroll', '/hr4/payroll/periods', 'coins', '/hr4/payroll/', $a->any('payroll.run', 'payroll.approve', 'payroll.release')],
                ['Loans & Advances', '/hr4/loans/requests', 'hand-coins', '/hr4/loans/requests', $a->any('loan.approve', 'loan.manage')],
                ['Compensation', '/hr4/compensation/grades', 'percent', '/hr4/compensation/', $a->any('compensation.manage', 'compensation.approve')],
                ['Benefits', '/hr4/benefits/plans', 'heart', '/hr4/benefits/plans', $a->any('benefits.manage')],
                ['Diagnostic Scheduling', '/hr4/diagnostics/requests', 'stethoscope', '/hr4/diagnostics/', $a->any('diagnostic.request', 'diagnostic.approve', 'diagnostic.setup', 'diagnostic.bill')],
                ['Separation', '/hr4/separation/requests', 'door', '/hr4/separation/', $a->any('separation.clearance.sign', 'separation.approve')],
                ['HR Analytics', '/hr4/analytics/overview', 'pie', '/hr4/analytics/', $a->any('analytics.view')],
            ],
            'ADM · Administrative' => [
                ['Facilities', '/adm/administrative/facilities', 'building-2', '/adm/administrative/facilities', $a->any('facility.reserve', 'facility.manage')],
                ['Documents & Records', '/adm/administrative/records', 'archive', '/adm/administrative/records', $a->any('records.view', 'records.manage')],
                ['Legal', '/adm/administrative/legal', 'scale', '/adm/administrative/legal', $a->any('legal.view', 'legal.manage')],
                ['Visitors', '/adm/administrative/visitors', 'badge', '/adm/administrative/visitors', $a->any('visitor.register', 'visitor.manage')],
            ],
            'CORE1 · Hotel' => [
                ['Front Desk', '/core1/hotel/frontdesk', 'bell', '/core1/hotel/frontdesk', $a->any('frontdesk.manage')],
                ['Reservations', '/core1/hotel/reservations', 'calendar-check', '/core1/hotel/reservations', $a->any('reservation.manage')],
                ['Rooms & Rates', '/core1/hotel/rooms', 'bed', '/core1/hotel/rooms', $a->any('room.view', 'room.manage')],
                ['Housekeeping', '/core1/hotel/housekeeping', 'sparkles', '/core1/hotel/housekeeping', $a->any('housekeeping.view', 'housekeeping.manage')],
                ['Lost & Found', '/core1/hotel/lost-found', 'search', '/core1/hotel/lost-found', $a->any('lostfound.report', 'lostfound.manage', 'lostfound.dispose')],
                ['Guests & Feedback', '/core1/hotel/guests', 'user-search', '/core1/hotel/guests', $a->any('guest.manage')],
                ['Website', '/core1/hotel/website', 'globe', '/core1/hotel/website', $a->any('room.manage')],
            ],
            'CORE2 · Restaurant' => [
                ['POS', '/core2/restaurant/pos', 'pos', '/core2/restaurant/pos', $a->any('pos.use', 'pos.supervise')],
                ['Kitchen Display', '/core2/restaurant/kitchen', 'chef', '/core2/restaurant/kitchen', $a->any('kitchen.view')],
                ['QR Orders', '/core2/restaurant/qr', 'qr', '/core2/restaurant/qr', $a->any('pos.use', 'table.manage', 'pos.supervise')],
                ['Tables', '/core2/restaurant/tables', 'table', '/core2/restaurant/tables', $a->any('table.manage')],
                ['Menu & Recipes', '/core2/restaurant/menu', 'utensils', '/core2/restaurant/menu', $a->any('menu.manage')],
                ['Banquets & Events', '/core2/restaurant/banquets', 'party', '/core2/restaurant/banquets', $a->any('banquet.manage')],
            ],
            'LOG1 · Logistics 1' => [
                ['Purchase Requests', '/log1/logistics/requests', 'cart', '/log1/logistics/requests', $a->any('purchase.request', 'purchase.approve', 'budget.check', 'purchase.order')],
                ['Purchase Orders', '/log1/logistics/orders', 'file-check', '/log1/logistics/orders', $a->any('purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage')],
                ['Suppliers', '/log1/logistics/suppliers', 'store', '/log1/logistics/suppliers', $a->any('supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view')],
                ['Inventory', '/log1/logistics/inventory', 'package', '/log1/logistics/inventory', $a->any('inventory.view', 'inventory.request', 'inventory.manage')],
                ['Assets & Maintenance', '/log1/logistics/assets', 'wrench', '/log1/logistics/assets', $a->any('asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage')],
                ['Documents', '/log1/logistics/documents', 'folder', '/log1/logistics/documents', $a->any('logistics.documents.view')],
            ],
            'LOG2 · Fleet' => [
                ['Trips', '/log2/fleet/trips', 'route', '/log2/fleet/trips', $a->any('trip.request', 'trip.dispatch', 'trip.drive')],
                ['Vehicles & Drivers', '/log2/fleet/vehicles', 'car', '/log2/fleet/vehicles', $a->any('vehicle.manage')],
                ['Fuel & Costs', '/log2/fleet/costs', 'fuel', '/log2/fleet/costs', $a->any('fuel.manage', 'fleet.reports')],
            ],
            'FIN · Financials' => [
                ['Payables & Payments', '/fin/financials/payables', 'banknote', '/fin/financials/payables', $a->any('payables.manage', 'disbursement.approve', 'disbursement.release')],
                ['Receivables', '/fin/financials/receivables', 'receipt', '/fin/financials/receivables', $a->any('receivables.manage')],
                ['General Ledger', '/fin/financials/ledger', 'ledger', '/fin/financials/ledger', $a->any('ledger.view', 'ledger.post')],
                ['Budgets', '/fin/financials/budgets', 'piggy', '/fin/financials/budgets', $a->any('budget.view', 'budget.manage')],
                ['Financial Reports', '/fin/financials/reports', 'landmark', '/fin/financials/reports', $a->any('fin.reports.view')],
                ['Government Remittances', '/hr4/payroll/remittances?module=fin', 'send', '/hr4/payroll/remittances', $a->any('fin.reports.view') && !$a->any('payroll.run', 'payroll.approve')],
            ],
            'Administration' => [
                ['User Management', '/shared/user/user-profile', 'user-plus', '/shared/user/user-profile|/shared/user/create-user|/shared/user/user-log|/shared/user/role-type', $a->atLeast('user.manage', 'all')],
                ['Roles & Permissions', '/shared/rbac/roles', 'shield', '/shared/rbac/roles|/shared/rbac/matrix|/shared/rbac/assignments', $a->any('role.assign', 'rbac.manage')],
                ['Audit Trail', '/shared/rbac/audit-trail', 'history', '/shared/rbac/audit-trail', $a->any('audit.view')],
            ],
        ];
    }

    /** The account button of main's header: role, department and photo. */
    private function account(): array
    {
        $department = 'N/A';
        $photo = '/picture/placeholder.jpg';
        try {
            if (!empty($this->me['employee_id'])) {
                $department = (string) (DB::table('employees as e')->leftJoin('departments as d', 'd.department_id', '=', 'e.department_id')
                    ->where('e.employee_id', $this->me['employee_id'])->value('d.name') ?? 'N/A');
            }
            $image = ltrim((string) DB::table('users')->where('user_id', $this->user->user_id)->value('reference_image'), '/');
            if ($image !== '') {
                // Private face photos go through the permission-checked file endpoint, like main's header.
                // A photo whose file is gone keeps the placeholder instead of a broken image (404 on every page).
                if (! str_starts_with($image, 'private:')) {
                    $photo = '/' . preg_replace('#^(AtieraHotelAndRestaurant|AtieraHr3)/#', '', $image);
                } elseif (Hr3Files::abs($image, 'faces') !== null) {
                    $photo = '/include/hr3-file.php?kind=face&id=' . rawurlencode((string) $this->user->user_id);
                }
            }
        } catch (\Throwable) {
            // A missing table must not break every page.
        }

        return [
            'role' => DashboardController::displayRole($this->me['roles'] ?: ['Employee']),
            'department' => $department,
            'photo' => $photo,
        ];
    }
}
