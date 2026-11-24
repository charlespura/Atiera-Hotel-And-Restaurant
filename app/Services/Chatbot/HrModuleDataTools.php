<?php
require_once __DIR__ . '/ChatbotAccess.php';

/**
 * Read-only chatbot access to the HR1, HR2, HR4 and Administrative modules
 * (plus HR3 overtime and official business), through one tool so each AI
 * request stays small.
 *
 * - A dataset is offered only when one of the user's roles has its RBAC permission.
 * - Rows are limited with the same scope rules as the module's own page.
 * - Never returned: salary, pay or contract amounts, contact details, government
 *   IDs, resumes, private comments and answers, file paths or verification codes.
 */
final class HrModuleDataTools
{
    public const NAME = 'get_module_records';

    /**
     * dataset => [module, description for the AI, permissions (any one grants it; [] = everyone),
     *             related page key from hr_module_pages()/ChatbotNavigation]
     */
    private const DATASETS = [
        'job_openings' => ['HR1', 'open job postings (all statuses for recruiters)', [], 'careers'],
        'requisitions' => ['HR1', 'manpower requisitions: position, slots, needed-by date, status', ['recruitment.requisition.create', 'recruitment.requisition.approve'], 'requisitions'],
        'applications' => ['HR1', 'job applications: applicant, job, pipeline stage', ['recruitment.application.view'], 'applicant_pipeline'],
        'interviews' => ['HR1', 'scheduled interviews: applicant, job, round, time, status', ['recruitment.interview.feedback', 'recruitment.interview.schedule'], 'interviews'],
        'job_offers' => ['HR1', 'job offers: applicant, position, start date, status (no salary)', ['recruitment.offer.create', 'recruitment.offer.approve'], 'job_offers'],
        'onboarding_tasks' => ['HR1', 'new-hire onboarding tasks with due dates and Open/Done', ['onboarding.task.view'], 'onboarding_tasks'],
        'probation_reviews' => ['HR1', 'probation reviews: month, due date, status', ['probation.review.submit', 'probation.review.approve'], 'probation'],
        'appraisals' => ['HR1', 'performance appraisals: cycle, status, rating', ['performance.self', 'performance.review', 'performance.manage'], 'appraisals'],
        'recognitions' => ['HR1', 'recognition wall posts', ['recognition.post', 'recognition.moderate'], 'recognition'],
        'courses' => ['HR2', 'LMS course catalog', ['learning.course.enroll', 'learning.course.manage'], 'courses'],
        'course_enrollments' => ['HR2', 'course enrollments: course, status, score, completion', ['learning.course.enroll', 'learning.course.manage'], 'my_learning'],
        'training_sessions' => ['HR2', 'training sessions (your own; all for training officers)', [], 'training_sessions'],
        'competency_assessments' => ['HR2', 'competency assessments: competency, level, assessor', ['competency.assess', 'competency.manage'], 'competencies'],
        'succession_plans' => ['HR2', 'succession plans: key position, incumbent, risk, candidates', ['succession.plan.view', 'succession.plan.manage'], 'succession'],
        'document_requests' => ['HR2', 'COE, BIR 2316 and payslip-copy requests and status', ['document.request', 'document.manage'], 'documents'],
        'profile_change_requests' => ['HR2', 'profile change requests: field and status (no values)', ['ess.profile.update', 'ess.request.approve'], 'profile_requests'],
        'announcements' => ['HR2', 'current announcements and policies, with your acknowledgment', [], 'announcements'],
        'overtime_requests' => ['HR3', 'overtime requests: date, hours, status', ['overtime.request', 'overtime.approve'], 'overtime'],
        'official_business' => ['HR3', 'official business requests: date, destination, status', ['ob.request', 'ob.approve'], 'official_business'],
        'payslips' => ['HR4', 'payslip list: payroll period, pay date, status (no amounts)', ['payslip.view'], 'payslips'],
        'payroll_periods' => ['HR4', 'payroll periods: dates, pay date, status, payslip count (no totals)', ['payroll.run', 'payroll.approve', 'payroll.release'], 'payroll_periods'],
        'benefit_plans' => ['HR4', 'benefit plans: name, provider, type, coverage', ['benefits.enroll', 'benefits.manage'], 'my_benefits'],
        'benefit_enrollments' => ['HR4', 'benefit enrollments: plan, status', ['benefits.enroll', 'benefits.manage'], 'my_benefits'],
        'separations' => ['HR4', 'resignations/separations: type, last day, status, clearance progress', ['separation.request', 'separation.clearance.sign', 'separation.approve'], 'separations'],
        'headcount' => ['HR4', 'active headcount per department', ['analytics.view'], 'analytics'],
        'facilities' => ['ADM', 'rooms, halls, equipment and vehicles that can be booked', ['facility.reserve', 'facility.manage'], 'facilities'],
        'facility_reservations' => ['ADM', 'facility bookings: facility, time, booked by, status', ['facility.reserve', 'facility.manage'], 'facilities'],
        'records' => ['ADM', 'documents and records register: title, category, access, status', ['records.view', 'records.manage'], 'records'],
        'legal_matters' => ['ADM', 'contracts, permits and cases: dates, next action, status (no amounts)', ['legal.view', 'legal.manage'], 'legal'],
        'visitors' => ['ADM', 'visitors: name, company, host, expected time, status (no phone or ID)', ['visitor.register', 'visitor.manage'], 'visitors'],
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
            if (!$permissions || $this->access->granted(...$permissions) !== null) $names[] = $name;
        }
        return $names;
    }

    public function definition(): ?array
    {
        $names = $this->available();
        if (!$names) return null;
        $lines = [];
        foreach ($names as $name) $lines[] = $name . ' (' . self::DATASETS[$name][0] . ': ' . self::DATASETS[$name][1] . ')';
        return ['type' => 'function', 'function' => [
            'name' => self::NAME,
            'description' => 'Read live HR1/HR2/HR4/Administrative records (and HR3 overtime/official business), limited to what the signed-in user\'s roles allow. '
                . 'Datasets: ' . implode('; ', $lines) . '. Returns exact totals and status counts. Amounts, contact details and private comments are never returned; '
                . 'for those, link the related_page with get_navigation_link.',
            'parameters' => ['type' => 'object', 'properties' => [
                'dataset' => ['type' => 'string', 'enum' => $names],
                'employee_name' => ['type' => 'string', 'description' => 'Optional name filter (employee, applicant, visitor host or recognized employee).'],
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
        $spec = $this->spec($dataset, !empty($arguments['self_only']));
        $where = $spec['where'];
        $params = $spec['params'];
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
        if ($start !== null && $spec['dates'] !== null) $result['date_range'] = ['start_date' => $start, 'end_date' => $end];
        if ($spec['note'] !== '') $result['note'] = $spec['note'];
        return $result;
    }

    /** SQL pieces for one dataset; every row filter comes from the server-side scope. */
    private function spec(string $dataset, bool $selfOnly): array
    {
        $me = (string) $this->identity['employee_id'];
        $department = (string) ($this->identity['department_id'] ?? '');
        $permissions = self::DATASETS[$dataset][2];
        $scope = $permissions ? $this->access->scope(...$permissions) : 'self';
        if ($selfOnly) $scope = 'self';
        $person = "CONCAT(e.first_name, ' ', e.last_name)";
        $s = ['fields' => '', 'from' => '', 'from_params' => [], 'where' => [], 'params' => [], 'order' => '', 'dates' => null,
            'status' => null, 'person' => $person, 'group' => null, 'scope' => $scope, 'note' => ''];
        // Same rule as hr_scope_filter(): department scope also includes my own records.
        $employeeScope = static function (string $scope) use ($me, $department): array {
            if ($scope === 'all') return ['1 = 1', []];
            if ($scope === 'department') return ['(e.department_id = ? OR e.employee_id = ?)', [$department, $me]];
            return ['e.employee_id = ?', [$me]];
        };
        $applicant = "CONCAT(ap.first_name, ' ', ap.last_name)";
        $hiring = 'applications a JOIN applicants ap ON ap.applicant_id = a.applicant_id JOIN job_postings jp ON jp.posting_id = a.posting_id'
            . ' LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id';
        $panel = 'EXISTS (SELECT 1 FROM interviews pi JOIN interview_panel ip ON ip.interview_id = pi.interview_id WHERE pi.application_id = a.application_id AND ip.employee_id = ?)';
        $named = "CONCAT(e.first_name, ' ', e.last_name) AS employee_name, ";

        switch ($dataset) {
            case 'job_openings':
                $manage = $this->access->granted('recruitment.job.manage') !== null;
                $s['fields'] = 'jp.title, d.name AS department, jp.location, jr.slots, jp.opens_at, jp.closes_at, jp.status';
                $s['from'] = 'job_postings jp LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id LEFT JOIN departments d ON d.department_id = jr.department_id';
                if (!$manage) $s['where'][] = "jp.status = 'Published' AND jp.opens_at <= CURDATE() AND (jp.closes_at IS NULL OR jp.closes_at >= CURDATE())";
                $s['order'] = 'jp.opens_at DESC, jp.title';
                $s['dates'] = ['jp.opens_at', "COALESCE(jp.closes_at, '9999-12-31')"];
                $s['status'] = 'jp.status'; $s['person'] = null; $s['scope'] = $manage ? 'all' : 'published';
                break;
            case 'requisitions':
                $s['fields'] = 'p.title AS position, d.name AS department, r.slots, r.needed_by, r.status, r.created_at';
                $s['from'] = 'job_requisitions r LEFT JOIN positions p ON p.position_id = r.position_id LEFT JOIN departments d ON d.department_id = r.department_id';
                if ($this->access->granted('recruitment.requisition.approve') !== 'all') {
                    $s['where'][] = 'r.department_id = ?'; $s['params'][] = $department; $s['scope'] = 'department';
                } else $s['scope'] = 'all';
                $s['order'] = 'r.created_at DESC'; $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)'];
                $s['status'] = 'r.status'; $s['person'] = null;
                break;
            case 'applications':
            case 'interviews':
            case 'job_offers':
                if ($dataset === 'job_offers') {
                    // Offers have no "own" rows: recruiters see all, managers their department.
                    if ($scope === 'all') $filter = ['1 = 1', []];
                    elseif ($scope === 'department') $filter = ['jr.department_id = ?', [$department]];
                    else $filter = ['1 = 0', []];
                } else {
                    // Same as hr1_application_scope(): department or interview-panel seat.
                    if ($scope === 'all') $filter = ['1 = 1', []];
                    elseif ($scope === 'department') $filter = ["(jr.department_id = ? OR $panel)", [$department, $me]];
                    else $filter = [$panel, [$me]];
                }
                $s['where'][] = $filter[0]; $s['params'] = $filter[1]; $s['person'] = $applicant;
                if ($dataset === 'applications') {
                    $s['fields'] = "a.reference_no, $applicant AS applicant_name, jp.title AS job_title, d.name AS department, a.stage, a.created_at AS applied_at";
                    $s['from'] = $hiring . ' LEFT JOIN departments d ON d.department_id = jr.department_id';
                    $s['order'] = 'a.created_at DESC'; $s['dates'] = ['DATE(a.created_at)', 'DATE(a.created_at)']; $s['status'] = 'a.stage';
                } elseif ($dataset === 'interviews') {
                    $s['fields'] = "a.reference_no, $applicant AS applicant_name, jp.title AS job_title, i.round, i.scheduled_at, i.mode, i.status";
                    $s['from'] = 'interviews i JOIN applications a ON a.application_id = i.application_id JOIN applicants ap ON ap.applicant_id = a.applicant_id'
                        . ' JOIN job_postings jp ON jp.posting_id = a.posting_id LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id';
                    $s['order'] = 'i.scheduled_at DESC'; $s['dates'] = ['DATE(i.scheduled_at)', 'DATE(i.scheduled_at)']; $s['status'] = 'i.status';
                } else {
                    $s['fields'] = "a.reference_no, $applicant AS applicant_name, p.title AS position, o.start_date, o.expires_at, o.status";
                    $s['from'] = 'job_offers o JOIN applications a ON a.application_id = o.application_id JOIN applicants ap ON ap.applicant_id = a.applicant_id'
                        . ' JOIN job_postings jp ON jp.posting_id = a.posting_id LEFT JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id'
                        . ' LEFT JOIN positions p ON p.position_id = o.position_id';
                    $s['order'] = 'o.created_at DESC'; $s['dates'] = ['DATE(o.created_at)', 'DATE(o.created_at)']; $s['status'] = 'o.status';
                    $s['note'] = 'Salary amounts are not available in the chatbot; open the Job offers page.';
                }
                break;
            case 'onboarding_tasks':
                $s['fields'] = $named . "t.title, t.owner_area, t.due_date, IF(t.completed_at IS NULL, 'Open', 'Done') AS status, t.completed_at";
                $s['from'] = 'onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id';
                $s['order'] = 't.completed_at IS NOT NULL, t.due_date, t.title'; $s['dates'] = ['t.due_date', 't.due_date'];
                $s['status'] = "IF(t.completed_at IS NULL, 'Open', 'Done')";
                break;
            case 'probation_reviews':
                $s['fields'] = $named . 'r.review_month, r.due_date, r.status, r.recommendation';
                $s['from'] = 'probation_reviews r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.due_date DESC'; $s['dates'] = ['r.due_date', 'r.due_date']; $s['status'] = 'r.status';
                break;
            case 'appraisals':
                $s['fields'] = $named . 'c.name AS cycle, c.period_start, c.period_end, c.due_date, a.status, a.overall_rating, a.final_score';
                $s['from'] = 'appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id JOIN employees e ON e.employee_id = a.employee_id';
                $s['order'] = 'c.period_end DESC, e.first_name'; $s['dates'] = ['c.period_start', 'c.period_end']; $s['status'] = 'a.status';
                break;
            case 'recognitions':
                // The wall is visible to every employee; hidden posts are excluded.
                $s['fields'] = "CONCAT(f.first_name, ' ', f.last_name) AS from_employee, CONCAT(e.first_name, ' ', e.last_name) AS to_employee, r.badge, LEFT(r.message, 200) AS message, r.created_at";
                $s['from'] = 'recognitions r JOIN employees f ON f.employee_id = r.from_employee_id JOIN employees e ON e.employee_id = r.to_employee_id';
                $s['where'][] = 'r.is_hidden = 0';
                if ($selfOnly) { $s['where'][] = 'e.employee_id = ?'; $s['params'][] = $me; }
                $s['order'] = 'r.created_at DESC'; $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)'];
                $s['scope'] = $selfOnly ? 'self' : 'company_wall';
                break;
            case 'courses':
                $s['fields'] = 'c.title, c.category, c.is_mandatory, c.passing_score, c.status';
                $s['from'] = 'courses c';
                if ($this->access->granted('learning.course.manage') !== 'all') $s['where'][] = "c.status = 'Published'";
                $s['order'] = 'c.is_mandatory DESC, c.title'; $s['status'] = 'c.status'; $s['person'] = null; $s['scope'] = 'catalog';
                break;
            case 'course_enrollments':
                $s['fields'] = $named . 'c.title AS course, ce.status, ce.score, ce.attempts, ce.enrolled_at, ce.completed_at, ce.certificate_no';
                $s['from'] = 'course_enrollments ce JOIN courses c ON c.course_id = ce.course_id JOIN employees e ON e.employee_id = ce.employee_id';
                $s['order'] = 'ce.enrolled_at DESC'; $s['dates'] = ['DATE(ce.enrolled_at)', 'DATE(COALESCE(ce.completed_at, NOW()))']; $s['status'] = 'ce.status';
                break;
            case 'training_sessions':
                $manage = !$selfOnly && $this->access->granted('training.session.manage', 'training.attendance.mark') === 'all';
                $s['fields'] = 's.title, s.trainer, s.location, s.starts_at, s.ends_at, s.status, me.attendance AS my_attendance,'
                    . ' (SELECT COUNT(*) FROM training_participants tp WHERE tp.session_id = s.session_id) AS participants';
                $s['from'] = 'training_sessions s LEFT JOIN training_participants me ON me.session_id = s.session_id AND me.employee_id = ?';
                $s['from_params'] = [$me];
                if (!$manage) $s['where'][] = 'me.employee_id IS NOT NULL';
                $s['order'] = 's.starts_at DESC'; $s['dates'] = ['DATE(s.starts_at)', 'DATE(s.ends_at)']; $s['status'] = 's.status';
                $s['person'] = null; $s['scope'] = $manage ? 'all' : 'self';
                break;
            case 'competency_assessments':
                $s['fields'] = $named . 'c.name AS competency, c.category, a.level, a.assessor_type, a.assessed_at';
                $s['from'] = 'competency_assessments a JOIN competencies c ON c.competency_id = a.competency_id JOIN employees e ON e.employee_id = a.employee_id';
                $s['order'] = 'a.assessed_at DESC'; $s['dates'] = ['DATE(a.assessed_at)', 'DATE(a.assessed_at)'];
                break;
            case 'succession_plans':
                $s['fields'] = "p.title AS position, d.name AS department, CONCAT(inc.first_name, ' ', inc.last_name) AS incumbent, sp.risk,"
                    . ' (SELECT COUNT(*) FROM succession_candidates sc WHERE sc.plan_id = sp.plan_id) AS candidates,'
                    . " (SELECT COUNT(*) FROM succession_candidates sc WHERE sc.plan_id = sp.plan_id AND sc.readiness = 'Ready now') AS ready_now";
                $s['from'] = 'succession_plans sp JOIN positions p ON p.position_id = sp.position_id LEFT JOIN employees inc ON inc.employee_id = sp.incumbent_employee_id'
                    . ' LEFT JOIN departments d ON d.department_id = COALESCE(p.department_id, inc.department_id)';
                if ($scope === 'department') { $s['where'][] = '(p.department_id = ? OR inc.department_id = ?)'; $s['params'] = [$department, $department]; }
                elseif ($scope !== 'all') $s['where'][] = '1 = 0';
                $s['order'] = "FIELD(sp.risk, 'High', 'Medium', 'Low'), p.title"; $s['status'] = 'sp.risk';
                $s['person'] = "CONCAT(inc.first_name, ' ', inc.last_name)";
                break;
            case 'document_requests':
                $s['fields'] = $named . 'r.doc_type, r.tax_year, r.status, r.created_at, r.processed_at';
                $s['from'] = 'document_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.created_at DESC'; $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)']; $s['status'] = 'r.status';
                break;
            case 'profile_change_requests':
                $s['fields'] = $named . 'r.field_name, r.status, r.created_at, r.reviewed_at';
                $s['from'] = 'ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.created_at DESC'; $s['dates'] = ['DATE(r.created_at)', 'DATE(r.created_at)']; $s['status'] = 'r.status';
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
                if ($this->access->granted('announcement.manage') !== 'all') { $s['where'][] = '(a.department_id IS NULL OR a.department_id = ?)'; $s['params'][] = $department; }
                $s['order'] = 'a.published_at DESC'; $s['dates'] = ['DATE(a.published_at)', 'DATE(a.published_at)']; $s['status'] = 'a.category';
                $s['person'] = null; $s['scope'] = 'audience';
                break;
            case 'overtime_requests':
                $s['fields'] = $named . 'r.work_date, r.start_at, r.end_at, r.hours, r.filed_late, r.status';
                $s['from'] = 'overtime_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.work_date DESC'; $s['dates'] = ['r.work_date', 'r.work_date']; $s['status'] = 'r.status';
                break;
            case 'official_business':
                $s['fields'] = $named . 'r.work_date, r.whole_day, r.hours, r.destination, r.status';
                $s['from'] = 'ob_requests r JOIN employees e ON e.employee_id = r.employee_id';
                $s['order'] = 'r.work_date DESC'; $s['dates'] = ['r.work_date', 'r.work_date']; $s['status'] = 'r.status';
                break;
            case 'payslips':
                $s['fields'] = $named . 'pp.name AS payroll_period, pp.run_type, pp.start_date, pp.end_date, pp.pay_date, pp.status AS period_status';
                $s['from'] = 'payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id JOIN employees e ON e.employee_id = ps.employee_id';
                // Employees see a payslip only after release, like the My payslips page.
                if ($scope !== 'all') $s['where'][] = "pp.status = 'Released'";
                $s['order'] = 'pp.end_date DESC, e.first_name'; $s['dates'] = ['pp.start_date', 'pp.end_date']; $s['status'] = 'pp.status';
                $s['note'] = 'Pay amounts are never shown in the chatbot; open My payslips to view them.';
                break;
            case 'payroll_periods':
                $s['fields'] = 'pp.name, pp.run_type, pp.start_date, pp.end_date, pp.pay_date, pp.status, (SELECT COUNT(*) FROM payslips ps WHERE ps.period_id = pp.period_id) AS payslips';
                $s['from'] = 'payroll_periods pp';
                if ($scope !== 'all') $s['where'][] = '1 = 0';
                $s['order'] = 'pp.end_date DESC'; $s['dates'] = ['pp.start_date', 'pp.end_date']; $s['status'] = 'pp.status'; $s['person'] = null;
                $s['note'] = 'Payroll totals are not shown in the chatbot; open Payroll periods.';
                break;
            case 'benefit_plans':
                $s['fields'] = 'p.name, p.provider, p.type, p.coverage, p.is_active';
                $s['from'] = 'benefit_plans p';
                if ($this->access->granted('benefits.manage') !== 'all') $s['where'][] = 'p.is_active = 1';
                $s['order'] = 'p.type, p.name'; $s['status'] = 'p.type'; $s['person'] = null; $s['scope'] = 'catalog';
                break;
            case 'benefit_enrollments':
                $s['fields'] = $named . 'p.name AS plan, p.type, b.status, b.requested_at, b.decided_at';
                $s['from'] = 'benefit_enrollments b JOIN benefit_plans p ON p.plan_id = b.plan_id JOIN employees e ON e.employee_id = b.employee_id';
                $s['order'] = 'b.requested_at DESC'; $s['dates'] = ['DATE(b.requested_at)', 'DATE(b.requested_at)']; $s['status'] = 'b.status';
                break;
            case 'separations':
                $s['fields'] = $named . 's.type, s.last_day, s.status, s.created_at,'
                    . " (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id AND c.status = 'Cleared') AS clearance_cleared,"
                    . ' (SELECT COUNT(*) FROM clearance_items c WHERE c.separation_id = s.separation_id) AS clearance_total';
                $s['from'] = 'separations s JOIN employees e ON e.employee_id = s.employee_id';
                $s['order'] = 's.created_at DESC'; $s['dates'] = ['s.last_day', 's.last_day']; $s['status'] = 's.status';
                $s['note'] = 'Reasons and final pay are not shown in the chatbot.';
                break;
            case 'headcount':
                $s['fields'] = "COALESCE(d.name, 'No department') AS department, COUNT(*) AS active_employees";
                $s['from'] = 'employees e LEFT JOIN departments d ON d.department_id = e.department_id';
                $s['where'][] = 'e.status IN (1, 2)';
                if ($scope !== 'all') { $s['where'][] = 'e.department_id = ?'; $s['params'][] = $department; }
                $s['group'] = 'd.department_id, d.name'; $s['order'] = 'department'; $s['person'] = null;
                break;
            case 'facilities':
                $s['fields'] = 'f.name, f.type, f.location, f.capacity, f.is_active';
                $s['from'] = 'facilities f';
                if ($this->access->granted('facility.manage') !== 'all') $s['where'][] = 'f.is_active = 1';
                $s['order'] = "FIELD(f.type, 'Hall', 'Room', 'Equipment', 'Vehicle'), f.name"; $s['status'] = 'f.type'; $s['person'] = null; $s['scope'] = 'catalog';
                break;
            case 'facility_reservations':
                $s['fields'] = $named . 'f.name AS facility, r.purpose, r.start_at, r.end_at, r.attendees, r.status';
                $s['from'] = 'facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id JOIN employees e ON e.employee_id = r.employee_id';
                if ($this->access->granted('facility.manage') !== 'all') {
                    // Like the Facilities page: everyone sees the pending/approved schedule, plus all of their own bookings.
                    $s['where'][] = "(r.status IN ('Pending', 'Approved') OR r.employee_id = ?)"; $s['params'][] = $me;
                    $s['scope'] = 'schedule';
                }
                if ($selfOnly) { $s['where'][] = 'r.employee_id = ?'; $s['params'][] = $me; $s['scope'] = 'self'; }
                $s['order'] = 'r.start_at DESC'; $s['dates'] = ['DATE(r.start_at)', 'DATE(r.end_at)']; $s['status'] = 'r.status';
                break;
            case 'records':
                // Same as the records page: never disposed; access level decides who sees it.
                $s['fields'] = 'd.title, d.category, dep.name AS department, d.access, d.status, d.current_version, d.dispose_after, d.updated_at';
                $s['from'] = 'records_documents d LEFT JOIN departments dep ON dep.department_id = d.department_id';
                $s['where'][] = "d.status <> 'Disposed'";
                $wide = $this->access->granted('records.manage', 'records.view');
                if ($wide === 'department') { $s['where'][] = "(d.access = 'All staff' OR (d.access = 'Department' AND d.department_id = ?))"; $s['params'][] = $department; }
                elseif ($wide !== 'all') $s['where'][] = "d.access = 'All staff'";
                $s['order'] = 'd.updated_at DESC'; $s['dates'] = ['DATE(d.updated_at)', 'DATE(d.updated_at)']; $s['status'] = 'd.status';
                $s['person'] = null; $s['scope'] = $wide ?? 'self';
                break;
            case 'legal_matters':
                $s['fields'] = 'm.type, m.title, m.counterparty, m.reference_no, dep.name AS department, m.start_date, m.end_date, m.next_action, m.next_action_date, m.status,'
                    . " (m.status = 'Open' AND m.end_date IS NOT NULL AND m.end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_within_30_days";
                $s['from'] = 'legal_matters m LEFT JOIN departments dep ON dep.department_id = m.department_id';
                if ($scope === 'department') { $s['where'][] = 'm.department_id = ?'; $s['params'][] = $department; }
                elseif ($scope !== 'all') $s['where'][] = '1 = 0';
                $s['order'] = "m.status = 'Closed', m.end_date IS NULL, m.end_date"; $s['dates'] = ["COALESCE(m.start_date, '0001-01-01')", "COALESCE(m.end_date, '9999-12-31')"];
                $s['status'] = 'm.status'; $s['person'] = null;
                $s['note'] = 'Contract values are not shown in the chatbot.';
                break;
            case 'visitors':
                $s['fields'] = 'v.visitor_name, v.company, v.purpose, v.host_name, v.expected_at, v.checked_in_at, v.checked_out_at, v.status';
                $s['from'] = 'visitors v';
                if ($selfOnly || $this->access->granted('visitor.manage') !== 'all') { $s['where'][] = 'v.host_employee_id = ?'; $s['params'][] = $me; $s['scope'] = 'self'; }
                else $s['scope'] = 'all';
                $s['order'] = 'v.expected_at DESC'; $s['dates'] = ['DATE(v.expected_at)', 'DATE(v.expected_at)']; $s['status'] = 'v.status';
                $s['person'] = 'v.host_name';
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
        if ($dataset === 'headcount' && $scope !== 'all' && $department === '') $s['where'][] = '1 = 0';
        return $s;
    }

    private function rows(string $sql, array $params): array
    {
        $statement = $this->conn->prepare($sql);
        if (!$statement) throw new RuntimeException('Unable to prepare module query.');
        try {
            if ($params) {
                $types = '';
                foreach ($params as $value) $types .= is_int($value) ? 'i' : 's';
                $statement->bind_param($types, ...$params);
            }
            if (!$statement->execute()) throw new RuntimeException('Unable to read module records.');
            $result = $statement->get_result();
            return $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        } finally {
            $statement->close();
        }
    }
}
