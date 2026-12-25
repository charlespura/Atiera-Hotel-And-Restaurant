<?php

declare(strict_types=1);

namespace App\Shared\Navigation;

use App\Shared\Settings\ConfigurableTypeService;
use Illuminate\Http\Request;

/**
 * Main's module tabs (hr_module_tabs_config(), hr_module_tabs(), hr_module_landing(), hr_module_active_tab_label()
 * and the heading rule of hr_shell_open() in main's app/System/hr.php), with Laravel addresses instead of .php.
 *
 * A tab: [path, label (string or closure), lucide icon, permissions[], external?, options]. Options: scope (minimum
 * scope, own by default), unless [permission, scope] (hidden from people with that), configure (goes in the
 * "Configure" menu), if (a closure instead of permissions).
 */
final class ModuleTabs
{
    /** A page that opens one record without ?tab names the tab it belongs to in this request attribute. */
    public const SHOWN_TAB = 'shown_tab';

    /** @var array<string, array{0: string, 1: list<array<int, mixed>>}>|null */
    private ?array $catalog = null;

    public function __construct(private readonly NavAccess $access, private readonly Request $request) {}

    /** @return array<string, array{0: string, 1: list<array<int, mixed>>}> */
    public function catalog(): array
    {
        return $this->catalog ??= $this->build();
    }

    /** @return array<string, array{0: string, 1: list<array<int, mixed>>}> */
    private function build(): array
    {
        $get = fn (string $key): string => is_scalar($value = $this->request->query($key)) ? (string) $value : '';
        $can = fn (string $permission): bool => $this->access->can($permission);
        $scope = fn (string $permission): ?string => $this->access->scope($permission);
        $adminScope = fn (): string => $this->access->adminScope();
        $tabUrl = static function (string $url, array $keep = []): string {
            $keep = array_filter($keep, static fn ($value): bool => is_scalar($value) && (string) $value !== '');

            return $keep ? $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($keep) : $url;
        };

        $catalog = [
            'recruitment' => ['Recruitment', [
                ['/hr1/recruitment/requisitions', 'Requisitions', 'file-plus', ['recruitment.requisition.create', 'recruitment.requisition.approve']],
                ['/hr1/recruitment/postings', 'Job postings', 'briefcase', ['recruitment.job.manage']],
                ['/careers', 'Careers page', 'external-link', ['recruitment.job.manage'], true],
            ]],
            'applicants' => ['Applicants', [
                ['/hr1/applicants/pipeline', 'Pipeline', 'layers', ['recruitment.application.view']],
                ['/hr1/applicants/interviews', 'Interviews', 'calendar-check', ['recruitment.interview.schedule', 'recruitment.interview.feedback']],
                ['/hr1/applicants/offers', 'Offers', 'file-check', ['recruitment.offer.create', 'recruitment.offer.approve']],
            ]],
            'onboarding' => ['Onboarding', [
                ['/hr1/onboarding/tasks', 'Tasks', 'list-checks', ['onboarding.task.view']],
                ['/hr1/onboarding/requirements', 'Requirements', 'file-text', ['onboarding.document.verify']],
                ['/hr1/onboarding/templates', 'Templates', 'settings', ['onboarding.template.manage']],
            ]],
            'performance' => ['Performance', [
                ['/hr1/performance/appraisals', 'Appraisals', 'clipboard-check', ['performance.review', 'performance.manage']],
                ['/hr1/performance/my-appraisal', 'My appraisal', 'user-check', ['performance.self']],
                ['/hr1/performance/probation', 'Probation reviews', 'award', ['probation.review.submit', 'probation.review.approve']],
            ]],
            'recognition' => ['Recognition', [
                ['/hr1/recognition/wall', 'Recognition wall', 'star', ['recognition.post']],
            ]],
            'competency' => ['Competencies', [
                ['/hr2/competency/library', 'Library and requirements', 'target', ['competency.manage', 'competency.assess']],
                ['/hr2/competency/assessments', 'Assessments and gaps', 'list-checks', ['competency.assess']],
            ]],
            'learning' => ['Learning', [
                ['/hr2/learning/courses', 'Courses', 'book-open', ['learning.course.enroll', 'learning.course.manage']],
                ['/hr2/learning/my-learning', 'My learning', 'graduation-cap', ['learning.course.enroll']],
            ]],
            'training' => ['Training', [
                ['/hr2/training/sessions', 'Sessions', 'calendar', ['training.session.manage', 'training.attendance.mark']],
            ]],
            'succession' => ['Succession', [
                ['/hr2/succession/plans', 'Succession plans', 'trending-up', ['succession.plan.view']],
            ]],
            'ess' => ['Self-Service', [
                ['/hr2/ess/home', 'Home', 'home', ['ess.profile.update']],
                ['/hr2/ess/profile-requests', 'Profile requests', 'user', ['ess.profile.update', 'ess.request.approve']],
                ['/hr2/ess/documents', 'Documents', 'file-text', ['document.request', 'document.manage']],
                ['/hr2/ess/payslips', 'My payslips', 'wallet', ['payslip.view']],
                ['/hr4/loans/my-loans', 'My loans', 'hand-coins', ['loan.request']],
                ['/hr4/benefits/my-benefits', 'My benefits', 'heart', ['benefits.enroll']],
                ['/hr4/diagnostics/requests', 'Check-ups', 'stethoscope', ['diagnostic.request']],
                ['/hr1/performance/my-appraisal', 'My appraisal', 'clipboard-check', ['performance.self']],
                ['/shared/employee/government-ids', 'Government IDs', 'shield', ['employee.sensitive.view']],
                ['/hr2/ess/resign', 'Resignation', 'log-out', ['separation.request']],
            ]],
            // HR3 Workforce, in the order of the flow: plan and publish the roster → clock → exceptions and requests →
            // cut-off → payroll. Every page shows them through the React shell (components/shell).
            'shift' => ['Shift & Schedule', [
                ['/hr3/staffing/planner', 'Staffing planner', 'trending-up', ['schedule.manage'], false, ['scope' => 'department']],
                ['/hr3/shift/assign-shift', 'Roster', 'calendar-range', ['schedule.manage'], false, ['scope' => 'department']],
                ['/hr3/shift/assign-shift', 'My schedule', 'calendar-range', ['schedule.view'], false, ['unless' => ['schedule.manage', 'department']]],
                ['/hr3/shift/shift-auto-balance', 'Auto-balance', 'scale', ['schedule.manage'], false, ['scope' => 'department']],
                ['/hr3/shift/publish', 'Publish roster', 'send', ['schedule.manage'], false, ['scope' => 'department']],
                ['/hr3/shift/view-shift', 'Calendar', 'calendar', ['schedule.manage'], false, ['scope' => 'department']],
                ['/hr3/shift/req-shift', 'Shift requests', 'repeat', ['schedule.request', 'schedule.manage']],
                ['/hr3/shift/add-shift', 'Shifts', 'plus-circle', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
                ['/hr3/shift/status-type', 'Status types', 'badge-check', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
                ['/hr3/shift/holiday', 'Holidays', 'calendar-heart', ['schedule.manage'], false, ['scope' => 'department', 'configure' => true]],
            ]],
            'attendance' => ['Time & Attendance', [
                ['/hr3/time-attendance/time', 'Attendance log', 'clock', ['attendance.view']],
                ['/hr3/time-attendance/exceptions', 'Exceptions', 'triangle-alert', ['attendance.view']],
                ['/hr3/time-attendance/corrections', 'Corrections', 'pencil-line', ['attendance.correction.request', 'attendance.correction.approve']],
                ['/hr3/time-attendance/absence-management', 'Absences', 'user-x', ['attendance.view'], false, ['scope' => 'all']],
                ['/hr3/time-attendance/rules', 'Attendance rules', 'sliders-horizontal', ['attendance.correction.approve'], false, ['scope' => 'all', 'configure' => true]],
                ['/hr3/time-check/set-office-location', 'Office location and kiosks', 'map-pin', ['user.manage'], false, ['scope' => 'all', 'configure' => true]],
                ['/hr3/time-check/clockin-python.php', 'Open the clock-in kiosk', 'scan-face', ['user.manage'], true, ['scope' => 'all', 'configure' => true]],
            ]],
            'leave' => ['Leave Management', [
                ['/hr3/leave/assign-leave', 'Leave requests', 'calendar-plus', ['leave.request', 'leave.approve']],
                ['/hr3/leave/calendar', 'Leave calendar', 'calendar-days', ['leave.view', 'leave.approve'], false, ['scope' => 'department']],
                ['/hr3/leave/leave-balance', 'Credits and leave year', 'scale', ['leave.balance.manage'], false, ['scope' => 'all']],
                ['/hr3/leave/leave-balance', 'My balance', 'pie-chart', ['leave.view'], false, ['unless' => ['leave.balance.manage', 'all']]],
                ['/hr3/leave/employee-leave-balance', 'Staff balances', 'users', ['leave.view'], false, ['scope' => 'department']],
                ['/hr3/leave/blackouts', 'Blackout dates', 'calendar-off', ['leave.approve'], false, ['scope' => 'all', 'configure' => true]],
            ]],
            'overtime' => ['Overtime & OB', [
                ['/hr3/overtime/requests', 'Overtime requests', 'timer', ['overtime.request', 'overtime.approve']],
                ['/hr3/overtime/official-business', 'Official business', 'map-pin', ['ob.request', 'ob.approve']],
            ]],
            'timesheet' => ['Timesheet & Cut-off', [
                ['/hr3/timesheet/timesheet', 'Timesheet', 'clock', ['timesheet.view']],
                ['/hr3/timesheet/timesheet15day', 'Cut-off review', 'calendar-days', ['timesheet.approve'], false, ['scope' => 'department']],
                ['/hr3/timesheet/cutoff', 'Close the cut-off', 'lock', ['timesheet.approve', 'payroll.run'], false, ['scope' => 'department']],
                ['/hr3/timesheet/timesheet-report', 'Report', 'bar-chart-2', ['timesheet.view'], false, ['scope' => 'department']],
            ]],
            'claims' => ['Claims & Reimbursement', [
                ['/hr3/claims/view-assign-claim', 'Claims to review', 'folder-open', ['claims.approve'], false, ['scope' => 'department']],
                ['/hr3/claims/view-assign-claim', 'My claims', 'folder-open', ['claims.view'], false, ['unless' => ['claims.approve', 'department']]],
                ['/hr3/claims/claims?reset=1', 'File a claim', 'file-plus', ['claims.submit', 'claims.approve']],
                ['/hr3/claims/claims-view', 'Budget summary', 'pie-chart', ['claims.approve'], false, ['scope' => 'department']],
            ]],
            // Department catalogs: one entry per sidebar module. landing() and pages such as Suppliers and
            // Logistics documents use them; the section tabs inside each module are the core1_*, log1_*, fin_* … lists below.
            'administrative' => ['Administrative', [
                ['/adm/administrative/facilities', 'Facilities', 'building-2', ['facility.reserve', 'facility.manage']],
                ['/adm/administrative/records', 'Documents and records', 'archive', ['records.view', 'records.manage']],
                ['/adm/administrative/legal', 'Legal', 'scale', ['legal.view', 'legal.manage']],
                ['/adm/administrative/visitors', 'Visitors', 'id-card', ['visitor.register', 'visitor.manage']],
            ]],
            'logistics' => ['Logistics 1', [
                ['/log1/logistics/requests', 'Purchase requests', 'clipboard-list', ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order']],
                ['/log1/logistics/orders', 'Purchase orders', 'shopping-cart', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
                ['/log1/logistics/suppliers', 'Suppliers', 'store', ['supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view']],
                ['/log1/logistics/inventory', 'Inventory', 'package', ['inventory.view', 'inventory.request', 'inventory.manage']],
                ['/log1/logistics/assets', 'Assets and maintenance', 'wrench', ['asset.view', 'asset.manage', 'maintenance.request', 'maintenance.manage']],
                ['/log1/logistics/documents', 'Documents', 'folder-open', ['logistics.documents.view']],
            ]],
            'hotel' => ['Hotel', [
                ['/core1/hotel/frontdesk', 'Front desk', 'concierge-bell', ['frontdesk.manage']],
                ['/core1/hotel/reservations', 'Reservations', 'calendar-check', ['reservation.manage']],
                ['/core1/hotel/rooms', 'Rooms and rates', 'bed-double', ['room.view', 'room.manage']],
                ['/core1/hotel/housekeeping', 'Housekeeping', 'sparkles', ['housekeeping.view', 'housekeeping.manage']],
                ['/core1/hotel/lost-found', 'Lost & Found', 'search', ['lostfound.report', 'lostfound.manage', 'lostfound.dispose']],
                ['/core1/hotel/guests', 'Guests and feedback', 'users', ['guest.manage']],
                ['/core1/hotel/loyalty', 'Loyalty', 'award', ['loyalty.enroll', 'loyalty.manage']],
                ['/core1/hotel/website', 'Website', 'globe', ['room.manage']],
                ['/booking', 'Guest website', 'external-link', ['reservation.manage', 'room.manage'], true],
            ]],
            'restaurant' => ['Restaurant', [
                ['/core2/restaurant/pos', 'POS', 'monitor', ['pos.use', 'pos.supervise']],
                ['/core2/restaurant/kitchen', 'Kitchen display', 'chef-hat', ['kitchen.view']],
                ['/core2/restaurant/qr', 'QR orders', 'qr-code', ['pos.use', 'table.manage', 'pos.supervise']],
                ['/core2/restaurant/tables', 'Tables', 'armchair', ['table.manage']],
                ['/core2/restaurant/menu', 'Menu and recipes', 'utensils', ['menu.manage']],
                ['/core2/restaurant/banquets', 'Banquets and events', 'party-popper', ['banquet.manage']],
            ]],
            'fleet' => ['Fleet', [
                ['/log2/fleet/trips', 'Trips', 'route', ['trip.request', 'trip.dispatch', 'trip.drive']],
                ['/log2/fleet/vehicles', 'Vehicles and drivers', 'car', ['vehicle.manage']],
                ['/log2/fleet/costs', 'Fuel and costs', 'fuel', ['fuel.manage', 'fleet.reports']],
            ]],
            'financials' => ['Financials', [
                ['/fin/financials/payables', 'Payables and payments', 'banknote', ['payables.manage', 'disbursement.approve', 'disbursement.release']],
                ['/fin/financials/receivables', 'Receivables', 'receipt', ['receivables.manage']],
                ['/fin/financials/ledger', 'General ledger', 'book-open', ['ledger.view', 'ledger.post']],
                ['/fin/financials/closing', 'Month closing', 'lock', ['ledger.view', 'ledger.post']],
                ['/fin/financials/budgets', 'Budgets', 'piggy-bank', ['budget.view', 'budget.manage']],
                ['/fin/financials/reports', 'Reports', 'landmark', ['fin.reports.view']],
            ]],
            // ADM has one overview tab per module. The other departments use one tab for each page
            // section; query-string tabs keep their existing page URLs intact.
            'adm_facilities' => ['Facilities', [
                ['/adm/administrative/facilities?tab=overview', 'Bookings', 'calendar-check', ['facility.reserve', 'facility.manage']],
            ]],
            'adm_records' => ['Documents & Records', [
                ['/adm/administrative/records?tab=overview', 'Records', 'archive', ['records.view', 'records.manage']],
            ]],
            'adm_legal' => ['Legal', [
                ['/adm/administrative/legal?tab=overview', 'Legal items', 'scale', ['legal.view', 'legal.manage']],
            ]],
            'adm_visitors' => ['Visitors', [
                ['/adm/administrative/visitors?tab=overview', 'Visitor log', 'id-card', ['visitor.register', 'visitor.manage']],
            ]],
            // CORE1, CORE2, LOG1, LOG2 and FIN: sidebar entries are modules; these links are
            // the sections within each module. Query-string tabs keep the existing page URLs intact.
            'core1_frontdesk' => ['Front Desk', [
                ['/core1/hotel/frontdesk?tab=arrivals', 'Arrivals', 'log-in', ['frontdesk.manage']],
                ['/core1/hotel/frontdesk?tab=inhouse', 'In house', 'users', ['frontdesk.manage']],
                ['/core1/hotel/frontdesk?tab=departures', 'Departures', 'log-out', ['frontdesk.manage']],
                ['/core1/hotel/frontdesk?tab=audit', 'Night audit', 'moon', ['frontdesk.manage']],
            // laravel-13 added this Front Desk section (FrontdeskController).
            ['/core1/hotel/frontdesk?tab=reports', 'Voids, discounts and refunds', 'receipt', ['frontdesk.manage']],
            ]],
            'core1_reservations' => ['Reservations', [
                ['/core1/hotel/reservations?tab=upcoming', 'Arrivals (14 days)', 'calendar-check', ['reservation.manage']],
                ['/core1/hotel/reservations?tab=requests', 'Online requests', 'inbox', ['reservation.manage']],
                ['/core1/hotel/reservations?tab=availability', 'Availability', 'calendar-days', ['reservation.manage']],
                ['/core1/hotel/reservations?tab=all', 'All reservations', 'list', ['reservation.manage']],
                ['/core1/hotel/reservations?tab=new', 'New reservation', 'file-plus', ['reservation.manage']],
            ]],
            'core1_rooms' => ['Rooms & Rates', [
                ['/core1/hotel/rooms?tab=board', 'Room status', 'bed-double', ['room.view', 'room.manage']],
                ['/core1/hotel/rooms?tab=types', 'Room types and rooms', 'bed-double', ['room.manage']],
                ['/core1/hotel/rooms?tab=rates', 'Seasonal rates', 'calendar-range', ['room.manage']],
            ]],
            'core1_housekeeping' => ['Housekeeping', [
                [$tabUrl('/core1/hotel/housekeeping?tab=tasks', ['date' => $get('date')]), static fn (): string => $can('housekeeping.manage') ? 'Tasks' : 'My rooms', 'sparkles', ['housekeeping.view', 'housekeeping.manage']],
                [$tabUrl('/core1/hotel/housekeeping?tab=rooms', ['date' => $get('date')]), 'Room status', 'bed-double', ['housekeeping.manage']],
                [$tabUrl('/core1/hotel/housekeeping?tab=plan', ['date' => $get('date')]), 'Plan a task', 'file-plus', ['housekeeping.manage']],
            ]],
            'core1_lostfound' => ['Lost & Found', [
                ['/core1/hotel/lost-found?tab=storage', 'Found items', 'package', ['lostfound.manage']],
                ['/core1/hotel/lost-found?tab=inquiries', 'Guest inquiries', 'message-square', ['lostfound.manage']],
                ['/core1/hotel/lost-found?tab=disposal', 'Disposals', 'trash-2', ['lostfound.dispose']],
                ['/core1/hotel/lost-found?tab=history', 'History', 'history', ['lostfound.manage']],
                ['/core1/hotel/lost-found?tab=mine', 'My reports', 'list', ['lostfound.report']],
                ['/core1/hotel/lost-found?tab=report', 'Report a found item', 'file-plus', ['lostfound.report']],
            ]],
            'core1_guests' => ['Guests & Feedback', [
                ['/core1/hotel/guests?tab=guests', 'Guests', 'users', ['guest.manage']],
                ['/core1/hotel/guests?tab=feedback', 'Feedback', 'message-square', ['guest.manage']],
            ]],
            'core1_loyalty' => ['Loyalty', [
                ['/core1/hotel/loyalty?tab=members', 'Members', 'users', ['loyalty.enroll', 'loyalty.manage']],
                ['/core1/hotel/loyalty?tab=enroll', 'Enroll a guest', 'user-plus', ['loyalty.enroll']],
                ['/core1/hotel/loyalty?tab=reports', 'Reports', 'bar-chart-2', ['loyalty.manage']],
                ['/core1/hotel/loyalty?tab=rules', 'Rules', 'settings', ['loyalty.manage']],
            ]],
            'core2_pos' => ['POS', [
                [$tabUrl('/core2/restaurant/pos?tab=floor', ['outlet' => $get('outlet')]), 'Tables and orders', 'monitor', ['pos.use', 'pos.supervise']],
                [$tabUrl('/core2/restaurant/pos?tab=sales', ['outlet' => $get('outlet')]), 'Sales', 'bar-chart-2', ['pos.supervise']],
            ]],
            'core2_qr' => ['QR Orders', [
                ['/core2/restaurant/qr?tab=incoming', 'Incoming', 'inbox', ['pos.use']],
                ['/core2/restaurant/qr?tab=codes', 'QR codes', 'qr-code', ['table.manage', 'pos.supervise']],
                ['/core2/restaurant/qr?tab=kiosks', 'Kiosks', 'monitor', ['table.manage', 'pos.supervise']],
            ]],
            'core2_tables' => ['Tables', [
                [$tabUrl('/core2/restaurant/tables?tab=bookings', ['outlet' => $get('outlet'), 'day' => $get('day')]), 'Bookings', 'calendar-check', ['table.manage']],
                [$tabUrl('/core2/restaurant/tables?tab=requests', ['outlet' => $get('outlet'), 'day' => $get('day')]), 'Online requests', 'inbox', ['table.manage']],
                [$tabUrl('/core2/restaurant/tables?tab=setup', ['outlet' => $get('outlet'), 'day' => $get('day')]), 'Tables', 'armchair', ['table.manage']],
                [$tabUrl('/core2/restaurant/tables?tab=new', ['outlet' => $get('outlet'), 'day' => $get('day')]), 'New booking', 'file-plus', ['table.manage']],
            ]],
            'core2_menu' => ['Menu & Recipes', [
                ['/core2/restaurant/menu?tab=menu', 'Menu and recipes', 'utensils', ['menu.manage']],
                ['/core2/restaurant/menu?tab=outlets', 'Outlets', 'store', ['menu.manage']],
            ]],
            'core2_banquets' => ['Banquets & Events', [
                ['/core2/restaurant/banquets?tab=upcoming', 'Upcoming', 'calendar', ['banquet.manage']],
                ['/core2/restaurant/banquets?tab=tobill', 'To bill', 'receipt', ['banquet.manage']],
                ['/core2/restaurant/banquets?tab=all', 'All events', 'list', ['banquet.manage']],
                ['/core2/restaurant/banquets?tab=new', 'New event inquiry', 'file-plus', ['banquet.manage']],
            ]],
            'log1_requests' => ['Purchase Requests', [
                ['/log1/logistics/requests?tab=list', 'Requests', 'clipboard-list', ['purchase.request']],
                ['/log1/logistics/requests?tab=approve', 'To approve', 'clipboard-check', ['purchase.approve']],
                ['/log1/logistics/requests?tab=budget', 'Budget check', 'wallet', ['budget.check']],
                ['/log1/logistics/requests?tab=ready', 'Ready to order', 'shopping-cart', ['purchase.order']],
                ['/log1/logistics/requests?tab=all', 'All requests', 'list', ['purchase.order']],
                ['/log1/logistics/requests?tab=new', 'New request', 'file-plus', ['purchase.request']],
            ]],
            'log1_orders' => ['Purchase Orders', [
                ['/log1/logistics/orders?tab=open', 'Open orders', 'shopping-cart', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
                ['/log1/logistics/orders?tab=ready', 'Ready to order', 'clipboard-list', ['purchase.order']],
                ['/log1/logistics/orders?tab=approve', 'To approve', 'clipboard-check', ['purchase.po.approve']],
                ['/log1/logistics/orders?tab=receive', 'To receive', 'package', ['inventory.manage']],
                ['/log1/logistics/orders?tab=all', 'All orders', 'list', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'logistics.documents.view', 'payables.manage']],
            ]],
            'log1_inventory' => ['Inventory', [
                ['/log1/logistics/inventory?tab=stock', 'Stock levels', 'boxes', ['inventory.view', 'inventory.request', 'inventory.manage']],
                ['/log1/logistics/inventory?tab=requests', 'Requests', 'clipboard-list', ['inventory.request', 'inventory.manage']],
                ['/log1/logistics/inventory?tab=items', 'Items', 'package', ['inventory.manage']],
                ['/log1/logistics/inventory?tab=adjust', 'Counts and adjustments', 'scale', ['inventory.manage']],
                ['/log1/logistics/inventory?tab=movements', 'Movement log', 'repeat', ['inventory.view', 'inventory.request', 'inventory.manage']],
            ]],
            'log1_assets' => ['Assets & Maintenance', [
                ['/log1/logistics/assets?tab=register', static fn (): string => $scope('asset.view') === 'own' && !$can('asset.manage') ? 'My assets' : 'Assets', 'wrench', ['asset.view', 'asset.manage']],
                ['/log1/logistics/assets?tab=maintenance', 'Work orders', 'clipboard-list', ['maintenance.request', 'maintenance.manage']],
                ['/log1/logistics/assets?tab=preventive', 'Preventive maintenance', 'calendar', ['maintenance.manage']],
            ]],
            'log2_trips' => ['Trips', [
                ['/log2/fleet/trips?tab=queue', 'To approve', 'clipboard-check', ['trip.dispatch']],
                ['/log2/fleet/trips?tab=board', 'Dispatch board', 'route', ['trip.dispatch']],
                ['/log2/fleet/trips?tab=driver', 'My driving', 'car', ['trip.drive']],
                ['/log2/fleet/trips?tab=mine', static fn (): string => $scope('trip.request') === 'own' ? 'My requests' : 'Requests', 'list', ['trip.request']],
                ['/log2/fleet/trips?tab=all', 'All trips', 'list-checks', ['trip.dispatch']],
            ]],
            'log2_vehicles' => ['Vehicles & Drivers', [
                ['/log2/fleet/vehicles?tab=vehicles', 'Vehicles', 'car', ['vehicle.manage']],
                ['/log2/fleet/vehicles?tab=drivers', 'Drivers', 'users', ['vehicle.manage']],
            ]],
            'log2_costs' => ['Fuel & Costs', [
                ['/log2/fleet/costs?tab=fuel', 'Fuel log', 'fuel', ['fuel.manage']],
                ['/log2/fleet/costs?tab=costs', 'Transport costs', 'chart-no-axes-combined', ['fleet.reports']],
            ]],
            'fin_payables' => ['Payables & Payments', [
                ['/fin/financials/payables?tab=vouchers', 'Payments', 'banknote', ['disbursement.approve', 'disbursement.release', 'payables.manage']],
                ['/fin/financials/payables?tab=bills', 'Supplier bills', 'receipt', ['payables.manage']],
            ]],
            'fin_receivables' => ['Receivables', [
                ['/fin/financials/receivables?tab=invoices', 'Invoices', 'file-text', ['receivables.manage']],
                ['/fin/financials/receivables?tab=collections', 'Collections', 'banknote', ['receivables.manage']],
                ['/fin/financials/receivables?tab=customers', 'Customers', 'users', ['receivables.manage']],
            ]],
            'fin_ledger' => ['General Ledger', [
                ['/fin/financials/ledger?tab=journal', 'Journal', 'book-open', ['ledger.view']],
                ['/fin/financials/ledger?tab=new', 'New journal entry', 'file-plus', ['ledger.post']],
                ['/fin/financials/ledger?tab=accounts', 'Chart of accounts', 'list-tree', ['ledger.view']],
                ['/fin/financials/ledger?tab=gl', 'Account ledger', 'calculator', ['ledger.view']],
            ]],
            'fin_closing' => ['Month Closing', [
                ['/fin/financials/closing?tab=months', 'Months', 'lock', ['ledger.view', 'ledger.post']],
                ['/fin/financials/closing?tab=bank', 'Bank matching', 'landmark', ['ledger.view', 'ledger.post']],
            ]],
            'fin_reports' => ['Financial Reports', [
                ['/fin/financials/reports?tab=summary', 'Summary', 'chart', ['fin.reports.view']],
                ['/fin/financials/reports?tab=trial', 'Trial balance', 'scale', ['fin.reports.view']],
                ['/fin/financials/reports?tab=income', 'Income statement', 'bar-chart-2', ['fin.reports.view']],
                ['/fin/financials/reports?tab=balance', 'Balance sheet', 'landmark', ['fin.reports.view']],
                ['/fin/financials/reports?tab=aging', 'Aging', 'timer', ['fin.reports.view']],
                ['/fin/financials/reports?tab=tax', 'VAT and withholding', 'receipt', ['fin.reports.view']],
                ['/fin/financials/reports?tab=senior_pwd', 'Senior and PWD sales', 'users', ['fin.reports.view']],
            ]],
            'fin_remittances' => ['Government Remittances', [
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'sss', 'month' => $get('month'), 'year' => $get('year')]), 'SSS contributions (R3)', 'file-text', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'sss_loans', 'month' => $get('month'), 'year' => $get('year')]), 'SSS loans', 'hand-coins', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'philhealth', 'month' => $get('month'), 'year' => $get('year')]), 'PhilHealth RF-1', 'heart', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'pagibig', 'month' => $get('month'), 'year' => $get('year')]), 'Pag-IBIG MCRF', 'file-text', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'pagibig_loans', 'month' => $get('month'), 'year' => $get('year')]), 'Pag-IBIG loans', 'hand-coins', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'other_loans', 'month' => $get('month'), 'year' => $get('year')]), 'Other agency loans', 'hand-coins', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'bir', 'month' => $get('month'), 'year' => $get('year')]), 'BIR 1601-C', 'receipt', ['fin.reports.view']],
                [$tabUrl('/hr4/payroll/remittances', ['module' => 'fin', 'tab' => 'alphalist', 'month' => $get('month'), 'year' => $get('year')]), 'Alphalist (year)', 'users', ['fin.reports.view']],
            ]],
            'announcements' => ['Announcements', [
                ['/shared/announcements/board', 'Announcements and policies', 'megaphone', ['ess.profile.update', 'announcement.manage']],
            ]],
            'payroll' => ['Payroll', [
                ['/hr4/payroll/periods', 'Payroll periods', 'wallet', ['payroll.run', 'payroll.approve', 'payroll.release']],
                ['/hr4/payroll/contributions', 'Rates and tax table', 'percent', ['payroll.run', 'payroll.approve']],
                ['/hr4/payroll/service-charge', 'Service charge', 'heart-handshake', ['payroll.run', 'payroll.approve']],
                ['/hr4/payroll/remittances', 'Remittances', 'landmark', ['payroll.run', 'payroll.approve', 'fin.reports.view']],
            ]],
            'loans' => ['Loans', [
                ['/hr4/loans/requests', 'Loans and cash advances', 'hand-coins', ['loan.approve', 'loan.manage']],
                ['/hr4/loans/my-loans', 'My loans', 'wallet', ['loan.request']],
            ]],
            'compensation' => ['Compensation', [
                ['/hr4/compensation/grades', 'Salary grades', 'layers', ['compensation.manage', 'compensation.approve']],
                ['/hr4/compensation/adjustments', 'Salary adjustments', 'trending-up', ['compensation.manage', 'compensation.approve']],
            ]],
            'benefits' => ['Benefits', [
                ['/hr4/benefits/plans', 'Plans and enrollments', 'heart', ['benefits.manage']],
                ['/hr4/benefits/my-benefits', 'My benefits', 'user', ['benefits.enroll']],
                ['/hr4/diagnostics/requests', 'Diagnostic scheduling', 'stethoscope', ['diagnostic.approve', 'diagnostic.bill']],
            ]],
            'diagnostics' => ['Diagnostic Scheduling', [
                ['/hr4/diagnostics/requests', 'Schedule requests', 'list', ['diagnostic.request', 'diagnostic.approve', 'diagnostic.bill']],
                ['/hr4/diagnostics/new', 'New scheduling form', 'calendar-plus', ['diagnostic.request']],
                ['/hr4/diagnostics/setup', 'Clinic setup', 'map-pin', ['diagnostic.setup']],
                ['/hr4/diagnostics/reports', 'Reports & billing', 'receipt', ['diagnostic.bill']],
            ]],
            'separation' => ['Separation', [
                ['/hr4/separation/requests', 'Separation requests', 'log-out', ['separation.clearance.sign', 'separation.approve']],
            ]],
            'analytics' => ['HR Analytics', [
                ['/hr4/analytics/overview', 'Overview', 'activity', ['analytics.view']],
            ]],
            'rbac' => ['Roles & Permissions', [
                ['/shared/rbac/roles', 'Roles', 'shield', ['role.assign', 'rbac.manage']],
                ['/shared/rbac/matrix', 'Permission matrix', 'key', ['role.assign', 'rbac.manage']],
                ['/shared/rbac/assignments', 'User roles', 'users', ['role.assign', 'rbac.manage']],
                ['/shared/rbac/audit-trail', 'Audit trail', 'scroll-text', ['audit.view']],
            ]],
            // Helpdesk: requests between departments. Settings (categories, SLA rules) are for helpdesk admins.
            'shared_helpdesk' => ['Helpdesk', [
                ['/shared/helpdesk/my-tickets', 'My requests', 'list', ['helpdesk.create']],
                ['/shared/helpdesk/new', 'New request', 'file-plus', ['helpdesk.create']],
                ['/shared/helpdesk/queue', 'Department queue', 'inbox', ['helpdesk.handle', 'helpdesk.admin']],
                ['/shared/helpdesk/sign-in-requests', 'Sign-in requests', 'key', ['helpdesk.admin']],
                ['/shared/helpdesk/dashboard', 'Dashboard', 'bar-chart-2', ['helpdesk.admin']],
                ['/shared/helpdesk/admin', 'Categories and SLA', 'sliders-horizontal', ['helpdesk.admin'], false, ['configure' => true]],
            ]],
            // HR4 201 file. Configure (departments, positions) is for people who edit every employee.
            'employee' => ['Employee', [
                ['/shared/employee/employee', 'Employee masterlist', 'users', ['employee.view'], false, ['scope' => 'department']],
                ['/shared/employee/addemployee', 'Add employee', 'user-plus', ['employee.edit'], false, ['scope' => 'all']],
                ['/shared/employee/job-history', '201 file & job history', 'folder-open', ['employee.view'], false, ['scope' => 'department']],
                ['/shared/employee/government-ids', 'Government IDs', 'shield', ['employee.sensitive.view']],
                ['/shared/employee/department-type', 'Departments', 'building', ['employee.edit'], false, ['scope' => 'all', 'configure' => true]],
                ['/shared/employee/position-type', 'Positions', 'briefcase', ['employee.edit'], false, ['scope' => 'all', 'configure' => true]],
            ]],
            // User accounts: HR3 approvers (department) and account managers (all), as $adminScope() decides.
            'users' => ['User Management', [
                ['/shared/user/user-profile', 'User accounts', 'user', [], false, ['if' => static fn (): bool => $adminScope() !== 'own']],
                ['/shared/user/user-log', 'User log', 'history', [], false, ['if' => static fn (): bool => $adminScope() !== 'own']],
                ['/shared/rbac/audit-trail', 'Audit trail', 'scroll-text', [], false, ['if' => static fn (): bool => $adminScope() !== 'own']],
                ['/shared/user/role-type', 'Role types', 'shield', [], false, ['if' => static fn (): bool => $adminScope() === 'all', 'configure' => true]],
            ]],
            // System settings: export protection for approvers, the rest for account managers, session timeout for Super Admin.
            'settings' => ['Settings', [
                ['/shared/user/pdf-report-password', 'Export protection', 'file-lock', [], false, ['if' => static fn (): bool => $adminScope() !== 'own' || $can('system.settings.manage')]],
                ['/shared/settings/notification-management', 'Notifications', 'bell', [], false, ['if' => static fn (): bool => $adminScope() === 'all']],
                ['/shared/settings/email-notification', 'Email settings', 'mail', [], false, ['if' => static fn (): bool => $adminScope() === 'all']],
                ['/shared/settings/system-health', 'Monitoring & maintenance', 'activity', [], false, ['if' => static fn (): bool => $adminScope() === 'all']],
                ['/shared/settings/security-alerts', 'Security alerts', 'shield-alert', ['security.alerts.receive']],
                ['/shared/settings/discord-management-notification', 'Discord', 'message-square', [], false, ['if' => static fn (): bool => $adminScope() === 'all']],
                ['/shared/settings/system-status', 'System status', 'layout-grid', [], false, ['if' => static fn (): bool => $adminScope() === 'all']],
                ['/shared/settings/session-timeout', 'Session timeout', 'timer', [], false, ['if' => static fn (): bool => $can('system.settings.manage')]],
                ['/shared/settings/approval-rules', 'Approval limits', 'shield-check', ['system.settings.manage']],
                ['/shared/settings/chatbot-review', 'ATIERAbot review', 'bot', [], false, ['if' => static fn (): bool => $can('chatbot.review')]],
            ]],
        ];

        foreach (ConfigurableTypeService::GROUPS as $group => $spec) {
            $tab = [$spec['path'], $spec['label'], $spec['icon'], [$spec['permission']], false,
                ['scope' => $spec['minimum_scope'] ?? 'all', 'configure' => true]];
            $catalog[$spec['module']][1][] = $tab;
            if ($group === 'vehicle_fuel') {
                $catalog['log2_costs'][1][] = $tab;
            }
        }

        return $catalog;
    }

    /**
     * hr_module_tab_visible().
     *
     * @param array<int, mixed> $tab
     */
    public function visible(array $tab): bool
    {
        $options = $tab[5] ?? [];
        if (isset($options['if'])) {
            return (bool) ($options['if'])();
        }
        $minimum = $options['scope'] ?? 'own';
        $visible = false;
        foreach ($tab[3] as $permission) {
            if ($this->access->atLeast($permission, $minimum)) {
                $visible = true;
                break;
            }
        }
        if ($visible && isset($options['unless'])) {
            [$permission, $scope] = $options['unless'];
            $visible = !$this->access->atLeast($permission, $scope);
        }

        return $visible;
    }

    /** hr_module_landing(): a link to a tab this person cannot open goes to the first tab of that module they can. */
    public function landing(string $path): string
    {
        foreach ($this->catalog() as $config) {
            $tabs = $config[1];
            if (!in_array($path, array_column($tabs, 0), true)) {
                continue;
            }
            foreach ($tabs as $tab) {
                if ($tab[0] === $path && $this->visible($tab)) {
                    return $path;
                }
            }
            foreach ($tabs as $tab) {
                if (empty($tab[4]) && empty(($tab[5] ?? [])['configure']) && $this->visible($tab)
                    && $this->access->pageExists((string) $tab[0])) {
                    return $tab[0];
                }
            }

            return $path;
        }

        return $path;
    }

    /** The module's display name ("Shift & Schedule"), or null. */
    public function moduleLabel(string $module): ?string
    {
        $label = $this->catalog()[$module][0] ?? null;

        return $label === null ? null : Shell::say($label);
    }

    /**
     * The tabs one page shows, in main's order, for the current address.
     *
     * @return list<array{href: string, label: string, icon: string, external: bool, configure: bool, active: bool}>
     */
    public function tabs(string $module, string $path): array
    {
        $config = $this->catalog()[$module] ?? null;
        if ($config === null) {
            return [];
        }
        $active = $this->activeIndex($module, $path);
        $tabs = [];
        foreach ($config[1] as $index => $tab) {
            if (!$this->visible($tab) || !$this->access->pageExists((string) $tab[0])) {
                continue;
            }
            $tabs[] = [
                'href' => (string) $tab[0],
                'label' => $this->label($tab),
                'icon' => (string) $tab[2],
                'external' => (bool) ($tab[4] ?? false),
                'configure' => !empty(($tab[5] ?? [])['configure']),
                'active' => $index === $active,
            ];
        }

        return $tabs;
    }

    /** hr_module_active_tab_label(). */
    public function activeLabel(string $module, string $path): ?string
    {
        $index = $this->activeIndex($module, $path);

        return $index === null ? null : $this->label($this->catalog()[$module][1][$index]);
    }

    /** Index of the tab for this address: same path and every query value of the tab; else the first tab of that path when the address has no ?tab. */
    private function activeIndex(string $module, string $path): ?int
    {
        $config = $this->catalog()[$module] ?? null;
        if ($config === null) {
            return null;
        }
        $query = $this->request->query();
        $shown = $this->request->attributes->get(self::SHOWN_TAB);
        if (is_string($shown)) {
            $query['tab'] = $shown;
        }
        $default = null;
        foreach ($config[1] as $index => $tab) {
            if (!empty($tab[4]) || !$this->visible($tab) || !$this->access->pageExists((string) $tab[0])) {
                continue;
            }
            if (rtrim((string) parse_url((string) $tab[0], PHP_URL_PATH), '/') !== rtrim($path, '/')) {
                continue;
            }
            $tabQuery = [];
            parse_str((string) parse_url((string) $tab[0], PHP_URL_QUERY), $tabQuery);
            $matches = true;
            foreach ($tabQuery as $key => $value) {
                if (!array_key_exists($key, $query) || !is_scalar($query[$key]) || !is_string($value) || (string) $query[$key] !== $value) {
                    $matches = false;
                    break;
                }
            }
            if ($matches) {
                return $index;
            }
            if ($default === null && !array_key_exists('tab', $query)) {
                $default = $index;
            }
        }

        return $default;
    }

    /** @param array<int, mixed> $tab */
    private function label(array $tab): string
    {
        return Shell::say($tab[1] instanceof \Closure ? (string) ($tab[1])() : (string) $tab[1]);
    }
}
