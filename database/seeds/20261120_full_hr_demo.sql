-- =====================================================================
-- OPTIONAL demo accounts and sample data for testing the full HR flow.
-- Run AFTER database/migrations/20261120_full_hr_modules.sql.
-- Safe to run more than once. Remove everything with
--   database/seeds/20261120_full_hr_demo_remove.sql
--
-- Every demo staff password:  Demo@12345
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
-- Departments, positions, salary grades  (hr3_employeedbhr3)
-- ---------------------------------------------------------------------
USE hr3_employeedbhr3;

INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('demo-dept-kitchen', 'DEMO-KIT', 'Kitchen (Demo)',         'Demo department for testing'),
  ('demo-dept-front',   'DEMO-FRO', 'Front Office (Demo)',    'Demo department for testing'),
  ('demo-dept-hr',      'DEMO-HR',  'Human Resources (Demo)', 'Demo department for testing'),
  ('demo-dept-finance', 'DEMO-FIN', 'Finance (Demo)',         'Demo department for testing');

INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('demo-pos-commis',    'DEMO-COMMIS', 'Commis Cook',        'SG-1', 48, 'demo-dept-kitchen'),
  ('demo-pos-souschef',  'DEMO-SOUS',   'Sous Chef',          'SG-3', 48, 'demo-dept-kitchen'),
  ('demo-pos-steward',   'DEMO-STEW',   'Kitchen Steward',    'SG-1', 48, 'demo-dept-kitchen'),
  ('demo-pos-frontdesk', 'DEMO-FDA',    'Front Desk Agent',   'SG-1', 48, 'demo-dept-front'),
  ('demo-pos-hr',        'DEMO-HRS',    'HR Specialist',      'SG-2', 40, 'demo-dept-hr'),
  ('demo-pos-hrhead',    'DEMO-HRH',    'HR Manager',         'SG-4', 40, 'demo-dept-hr'),
  ('demo-pos-accountant','DEMO-ACC',    'Payroll Accountant', 'SG-2', 40, 'demo-dept-finance');

INSERT IGNORE INTO salary_grades (grade_id, code, name, min_salary, max_salary) VALUES
  (UUID(), 'SG-1', 'Entry / rank and file', 15000, 20000),
  (UUID(), 'SG-2', 'Skilled / specialist',  20000, 28000),
  (UUID(), 'SG-3', 'Supervisor',            28000, 40000),
  (UUID(), 'SG-4', 'Manager',               40000, 60000);

-- ---------------------------------------------------------------------
-- Staff accounts  (hr3_maindbhr3)
-- ---------------------------------------------------------------------
USE hr3_maindbhr3;

INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at) VALUES
  ('demo-user-admin',       'demo.admin',       'admin@demo.atiera.test',       @pw, 1, 1, NOW(), NOW()),
  ('demo-user-manager',     'demo.manager',     'manager@demo.atiera.test',     @pw, 1, 1, NOW(), NOW()),
  ('demo-user-recruiter',   'demo.recruiter',   'recruiter@demo.atiera.test',   @pw, 1, 1, NOW(), NOW()),
  ('demo-user-interviewer', 'demo.interviewer', 'interviewer@demo.atiera.test', @pw, 1, 1, NOW(), NOW()),
  ('demo-user-employee',    'demo.employee',    'employee@demo.atiera.test',    @pw, 1, 1, NOW(), NOW()),
  ('demo-user-trainer',     'demo.trainer',     'trainer@demo.atiera.test',     @pw, 1, 1, NOW(), NOW()),
  ('demo-user-hr3admin',    'demo.hr3admin',    'hr3admin@demo.atiera.test',    @pw, 1, 1, NOW(), NOW()),
  ('demo-user-payroll',     'demo.payroll',     'payroll@demo.atiera.test',     @pw, 1, 1, NOW(), NOW()),
  ('demo-user-finance',     'demo.finance',     'finance@demo.atiera.test',     @pw, 1, 1, NOW(), NOW());

INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('demo-user-admin',       'Hana',    'Admin (Demo)',       'Asia/Manila', 'en'),
  ('demo-user-manager',     'Marco',   'Manager (Demo)',     'Asia/Manila', 'en'),
  ('demo-user-recruiter',   'Rina',    'Recruiter (Demo)',   'Asia/Manila', 'en'),
  ('demo-user-interviewer', 'Ivan',    'Interviewer (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-employee',    'Ella',    'Employee (Demo)',    'Asia/Manila', 'en'),
  ('demo-user-trainer',     'Tess',    'Trainer (Demo)',     'Asia/Manila', 'en'),
  ('demo-user-hr3admin',    'Hector',  'Timekeeper (Demo)',  'Asia/Manila', 'en'),
  ('demo-user-payroll',     'Paolo',   'Payroll (Demo)',     'Asia/Manila', 'en'),
  ('demo-user-finance',     'Fiona',   'Finance (Demo)',     'Asia/Manila', 'en');

-- Each demo user gets their role plus Employee (self-service).
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT d.user_id, r.role_id
  FROM (SELECT 'demo-user-admin' user_id, 'Admin' role UNION ALL
        SELECT 'demo-user-manager', 'Manager' UNION ALL
        SELECT 'demo-user-recruiter', 'Recruiter' UNION ALL
        SELECT 'demo-user-interviewer', 'Interviewer' UNION ALL
        SELECT 'demo-user-trainer', 'Training Officer' UNION ALL
        SELECT 'demo-user-hr3admin', 'HR3 Admin' UNION ALL
        SELECT 'demo-user-payroll', 'Payroll Officer' UNION ALL
        SELECT 'demo-user-finance', 'Finance' UNION ALL
        SELECT 'demo-user-admin', 'Employee' UNION ALL
        SELECT 'demo-user-manager', 'Employee' UNION ALL
        SELECT 'demo-user-recruiter', 'Employee' UNION ALL
        SELECT 'demo-user-interviewer', 'Employee' UNION ALL
        SELECT 'demo-user-employee', 'Employee' UNION ALL
        SELECT 'demo-user-trainer', 'Employee' UNION ALL
        SELECT 'demo-user-hr3admin', 'Employee' UNION ALL
        SELECT 'demo-user-payroll', 'Employee' UNION ALL
        SELECT 'demo-user-finance', 'Employee') d
  JOIN roles r ON r.name = d.role;

-- ---------------------------------------------------------------------
-- Employee records linked to the accounts  (hr3_employeedbhr3)
-- ---------------------------------------------------------------------
USE hr3_employeedbhr3;

INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date,
                              department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT e.employee_id, e.code, e.first_name, e.last_name, e.gender, e.email, '09170000000', e.hire_date, e.dept, e.pos,
       (SELECT contract_type_id FROM contract_types WHERE name = e.contract LIMIT 1), 1, 'PHP', e.salary, e.user_id
  FROM (SELECT 'demo-emp-admin' employee_id, 'DEMO-001' code, 'Hana' first_name, 'Admin (Demo)' last_name, 'Female' gender,
               'admin@demo.atiera.test' email, '2024-01-15' hire_date, 'demo-dept-hr' dept, 'demo-pos-hrhead' pos, 'Regular' contract, 55000 salary, 'demo-user-admin' user_id
        UNION ALL SELECT 'demo-emp-manager', 'DEMO-002', 'Marco', 'Manager (Demo)', 'Male', 'manager@demo.atiera.test', '2024-03-01', 'demo-dept-kitchen', 'demo-pos-souschef', 'Regular', 38000, 'demo-user-manager'
        UNION ALL SELECT 'demo-emp-recruiter', 'DEMO-003', 'Rina', 'Recruiter (Demo)', 'Female', 'recruiter@demo.atiera.test', '2024-06-01', 'demo-dept-hr', 'demo-pos-hr', 'Regular', 26000, 'demo-user-recruiter'
        UNION ALL SELECT 'demo-emp-interviewer', 'DEMO-004', 'Ivan', 'Interviewer (Demo)', 'Male', 'interviewer@demo.atiera.test', '2025-01-10', 'demo-dept-kitchen', 'demo-pos-commis', 'Regular', 19000, 'demo-user-interviewer'
        UNION ALL SELECT 'demo-emp-employee', 'DEMO-005', 'Ella', 'Employee (Demo)', 'Female', 'employee@demo.atiera.test', '2026-09-01', 'demo-dept-kitchen', 'demo-pos-steward', 'Probationary', 16500, 'demo-user-employee'
        UNION ALL SELECT 'demo-emp-trainer', 'DEMO-006', 'Tess', 'Trainer (Demo)', 'Female', 'trainer@demo.atiera.test', '2024-08-01', 'demo-dept-hr', 'demo-pos-hr', 'Regular', 25000, 'demo-user-trainer'
        UNION ALL SELECT 'demo-emp-hr3admin', 'DEMO-007', 'Hector', 'Timekeeper (Demo)', 'Male', 'hr3admin@demo.atiera.test', '2024-08-01', 'demo-dept-hr', 'demo-pos-hr', 'Regular', 24000, 'demo-user-hr3admin'
        UNION ALL SELECT 'demo-emp-payroll', 'DEMO-008', 'Paolo', 'Payroll (Demo)', 'Male', 'payroll@demo.atiera.test', '2024-08-01', 'demo-dept-finance', 'demo-pos-accountant', 'Regular', 27000, 'demo-user-payroll'
        UNION ALL SELECT 'demo-emp-finance', 'DEMO-009', 'Fiona', 'Finance (Demo)', 'Female', 'finance@demo.atiera.test', '2024-08-01', 'demo-dept-finance', 'demo-pos-accountant', 'Regular', 28000, 'demo-user-finance') e;

INSERT IGNORE INTO employee_government_ids (employee_id, sss_no, philhealth_no, pagibig_no, tin) VALUES
  ('demo-emp-employee', '34-1234567-8', '12-345678901-2', '1234-5678-9012', '123-456-789-000');

-- The probation employee: onboarding checklist and probation reviews.
INSERT IGNORE INTO onboarding_tasks (task_id, employee_id, template_id, title, owner_area, action_url, due_date, completed_at)
SELECT CONCAT('demo-task-', t.sort_order), 'demo-emp-employee', t.template_id, t.title, t.owner_area, t.action_url,
       DATE_ADD('2026-09-01', INTERVAL t.days_after_hire DAY), IF(t.sort_order <= 40, '2026-09-02 09:00:00', NULL)
  FROM onboarding_templates t WHERE t.department_id = '';

INSERT IGNORE INTO probation_reviews (review_id, employee_id, review_month, due_date) VALUES
  ('demo-prob-3', 'demo-emp-employee', 3, '2026-12-01'),
  ('demo-prob-5', 'demo-emp-employee', 5, '2027-02-01');

INSERT IGNORE INTO employee_job_history (history_id, employee_id, change_type, to_department_id, to_position_id, to_salary, effective_date, remarks)
VALUES ('demo-hist-1', 'demo-emp-employee', 'Hire', 'demo-dept-kitchen', 'demo-pos-steward', 16500, '2026-09-01', 'Demo hire');

-- ---------------------------------------------------------------------
-- HR1: an approved requisition and a published job posting
-- ---------------------------------------------------------------------
INSERT IGNORE INTO job_requisitions (requisition_id, department_id, position_id, contract_type_id, slots, reason, salary_min, salary_max,
                                     needed_by, justification, status, requested_by, approved_by, approved_at)
SELECT 'demo-req-commis', 'demo-dept-kitchen', 'demo-pos-commis', contract_type_id, 2, 'New', 16000, 19000,
       DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Holiday season banquet volume needs two more line cooks.', 'Approved',
       'demo-user-manager', 'demo-user-admin', NOW()
  FROM contract_types WHERE name = 'Probationary' LIMIT 1;

INSERT IGNORE INTO job_postings (posting_id, requisition_id, title, description, qualifications, screening_questions, location,
                                 show_salary, opens_at, closes_at, status, created_by)
VALUES ('demo-post-commis', 'demo-req-commis', 'Commis Cook',
        'Prepare ingredients and cook dishes for our restaurant and banquet events under the Sous Chef. Keep your station clean and follow food safety standards.',
        '- At least 6 months kitchen experience\n- Valid health card (or willing to get one)\n- Can work night and weekend shifts',
        '[{"q":"Do you have at least 6 months of kitchen experience?","type":"yesno","knockout":"Yes"},{"q":"Can you work night and weekend shifts?","type":"yesno","knockout":"Yes"},{"q":"Expected monthly salary (PHP)","type":"text","knockout":null}]',
        'Main kitchen', 1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 30 DAY), 'Published', 'demo-user-recruiter');

-- Careers applicant account (already verified).
INSERT IGNORE INTO applicants (applicant_id, email, password_hash, email_verified_at, first_name, last_name, phone, gender, consent_accepted_at)
VALUES ('demo-applicant-1', 'applicant@demo.atiera.test', @pw, NOW(), 'Andre', 'Applicant (Demo)', '09171112222', 'Male', NOW());

-- ---------------------------------------------------------------------
-- HR2: competencies for a position, a course with a quiz, a training session, succession
-- ---------------------------------------------------------------------
INSERT IGNORE INTO position_competencies (position_id, competency_id, required_level)
SELECT 'demo-pos-commis', competency_id, CASE name WHEN 'Food Safety and Hygiene' THEN 4 ELSE 3 END
  FROM competencies WHERE name IN ('Food Safety and Hygiene', 'Teamwork', 'Guest Service');

INSERT IGNORE INTO courses (course_id, title, description, category, is_mandatory, passing_score, status, created_by) VALUES
  ('demo-course-food', 'Food Safety Basics', 'Safe food handling, storage temperatures and personal hygiene for all kitchen and service staff.', 'Food safety', 1, 70, 'Published', 'demo-user-trainer'),
  ('demo-course-guest', 'Guest Service Excellence', 'Greeting, listening and service recovery for guest-facing staff.', 'Service', 0, 70, 'Published', 'demo-user-trainer');

INSERT IGNORE INTO course_lessons (lesson_id, course_id, title, content, sort_order) VALUES
  ('demo-lesson-1', 'demo-course-food', 'The danger zone', 'Bacteria grow fastest between 5°C and 60°C. Keep cold food at 5°C or below and hot food at 60°C or above. Never leave food in the danger zone for more than 2 hours.', 1),
  ('demo-lesson-2', 'demo-course-food', 'Hand washing', 'Wash hands for at least 20 seconds with soap and warm water: before handling food, after touching raw meat, after using the restroom, and after handling waste.', 2),
  ('demo-lesson-3', 'demo-course-guest', 'The LAST method', 'Listen, Apologize, Solve, Thank. Use it whenever a guest has a complaint.', 1);

INSERT IGNORE INTO course_questions (question_id, course_id, question, choices, correct_index, sort_order) VALUES
  ('demo-q-1', 'demo-course-food', 'What is the temperature danger zone?', '["0°C to 20°C","5°C to 60°C","60°C to 100°C"]', 1, 1),
  ('demo-q-2', 'demo-course-food', 'How long should you wash your hands?', '["5 seconds","At least 20 seconds","1 minute only after breaks"]', 1, 2),
  ('demo-q-3', 'demo-course-food', 'Maximum time food may stay in the danger zone?', '["2 hours","6 hours","Overnight"]', 0, 3),
  ('demo-q-4', 'demo-course-guest', 'What does the A in LAST stand for?', '["Ask","Apologize","Agree"]', 1, 1);

INSERT IGNORE INTO training_sessions (session_id, title, description, trainer, location, starts_at, ends_at, capacity, status, created_by)
VALUES ('demo-session-fire', 'Fire Safety Drill', 'Evacuation routes, fire extinguisher use and kitchen fire response.', 'Tess Trainer', 'Function Room B',
        CONCAT(DATE_ADD(CURDATE(), INTERVAL 7 DAY), ' 14:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 7 DAY), ' 16:00:00'), 20, 'Scheduled', 'demo-user-trainer');
INSERT IGNORE INTO training_participants (session_id, employee_id) VALUES
  ('demo-session-fire', 'demo-emp-employee'), ('demo-session-fire', 'demo-emp-interviewer');

INSERT IGNORE INTO succession_plans (plan_id, position_id, incumbent_employee_id, risk, notes)
VALUES ('demo-plan-sous', 'demo-pos-souschef', 'demo-emp-manager', 'Medium', 'Sous Chef is the only kitchen supervisor on night shifts.');
INSERT IGNORE INTO succession_candidates (plan_id, employee_id, readiness, development_plan)
VALUES ('demo-plan-sous', 'demo-emp-interviewer', '1-2 years', 'Shift lead on weekends; complete Coaching Others training.');

-- ---------------------------------------------------------------------
-- HR4: benefit plans
-- ---------------------------------------------------------------------
INSERT IGNORE INTO benefit_plans (plan_id, name, provider, type, coverage, employee_share, employer_share) VALUES
  ('demo-plan-hmo',  'Core HMO Plan',        'Sample HMO Provider', 'HMO',       'Outpatient, inpatient up to PHP 150,000 per illness, annual check-up.', 500, 1500),
  ('demo-plan-life', 'Group Life Insurance', 'Sample Insurer',      'Insurance', 'PHP 300,000 life coverage.', 0, 200);

-- ---------------------------------------------------------------------
-- HR3 data for payroll testing: Nov 1-15, 2026 (hr3_maindbhr3)
-- ---------------------------------------------------------------------
USE hr3_maindbhr3;

INSERT IGNORE INTO shifts (shift_id, shift_code, name, start_time, end_time, break_minutes, is_overnight)
VALUES ('demo-shift-night', 'DEMO-NIGHT', 'Night (Demo)', '22:00:00', '06:00:00', 60, 1),
       ('demo-shift-day',   'DEMO-DAY',   'Day (Demo)',   '08:00:00', '17:00:00', 60, 0);

INSERT IGNORE INTO employee_schedules (schedule_id, employee_id, shift_id, work_date, status, created_at) VALUES
  ('demo-sched-1', 'demo-emp-employee', 'demo-shift-day',   '2026-11-01', 'Scheduled', NOW()),
  ('demo-sched-2', 'demo-emp-employee', 'demo-shift-night', '2026-11-07', 'Scheduled', NOW());

-- Nov 1 (a holiday in the Philippines) day shift, and a night shift for night differential.
INSERT IGNORE INTO attendance (attendance_id, schedule_id, user_id, clock_in, clock_out, hours_worked, remarks, created_at) VALUES
  ('demo-att-1', 'demo-sched-1', 'demo-user-employee', '2026-11-01 08:00:00', '2026-11-01 17:00:00', 8, 'Demo holiday shift', NOW()),
  ('demo-att-2', 'demo-sched-2', 'demo-user-employee', '2026-11-07 22:00:00', '2026-11-08 06:00:00', 7, 'Demo night shift', NOW());

INSERT IGNORE INTO timesheet (timesheet_id, user_id, period_start, period_end, total_hours, break_hours, overtime_hours, undertime_hours, late_minutes, status, remarks, created_at)
VALUES ('demo-ts-employee', 'demo-user-employee', '2026-11-01', '2026-11-15', 80, 10, 4, 1, 25, 'Approved', 'Demo approved timesheet', NOW()),
       ('demo-ts-interviewer', 'demo-user-interviewer', '2026-11-01', '2026-11-15', 88, 11, 6, 0, 0, 'Approved', 'Demo approved timesheet', NOW());

-- One approved unpaid leave day.
INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, created_at)
SELECT 'demo-emp-employee', leave_type_id, '2026-11-12', '2026-11-12', 1, 'Approved', 'Demo unpaid leave', NOW()
  FROM leave_types WHERE leave_name = 'Leave Without Pay'
   AND NOT EXISTS (SELECT 1 FROM leave_requests WHERE employee_id = 'demo-emp-employee' AND start_date = '2026-11-12')
 LIMIT 1;

-- Leave balances for the demo employees.
INSERT INTO employee_leave_balance (employee_id, leave_type_id, total_days, used_days, created_at, updated_at)
SELECT e.employee_id, lt.leave_type_id, COALESCE(lt.max_days_per_year, 0), 0, NOW(), NOW()
  FROM hr3_employeedbhr3.employees e
  JOIN leave_types lt ON lt.gender = 'Both' OR lt.gender = e.gender
 WHERE e.employee_id LIKE 'demo-emp-%'
   AND NOT EXISTS (SELECT 1 FROM employee_leave_balance b WHERE b.employee_id = e.employee_id AND b.leave_type_id = lt.leave_type_id);

-- Done. Sign in at http://localhost/AtieraHotelAndRestaurant/ as demo.admin / Demo@12345.
