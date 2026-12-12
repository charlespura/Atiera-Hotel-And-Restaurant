<?php

/**
 * Home dashboard data (/hr3/timesheet/dashboard.php), the first page every signed-in person sees.
 *
 *  - dash_overview():  the department cards (figures) and the to-dos for "Needs your attention". Each one is shown
 *                      only when the person has its permission, and counts follow the permission scope.
 *                      Approvals come from the My approvals inbox (app/Shared/Approvals/approvals.php), so nothing is counted twice.
 *  - dash_workforce(): HR3 attendance, leave and claims for a team (department scope) or the company (all scope).
 *  - dash_my_day(), dash_personal(): the signed-in person's own shift, clock-in, leave and requests.
 *
 * Late means the first clock-in is more than dash_late_grace_minutes() after the shift starts: the grace setting
 * on Attendance Rules (attendance_grace_minutes), the same rule as face clock-in and Time & Attendance. "Today" comes from PHP (Asia/Manila), not the database clock.
 */
require_once dirname(__DIR__) . '/System/hr.php';
require_once __DIR__ . '/Notifications/notification-scope.php'; // hr_notification_page_allowed()
require_once dirname(__DIR__) . '/Hr3/Shift/roster-sql.php'; // staff see only published weeks
require_once dirname(__DIR__) . '/Hr3/time.php'; // hr3_rules(): the attendance grace minutes

/** Grace minutes before a clock-in is late (Attendance Rules → attendance_grace_minutes, default 5). */
function dash_late_grace_minutes(): int
{
    return hr3_rules()['grace'];
}
const DASH_PERIODS = [7, 30, 90];

/** Filter chips of the department snapshot: key => [label, department codes]. */
const DASH_GROUPS = [
    'hr' => ['People', ['HR1', 'HR2', 'HR3', 'HR4']],
    'admin' => ['Administrative', ['ADM']],
    'hotel' => ['Hotel', ['CORE1']],
    'restaurant' => ['Restaurant', ['CORE2']],
    'logistics' => ['Logistics', ['LOG1', 'LOG2']],
    'finance' => ['Finance', ['FIN']],
];

function dash_group_of(string $department): string
{
    foreach (DASH_GROUPS as $key => [, $codes]) {
        if (in_array($department, $codes, true)) {
            return $key;
        }
    }
    return 'other';
}

/** URL of $path when the page exists and this person may open it (page-access.php rules), otherwise null. */
function dash_link(string $path): ?string
{
    if (!app_page_exists($path)) {
        return null;
    }
    if (!empty($_SESSION['permissions']) && !hr_notification_page_allowed(strtok($path, '?'))) {
        return null;
    }
    return app_url($path);
}

/** A dashboard block that failed (a module whose tables are not installed) is left out; the rest still show. */
function dash_skip(string $block, Throwable $error): void
{
    error_log("Dashboard: $block skipped: " . $error->getMessage());
}

/* ======================================================================
 * Scope
 * ==================================================================== */

/** How far this person sees attendance: 'all', 'department' or 'own' (permission attendance.view). */
function dash_scope(): string
{
    return hr_scope('attendance.view') ?? 'own';
}

/** Salaries are sensitive: only for people who may see them beyond their own. */
function dash_can_see_pay(): bool
{
    return hr_scope_at_least('employee.sensitive.view', 'department');
}

/**
 * [sql, params] limiting employees (alias $alias) to the scope. Department scope also keeps the person's own record,
 * like hr_scope_filter(). $department narrows an 'all' scope to one department (the dashboard's filter).
 */
function dash_where(string $scope, string $department = '', string $alias = 'e'): array
{
    $me = (string) ($_SESSION['employee_id'] ?? '');
    [$sql, $params] = match ($scope) {
        'all' => ['1 = 1', []],
        'department' => ["({$alias}.department_id = ? OR {$alias}.employee_id = ?)", [(string) ($_SESSION['department_id'] ?? ''), $me]],
        default => ["{$alias}.employee_id = ?", [$me]],
    };
    if ($scope === 'all' && $department !== '') {
        $sql .= " AND {$alias}.department_id = ?";
        $params[] = $department;
    }
    return [$sql, $params];
}

/* ======================================================================
 * Shifts: one rule for "late", "absent" and "not in yet"
 * ==================================================================== */

/**
 * State of one scheduled day: on_time, late, leave, upcoming (not started yet), not_in (started today, no clock-in)
 * or absent (an earlier day with no clock-in and no approved leave).
 * $starts is null when the schedule has no shift (no start time): a clock-in then counts as on time, and today stays
 * "upcoming" because there is no start to be late for.
 */
/** $graceMinutes defaults to the attendance grace setting (dash_late_grace_minutes()); tests pass it to skip the database. */
function dash_shift_state(string $workDate, ?string $starts, ?string $firstIn, bool $onLeave, ?int $now = null, ?int $graceMinutes = null): string
{
    $now ??= time();
    $today = date('Y-m-d', $now);
    $grace = ($graceMinutes ?? dash_late_grace_minutes()) * 60;
    if ($firstIn) {
        return $starts && strtotime($firstIn) > strtotime($starts) + $grace ? 'late' : 'on_time';
    }
    if ($onLeave) {
        return 'leave';
    }
    if ($workDate > $today || ($workDate === $today && (!$starts || strtotime($starts) + $grace > $now))) {
        return 'upcoming';
    }
    return $workDate === $today ? 'not_in' : 'absent';
}

function dash_minutes_late(?string $starts, ?string $firstIn): int
{
    return $starts && $firstIn ? max(0, (int) floor((strtotime($firstIn) - strtotime($starts)) / 60)) : 0;
}

function dash_time(?string $value): string
{
    return $value ? date('g:i A', strtotime($value)) : '—';
}

function dash_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $name))) ?: [];
    $first = $parts[0] ?? '';
    $last = count($parts) > 1 ? end($parts) : '';
    return strtoupper(mb_substr($first, 0, 1) . mb_substr($last, 0, 1)) ?: '?';
}

/** "just now", "5 min ago", "3 h ago", "Yesterday", "Nov 21". */
function dash_ago(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $time = strtotime($value);
    $diff = time() - $time;
    if ($diff < 0) {
        return hr_date($value, 'M j');
    }
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    if ($diff < 86400 && date('Y-m-d', $time) === date('Y-m-d')) {
        return floor($diff / 3600) . ' h ago';
    }
    if (date('Y-m-d', $time) === date('Y-m-d', strtotime('-1 day'))) {
        return 'Yesterday, ' . date('g:i A', $time);
    }
    return date(date('Y', $time) === date('Y') ? 'M j' : 'M j, Y', $time);
}

/* ======================================================================
 * Department cards and to-dos
 * ==================================================================== */

/**
 * ['cards' => figures for the department snapshot, 'todos' => things waiting for this person,
 *  'approvals' => items in My approvals, 'covering' => approvers this person covers for].
 * Card: dept, group, label, value, note, href, icon, tone, alert. To-do: dept, label, count, note, href, icon, tone, overdue.
 */
function dash_overview(): array
{
    $cards = [];
    $todos = [];
    $result = ['cards' => [], 'todos' => [], 'approvals' => 0, 'covering' => (array) ($_SESSION['covering'] ?? [])];
    if (empty($_SESSION['permissions'])) {
        return $result; // RBAC not installed: no department cards
    }
    require_once dirname(__DIR__) . '/Hr1/hr1.php';
    require_once dirname(__DIR__) . '/Log1/log1.php';  // LOG1 and FIN
    require_once dirname(__DIR__) . '/Core2/core2.php'; // CORE1 and CORE2
    require_once dirname(__DIR__) . '/Log2/log2.php';  // LOG2

    $me = hr_me();
    $dept = (string) ($me['department_id'] ?? '');
    $empId = (string) ($me['employee_id'] ?? '');
    $userId = (string) ($me['user_id'] ?? '');
    $scope = static fn (string $permission) => hr_scope_filter($permission, 'e');
    $exists = static fn (string $path): bool => app_page_exists($path);
    $card = static function (string $code, string $label, $value, string $note, string $path, string $icon, string $tone = 'neutral', bool $alert = false) use (&$cards, $exists): void {
        if ($exists($path)) {
            $cards[] = ['dept' => $code, 'group' => dash_group_of($code), 'label' => $label, 'value' => (string) $value, 'note' => $note,
                'href' => app_url($path), 'icon' => $icon, 'tone' => $tone, 'alert' => $alert];
        }
    };
    $todo = static function (string $code, string $label, int $count, string $note, string $path, string $icon, string $tone = 'warning') use (&$todos, $exists): void {
        if ($count > 0 && $exists($path)) {
            $todos[] = ['dept' => $code, 'label' => $label, 'count' => $count, 'note' => $note, 'href' => app_url($path),
                'icon' => $icon, 'tone' => $tone, 'overdue' => false, 'approval' => false];
        }
    };

    // My approvals: every request waiting for this person's decision, all departments (one row per kind).
    if (array_intersect_key($_SESSION['permissions'], array_flip(HR_APPROVAL_PERMISSIONS))) {
        try {
            require_once __DIR__ . '/Approvals/approvals.php';
            $limit = approvals_escalation_days();
            foreach (approvals_for_me(1) as $group) {
                $age = approvals_age($group['items'][0]['since'] ?? null);
                $meta = hr_notification_meta((string) $group['source']);
                $todos[] = ['dept' => $meta['department'], 'label' => $group['label'], 'count' => (int) $group['count'],
                    'note' => 'Waiting for your decision · oldest ' . ($age === 0 ? 'today' : $age . ' day' . ($age === 1 ? '' : 's')),
                    'href' => $group['link'] ?? app_url('/shared/approvals/inbox.php'), 'icon' => $meta['icon'],
                    'tone' => $age >= $limit ? 'danger' : 'warning', 'overdue' => $age >= $limit, 'approval' => true];
                $result['approvals'] += (int) $group['count'];
            }
        } catch (Throwable $error) {
            dash_skip('approvals', $error);
        }
    }

    // HR1 · Recruitment, onboarding and performance
    try {
        if (hr_can_any('recruitment.requisition.approve', 'recruitment.job.manage', 'recruitment.requisition.create')) {
            $deptOnly = !hr_scope_at_least('recruitment.requisition.approve', 'all') && !hr_scope_at_least('recruitment.job.manage', 'all');
            $where = $deptOnly ? ' AND jr.department_id = ?' : '';
            $params = $deptOnly ? [$dept] : [];
            $open = (int) hr_val("SELECT COUNT(*) FROM job_postings jp JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE jp.status = 'Published'$where", $params);
            $pending = (int) hr_val("SELECT COUNT(*) FROM job_requisitions jr WHERE jr.status = 'Pending'$where", $params);
            $card('HR1', 'Open job postings', $open, $pending . ' requisition(s) pending approval', hr_module_landing('/hr1/recruitment/requisitions.php'), 'briefcase', 'info');
        }
        if (hr_can('recruitment.application.view')) {
            [$sql, $params] = hr1_application_scope();
            $active = (int) hr_val("SELECT COUNT(*) FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                                     WHERE a.stage IN ('New','Screening','Shortlisted','Assessment','Interview','Offer') AND $sql", $params);
            $fresh = (int) hr_val("SELECT COUNT(*) FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                                    WHERE a.stage = 'New' AND $sql", $params);
            $card('HR1', 'Applicants in progress', $active, $fresh . ' new, not screened yet', '/hr1/applicants/pipeline.php', 'user-search', 'purple');
            $todo('HR1', 'New applicants to screen', $fresh, 'Applied and not screened yet', '/hr1/applicants/pipeline.php', 'user-search', 'info');
        }
        if (hr_can('recruitment.interview.feedback')) {
            $scorecards = (int) hr_val("SELECT COUNT(*) FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id
                                         WHERE ip.employee_id = ? AND ip.submitted_at IS NULL AND i.status <> 'Cancelled' AND i.scheduled_at <= NOW()", [$empId]);
            $todo('HR1', 'Interview scorecards to submit', $scorecards, 'Interviews you sat on', '/hr1/applicants/pipeline.php', 'clipboard-pen', 'warning');
        }
        if (hr_scope_at_least('onboarding.task.view', 'department')) {
            [$sql, $params] = $scope('onboarding.task.view');
            $row = hr_one("SELECT COUNT(DISTINCT t.employee_id) people, COALESCE(SUM(t.due_date < CURDATE()), 0) overdue FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
                            WHERE t.completed_at IS NULL AND $sql", $params);
            $card('HR1', 'New hires onboarding', (int) $row['people'], (int) $row['overdue'] . ' overdue task(s)', '/hr1/onboarding/tasks.php', 'clipboard-check', 'success', (int) $row['overdue'] > 0);
            $todo('HR1', 'Overdue onboarding tasks', (int) $row['overdue'], 'New hires waiting on a past-due step', '/hr1/onboarding/tasks.php', 'clipboard-check', 'danger');
        }
        if (hr_can_any('probation.review.submit', 'probation.review.approve')) {
            [$sql, $params] = hr_scope('probation.review.approve') === 'all' ? ['1 = 1', []] : $scope('probation.review.submit');
            $due = (int) hr_val("SELECT COUNT(*) FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
                                  WHERE r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND e.status IN (1,2) AND $sql", $params);
            $card('HR1', 'Probation reviews due', $due, 'Due within 30 days', '/hr1/performance/probation.php', 'award', 'warning');
            if (hr_can('probation.review.submit')) {
                [$sql, $params] = $scope('probation.review.submit');
                $mine = (int) hr_val("SELECT COUNT(*) FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
                                       WHERE r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND e.status IN (1,2) AND e.employee_id <> ? AND $sql", [$empId, ...$params]);
                $todo('HR1', 'Probation reviews to write', $mine, 'Due within 7 days', '/hr1/performance/probation.php', 'award', 'warning');
            }
        }
        if (hr_can_any('performance.review', 'performance.manage')) {
            [$sql, $params] = hr_scope('performance.manage') === 'all' ? ['1 = 1', []] : $scope('performance.review');
            $toDo = (int) hr_val("SELECT COUNT(*) FROM appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id AND c.status = 'Open'
                                   JOIN employees e ON e.employee_id = a.employee_id WHERE a.status IN ('Goal setting','Manager review','Returned') AND e.employee_id <> ? AND $sql", [$empId, ...$params]);
            $card('HR1', 'Appraisals in progress', $toDo, 'Open cycle · goals or ratings not done', '/hr1/performance/appraisals.php', 'target', 'warning');
        }
    } catch (Throwable $error) {
        dash_skip('HR1', $error);
    }

    // HR2 · Training
    try {
        if (hr_can('training.session.manage')) {
            $upcoming = (int) hr_val("SELECT COUNT(*) FROM training_sessions WHERE status = 'Scheduled' AND starts_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 14 DAY)");
            $incomplete = (int) hr_val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
                                         WHERE c.is_mandatory = 1 AND x.status <> 'Completed' AND e.status IN (1,2)");
            $card('HR2', 'Training next 14 days', $upcoming, $incomplete . ' required course(s) not finished', '/hr2/training/sessions.php', 'graduation-cap', 'purple');
        }
    } catch (Throwable $error) {
        dash_skip('HR2', $error);
    }

    // HR4 · Payroll, check-ups and separations (approvals themselves are in My approvals)
    try {
        if (hr_can_any('payroll.run', 'payroll.approve', 'payroll.release')) {
            $period = hr_one("SELECT name, status, computed_by FROM payroll_periods ORDER BY start_date DESC LIMIT 1");
            $next = 'Create the next period';
            if ($period) {
                $next = match ($period['status']) {
                    'Open' => hr_can('payroll.run') ? 'Ready to compute' : 'Not computed yet',
                    'Computed' => hr_can('payroll.approve') && $period['computed_by'] !== $userId ? 'Waiting for your approval' : 'Waiting for approval',
                    'Approved' => hr_can('payroll.release') ? 'Ready for you to release' : 'Waiting for Finance to release',
                    default => 'Released',
                };
                if ($period['status'] === 'Open' && hr_can('payroll.run')) {
                    $todo('HR4', 'Payroll to compute', 1, $period['name'], '/hr4/payroll/periods.php', 'calculator', 'info');
                }
                if ($period['status'] === 'Approved' && hr_can('payroll.release')) {
                    $todo('HR4', 'Payroll to release', 1, $period['name'] . ' · approved', '/hr4/payroll/periods.php', 'banknote', 'warning');
                }
            }
            $card('HR4', 'Payroll · ' . ($period['name'] ?? 'no period'), $period['status'] ?? '—', $next, '/hr4/payroll/periods.php', 'wallet', 'info');
        }
        if (hr_can('diagnostic.bill')) {
            $toBill = (int) hr_val("SELECT COUNT(*) FROM diag_requests WHERE status = 'Completed'");
            $todo('HR4', 'Check-ups to bill (SOA)', $toBill, 'Completed check-ups without a statement of account', '/hr4/diagnostics/requests.php?status=Completed', 'stethoscope', 'info');
        }
        if (hr_can_any('separation.approve', 'separation.clearance.sign')) {
            [$sql, $params] = hr_scope('separation.approve') === 'all' ? ['1 = 1', []] : $scope('separation.clearance.sign');
            $row = hr_one("SELECT COALESCE(SUM(s.status = 'Pending'), 0) pending, COALESCE(SUM(s.status = 'Clearance'), 0) clearance FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE $sql", $params);
            $card('HR4', 'Separations in progress', (int) $row['pending'] + (int) $row['clearance'], (int) $row['pending'] . ' to approve · ' . (int) $row['clearance'] . ' in clearance', '/hr4/separation/requests.php', 'log-out', 'danger');
        }
    } catch (Throwable $error) {
        dash_skip('HR4', $error);
    }

    // ADM · Administrative
    try {
        if (hr_can('visitor.manage')) {
            $row = hr_one("SELECT COALESCE(SUM(status = 'Inside'), 0) inside, COALESCE(SUM(status = 'Expected' AND DATE(expected_at) = CURDATE()), 0) expected FROM visitors");
            $card('ADM', 'Visitors inside', (int) $row['inside'], (int) $row['expected'] . ' more expected today', '/adm/administrative/visitors.php', 'id-card', 'info');
        }
        if (hr_can('legal.view')) {
            $legalWhere = hr_scope('legal.view') === 'all' ? '' : ' AND department_id = ?';
            $row = hr_one("SELECT COALESCE(SUM(end_date < CURDATE()), 0) expired, COALESCE(SUM(end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)), 0) soon
                             FROM legal_matters WHERE status = 'Open' AND end_date IS NOT NULL$legalWhere", $legalWhere ? [$dept] : []);
            $card('ADM', 'Contracts and permits', (int) $row['expired'] + (int) $row['soon'], (int) $row['soon'] . ' expiring in 30 days · ' . (int) $row['expired'] . ' expired', '/adm/administrative/legal.php', 'scale', 'warning', (int) $row['expired'] > 0);
            $todo('ADM', 'Expired contracts or permits', (int) $row['expired'], 'Renew or close them', '/adm/administrative/legal.php', 'scale', 'danger');
            $todo('ADM', 'Contracts or permits expiring', (int) $row['soon'], 'Within 30 days', '/adm/administrative/legal.php', 'scale', 'warning');
        }
        if (hr_can('records.manage')) {
            $due = (int) hr_val("SELECT COUNT(*) FROM records_documents WHERE status <> 'Disposed' AND dispose_after <= CURDATE()");
            $card('ADM', 'Records due for disposal', $due, 'Retention period ended', '/adm/administrative/records.php', 'archive', 'neutral');
            $todo('ADM', 'Records to dispose of', $due, 'Retention period ended', '/adm/administrative/records.php', 'archive', 'info');
        }
    } catch (Throwable $error) {
        dash_skip('ADM', $error);
    }

    // LOG1 · Logistics and FIN · Financials
    try {
        if (hr_can_any('purchase.approve', 'budget.check', 'purchase.order', 'purchase.po.approve')) {
            $waiting = [];
            if (hr_can('purchase.approve')) {
                [$sql, $params] = hr_scope('purchase.approve') === 'all' ? ['1 = 1', []] : ['department_id = ?', [$dept]];
                $waiting['to approve'] = (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Pending' AND employee_id <> ? AND $sql", [$empId, ...$params]);
            }
            if (hr_can('budget.check')) {
                $waiting['budget check'] = (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Budget check'");
            }
            if (hr_can('purchase.order')) {
                $waiting['to order'] = (int) hr_val("SELECT COUNT(*) FROM purchase_requests WHERE status = 'Approved'");
                $todo('LOG1', 'Approved requests to order', $waiting['to order'], 'Turn them into purchase orders', '/log1/logistics/requests.php', 'shopping-cart', 'info');
            }
            if (hr_can('purchase.po.approve')) {
                $waiting['PO to approve'] = (int) hr_val("SELECT COUNT(*) FROM purchase_orders WHERE status = 'Pending approval'");
            }
            $card('LOG1', 'Purchasing', array_sum($waiting), implode(' · ', array_map(static fn ($k, $v) => "$v $k", array_keys($waiting), $waiting)), '/log1/logistics/requests.php', 'shopping-cart', 'info');
        }
        if (hr_can('inventory.manage')) {
            $low = count(log_low_stock());
            $receive = (int) hr_val("SELECT COUNT(*) FROM purchase_orders WHERE status IN ('Issued', 'Partially received')");
            $issue = (int) hr_val("SELECT COUNT(*) FROM stock_requests WHERE status IN ('Pending', 'Partially issued')");
            $card('LOG1', 'Low stock items', $low, "$receive deliveries expected · $issue request(s) to issue", '/log1/logistics/inventory.php', 'package', 'warning', $low > 0);
            $todo('LOG1', 'Items at or below reorder level', $low, 'Request or order more', '/log1/logistics/inventory.php', 'package', 'warning');
        }
        if (hr_can('maintenance.manage')) {
            $row = hr_one("SELECT COUNT(*) n, COALESCE(SUM(priority IN ('High', 'Urgent')), 0) urgent FROM maintenance_orders WHERE status IN ('Open', 'In progress')");
            $card('LOG1', 'Open work orders', (int) $row['n'], (int) $row['urgent'] . ' high or urgent', '/log1/logistics/assets.php?tab=maintenance', 'wrench', 'warning');
            $todo('LOG1', 'High or urgent work orders', (int) $row['urgent'], 'Open or in progress', '/log1/logistics/assets.php?tab=maintenance', 'wrench', 'danger');
        }
        if (hr_can_any('disbursement.approve', 'disbursement.release')) {
            fin_sync_hr_vouchers();
            $queue = fin_queue_counts();
            $due = (float) hr_val("SELECT COALESCE(SUM(net_amount), 0) FROM fin_vouchers WHERE status IN ('Pending approval', 'Approved')");
            $card('FIN', 'Payments waiting', hr_money($due), $queue['to_approve'] . ' to approve · ' . $queue['to_release'] . ' to release', '/fin/financials/payables.php', 'banknote', 'success');
        }
        if (hr_can('fin.reports.view')) {
            $cash = (float) hr_val("SELECT COALESCE(SUM(l.debit - l.credit), 0) FROM fin_journal_lines l JOIN fin_journal j ON j.entry_id = l.entry_id
                                     JOIN fin_accounts a ON a.account_code = l.account_code WHERE j.status = 'Posted' AND a.is_cash = 1");
            $ar = (float) hr_val("SELECT COALESCE(SUM(total - paid_amount), 0) FROM fin_invoices WHERE status IN ('Unpaid', 'Partially paid') AND due_date < CURDATE()");
            $card('FIN', 'Cash and bank', hr_money($cash), 'Overdue receivables ' . hr_money($ar), '/fin/financials/reports.php', 'landmark', 'success');
        }
    } catch (Throwable $error) {
        dash_skip('LOG1 / FIN', $error);
    }

    // CORE1 · Hotel, CORE2 · Restaurant, LOG2 · Fleet
    try {
        if (hr_can('executive.dashboard.view')) {
            $rooms = max(1, (int) hr_val('SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1'));
            $inHouse = (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Checked in'");
            $card('CORE1', 'Occupancy tonight', round($inHouse / $rooms * 100) . '%', "$inHouse of $rooms rooms · open the GM dashboard", '/shared/executive/dashboard.php', 'bed-double', 'info');
        }
        if (hr_can('frontdesk.manage')) {
            $row = hr_one("SELECT COALESCE(SUM(status = 'Confirmed' AND arrival <= CURDATE()), 0) arrivals, COALESCE(SUM(status = 'Checked in' AND departure <= CURDATE()), 0) departures,
                                  COALESCE(SUM(status = 'Checked in'), 0) inhouse FROM hotel_reservations");
            $card('CORE1', 'Front desk today', (int) $row['arrivals'] + (int) $row['departures'], (int) $row['arrivals'] . ' arrivals · ' . (int) $row['departures'] . ' departures · ' . (int) $row['inhouse'] . ' in house', '/core1/hotel/frontdesk.php', 'concierge-bell', 'info');
            $todo('CORE1', 'Guests to check in', (int) $row['arrivals'], 'Arriving today or earlier', '/core1/hotel/frontdesk.php', 'log-in', 'info');
            $todo('CORE1', 'Guests to check out', (int) $row['departures'], 'Departing today or earlier', '/core1/hotel/frontdesk.php', 'log-out', 'info');
        }
        if (hr_can('reservation.manage')) {
            $requests = (int) hr_val("SELECT COUNT(*) FROM hotel_reservations WHERE status = 'Request'");
            $card('CORE1', 'Online booking requests', $requests, $requests ? 'Waiting for confirmation' : 'None waiting', '/core1/hotel/reservations.php', 'calendar-check', 'info');
        }
        if (hr_can('housekeeping.manage')) {
            $row = hr_one("SELECT (SELECT COUNT(*) FROM hotel_rooms WHERE is_active = 1 AND housekeeping_status = 'Dirty') dirty,
                                  (SELECT COUNT(*) FROM hotel_hk_tasks WHERE task_date = CURDATE() AND status IN ('Pending', 'In progress')) open,
                                  (SELECT COUNT(*) FROM hotel_hk_tasks WHERE task_date = CURDATE() AND status = 'Done') inspect");
            $card('CORE1', 'Housekeeping tasks today', (int) $row['open'], (int) $row['dirty'] . ' dirty rooms · ' . (int) $row['inspect'] . ' to inspect', '/core1/hotel/housekeeping.php', 'sparkles', 'purple');
            $todo('CORE1', 'Rooms to inspect', (int) $row['inspect'], 'Cleaned today, waiting for inspection', '/core1/hotel/housekeeping.php', 'sparkles', 'info');
            $todo('CORE1', 'Dirty rooms', (int) $row['dirty'], 'Assign a room attendant', '/core1/hotel/housekeeping.php', 'bed-double', 'warning');
        }
        if (hr_can('lostfound.manage')) {
            $row = hr_one("SELECT (SELECT COUNT(*) FROM lost_items WHERE status IN ('In storage', 'Matched')) stored,
                                  (SELECT COUNT(*) FROM lost_items WHERE status = 'Reported') to_receive,
                                  (SELECT COUNT(*) FROM lost_inquiries WHERE status = 'Open') inquiries");
            $card('CORE1', 'Lost & Found', (int) $row['stored'], 'items in storage · ' . (int) $row['inquiries'] . ' guest inquiries open', '/core1/hotel/lost-found.php', 'search', 'info');
            $todo('CORE1', 'Found items to receive', (int) $row['to_receive'], 'Logged by staff, not yet at the desk', '/core1/hotel/lost-found.php?tab=storage', 'package', 'warning');
            $todo('CORE1', 'Guests looking for an item', (int) $row['inquiries'], 'Match or close their inquiry', '/core1/hotel/lost-found.php?tab=inquiries', 'message-square', 'info');
        }
        if (hr_can('schedule.manage') && hr_val('SELECT 1 FROM hotel_rooms LIMIT 1')) {
            // CORE1/CORE2 → HR3: plan staff for the busiest nights and the banquets coming up.
            $forecast = hotel_forecast(7);
            $peakDay = array_search(max(array_column($forecast, 'pct')), array_column($forecast, 'pct'), true);
            $peak = array_values($forecast)[$peakDay];
            $events = hr_one("SELECT COUNT(*) n, COALESCE(SUM(pax), 0) pax FROM rest_events WHERE status = 'Confirmed' AND event_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)");
            $card('HR3', 'Staffing outlook (7 days)', $peak['pct'] . '%', 'Busiest night ' . hr_date(array_keys($forecast)[$peakDay], 'D M j') . ' · ' . (int) $events['n'] . ' banquet(s), ' . (int) $events['pax'] . ' guests', '/hr3/staffing/planner.php', 'trending-up', 'purple');
        }
        if (hr_can('pos.supervise')) {
            $row = hr_one("SELECT COUNT(*) n, COALESCE(SUM(total), 0) total FROM rest_orders WHERE status IN ('Paid', 'Charged to room') AND DATE(closed_at) = CURDATE()");
            $open = (int) hr_val("SELECT COUNT(*) FROM rest_orders WHERE status = 'Open'");
            $card('CORE2', 'Restaurant sales today', hr_money($row['total']), (int) $row['n'] . ' bills · ' . $open . ' open orders', '/core2/restaurant/pos.php', 'utensils', 'warning');
        }
        if (hr_can('trip.dispatch')) {
            $row = hr_one("SELECT COALESCE(SUM(status = 'Requested'), 0) requested, COALESCE(SUM(status IN ('Approved', 'Dispatched') AND DATE(depart_at) = CURDATE()), 0) today FROM fleet_trips");
            $card('LOG2', 'Trips today', (int) $row['today'], (int) $row['requested'] . ' waiting to be approved', '/log2/fleet/trips.php', 'route', 'info');
        }
        if (hr_can('vehicle.manage')) {
            $expiring = count(fleet_expiring(30));
            $card('LOG2', 'Fleet documents', $expiring, $expiring ? 'Registration, insurance or licenses to renew' : 'All valid for 30 days', '/log2/fleet/vehicles.php', 'car', 'danger', $expiring > 0);
            $todo('LOG2', 'Fleet documents to renew', $expiring, 'Registration, insurance or licenses within 30 days', '/log2/fleet/vehicles.php', 'car', 'warning');
        }
    } catch (Throwable $error) {
        dash_skip('CORE / LOG2', $error);
    }

    // Everyone: my own to-dos (Self-Service, announcements)
    try {
        if ($empId !== '' && hr_can('ess.profile.update')) {
            $tasks = (int) hr_val('SELECT COUNT(*) FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL', [$empId]);
            $courses = (int) hr_val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id WHERE x.employee_id = ? AND x.status <> 'Completed' AND c.is_mandatory = 1", [$empId]);
            $todo('ME', 'My onboarding tasks', $tasks, 'Steps HR asked you to finish', '/hr2/ess/home.php', 'list-checks', 'info');
            $todo('ME', 'Required courses to finish', $courses, 'Learning', '/hr2/learning/courses.php', 'book-open', 'info');
        }
        if ($empId !== '') {
            $unread = (int) hr_val("SELECT COUNT(*) FROM announcements a
                                     LEFT JOIN announcement_acknowledgments k ON k.announcement_id = a.announcement_id AND k.employee_id = ?
                                    WHERE a.status = 'Published' AND a.requires_ack = 1 AND k.employee_id IS NULL
                                      AND (a.expires_on IS NULL OR a.expires_on >= CURDATE()) AND (a.department_id IS NULL OR a.department_id = ?)", [$empId, $dept]);
            $todo('ME', 'Announcements to acknowledge', $unread, 'Read them and confirm', '/shared/announcements/board.php', 'megaphone', 'info');
        }
    } catch (Throwable $error) {
        dash_skip('self-service', $error);
    }

    // Most urgent first: overdue, then red, then decisions, then the largest count.
    $rank = ['danger' => 0, 'warning' => 1, 'info' => 2];
    usort($todos, static fn (array $a, array $b): int => [!$a['overdue'], $rank[$a['tone']] ?? 3, !$a['approval'], -$a['count']]
        <=> [!$b['overdue'], $rank[$b['tone']] ?? 3, !$b['approval'], -$b['count']]);
    $result['cards'] = $cards;
    $result['todos'] = $todos;
    return $result;
}

/** Buttons under the greeting: the person's most used actions, by permission. */
function dash_quick_actions(int $approvals): array
{
    $actions = [];
    $add = static function (string $path, string $label, string $icon, int $count = 0) use (&$actions): void {
        if (app_page_exists($path)) {
            $actions[] = ['href' => app_url($path), 'label' => $label, 'icon' => $icon, 'count' => $count];
        }
    };
    $rbac = !empty($_SESSION['permissions']);
    if ($rbac && array_intersect_key($_SESSION['permissions'], array_flip(HR_APPROVAL_PERMISSIONS))) {
        $add('/shared/approvals/inbox.php', 'My approvals', 'inbox', $approvals);
    }
    if ($rbac && hr_can('executive.dashboard.view')) {
        $add('/shared/executive/dashboard.php', 'GM dashboard', 'layout-dashboard');
    }
    if (!$rbac || hr_can('leave.request')) {
        $add('/hr3/leave/assign-leave.php', 'File leave', 'calendar-plus');
    }
    if (!$rbac || hr_can('claims.submit')) {
        $add('/hr3/claims/view-assign-claim.php', 'Submit a claim', 'receipt');
    }
    if ($rbac && hr_can('overtime.request')) {
        $add('/hr3/overtime/requests.php', 'File overtime', 'timer');
    }
    if ($rbac && hr_can('timesheet.view')) {
        $add('/hr3/timesheet/timesheet.php', 'My timesheet', 'file-clock');
    }
    if ($rbac && hr_can('payslip.view')) {
        $add('/hr2/ess/payslips.php', 'Payslips', 'wallet');
    }
    return array_slice($actions, 0, 7);
}

/* ======================================================================
 * My day (everyone with an employee record)
 * ==================================================================== */

/**
 * Today's shift, clock-in, approved leave and holiday for the signed-in person.
 * state: in, out, late, leave, holiday, upcoming, missing, off. tone: success, warning, danger, info, neutral.
 */
function dash_my_day(): ?array
{
    $empId = (string) ($_SESSION['employee_id'] ?? '');
    $userId = (string) ($_SESSION['user_id'] ?? '');
    if ($empId === '') {
        return null;
    }
    $today = date('Y-m-d');
    $now = time();
    $grace = dash_late_grace_minutes() * 60;
    // A schedule may have no shift (no times): it still means "working today".
    $shift = hr_one("SELECT s.name, TIMESTAMP(es.work_date, s.start_time) starts, TIMESTAMP(DATE_ADD(es.work_date, INTERVAL s.is_overnight DAY), s.end_time) ends
                       FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id WHERE es.employee_id = ? AND es.work_date = ? LIMIT 1", [$empId, $today]);
    $clock = hr_one('SELECT MIN(clock_in) first_in, MAX(clock_out) last_out, COALESCE(SUM(hours_worked), 0) hours FROM attendance
                      WHERE user_id = ? AND clock_in >= ? AND clock_in < ?', [$userId, $today, date('Y-m-d', strtotime('+1 day'))]);
    $leave = hr_one("SELECT lt.leave_name, lr.end_date FROM leave_requests lr JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                      WHERE lr.employee_id = ? AND lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date LIMIT 1", [$empId, $today]);
    $holiday = null;
    try {
        $holiday = hr_val(
            "SELECT holiday_name FROM holidays WHERE status = 'Active' AND (holiday_date = ? OR (is_recurring_yearly = 1 AND month = ? AND day = ?)) LIMIT 1",
            [$today, (int) date('n'), (int) date('j')]
        );
    } catch (Throwable $error) {
        dash_skip('holidays', $error);
    }
    $next = hr_one('SELECT es.work_date, s.start_time FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                     WHERE es.employee_id = ? AND es.work_date > ? AND ' . hr3_roster_published_sql('es') . ' ORDER BY es.work_date LIMIT 1', [$empId, $today]);

    // footer: today's shift, or the next one when there is none today.
    $nextText = $next ? 'Next shift ' . hr_date($next['work_date'], 'D, M j') . ($next['start_time'] ? ' · ' . dash_time($next['work_date'] . ' ' . $next['start_time']) : '') : 'No upcoming shift scheduled';
    $day = ['shift' => null, 'state' => 'off', 'tone' => 'neutral', 'text' => 'Day off', 'detail' => 'No shift today', 'holiday' => $holiday ? (string) $holiday : null, 'footer' => $nextText];
    if ($shift) {
        $day['shift'] = $shift['starts'] ? $shift['name'] . ' · ' . dash_time($shift['starts']) . ' – ' . dash_time($shift['ends']) : 'Scheduled today · no shift time set';
        $day['footer'] = $day['shift'];
    }

    if (!empty($clock['first_in'])) {
        $timed = $shift && $shift['starts'];
        $late = $timed ? dash_minutes_late($shift['starts'], $clock['first_in']) : 0;
        $isLate = $timed && strtotime($clock['first_in']) > strtotime($shift['starts']) + $grace;
        if (!empty($clock['last_out']) && strtotime($clock['last_out']) >= strtotime($clock['first_in'])) {
            $day = array_merge($day, ['state' => 'out', 'tone' => 'success', 'text' => 'Clocked out ' . dash_time($clock['last_out']),
                'detail' => 'In ' . dash_time($clock['first_in']) . ' · ' . rtrim(rtrim(number_format((float) $clock['hours'], 1), '0'), '.') . ' h worked']);
        } else {
            $day = array_merge($day, ['state' => $isLate ? 'late' : 'in', 'tone' => $isLate ? 'warning' : 'success', 'text' => 'Clocked in ' . dash_time($clock['first_in']),
                'detail' => $timed ? ($isLate ? $late . ' min late' : 'On time') : ($shift ? 'Still on shift' : 'No shift scheduled today')]);
        }
    } elseif ($leave) {
        $day = array_merge($day, ['state' => 'leave', 'tone' => 'info', 'text' => 'On ' . $leave['leave_name'],
            'detail' => $leave['end_date'] > $today ? 'Until ' . hr_date($leave['end_date'], 'D, M j') : 'Back tomorrow']);
    } elseif ($shift && !$shift['starts']) {
        $day = array_merge($day, ['state' => 'upcoming', 'tone' => 'info', 'text' => 'Working today', 'detail' => 'Not clocked in yet']);
    } elseif ($shift) {
        $starts = strtotime($shift['starts']);
        if ($now < $starts + $grace) {
            $day = array_merge($day, ['state' => 'upcoming', 'tone' => 'info', 'text' => 'Shift starts ' . dash_time($shift['starts']), 'detail' => 'Not clocked in yet']);
        } elseif ($now < strtotime($shift['ends'])) {
            $day = array_merge($day, ['state' => 'missing', 'tone' => 'danger', 'text' => 'Not clocked in yet', 'detail' => 'Shift started ' . dash_time($shift['starts'])]);
        } else {
            $day = array_merge($day, ['state' => 'missing', 'tone' => 'danger', 'text' => 'No clock-in recorded', 'detail' => 'Ask your supervisor to correct it']);
        }
    } elseif ($holiday) {
        $day = array_merge($day, ['state' => 'holiday', 'tone' => 'info', 'text' => (string) $holiday, 'detail' => 'Holiday · no shift today']);
    }
    return $day;
}

/* ======================================================================
 * Workforce (HR3) for a team or the company
 * ==================================================================== */

/**
 * Attendance, leave and claims for the scope, optionally one department ('all' scope only), over the last $days days.
 * Every figure is limited by dash_where(), so a manager only sees their department.
 */
function dash_workforce(string $scope, string $department, int $days, bool $withPay): array
{
    [$w, $p] = dash_where($scope, $department);
    $now = time();
    $today = date('Y-m-d', $now);
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days', $now));

    $people = hr_one("SELECT COALESCE(SUM(e.status = 1), 0) active, COALESCE(SUM(e.status = 2), 0) on_leave, COALESCE(SUM(e.status NOT IN (1, 2)), 0) inactive,
                             COALESCE(SUM(e.status IN (1, 2) AND e.hire_date >= ?), 0) new_this_month,
                             COALESCE(SUM(CASE WHEN e.status IN (1, 2) THEN e.salary_amount END), 0) payroll
                        FROM employees e WHERE $w", [date('Y-m-01', $now), ...$p]);

    // One row per scheduled day: first clock-in (attendance is tied to its schedule, as in time.php) and approved leave.
    // Schedules without a shift (no start time) still count; they just cannot be late.
    $rows = hr_all("SELECT es.employee_id, es.work_date, TIMESTAMP(es.work_date, s.start_time) starts, COALESCE(s.name, 'Shift') shift,
                           CONCAT(e.first_name, ' ', e.last_name) name, d.name department, a.first_in,
                           EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.employee_id = es.employee_id AND lr.status = 'Approved'
                                     AND es.work_date BETWEEN lr.start_date AND lr.end_date) on_leave
                      FROM employee_schedules es
                      LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      JOIN employees e ON e.employee_id = es.employee_id
                      LEFT JOIN departments d ON d.department_id = e.department_id
                      LEFT JOIN (SELECT schedule_id, MIN(clock_in) first_in FROM attendance WHERE clock_in >= ? GROUP BY schedule_id) a ON a.schedule_id = es.schedule_id
                     WHERE es.work_date BETWEEN ? AND ? AND e.status IN (1, 2) AND $w
                     ORDER BY es.work_date, starts, name, es.employee_id", [date('Y-m-d', strtotime("$from -1 day")), $from, $today, ...$p]);

    $trend = [];
    for ($t = strtotime($from); $t <= strtotime($today); $t = strtotime('+1 day', $t)) {
        $trend[date('Y-m-d', $t)] = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0];
    }
    $todayState = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'not_in' => 0, 'upcoming' => 0, 'leave' => 0];
    $todayList = [];
    $watch = [];
    $totals = ['expected' => 0, 'present' => 0, 'on_time' => 0];
    foreach ($rows as $row) {
        $state = dash_shift_state($row['work_date'], $row['starts'], $row['first_in'], (bool) $row['on_leave'], $now);
        $date = $row['work_date'];
        if ($state !== 'upcoming') {
            $trend[$date]['scheduled']++;
        }
        switch ($state) {
            case 'late':
                $trend[$date]['late']++;
                // no break: a late arrival is also present
            case 'on_time':
                $trend[$date]['present']++;
                break;
            case 'absent':
            case 'not_in':
                $trend[$date]['absent']++;
                break;
            case 'leave':
                $trend[$date]['leave']++;
                break;
        }
        if (in_array($state, ['on_time', 'late', 'absent', 'not_in'], true)) {
            $totals['expected']++;
            $totals['present'] += $state === 'on_time' || $state === 'late' ? 1 : 0;
            $totals['on_time'] += $state === 'on_time' ? 1 : 0;
        }
        if ($row['work_date'] === $today) {
            $todayState['scheduled']++;
            $todayState[$state === 'on_time' || $state === 'late' ? 'present' : ($state === 'absent' ? 'not_in' : $state)]++;
            if ($state === 'late') {
                $todayState['late']++;
            }
            if ($state === 'late' || $state === 'not_in') {
                $todayList[] = ['employee_id' => $row['employee_id'], 'name' => $row['name'], 'department' => $row['department'], 'shift' => $row['shift'],
                    'starts' => $row['starts'], 'first_in' => $row['first_in'], 'state' => $state, 'minutes' => $state === 'late'
                        ? dash_minutes_late($row['starts'], $row['first_in']) : (int) floor(($now - strtotime($row['starts'])) / 60)];
            }
        }
        if (in_array($state, ['late', 'absent'], true)) {
            $watch[$row['employee_id']] ??= ['name' => $row['name'], 'department' => $row['department'], 'late' => 0, 'absent' => 0, 'late_minutes' => 0];
            $watch[$row['employee_id']][$state]++;
            if ($state === 'late') {
                $watch[$row['employee_id']]['late_minutes'] += dash_minutes_late($row['starts'], $row['first_in']);
            }
        }
    }
    usort($todayList, static fn ($a, $b) => [$a['state'] === 'late', -$a['minutes']] <=> [$b['state'] === 'late', -$b['minutes']]);
    uasort($watch, static fn ($a, $b) => [$b['absent'] * 2 + $b['late'], $b['late_minutes']] <=> [$a['absent'] * 2 + $a['late'], $a['late_minutes']]);

    $onLeaveToday = (int) hr_val("SELECT COUNT(DISTINCT lr.employee_id) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
                                   WHERE lr.status = 'Approved' AND ? BETWEEN lr.start_date AND lr.end_date AND $w", [$today, ...$p]);
    $leaveSoon = hr_all("SELECT lr.employee_id, CONCAT(e.first_name, ' ', e.last_name) name, lt.leave_name, lr.start_date, lr.end_date, lr.total_days
                           FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                          WHERE lr.status = 'Approved' AND lr.end_date >= ? AND lr.start_date <= ? AND $w
                          ORDER BY lr.start_date, e.first_name LIMIT 8", [$today, date('Y-m-d', strtotime('+14 days', $now)), ...$p]);

    // Leave days by the month they start: five months back to two months ahead (leave already booked).
    $months = [];
    for ($i = -5; $i <= 2; $i++) {
        $months[date('Y-m', strtotime("first day of $i month", $now))] = ['requests' => 0, 'days' => 0.0];
    }
    foreach (hr_all(
        "SELECT DATE_FORMAT(lr.start_date, '%Y-%m') m, COUNT(*) n, COALESCE(SUM(lr.total_days), 0) days
                       FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id
                      WHERE lr.status = 'Approved' AND lr.start_date BETWEEN ? AND ? AND $w GROUP BY m",
        [array_key_first($months) . '-01', date('Y-m-t', strtotime(array_key_last($months) . '-01')), ...$p]
    ) as $row) {
        if (isset($months[$row['m']])) {
            $months[$row['m']] = ['requests' => (int) $row['n'], 'days' => (float) $row['days']];
        }
    }
    $pendingLeave = (int) hr_val("SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id WHERE lr.status = 'Pending' AND $w", $p);

    // Claims filed in the period by status. Amounts are added up for peso claims only; other currencies are counted.
    $claims = [];
    foreach (hr_all("SELECT c.status, COUNT(*) n, COALESCE(SUM(CASE WHEN c.currency_code = 'PHP' OR c.currency_code IS NULL THEN c.total_amount END), 0) amount,
                            COALESCE(SUM(c.currency_code IS NOT NULL AND c.currency_code <> 'PHP'), 0) foreign_n
                       FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.created_at >= ? AND $w GROUP BY c.status", [$from, ...$p]) as $row) {
        $claims[$row['status']] = ['count' => (int) $row['n'], 'amount' => (float) $row['amount'], 'foreign' => (int) $row['foreign_n']];
    }
    $openClaims = hr_one("SELECT COUNT(*) n, COALESCE(SUM(CASE WHEN c.currency_code = 'PHP' OR c.currency_code IS NULL THEN c.total_amount END), 0) amount,
                                 COALESCE(SUM(c.currency_code IS NOT NULL AND c.currency_code <> 'PHP'), 0) foreign_n
                            FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE c.status IN ('Initiated', 'Submitted', 'Endorsed') AND $w", $p);
    // Open attendance exceptions (app/Hr3/TimeAttendance/exceptions.php): not "info"; serious = weak face match, absence pattern.
    try {
        $anomalies = hr_one("SELECT COUNT(*) n, COALESCE(SUM(x.severity = 'serious'), 0) critical FROM attendance_exceptions x JOIN employees e ON e.employee_id = x.employee_id
                              WHERE x.work_date >= ? AND x.status IN ('Open', 'Explained') AND x.severity <> 'info' AND $w", [$from, ...$p]);
    } catch (Throwable $error) {
        $anomalies = ['n' => 0, 'critical' => 0]; // exceptions not installed yet
    }

    // Headcount: by department for the whole company, by position inside one department.
    if ($scope === 'all' && $department === '') {
        $headcount = hr_all("SELECT COALESCE(d.name, 'No department') label, COUNT(*) n FROM employees e
                               LEFT JOIN departments d ON d.department_id = e.department_id
                              WHERE e.status IN (1, 2) GROUP BY d.department_id, label ORDER BY n DESC, label");
        $headcountBy = 'department';
    } else {
        $headcount = hr_all("SELECT COALESCE(ps.title, 'No position') label, COUNT(*) n FROM employees e LEFT JOIN positions ps ON ps.position_id = e.position_id
                              WHERE e.status IN (1, 2) AND $w GROUP BY label ORDER BY n DESC, label LIMIT 12", $p);
        $headcountBy = 'position';
    }

    $hired = hr_all("SELECT e.employee_id, e.employee_code, CONCAT(e.first_name, ' ', e.last_name) name, e.hire_date, e.salary_amount, d.name department, ps.title position
                       FROM employees e LEFT JOIN departments d ON d.department_id = e.department_id LEFT JOIN positions ps ON ps.position_id = e.position_id
                      WHERE e.status IN (1, 2) AND $w ORDER BY e.hire_date DESC, e.created_at DESC LIMIT 5", $p);
    if (!$withPay) {
        foreach ($hired as &$row) {
            unset($row['salary_amount']);
        }
        unset($row);
    }

    return [
        'from' => $from, 'today' => $today, 'days' => $days,
        'people' => ['active' => (int) $people['active'], 'on_leave' => (int) $people['on_leave'], 'inactive' => (int) $people['inactive'],
            'new_this_month' => (int) $people['new_this_month'], 'payroll' => $withPay ? (float) $people['payroll'] : null],
        'today_state' => $todayState + ['on_leave' => $onLeaveToday],
        'today_list' => array_slice($todayList, 0, 8),
        'today_list_total' => count($todayList),
        'rate' => $totals['expected'] ? round($totals['present'] / $totals['expected'] * 100, 1) : null,
        'on_time_rate' => $totals['present'] ? round($totals['on_time'] / $totals['present'] * 100, 1) : null,
        'trend' => $trend,
        'watch' => array_slice(array_values($watch), 0, 6),
        'leave_soon' => $leaveSoon,
        'leave_months' => $months,
        'pending_leave' => $pendingLeave,
        'claims' => $claims,
        'open_claims' => ['count' => (int) $openClaims['n'], 'amount' => (float) $openClaims['amount'], 'foreign' => (int) $openClaims['foreign_n']],
        'anomalies' => ['count' => (int) $anomalies['n'], 'critical' => (int) $anomalies['critical']],
        'headcount' => $headcount, 'headcount_by' => $headcountBy,
        'hired' => $hired,
        'activity' => dash_activity($w, $p),
    ];
}

/** Latest clock-ins, leave requests and claims in the scope, newest first. */
function dash_activity(string $where, array $params): array
{
    $items = [];
    foreach (hr_all("SELECT a.clock_in at, CONCAT(e.first_name, ' ', e.last_name) who, TIMESTAMP(es.work_date, s.start_time) starts
                       FROM attendance a JOIN employees e ON e.user_id = a.user_id
                       LEFT JOIN employee_schedules es ON es.schedule_id = a.schedule_id LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      WHERE $where ORDER BY a.clock_in DESC LIMIT 8", $params) as $row) {
        $late = $row['starts'] && strtotime($row['at']) > strtotime($row['starts']) + dash_late_grace_minutes() * 60;
        $items[] = ['type' => 'attendance', 'at' => $row['at'], 'who' => $row['who'], 'what' => 'Clocked in at ' . dash_time($row['at']),
            'status' => $late ? 'Late' : 'On time', 'tone' => $late ? 'warning' : 'success'];
    }
    foreach (hr_all("SELECT lr.created_at at, CONCAT(e.first_name, ' ', e.last_name) who, lt.leave_name, lr.total_days, lr.start_date, lr.status
                       FROM leave_requests lr JOIN employees e ON e.employee_id = lr.employee_id JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
                      WHERE $where ORDER BY lr.created_at DESC LIMIT 8", $params) as $row) {
        $items[] = ['type' => 'leave', 'at' => $row['at'], 'who' => $row['who'],
            'what' => 'Filed ' . rtrim(rtrim(number_format((float) $row['total_days'], 1), '0'), '.') . ' day(s) ' . $row['leave_name'] . ' from ' . hr_date($row['start_date'], 'M j'),
            'status' => $row['status'], 'tone' => null];
    }
    foreach (hr_all("SELECT c.created_at at, CONCAT(e.first_name, ' ', e.last_name) who, c.reference_id, c.currency_code, c.total_amount, c.status
                       FROM claims c JOIN employees e ON e.employee_id = c.employee_id WHERE $where ORDER BY c.created_at DESC LIMIT 8", $params) as $row) {
        $amount = ($row['currency_code'] ?: 'PHP') === 'PHP' ? hr_money($row['total_amount']) : $row['currency_code'] . ' ' . number_format((float) $row['total_amount'], 2);
        $items[] = ['type' => 'claim', 'at' => $row['at'], 'who' => $row['who'], 'what' => 'Claim ' . ($row['reference_id'] ?: '') . ' · ' . $amount,
            'status' => $row['status'], 'tone' => null];
    }
    usort($items, static fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    return array_slice($items, 0, 12);
}

/* ======================================================================
 * Personal view (own scope)
 * ==================================================================== */

/** The signed-in person's month so far, last 14 days, leave balances, shifts and requests. */
function dash_personal(): array
{
    $empId = (string) ($_SESSION['employee_id'] ?? '');
    $userId = (string) ($_SESSION['user_id'] ?? '');
    $now = time();
    $today = date('Y-m-d', $now);
    $stripFrom = date('Y-m-d', strtotime('-13 days', $now));
    $monthFrom = date('Y-m-01', $now);
    $from = min($stripFrom, $monthFrom);

    $rows = hr_all("SELECT es.work_date, TIMESTAMP(es.work_date, s.start_time) starts, COALESCE(s.name, 'Shift') shift, a.first_in,
                           EXISTS (SELECT 1 FROM leave_requests lr WHERE lr.employee_id = es.employee_id AND lr.status = 'Approved'
                                     AND es.work_date BETWEEN lr.start_date AND lr.end_date) on_leave
                      FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                      LEFT JOIN (SELECT schedule_id, MIN(clock_in) first_in FROM attendance WHERE user_id = ? AND clock_in >= ? GROUP BY schedule_id) a ON a.schedule_id = es.schedule_id
                     WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ?", [$userId, date('Y-m-d', strtotime("$from -1 day")), $empId, $from, $today]);
    $byDate = [];
    $month = ['scheduled' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'leave' => 0, 'late_minutes' => 0];
    foreach ($rows as $row) {
        $state = dash_shift_state($row['work_date'], $row['starts'], $row['first_in'], (bool) $row['on_leave'], $now);
        $byDate[$row['work_date']] = ['state' => $state, 'shift' => $row['shift'], 'first_in' => $row['first_in'], 'starts' => $row['starts']];
        if ($row['work_date'] >= $monthFrom && $state !== 'upcoming') {
            $month['scheduled']++;
            switch ($state) {
                case 'late':
                    $month['late']++;
                    $month['late_minutes'] += dash_minutes_late($row['starts'], $row['first_in']);
                    // no break: a late arrival is also present
                case 'on_time':
                    $month['present']++;
                    break;
                case 'absent':
                case 'not_in':
                    $month['absent']++;
                    break;
                case 'leave':
                    $month['leave']++;
                    break;
            }
        }
    }
    // Days without a shift: approved leave, a holiday, or a day off.
    $leaveDays = [];
    foreach (hr_all("SELECT start_date, end_date FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND end_date >= ? AND start_date <= ?", [$empId, $stripFrom, $today]) as $row) {
        for ($t = strtotime(max($row['start_date'], $stripFrom)); $t <= strtotime(min($row['end_date'], $today)); $t = strtotime('+1 day', $t)) {
            $leaveDays[date('Y-m-d', $t)] = true;
        }
    }
    $holidays = [];
    try {
        foreach (hr_all("SELECT holiday_date, holiday_name FROM holidays WHERE status = 'Active' AND holiday_date BETWEEN ? AND ?", [$stripFrom, $today]) as $row) {
            $holidays[$row['holiday_date']] = $row['holiday_name'];
        }
    } catch (Throwable $error) {
        dash_skip('holidays', $error);
    }
    $strip = [];
    for ($t = strtotime($stripFrom); $t <= strtotime($today); $t = strtotime('+1 day', $t)) {
        $date = date('Y-m-d', $t);
        $entry = $byDate[$date] ?? null;
        $state = $entry['state'] ?? (isset($leaveDays[$date]) ? 'leave' : (isset($holidays[$date]) ? 'holiday' : 'off'));
        $strip[] = ['date' => $date, 'state' => $state, 'shift' => $entry['shift'] ?? null, 'first_in' => $entry['first_in'] ?? null,
            'minutes' => $entry && $state === 'late' ? dash_minutes_late($entry['starts'], $entry['first_in']) : 0, 'holiday' => $holidays[$date] ?? null];
    }

    $balances = hr_all('SELECT lt.leave_name, b.total_days, b.used_days FROM employee_leave_balance b JOIN leave_types lt ON lt.leave_type_id = b.leave_type_id
                         WHERE b.employee_id = ? AND b.year = YEAR(CURDATE()) AND b.total_days > 0 ORDER BY lt.leave_type_id', [$empId]);
    $shifts = hr_all(
        "SELECT es.work_date, COALESCE(s.name, 'Shift') name, s.start_time, s.end_time FROM employee_schedules es LEFT JOIN shifts s ON s.shift_id = es.shift_id
                       WHERE es.employee_id = ? AND es.work_date BETWEEN ? AND ? AND " . hr3_roster_published_sql('es') . " ORDER BY es.work_date LIMIT 7",
        [$empId, $today, date('Y-m-d', strtotime('+6 days', $now))]
    );

    $requests = [];
    foreach (hr_all('SELECT lr.created_at at, lt.leave_name, lr.start_date, lr.end_date, lr.total_days, lr.status FROM leave_requests lr
                      JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id WHERE lr.employee_id = ? ORDER BY lr.created_at DESC LIMIT 5', [$empId]) as $row) {
        $requests[] = ['type' => 'leave', 'at' => $row['at'], 'title' => $row['leave_name'], 'status' => $row['status'], 'href' => '/hr3/leave/assign-leave.php',
            'detail' => hr_date($row['start_date'], 'M j') . ($row['end_date'] !== $row['start_date'] ? ' – ' . hr_date($row['end_date'], 'M j') : '') . ' · '
                . rtrim(rtrim(number_format((float) $row['total_days'], 1), '0'), '.') . ' day(s)'];
    }
    foreach (hr_all('SELECT created_at at, reference_id, currency_code, total_amount, status FROM claims WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$empId]) as $row) {
        $amount = ($row['currency_code'] ?: 'PHP') === 'PHP' ? hr_money($row['total_amount']) : $row['currency_code'] . ' ' . number_format((float) $row['total_amount'], 2);
        $requests[] = ['type' => 'claim', 'at' => $row['at'], 'title' => 'Claim ' . ($row['reference_id'] ?: ''), 'status' => $row['status'], 'href' => '/hr3/claims/view-assign-claim.php', 'detail' => $amount];
    }
    try {
        foreach (hr_all('SELECT created_at at, work_date, hours, status FROM overtime_requests WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$empId]) as $row) {
            $requests[] = ['type' => 'overtime', 'at' => $row['at'], 'title' => 'Overtime', 'status' => $row['status'], 'href' => '/hr3/overtime/requests.php',
                'detail' => hr_date($row['work_date'], 'M j') . ' · ' . rtrim(rtrim(number_format((float) $row['hours'], 2), '0'), '.') . ' h'];
        }
    } catch (Throwable $error) {
        dash_skip('overtime', $error);
    }
    // Attendance corrections, and open attendance exceptions the employee should fix or explain (app/Hr3/TimeAttendance/exceptions.php).
    $attendanceTodo = [];
    try {
        foreach (hr_all('SELECT created_at at, work_date, clock_in, clock_out, status FROM attendance_corrections WHERE employee_id = ? ORDER BY created_at DESC LIMIT 5', [$empId]) as $row) {
            $requests[] = ['type' => 'correction', 'at' => $row['at'], 'title' => 'Attendance correction', 'status' => $row['status'], 'href' => '/hr3/time-attendance/corrections.php',
                'detail' => hr_date($row['work_date'], 'M j')];
        }
        $attendanceTodo = hr_all("SELECT work_date, type, summary FROM attendance_exceptions WHERE employee_id = ? AND status = 'Open' AND severity <> 'info'
                                   ORDER BY owner = 'employee' DESC, work_date DESC LIMIT 3", [$empId]);
    } catch (Throwable $error) {
        dash_skip('attendance exceptions', $error);
    }
    usort($requests, static fn ($a, $b) => strcmp((string) $b['at'], (string) $a['at']));
    $pending = count(array_filter($requests, static fn ($r) => in_array($r['status'], ['Pending', 'Initiated', 'Submitted'], true)));

    $payslip = null;
    try {
        $payslip = hr_one("SELECT ps.net_pay, pp.name, pp.pay_date FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id
                            WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC LIMIT 1", [$empId]);
    } catch (Throwable $error) {
        dash_skip('payslip', $error);
    }

    // Headline balance: vacation leave (sick leave in the note). Special leave (maternity, solo parent…) only in the list.
    $find = static function (string $word) use ($balances): ?array {
        foreach ($balances as $b) {
            if (stripos($b['leave_name'], $word) !== false) {
                return ['name' => $b['leave_name'], 'left' => max(0, (float) $b['total_days'] - (float) $b['used_days']), 'total' => (float) $b['total_days']];
            }
        }
        return null;
    };
    $main = $find('Vacation') ?? $find('Service Incentive') ?? ($balances ? $find($balances[0]['leave_name']) : null);

    return [
        'month' => $month,
        'strip' => $strip,
        'balances' => $balances,
        'leave_main' => $main,
        'leave_sick' => $find('Sick'),
        'shifts' => $shifts,
        'requests' => array_slice($requests, 0, 8),
        'pending' => $pending,
        'payslip' => $payslip,
        'attendance_todo' => $attendanceTodo,
    ];
}
