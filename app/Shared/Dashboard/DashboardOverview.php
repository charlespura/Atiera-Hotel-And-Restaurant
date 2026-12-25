<?php

namespace App\Shared\Dashboard;

use App\Fin\Financials\HrVoucherSync;
use App\Fin\Financials\PayablesService;
use App\Log1\Logistics\StockLedger;
use App\Log2\Fleet\VehicleService;
use App\Models\User;
use App\Shared\Approvals\ApprovalInbox;
use App\Shared\Navigation\PageAccess;
use App\Shared\Notifications\NotificationRoutes;
use App\Support\Access;
use App\Support\Db;
use App\Support\Format;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Home dashboard: the department figures and "Needs your attention" (legacy dash_overview() and
 * dash_quick_actions() in app/Shared/dashboard.php). Each one is shown only when the person has its permission,
 * and counts follow the permission scope. Approvals come from My approvals (App\Shared\Approvals\ApprovalInbox),
 * so nothing is counted twice. A block whose module is not installed is left out; the rest still show.
 *
 * Links are the old addresses: each still opens, as the legacy page or a redirect to its Laravel page.
 */
final class DashboardOverview
{
    /** Filter chips of the department snapshot: key => [label, department codes]. */
    public const GROUPS = [
        'hr' => ['People', ['HR1', 'HR2', 'HR3', 'HR4']],
        'admin' => ['Administrative', ['ADM']],
        'hotel' => ['Hotel', ['CORE1']],
        'restaurant' => ['Restaurant', ['CORE2']],
        'logistics' => ['Logistics', ['LOG1', 'LOG2']],
        'finance' => ['Finance', ['FIN']],
    ];

    /** The approval permissions (HR_APPROVAL_PERMISSIONS): anyone holding one has My approvals. */
    public const APPROVAL_PERMISSIONS = [
        'leave.approve', 'overtime.approve', 'ob.approve', 'claims.approve', 'timesheet.approve', 'schedule.manage', 'attendance.correction.approve',
        'recruitment.requisition.approve', 'recruitment.offer.approve', 'probation.review.approve', 'performance.review', 'performance.manage',
        'ess.request.approve', 'document.manage', 'compensation.approve', 'benefits.manage', 'separation.approve', 'diagnostic.approve',
        'loan.approve', 'payroll.approve', 'facility.manage', 'purchase.approve', 'budget.check', 'purchase.po.approve', 'inventory.manage',
        'disbursement.approve', 'disbursement.release', 'ledger.approve', 'reservation.manage', 'table.manage', 'trip.dispatch',
        'onboarding.document.verify', 'supplier.manage', 'banquet.manage', 'lostfound.dispose',
    ];

    private User $user;

    /** @var array{roles: list<string>, permissions: array<string, string>, employee_id: ?string, department_id: ?string, covering: list<array{0: string, 1: string}>} */
    private array $me;

    public function __construct(
        private Access $access,
        private PageAccess $pages,
        private ApprovalInbox $approvals,
    ) {}

    public static function groupOf(string $department): string
    {
        foreach (self::GROUPS as $key => [, $codes]) {
            if (in_array($department, $codes, true)) {
                return $key;
            }
        }

        return 'other';
    }

    public function hasApprovals(User $user): bool
    {
        return (bool) array_intersect_key($this->access->for($user)['permissions'], array_flip(self::APPROVAL_PERMISSIONS));
    }

    /**
     * ['cards' => figures for the department snapshot, 'todos' => things waiting for this person,
     *  'approvals' => items in My approvals, 'covering' => approvers this person covers for].
     * Card: dept, group, label, value, note, href, icon, tone, alert. To-do: dept, label, count, note, href, icon, tone, overdue, approval.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        $this->user = $user;
        $this->me = $this->access->for($user);
        $result = ['cards' => [], 'todos' => [], 'approvals' => 0, 'covering' => $this->me['covering']];
        if ($this->me['permissions'] === []) {
            return $result; // no roles: no department cards
        }
        $cards = [];
        $todos = [];
        $dept = (string) ($this->me['department_id'] ?? '');
        $empId = (string) ($this->me['employee_id'] ?? '');
        $userId = (string) $user->user_id;
        $scope = fn (string $permission): array => $this->access->scopeWhere($user, $permission, 'e');
        $card = function (string $code, string $label, mixed $value, string $note, string $path, string $icon, string $tone = 'neutral', bool $alert = false) use (&$cards): void {
            if ($this->pages->exists($path)) {
                $cards[] = ['dept' => $code, 'group' => self::groupOf($code), 'label' => $label, 'value' => (string) $value, 'note' => $note,
                    'href' => $path, 'icon' => $icon, 'tone' => $tone, 'alert' => $alert];
            }
        };
        $todo = function (string $code, string $label, int $count, string $note, string $path, string $icon, string $tone = 'warning') use (&$todos): void {
            if ($count > 0 && $this->pages->exists($path)) {
                $todos[] = ['dept' => $code, 'label' => $label, 'count' => $count, 'note' => $note, 'href' => $path,
                    'icon' => $icon, 'tone' => $tone, 'overdue' => false, 'approval' => false];
            }
        };

        // My approvals: every request waiting for this person's decision, all departments (one row per kind).
        if ($this->hasApprovals($user)) {
            try {
                $limit = $this->approvals->escalationDays();
                foreach ($this->approvals->forMe($user, 1) as $group) {
                    $age = ApprovalInbox::age($group['items'][0]['since'] ?? null);
                    $meta = NotificationRoutes::meta((string) $group['source']);
                    $todos[] = ['dept' => $meta['department'], 'label' => $group['label'], 'count' => (int) $group['count'],
                        'note' => __('Waiting for your decision · oldest :value1', ['value1' => $age === 0 ? 'today' : $age.' day'.($age === 1 ? '' : 's')]),
                        'href' => $group['link'] ?? '/shared/approvals/inbox.php', 'icon' => $meta['icon'],
                        'tone' => $age >= $limit ? 'danger' : 'warning', 'overdue' => $age >= $limit, 'approval' => true];
                    $result['approvals'] += (int) $group['count'];
                }
            } catch (Throwable $error) {
                $this->skip('approvals', $error);
            }
        }

        // HR1 · Recruitment, onboarding and performance
        try {
            if ($this->canAny('recruitment.requisition.approve', 'recruitment.job.manage', 'recruitment.requisition.create')) {
                $deptOnly = ! $this->atLeast('recruitment.requisition.approve', 'all') && ! $this->atLeast('recruitment.job.manage', 'all');
                $where = $deptOnly ? ' AND jr.department_id = ?' : '';
                $params = $deptOnly ? [$dept] : [];
                $open = (int) Db::val("SELECT COUNT(*) FROM job_postings jp JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE jp.status = 'Published'$where", $params);
                $pending = (int) Db::val("SELECT COUNT(*) FROM job_requisitions jr WHERE jr.status = 'Pending'$where", $params);
                $card('HR1', __('Open job postings'), $open, __(':value1 requisition(s) pending approval', ['value1' => $pending]), $this->recruitmentLanding(), 'briefcase', 'info');
            }
            if ($this->can('recruitment.application.view')) {
                [$sql, $params] = $this->applicationScope();
                $active = (int) Db::val("SELECT COUNT(*) FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                                         WHERE a.stage IN ('New','Screening','Shortlisted','Assessment','Interview','Offer') AND $sql", $params);
                $fresh = (int) Db::val("SELECT COUNT(*) FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                                        WHERE a.stage = 'New' AND $sql", $params);
                $card('HR1', __('Applicants in progress'), $active, __(':value1 new, not screened yet', ['value1' => $fresh]), '/hr1/applicants/pipeline.php', 'user-search', 'purple');
                $todo('HR1', __('New applicants to screen'), $fresh, __('Applied and not screened yet'), '/hr1/applicants/pipeline.php', 'user-search', 'info');
            }
            if ($this->can('recruitment.interview.feedback')) {
                $scorecards = (int) Db::val("SELECT COUNT(*) FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id
                                             WHERE ip.employee_id = ? AND ip.submitted_at IS NULL AND i.status <> 'Cancelled' AND i.scheduled_at <= NOW()", [$empId]);
                $todo('HR1', __('Interview scorecards to submit'), $scorecards, __('Interviews you sat on'), '/hr1/applicants/pipeline.php', 'clipboard-pen', 'warning');
            }
            if ($this->atLeast('onboarding.task.view', 'department')) {
                [$sql, $params] = $scope('onboarding.task.view');
                $row = Db::one("SELECT COUNT(DISTINCT t.employee_id) people, COALESCE(SUM(t.due_date < CURDATE()), 0) overdue FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
                                WHERE t.completed_at IS NULL AND $sql", $params);
                $card('HR1', __('New hires onboarding'), (int) $row['people'], __(':value1 overdue task(s)', ['value1' => (int) $row['overdue']]), '/hr1/onboarding/tasks.php', 'clipboard-check', 'success', (int) $row['overdue'] > 0);
                $todo('HR1', __('Overdue onboarding tasks'), (int) $row['overdue'], __('New hires waiting on a past-due step'), '/hr1/onboarding/tasks.php', 'clipboard-check', 'danger');
            }
            if ($this->canAny('probation.review.submit', 'probation.review.approve')) {
                [$sql, $params] = $this->scope('probation.review.approve') === 'all' ? ['1 = 1', []] : $scope('probation.review.submit');
                $due = (int) Db::val("SELECT COUNT(*) FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
                                      WHERE r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND e.status IN (1,2) AND $sql", $params);
                $card('HR1', __('Probation reviews due'), $due, __('Due within 30 days'), '/hr1/performance/probation.php', 'award', 'warning');
                if ($this->can('probation.review.submit')) {
                    [$sql, $params] = $scope('probation.review.submit');
                    $mine = (int) Db::val("SELECT COUNT(*) FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
                                           WHERE r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND e.status IN (1,2) AND e.employee_id <> ? AND $sql", [$empId, ...$params]);
                    $todo('HR1', __('Probation reviews to write'), $mine, __('Due within 7 days'), '/hr1/performance/probation.php', 'award', 'warning');
                }
            }
            if ($this->canAny('performance.review', 'performance.manage')) {
                [$sql, $params] = $this->scope('performance.manage') === 'all' ? ['1 = 1', []] : $scope('performance.review');
                $toDo = (int) Db::val("SELECT COUNT(*) FROM appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id AND c.status = 'Open'
                                       JOIN employees e ON e.employee_id = a.employee_id WHERE a.status IN ('Goal setting','Manager review','Returned') AND e.employee_id <> ? AND $sql", [$empId, ...$params]);
                $card('HR1', __('Appraisals in progress'), $toDo, __('Open cycle · goals or ratings not done'), '/hr1/performance/appraisals.php', 'target', 'warning');
            }
        } catch (Throwable $error) {
            $this->skip('HR1', $error);
        }

        // HR2 · Training
        try {
            if ($this->can('training.session.manage')) {
                $upcoming = (int) Db::val("SELECT COUNT(*) FROM training_sessions WHERE status = 'Scheduled' AND starts_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 14 DAY)");
                $incomplete = (int) Db::val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
                                             WHERE c.is_mandatory = 1 AND x.status <> 'Completed' AND e.status IN (1,2)");
                $card('HR2', __('Training next 14 days'), $upcoming, __(':value1 required course(s) not finished', ['value1' => $incomplete]), '/hr2/training/sessions.php', 'graduation-cap', 'purple');
            }
        } catch (Throwable $error) {
            $this->skip('HR2', $error);
        }

        // HR4 · Payroll, check-ups and separations (approvals themselves are in My approvals)
        try {
            if ($this->canAny('payroll.run', 'payroll.approve', 'payroll.release')) {
                $period = Db::one('SELECT name, status, computed_by FROM payroll_periods ORDER BY start_date DESC LIMIT 1');
                $next = 'Create the next period';
                if ($period) {
                    $next = match ($period['status']) {
                        'Open' => $this->can('payroll.run') ? 'Ready to compute' : 'Not computed yet',
                        'Computed' => $this->can('payroll.approve') && $period['computed_by'] !== $userId ? 'Waiting for your approval' : 'Waiting for approval',
                        'Approved' => $this->can('payroll.release') ? 'Ready for you to release' : 'Waiting for Finance to release',
                        default => 'Released',
                    };
                    if ($period['status'] === 'Open' && $this->can('payroll.run')) {
                        $todo('HR4', __('Payroll to compute'), 1, (string) $period['name'], '/hr4/payroll/periods.php', 'calculator', 'info');
                    }
                    if ($period['status'] === 'Approved' && $this->can('payroll.release')) {
                        $todo('HR4', __('Payroll to release'), 1, __(':value1 · approved', ['value1' => $period['name']]), '/hr4/payroll/periods.php', 'banknote', 'warning');
                    }
                }
                $card('HR4', __('Payroll · :value1', ['value1' => $period['name'] ?? 'no period']), $period['status'] ?? '—', $next, '/hr4/payroll/periods.php', 'wallet', 'info');
            }
            if ($this->can('diagnostic.bill')) {
                $toBill = (int) Db::val("SELECT COUNT(*) FROM diag_requests WHERE status = 'Completed'");
                $todo('HR4', __('Check-ups to bill (SOA)'), $toBill, __('Completed check-ups without a statement of account'), '/hr4/diagnostics/requests.php?status=Completed', 'stethoscope', 'info');
            }
            if ($this->canAny('separation.approve', 'separation.clearance.sign')) {
                [$sql, $params] = $this->scope('separation.approve') === 'all' ? ['1 = 1', []] : $scope('separation.clearance.sign');
                $row = Db::one("SELECT COALESCE(SUM(s.status = 'Pending'), 0) pending, COALESCE(SUM(s.status = 'Clearance'), 0) clearance FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE $sql", $params);
                $card('HR4', __('Separations in progress'), (int) $row['pending'] + (int) $row['clearance'], __(':value1 to approve · :value2 in clearance', ['value1' => (int) $row['pending'], 'value2' => (int) $row['clearance']]), '/hr4/separation/requests.php', 'log-out', 'danger');
            }
        } catch (Throwable $error) {
            $this->skip('HR4', $error);
        }

        // ADM · Administrative
        try {
            if ($this->can('visitor.manage')) {
                $row = Db::one("SELECT COALESCE(SUM(status = 'Inside'), 0) inside, COALESCE(SUM(status = 'Expected' AND DATE(expected_at) = CURDATE()), 0) expected FROM visitors");
                $card('ADM', __('Visitors inside'), (int) $row['inside'], __(':value1 more expected today', ['value1' => (int) $row['expected']]), '/adm/administrative/visitors.php', 'id-card', 'info');
            }
            if ($this->can('legal.view')) {
                $legalWhere = $this->scope('legal.view') === 'all' ? '' : ' AND department_id = ?';
                $row = Db::one("SELECT COALESCE(SUM(end_date < CURDATE()), 0) expired, COALESCE(SUM(end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)), 0) soon
                                 FROM legal_matters WHERE status = 'Open' AND end_date IS NOT NULL$legalWhere", $legalWhere ? [$dept] : []);
                $card('ADM', __('Contracts and permits'), (int) $row['expired'] + (int) $row['soon'], __(':value1 expiring in 30 days · :value2 expired', ['value1' => (int) $row['soon'], 'value2' => (int) $row['expired']]), '/adm/administrative/legal.php', 'scale', 'warning', (int) $row['expired'] > 0);
                $todo('ADM', __('Expired contracts or permits'), (int) $row['expired'], __('Renew or close them'), '/adm/administrative/legal.php', 'scale', 'danger');
                $todo('ADM', __('Contracts or permits expiring'), (int) $row['soon'], __('Within 30 days'), '/adm/administrative/legal.php', 'scale', 'warning');
            }
            if ($this->can('records.manage')) {
                $due = (int) Db::val("SELECT COUNT(*) FROM records_documents WHERE status <> 'Disposed' AND dispose_after <= CURDATE()");
                $card('ADM', __('Records due for disposal'), $due, __('Retention period ended'), '/adm/administrative/records.php', 'archive', 'neutral');
                $todo('ADM', __('Records to dispose of'), $due, __('Retention period ended'), '/adm/administrative/records.php', 'archive', 'info');
            }
        } catch (Throwable $error) {
            $this->skip('ADM', $error);
        }

        // LOG1 · Logistics and FIN · Financials
        try {
            if ($this->canAny('purchase.approve', 'budget.check', 'purchase.order', 'purchase.po.approve')) {
                $waiting = [];
                if ($this->can('purchase.approve')) {
                    [$sql, $params] = $this->scope('purchase.approve') === 'all' ? ['1 = 1', []] : ['department_id = ?', [$dept]];
                    $waiting['to approve'] = (int) Db::val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Pending' AND employee_id <> ? AND $sql", [$empId, ...$params]);
                }
                if ($this->can('budget.check')) {
                    $waiting['budget check'] = (int) Db::val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Budget check'");
                }
                if ($this->can('purchase.order')) {
                    $waiting['to order'] = (int) Db::val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Approved'");
                    $todo('LOG1', __('Approved requests to order'), $waiting['to order'], __('Turn them into purchase orders'), '/log1/logistics/requests.php', 'shopping-cart', 'info');
                }
                if ($this->can('purchase.po.approve')) {
                    $waiting['PO to approve'] = (int) Db::val("SELECT COUNT(*) FROM purchase_orders WHERE status = 'Pending approval'");
                }
                $card('LOG1', __('Purchasing'), array_sum($waiting), implode(' · ', array_map(static fn ($k, $v) => "$v $k", array_keys($waiting), $waiting)), '/log1/logistics/requests.php', 'shopping-cart', 'info');
            }
            if ($this->can('inventory.manage')) {
                $low = count(app(StockLedger::class)->lowStock());
                $receive = (int) Db::val("SELECT COUNT(*) FROM purchase_orders WHERE status IN ('Issued', 'Partially received')");
                $issue = (int) Db::val("SELECT COUNT(*) FROM stock_requests WHERE status IN ('Pending', 'Partially issued')");
                $card('LOG1', __('Low stock items'), $low, __(':value1 deliveries expected · :value2 request(s) to issue', ['value1' => $receive, 'value2' => $issue]), '/log1/logistics/inventory.php', 'package', 'warning', $low > 0);
                $todo('LOG1', __('Items at or below reorder level'), $low, __('Request or order more'), '/log1/logistics/inventory.php', 'package', 'warning');
            }
            if ($this->can('maintenance.manage')) {
                $row = Db::one("SELECT COUNT(*) n, COALESCE(SUM(priority IN ('High', 'Urgent')), 0) urgent FROM maintenance_orders WHERE status IN ('Open', 'In progress')");
                $card('LOG1', __('Open work orders'), (int) $row['n'], __(':value1 high or urgent', ['value1' => (int) $row['urgent']]), '/log1/logistics/assets.php?tab=maintenance', 'wrench', 'warning');
                $todo('LOG1', __('High or urgent work orders'), (int) $row['urgent'], __('Open or in progress'), '/log1/logistics/assets.php?tab=maintenance', 'wrench', 'danger');
            }
            if ($this->canAny('disbursement.approve', 'disbursement.release')) {
                app(HrVoucherSync::class)->sync(); // approved HR payments become FIN vouchers, as on the FIN pages
                $queue = PayablesService::queueCounts();
                $due = (float) Db::val("SELECT COALESCE(SUM(net_amount), 0) FROM fin_vouchers WHERE status IN ('Pending approval', 'Approved')");
                $card('FIN', __('Payments waiting'), Format::money($due), __(':value1 to approve · :value2 to release', ['value1' => $queue['to_approve'], 'value2' => $queue['to_release']]), '/fin/financials/payables.php', 'banknote', 'success');
            }
            if ($this->can('fin.reports.view')) {
                $cash = (float) Db::val("SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id
                                         JOIN fin_accounts a ON a.account_code = l.account_code WHERE j.status = 'Posted' AND a.is_cash = 1");
                $ar = (float) Db::val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid') AND due_date < CURDATE()");
                $card('FIN', __('Cash and bank'), Format::money($cash), __('Overdue receivables :value1', ['value1' => Format::money($ar)]), '/fin/financials/reports.php', 'landmark', 'success');
            }
        } catch (Throwable $error) {
            $this->skip('LOG1 / FIN', $error);
        }

        // CORE1 · Hotel, CORE2 · Restaurant, LOG2 · Fleet
        try {
            if ($this->can('executive.dashboard.view')) {
                $rooms = max(1, (int) Db::val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
                $inHouse = (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'");
                $card('CORE1', __('Occupancy tonight'), round($inHouse / $rooms * 100).'%', __(':value1 of :value2 rooms · open the GM dashboard', ['value1' => $inHouse, 'value2' => $rooms]), '/shared/executive/dashboard.php', 'bed-double', 'info');
            }
            if ($this->can('frontdesk.manage')) {
                $row = Db::one("SELECT COALESCE(SUM(status = 'Confirmed' AND arrival <= CURDATE()), 0) arrivals, COALESCE(SUM(status = 'Checked in' AND departure <= CURDATE()), 0) departures,
                                      COALESCE(SUM(status = 'Checked in'), 0) inhouse FROM hotel_reservations");
                $card('CORE1', __('Front desk today'), (int) $row['arrivals'] + (int) $row['departures'], __(':value1 arrivals · :value2 departures · :value3 in house', ['value1' => (int) $row['arrivals'], 'value2' => (int) $row['departures'], 'value3' => (int) $row['inhouse']]), '/core1/hotel/frontdesk.php', 'concierge-bell', 'info');
                $todo('CORE1', __('Guests to check in'), (int) $row['arrivals'], __('Arriving today or earlier'), '/core1/hotel/frontdesk.php', 'log-in', 'info');
                $todo('CORE1', __('Guests to check out'), (int) $row['departures'], __('Departing today or earlier'), '/core1/hotel/frontdesk.php', 'log-out', 'info');
            }
            if ($this->can('reservation.manage')) {
                $requests = (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'");
                $card('CORE1', __('Online booking requests'), $requests, ($requests ? __('Waiting for confirmation') : __('None waiting')), '/core1/hotel/reservations.php', 'calendar-check', 'info');
            }
            if ($this->can('housekeeping.manage')) {
                $row = Db::one("SELECT (SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1 AND housekeeping_status = 'Dirty') dirty,
                                      (SELECT COUNT(*) FROM hotel_hk_tasks WHERE task_date = CURDATE() AND status IN ('Pending', 'In progress')) open,
                                      (SELECT COUNT(*) FROM hotel_hk_tasks WHERE task_date = CURDATE() AND status = 'Done') inspect");
                $card('CORE1', __('Housekeeping tasks today'), (int) $row['open'], __(':value1 dirty rooms · :value2 to inspect', ['value1' => (int) $row['dirty'], 'value2' => (int) $row['inspect']]), '/core1/hotel/housekeeping.php', 'sparkles', 'purple');
                $todo('CORE1', __('Rooms to inspect'), (int) $row['inspect'], __('Cleaned today, waiting for inspection'), '/core1/hotel/housekeeping.php', 'sparkles', 'info');
                $todo('CORE1', __('Dirty rooms'), (int) $row['dirty'], __('Assign a room attendant'), '/core1/hotel/housekeeping.php', 'bed-double', 'warning');
            }
            if ($this->can('lostfound.manage')) {
                $row = Db::one("SELECT (SELECT COUNT(*) FROM lost_items WHERE status IN ('In storage', 'Matched')) stored,
                                      (SELECT COUNT(*) FROM lost_items WHERE status = 'Reported') to_receive,
                                      (SELECT COUNT(*) FROM lost_inquiries WHERE status = 'Open') inquiries");
                $card('CORE1', __('Lost & Found'), (int) $row['stored'], __('items in storage · :value1 guest inquiries open', ['value1' => (int) $row['inquiries']]), '/core1/hotel/lost-found.php', 'search', 'info');
                $todo('CORE1', __('Found items to receive'), (int) $row['to_receive'], __('Logged by staff, not yet at the desk'), '/core1/hotel/lost-found.php?tab=storage', 'package', 'warning');
                $todo('CORE1', __('Guests looking for an item'), (int) $row['inquiries'], __('Match or close their inquiry'), '/core1/hotel/lost-found.php?tab=inquiries', 'message-square', 'info');
            }
            if ($this->can('schedule.manage') && Db::val('SELECT 1 FROM hotel_rooms LIMIT 1')) {
                // CORE1/CORE2 → HR3: plan staff for the busiest nights and the banquets coming up.
                $forecast = $this->hotelForecast(7);
                $peakDate = date('Y-m-d');
                foreach ($forecast as $date => $night) {
                    if ($night['pct'] > $forecast[$peakDate]['pct']) {
                        $peakDate = $date;
                    }
                }
                $events = Db::one("SELECT COUNT(*) n, COALESCE(SUM(pax), 0) pax FROM rest_events WHERE status = 'Confirmed' AND event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
                $card('HR3', __('Staffing outlook (7 days)'), $forecast[$peakDate]['pct'].'%', __('Busiest night :value1 · :value2 banquet(s), :value3 guests', ['value1' => Format::date($peakDate, 'D M j'), 'value2' => (int) $events['n'], 'value3' => (int) $events['pax']]), '/hr3/staffing/planner.php', 'trending-up', 'purple');
            }
            if ($this->can('pos.supervise')) {
                $row = Db::one("SELECT COUNT(*) n, COALESCE(SUM(total), 0) total FROM rest_orders WHERE status IN ('Paid', 'Charged to room') AND DATE(closed_at) = CURDATE()");
                $open = (int) Db::val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open'");
                $card('CORE2', __('Restaurant sales today'), Format::money($row['total']), __(':value1 bills · :value2 open orders', ['value1' => (int) $row['n'], 'value2' => $open]), '/core2/restaurant/pos.php', 'utensils', 'warning');
            }
            if ($this->can('trip.dispatch')) {
                $row = Db::one("SELECT COALESCE(SUM(status = 'Requested'), 0) requested, COALESCE(SUM(status IN ('Approved', 'Dispatched') AND DATE(depart_at) = CURDATE()), 0) today FROM fleet_trips");
                $card('LOG2', __('Trips today'), (int) $row['today'], __(':value1 waiting to be approved', ['value1' => (int) $row['requested']]), '/log2/fleet/trips.php', 'route', 'info');
            }
            if ($this->can('vehicle.manage')) {
                $expiring = count(app(VehicleService::class)->expiring(30));
                $card('LOG2', __('Fleet documents'), $expiring, ($expiring ? __('Registration, insurance or licenses to renew') : __('All valid for 30 days')), '/log2/fleet/vehicles.php', 'car', 'danger', $expiring > 0);
                $todo('LOG2', __('Fleet documents to renew'), $expiring, __('Registration, insurance or licenses within 30 days'), '/log2/fleet/vehicles.php', 'car', 'warning');
            }
        } catch (Throwable $error) {
            $this->skip('CORE / LOG2', $error);
        }

        // Everyone: my own to-dos (Self-Service, announcements)
        try {
            if ($empId !== '' && $this->can('ess.profile.update')) {
                $tasks = (int) Db::val('SELECT COUNT(*) FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL', [$empId]);
                $courses = (int) Db::val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id WHERE x.employee_id = ? AND x.status <> 'Completed' AND c.is_mandatory = 1", [$empId]);
                $todo('ME', __('My onboarding tasks'), $tasks, __('Steps HR asked you to finish'), '/hr2/ess/home.php', 'list-checks', 'info');
                $todo('ME', __('Required courses to finish'), $courses, __('Learning'), '/hr2/learning/courses.php', 'book-open', 'info');
            }
            if ($empId !== '') {
                $unread = (int) Db::val("SELECT COUNT(*) FROM announcements a
                                         LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                                        WHERE a.status = 'Published' AND a.requires_ack = 1 AND k.employee_id IS NULL
                                          AND (a.expires_on IS NULL OR a.expires_on >= CURDATE()) AND (a.department_id IS NULL OR a.department_id = ?)", [$empId, $dept]);
                $todo('ME', __('Announcements to acknowledge'), $unread, __('Read them and confirm'), '/shared/announcements/board.php', 'megaphone', 'info');
            }
        } catch (Throwable $error) {
            $this->skip('self-service', $error);
        }

        $result['cards'] = $cards;
        $result['todos'] = self::mostUrgentFirst($todos);

        return $result;
    }

    /**
     * Overdue first, then red, then decisions, then the largest count.
     *
     * @param  array<array<string, mixed>>  $todos
     * @return list<array<string, mixed>>
     */
    public static function mostUrgentFirst(array $todos): array
    {
        $rank = ['danger' => 0, 'warning' => 1, 'info' => 2];
        usort($todos, static fn (array $a, array $b): int => [! $a['overdue'], $rank[$a['tone']] ?? 3, ! $a['approval'], -$a['count']]
            <=> [! $b['overdue'], $rank[$b['tone']] ?? 3, ! $b['approval'], -$b['count']]);

        return $todos;
    }

    /**
     * dash_quick_actions(): buttons under the greeting, the person's most used actions, by permission.
     *
     * @return list<array<string, int|string>>
     */
    public function quickActions(User $user, int $approvals): array
    {
        $this->user = $user;
        $this->me = $this->access->for($user);
        $actions = [];
        $add = function (string $path, string $label, string $icon, int $count = 0) use (&$actions): void {
            if ($this->pages->exists($path)) {
                $actions[] = ['href' => $path, 'label' => $label, 'icon' => $icon, 'count' => $count];
            }
        };
        $rbac = $this->me['permissions'] !== [];
        if ($rbac && $this->hasApprovals($user)) {
            $add('/shared/approvals/inbox.php', __('My approvals'), 'inbox', $approvals);
        }
        if ($rbac && $this->can('executive.dashboard.view')) {
            $add('/shared/executive/dashboard.php', __('GM dashboard'), 'layout-dashboard');
        }
        if (! $rbac || $this->can('leave.request')) {
            $add('/hr3/leave/assign-leave.php', __('File leave'), 'calendar-plus');
        }
        if (! $rbac || $this->can('claims.submit')) {
            $add('/hr3/claims/view-assign-claim.php', __('File a claim'), 'receipt');
        }
        if ($rbac && $this->can('overtime.request')) {
            $add('/hr3/overtime/requests.php', __('File overtime'), 'timer');
        }
        if ($rbac && $this->can('timesheet.view')) {
            $add('/hr3/timesheet/timesheet.php', __('My timesheet'), 'file-clock');
        }
        if ($rbac && $this->can('payslip.view')) {
            $add('/hr2/ess/payslips.php', __('Payslips'), 'wallet');
        }

        return array_slice($actions, 0, 7);
    }

    /**
     * hotel_forecast(): rooms sold, the share of rooms and arrivals for each of the next $days nights.
     *
     * @return array<string, array<string, int>>
     */
    private function hotelForecast(int $days): array
    {
        $rooms = max(1, (int) Db::val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
        $start = date('Y-m-d');
        $end = date('Y-m-d', (int) strtotime("+$days day"));
        $stays = Db::all("SELECT arrival, departure FROM hotel_reservations WHERE status IN ('Confirmed', 'Checked in') AND arrival < ? AND departure > ?", [$end, $start]);
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', (int) strtotime("$start +$i day"));
            $sold = count(array_filter($stays, static fn ($s) => $s['arrival'] <= $d && $s['departure'] > $d));
            $out[$d] = ['sold' => $sold, 'rooms' => $rooms, 'pct' => (int) round($sold / $rooms * 100),
                'arrivals' => (int) Db::val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Confirmed' AND arrival = ?", [$d])];
        }

        return $out;
    }

    /**
     * hr1_application_scope(): applications this person may see (recruitment.application.view).
     *
     * @return array{string, list<string>}
     */
    private function applicationScope(): array
    {
        $me = (string) ($this->me['employee_id'] ?? '');
        $panel = 'EXISTS (SELECT 1 FROM interviews i JOIN interview_panel ip ON ip.interview_id = i.interview_id
                       WHERE i.application_id = a.application_id AND ip.employee_id = ?)';

        return match ($this->scope('recruitment.application.view')) {
            'all' => ['1 = 1', []],
            'department' => ["(jr.department_id = ? OR $panel)", [(string) ($this->me['department_id'] ?? ''), $me]],
            'own' => [$panel, [$me]],
            default => ['1 = 0', []],
        };
    }

    /**
     * hr_module_landing('/hr1/recruitment/requisitions.php'): Requisitions, or the first Recruitment tab this
     * person can open (Job postings for a recruiter who only manages postings).
     */
    private function recruitmentLanding(): string
    {
        $requisitions = '/hr1/recruitment/requisitions.php';
        if ($this->canAny('recruitment.requisition.create', 'recruitment.requisition.approve')) {
            return $requisitions;
        }
        if ($this->can('recruitment.job.manage') && $this->pages->exists('/hr1/recruitment/postings.php')) {
            return '/hr1/recruitment/postings.php';
        }

        return $requisitions;
    }

    private function scope(string $permission): ?string
    {
        return $this->me['permissions'][$permission] ?? null;
    }

    private function can(string $permission): bool
    {
        return $this->scope($permission) !== null;
    }

    private function canAny(string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    private function atLeast(string $permission, string $minimum): bool
    {
        return $this->pages->atLeast($this->user, $permission, $minimum);
    }

    private function skip(string $block, Throwable $error): void
    {
        Log::warning("Dashboard: $block skipped: ".$error->getMessage());
    }
}
