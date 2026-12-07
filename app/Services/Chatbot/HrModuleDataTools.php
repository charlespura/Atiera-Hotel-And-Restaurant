<?php

require_once __DIR__ . '/ChatbotAccess.php';

/**
 * Read-only chatbot access to the HR1, HR2, HR4 and Administrative modules (plus HR3 overtime and
 * official business) and to LOG1, FIN, CORE1, CORE2 and LOG2, through one tool so each AI request
 * stays small.
 *
 * - A dataset is offered only when one of the user's roles has its RBAC permission.
 * - Rows are limited with the same scope rules as the module's own page.
 * - Business amounts are returned (budgets, purchase orders, bills, invoices, sales, fuel, cash).
 * - Never returned: salary, pay, claim, final-pay or contract amounts, contact details, government
 *   IDs, bank details, resumes, private comments and answers, file paths or verification codes.
 *   Guest names are returned to front-office roles (reservations, feedback), never their contacts.
 */
final class HrModuleDataTools
{
    public const NAME = 'get_module_records';

    /**
     * dataset => [module, short hint for the AI ('' when the name says it all), permissions (any one grants it;
     *             [] = everyone), related page key from hr_module_pages()/ChatbotNavigation]
     * The names are listed grouped by module, so the tool stays small enough for the AI token budget.
     */
    private const DATASETS = [
        'job_openings' => ['HR1', '', [], 'careers'],
        'requisitions' => ['HR1', 'manpower', ['recruitment.requisition.create', 'recruitment.requisition.approve'], 'requisitions'],
        'applications' => ['HR1', 'pipeline stage', ['recruitment.application.view'], 'applicant_pipeline'],
        'interviews' => ['HR1', '', ['recruitment.interview.feedback', 'recruitment.interview.schedule'], 'interviews'],
        'job_offers' => ['HR1', 'no salary', ['recruitment.offer.create', 'recruitment.offer.approve'], 'job_offers'],
        'onboarding_tasks' => ['HR1', '', ['onboarding.task.view'], 'onboarding_tasks'],
        'probation_reviews' => ['HR1', '', ['probation.review.submit', 'probation.review.approve'], 'probation'],
        'appraisals' => ['HR1', '', ['performance.self', 'performance.review', 'performance.manage'], 'appraisals'],
        'recognitions' => ['HR1', 'wall posts', ['recognition.post', 'recognition.moderate'], 'recognition'],
        'courses' => ['HR2', 'LMS catalog', ['learning.course.enroll', 'learning.course.manage'], 'courses'],
        'course_enrollments' => ['HR2', '', ['learning.course.enroll', 'learning.course.manage'], 'my_learning'],
        'training_sessions' => ['HR2', '', [], 'training_sessions'],
        'competency_assessments' => ['HR2', '', ['competency.assess', 'competency.manage'], 'competencies'],
        'succession_plans' => ['HR2', '', ['succession.plan.view', 'succession.plan.manage'], 'succession'],
        'document_requests' => ['HR2', 'COE, BIR 2316, payslip copy', ['document.request', 'document.manage'], 'documents'],
        'profile_change_requests' => ['HR2', 'no values', ['ess.profile.update', 'ess.request.approve'], 'profile_requests'],
        'announcements' => ['HR2', 'with my acknowledgment', [], 'announcements'],
        'overtime_requests' => ['HR3', '', ['overtime.request', 'overtime.approve'], 'overtime'],
        'official_business' => ['HR3', '', ['ob.request', 'ob.approve'], 'official_business'],
        'payslips' => ['HR4', 'no amounts', ['payslip.view'], 'payslips'],
        'payroll_periods' => ['HR4', 'no totals', ['payroll.run', 'payroll.approve', 'payroll.release'], 'payroll_periods'],
        'benefit_plans' => ['HR4', '', ['benefits.enroll', 'benefits.manage'], 'my_benefits'],
        'benefit_enrollments' => ['HR4', '', ['benefits.enroll', 'benefits.manage'], 'my_benefits'],
        'separations' => ['HR4', 'clearance progress', ['separation.request', 'separation.clearance.sign', 'separation.approve'], 'separations'],
        'headcount' => ['HR4', 'active per department', ['analytics.view'], 'analytics'],
        'facilities' => ['ADM', 'rooms, halls, equipment', ['facility.reserve', 'facility.manage'], 'facilities'],
        'facility_reservations' => ['ADM', '', ['facility.reserve', 'facility.manage'], 'facilities'],
        'records' => ['ADM', 'document register', ['records.view', 'records.manage'], 'records'],
        'legal_matters' => ['ADM', 'contracts, permits, cases; no amounts', ['legal.view', 'legal.manage'], 'legal'],
        'visitors' => ['ADM', 'no phone or ID', ['visitor.register', 'visitor.manage'], 'visitors'],
        'purchase_requests' => ['LOG1', '', ['purchase.request', 'purchase.approve', 'budget.check', 'purchase.order'], 'purchase_requests'],
        'purchase_orders' => ['LOG1', '', ['purchase.order', 'purchase.po.approve', 'inventory.manage', 'payables.manage', 'logistics.documents.view'], 'purchase_orders'],
        'stock_levels' => ['LOG1', 'Low/OK, value', ['inventory.view', 'inventory.request', 'inventory.manage'], 'inventory'],
        'suppliers' => ['LOG1', 'no contacts', ['supplier.manage', 'purchase.order', 'payables.manage', 'logistics.documents.view'], 'suppliers'],
        'work_orders' => ['LOG1', 'maintenance', ['maintenance.request', 'maintenance.manage'], 'assets'],
        'budgets' => ['FIN', 'committed, actual, remaining', ['budget.view', 'budget.manage'], 'budgets'],
        'payments' => ['FIN', 'vouchers; employee pay hidden', ['payables.manage', 'disbursement.approve', 'disbursement.release'], 'payments'],
        'supplier_bills' => ['FIN', '', ['payables.manage', 'disbursement.approve', 'disbursement.release'], 'supplier_bills'],
        'receivables' => ['FIN', 'customer invoices', ['receivables.manage'], 'receivables'],
        'cash_position' => ['FIN', 'cash and bank balances', ['ledger.view', 'fin.reports.view', 'disbursement.release'], 'ledger'],
        'hotel_rooms' => ['CORE1', 'housekeeping status, occupied', ['room.view', 'room.manage'], 'rooms'],
        'occupancy' => ['CORE1', 'per night', ['room.view', 'reservation.manage', 'fin.reports.view'], 'reservations'],
        'reservations' => ['CORE1', '', ['reservation.manage', 'frontdesk.manage'], 'reservations'],
        'housekeeping_tasks' => ['CORE1', '', ['housekeeping.view', 'housekeeping.manage'], 'housekeeping'],
        'guest_feedback' => ['CORE1', '', ['guest.manage'], 'guests'],
        'restaurant_sales' => ['CORE2', 'per day and outlet', ['pos.supervise', 'fin.reports.view'], 'pos'],
        'open_orders' => ['CORE2', '', ['pos.use', 'pos.supervise', 'kitchen.view'], 'pos'],
        'restaurant_order_status' => ['CORE2', 'one exact order number', ['pos.use', 'pos.supervise'], 'pos'],
        'menu_items' => ['CORE2', '', ['pos.use', 'pos.supervise', 'menu.manage'], 'menu'],
        'banquets' => ['CORE2', '', ['banquet.manage'], 'banquets'],
        'trips' => ['LOG2', '', ['trip.request', 'trip.dispatch', 'trip.drive'], 'trips'],
        'vehicles' => ['LOG2', 'papers expiry', ['vehicle.manage', 'trip.dispatch', 'fleet.reports'], 'vehicles'],
        'fuel_logs' => ['LOG2', '', ['fuel.manage', 'fleet.reports'], 'fleet_costs'],
    ];

    private mysqli $conn;
    private array $identity;
    private ChatbotAccess $access;

    public function __construct(mysqli $employeeConnection, array $identity, ChatbotAccess $access)
    {
        $this->conn = $employeeConnection;
        $this->identity = $identity;
        $this->access = $access;
    }

    /** Dataset names this user may read. */
    public function available(): array
    {
        $names = [];
        foreach (self::DATASETS as $name => [, , $permissions]) {
            if (!$permissions || $this->access->granted(...$permissions) !== null) {
                $names[] = $name;
            }
        }
        return $names;
    }

    public function definition(): ?array
    {
        $names = $this->available();
        if (!$names) {
            return null;
        }
        $groups = [];
        foreach ($names as $name) {
            [$module, $hint] = self::DATASETS[$name];
            $groups[$module][] = $name . ($hint !== '' ? " ($hint)" : '');
        }
        $lines = [];
        foreach ($groups as $module => $items) {
            $lines[] = $module . ': ' . implode(', ', $items);
        }
        return ['type' => 'function', 'function' => [
            'name' => self::NAME,
            'description' => 'Read live records of HR1/HR2/HR4/ADM, HR3 overtime/OB and LOG1/FIN/CORE1/CORE2/LOG2, limited to what the signed-in user\'s roles allow. '
                . 'Datasets: ' . implode('; ', $lines) . '. Returns exact totals, status counts and sums of amounts. Business amounts are returned; '
                . 'pay, claim and contract amounts, contact details, IDs and private comments never are: for those, link the related_page with get_navigation_link.',
            'parameters' => ['type' => 'object', 'properties' => [
                'dataset' => ['type' => 'string', 'enum' => $names],
                'order_no' => ['type' => 'string', 'description' => 'Exact order no. (restaurant_order_status only).'],
                'employee_name' => ['type' => 'string', 'description' => 'Optional name filter (person, guest, item, supplier, outlet, vehicle or department).'],
                'self_only' => ['type' => 'boolean', 'description' => 'true for my/me questions.'],
                'status' => ['type' => 'string', 'description' => 'Optional exact status or stage, e.g. Pending, Approved, Interview, Published, Open.'],
                'start_date' => ['type' => 'string', 'description' => 'Optional inclusive start, YYYY-MM-DD.'],
                'end_date' => ['type' => 'string', 'description' => 'Optional inclusive end, YYYY-MM-DD.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1000],
            ], 'required' => ['dataset'], 'additionalProperties' => false],
        ]];
    }

    /** Arguments are already type-checked by HrDataTools::validateArguments(). */
    public function execute(array $arguments): array
    {
        $dataset = $arguments['dataset'] ?? '';
        if (!is_string($dataset) || !in_array($dataset, $this->available(), true)) {
            throw new InvalidArgumentException('That dataset is not available for your role.');
        }
        $orderNo = $arguments['order_no'] ?? '';
        if (!is_string($orderNo)) {
            throw new InvalidArgumentException('Invalid order number.');
        }
        $orderNo = trim($orderNo);
        if ($dataset === 'restaurant_order_status') {
            if (!preg_match('/^ORD-\d{4}-\d{1,12}$/D', $orderNo)) {
                throw new InvalidArgumentException('A valid exact restaurant order number is required.');
            }
            $arguments['limit'] = 1;
        } elseif ($orderNo !== '') {
            throw new InvalidArgumentException('Order numbers are only supported for the exact restaurant order lookup.');
        }
        $spec = $this->spec($dataset, $dataset !== 'restaurant_order_status' && !empty($arguments['self_only']));
        $where = $spec['where'];
        $params = $spec['params'];
        if ($dataset === 'restaurant_order_status') {
            $where[] = 'o.order_no = ?';
            $params[] = $orderNo;
        }
        $name = trim((string) ($arguments['employee_name'] ?? ''));
        if ($name !== '' && $spec['person'] !== null) {
            $where[] = 'LOCATE(LOWER(?), LOWER(' . $spec['person'] . ')) > 0';
            $params[] = $name;
        }
        $start = $arguments['start_date'] ?? $arguments['end_date'] ?? null;
        $end = $arguments['end_date'] ?? $arguments['start_date'] ?? null;
        if ($start !== null && $spec['dates'] !== null) {
            // Records whose own period overlaps the requested inclusive range.
            $where[] = $spec['dates'][0] . ' <= ? AND ' . $spec['dates'][1] . ' >= ?';
            $params[] = $end;
            $params[] = $start;
        }
        $status = trim((string) ($arguments['status'] ?? ''));
        if ($status !== '' && $spec['status'] !== null) {
            $where[] = 'LOWER(' . $spec['status'] . ') = LOWER(?)';
            $params[] = $status;
        }
        $sqlWhere = ' WHERE ' . implode(' AND ', $where ?: ['1 = 1']);
        $base = ' FROM ' . $spec['from'] . $sqlWhere;
        $allParams = array_merge($spec['from_params'], $params);
        $group = $spec['group'] !== null ? ' GROUP BY ' . $spec['group'] : '';
        $total = (int) ($this->rows('SELECT COUNT(*) AS total FROM (SELECT 1 AS one' . $base . $group . ') counted', $allParams)[0]['total'] ?? 0);
        $limit = $arguments['limit'] ?? 10;
        $offset = $arguments['offset'] ?? 0;
        $records = $this->rows('SELECT ' . $spec['fields'] . $base . $group . ' ORDER BY ' . $spec['order'] . ' LIMIT ? OFFSET ?', array_merge($allParams, [$limit, $offset]));
        [$module, , , $page] = self::DATASETS[$dataset];
        $result = ['success' => true, 'dataset' => $dataset, 'module' => $module, 'scope' => $spec['scope'],
            'total' => $total, 'returned' => count($records), 'offset' => $offset, 'truncated' => $total > $offset + count($records),
            'records' => $records, 'related_page' => $page];
        if ($spec['status'] !== null && $spec['group'] === null) {
            $result['status_counts'] = [];
            foreach ($this->rows('SELECT ' . $spec['status'] . ' AS status, COUNT(*) AS total' . $base . ' GROUP BY ' . $spec['status'], $allParams) as $row) {
                $result['status_counts'][(string) ($row['status'] ?? 'Unknown')] = (int) $row['total'];
            }
        }
        if ($start !== null && $spec['dates'] !== null) {
            $result['date_range'] = ['start_date' => $start, 'end_date' => $end];
        }
        if ($spec['sums']) {
            // Sums over every matching record (not only the returned page).
            $parts = [];
            foreach ($spec['sums'] as $alias => $expression) {
                $parts[] = "ROUND(COALESCE(SUM($expression), 0), 2) AS $alias";
            }
            $result['sums'] = array_map('floatval', $this->rows('SELECT ' . implode(', ', $parts) . $base, $allParams)[0] ?? []);
        }
        if ($spec['note'] !== '') {
            $result['note'] = $spec['note'];
        }
        return $result;
    }

    /** SQL pieces for one dataset; every row filter comes from the server-side scope. */
    private function spec(string $dataset, bool $selfOnly): array
    {
        $me = (string) $this->identity['employee_id'];
        $department = (string) ($this->identity['department_id'] ?? '');
        $permissions = self::DATASETS[$dataset][2];
        $scope = $permissions ? $this->access->scope(...$permissions) : 'self';
        if ($selfOnly) {
            $scope = 'self';
        }
        $person = "CONCAT(e.first_name, ' ', e.last_name)";
        $s = ['fields' => '', 'from' => '', 'from_params' => [], 'where' => [], 'params' => [], 'order' => '', 'dates' => null,
            'status' => null, 'person' => $person, 'group' => null, 'scope' => $scope, 'note' => '', 'sums' => []];
        // Same rule as hr_scope_filter(): department scope also includes my own records.
        $employeeScope = static function (string $scope) use ($me, $department): array {
            if ($scope === 'all') {
                return ['1 = 1', []];
            }
            if ($scope === 'department') {
                return ['(e.department_id = ? OR e.employee_id = ?)', [$department, $me]];
            }
            return ['e.employee_id = ?', [$me]];
        };
        $applicant = "CONCAT(ap.first_name, ' ', ap.last_name)";
        $hiring = 'applications a JOIN applicants ap ON ap.applicant_id = a.applicant_id JOIN job_postings jp ON jp.posting_id = a.posting_id'
            . ' LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id';
        $panel = 'EXISTS (SELECT 1 FROM interviews pi JOIN interview_panel ip ON ip.interview_id = pi.interview_id WHERE pi.application_id = a.application_id AND ip.employee_id = ?)';
        $named = "CONCAT(e.first_name, ' ', e.last_name) AS employee_name, ";
        // LOG1/FIN/LOG2 rows owned by a department and a requesting employee (like erp_scope_where()).
        $ownerScope = static function (string $scope, string $alias, string $owner = 'employee_id') use ($me, $department): array {
            if ($scope === 'all') {
                return ['1 = 1', []];
            }
            if ($scope === 'department') {
                return ["($alias.department_id = ? OR $alias.$owner = ?)", [$department, $me]];
            }
            return ["$alias.$owner = ?", [$me]];
        };
        $departmentOnly = static function (array &$s, string $column) use ($scope, $department): void {
            if ($scope !== 'all') {
                $s['where'][] = "$column = ?";
                $s['params'][] = $department;
                $s['scope'] = 'department';
            } else {
                $s['scope'] = 'all';
            }
        };

        switch ($dataset) {
            case 'job_openings':
                $manage = $this->access->granted('recruitment.job.manage') !== null;
                $s['fields'] = 'jp.title, d.name AS department, jp.location, jr.slots, jp.opens_at, jp.closes_at, jp.status';
                $s['from'] = 'job_postings jp LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id LEFT JOIN departments d ON d.department_id = jr.department_id';
                if (!$manage) {
                    $s['where'][] = "jp.status = 'Published' AND jp.opens_at <= CURDATE() AND (jp.closes_at IS NULL OR jp.closes_at >= CURDATE())";
                }
                $s['order'] = 'jp.opens_at DESC, jp.title';
                $s['dates'] = ['jp.opens_at', "COALESCE(jp.closes_at, '9999-12-31')"];
                $s['status'] = 'jp.status';
                $s['person'] = null;
                $s['scope'] = $manage ? 'all' : 'published';
                break;
            case 'requisitions':
                $s['fields'] = 'p.title AS position, d.name AS department, r.slots, r.needed_by, r.status, r.created_at';
                $s['from'] = 'job_requisitions r LEFT JOIN positions p ON p.position_id = r.position_id LEFT JOIN departments d ON d.department_id = r.department_id';
                if ($this->access->granted('recruitment.requisition.approve') !== 'all') {
                    $s['where'][] = 'r.department_id = ?';
                    $s['params'][] = $department;
                    $s['scope'] = 'department';
                } else {
                    $s['scope'] = 'all';
                }
                $s['order'] = 'r.created_at DESC';
                $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)'];
                $s['status'] = 'r.status';
                $s['person'] = null;
                break;
            case 'applications':
            case 'interviews':
            case 'job_offers':
                if ($dataset === 'job_offers') {
                    // Offers have no "own" rows: recruiters see all, managers their department.
                    if ($scope === 'all') {
                        $filter = ['1 = 1', []];
                    } elseif ($scope === 'department') {
                        $filter = ['jr.department_id = ?', [$department]];
                    } else {
                        $filter = ['1 = 0', []];
                    }
                } else {
                    // Same as hr1_application_scope(): department or interview-panel seat.
                    if ($scope === 'all') {
                        $filter = ['1 = 1', []];
                    } elseif ($scope === 'department') {
                        $filter = ["(jr.department_id = ? OR $panel)", [$department, $me]];
                    } else {
                        $filter = [$panel, [$me]];
                    }
                }
                $s['where'][] = $filter[0];
                $s['params'] = $filter[1];
                $s['person'] = $applicant;
                if ($dataset === 'applications') {
                    $s['fields'] = "a.reference_no, $applicant AS applicant_name, jp.title AS job_title, d.name AS department, a.stage, a.created_at AS applied_at";
                    $s['from'] = $hiring . ' LEFT JOIN departments d ON d.department_id = jr.department_id';
                    $s['order'] = 'a.created_at DESC';
                    $s['dates'] = ['DATE(a.created_at)', 'DATE(a.created_at)'];
                    $s['status'] = 'a.stage';
                } elseif ($dataset === 'interviews') {
                    $s['fields'] = "a.reference_no, $applicant AS applicant_name, jp.title AS job_title, i.round, i.scheduled_at, i.mode, i.status";
                    $s['from'] = 'interviews i JOIN applications a ON a.application_id = i.application_id JOIN applicants ap ON ap.applicant_id = a.applicant_id'
                        . ' JOIN job_postings jp ON jp.posting_id = a.posting_id LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id';
                    $s['order'] = 'i.scheduled_at DESC';
                    $s['dates'] = ['DATE(i.scheduled_at)', 'DATE(i.scheduled_at)'];
                    $s['status'] = 'i.status';
                } else {
                    $s['fields'] = "a.reference_no, $applicant AS applicant_name, p.title AS position, o.start_date, o.expires_at, o.status";
                    $s['from'] = 'job_offers o JOIN applications a ON a.application_id = o.application_id JOIN applicants ap ON ap.applicant_id = a.applicant_id'
                        . ' JOIN job_postings jp ON jp.posting_id = a.posting_id LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id'
                        . ' LEFT JOIN positions p ON p.position_id = o.position_id';
                    $s['order'] = 'o.created_at DESC';
                    $s['dates'] = ['DATE(o.created_at)', 'DATE(o.created_at)'];
                    $s['status'] = 'o.status';
                    $s['note'] = 'Salary amounts are not available in the chatbot; open the Job offers page.';
                }
                break;
            case 'onboarding_tasks':
                $s['fields'] = $named . "t.title, t.owner_area, t.due_date, IF(t.completed_at IS NULL, 'Open', 'Done') AS status, t.completed_at";
                $s['from'] = 'onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id';
                $s['order'] = 't.completed_at IS NOT NULL, t.due_date, t.title';
                $s['dates'] = ['t.due_date', 't.due_date'];
                $s['status'] = "IF(t.completed_at IS NULL, 'Open', 'Done')";
                break;
            case 'probation_reviews':
                $s['fields'] = $named . 'r.review_month, r.due_date, r.status, r.recommendation';
                $s['from'] = 'probation_reviews r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.due_date DESC';
                $s['dates'] = ['r.due_date', 'r.due_date'];
                $s['status'] = 'r.status';
                break;
            case 'appraisals':
                $s['fields'] = $named . 'c.name AS cycle, c.period_start, c.period_end, c.due_date, a.status, a.overall_rating, a.final_score';
                $s['from'] = 'appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id JOIN employees e ON e.employee_id = a.employee_id';
                $s['order'] = 'c.period_end DESC, e.first_name';
                $s['dates'] = ['c.period_start', 'c.period_end'];
                $s['status'] = 'a.status';
                break;
            case 'recognitions':
                // The wall is visible to every employee; hidden posts are excluded.
                $s['fields'] = "CONCAT(f.first_name, ' ', f.last_name) AS from_employee, CONCAT(e.first_name, ' ', e.last_name) AS to_employee, r.badge, LEFT(r.message, 200) AS message, r.created_at";
                $s['from'] = 'recognitions r JOIN employees f ON f.employee_id = r.from_employee_id JOIN employees e ON e.employee_id = r.to_employee_id';
                $s['where'][] = 'r.is_hidden = 0';
                if ($selfOnly) {
                    $s['where'][] = 'e.employee_id = ?';
                    $s['params'][] = $me;
                }
                $s['order'] = 'r.created_at DESC';
                $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)'];
                $s['scope'] = $selfOnly ? 'self' : 'company_wall';
                break;
            case 'courses':
                $s['fields'] = 'c.title, c.category, c.is_mandatory, c.passing_score, c.status';
                $s['from'] = 'courses c';
                if ($this->access->granted('learning.course.manage') !== 'all') {
                    $s['where'][] = "c.status = 'Published'";
                }
                $s['order'] = 'c.is_mandatory DESC, c.title';
                $s['status'] = 'c.status';
                $s['person'] = null;
                $s['scope'] = 'catalog';
                break;
            case 'course_enrollments':
                $s['fields'] = $named . 'c.title AS course, ce.status, ce.score, ce.attempts, ce.enrolled_at, ce.completed_at, ce.certificate_no';
                $s['from'] = 'course_enrollments ce JOIN courses c ON c.course_id = ce.course_id JOIN employees e ON e.employee_id = ce.employee_id';
                $s['order'] = 'ce.enrolled_at DESC';
                $s['dates'] = ['DATE(ce.enrolled_at)', 'DATE(COALESCE(ce.completed_at, NOW()))'];
                $s['status'] = 'ce.status';
                break;
            case 'training_sessions':
                $manage = !$selfOnly && $this->access->granted('training.session.manage', 'training.attendance.mark') === 'all';
                $s['fields'] = 's.title, s.trainer, s.location, s.starts_at, s.ends_at, s.status, me.attendance AS my_attendance,'
                    . ' (SELECT COUNT(*) FROM training_participants tp WHERE tp.session_id = s.session_id) AS participants';
                $s['from'] = 'training_sessions s LEFT JOIN training_participants me ON me.session_id = s.session_id AND me.employee_id = ?';
                $s['from_params'] = [$me];
                if (!$manage) {
                    $s['where'][] = 'me.employee_id IS NOT NULL';
                }
                $s['order'] = 's.starts_at DESC';
                $s['dates'] = ['DATE(s.starts_at)', 'DATE(s.ends_at)'];
                $s['status'] = 's.status';
                $s['person'] = null;
                $s['scope'] = $manage ? 'all' : 'self';
                break;
            case 'competency_assessments':
                $s['fields'] = $named . 'c.name AS competency, c.category, a.level, a.assessor_type, a.assessed_at';
                $s['from'] = 'competency_assessments a JOIN competencies c ON c.competency_id = a.competency_id JOIN employees e ON e.employee_id = a.employee_id';
                $s['order'] = 'a.assessed_at DESC';
                $s['dates'] = ['DATE(a.assessed_at)', 'DATE(a.assessed_at)'];
                break;
            case 'succession_plans':
                $s['fields'] = "p.title AS position, d.name AS department, CONCAT(inc.first_name, ' ', inc.last_name) AS incumbent, sp.risk,"
                    . ' (SELECT COUNT(*) FROM succession_candidates sc WHERE sc.plan_id = sp.plan_id) AS candidates,'
                    . " (SELECT COUNT(*) FROM succession_candidates sc WHERE sc.plan_id = sp.plan_id AND sc.readiness = 'Ready now') AS ready_now";
                $s['from'] = 'succession_plans sp JOIN positions p ON p.position_id = sp.position_id LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id'
                    . ' LEFT JOIN departments d ON d.department_id = COALESCE(p.department_id, inc.department_id)';
                if ($scope === 'department') {
                    $s['where'][] = '(p.department_id = ? OR inc.department_id = ?)';
                    $s['params'] = [$department, $department];
                } elseif ($scope !== 'all') {
                    $s['where'][] = '1 = 0';
                }
                $s['order'] = "FIELD(sp.risk, 'High', 'Medium', 'Low'), p.title";
                $s['status'] = 'sp.risk';
                $s['person'] = "CONCAT(inc.first_name, ' ', inc.last_name)";
                break;
            case 'document_requests':
                $s['fields'] = $named . 'r.doc_type, r.tax_year, r.status, r.created_at, r.processed_at';
                $s['from'] = 'document_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.created_at DESC';
                $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)'];
                $s['status'] = 'r.status';
                break;
            case 'profile_change_requests':
                $s['fields'] = $named . 'r.field_name, r.status, r.created_at, r.reviewed_at';
                $s['from'] = 'ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.created_at DESC';
                $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)'];
                $s['status'] = 'r.status';
                $s['note'] = 'Old and new values are not shown in the chatbot; open Profile change requests.';
                break;
            case 'announcements':
                $s['fields'] = "a.title, a.category, LEFT(a.body, 300) AS summary, COALESCE(d.name, 'Everyone') AS audience, a.requires_ack,"
                    . ' (k.acknowledged_at IS NOT NULL) AS acknowledged_by_me, a.published_at, a.expires_on, a.posted_by_name';
                $s['from'] = 'announcements a LEFT JOIN departments d ON d.department_id = a.department_id'
                    . ' LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?';
                $s['from_params'] = [$me];
                $s['where'][] = "a.status = 'Published' AND (a.expires_on IS NULL OR a.expires_on >= CURDATE())";
                // Same audience rule as the board: everyone's posts plus my department's.
                if ($this->access->granted('announcement.manage') !== 'all') {
                    $s['where'][] = '(a.department_id IS NULL OR a.department_id = ?)';
                    $s['params'][] = $department;
                }
                $s['order'] = 'a.published_at DESC';
                $s['dates'] = ['DATE(a.published_at)', 'DATE(a.published_at)'];
                $s['status'] = 'a.category';
                $s['person'] = null;
                $s['scope'] = 'audience';
                break;
            case 'overtime_requests':
                $s['fields'] = $named . 'r.work_date, r.start_at, r.end_at, r.hours, r.filed_late, r.status';
                $s['from'] = 'overtime_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.work_date DESC';
                $s['dates'] = ['r.work_date', 'r.work_date'];
                $s['status'] = 'r.status';
                break;
            case 'official_business':
                $s['fields'] = $named . 'r.work_date, r.whole_day, r.hours, r.destination, r.status';
                $s['from'] = 'ob_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.work_date DESC';
                $s['dates'] = ['r.work_date', 'r.work_date'];
                $s['status'] = 'r.status';
                break;
            case 'payslips':
                $s['fields'] = $named . 'pp.name AS payroll_period, pp.run_type, pp.start_date, pp.end_date, pp.pay_date, pp.status AS period_status';
                $s['from'] = 'payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id JOIN employees e ON e.employee_id = ps.employee_id';
                // Employees see a payslip only after release, like the My payslips page.
                if ($scope !== 'all') {
                    $s['where'][] = "pp.status = 'Released'";
                }
                $s['order'] = 'pp.end_date DESC, e.first_name';
                $s['dates'] = ['pp.start_date', 'pp.end_date'];
                $s['status'] = 'pp.status';
                $s['note'] = 'Pay amounts are never shown in the chatbot; open My payslips to view them.';
                break;
            case 'payroll_periods':
                $s['fields'] = 'pp.name, pp.run_type, pp.start_date, pp.end_date, pp.pay_date, pp.status, (SELECT COUNT(*) FROM payslips ps WHERE ps.period_id = pp.period_id) AS payslips';
                $s['from'] = 'payroll_periods pp';
                if ($scope !== 'all') {
                    $s['where'][] = '1 = 0';
                }
                $s['order'] = 'pp.end_date DESC';
                $s['dates'] = ['pp.start_date', 'pp.end_date'];
                $s['status'] = 'pp.status';
                $s['person'] = null;
                $s['note'] = 'Payroll totals are not shown in the chatbot; open Payroll periods.';
                break;
            case 'benefit_plans':
                $s['fields'] = 'p.name, p.provider, p.type, p.coverage, p.is_active';
                $s['from'] = 'benefit_plans p';
                if ($this->access->granted('benefits.manage') !== 'all') {
                    $s['where'][] = 'p.is_active = 1';
                }
                $s['order'] = 'p.type, p.name';
                $s['status'] = 'p.type';
                $s['person'] = null;
                $s['scope'] = 'catalog';
                break;
            case 'benefit_enrollments':
                $s['fields'] = $named . 'p.name AS plan, p.type, b.status, b.requested_at, b.decided_at';
                $s['from'] = 'benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id JOIN employees e ON e.employee_id = b.employee_id';
                $s['order'] = 'b.requested_at DESC';
                $s['dates'] = ['DATE(b.requested_at)', 'DATE(b.requested_at)'];
                $s['status'] = 'b.status';
                break;
            case 'separations':
                $s['fields'] = $named . 's.type, s.last_day, s.status, s.created_at,'
                    . " (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id AND c.status = 'Cleared') AS clearance_cleared,"
                    . ' (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id) AS clearance_total';
                $s['from'] = 'separations s JOIN employees e ON e.employee_id = s.employee_id';
                $s['order'] = 's.created_at DESC';
                $s['dates'] = ['s.last_day', 's.last_day'];
                $s['status'] = 's.status';
                $s['note'] = 'Reasons and final pay are not shown in the chatbot.';
                break;
            case 'headcount':
                $s['fields'] = "COALESCE(d.name, 'No department') AS department, COUNT(*) AS active_employees";
                $s['from'] = 'employees e LEFT JOIN departments d ON d.department_id = e.department_id';
                $s['where'][] = 'e.status IN (1, 2)';
                if ($scope !== 'all') {
                    $s['where'][] = 'e.department_id = ?';
                    $s['params'][] = $department;
                }
                $s['group'] = 'd.department_id, d.name';
                $s['order'] = 'department';
                $s['person'] = null;
                break;
            case 'facilities':
                $s['fields'] = 'f.name, f.type, f.location, f.capacity, f.is_active';
                $s['from'] = 'facilities f';
                if ($this->access->granted('facility.manage') !== 'all') {
                    $s['where'][] = 'f.is_active = 1';
                }
                $s['order'] = "FIELD(f.type, 'Hall', 'Room', 'Equipment', 'Vehicle'), f.name";
                $s['status'] = 'f.type';
                $s['person'] = null;
                $s['scope'] = 'catalog';
                break;
            case 'facility_reservations':
                $s['fields'] = $named . 'f.name AS facility, r.purpose, r.start_at, r.end_at, r.attendees, r.status';
                $s['from'] = 'facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id JOIN employees e ON e.employee_id = r.employee_id';
                if ($this->access->granted('facility.manage') !== 'all') {
                    // Like the Facilities page: everyone sees the pending/approved schedule, plus all of their own bookings.
                    $s['where'][] = "(r.status IN ('Pending', 'Approved') OR r.employee_id = ?)";
                    $s['params'][] = $me;
                    $s['scope'] = 'schedule';
                }
                if ($selfOnly) {
                    $s['where'][] = 'r.employee_id = ?';
                    $s['params'][] = $me;
                    $s['scope'] = 'self';
                }
                $s['order'] = 'r.start_at DESC';
                $s['dates'] = ['DATE(r.start_at)', 'DATE(r.end_at)'];
                $s['status'] = 'r.status';
                break;
            case 'records':
                // Same as the records page: never disposed; access level decides who sees it.
                $s['fields'] = 'd.title, d.category, dep.name AS department, d.access, d.status, d.current_version, d.dispose_after, d.updated_at';
                $s['from'] = 'records_documents d LEFT JOIN departments dep ON dep.department_id = d.department_id';
                $s['where'][] = "d.status <> 'Disposed'";
                $wide = $this->access->granted('records.manage', 'records.view');
                if ($wide === 'department') {
                    $s['where'][] = "(d.access = 'All staff' OR (d.access = 'Department' AND d.department_id = ?))";
                    $s['params'][] = $department;
                } elseif ($wide !== 'all') {
                    $s['where'][] = "d.access = 'All staff'";
                }
                $s['order'] = 'd.updated_at DESC';
                $s['dates'] = ['DATE(d.updated_at)', 'DATE(d.updated_at)'];
                $s['status'] = 'd.status';
                $s['person'] = null;
                $s['scope'] = $wide ?? 'self';
                break;
            case 'legal_matters':
                $s['fields'] = 'm.type, m.title, m.counterparty, m.reference_no, dep.name AS department, m.start_date, m.end_date, m.next_action, m.next_action_date, m.status,'
                    . " (m.status = 'Open' AND m.end_date IS NOT NULL AND m.end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_within_30_days";
                $s['from'] = 'legal_matters m LEFT JOIN departments dep ON dep.department_id = m.department_id';
                if ($scope === 'department') {
                    $s['where'][] = 'm.department_id = ?';
                    $s['params'][] = $department;
                } elseif ($scope !== 'all') {
                    $s['where'][] = '1 = 0';
                }
                $s['order'] = "m.status = 'Closed', m.end_date IS NULL, m.end_date";
                $s['dates'] = ["COALESCE(m.start_date, '0001-01-01')", "COALESCE(m.end_date, '9999-12-31')"];
                $s['status'] = 'm.status';
                $s['person'] = null;
                $s['note'] = 'Contract values are not shown in the chatbot.';
                break;
            case 'visitors':
                $s['fields'] = 'v.visitor_name, v.company, v.purpose, v.host_name, v.expected_at, v.checked_in_at, v.checked_out_at, v.status';
                $s['from'] = 'visitors v';
                if ($selfOnly || $this->access->granted('visitor.manage') !== 'all') {
                    $s['where'][] = 'v.host_employee_id = ?';
                    $s['params'][] = $me;
                    $s['scope'] = 'self';
                } else {
                    $s['scope'] = 'all';
                }
                $s['order'] = 'v.expected_at DESC';
                $s['dates'] = ['DATE(v.expected_at)', 'DATE(v.expected_at)'];
                $s['status'] = 'v.status';
                $s['person'] = 'v.host_name';
                break;
                /* ---------- LOG1 supply chain ---------- */
            case 'purchase_requests':
                $wide = $selfOnly ? 'self' : ($this->access->granted('budget.check', 'purchase.order') === 'all' ? 'all' : $this->access->scope('purchase.request', 'purchase.approve'));
                [$filter, $filterParams] = $ownerScope($wide, 'pr');
                $requester = "CONCAT(emp.first_name, ' ', emp.last_name)";
                $s['fields'] = "pr.pr_no, d.name AS department, $requester AS requested_by, pr.purpose, pr.estimated_total, pr.needed_by, pr.over_budget, pr.status, pr.created_at";
                $s['from'] = 'purchase_requests pr LEFT JOIN departments d ON d.department_id = pr.department_id LEFT JOIN employees emp ON emp.employee_id = pr.employee_id';
                $s['where'][] = $filter;
                $s['params'] = $filterParams;
                $s['scope'] = $wide;
                $s['order'] = 'pr.created_at DESC';
                $s['dates'] = ['DATE(pr.created_at)', 'DATE(pr.created_at)'];
                $s['status'] = 'pr.status';
                $s['person'] = $requester;
                $s['sums'] = ['estimated_total' => 'pr.estimated_total'];
                break;
            case 'purchase_orders':
                // Like the Purchase orders page: purchasing, receiving and Finance see all; a department head only theirs.
                $all = $this->access->granted('purchase.order', 'purchase.po.approve', 'inventory.manage', 'payables.manage') !== null
                    || $this->access->granted('logistics.documents.view') === 'all';
                $s['fields'] = 'po.po_no, sup.name AS supplier, d.name AS department, po.order_date, po.expected_date, po.total, po.status';
                $s['from'] = 'purchase_orders po JOIN suppliers sup ON sup.supplier_id = po.supplier_id LEFT JOIN departments d ON d.department_id = po.department_id';
                if (!$all) {
                    $s['where'][] = 'po.department_id = ?';
                    $s['params'][] = $department;
                }
                $s['scope'] = $all ? 'all' : 'department';
                $s['order'] = 'po.order_date DESC, po.po_no DESC';
                $s['dates'] = ['po.order_date', 'po.order_date'];
                $s['status'] = 'po.status';
                $s['person'] = 'sup.name';
                $s['sums'] = ['total' => 'po.total'];
                break;
            case 'stock_levels':
                $low = "IF(st.qty <= i.reorder_level, 'Low', 'OK')";
                $s['fields'] = "i.sku, i.name AS item, i.category, i.unit, sr.name AS storeroom, st.qty, i.reorder_level, $low AS stock, ROUND(st.qty * i.avg_cost, 2) AS stock_value";
                $s['from'] = 'inventory_stock st JOIN inventory_items i ON i.item_id = st.item_id JOIN storerooms sr ON sr.storeroom_id = st.storeroom_id';
                $s['where'][] = 'i.is_active = 1';
                $s['order'] = 'st.qty <= i.reorder_level DESC, i.name, sr.name';
                $s['status'] = $low;
                $s['person'] = 'i.name';
                $s['scope'] = 'all';
                $s['sums'] = ['stock_value' => 'st.qty * i.avg_cost'];
                break;
            case 'suppliers':
                $s['fields'] = 'sup.code, sup.name, sup.category, sup.vat_registered, sup.ewt_rate, sup.payment_terms_days, sup.status';
                $s['from'] = 'suppliers sup';
                $s['order'] = 'sup.name';
                $s['status'] = 'sup.status';
                $s['person'] = 'sup.name';
                $s['scope'] = 'catalog';
                $s['note'] = 'Contact details, TIN and bank details are not shown in the chatbot.';
                break;
            case 'work_orders':
                $wide = $selfOnly ? 'self' : ($this->access->granted('maintenance.manage') !== null ? 'all' : $scope);
                [$filter, $filterParams] = $ownerScope($wide, 'w');
                if ($wide !== 'all') {
                    $filter = "($filter OR w.assigned_to = ?)";
                    $filterParams[] = $me;
                } // technicians see their jobs
                $technician = "CONCAT(t.first_name, ' ', t.last_name)";
                $s['fields'] = "w.wo_no, COALESCE(a.name, v.plate_no, w.location) AS asset_or_place, w.type, w.priority, LEFT(w.issue, 200) AS issue, $technician AS technician, w.parts_cost, w.status, w.created_at, w.completed_at";
                $s['from'] = 'maintenance_orders w LEFT JOIN assets a ON a.asset_id = w.asset_id LEFT JOIN fleet_vehicles v ON v.vehicle_id = w.vehicle_id LEFT JOIN employees t ON t.employee_id = w.assigned_to';
                $s['where'][] = $filter;
                $s['params'] = $filterParams;
                $s['scope'] = $wide;
                $s['order'] = "FIELD(w.status, 'Open', 'In progress') DESC, w.created_at DESC";
                $s['dates'] = ['DATE(w.created_at)', 'DATE(COALESCE(w.completed_at, w.created_at))'];
                $s['status'] = 'w.status';
                $s['person'] = $technician;
                $s['sums'] = ['parts_cost' => 'w.parts_cost'];
                break;

                /* ---------- FIN financials ---------- */
            case 'budgets':
                $used = static fn (string $kind): string => '(SELECT COALESCE(SUM(u.amount), 0) FROM fin_budget_usage u WHERE u.fiscal_year = b.fiscal_year'
                    . " AND u.department_id = b.department_id AND u.account_code = b.account_code AND u.kind = '$kind')";
                $s['fields'] = 'b.fiscal_year, d.name AS department, b.account_code, ac.name AS account, b.amount AS budget, ' . $used('Committed') . ' AS committed, '
                    . $used('Actual') . ' AS actual, b.amount - ' . $used('Committed') . ' - ' . $used('Actual') . ' AS remaining';
                $s['from'] = 'fin_budgets b LEFT JOIN departments d ON d.department_id = b.department_id LEFT JOIN fin_accounts ac ON ac.account_code = b.account_code';
                if ($this->access->granted('budget.manage') === null && $this->access->granted('budget.view') !== 'all') {
                    $s['where'][] = 'b.department_id = ?';
                    $s['params'][] = $department;
                    $s['scope'] = 'department';
                } else {
                    $s['scope'] = 'all';
                }
                $s['order'] = 'b.fiscal_year DESC, d.name, b.account_code';
                $s['dates'] = ["CONCAT(b.fiscal_year, '-01-01')", "CONCAT(b.fiscal_year, '-12-31')"];
                $s['person'] = 'd.name';
                $s['sums'] = ['budget' => 'b.amount', 'committed' => $used('Committed'), 'actual' => $used('Actual')];
                $s['note'] = 'Remaining = budget - committed (approved purchase requests, open orders, planned training) - actual.';
                break;
            case 'payments':
                $employeePay = "v.payee_type IN ('Employee claim', 'Final pay')";
                $hidden = "v.payee_type IN ('Payroll', 'Employee claim', 'Final pay')";
                $s['fields'] = "v.voucher_no, v.payee_type, IF($employeePay, 'Employee (hidden)', v.payee_name) AS payee, d.name AS department, IF($hidden, NULL, v.net_amount) AS net_amount, v.method, v.status, v.created_at, v.released_at";
                $s['from'] = 'fin_vouchers v LEFT JOIN departments d ON d.department_id = v.department_id';
                $departmentOnly($s, 'v.department_id');
                $s['order'] = 'v.created_at DESC';
                $s['dates'] = ['DATE(v.created_at)', 'DATE(COALESCE(v.released_at, v.created_at))'];
                $s['status'] = 'v.status';
                $s['person'] = "IF($employeePay, '', v.payee_name)";
                $s['sums'] = ['net_amount_shown' => "IF($hidden, 0, v.net_amount)"];
                $s['note'] = 'Payroll, employee claim and final pay amounts and names are not shown in the chatbot.';
                break;
            case 'supplier_bills':
                $s['fields'] = "b.bill_no, sup.name AS supplier, b.supplier_invoice_no, d.name AS department, po.po_no, b.invoice_date, b.due_date, b.gross_amount, b.ewt_amount, b.match_status, b.status,"
                    . " (b.status = 'Open' AND b.due_date < CURDATE()) AS overdue";
                $s['from'] = 'fin_bills b JOIN suppliers sup ON sup.supplier_id = b.supplier_id LEFT JOIN departments d ON d.department_id = b.department_id LEFT JOIN purchase_orders po ON po.po_id = b.po_id';
                $departmentOnly($s, 'b.department_id');
                $s['order'] = "b.status = 'Open' DESC, b.due_date";
                $s['dates'] = ['b.invoice_date', 'b.invoice_date'];
                $s['status'] = 'b.status';
                $s['person'] = 'sup.name';
                $s['sums'] = ['gross_amount' => 'b.gross_amount', 'ewt_amount' => 'b.ewt_amount'];
                break;
            case 'receivables':
                $s['fields'] = "i.invoice_no, c.name AS customer, LEFT(i.description, 160) AS description, i.invoice_date, i.due_date, i.total, i.paid_amount, i.total - i.paid_amount AS balance, i.status,"
                    . " (i.status IN ('Unpaid', 'Partially paid') AND i.due_date < CURDATE()) AS overdue";
                $s['from'] = 'fin_invoices i LEFT JOIN fin_customers c ON c.customer_id = i.customer_id';
                if ($scope !== 'all') {
                    $s['where'][] = '1 = 0';
                }
                $s['order'] = "i.status IN ('Unpaid', 'Partially paid') DESC, i.due_date";
                $s['dates'] = ['i.invoice_date', 'i.invoice_date'];
                $s['status'] = 'i.status';
                $s['person'] = 'c.name';
                $s['scope'] = 'all';
                $s['sums'] = ['total' => "IF(i.status = 'Void', 0, i.total)", 'paid' => "IF(i.status = 'Void', 0, i.paid_amount)", 'balance' => "IF(i.status = 'Void', 0, i.total - i.paid_amount)"];
                break;
            case 'cash_position':
                $s['fields'] = 'ac.account_code, ac.name AS account, ROUND(COALESCE(SUM(l.debit - l.credit), 0), 2) AS balance';
                $s['from'] = "fin_accounts ac LEFT JOIN fin_journal_lines l ON l.account_code = ac.account_code AND EXISTS (SELECT 1 FROM fin_journal j WHERE j.entry_id = l.entry_id AND j.status = 'Posted')";
                $s['where'][] = 'ac.is_cash = 1 AND ac.is_active = 1';
                if ($scope !== 'all') {
                    $s['where'][] = '1 = 0';
                }
                $s['group'] = 'ac.account_code, ac.name';
                $s['order'] = 'ac.account_code';
                $s['person'] = null;
                $s['scope'] = 'all';
                $s['note'] = 'Balances from posted journal entries, as of now.';
                break;

                /* ---------- CORE1 hotel ---------- */
            case 'hotel_rooms':
                $s['fields'] = "r.room_no, t.name AS room_type, r.floor, r.housekeeping_status, EXISTS (SELECT 1 FROM hotel_reservations x WHERE x.room_id = r.room_id AND x.status = 'Checked in') AS occupied, t.base_rate";
                $s['from'] = 'hotel_rooms r JOIN hotel_room_types t ON t.type_id = r.type_id';
                $s['where'][] = 'r.is_active = 1';
                $s['order'] = 'r.room_no';
                $s['status'] = 'r.housekeeping_status';
                $s['person'] = null;
                $s['scope'] = 'all';
                break;
            case 'occupancy':
                $stays = "FROM hotel_reservations x WHERE x.status IN ('Confirmed', 'Checked in', 'Checked out')";
                $rooms = '(SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1)';
                $sold = "(SELECT COUNT(*) $stays AND x.arrival <= cal.night AND x.departure > cal.night)";
                $s['fields'] = "cal.night, $sold AS rooms_sold, $rooms AS rooms, ROUND(100 * $sold / NULLIF($rooms, 0), 1) AS occupancy_pct,"
                    . " (SELECT COUNT(*) $stays AND x.arrival = cal.night) AS arrivals, (SELECT COUNT(*) $stays AND x.departure = cal.night) AS departures";
                $s['from'] = '(SELECT DATE_ADD(CURDATE(), INTERVAL seq.n - 30 DAY) AS night FROM (WITH RECURSIVE nums(n) AS (SELECT 0 UNION ALL SELECT n + 1 FROM nums WHERE n < 120) SELECT n FROM nums) seq) cal';
                $s['order'] = 'cal.night < CURDATE(), cal.night';
                $s['dates'] = ['cal.night', 'cal.night'];
                $s['person'] = null;
                $s['scope'] = 'all';
                $s['note'] = 'Nights from 30 days ago to 90 days ahead; rooms sold counts confirmed, in-house and checked-out stays.';
                break;
            case 'reservations':
                $guest = "CONCAT(g.first_name, ' ', g.last_name)";
                $s['fields'] = "r.res_no, $guest AS guest_name, g.vip, t.name AS room_type, rm.room_no, r.arrival, r.departure, r.adults, r.children, r.source, r.stay_total, r.status";
                $s['from'] = 'hotel_reservations r JOIN hotel_guests g ON g.guest_id = r.guest_id LEFT JOIN hotel_room_types t ON t.type_id = r.type_id LEFT JOIN hotel_rooms rm ON rm.room_id = r.room_id';
                $s['order'] = 'r.arrival DESC';
                $s['dates'] = ['r.arrival', 'r.departure'];
                $s['status'] = 'r.status';
                $s['person'] = $guest;
                $s['scope'] = 'all';
                $s['sums'] = ['stay_total' => "IF(r.status IN ('Cancelled', 'No-show'), 0, r.stay_total)"];
                $s['note'] = 'Guest phone, email and ID are not shown in the chatbot.';
                break;
            case 'housekeeping_tasks':
                // Supervisors and the front desk see every room; a room attendant only the rooms assigned to them.
                $wide = $selfOnly ? 'self' : ($this->access->granted('housekeeping.manage') !== null || $this->access->granted('housekeeping.view') === 'all' ? 'all' : 'self');
                $attendant = "CONCAT(emp.first_name, ' ', emp.last_name)";
                $s['fields'] = "rm.room_no, k.task_date, k.kind, $attendant AS attendant, k.status, rm.housekeeping_status AS room_status, k.done_at";
                $s['from'] = 'hotel_hk_tasks k JOIN hotel_rooms rm ON rm.room_id = k.room_id LEFT JOIN employees emp ON emp.employee_id = k.employee_id';
                if ($wide !== 'all') {
                    $s['where'][] = 'k.employee_id = ?';
                    $s['params'][] = $me;
                }
                $s['order'] = 'k.task_date DESC, rm.room_no';
                $s['dates'] = ['k.task_date', 'k.task_date'];
                $s['status'] = 'k.status';
                $s['person'] = $attendant;
                $s['scope'] = $wide;
                break;
            case 'guest_feedback':
                $guest = "CONCAT(g.first_name, ' ', g.last_name)";
                $s['fields'] = "f.rating, LEFT(f.comments, 300) AS guest_comment, f.source, r.res_no, $guest AS guest_name, f.created_at";
                $s['from'] = 'hotel_feedback f LEFT JOIN hotel_reservations r ON r.reservation_id = f.reservation_id LEFT JOIN hotel_guests g ON g.guest_id = f.guest_id';
                $s['order'] = 'f.created_at DESC';
                $s['dates'] = ['DATE(f.created_at)', 'DATE(f.created_at)'];
                $s['status'] = 'f.rating';
                $s['person'] = $guest;
                $s['scope'] = 'all';
                break;

                /* ---------- CORE2 restaurant ---------- */
            case 'restaurant_sales':
                $s['fields'] = "DATE(o.closed_at) AS sale_date, ou.name AS outlet, COUNT(*) AS orders, SUM(o.covers) AS covers, ROUND(SUM(o.discount), 2) AS discounts,"
                    . " ROUND(SUM(o.total), 2) AS sales, SUM(o.status = 'Charged to room') AS charged_to_rooms";
                $s['from'] = 'rest_orders o JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id';
                $s['where'][] = "o.status IN ('Paid', 'Charged to room') AND o.closed_at IS NOT NULL";
                $s['group'] = 'DATE(o.closed_at), ou.outlet_id, ou.name';
                $s['order'] = 'sale_date DESC, outlet';
                $s['dates'] = ['DATE(o.closed_at)', 'DATE(o.closed_at)'];
                $s['person'] = 'ou.name';
                $s['scope'] = 'all';
                $s['sums'] = ['sales' => 'o.total', 'discounts' => 'o.discount'];
                $s['note'] = 'Sales are VAT-inclusive, after discounts; voided orders are excluded.';
                break;
            case 'open_orders':
                $s['fields'] = 'o.order_no, ou.name AS outlet, o.order_type, tb.name AS table_name, o.covers, o.total, o.opened_at';
                $s['from'] = 'rest_orders o JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id LEFT JOIN rest_tables tb ON tb.table_id = o.table_id';
                $s['where'][] = "o.status = 'Open'";
                $s['order'] = 'o.opened_at';
                $s['dates'] = ['DATE(o.opened_at)', 'DATE(o.opened_at)'];
                $s['person'] = 'ou.name';
                $s['scope'] = 'all';
                $s['sums'] = ['total' => 'o.total'];
                break;
            case 'restaurant_order_status':
                $s['fields'] = 'o.order_no, o.status, o.total, o.payment_method, o.closed_at, ou.name AS outlet';
                $s['from'] = 'rest_orders o JOIN rest_outlets ou ON ou.outlet_id = o.outlet_id';
                $s['order'] = 'o.closed_at DESC, o.opened_at DESC';
                $s['dates'] = null;
                $s['status'] = null;
                $s['person'] = null;
                $s['scope'] = 'pos';
                $s['note'] = 'Returns only the exact requested order number and its payment status.';
                break;
            case 'menu_items':
                $s['fields'] = 'm.code, m.name, m.category, m.kind, m.price, m.is_available';
                $s['from'] = 'rest_menu_items m';
                $s['order'] = 'm.category, m.name';
                $s['status'] = 'm.category';
                $s['person'] = 'm.name';
                $s['scope'] = 'catalog';
                break;
            case 'banquets':
                $s['fields'] = 'ev.event_no, ev.event_name, ev.event_type, c.name AS customer, ev.event_date, ev.start_time, ev.end_time, f.name AS hall, ev.pax, ev.total, ev.deposit_required, ev.deposit_paid, ev.status';
                $s['from'] = 'rest_events ev LEFT JOIN fin_customers c ON c.customer_id = ev.customer_id LEFT JOIN facilities f ON f.facility_id = ev.facility_id';
                $s['order'] = 'ev.event_date DESC';
                $s['dates'] = ['ev.event_date', 'ev.event_date'];
                $s['status'] = 'ev.status';
                $s['person'] = "CONCAT_WS(' ', ev.event_name, c.name)";
                $s['scope'] = 'all';
                $s['sums'] = ['total' => "IF(ev.status = 'Cancelled', 0, ev.total)", 'deposit_paid' => 'ev.deposit_paid'];
                $s['note'] = 'Contact person and phone are not shown in the chatbot.';
                break;

                /* ---------- LOG2 fleet ---------- */
            case 'trips':
                // Dispatchers see every trip; others their requests by trip.request scope, and drivers the trips they drive.
                $wide = $selfOnly ? 'self' : ($this->access->granted('trip.dispatch') !== null ? 'all' : $this->access->scope('trip.request'));
                [$filter, $filterParams] = $ownerScope($wide, 't');
                if ($wide !== 'all') {
                    $filter = "($filter OR t.driver_id = ?)";
                    $filterParams[] = $me;
                }
                $driver = "CONCAT(dr.first_name, ' ', dr.last_name)";
                $s['fields'] = "t.trip_no, t.trip_type, LEFT(t.purpose, 160) AS purpose, t.pickup, t.destination, t.depart_at, t.return_at, t.passengers, v.plate_no, $driver AS driver, t.status";
                $s['from'] = 'fleet_trips t LEFT JOIN fleet_vehicles v ON v.vehicle_id = t.vehicle_id LEFT JOIN employees dr ON dr.employee_id = t.driver_id';
                $s['where'][] = $filter;
                $s['params'] = $filterParams;
                $s['scope'] = $wide;
                $s['order'] = 't.depart_at DESC';
                $s['dates'] = ['DATE(t.depart_at)', 'DATE(t.return_at)'];
                $s['status'] = 't.status';
                $s['person'] = $driver;
                break;
            case 'vehicles':
                $s['fields'] = "v.plate_no, v.name, v.type, v.seats, v.fuel_type, v.odometer, v.status, v.or_cr_expiry, v.insurance_expiry,"
                    . " (LEAST(COALESCE(v.or_cr_expiry, '9999-12-31'), COALESCE(v.insurance_expiry, '9999-12-31')) <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS papers_expire_within_30_days";
                $s['from'] = 'fleet_vehicles v';
                $s['order'] = 'v.plate_no';
                $s['status'] = 'v.status';
                $s['person'] = "CONCAT_WS(' ', v.plate_no, v.name)";
                $s['scope'] = 'catalog';
                break;
            case 'fuel_logs':
                $s['fields'] = 'fl.fuel_date, v.plate_no, fl.liters, fl.amount AS fuel_cost, ROUND(fl.amount / NULLIF(fl.liters, 0), 2) AS price_per_liter, fl.odometer, fl.station, d.name AS department';
                $s['from'] = 'fleet_fuel_logs fl JOIN fleet_vehicles v ON v.vehicle_id = fl.vehicle_id LEFT JOIN departments d ON d.department_id = fl.department_id';
                $departmentOnly($s, 'fl.department_id');
                $s['order'] = 'fl.fuel_date DESC';
                $s['dates'] = ['fl.fuel_date', 'fl.fuel_date'];
                $s['person'] = "CONCAT_WS(' ', v.plate_no, v.name)";
                $s['sums'] = ['fuel_cost' => 'fl.amount', 'liters' => 'fl.liters'];
                break;
            default:
                throw new InvalidArgumentException('Unknown dataset.');
        }
        // Datasets keyed on an employee row use the RBAC employee filter.
        if (str_contains($s['from'], 'JOIN employees e ON') && !in_array($dataset, ['recognitions', 'facility_reservations'], true)) {
            [$sql, $params] = $employeeScope($scope);
            array_unshift($s['where'], $sql);
            $s['params'] = array_merge($params, $s['params']);
        }
        if ($dataset === 'headcount' && $scope !== 'all' && $department === '') {
            $s['where'][] = '1 = 0';
        }
        return $s;
    }

    private function rows(string $sql, array $params): array
    {
        $statement = $this->conn->prepare($sql);
        if (!$statement) {
            throw new RuntimeException('Unable to prepare module query.');
        }
        try {
            if ($params) {
                $types = '';
                foreach ($params as $value) {
                    $types .= is_int($value) ? 'i' : 's';
                }
                $statement->bind_param($types, ...$params);
            }
            if (!$statement->execute()) {
                throw new RuntimeException('Unable to read module records.');
            }
            $result = $statement->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        } finally {
            $statement->close();
        }
    }
}
