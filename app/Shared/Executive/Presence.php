<?php

namespace App\Shared\Executive;

use App\Models\User;
use App\Support\Db;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Where each signed-in person is in the system right now, for the Live Office (legacy app/Shared/Executive/presence.php).
 * ONE row per person in user_presence: the page they opened last. A new page overwrites it, so there is no history, and
 * only the path is stored (e.g. "hr1/recognition/wall.php"), never the ?query part, which can hold record IDs. The same
 * page is saved again at most every 5 minutes. Times are UTC. Laravel pages are stored with ".php" added, the same key
 * the legacy pages used, so the page titles and rooms stay the same after a page moves to Laravel.
 */
final class Presence
{
    /** Seconds before the same page is saved again (it keeps the person "seen"; people are forgotten after 15 minutes). */
    public const RESAVE = 300;

    /** Department folders and their module folders (app_department_modules()). */
    public const DEPARTMENT_MODULES = [
        'hr1' => ['recruitment', 'applicants', 'onboarding', 'performance', 'recognition'],
        'hr2' => ['competency', 'learning', 'training', 'succession', 'ess'],
        'hr3' => ['shift', 'staffing', 'time-attendance', 'time-check', 'leave', 'overtime', 'timesheet', 'claims'],
        'hr4' => ['payroll', 'loans', 'compensation', 'benefits', 'diagnostics', 'separation', 'analytics'],
        'adm' => ['administrative'],
        'core1' => ['hotel'],
        'core2' => ['restaurant'],
        'log1' => ['logistics'],
        'log2' => ['fleet'],
        'fin' => ['financials'],
        'shared' => ['employee', 'announcements', 'approvals', 'helpdesk', 'executive', 'rbac', 'settings', 'user'],
    ];

    /** hr_module_pages(): page => title, for the Live Office's "viewing" text. */
    private const TITLES = [
        'hr1/recruitment/requisitions.php' => 'Manpower requisitions',
        'hr1/recruitment/postings.php' => 'Job postings',
        'hr1/applicants/pipeline.php' => 'Applicant pipeline',
        'hr1/applicants/interviews.php' => 'Interviews',
        'hr1/applicants/offers.php' => 'Job offers',
        'hr1/onboarding/tasks.php' => 'Onboarding tasks',
        'hr1/onboarding/requirements.php' => 'Pre-employment requirements',
        'hr1/performance/appraisals.php' => 'Performance appraisals',
        'hr1/performance/my-appraisal.php' => 'My appraisal (self-review)',
        'hr1/performance/probation.php' => 'Probation reviews',
        'hr1/recognition/wall.php' => 'Recognition wall',
        'hr2/competency/assessments.php' => 'Competencies',
        'hr2/learning/courses.php' => 'Courses (LMS)',
        'hr2/learning/my-learning.php' => 'My learning',
        'hr2/training/sessions.php' => 'Training sessions',
        'hr2/succession/plans.php' => 'Succession plans',
        'hr2/ess/home.php' => 'Self-Service home',
        'hr2/ess/documents.php' => 'Document requests (COE, BIR 2316, payslip copy)',
        'hr2/ess/profile-requests.php' => 'Profile change requests',
        'hr3/overtime/requests.php' => 'Overtime requests',
        'hr3/overtime/official-business.php' => 'Official business',
        'hr3/staffing/planner.php' => 'Staffing planner (staff needed from occupancy and banquets)',
        'shared/executive/dashboard.php' => 'Owner / GM dashboard (all departments)',
        'shared/executive/live-office.php' => 'Live Office (3D staff and department activity)',
        'shared/approvals/inbox.php' => 'My approvals (everything waiting for my decision)',
        'shared/announcements/board.php' => 'Announcements and policies',
        'hr2/ess/payslips.php' => 'My payslips',
        'hr4/loans/my-loans.php' => 'My loans and cash advances',
        'hr4/loans/requests.php' => 'Loans and cash advances (HR)',
        'hr2/ess/resign.php' => 'Resignation',
        'hr4/benefits/my-benefits.php' => 'My benefits',
        'shared/employee/job-history.php' => '201 file and job history',
        'shared/employee/government-ids.php' => 'Government IDs',
        'hr4/payroll/periods.php' => 'Payroll periods',
        'hr4/payroll/service-charge.php' => 'Service charge sharing (RA 11360)',
        'hr4/payroll/remittances.php' => 'Government remittances (SSS R3, PhilHealth RF-1, Pag-IBIG MCRF, BIR 1601-C, alphalist)',
        'hr4/payroll/contributions.php' => 'Payroll rates and tax table',
        'hr4/compensation/grades.php' => 'Salary grades',
        'hr4/compensation/adjustments.php' => 'Salary adjustments',
        'hr4/benefits/plans.php' => 'Benefit plans',
        'hr4/diagnostics/requests.php' => 'Digital diagnostic scheduling (check-up requests)',
        'hr4/diagnostics/new.php' => 'New diagnostic scheduling form',
        'hr4/diagnostics/setup.php' => 'Diagnostic clinic setup (branches and packages)',
        'hr4/diagnostics/reports.php' => 'Diagnostic reports and billing (SOA)',
        'hr4/separation/requests.php' => 'Separations and clearance',
        'hr4/analytics/overview.php' => 'HR analytics',
        'adm/administrative/facilities.php' => 'Facilities reservation',
        'adm/administrative/records.php' => 'Documents and records',
        'adm/administrative/legal.php' => 'Legal: contracts, permits and cases',
        'adm/administrative/visitors.php' => 'Visitor management',
        'log1/logistics/requests.php' => 'Purchase requests (PR)',
        'log1/logistics/orders.php' => 'Purchase orders and receiving',
        'log1/logistics/suppliers.php' => 'Suppliers',
        'log1/logistics/inventory.php' => 'Inventory and storeroom requests',
        'log1/logistics/assets.php' => 'Assets and maintenance',
        'log1/logistics/documents.php' => 'Logistics documents',
        'core1/hotel/frontdesk.php' => 'Front desk: check-in, folio, check-out',
        'core1/hotel/reservations.php' => 'Hotel reservations and online booking requests',
        'core1/hotel/rooms.php' => 'Rooms and rates',
        'core1/hotel/housekeeping.php' => 'Housekeeping',
        'core1/hotel/lost-found.php' => 'Lost & Found: report a found item, guest inquiries',
        'core1/hotel/website.php' => 'Guest website: hotel details and photos',
        'core1/hotel/guests.php' => 'Guests and feedback',
        'core2/restaurant/pos.php' => 'Restaurant POS',
        'core2/restaurant/kitchen.php' => 'Kitchen display',
        'core2/restaurant/qr.php' => 'QR orders: digital room service and QR table ordering',
        'core2/restaurant/tables.php' => 'Restaurant tables and bookings',
        'core2/restaurant/menu.php' => 'Menu and recipes',
        'core2/restaurant/banquets.php' => 'Banquets and events',
        'log2/fleet/trips.php' => 'Vehicle trips (request a van or driver)',
        'log2/fleet/vehicles.php' => 'Vehicles and drivers',
        'log2/fleet/costs.php' => 'Fuel and transport costs',
        'fin/financials/payables.php' => 'Supplier bills (accounts payable)',
        'fin/financials/receivables.php' => 'Receivables and collections',
        'fin/financials/ledger.php' => 'General ledger and chart of accounts',
        'fin/financials/closing.php' => 'Month closing and bank matching',
        'fin/financials/budgets.php' => 'Budgets',
        'fin/financials/reports.php' => 'Financial reports',
        'shared/rbac/assignments.php' => 'Roles and permissions',
        'shared/rbac/audit-trail.php' => 'Audit trail (user activity log)',
    ];

    /** @return array<string, string> */
    public static function titles(): array
    {
        return self::TITLES;
    }

    /** The stored key of a request's page: its path with ".php" ("hr1/recognition/wall.php"), or null when it is not a page. */
    public static function page(Request $request): ?string
    {
        $path = trim($request->path(), '/');
        if ($path === '') {
            return null;
        }
        $page = str_ends_with($path, '.php') ? $path : $path.'.php';

        return preg_match('~^[A-Za-z0-9_./-]{1,190}$~', $page) ? $page : null;
    }

    /** app_audit_page_module(): the module folder of a page (the folder inside the department folder). */
    public static function module(string $page): string
    {
        if (in_array($page, ['index.php', 'logout.php'], true)) {
            return 'auth';
        }
        if (! str_contains($page, '/')) {
            return 'system';
        }
        $parts = explode('/', $page);

        return isset(self::DEPARTMENT_MODULES[$parts[0]]) && count($parts) >= 3 ? $parts[1] : $parts[0];
    }

    /** hr_presence_touch(): note the page this request shows; the same page again within RESAVE seconds is skipped. */
    public function touch(Request $request, User $user): void
    {
        $page = self::page($request);
        if ($page === null) {
            return;
        }
        $last = $request->session()->get('hr_presence');
        if (is_array($last) && ($last['page'] ?? '') === $page && time() - (int) ($last['at'] ?? 0) < self::RESAVE) {
            return;
        }
        $request->session()->put('hr_presence', ['page' => $page, 'at' => time()]); // also after a failure, so it is not retried on every page
        $this->save((string) $user->user_id, $page, self::module($page));
    }

    /** hr_presence_save(): the person's current page; opened_at only moves when the page is a different one. */
    public function save(string $userId, string $page, string $module, ?CarbonImmutable $now = null): void
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc()->format('Y-m-d H:i:s');
        $module = substr($module, 0, 48);
        $current = Db::one('SELECT page FROM user_presence WHERE user_id = ?', [$userId]);
        if ($current === null) {
            Db::exec('INSERT INTO user_presence (user_id, page, module, opened_at, seen_at) VALUES (?, ?, ?, ?, ?)', [$userId, $page, $module, $now, $now]);
        } elseif ($current['page'] === $page) {
            Db::exec('UPDATE user_presence SET module = ?, seen_at = ? WHERE user_id = ?', [$module, $now, $userId]);
        } else {
            Db::exec('UPDATE user_presence SET page = ?, module = ?, opened_at = ?, seen_at = ? WHERE user_id = ?', [$page, $module, $now, $now, $userId]);
        }
    }

    /**
     * lo_presence_rows(): pages seen in the last 15 minutes, with how long each has been open (age, seconds).
     *
     * @return list<array<string, mixed>>
     */
    public function open(?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now('UTC'))->utc();
        $rows = Db::all('SELECT user_id, page, module, opened_at FROM user_presence WHERE seen_at >= ?', [$now->subMinutes(15)->format('Y-m-d H:i:s')]);

        return array_map(static fn (array $r): array => [
            'user_id' => $r['user_id'], 'page' => $r['page'], 'module' => $r['module'],
            'age' => $now->getTimestamp() - CarbonImmutable::parse((string) $r['opened_at'], 'UTC')->getTimestamp(),
        ], $rows);
    }
}
