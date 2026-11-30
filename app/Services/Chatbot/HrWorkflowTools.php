<?php
require_once __DIR__ . '/ChatbotAccess.php';
require_once dirname(__DIR__, 2) . '/Support/hr3_notifications.php'; // HR3 notifications (no database triggers)

/** Employee submissions, review queues and exports behind the same preview flow. */
final class HrWorkflowTools
{
    private HrActionStore $store;
    private array $identity;
    private const ACTIONS = ['prepare_leave_request', 'prepare_leave_cancellation', 'prepare_attendance_correction',
        'prepare_correction_review', 'prepare_claim_draft', 'prepare_onboarding', 'prepare_onboarding_task'];

    public function __construct(HrActionStore $store, array $identity) { $this->store = $store; $this->identity = $identity; }
    public function supports(string $name): bool { return in_array($name, array_merge(self::ACTIONS, ['get_hr_workflow_options', 'list_hr_workflows', 'generate_hr_report']), true); }
    // RBAC decides who reviews and who sees all departments (see ChatbotAccess::authority()).
    private function admin(): bool { return ChatbotAccess::fromIdentity($this->identity)->authority() === 'admin'; }
    private function manager(): bool { return ChatbotAccess::fromIdentity($this->identity)->authority() === 'manager'; }
    public function authorize(string $action): void
    {
        if (!$this->supports($action)) throw new InvalidArgumentException('That workflow is unavailable.');
        if (in_array($action, ['prepare_correction_review','prepare_onboarding'], true) && !$this->admin() && !$this->manager()) throw new InvalidArgumentException('Only administrators and department managers can perform this action.');
    }
    public function definitions(): array
    {
        $s = ['type' => 'string']; $defs = [];
        $add = static function ($name, $description, $properties, $required = []) use (&$defs): void {
            $defs[] = ['type' => 'function', 'function' => ['name' => $name, 'description' => $description,
                'parameters' => ['type' => 'object', 'properties' => $properties ?: (object) [], 'required' => $required, 'additionalProperties' => false]]];
        };
        $person = ['employee_name' => $s, 'employee_id' => $s];
        $add('get_hr_workflow_options', 'Read available leave types, active claim event types/currencies, and your verified name. Does not write.', []);
        $add('list_hr_workflows', 'Read scoped leave request IDs, attendance correction requests, onboarding checklists/tasks or claim draft references. Use scope=self for my requests, department for a manager team, all only for admin.',
            ['kind' => ['type' => 'string', 'enum' => ['leave','attendance_correction','onboarding','claim_draft']], 'scope' => ['type' => 'string', 'enum' => ['self','department','all']]] + $person, ['kind','scope']);
        $add('prepare_leave_request', 'Preview a new Pending leave request. Always requires separate approval, including for managers/admins. Dates inclusive, calendar days. Ask leave type and reason; no attachments through chat. Omit employee_name for myself.',
            $person + ['leave_type' => $s, 'start_date' => $s, 'end_date' => $s, 'reason' => $s], ['leave_type','start_date','end_date','reason']);
        $add('prepare_leave_cancellation', 'Preview cancelling a Pending leave request by its actual integer request_id. Own requests for employees; department for managers; all for admins. Approved leave cannot be cancelled here.',
            ['request_id' => ['type' => 'integer', 'minimum' => 1]], ['request_id']);
        $add('prepare_attendance_correction', 'Preview submitting a correction for an existing scheduled workday. Provide reason and at least one corrected clock_in or clock_out as full local YYYY-MM-DD HH:MM (Asia/Manila). This only submits a Pending review request; another manager/admin must review. Never invent times.',
            $person + ['work_date' => $s, 'clock_in' => $s, 'clock_out' => $s, 'reason' => $s], ['work_date','reason']);
        $add('prepare_claim_draft', 'Preview creating an Initiated reimbursement draft using an existing active event type, currency code and user-provided purpose. No expenses, amounts, attachments, submission or payment. Omit employee_name for myself.',
            $person + ['event_type' => $s, 'currency_code' => $s, 'purpose' => $s], ['event_type','currency_code','purpose']);
        $add('prepare_onboarding_task', 'Preview marking one onboarding task complete by checklist_id and 1-based task_number. Employees may complete their own tasks; managers their department; admins all.',
            ['checklist_id' => $s, 'task_number' => ['type' => 'integer','minimum' => 1]], ['checklist_id','task_number']);
        $add('generate_hr_report', 'Generate a real downloadable CSV from scoped current HR records (max 1000 rows, range max 366 days). Ask report type and date range. scope=self for my records; department for manager team or a named admin department; all only for admin. Does not modify records.',
            ['report_type' => ['type' => 'string','enum' => ['attendance','schedules','leave','timesheets']], 'start_date' => $s, 'end_date' => $s,
                'scope' => ['type' => 'string','enum' => ['self','department','all']], 'department_name' => $s] + $person, ['report_type','start_date','end_date','scope']);
        if ($this->admin() || $this->manager()) {
            $add('prepare_correction_review', 'Preview approving or rejecting a Pending attendance correction. Approval applies only the submitted timestamps and recalculates hours. Cannot review your own request or own attendance. Ask for actual workflow_id and review note.',
                ['workflow_id' => $s, 'decision' => ['type' => 'string','enum' => ['Approved','Rejected']], 'review_note' => $s], ['workflow_id','decision','review_note']);
            $add('prepare_onboarding', 'Preview creating an onboarding checklist for a scoped employee. Ask user for task titles and due dates; suggested tasks are drafts until confirmed. At most 25 tasks. No accounts, messages or permissions are created.',
                $person + ['title' => $s, 'tasks' => ['type' => 'array','minItems' => 1,'maxItems' => 25,'items' => ['type' => 'object',
                    'properties' => ['title' => $s, 'due_date' => $s], 'required' => ['title','due_date'], 'additionalProperties' => false]]], ['employee_name','title','tasks']);
        }
        return $defs;
    }
    private static function text(array $a, string $key, int $max = 1000): string
    {
        $value = $a[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $max || !preg_match('//u', $value) || preg_match('/[\x00-\x1f\x7f]/', $value)) throw new InvalidArgumentException('Please provide a valid ' . str_replace('_',' ',$key) . '.');
        return trim($value);
    }
    private static function date($value): string
    {
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Manila')) : false;
        if (!$date || !preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D', $value) || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Please provide a valid YYYY-MM-DD date.');
        return $value;
    }
    private static function timestamp($value): string
    {
        if (!is_string($value) || !preg_match('/^([1-9]\d{3}-\d{2}-\d{2}) ([01]\d|2[0-3]):([0-5]\d)$/D', $value, $m)) throw new InvalidArgumentException('Correction times must be YYYY-MM-DD HH:MM in Asia/Manila.');
        self::date($m[1]);
        return $value . ':00';
    }
    private static function range(array $a): array
    {
        $start = self::date($a['start_date'] ?? null); $end = self::date($a['end_date'] ?? null);
        $days = (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end));
        if ($days->invert || $days->days > 365) throw new InvalidArgumentException('Choose an ordered date range of at most 366 calendar days.');
        return [$start,$end,(int) $days->days + 1];
    }
    private function scope(string $scope): array
    {
        if ($scope === 'self') return ['e.employee_id = ?', [$this->identity['employee_id']], 'Your records'];
        if ($scope === 'department' && $this->manager()) return ['e.department_id = ?', [$this->identity['department_id']], 'Your department'];
        if ($scope === 'all' && $this->admin()) return ['1=1', [], 'All accessible employees'];
        throw new InvalidArgumentException('That report or request scope is not allowed for your role.');
    }
    private function employee(array $a, bool $lock): array
    {
        $params = []; $sql = 'SELECT employee_id, user_id, department_id, gender, CONCAT(first_name, \' \', last_name) AS employee_name FROM employees WHERE ';
        if (!empty($a['employee_name'])) { $sql .= "TRIM(CONCAT(first_name, ' ', last_name)) = ?"; $params[] = self::text($a,'employee_name',200); }
        else { $sql .= 'employee_id = ?'; $params[] = $this->identity['employee_id']; }
        if (!empty($a['employee_id'])) { $sql .= ' AND employee_id = ?'; $params[] = self::text($a,'employee_id',36); }
        if (!$this->admin()) {
            if ($this->manager()) { $sql .= ' AND department_id = ?'; $params[] = $this->identity['department_id']; }
            else { $sql .= ' AND employee_id = ?'; $params[] = $this->identity['employee_id']; }
        }
        $rows = $this->store->read($sql . ' LIMIT 2' . ($lock ? ' FOR UPDATE' : ''), $params, true);
        if (count($rows) !== 1) throw new InvalidArgumentException('Choose one exact employee within your permitted scope.');
        return $rows[0];
    }
    private function target(string $id, bool $lock): array
    {
        // Resolve IDs only through the same role restrictions used for names.
        $rows = $this->store->read("SELECT CONCAT(first_name, ' ', last_name) AS employee_name FROM employees WHERE employee_id = ?", [$id], true);
        if (!$rows) throw new InvalidArgumentException('That employee is unavailable.');
        return $this->employee(['employee_name' => $rows[0]['employee_name'],'employee_id' => $id], $lock);
    }
    private function workflow(string $id, string $kind, bool $lock): array
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new InvalidArgumentException('Choose a valid workflow ID from your request list.');
        $rows = $this->store->read('SELECT workflow_id, kind, employee_id, requested_by, title, payload, status FROM chatbot_workflows WHERE workflow_id = ? AND kind = ?' . ($lock ? ' FOR UPDATE' : ''), [$id,$kind]);
        if (!$rows) throw new InvalidArgumentException('That workflow is unavailable.');
        $this->target($rows[0]['employee_id'], $lock);
        return $rows[0];
    }
    public function read(string $name, array $a): array
    {
        $this->authorize($name);
        if ($name === 'get_hr_workflow_options') {
            $profile = $this->employee([],false);
            return ['success' => true, 'your_profile' => ['employee_name' => $profile['employee_name'], 'role' => $this->identity['role'] ?? 'Employee'],
            'leave_types' => $this->store->read('SELECT leave_name, max_days_per_year, gender FROM leave_types ORDER BY leave_name LIMIT 100'),
            'claim_event_types' => $this->store->read('SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name LIMIT 100'),
            'currencies' => $this->store->read('SELECT currency_code, currency_name FROM currencies WHERE is_active = 1 ORDER BY currency_code LIMIT 200')];
        }
        if ($name === 'generate_hr_report') return $this->report($a);
        if ($name !== 'list_hr_workflows') throw new InvalidArgumentException('That lookup is unavailable.');
        [$where,$params,$scope] = $this->scope($a['scope'] ?? 'self');
        if (!empty($a['employee_name'])) { $person = $this->employee($a,false); $where .= ' AND e.employee_id = ?'; $params[] = $person['employee_id']; }
        $kind = $a['kind'] ?? '';
        $person = "CONCAT(e.first_name, ' ', e.last_name) AS employee_name";
        if ($kind === 'leave') $sql = "SELECT r.leave_request_id AS request_id, {$person}, lt.leave_name, r.start_date, r.end_date, r.total_days, r.status FROM leave_requests r JOIN employees e ON e.employee_id = r.employee_id JOIN leave_types lt ON lt.leave_type_id = r.leave_type_id WHERE {$where} ORDER BY r.created_at DESC LIMIT 51";
        elseif ($kind === 'claim_draft') $sql = "SELECT r.reference_id, {$person}, r.status, r.created_at FROM claims r JOIN employees e ON e.employee_id = r.employee_id WHERE {$where} AND r.status = 'Initiated' ORDER BY r.created_at DESC LIMIT 51";
        elseif (in_array($kind,['attendance_correction','onboarding'],true)) {
            $sql = "SELECT r.workflow_id, {$person}, r.kind, r.title, r.status, r.payload, r.review_note, r.created_at FROM chatbot_workflows r JOIN employees e ON e.employee_id = r.employee_id WHERE {$where} AND r.kind = ? ORDER BY r.created_at DESC LIMIT 51";
            $params[] = $kind;
        } else throw new InvalidArgumentException('Choose leave, attendance_correction, onboarding or claim_draft.');
        $rows = $this->store->read($sql,$params);
        foreach ($rows as &$row) if (isset($row['payload'])) { $payload = json_decode($row['payload'],true,32,JSON_THROW_ON_ERROR); unset($row['payload']); $row['details'] = $kind === 'onboarding' ? $payload['tasks'] : ['work_date' => $payload['work_date'],'clock_in' => $payload['clock_in'],'clock_out' => $payload['clock_out'],'reason' => $payload['reason']]; }
        unset($row);
        return ['success' => true,'scope' => $scope,'records' => array_slice($rows,0,50),'truncated' => count($rows)>50];
    }
    public function build(string $action, array $a, bool $locking): array
    {
        $this->authorize($action); $lock = $locking ? ' FOR UPDATE' : ''; $data = [];
        switch ($action) {
            case 'prepare_leave_request':
                $e = $this->employee($a,$locking); [$start,$end,$days] = self::range($a); $reason = self::text($a,'reason');
                $max = (new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->modify('+1 year')->format('Y-m-d');
                if ($end > $max) throw new InvalidArgumentException('Leave dates cannot be more than one year ahead.');
                $types = $this->store->read('SELECT leave_type_id, leave_name, max_days_per_year, gender FROM leave_types WHERE leave_name = ? LIMIT 1' . $lock,[self::text($a,'leave_type',100)]);
                if (!$types) throw new InvalidArgumentException('Choose an available leave type.'); $type=$types[0];
                if (!empty($type['max_days_per_year']) && $days > (int)$type['max_days_per_year']) throw new InvalidArgumentException('The requested days exceed the configured leave type maximum.');
                if ($type['gender'] !== 'Both' && strcasecmp($type['gender'],$e['gender'] ?? '') !== 0) throw new InvalidArgumentException('That leave type is not available to this employee.');
                $balances = $this->store->read('SELECT id, total_days, used_days FROM employee_leave_balance WHERE employee_id = ? AND leave_type_id = ? AND year = ?' . $lock,[$e['employee_id'],$type['leave_type_id'],(int)substr($start,0,4)]);
                $pending = $this->store->read("SELECT leave_request_id, start_date, end_date, total_days, status FROM leave_requests WHERE employee_id = ? AND status IN ('Pending','Approved')" . $lock,[$e['employee_id']]);
                $reserved=0;
                foreach ($pending as $r) { if ($r['start_date'] <= $end && $r['end_date'] >= $start) throw new InvalidArgumentException('Those dates overlap an existing pending or approved leave request.'); }
                $typePending = $this->store->read("SELECT total_days FROM leave_requests WHERE employee_id = ? AND leave_type_id = ? AND status = 'Pending' AND COALESCE(balance_year, YEAR(start_date)) = ?" . $lock,[$e['employee_id'],$type['leave_type_id'],(int)substr($start,0,4)]);
                foreach ($typePending as $r) $reserved += (float)$r['total_days'];
                if (count($balances)!==1 || (float)$balances[0]['total_days']-(float)$balances[0]['used_days']-$reserved < $days) throw new InvalidArgumentException('Insufficient available leave balance after existing pending requests.');
                $a=['employee_name'=>$e['employee_name'],'employee_id'=>$e['employee_id'],'leave_type'=>$type['leave_name'],'start_date'=>$start,'end_date'=>$end,'reason'=>$reason];
                $data=$a+['leave_type_id'=>$type['leave_type_id'],'total_days'=>$days];
                $summary="Submit Pending leave for {$e['employee_name']}\nType: {$type['leave_name']}\nDates: {$start} through {$end}\n{$days} calendar day(s)\nReason: {$reason}\nSeparate approval is required; the used balance is unchanged until approval.";
                break;
            case 'prepare_leave_cancellation':
                if (!is_int($a['request_id']??null) || $a['request_id']<1) throw new InvalidArgumentException('Choose a leave request number.');
                $rows=$this->store->read('SELECT leave_request_id, employee_id, start_date, end_date, total_days, status FROM leave_requests WHERE leave_request_id = ?' . $lock,[$a['request_id']]);
                if (!$rows) throw new InvalidArgumentException('That leave request is unavailable.'); $r=$rows[0]; $e=$this->target($r['employee_id'],$locking);
                if ($r['status']!=='Pending') throw new InvalidArgumentException('Chat can cancel only Pending leave. Use the Leave page for approved requests.');
                $a=['request_id'=>(int)$r['leave_request_id']]; $data=$r;
                $summary="Cancel Pending leave #{$r['leave_request_id']} for {$e['employee_name']}\nDates: {$r['start_date']} through {$r['end_date']}\nNo used leave days will be deducted or returned.";
                break;
            case 'prepare_claim_draft':
                $e=$this->employee($a,$locking); $purpose=self::text($a,'purpose'); $currency=strtoupper(self::text($a,'currency_code',3));
                $events=$this->store->read('SELECT event_type_id, event_name FROM claim_event_types WHERE event_name = ? AND is_active = 1 LIMIT 1' . $lock,[self::text($a,'event_type',100)]);
                if (!$events || !$this->store->read('SELECT currency_code FROM currencies WHERE currency_code = ? AND is_active = 1' . $lock,[$currency])) throw new InvalidArgumentException('Choose an active event type and currency from the available options.');
                $a=['employee_name'=>$e['employee_name'],'employee_id'=>$e['employee_id'],'event_type'=>$events[0]['event_name'],'currency_code'=>$currency,'purpose'=>$purpose];
                $data=$a+['event_type_id'=>$events[0]['event_type_id']];
                $summary="Create an Initiated reimbursement draft for {$e['employee_name']}\nEvent: {$events[0]['event_name']}\nCurrency: {$currency}\nPurpose: {$purpose}\nAdd expense lines, amounts and attachments on the Claims page before submitting.";
                break;
            case 'prepare_attendance_correction':
                $e=$this->employee($a,$locking); $date=self::date($a['work_date']??null); $reason=self::text($a,'reason');
                if (empty($e['user_id'])) throw new InvalidArgumentException('Attendance corrections require an employee linked to a user account.');
                $original=$this->attendance($e['employee_id'],$date,$locking);
                $changeIn=isset($a['clock_in']); $changeOut=isset($a['clock_out']);
                $in=isset($a['clock_in'])?self::timestamp($a['clock_in']):$original['clock_in'];
                $out=isset($a['clock_out'])?self::timestamp($a['clock_out']):$original['clock_out'];
                $this->checkTimes($date,$in,$out);
                if ($in===$original['clock_in'] && $out===$original['clock_out']) throw new InvalidArgumentException('Provide at least one changed clock time.');
                if ($this->store->read("SELECT workflow_id FROM chatbot_workflows WHERE employee_id = ? AND kind = 'attendance_correction' AND status = 'Pending' AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.work_date')) = ? LIMIT 1" . $lock,[$e['employee_id'],$date])) throw new InvalidArgumentException('A correction is already pending for that workday.');
                $a=['employee_name'=>$e['employee_name'],'employee_id'=>$e['employee_id'],'work_date'=>$date,'reason'=>$reason];
                if ($changeIn) $a['clock_in']=substr($in,0,16); if ($changeOut) $a['clock_out']=substr($out,0,16);
                $data=['employee_id'=>$e['employee_id'],'user_id'=>$e['user_id'],'work_date'=>$date,'clock_in'=>$in,'clock_out'=>$out,'reason'=>$reason,'original'=>$original];
                $summary="Submit attendance correction for {$e['employee_name']} on {$date}\nClock in: " . ($original['clock_in']??'Not recorded') . ' → ' . ($in??'Not recorded') . "\nClock out: " . ($original['clock_out']??'Not recorded') . ' → ' . ($out??'Not recorded') . "\nReason: {$reason}\nPending review by another manager or administrator. Attendance is unchanged until approval.";
                break;
            case 'prepare_correction_review':
                $r=$this->workflow(self::text($a,'workflow_id',32),'attendance_correction',$locking);
                if ($r['status']!=='Pending') throw new InvalidArgumentException('That correction is no longer pending.');
                if ($r['requested_by']===$this->identity['user_id'] || $r['employee_id']===$this->identity['employee_id']) throw new InvalidArgumentException('Another manager or administrator must review your own correction.');
                $decision=$a['decision']??''; if (!in_array($decision,['Approved','Rejected'],true)) throw new InvalidArgumentException('Choose Approved or Rejected.');
                $note=self::text($a,'review_note'); $payload=json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR);
                if ($decision==='Approved') {
                    if ($this->attendance($r['employee_id'],$payload['work_date'],$locking)!==$payload['original']) throw new InvalidArgumentException('Attendance changed since this request. Reject it and submit a new correction.');
                    $this->checkTimes($payload['work_date'],$payload['clock_in'],$payload['clock_out']);
                    $this->correctedHours($payload);
                }
                $a=['workflow_id'=>$r['workflow_id'],'decision'=>$decision,'review_note'=>$note]; $data=['workflow'=>$r,'correction'=>$payload,'decision'=>$decision,'review_note'=>$note];
                $summary="Mark correction {$r['workflow_id']} {$decision}\n{$r['title']}\nClock in: " . ($payload['clock_in']??'Not recorded') . "\nClock out: " . ($payload['clock_out']??'Not recorded') . "\nReview note: {$note}" . ($decision==='Approved'?"\nApply these timestamps and recalculate worked hours.":"\nAttendance will remain unchanged.");
                break;
            case 'prepare_onboarding':
                $e=$this->employee($a,$locking); $title=self::text($a,'title',200);
                if (!is_array($a['tasks']??null) || !$a['tasks'] || count($a['tasks'])>25) throw new InvalidArgumentException('Provide between 1 and 25 tasks with titles and due dates.');
                $tasks=[]; foreach ($a['tasks'] as $task) { if (!is_array($task)) throw new InvalidArgumentException('Each task needs a title and due date.'); $tasks[]=['title'=>self::text($task,'title',200),'due_date'=>self::date($task['due_date']??null),'completed'=>false]; }
                $a=['employee_name'=>$e['employee_name'],'employee_id'=>$e['employee_id'],'title'=>$title,'tasks'=>array_map(static fn($t)=>['title'=>$t['title'],'due_date'=>$t['due_date']],$tasks)];
                $data=['employee_id'=>$e['employee_id'],'title'=>$title,'tasks'=>$tasks];
                $summary="Create onboarding checklist for {$e['employee_name']}: {$title}";
                foreach ($tasks as $i=>$task) $summary.="\n" . ($i+1) . '. ' . $task['title'] . ' — due ' . $task['due_date'];
                break;
            case 'prepare_onboarding_task':
                $r=$this->workflow(self::text($a,'checklist_id',32),'onboarding',$locking);
                if ($r['status']!=='Pending') throw new InvalidArgumentException('This checklist is already completed.');
                $payload=json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR); $n=$a['task_number']??null;
                if (!is_int($n) || $n<1 || !isset($payload['tasks'][$n-1]) || $payload['tasks'][$n-1]['completed']) throw new InvalidArgumentException('Choose an unfinished task number from the checklist.');
                $a=['checklist_id'=>$r['workflow_id'],'task_number'=>$n]; $data=['workflow'=>$r,'task_number'=>$n];
                $summary="Complete task {$n} in {$r['title']}\nTask: " . $payload['tasks'][$n-1]['title'] . "\nChecklist: {$r['workflow_id']}";
                break;
            default: throw new InvalidArgumentException('That action cannot be prepared.');
        }
        return ['action'=>$action,'arguments'=>$a,'data'=>$data,'summary'=>$summary];
    }
    private function attendance(string $employee, string $date, bool $lock): array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $s=$this->store->read("SELECT schedule_id, status FROM employee_schedules WHERE employee_id = ? AND work_date = ?" . $suffix,[$employee,$date]);
        if (count($s)!==1 || $s[0]['status']!=='scheduled') throw new InvalidArgumentException('A scheduled workday is required for an attendance correction.');
        $rows=$this->store->read('SELECT attendance_id, clock_in, clock_out, break_in, break_out, hours_worked FROM attendance WHERE schedule_id = ? LIMIT 2' . $suffix,[$s[0]['schedule_id']]);
        if (count($rows)>1) throw new InvalidArgumentException('Multiple attendance entries require review on the Attendance page.');
        return ['schedule_id'=>$s[0]['schedule_id']] + ($rows[0]??['attendance_id'=>null,'clock_in'=>null,'clock_out'=>null,'break_in'=>null,'break_out'=>null,'hours_worked'=>null]);
    }
    private function checkTimes(string $date, ?string $in, ?string $out): void
    {
        $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Manila'));
        if ($date>$now->format('Y-m-d')) throw new InvalidArgumentException('Attendance corrections cannot use future workdays.');
        foreach ([$in,$out] as $time) if ($time!==null) {
            $dt=new DateTimeImmutable($time,new DateTimeZone('Asia/Manila'));
            if ($dt>$now || substr($time,0,10)<$date || substr($time,0,10)>(new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')) throw new InvalidArgumentException('Clock times must be on the workday or following day and cannot be in the future.');
        }
        if ($out!==null && $in===null) throw new InvalidArgumentException('A clock-in is required before a clock-out.');
        if ($in!==null && substr($in,0,10)!==$date) throw new InvalidArgumentException('Clock-in must be on the selected workday.');
        if ($in!==null && $out!==null && ($out<=$in || (strtotime($out)-strtotime($in))>86400)) throw new InvalidArgumentException('Clock-out must follow clock-in by at most 24 hours.');
    }
    public function apply(string $action, array $d, string $token): string
    {
        switch ($action) {
            case 'prepare_leave_request':
                $this->store->write("INSERT INTO leave_requests (employee_id,leave_type_id,start_date,end_date,total_days,balance_year,reason,status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Pending')",[$d['employee_id'],$d['leave_type_id'],$d['start_date'],$d['end_date'],$d['total_days'],(int)substr($d['start_date'],0,4),$d['reason']]);
                $requestId = method_exists($this->store, 'insertId') ? $this->store->insertId() : null;
                hr3_leave_requested($requestId, $this->identity['user_id'] ?? null); return '';
            case 'prepare_leave_cancellation':
                if ($this->store->write("UPDATE leave_requests SET status = 'Cancelled' WHERE leave_request_id = ? AND status = 'Pending'",[$d['leave_request_id']])!==1) throw new InvalidArgumentException('That leave is no longer pending.'); hr3_leave_decided($d['leave_request_id'], $this->identity['user_id'] ?? null); return '';
            case 'prepare_claim_draft':
                $ref='AI-' . strtoupper(substr($token,0,20));
                $this->store->write("INSERT INTO claims (claim_id,employee_id,reference_id,event_type_id,status,currency_code,remarks) VALUES (?, ?, ?, ?, 'Initiated', ?, ?)",[$token,$d['employee_id'],$ref,$d['event_type_id'],$d['currency_code'],$d['purpose']]); return "\nDraft reference: {$ref}";
            case 'prepare_attendance_correction':
            case 'prepare_onboarding':
                $kind=$action==='prepare_onboarding'?'onboarding':'attendance_correction';
                $title=$kind==='onboarding'?$d['title']:'Attendance correction for ' . $d['work_date'];
                $payload=$kind==='onboarding'?['tasks'=>$d['tasks']]:$d;
                $this->store->write("INSERT INTO chatbot_workflows (workflow_id,kind,employee_id,requested_by,title,payload) VALUES (?, ?, ?, ?, ?, ?)",[$token,$kind,$d['employee_id'],$this->identity['user_id'],$title,json_encode($payload,JSON_THROW_ON_ERROR)]); return "\nWorkflow ID: {$token}";
            case 'prepare_correction_review':
                if ($d['decision']==='Approved') {
                    $c=$d['correction']; $old=$c['original']; $hours=$this->correctedHours($c);
                    if ($old['attendance_id']!==null) $this->store->write('UPDATE attendance SET clock_in = ?, clock_out = ?, hours_worked = ? WHERE attendance_id = ?',[$c['clock_in'],$c['clock_out'],$hours,$old['attendance_id']]);
                    else $this->store->write('INSERT INTO attendance (attendance_id,schedule_id,user_id,employee_id,clock_in,clock_out,hours_worked) VALUES (?, ?, ?, (SELECT es.employee_id FROM employee_schedules es WHERE es.schedule_id = ?), ?, ?, ?)',[bin2hex(random_bytes(16)),$old['schedule_id'],$c['user_id'],$old['schedule_id'],$c['clock_in'],$c['clock_out'],$hours]);
                }
                if ($this->store->write("UPDATE chatbot_workflows SET status = ?, reviewed_by = ?, review_note = ? WHERE workflow_id = ? AND status = 'Pending'",[$d['decision'],$this->identity['user_id'],$d['review_note'],$d['workflow']['workflow_id']])!==1) throw new InvalidArgumentException('The correction has already been reviewed.'); return '';
            case 'prepare_onboarding_task':
                $r=$d['workflow']; $p=json_decode($r['payload'],true,32,JSON_THROW_ON_ERROR);
                $p['tasks'][$d['task_number']-1]['completed']=true; $p['tasks'][$d['task_number']-1]['completed_by']=$this->identity['user_id'];
                $status=count(array_filter($p['tasks'],static fn($t)=>!$t['completed']))===0?'Completed':'Pending';
                $this->store->write('UPDATE chatbot_workflows SET payload = ?, status = ? WHERE workflow_id = ?', [json_encode($p,JSON_THROW_ON_ERROR),$status,$r['workflow_id']]); return '';
        }
        throw new InvalidArgumentException('That workflow cannot be applied.');
    }
    private function correctedHours(array $c): ?float
    {
        if ($c['clock_in']===null || $c['clock_out']===null) return null;
        $stamp=static fn($value)=>(new DateTimeImmutable($value,new DateTimeZone('Asia/Manila')))->getTimestamp();
        $seconds=$stamp($c['clock_out'])-$stamp($c['clock_in']); $old=$c['original'];
        if ($old['break_in']!==null && $old['break_out']!==null) {
            if ($old['break_out']<$old['break_in'] || $old['break_in']<$c['clock_in'] || $old['break_out']>$c['clock_out']) throw new InvalidArgumentException('Recorded breaks conflict with these times. Review on the Attendance page.');
            $seconds-=$stamp($old['break_out'])-$stamp($old['break_in']);
        } elseif ($old['break_in']!==null || $old['break_out']!==null) throw new InvalidArgumentException('An incomplete break requires review on the Attendance page.');
        return round(max(0,$seconds/3600),2);
    }
    private function report(array $a): array
    {
        [$start,$end]=self::range($a); $scope=$a['scope']??'self';
        if ($scope==='department' && $this->admin()) {
            $dept=$this->store->read('SELECT department_id, name FROM departments WHERE name = ? LIMIT 2',[self::text($a,'department_name',100)],true);
            if (count($dept)!==1) throw new InvalidArgumentException('Choose an exact department name.');
            [$where,$params,$label]=['e.department_id = ?',[$dept[0]['department_id']],$dept[0]['name']];
        } else [$where,$params,$label]=$this->scope($scope);
        if (!empty($a['employee_name'])) { $e=$this->employee($a,false); $where.=' AND e.employee_id = ?'; $params[]=$e['employee_id']; }
        $type=$a['report_type']??''; $person="CONCAT(e.first_name, ' ', e.last_name) AS employee_name";
        switch ($type) {
            case 'attendance': $sql="SELECT {$person}, s.work_date, r.clock_in, r.clock_out, r.hours_worked FROM attendance r JOIN employee_schedules s ON s.schedule_id = r.schedule_id JOIN employees e ON e.employee_id = s.employee_id WHERE {$where} AND s.work_date BETWEEN ? AND ? ORDER BY s.work_date, e.employee_id"; break;
            case 'schedules': $sql="SELECT {$person}, r.work_date, s.shift_code, s.name AS shift_name, s.start_time, s.end_time, r.status FROM employee_schedules r JOIN employees e ON e.employee_id = r.employee_id LEFT JOIN shifts s ON s.shift_id = r.shift_id WHERE {$where} AND r.work_date BETWEEN ? AND ? ORDER BY r.work_date, e.employee_id"; break;
            case 'leave': $sql="SELECT {$person}, r.leave_request_id, lt.leave_name, r.start_date, r.end_date, r.total_days, r.status FROM leave_requests r JOIN employees e ON e.employee_id = r.employee_id JOIN leave_types lt ON lt.leave_type_id = r.leave_type_id WHERE {$where} AND r.end_date >= ? AND r.start_date <= ? ORDER BY r.start_date, r.leave_request_id"; break;
            case 'timesheets': $sql="SELECT {$person}, r.period_start, r.period_end, r.total_hours, r.status FROM timesheet r JOIN employees e ON e.user_id = r.user_id WHERE {$where} AND r.period_end >= ? AND r.period_start <= ? ORDER BY r.period_start, e.employee_id"; break;
            default: throw new InvalidArgumentException('Choose attendance, schedules, leave or timesheets.');
        }
        $rows=$this->store->read($sql . ' LIMIT 1001',array_merge($params,[$start,$end]));
        if (count($rows)>1000) throw new InvalidArgumentException('This export exceeds 1000 rows. Choose a shorter period or narrower scope.');
        $headers=$rows?array_keys($rows[0]):['employee_name','no_records'];
        $stream=fopen('php://temp','w+'); fputcsv($stream,$headers);
        foreach ($rows as $row) fputcsv($stream,array_map(static function ($value) { $value=(string)($value??''); return preg_match('/^[\s]*[=+\-@\t\r]/u',$value)?"'".$value:$value; },array_values($row)));
        rewind($stream); $csv=stream_get_contents($stream); fclose($stream);
        return ['success'=>true,'report'=>['filename'=>"hr3-{$type}-{$start}-{$end}.csv",'csv'=>$csv,'row_count'=>count($rows),'scope'=>$label],
            'summary'=>ucfirst($type) . " report: {$start} through {$end}\nScope: {$label}\n" . count($rows) . ' row(s). Download the CSV below.'];
    }
}
