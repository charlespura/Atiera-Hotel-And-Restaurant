<?php

declare(strict_types=1);

namespace App\Shared\Navigation;

use App\Hr3\TimeCheck\Hr3Files;
use App\Http\Controllers\Shared\DashboardController;
use App\Models\User;
use App\Shared\Settings\ConfigurableTypeService;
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
        'Documents' => 'Docs', 'General Ledger' => 'Ledger', 'Month Closing' => 'Closing', 'Fuel & Costs' => 'Fuel', 'Audit Trail' => 'Audit',
        'Kitchen Display' => 'Kitchen', 'Menu & Recipes' => 'Menu', 'Banquets & Events' => 'Events',
        'Rooms & Rates' => 'Rooms', 'Guests & Feedback' => 'Guests', 'Documents & Records' => 'Records',
        'Payables & Payments' => 'Payables', 'Financial Reports' => 'Reports', 'Purchase Requests' => 'Requests',
        'Assets & Maintenance' => 'Assets', 'Vehicles & Drivers' => 'Vehicles', 'User Management' => 'Users',
        'Roles & Permissions' => 'Roles', 'Overtime & OB' => 'Overtime',
        'GM Dashboard' => 'GM', 'My Approvals' => 'Approvals', 'Loans & Advances' => 'Loans',
        'Government Remittances' => 'Remittances', 'HR Analytics' => 'HR data', 'Diagnostic Scheduling' => 'Check-ups',
    ];

    /** @var array<string, array{label: string, path: string, icon: string}> */
    private array $configuration = [];

    private NavAccess $access;

    private ModuleTabs $tabs;

    /** @var array<string, mixed> */
    private array $me;

    public function __construct(private readonly User $user, private readonly Request $request, Access $access, Router $router)
    {
        $this->me = $access->for($user);
        $this->access = new NavAccess($user, $access, $router);
        $this->tabs = new ModuleTabs($this->access, $request);
        foreach (ConfigurableTypeService::GROUPS + ConfigurableTypeService::EDITORS as $key => $spec) {
            if ($this->access->atLeast($spec['permission'], $spec['minimum_scope'] ?? 'all')) {
                $this->configuration[$key] = ['label' => $spec['label'], 'path' => $spec['path'], 'icon' => $spec['icon']];
            }
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $path = '/' . trim($this->request->path(), '/');
        $path = preg_replace('/\.php$/', '', $path) ?? $path;
        // Multi-purpose pages share the layout only on their types tab.
        $selected = null;
        foreach ($this->configuration as $key => $item) {
            if ($item['path'] === $path || ($this->request->query('tab') === 'types' && $item['path'] === $path.'?tab=types')) {
                $selected = $key;
                break;
            }
        }
        $workspace = $selected !== null ? '/shared/settings/configurable-types' : $path;
        [$sections, $mobile] = $this->sidebar($workspace);
        [$title, $module] = $this->heading($workspace);

        return [
            'configuration' => $selected === null ? null : [
                'group' => $selected,
                'dedicated' => isset(ConfigurableTypeService::EDITORS[$selected]),
                'groups' => array_map(static fn (array $item): string => self::say($item['label']), $this->configuration),
                'paths' => array_map(static fn (array $item): string => $item['path'], $this->configuration),
                'icons' => array_map(static fn (array $item): string => $item['icon'], $this->configuration),
            ],
            'dashboard' => self::DASHBOARD,
            'sections' => $sections,
            'mobile' => $mobile,
            'title' => $title === null ? null : implode(' | ', array_map(self::say(...), explode(' | ', $title))),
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
            case '/hr4/payroll/remittances':
                return $this->request->query('module') === 'fin' ? ['Government Remittances', 'fin_remittances'] : ['Payroll', 'payroll'];
        }
        // The page list (resources/data/pages.php); a record page under a list takes the list's heading.
        return PageList::heading($path) ?? [null, null];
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
                    'label' => self::say((string) $link[0]),
                    'short' => self::say(self::SHORT_NAMES[$link[0]] ?? (string) $link[0]),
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
                'name' => self::say(trim(count($parts) === 2 ? $parts[1] : $heading)),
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

    /**
     * main's $sidebarSections: heading => [label, landing page, icon, active-path prefixes, visible?].
     *
     * @return array<string, list<array{string, string, string, string, bool}>>
     */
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
                ['Loyalty', '/core1/hotel/loyalty', 'award', '/core1/hotel/loyalty', $a->any('loyalty.enroll', 'loyalty.manage')],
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
                ['Month Closing', '/fin/financials/closing', 'lock', '/fin/financials/closing', $a->any('ledger.view', 'ledger.post')],
                ['Budgets', '/fin/financials/budgets', 'piggy', '/fin/financials/budgets', $a->any('budget.view', 'budget.manage')],
                ['Financial Reports', '/fin/financials/reports', 'landmark', '/fin/financials/reports', $a->any('fin.reports.view')],
                ['Government Remittances', '/hr4/payroll/remittances?module=fin', 'send', '/hr4/payroll/remittances', $a->any('fin.reports.view') && !$a->any('payroll.run', 'payroll.approve')],
            ],
            'Administration' => [
                ['User Management', '/shared/user/user-profile', 'user-plus', '/shared/user/user-profile|/shared/user/create-user|/shared/user/user-log|/shared/user/role-type', $a->atLeast('user.manage', 'all')],
                ['Roles & Permissions', '/shared/rbac/roles', 'shield', '/shared/rbac/roles|/shared/rbac/matrix|/shared/rbac/assignments', $a->any('role.assign', 'rbac.manage')],
                ['Audit Trail', '/shared/rbac/audit-trail', 'history', '/shared/rbac/audit-trail', $a->any('audit.view')],
                ['Configurable Types', '/shared/settings/configurable-types', 'settings', '/shared/settings/configurable-types', $this->configuration !== []],
            ],
        ];
    }

    /**
     * A label in the person's language (lang/fil.json). The labels in this file and in ModuleTabs and
     * resources/data/pages.php stay in English, because they are also matched against each other; only what the frame
     * shows is translated. tests/Feature/Translation/TranslationKeysTest.php checks each label has its Filipino.
     */
    public static function say(string $label): string
    {
        $text = __($label);

        return is_string($text) ? $text : $label;
    }

    /**
     * The account button of main's header: role, department and photo.
     *
     * @return array<string, string>
     */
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
