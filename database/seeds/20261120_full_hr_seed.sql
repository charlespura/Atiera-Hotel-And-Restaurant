-- =====================================================================
-- OPTIONAL accounts and sample data for testing the full HR flow.
-- Run AFTER database/migrations/20261120_full_hr_modules.sql.
-- Safe to run more than once. Remove everything with
--   database/seeds/20261120_full_hr_seed_remove.sql
--
-- Password for each listed staff account:  Demo@12345
--   demo.admin       Admin (HR head)          demo.recruiter   Recruiter
--   demo.manager     Manager, Kitchen         demo.interviewer Interviewer, Kitchen
--   demo.employee    Employee, Kitchen (on probation)
--   demo.trainer     Training Officer         demo.hr3admin    HR3 Admin
--   demo.payroll     Payroll Officer          demo.finance     Finance
-- Careers portal applicant:  applicant@demo.atiera.test / Demo@12345
-- =====================================================================
SET NAMES utf8mb4;
SET @pw = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; -- Demo@12345

-- ---------------------------------------------------------------------
-- Departments, positions, salary grades  (atiera_db)
-- ---------------------------------------------------------------------

INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('dept-kitchen', 'KIT', 'Kitchen',         'Food production and kitchen stores'),
  ('dept-front',   'FRO', 'Front Office',    'Reservations, check-in and guest service'),
  ('dept-hr',      'HR',  'Human Resources', 'Hiring, records, attendance and payroll'),
  ('dept-finance', 'FIN', 'Finance',         'Accounting, payroll release and budgets');

INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('pos-commis',    'COMMIS', 'Commis Cook',        'SG-1', 48, 'dept-kitchen'),
  ('pos-souschef',  'SOUS',   'Sous Chef',          'SG-3', 48, 'dept-kitchen'),
  ('pos-steward',   'STEW',   'Kitchen Steward',    'SG-1', 48, 'dept-kitchen'),
  ('pos-frontdesk', 'FDA',    'Front Desk Agent',   'SG-1', 48, 'dept-front'),
  ('pos-hr',        'HRS',    'HR Specialist',      'SG-2', 40, 'dept-hr'),
  ('pos-hrhead',    'HRH',    'HR Manager',         'SG-4', 40, 'dept-hr'),
  ('pos-accountant','ACC',    'Payroll Accountant', 'SG-2', 40, 'dept-finance');

INSERT IGNORE INTO salary_grades (grade_id, code, name, min_salary, max_salary) VALUES
  (UUID(), 'SG-1', 'Entry / rank and file', 15000, 20000),
  (UUID(), 'SG-2', 'Skilled / specialist',  20000, 28000),
  (UUID(), 'SG-3', 'Supervisor',            28000, 40000),
  (UUID(), 'SG-4', 'Manager',               40000, 60000);

-- ---------------------------------------------------------------------
-- Staff accounts  (atiera_db)
-- ---------------------------------------------------------------------

INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at) VALUES
  ('user-admin',       'demo.admin',       'admin@demo.atiera.test',       @pw, 1, 1, NOW(), NOW()),
  ('user-manager',     'demo.manager',     'manager@demo.atiera.test',     @pw, 1, 1, NOW(), NOW()),
  ('user-recruiter',   'demo.recruiter',   'recruiter@demo.atiera.test',   @pw, 1, 1, NOW(), NOW()),
  ('user-interviewer', 'demo.interviewer', 'interviewer@demo.atiera.test', @pw, 1, 1, NOW(), NOW()),
  ('user-employee',    'demo.employee',    'employee@demo.atiera.test',    @pw, 1, 1, NOW(), NOW()),
  ('user-trainer',     'demo.trainer',     'trainer@demo.atiera.test',     @pw, 1, 1, NOW(), NOW()),
  ('user-hr3admin',    'demo.hr3admin',    'hr3admin@demo.atiera.test',    @pw, 1, 1, NOW(), NOW()),
  ('user-payroll',     'demo.payroll',     'payroll@demo.atiera.test',     @pw, 1, 1, NOW(), NOW()),
  ('user-finance',     'demo.finance',     'finance@demo.atiera.test',     @pw, 1, 1, NOW(), NOW());

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('user-admin',       'Hana',    'Admin',       'Asia/Manila', 'en'),
  ('user-manager',     'Marco',   'Manager',     'Asia/Manila', 'en'),
  ('user-recruiter',   'Rina',    'Recruiter',   'Asia/Manila', 'en'),
  ('user-interviewer', 'Ivan',    'Interviewer', 'Asia/Manila', 'en'),
  ('user-employee',    'Ella',    'Employee',    'Asia/Manila', 'en'),
  ('user-trainer',     'Tess',    'Trainer',     'Asia/Manila', 'en'),
  ('user-hr3admin',    'Hector',  'Timekeeper',  'Asia/Manila', 'en'),
  ('user-payroll',     'Paolo',   'Payroll',     'Asia/Manila', 'en'),
  ('user-finance',     'Fiona',   'Finance',     'Asia/Manila', 'en');

-- Each seeded user gets their role plus Employee (self-service).
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT d.user_id, r.role_id
  FROM (SELECT 'user-admin' user_id, 'Admin' role UNION ALL
        SELECT 'user-manager', 'Manager' UNION ALL
        SELECT 'user-recruiter', 'Recruiter' UNION ALL
        SELECT 'user-interviewer', 'Interviewer' UNION ALL
        SELECT 'user-trainer', 'Training Officer' UNION ALL
        SELECT 'user-hr3admin', 'HR3 Admin' UNION ALL
        SELECT 'user-payroll', 'Payroll Officer' UNION ALL
        SELECT 'user-finance', 'Finance' UNION ALL
        SELECT 'user-admin', 'Employee' UNION ALL
        SELECT 'user-manager', 'Employee' UNION ALL
        SELECT 'user-recruiter', 'Employee' UNION ALL
        SELECT 'user-interviewer', 'Employee' UNION ALL
        SELECT 'user-employee', 'Employee' UNION ALL
        SELECT 'user-trainer', 'Employee' UNION ALL
        SELECT 'user-hr3admin', 'Employee' UNION ALL
        SELECT 'user-payroll', 'Employee' UNION ALL
        SELECT 'user-finance', 'Employee') d
  JOIN roles r ON r.name = d.role;

-- ---------------------------------------------------------------------
-- Employee records linked to the accounts  (atiera_db)
-- ---------------------------------------------------------------------

INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date,
                              department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT e.employee_id, e.code, e.first_name, e.last_name, e.gender, e.email, '09170000000', e.hire_date, e.dept, e.pos,
       (SELECT contract_type_id FROM contract_types WHERE name = e.contract LIMIT 1), 1, 'PHP', e.salary, e.user_id
  FROM (SELECT 'emp-admin' employee_id, 'EMP-001' code, 'Hana' first_name, 'Admin' last_name, 'Female' gender,
               'admin@demo.atiera.test' email, '2024-01-15' hire_date, 'dept-hr' dept, 'pos-hrhead' pos, 'Regular' contract, 55000 salary, 'user-admin' user_id
        UNION ALL SELECT 'emp-manager', 'EMP-002', 'Marco', 'Manager', 'Male', 'manager@demo.atiera.test', '2024-03-01', 'dept-kitchen', 'pos-souschef', 'Regular', 38000, 'user-manager'
        UNION ALL SELECT 'emp-recruiter', 'EMP-003', 'Rina', 'Recruiter', 'Female', 'recruiter@demo.atiera.test', '2024-06-01', 'dept-hr', 'pos-hr', 'Regular', 26000, 'user-recruiter'
        UNION ALL SELECT 'emp-interviewer', 'EMP-004', 'Ivan', 'Interviewer', 'Male', 'interviewer@demo.atiera.test', '2025-01-10', 'dept-kitchen', 'pos-commis', 'Regular', 19000, 'user-interviewer'
        UNION ALL SELECT 'emp-employee', 'EMP-005', 'Ella', 'Employee', 'Female', 'employee@demo.atiera.test', '2026-09-01', 'dept-kitchen', 'pos-steward', 'Probationary', 16500, 'user-employee'
        UNION ALL SELECT 'emp-trainer', 'EMP-006', 'Tess', 'Trainer', 'Female', 'trainer@demo.atiera.test', '2024-08-01', 'dept-hr', 'pos-hr', 'Regular', 25000, 'user-trainer'
        UNION ALL SELECT 'emp-hr3admin', 'EMP-007', 'Hector', 'Timekeeper', 'Male', 'hr3admin@demo.atiera.test', '2024-08-01', 'dept-hr', 'pos-hr', 'Regular', 24000, 'user-hr3admin'
        UNION ALL SELECT 'emp-payroll', 'EMP-008', 'Paolo', 'Payroll', 'Male', 'payroll@demo.atiera.test', '2024-08-01', 'dept-finance', 'pos-accountant', 'Regular', 27000, 'user-payroll'
        UNION ALL SELECT 'emp-finance', 'EMP-009', 'Fiona', 'Finance', 'Female', 'finance@demo.atiera.test', '2024-08-01', 'dept-finance', 'pos-accountant', 'Regular', 28000, 'user-finance') e;

INSERT IGNORE INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES
  ('emp-employee', '34-1234567-8', '12-345678901-2', '1234-5678-9012', '123-456-789-000');

-- The probation employee: onboarding checklist and probation reviews.
INSERT IGNORE INTO onboarding_tasks (task_id, employee_id, template_id, title, owner_area, action_url, due_date, completed_at)
SELECT CONCAT('task-', t.sort_order), 'emp-employee', t.template_id, t.title, t.owner_area, t.action_url,
       DATE_ADD('2026-09-01', INTERVAL t.days_after_hire DAY), IF(t.sort_order <= 40, '2026-09-02 09:00:00', NULL)
  FROM onboarding_templates t WHERE t.department_id = '';

INSERT IGNORE INTO probation_reviews (review_id, employee_id, review_month, due_date) VALUES
  ('prob-3', 'emp-employee', 3, '2026-12-01'),
  ('prob-5', 'emp-employee', 5, '2027-02-01');

INSERT IGNORE INTO employee_job_history (history_id, employee_id, change_type, to_department_id, to_position_id, to_salary, effective_date, remarks)
VALUES ('hist-1', 'emp-employee', 'Hire', 'dept-kitchen', 'pos-steward', 16500, '2026-09-01', 'New hire');

-- ---------------------------------------------------------------------
-- HR1: an approved requisition and a published job posting
-- ---------------------------------------------------------------------
INSERT IGNORE INTO job_requisitions (requisition_id, department_id, position_id, contract_type_id, slots, reason, salary_min, salary_max,
                                     needed_by, justification, status, requested_by, approved_by, approved_at)
SELECT 'req-commis', 'dept-kitchen', 'pos-commis', contract_type_id, 2, 'New', 16000, 19000,
       DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Holiday season banquet volume needs two more line cooks.', 'Approved',
       'user-manager', 'user-admin', NOW()
  FROM contract_types WHERE name = 'Probationary' LIMIT 1;

INSERT IGNORE INTO job_postings (posting_id, requisition_id, title, description, qualifications, screening_questions, location,
                                 show_salary, opens_at, closes_at, status, created_by)
VALUES ('post-commis', 'req-commis', 'Commis Cook',
        'Prepare ingredients and cook dishes for our restaurant and banquet events under the Sous Chef. Keep your station clean and follow food safety standards.',
        '- At least 6 months kitchen experience\n- Valid health card (or willing to get one)\n- Can work night and weekend shifts',
        '[{"q":"Do you have at least 6 months of kitchen experience?","type":"yesno","knockout":"Yes"},{"q":"Can you work night and weekend shifts?","type":"yesno","knockout":"Yes"},{"q":"Expected monthly salary (PHP)","type":"text","knockout":null}]',
        'Main kitchen', 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Published', 'user-recruiter');

-- Careers applicant account (already verified).
INSERT IGNORE INTO applicants (applicant_id, email, password_hash, email_verified_at, first_name, last_name, phone, gender, consent_accepted_at)
VALUES ('applicant-1', 'applicant@demo.atiera.test', @pw, NOW(), 'Andre', 'Applicant', '09171112222', 'Male', NOW());

-- ---------------------------------------------------------------------
-- HR2: competencies for a position, a course with a quiz, a training session, succession
-- ---------------------------------------------------------------------
INSERT IGNORE INTO position_competencies (position_id, competency_id, required_level)
SELECT 'pos-commis', competency_id, CASE name WHEN 'Food Safety and Hygiene' THEN 4 ELSE 3 END
  FROM competencies WHERE name IN ('Food Safety and Hygiene', 'Teamwork', 'Guest Service');

INSERT IGNORE INTO courses (course_id, title, description, category, is_mandatory, passing_score, status, created_by) VALUES
  ('course-food', 'Food Safety Basics', 'Safe food handling, storage temperatures and personal hygiene for all kitchen and service staff.', 'Food safety', 1, 70, 'Published', 'user-trainer'),
  ('course-guest', 'Guest Service Excellence', 'Greeting, listening and service recovery for guest-facing staff.', 'Service', 0, 70, 'Published', 'user-trainer');

INSERT IGNORE INTO course_lessons (lesson_id, course_id, title, content, sort_order) VALUES
  ('lesson-1', 'course-food', 'The danger zone', 'Bacteria grow fastest between 5°C and 60°C. Keep cold food at 5°C or below and hot food at 60°C or above. Never leave food in the danger zone for more than 2 hours.', 1),
  ('lesson-2', 'course-food', 'Hand washing', 'Wash hands for at least 20 seconds with soap and warm water: before handling food, after touching raw meat, after using the restroom, and after handling waste.', 2),
  ('lesson-3', 'course-guest', 'The LAST method', 'Listen, Apologize, Solve, Thank. Use it whenever a guest has a complaint.', 1);

INSERT IGNORE INTO course_questions (question_id, course_id, question, choices, correct_index, sort_order) VALUES
  ('q-1', 'course-food', 'What is the temperature danger zone?', '["0°C to 20°C","5°C to 60°C","60°C to 100°C"]', 1, 1),
  ('q-2', 'course-food', 'How long should you wash your hands?', '["5 seconds","At least 20 seconds","1 minute only after breaks"]', 1, 2),
  ('q-3', 'course-food', 'Maximum time food may stay in the danger zone?', '["2 hours","6 hours","Overnight"]', 0, 3),
  ('q-4', 'course-guest', 'What does the A in LAST stand for?', '["Ask","Apologize","Agree"]', 1, 1);

INSERT IGNORE INTO training_sessions (session_id, title, description, trainer, location, starts_at, ends_at, capacity, status, created_by)
VALUES ('session-fire', 'Fire Safety Drill', 'Evacuation routes, fire extinguisher use and kitchen fire response.', 'Tess Trainer', 'Function Room B',
        CONCAT(DATE_ADD(CURDATE(), INTERVAL 7 DAY), ' 14:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 7 DAY), ' 16:00:00'), 20, 'Scheduled', 'user-trainer');
INSERT IGNORE INTO training_participants (session_id, employee_id) VALUES
  ('session-fire', 'emp-employee'), ('session-fire', 'emp-interviewer');

INSERT IGNORE INTO succession_plans (plan_id, position_id, incumbent_employee_id, risk, notes)
VALUES ('plan-sous', 'pos-souschef', 'emp-manager', 'Medium', 'Sous Chef is the only kitchen supervisor on night shifts.');
INSERT IGNORE INTO succession_candidates (plan_id, employee_id, readiness, development_plan)
VALUES ('plan-sous', 'emp-interviewer', '1-2 years', 'Shift lead on weekends; complete Coaching Others training.');

-- ---------------------------------------------------------------------
-- HR4: benefit plans
-- ---------------------------------------------------------------------
INSERT IGNORE INTO benefit_plans (plan_id, name, provider, type, coverage, employee_share, employer_share) VALUES
  ('plan-hmo',  'Core HMO Plan',        'Sample HMO Provider', 'HMO',       'Outpatient, inpatient up to PHP 150,000 per illness, annual check-up.', 500, 1500),
  ('plan-life', 'Group Life Insurance', 'Sample Insurer',      'Insurance', 'PHP 300,000 life coverage.', 0, 200);

-- ---------------------------------------------------------------------
-- HR3 data for payroll testing: Nov 1-15, 2026 (atiera_db)
-- ---------------------------------------------------------------------

INSERT IGNORE INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight)
VALUES ('shift-night', 'NIGHT', 'Night', '22:00:00', '06:00:00', 60, 1),
       ('shift-day',   'DAY',   'Day',   '08:00:00', '17:00:00', 60, 0);

INSERT IGNORE INTO employee_schedules (schedule_id, employee_id, shift_id, work_date, status, created_at) VALUES
  ('sched-1', 'emp-employee', 'shift-day',   '2026-11-01', 'Scheduled', NOW()),
  ('sched-2', 'emp-employee', 'shift-night', '2026-11-07', 'Scheduled', NOW());

-- Nov 1 (a holiday in the Philippines) day shift, and a night shift for night differential.
INSERT IGNORE INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_out, hours_worked, remarks, created_at) VALUES
  ('att-1', 'sched-1', 'user-employee', '2026-11-01 08:00:00', '2026-11-01 17:00:00', 8, 'Holiday shift', NOW()),
  ('att-2', 'sched-2', 'user-employee', '2026-11-07 22:00:00', '2026-11-08 06:00:00', 7, 'Night shift', NOW());

INSERT IGNORE INTO timesheet (timesheet_id, user_id, period_start, period_end, total_hours, break_hours, overtime_hours, undertime_hours, late_minutes, status, remarks, created_at)
VALUES ('ts-employee', 'user-employee', '2026-11-01', '2026-11-15', 80, 10, 4, 1, 25, 'Approved', 'Approved timesheet', NOW()),
       ('ts-interviewer', 'user-interviewer', '2026-11-01', '2026-11-15', 88, 11, 6, 0, 0, 'Approved', 'Approved timesheet', NOW());

-- One approved unpaid leave day.
INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, created_at)
SELECT 'emp-employee', leave_type_id, '2026-11-12', '2026-11-12', 1, 'Approved', 'Unpaid leave', NOW()
  FROM leave_types WHERE leave_name = 'Leave Without Pay'
   AND NOT EXISTS (SELECT 1 FROM leave_requests WHERE employee_id = 'emp-employee' AND start_date = '2026-11-12')
 LIMIT 1;

-- Leave balances for the seeded employees.
INSERT INTO employee_leave_balance (employee_id, leave_type_id, total_days, used_days, created_at, updated_at)
SELECT e.employee_id, lt.leave_type_id, COALESCE(lt.max_days_per_year, 0), 0, NOW(), NOW()
  FROM employees e
  JOIN leave_types lt ON lt.gender = 'Both' OR lt.gender = e.gender
 WHERE e.employee_id LIKE 'emp-%'
   AND NOT EXISTS (SELECT 1 FROM employee_leave_balance b WHERE b.employee_id = e.employee_id AND b.leave_type_id = lt.leave_type_id);

-- Done. Sign in at http://localhost/AtieraHotelAndRestaurant/ as demo.admin / Demo@12345.
