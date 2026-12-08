<?php

/** HR1 hiring pipeline: access scope, stage changes, documents, attendance summary and hire. */
require_once dirname(__DIR__) . '/Support/system/hr.php';
require_once __DIR__ . '/Recruitment/careers.php';

const HR1_OPEN_STAGES = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Offer'];
const HR1_MOVABLE_STAGES = ['New', 'Screening', 'Shortlisted', 'Assessment', 'Interview', 'Rejected'];

/**
 * WHERE condition for applications the user may see (alias a = applications, jr = job_requisitions).
 * all: everything · department: the requisition's department · own: interviews where I sit on the panel.
 */
function hr1_application_scope(): array
{
    $me = $_SESSION['employee_id'] ?? '';
    $panel = 'EXISTS (SELECT 1 FROM interviews i JOIN interview_panel ip ON ip.interview_id = i.interview_id
                       WHERE i.application_id = a.application_id AND ip.employee_id = ?)';
    switch (hr_scope('recruitment.application.view')) {
        case 'all':
            return ['1 = 1', []];
        case 'department':
            return ["(jr.department_id = ? OR $panel)", [$_SESSION['department_id'] ?? '', $me]];
        case 'own':
            return [$panel, [$me]];
        default:
            return ['1 = 0', []];
    }
}

/** Full application row, or null. Includes applicant, posting and requisition fields. */
function hr1_application(string $applicationId): ?array
{
    return hr_one(
        "SELECT a.*, ap.first_name, ap.middle_name, ap.last_name, ap.email, ap.phone, ap.dob, ap.gender, ap.address,
                jp.title AS posting_title, jp.posting_id, jp.status AS posting_status,
                jr.requisition_id, jr.department_id, jr.position_id AS requisition_position_id, jr.contract_type_id AS requisition_contract_type_id,
                jr.salary_min, jr.salary_max, jr.slots, d.name AS department_name
           FROM applications a
           JOIN applicants ap ON ap.applicant_id = a.applicant_id
           JOIN job_postings jp ON jp.posting_id = a.posting_id
           JOIN job_requisitions jr ON jr.requisition_id = jp.requisition_id
           LEFT JOIN departments d ON d.department_id = jr.department_id
          WHERE a.application_id = ?",
        [$applicationId]
    );
}

/** hr_can() target for an application: its department, plus interviewers assigned to it. */
function hr1_application_target(array $application): array
{
    $panel = array_column(hr_all(
        'SELECT DISTINCT ip.employee_id FROM interviews i JOIN interview_panel ip ON ip.interview_id = i.interview_id WHERE i.application_id = ?',
        [$application['application_id']]
    ), 'employee_id');
    return ['employee_id' => null, 'department_id' => $application['department_id'], 'assigned_employee_ids' => $panel];
}

function hr1_log_stage(string $applicationId, ?string $from, string $to, string $note = ''): void
{
    hr_exec(
        'INSERT INTO application_stage_history (id, application_id, from_stage, to_stage, note, changed_by) VALUES (?, ?, ?, ?, ?, ?)',
        [hr_uuid(), $applicationId, $from, $to, $note !== '' ? $note : null, $_SESSION['user_id'] ?? null]
    );
}

function hr1_move_stage(array $application, string $to, string $note = ''): void
{
    if ($application['stage'] === $to) {
        if ($note !== '') {
            hr1_log_stage($application['application_id'], $to, $to, $note);
        }
        return;
    }
    hr_exec('UPDATE applications SET stage = ? WHERE application_id = ?', [$to, $application['application_id']]);
    hr1_log_stage($application['application_id'], $application['stage'], $to, $note);
}

/** Verify, reject (with remarks) or waive one pre-employment document. */
function hr1_review_document(string $documentId, string $decision, string $remarks = ''): string
{
    $doc = hr_one('SELECT d.*, a.application_id FROM applicant_documents d JOIN applications a ON a.application_id = d.application_id WHERE d.document_id = ?', [$documentId]);
    if (!$doc) {
        throw new RuntimeException('Document not found.');
    }
    $status = ['verify' => 'Verified', 'reject' => 'Rejected', 'waive' => 'Waived'][$decision] ?? null;
    if (!$status) {
        throw new RuntimeException('Unknown decision.');
    }
    if ($status === 'Verified' && !$doc['file_path']) {
        throw new RuntimeException('Nothing was uploaded yet. Waive it or wait for the applicant.');
    }
    if ($status === 'Rejected' && $remarks === '') {
        throw new RuntimeException('Tell the applicant what to fix when rejecting a document.');
    }
    hr_exec(
        'UPDATE applicant_documents SET status = ?, remarks = ?, verified_by = ? WHERE document_id = ?',
        [$status, $remarks !== '' ? mb_substr($remarks, 0, 255) : null, $_SESSION['user_id'] ?? null, $documentId]
    );
    return $status;
}

/** HR3 attendance facts for an employee since a date: used by probation reviews. */
function hr1_attendance_summary(array $employee, string $from): array
{
    $to = date('Y-m-d');
    $userId = $employee['user_id'] ?? '';
    $empId = $employee['employee_id'];
    return [
        'from' => $from,
        'to' => $to,
        'scheduled_days' => (int) hr_val("SELECT COUNT(*) FROM employee_schedules WHERE employee_id = ? AND work_date BETWEEN ? AND ?", [$empId, $from, $to]),
        'days_present' => (int) hr_val("SELECT COUNT(DISTINCT DATE(clock_in)) FROM attendance WHERE user_id = ? AND clock_in BETWEEN ? AND ?", [$userId, $from . ' 00:00:00', $to . ' 23:59:59']),
        'late_minutes' => (int) hr_val("SELECT COALESCE(SUM(late_minutes), 0) FROM timesheet WHERE user_id = ? AND period_start >= ?", [$userId, $from]),
        'undertime_hours' => (float) hr_val("SELECT COALESCE(SUM(undertime_hours), 0) FROM timesheet WHERE user_id = ? AND period_start >= ?", [$userId, $from]),
        // Attendance exceptions that were real (not "info", not dismissed as a false alarm, not fixed by a correction).
        'anomalies' => (int) hr_val("SELECT COUNT(*) FROM attendance_exceptions WHERE employee_id = ? AND work_date >= ? AND severity <> 'info'
                                      AND status <> 'Dismissed' AND COALESCE(resolution, '') NOT IN ('fixed', 'corrected')", [$empId, $from]),
        'absences' => (int) hr_val("SELECT COUNT(*) FROM absences WHERE employee_id = ? AND absence_date >= ?", [$empId, $from]),
        'leave_days' => (float) hr_val("SELECT COALESCE(SUM(total_days), 0) FROM leave_requests WHERE employee_id = ? AND status = 'Approved' AND start_date >= ?", [$empId, $from]),
    ];
}

function hr1_next_employee_code(): string
{
    $year = date('Y');
    $n = (int) hr_val("SELECT COUNT(*) FROM employees WHERE employee_code LIKE ?", ["EMP$year%"]);
    do {
        $n++;
        $code = sprintf('EMP%s%03d', $year, $n);
    } while (hr_val('SELECT 1 FROM employees WHERE employee_code = ?', [$code]));
    return $code;
}

/**
 * Convert an accepted applicant into an employee + staff account in ONE transaction.
 * Safe to call twice: returns the existing employee the second time.
 * Returns ['employee_id', 'user_id', 'employee_code', 'reset_url', 'already' => bool].
 */
function hr1_hire(string $applicationId): array
{
    $result = hr_tx(function () use ($applicationId) {
        $app = hr_one('SELECT application_id FROM applications WHERE application_id = ? FOR UPDATE', [$applicationId]);
        if (!$app) {
            throw new RuntimeException('Application not found.');
        }
        $app = hr1_application($applicationId);
        if ($app['employee_id']) {
            $existing = hr_employee($app['employee_id']);
            return ['employee_id' => $app['employee_id'], 'user_id' => $existing['user_id'] ?? null,
                    'employee_code' => $existing['employee_code'] ?? '', 'reset_url' => null, 'already' => true, 'email' => $app['email']];
        }
        if (!in_array($app['stage'], HR1_OPEN_STAGES, true)) {
            throw new RuntimeException('This application is closed (' . $app['stage'] . ').');
        }
        $offer = hr_one("SELECT * FROM job_offers WHERE application_id = ? AND status = 'Accepted' ORDER BY created_at DESC LIMIT 1", [$applicationId]);
        if (!$offer) {
            throw new RuntimeException('The applicant has not accepted a job offer yet.');
        }
        $docs = array_column(hr_all('SELECT * FROM applicant_documents WHERE application_id = ?', [$applicationId]), null, 'doc_type');
        $missing = [];
        foreach (CAREERS_REQUIRED_DOCS as $type => $label) {
            if (!in_array($docs[$type]['status'] ?? 'Pending', ['Verified', 'Waived'], true)) {
                $missing[] = $label;
            }
        }
        if ($missing) {
            throw new RuntimeException('Requirements not complete: ' . implode(', ', $missing) . '. Verify or waive each one first.');
        }
        if (hr_val("SELECT 1 FROM users WHERE email = ?", [$app['email']])) {
            throw new RuntimeException('A staff account with the email ' . $app['email'] . ' already exists.');
        }

        $employeeId = hr_uuid();
        $userId = hr_uuid();
        $code = hr1_next_employee_code();
        $username = strtolower(preg_replace('/[^a-z0-9]/i', '', $app['first_name'] . '.' . $app['last_name'])) ?: 'employee';
        $base = $username;
        for ($i = 2; hr_val("SELECT 1 FROM users WHERE username = ?", [$username]); $i++) {
            $username = $base . $i;
        }

        // Staff login account (password is set by the new hire through the reset link).
        hr_exec(
            "INSERT INTO users (user_id, username, email, password_hash, is_active, is_verified, created_at, created_by)
                 VALUES (?, ?, ?, ?, 1, 1, NOW(), ?)",
            [$userId, $username, $app['email'], password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $_SESSION['user_id'] ?? null]
        );
        hr_exec(
            "INSERT INTO user_profiles (user_id, first_name, last_name, phone) VALUES (?, ?, ?, ?)",
            [$userId, $app['first_name'], $app['last_name'], $app['phone']]
        );
        hr_exec(
            "INSERT INTO user_roles (user_id, role_id, assigned_by) SELECT ?, role_id, ? FROM roles WHERE name = 'Employee'",
            [$userId, $_SESSION['user_id'] ?? null]
        );

        // Employee master record: this is what makes the new hire appear in HR3.
        hr_exec(
            'INSERT INTO employees (employee_id, employee_code, first_name, middle_name, last_name, dob, gender, personal_email, phone,
                                        hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, \'PHP\', ?, ?)',
            [$employeeId, $code, $app['first_name'], $app['middle_name'], $app['last_name'], $app['dob'],
             in_array($app['gender'], ['Male', 'Female'], true) ? $app['gender'] : null, $app['email'], $app['phone'],
             $offer['start_date'], $app['department_id'], $offer['position_id'], $offer['contract_type_id'], (float) $offer['salary_amount'], $userId]
        );

        // Government ID numbers from the requirements.
        $ids = ['sss_no' => null, 'philhealth_no' => null, 'pagibig_no' => null, 'tin' => null];
        foreach (CAREERS_ID_DOCS as $type => $column) {
            $ids[$column] = hr_encrypt(hr_decrypt($docs[$type]['id_number'] ?? null)); // stays encrypted at rest
        }
        hr_exec(
            'INSERT INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES (?, ?, ?, ?, ?)',
            [$employeeId, $ids['sss_no'], $ids['philhealth_no'], $ids['pagibig_no'], $ids['tin']]
        );

        // 201 file: resume and verified requirements (files stay in private storage).
        hr_exec(
            'INSERT INTO employee_documents (doc_id, employee_id, doc_type, doc_name, file_reference, uploaded_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [hr_uuid(), $employeeId, 'Resume', 'Resume (' . $app['reference_no'] . ')', 'private:' . $app['resume_path']]
        );
        foreach ($docs as $type => $doc) {
            if ($doc['status'] === 'Verified' && $doc['file_path']) {
                hr_exec(
                    'INSERT INTO employee_documents (doc_id, employee_id, doc_type, doc_name, file_reference, uploaded_at) VALUES (?, ?, ?, ?, ?, NOW())',
                    [hr_uuid(), $employeeId, $type, CAREERS_REQUIRED_DOCS[$type] ?? $type, 'private:' . $doc['file_path']]
                );
            }
        }

        // HR3 leave balances for this year: the yearly credit of each yearly leave type that fits the employee's gender
        // and needs no months of service yet (SIL after 12 months, solo parent after 6: given at the next leave year).
        // Per-event types (maternity, paternity) and leave without pay need no balance (app/Support/hr3/leave.php).
        hr_exec(
            "INSERT IGNORE INTO employee_leave_balance (employee_id, leave_type_id, year, total_days, used_days, created_at, updated_at)
                 SELECT ?, leave_type_id, YEAR(CURDATE()), COALESCE(max_days_per_year, 0), 0, NOW(), NOW() FROM leave_types
                  WHERE (gender = 'Both' OR gender = ?) AND balance_rule = 'yearly' AND min_service_months = 0",
            [$employeeId, $app['gender'] ?? '']
        );

        // Onboarding checklist from templates (all departments + this department).
        $templates = hr_all(
            "SELECT * FROM onboarding_templates WHERE is_active = 1 AND (department_id = '' OR department_id = ?) ORDER BY sort_order",
            [$app['department_id']]
        );
        foreach ($templates as $template) {
            hr_exec(
                'INSERT INTO onboarding_tasks (task_id, employee_id, template_id, title, owner_area, action_url, due_date)
                     VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(?, INTERVAL ? DAY))',
                [hr_uuid(), $employeeId, $template['template_id'], $template['title'], $template['owner_area'], $template['action_url'],
                 $offer['start_date'], (int) $template['days_after_hire']]
            );
        }

        // HR2: enroll in every mandatory published course.
        hr_exec("INSERT IGNORE INTO course_enrollments (enrollment_id, course_id, employee_id)
                 SELECT UUID(), course_id, ? FROM courses WHERE is_mandatory = 1 AND status = 'Published'", [$employeeId]);

        // Only types marked probationary receive reviews at months 3 and 5.
        $isProbationary = (bool) hr_val('SELECT is_probationary FROM contract_types WHERE contract_type_id = ?', [$offer['contract_type_id']]);
        if ($isProbationary) {
            foreach ([3, 5] as $month) {
                hr_exec(
                    'INSERT INTO probation_reviews (review_id, employee_id, review_month, due_date) VALUES (?, ?, ?, DATE_ADD(?, INTERVAL ? MONTH))',
                    [hr_uuid(), $employeeId, $month, $offer['start_date'], $month]
                );
            }
        }

        hr_exec(
            "INSERT INTO employee_job_history (history_id, employee_id, change_type, to_department_id, to_position_id, to_salary, effective_date, remarks, changed_by)
                 VALUES (?, ?, 'Hire', ?, ?, ?, ?, ?, ?)",
            [hr_uuid(), $employeeId, $app['department_id'], $offer['position_id'], (float) $offer['salary_amount'], $offer['start_date'],
             'Hired from ' . $app['reference_no'], $_SESSION['user_id'] ?? null]
        );

        hr_exec("UPDATE applications SET stage = 'Hired', employee_id = ? WHERE application_id = ?", [$employeeId, $applicationId]);
        hr1_log_stage($applicationId, $app['stage'], 'Hired', "Employee $code created");

        // Close the posting when every slot of the requisition is filled.
        $hired = (int) hr_val("SELECT COUNT(*) FROM applications a2 JOIN job_postings p2 ON p2.posting_id = a2.posting_id
                                WHERE p2.requisition_id = ? AND a2.stage = 'Hired'", [$app['requisition_id']]);
        if ($hired >= (int) $app['slots']) {
            hr_exec("UPDATE job_postings SET status = 'Filled' WHERE requisition_id = ? AND status IN ('Published','Closed','Draft')", [$app['requisition_id']]);
        }

        // One-time "set your password" link, using the existing reset page.
        $token = bin2hex(random_bytes(32));
        hr_exec("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 3 DAY))", [$userId, hash('sha256', $token)]); // only the hash is kept

        return ['employee_id' => $employeeId, 'user_id' => $userId, 'employee_code' => $code, 'already' => false,
                'reset_url' => hr_absolute_url('/shared/user/reset-password.php?token=' . $token), 'email' => $app['email'],
                'name' => $app['first_name'] . ' ' . $app['last_name'], 'department_id' => $app['department_id']];
    });

    if (!$result['already']) {
        hr_audit('hr1.hire', ['application_id' => $applicationId, 'employee_id' => $result['employee_id'], 'employee_code' => $result['employee_code']], $result['user_id']);
        hr_notify_permission(
            'schedule.manage',
            $result['department_id'],
            'employees',
            $result['employee_id'],
            'New hire ready for HR3 setup',
            $result['name'] . " ({$result['employee_code']}) was hired. Enroll their face for the time clock and assign a first shift."
        );
        // The other areas (HR1, HR2, HR4, IT, the department head) hear about their checklist tasks; HR3 was just told above.
        require_once __DIR__ . '/Onboarding/onboarding-notifications.php';
        hr_notify_onboarding_assigned($result['employee_id'], null, ['HR3']);
        hr_send_link_email(
            $result['email'],
            'Welcome to ATIERA: set your password',
            'Welcome to the team! Set your password to sign in to the ATIERA staff portal. The link expires in 3 days.',
            'Set my password',
            $result['reset_url']
        );
    }
    return $result;
}

/* ======================================================================
 * Performance appraisals (regular employees). Probation reviews stay separate.
 * ==================================================================== */

const HR1_APPRAISAL_SCORES = [5 => '5 · Outstanding', 4 => '4 · Exceeds', 3 => '3 · Meets', 2 => '2 · Needs improvement', 1 => '1 · Unsatisfactory'];
const HR1_APPRAISAL_RECOMMENDATIONS = ['None', 'Merit increase', 'Promotion', 'Training', 'Performance improvement plan'];

/** Starter hotel/restaurant KPIs a manager can load with one click (weights add up to 100). */
function hr1_standard_kpis(): array
{
    return [
        ['Guest service quality', 'Guest feedback and complaints; service standards followed', 30],
        ['Attendance and punctuality', 'Few lates and absences (HR3 attendance is attached)', 20],
        ['Job knowledge and productivity', 'Completes assigned work correctly and on time', 20],
        ['Teamwork and communication', 'Works well with co-workers and other departments', 15],
        ['Initiative and grooming', 'Suggests improvements; follows grooming and safety rules', 15],
    ];
}

/** Rating label for a 1.00-5.00 weighted score. */
function hr1_rating_label(?float $score): string
{
    if ($score === null) {
        return '—';
    }
    return match (true) {
        $score >= 4.5 => 'Outstanding',
        $score >= 3.5 => 'Exceeds expectations',
        $score >= 2.5 => 'Meets expectations',
        $score >= 1.5 => 'Needs improvement',
        default => 'Unsatisfactory',
    };
}

/** One appraisal with its cycle, employee department and goals. */
function hr1_appraisal(string $appraisalId): ?array
{
    $row = hr_one(
        "SELECT a.*, c.name AS cycle_name, c.cycle_type, c.period_start, c.period_end, c.due_date, c.status AS cycle_status,
                e.department_id, e.user_id
           FROM appraisals a JOIN appraisal_cycles c ON c.cycle_id = a.cycle_id JOIN employees e ON e.employee_id = a.employee_id
          WHERE a.appraisal_id = ?",
        [$appraisalId]
    );
    if ($row) {
        $row['goals'] = hr_all('SELECT * FROM appraisal_goals WHERE appraisal_id = ? ORDER BY sort_order, title', [$appraisalId]);
    }
    return $row;
}

/** Weighted 1-5 score from goals; $field is self_score or manager_score. Null when any goal is unrated. */
function hr1_weighted_score(array $goals, string $field = 'manager_score'): ?float
{
    $total = 0;
    $weights = 0;
    foreach ($goals as $goal) {
        if ($goal[$field] === null || $goal[$field] === '') {
            return null;
        }
        $total += (int) $goal[$field] * (int) $goal['weight'];
        $weights += (int) $goal['weight'];
    }
    return $weights > 0 ? round($total / $weights, 2) : null;
}

/** Regular (non-probationary) active employees: the people an appraisal cycle covers. */
function hr1_appraisal_population(): array
{
    return hr_all(
        "SELECT e.employee_id FROM employees e LEFT JOIN contract_types ct ON ct.contract_type_id = e.contract_type_id
          WHERE e.status IN (1, 2) AND COALESCE(ct.is_probationary, 0) = 0"
    );
}
