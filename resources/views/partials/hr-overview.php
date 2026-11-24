<?php
/**
 * Dashboard panel: HR1–HR4 work that needs attention. Every card is shown only when the user
 * has its permission, and counts follow the permission scope (own / department / all).
 * Uses the dashboard's own stat-card markup so it matches the existing HR3 cards.
 */
(static function (): void {
    if (empty($_SESSION['permissions'])) {
        return; // RBAC not installed: keep the original dashboard only.
    }
    require_once dirname(__DIR__, 3) . '/app/Support/hr1.php';
    $main = hr_main();
    $me = hr_me();
    $dept = (string) ($me['department_id'] ?? '');
    $empId = (string) ($me['employee_id'] ?? '');
    $cards = [];
    $card = static function (string $label, $value, string $note, string $path, string $icon, string $color) use (&$cards): void {
        if (is_file(hr3_public_path($path))) {
            $cards[] = compact('label', 'value', 'note', 'path', 'icon', 'color');
        }
    };
    /** [sql, params] limiting rows to employee scope (alias e). */
    $scope = static fn (string $permission) => hr_scope_filter($permission, 'e');

    try {
        // HR1 · Recruitment
        if (hr_can_any('recruitment.requisition.approve', 'recruitment.job.manage', 'recruitment.requisition.create')) {
            $deptOnly = !hr_scope_at_least('recruitment.requisition.approve', 'all') && !hr_scope_at_least('recruitment.job.manage', 'all');
            $where = $deptOnly ? ' AND jr.department_id = ?' : '';
            $params = $deptOnly ? [$dept] : [];
            $open = (int) hr_val("SELECT COUNT(*) FROM job_postings jp JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE jp.status = 'Published'$where", $params);
            $pending = (int) hr_val("SELECT COUNT(*) FROM job_requisitions jr WHERE jr.status = 'Pending'$where", $params);
            $card('Open job postings', $open, $pending . ' requisition(s) pending approval', '/recruitment/requisitions.php', 'briefcase', 'text-blue-500');
        }
        if (hr_can('recruitment.application.view')) {
            [$sql, $params] = hr1_application_scope();
            $active = (int) hr_val("SELECT COUNT(*) FROM applications a JOIN job_postings jp ON jp.posting_id = a.posting_id JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
                                     WHERE a.stage IN ('New','Screening','Shortlisted','Assessment','Interview','Offer') AND $sql", $params);
            $notes = [];
            if (hr_can('recruitment.offer.approve')) {
                $offerWhere = hr_scope('recruitment.offer.approve') === 'all' ? '' : ' AND jr.department_id = ?';
                $notes[] = (int) hr_val("SELECT COUNT(*) FROM job_offers o JOIN applications a ON a.application_id = o.application_id JOIN job_postings jp ON jp.posting_id = a.posting_id
                                          JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id WHERE o.status = 'Pending Approval' AND o.created_by <> ?$offerWhere",
                    $offerWhere ? [$me['user_id'], $dept] : [$me['user_id']]) . ' offer(s) to approve';
            }
            if (hr_can('recruitment.interview.feedback')) {
                $notes[] = (int) hr_val("SELECT COUNT(*) FROM interview_panel ip JOIN interviews i ON i.interview_id = ip.interview_id
                                          WHERE ip.employee_id = ? AND ip.submitted_at IS NULL AND i.status <> 'Cancelled'", [$empId]) . ' scorecard(s) to submit';
            }
            $card('Applicants in progress', $active, implode(' · ', $notes) ?: 'Open the pipeline', '/applicants/pipeline.php', 'user-search', 'text-indigo-500');
        }
        if (hr_scope_at_least('onboarding.task.view', 'department')) {
            [$sql, $params] = $scope('onboarding.task.view');
            $row = hr_one("SELECT COUNT(DISTINCT t.employee_id) people, SUM(t.due_date < CURDATE()) overdue FROM onboarding_tasks t JOIN employees e ON e.employee_id = t.employee_id
                            WHERE t.completed_at IS NULL AND $sql", $params);
            $card('New hires onboarding', (int) $row['people'], (int) $row['overdue'] . ' overdue task(s)', '/onboarding/tasks.php', 'clipboard-check', 'text-green-500');
        }
        if (hr_can_any('probation.review.submit', 'probation.review.approve')) {
            [$sql, $params] = hr_scope('probation.review.approve') === 'all' ? ['1 = 1', []] : $scope('probation.review.submit');
            $due = (int) hr_val("SELECT COUNT(*) FROM probation_reviews r JOIN employees e ON e.employee_id = r.employee_id
                                  WHERE r.status IN ('Due','Returned') AND r.due_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND e.status IN (1,2) AND $sql", $params);
            $toApprove = hr_can('probation.review.approve') ? (int) hr_val("SELECT COUNT(*) FROM probation_reviews WHERE status = 'Submitted' AND (reviewed_by IS NULL OR reviewed_by <> ?)", [$me['user_id']]) : 0;
            $card('Probation reviews due', $due, $toApprove ? "$toApprove waiting for your approval" : 'Due within 30 days', '/performance/probation.php', 'award', 'text-yellow-500');
        }
        if (hr_can_any('performance.review', 'performance.manage')) try {
            [$sql, $params] = hr_scope('performance.manage') === 'all' ? ['1 = 1', []] : $scope('performance.review');
            $row = hr_one("SELECT SUM(a.status IN ('Goal setting','Manager review','Returned') AND e.employee_id <> ?) todo,
                                  SUM(a.status = 'Submitted' AND (a.reviewed_by IS NULL OR a.reviewed_by <> ?)) approve
                             FROM appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id AND c.status = 'Open'
                             JOIN employees e ON e.employee_id = a.employee_id WHERE $sql", array_merge([$empId, $me['user_id']], $params));
            $approve = hr_can('performance.manage') ? (int) $row['approve'] : 0;
            $card('Appraisals to do', (int) $row['todo'], $approve ? "$approve waiting for HR approval" : 'Set goals or rate employees', '/performance/appraisals.php', 'clipboard-check', 'text-orange-500');
        } catch (Throwable $error) {
            error_log('Appraisal card skipped (run 20261124_performance_appraisals.sql): ' . $error->getMessage());
        }

        // HR2 · Development
        if (hr_can('training.session.manage')) {
            $upcoming = (int) hr_val("SELECT COUNT(*) FROM training_sessions WHERE status = 'Scheduled' AND starts_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 14 DAY)");
            $incomplete = (int) hr_val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id JOIN employees e ON e.employee_id = x.employee_id
                                         WHERE c.is_mandatory = 1 AND x.status <> 'Completed' AND e.status IN (1,2)");
            $card('Training next 14 days', $upcoming, $incomplete . ' required course(s) not finished', '/training/sessions.php', 'graduation-cap', 'text-purple-500');
        }

        // HR4 · Payroll and approvals
        if (hr_can_any('payroll.run', 'payroll.approve', 'payroll.release')) {
            $period = hr_one("SELECT name, status, computed_by FROM payroll_periods ORDER BY start_date DESC LIMIT 1");
            $next = 'Create the next period';
            if ($period) {
                $next = match ($period['status']) {
                    'Open' => hr_can('payroll.run') ? 'Ready to compute' : 'Not computed yet',
                    'Computed' => hr_can('payroll.approve') && $period['computed_by'] !== $me['user_id'] ? 'Waiting for your approval' : 'Waiting for approval',
                    'Approved' => hr_can('payroll.release') ? 'Ready for you to release' : 'Waiting for Finance to release',
                    default => 'Released',
                };
            }
            $card('Payroll · ' . ($period['name'] ?? 'no period'), $period['status'] ?? '—', $next, '/payroll/periods.php', 'wallet', 'text-indigo-500');
        }
        $approvals = [];
        if (hr_can('compensation.approve')) {
            $approvals['salary adjustment'] = [(int) hr_val("SELECT COUNT(*) FROM compensation_adjustments WHERE status = 'Pending' AND requested_by <> ?", [$me['user_id']]), '/compensation/adjustments.php'];
        }
        if (hr_can('benefits.manage')) {
            $approvals['benefit enrollment'] = [(int) hr_val("SELECT COUNT(*) FROM benefit_enrollments WHERE status = 'Pending'"), '/benefits/plans.php'];
        }
        if (hr_can('ess.request.approve')) {
            [$sql, $params] = $scope('ess.request.approve');
            $approvals['profile change'] = [(int) hr_val("SELECT COUNT(*) FROM ess_change_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.status = 'Pending' AND r.employee_id <> ? AND $sql", [$empId, ...$params]), '/ess/profileRequests.php'];
        }
        if (hr_can('overtime.approve')) {
            [$sql, $params] = $scope('overtime.approve');
            $approvals['overtime request'] = [(int) hr_val("SELECT COUNT(*) FROM overtime_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.status = 'Pending' AND o.employee_id <> ? AND $sql", [$empId, ...$params]), '/overtime/requests.php'];
        }
        if (hr_can('ob.approve')) {
            [$sql, $params] = $scope('ob.approve');
            $approvals['official business'] = [(int) hr_val("SELECT COUNT(*) FROM ob_requests o JOIN employees e ON e.employee_id = o.employee_id WHERE o.status = 'Pending' AND o.employee_id <> ? AND $sql", [$empId, ...$params]), '/overtime/officialBusiness.php'];
        }
        if (hr_can('document.manage')) {
            [$sql, $params] = $scope('document.manage');
            $approvals['document request'] = [(int) hr_val("SELECT COUNT(*) FROM document_requests r JOIN employees e ON e.employee_id = r.employee_id WHERE r.status = 'Pending' AND r.employee_id <> ? AND $sql", [$empId, ...$params]), '/ess/documents.php'];
        }
        if (hr_can('facility.manage')) {
            $approvals['facility booking'] = [(int) hr_val("SELECT COUNT(*) FROM facility_reservations WHERE status = 'Pending'"), '/administrative/facilities.php'];
        }
        if (hr_can('recruitment.requisition.approve')) {
            $approvals['manpower request'] = [(int) hr_val("SELECT COUNT(*) FROM job_requisitions WHERE status = 'Pending' AND requested_by <> ?", [$me['user_id']]), '/recruitment/requisitions.php?status=Pending'];
        }
        if ($approvals) {
            $total = array_sum(array_column($approvals, 0));
            $first = null;
            $parts = [];
            foreach ($approvals as $what => [$count, $path]) {
                if ($count) {
                    $parts[] = "$count $what" . ($count > 1 ? 's' : '');
                    $first ??= $path;
                }
            }
            $card('Waiting for your approval', $total, $parts ? implode(' · ', $parts) : 'Nothing pending', strtok($first ?? array_values($approvals)[0][1], '?'), 'check-circle', 'text-green-500');
        }
        if (hr_can_any('separation.approve', 'separation.clearance.sign')) {
            [$sql, $params] = hr_scope('separation.approve') === 'all' ? ['1 = 1', []] : $scope('separation.clearance.sign');
            $row = hr_one("SELECT SUM(s.status = 'Pending') pending, SUM(s.status = 'Clearance') clearance FROM separations s JOIN employees e ON e.employee_id = s.employee_id WHERE $sql", $params);
            $card('Separations in progress', (int) $row['pending'] + (int) $row['clearance'], (int) $row['pending'] . ' to approve · ' . (int) $row['clearance'] . ' in clearance', '/separation/requests.php', 'log-out', 'text-red-500');
        }

        // ADM · Administrative
        if (hr_can('visitor.manage')) {
            $row = hr_one("SELECT SUM(status = 'Inside') inside, SUM(status = 'Expected' AND DATE(expected_at) = CURDATE()) expected FROM visitors");
            $card('Visitors inside', (int) $row['inside'], (int) $row['expected'] . ' more expected today', '/administrative/visitors.php', 'id-card', 'text-teal-500');
        }
        if (hr_can('legal.view')) {
            $legalWhere = hr_scope('legal.view') === 'all' ? '' : ' AND department_id = ?';
            $legalParams = $legalWhere ? [$dept] : [];
            $row = hr_one("SELECT SUM(end_date < CURDATE()) expired, SUM(end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)) soon
                             FROM legal_matters WHERE status = 'Open' AND end_date IS NOT NULL$legalWhere", $legalParams);
            $card('Legal: needs attention', (int) $row['expired'] + (int) $row['soon'], (int) $row['soon'] . ' expiring in 30 days · ' . (int) $row['expired'] . ' expired', '/administrative/legal.php', 'scale', 'text-orange-500');
        }
        if (hr_can('records.manage')) {
            $due = (int) hr_val("SELECT COUNT(*) FROM records_documents WHERE status <> 'Disposed' AND dispose_after <= CURDATE()");
            $card('Records due for disposal', $due, 'Retention period ended', '/administrative/records.php', 'archive', 'text-gray-500');
        }

        // Everyone: my own HR items (Self-Service)
        if (hr_can('ess.profile.update')) {
            $tasks = (int) hr_val('SELECT COUNT(*) FROM onboarding_tasks WHERE employee_id = ? AND completed_at IS NULL', [$empId]);
            $courses = (int) hr_val("SELECT COUNT(*) FROM course_enrollments x JOIN courses c ON c.course_id = x.course_id WHERE x.employee_id = ? AND x.status <> 'Completed'", [$empId]);
            $payslip = hr_one("SELECT ps.net_pay, pp.name FROM payslips ps JOIN payroll_periods pp ON pp.period_id = ps.period_id WHERE ps.employee_id = ? AND pp.status = 'Released' ORDER BY pp.end_date DESC LIMIT 1", [$empId]);
            $card('My HR to-dos', $tasks + $courses, $tasks . ' onboarding task(s) · ' . $courses . ' course(s)' . ($payslip ? ' · last net ' . hr_money($payslip['net_pay']) : ''), '/ess/home.php', 'id-card', 'text-blue-500');
        }
    } catch (Throwable $error) {
        error_log('HR overview failed: ' . $error->getMessage());
        return;
    }

    if (!$cards) {
        return;
    }
    ?>
<section class="mt-6" aria-labelledby="hr-overview-title">
  <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
    <h3 id="hr-overview-title" class="text-lg font-semibold text-gray-800">HR1–HR4 and Administrative at a glance</h3>
    <span class="text-xs text-gray-500">Cards and counts follow your role permissions</span>
  </div>
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
    <?php foreach ($cards as $c): ?>
      <a href="<?= hr_e(hr3_url($c['path'])) ?>"
         class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between hover:bg-blue-50 transition duration-200 border-l-4 border-transparent">
        <div class="min-w-0">
          <h3 class="text-gray-500 text-xs uppercase tracking-wider"><?= hr_e($c['label']) ?></h3>
          <p class="text-2xl font-bold text-gray-800 mt-1"><?= hr_e($c['value']) ?></p>
          <p class="text-xs text-gray-500 mt-1"><?= hr_e($c['note']) ?></p>
        </div>
        <i data-lucide="<?= hr_e($c['icon']) ?>" class="w-10 h-10 shrink-0 <?= hr_e($c['color']) ?> transition-transform duration-200 group-hover:scale-110"></i>
      </a>
    <?php endforeach; ?>
  </div>
</section>
    <?php
})();
