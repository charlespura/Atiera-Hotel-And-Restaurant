-- =====================================================================
-- ATIERA full HR: RBAC + HR1 (hiring) + HR2 (development) + HR4 (pay/HCM)
--
-- Target: MariaDB 10.4+ (XAMPP). Safe to run more than once.
-- BACK UP BOTH DATABASES FIRST.
--
-- phpMyAdmin: open the Import tab WITHOUT selecting a database, choose this file, Go.
-- Terminal:   mysql -u root < database/migrations/20261120_full_hr_modules.sql
--
-- Part 1 writes to hr3_maindbhr3 (roles, permissions, SSO).
-- Parts 2-4 write to hr3_employeedbhr3 (same database as employees,
-- departments and positions, so foreign keys and the hire transaction work).
--
-- Optional demo accounts and sample data: database/seeds/20261120_full_hr_demo.sql
-- =====================================================================
SET NAMES utf8mb4;

-- =====================================================================
-- PART 1. RBAC AND SSO  (hr3_maindbhr3)
-- =====================================================================
USE hr3_maindbhr3;

ALTER TABLE permissions
  ADD COLUMN IF NOT EXISTS module varchar(16) NOT NULL DEFAULT 'SYS' AFTER name;

ALTER TABLE role_permissions
  ADD COLUMN IF NOT EXISTS scope enum('own','department','all') NOT NULL DEFAULT 'own';

-- New roles. Admin, Manager and Employee keep their names: old HR3 pages check them.
INSERT IGNORE INTO roles (role_id, name, description) VALUES
  (UUID(), 'Super Admin',      'Manages roles, permissions and system settings'),
  (UUID(), 'Recruiter',        'HR1: job postings, applicants, interviews, offers and hire'),
  (UUID(), 'Interviewer',      'HR1: interviews assigned to them'),
  (UUID(), 'Training Officer', 'HR2: competencies, courses, training and succession'),
  (UUID(), 'HR3 Admin',        'HR3: attendance, schedules, timesheets and leave'),
  (UUID(), 'Payroll Officer',  'HR4: payroll runs, payslips and salary data'),
  (UUID(), 'Finance',          'Approves and pays claims, releases payroll');

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'recruitment.requisition.create', 'HR1', 'Request headcount'),
  (UUID(), 'recruitment.requisition.approve','HR1', 'Approve headcount requests'),
  (UUID(), 'recruitment.job.manage',         'HR1', 'Create, publish and close job postings'),
  (UUID(), 'recruitment.application.view',   'HR1', 'View applications'),
  (UUID(), 'recruitment.application.move',   'HR1', 'Shortlist, reject or move applications between stages'),
  (UUID(), 'recruitment.interview.schedule', 'HR1', 'Schedule interviews and choose the panel'),
  (UUID(), 'recruitment.interview.feedback', 'HR1', 'Submit interview scorecards'),
  (UUID(), 'recruitment.offer.create',       'HR1', 'Prepare job offers'),
  (UUID(), 'recruitment.offer.approve',      'HR1', 'Approve job offers'),
  (UUID(), 'recruitment.hire',               'HR1', 'Convert an accepted applicant into an employee'),
  (UUID(), 'onboarding.document.verify',     'HR1', 'Verify pre-employment documents'),
  (UUID(), 'onboarding.task.view',           'HR1', 'View onboarding tasks'),
  (UUID(), 'onboarding.task.complete',       'HR1', 'Complete onboarding tasks'),
  (UUID(), 'onboarding.template.manage',     'HR1', 'Edit onboarding task templates'),
  (UUID(), 'probation.review.submit',        'HR1', 'Submit probation evaluations'),
  (UUID(), 'probation.review.approve',       'HR1', 'Approve regularization'),
  (UUID(), 'recognition.post',               'HR1', 'Post recognitions'),
  (UUID(), 'recognition.moderate',           'HR1', 'Hide or remove recognitions'),
  (UUID(), 'competency.manage',              'HR2', 'Edit the competency library and position requirements'),
  (UUID(), 'competency.assess',              'HR2', 'Rate competencies'),
  (UUID(), 'learning.course.manage',         'HR2', 'Create courses and quizzes'),
  (UUID(), 'learning.course.enroll',         'HR2', 'Enroll in courses'),
  (UUID(), 'training.session.manage',        'HR2', 'Schedule training sessions'),
  (UUID(), 'training.attendance.mark',       'HR2', 'Mark training attendance'),
  (UUID(), 'succession.plan.view',           'HR2', 'View succession plans'),
  (UUID(), 'succession.plan.manage',         'HR2', 'Edit succession plans'),
  (UUID(), 'ess.profile.update',             'HR2', 'Request profile changes'),
  (UUID(), 'ess.request.approve',            'HR2', 'Approve profile change requests'),
  (UUID(), 'attendance.view',                'HR3', 'View attendance'),
  (UUID(), 'attendance.correction.request',  'HR3', 'Request attendance corrections'),
  (UUID(), 'attendance.correction.approve',  'HR3', 'Approve attendance corrections'),
  (UUID(), 'attendance.export',              'HR3', 'Export attendance reports'),
  (UUID(), 'schedule.view',                  'HR3', 'View schedules'),
  (UUID(), 'schedule.manage',                'HR3', 'Assign and edit shifts'),
  (UUID(), 'schedule.request',               'HR3', 'Request shift changes'),
  (UUID(), 'timesheet.view',                 'HR3', 'View timesheets'),
  (UUID(), 'timesheet.approve',              'HR3', 'Approve timesheets'),
  (UUID(), 'leave.view',                     'HR3', 'View leave'),
  (UUID(), 'leave.request',                  'HR3', 'File leave'),
  (UUID(), 'leave.approve',                  'HR3', 'Approve leave'),
  (UUID(), 'leave.balance.manage',           'HR3', 'Edit leave balances'),
  (UUID(), 'claims.view',                    'HR3', 'View claims'),
  (UUID(), 'claims.submit',                  'HR3', 'Submit claims'),
  (UUID(), 'claims.approve',                 'HR3', 'Approve claims'),
  (UUID(), 'claims.pay',                     'HR3', 'Mark claims paid'),
  (UUID(), 'employee.view',                  'HR4', 'View employee directory details'),
  (UUID(), 'employee.sensitive.view',        'HR4', 'View salary, government IDs and bank details'),
  (UUID(), 'employee.edit',                  'HR4', 'Edit employee records'),
  (UUID(), 'employee.status.change',         'HR4', 'Transfer, promote, regularize or separate'),
  (UUID(), 'payroll.run',                    'HR4', 'Compute payroll'),
  (UUID(), 'payroll.approve',                'HR4', 'Approve a payroll run'),
  (UUID(), 'payroll.release',                'HR4', 'Release approved payroll'),
  (UUID(), 'payslip.view',                   'HR4', 'View payslips'),
  (UUID(), 'compensation.manage',            'HR4', 'Prepare salary grades and adjustments'),
  (UUID(), 'compensation.approve',           'HR4', 'Approve salary adjustments'),
  (UUID(), 'benefits.enroll',                'HR4', 'Enroll in benefits'),
  (UUID(), 'benefits.manage',                'HR4', 'Manage benefit plans'),
  (UUID(), 'separation.request',             'HR4', 'File resignation or separation'),
  (UUID(), 'separation.clearance.sign',      'HR4', 'Sign a clearance item'),
  (UUID(), 'separation.approve',             'HR4', 'Approve separation and final pay'),
  (UUID(), 'analytics.view',                 'HR4', 'View HR analytics'),
  (UUID(), 'user.manage',                    'SYS', 'Create and deactivate user accounts'),
  (UUID(), 'role.assign',                    'SYS', 'Assign roles (not Admin or Super Admin)'),
  (UUID(), 'rbac.manage',                    'SYS', 'Edit roles and permissions'),
  (UUID(), 'audit.view',                     'SYS', 'View audit logs');

-- Keep the module label in step if a permission already existed.
UPDATE permissions SET module = 'HR1' WHERE name LIKE 'recruitment.%' OR name LIKE 'onboarding.%' OR name LIKE 'probation.%' OR name LIKE 'recognition.%';
UPDATE permissions SET module = 'HR2' WHERE name LIKE 'competency.%' OR name LIKE 'learning.%' OR name LIKE 'training.%' OR name LIKE 'succession.%' OR name LIKE 'ess.%';
UPDATE permissions SET module = 'HR3' WHERE name LIKE 'attendance.%' OR name LIKE 'schedule.%' OR name LIKE 'timesheet.%' OR name LIKE 'leave.%' OR name LIKE 'claims.%';
UPDATE permissions SET module = 'HR4' WHERE name LIKE 'employee.%' OR name LIKE 'payroll.%' OR name LIKE 'payslip.%' OR name LIKE 'compensation.%' OR name LIKE 'benefits.%' OR name LIKE 'separation.%' OR name LIKE 'analytics.%';

-- ---- Default grants (INSERT IGNORE keeps any scope you already changed) ----

-- Employee (own records). Every staff account also has this role.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN (
  'attendance.view','attendance.correction.request','schedule.view','schedule.request',
  'timesheet.view','leave.view','leave.request','claims.view','claims.submit','payslip.view',
  'employee.view','employee.sensitive.view','onboarding.task.view','onboarding.task.complete',
  'learning.course.enroll','competency.assess','ess.profile.update','separation.request',
  'recognition.post','benefits.enroll'
) WHERE r.name = 'Employee';

-- Manager (department)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN (
  'recruitment.requisition.create','recruitment.application.view','recruitment.application.move',
  'recruitment.interview.schedule','recruitment.interview.feedback','recruitment.offer.approve',
  'onboarding.task.view','onboarding.task.complete','probation.review.submit','competency.assess',
  'learning.course.enroll','succession.plan.view','attendance.view','attendance.correction.approve',
  'attendance.export','schedule.view','schedule.manage','timesheet.view','timesheet.approve',
  'leave.view','leave.approve','claims.view','claims.approve','employee.view',
  'separation.clearance.sign','analytics.view','ess.request.approve'
) WHERE r.name = 'Manager';

-- Interviewer (own = interviews where they are on the panel)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN (
  'recruitment.application.view','recruitment.interview.feedback'
) WHERE r.name = 'Interviewer';

-- Recruiter (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'recruitment.job.manage','recruitment.application.view','recruitment.application.move',
  'recruitment.interview.schedule','recruitment.interview.feedback','recruitment.offer.create',
  'recruitment.hire','onboarding.document.verify','onboarding.task.view','onboarding.task.complete'
) WHERE r.name = 'Recruiter';

-- Training Officer (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'competency.manage','competency.assess','learning.course.manage','training.session.manage',
  'training.attendance.mark','succession.plan.view','succession.plan.manage',
  'onboarding.task.view','onboarding.task.complete'
) WHERE r.name = 'Training Officer';

-- HR3 Admin (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'attendance.view','attendance.correction.approve','attendance.export','schedule.view',
  'schedule.manage','timesheet.view','timesheet.approve','leave.view','leave.approve',
  'leave.balance.manage','claims.view','onboarding.task.view','onboarding.task.complete',
  'separation.clearance.sign','employee.view'
) WHERE r.name = 'HR3 Admin';

-- Payroll Officer (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'payroll.run','payslip.view','employee.view','employee.sensitive.view','timesheet.view',
  'leave.view','attendance.view','compensation.manage','onboarding.task.view',
  'onboarding.task.complete','separation.clearance.sign'
) WHERE r.name = 'Payroll Officer';

-- Finance (all)
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'claims.view','claims.approve','claims.pay','payroll.release','payslip.view','separation.clearance.sign'
) WHERE r.name = 'Finance';

-- Admin: everything except rbac.manage. Super Admin: everything.
-- LIKE '%.%' skips the five old permission rows (view_employee, ...), which nothing reads.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r CROSS JOIN permissions p
WHERE r.name = 'Admin' AND p.name <> 'rbac.manage' AND p.name LIKE '%.%';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r CROSS JOIN permissions p
WHERE r.name = 'Super Admin' AND p.name LIKE '%.%';

-- Existing Admin accounts also get Super Admin, so someone can manage roles.
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT ur.user_id, sa.role_id
  FROM user_roles ur
  JOIN roles a  ON a.role_id = ur.role_id AND a.name = 'Admin'
  JOIN roles sa ON sa.name = 'Super Admin';


-- =====================================================================
-- PART 2. HR1 TALENT ACQUISITION  (hr3_employeedbhr3)
-- =====================================================================
USE hr3_employeedbhr3;

-- The employee sync already writes this column; older copies of the schema may not have it.
ALTER TABLE positions ADD COLUMN IF NOT EXISTS department_id varchar(36) DEFAULT NULL;

INSERT IGNORE INTO contract_types (contract_type_id, name, description) VALUES
  (UUID(), 'Probationary', 'New hire during probation (max 6 months)'),
  (UUID(), 'Regular',      'Regular employee after probation');

CREATE TABLE IF NOT EXISTS job_requisitions (
  requisition_id   char(36) NOT NULL,
  department_id    char(36) NOT NULL,
  position_id      char(36) NOT NULL,
  contract_type_id char(36) DEFAULT NULL,
  slots            smallint NOT NULL DEFAULT 1,
  reason           enum('New','Replacement') NOT NULL DEFAULT 'New',
  salary_min       decimal(12,2) DEFAULT NULL,
  salary_max       decimal(12,2) DEFAULT NULL,
  needed_by        date DEFAULT NULL,
  justification    text,
  status           enum('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  requested_by     char(36) NOT NULL,
  approved_by      char(36) DEFAULT NULL,
  approved_at      datetime DEFAULT NULL,
  review_note      varchar(500) DEFAULT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (requisition_id),
  KEY dept_status (department_id, status),
  CONSTRAINT fk_req_dept FOREIGN KEY (department_id) REFERENCES departments (department_id),
  CONSTRAINT fk_req_pos  FOREIGN KEY (position_id)   REFERENCES positions (position_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS job_postings (
  posting_id          char(36) NOT NULL,
  requisition_id      char(36) NOT NULL,
  title               varchar(128) NOT NULL,
  description         text NOT NULL,
  qualifications      text NOT NULL,
  screening_questions longtext DEFAULT NULL CHECK (screening_questions IS NULL OR json_valid(screening_questions)),
  location            varchar(128) DEFAULT NULL,
  show_salary         tinyint(1) NOT NULL DEFAULT 0,
  opens_at            date NOT NULL,
  closes_at           date DEFAULT NULL,
  status              enum('Draft','Published','Closed','Filled') NOT NULL DEFAULT 'Draft',
  created_by          char(36) NOT NULL,
  created_at          datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (posting_id),
  KEY status_close (status, closes_at),
  CONSTRAINT fk_post_req FOREIGN KEY (requisition_id) REFERENCES job_requisitions (requisition_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS applicants (
  applicant_id         char(36) NOT NULL,
  email                varchar(254) NOT NULL,
  password_hash        varchar(255) NOT NULL,
  email_verified_at    datetime DEFAULT NULL,
  verify_token_hash    char(64) DEFAULT NULL,
  verify_expires_at    datetime DEFAULT NULL,
  first_name           varchar(64) NOT NULL,
  middle_name          varchar(64) DEFAULT NULL,
  last_name            varchar(64) NOT NULL,
  phone                varchar(32) DEFAULT NULL,
  dob                  date DEFAULT NULL,
  gender               varchar(16) DEFAULT NULL,
  address              text,
  consent_accepted_at  datetime NOT NULL,
  created_at           datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (applicant_id),
  UNIQUE KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS applications (
  application_id   char(36) NOT NULL,
  reference_no     varchar(20) NOT NULL,
  posting_id       char(36) NOT NULL,
  applicant_id     char(36) NOT NULL,
  resume_path      varchar(255) NOT NULL,
  cover_letter     text,
  answers          longtext DEFAULT NULL CHECK (answers IS NULL OR json_valid(answers)),
  stage            enum('New','Screening','Shortlisted','Assessment','Interview','Offer','Hired','Rejected','Withdrawn') NOT NULL DEFAULT 'New',
  assessment_score decimal(5,2) DEFAULT NULL,
  employee_id      char(36) DEFAULT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  updated_at       datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (application_id),
  UNIQUE KEY reference_no (reference_no),
  UNIQUE KEY one_per_job (posting_id, applicant_id),
  KEY posting_stage (posting_id, stage),
  CONSTRAINT fk_app_post FOREIGN KEY (posting_id)   REFERENCES job_postings (posting_id),
  CONSTRAINT fk_app_appl FOREIGN KEY (applicant_id) REFERENCES applicants (applicant_id),
  CONSTRAINT fk_app_emp  FOREIGN KEY (employee_id)  REFERENCES employees (employee_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS application_stage_history (
  id             char(36) NOT NULL,
  application_id char(36) NOT NULL,
  from_stage     varchar(16) DEFAULT NULL,
  to_stage       varchar(16) NOT NULL,
  note           text,
  changed_by     char(36) DEFAULT NULL,
  changed_at     datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (id),
  KEY app_time (application_id, changed_at),
  CONSTRAINT fk_hist_app FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS interviews (
  interview_id     char(36) NOT NULL,
  application_id   char(36) NOT NULL,
  round            enum('Initial','Technical','Final') NOT NULL DEFAULT 'Initial',
  scheduled_at     datetime NOT NULL,
  mode             enum('Onsite','Online','Phone') NOT NULL DEFAULT 'Onsite',
  location_or_link varchar(255) DEFAULT NULL,
  status           enum('Scheduled','Done','No-show','Cancelled') NOT NULL DEFAULT 'Scheduled',
  created_by       char(36) NOT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (interview_id),
  KEY app (application_id),
  CONSTRAINT fk_int_app FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS interview_panel (
  interview_id   char(36) NOT NULL,
  employee_id    char(36) NOT NULL,
  score          tinyint DEFAULT NULL,
  recommendation enum('Hire','Hold','Reject') DEFAULT NULL,
  comments       text,
  submitted_at   datetime DEFAULT NULL,
  PRIMARY KEY (interview_id, employee_id),
  KEY interviewer (employee_id),
  CONSTRAINT fk_panel_int FOREIGN KEY (interview_id) REFERENCES interviews (interview_id) ON DELETE CASCADE,
  CONSTRAINT fk_panel_emp FOREIGN KEY (employee_id)  REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS job_offers (
  offer_id         char(36) NOT NULL,
  application_id   char(36) NOT NULL,
  position_id      char(36) NOT NULL,
  contract_type_id char(36) NOT NULL,
  salary_amount    decimal(12,2) NOT NULL,
  start_date       date NOT NULL,
  expires_at       date NOT NULL,
  notes            text,
  status           enum('Pending Approval','Approved','Sent','Accepted','Declined','Expired','Withdrawn','Rejected') NOT NULL DEFAULT 'Pending Approval',
  created_by       char(36) NOT NULL,
  approved_by      char(36) DEFAULT NULL,
  approved_at      datetime DEFAULT NULL,
  responded_at     datetime DEFAULT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (offer_id),
  KEY app (application_id),
  CONSTRAINT fk_offer_app FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS applicant_documents (
  document_id    char(36) NOT NULL,
  application_id char(36) NOT NULL,
  doc_type       enum('NBI','SSS','PhilHealth','PagIBIG','TIN','BirthCertificate','Medical','HealthCard','Diploma','Photo') NOT NULL,
  file_path      varchar(255) DEFAULT NULL,
  id_number      varchar(64) DEFAULT NULL,
  status         enum('Pending','Submitted','Verified','Rejected','Waived') NOT NULL DEFAULT 'Pending',
  verified_by    char(36) DEFAULT NULL,
  remarks        varchar(255) DEFAULT NULL,
  updated_at     datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (document_id),
  UNIQUE KEY one_per_type (application_id, doc_type),
  CONSTRAINT fk_doc_app FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS onboarding_templates (
  template_id    char(36) NOT NULL,
  title          varchar(200) NOT NULL,
  owner_area     enum('HR1','HR2','HR3','HR4','IT','Department') NOT NULL,
  days_after_hire smallint NOT NULL DEFAULT 0,
  department_id  char(36) NOT NULL DEFAULT '',   -- '' = every department
  action_url     varchar(255) DEFAULT NULL,
  sort_order     smallint NOT NULL DEFAULT 0,
  is_active      tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (template_id),
  UNIQUE KEY title_dept (title, department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS onboarding_tasks (
  task_id      char(36) NOT NULL,
  employee_id  char(36) NOT NULL,
  template_id  char(36) DEFAULT NULL,
  title        varchar(200) NOT NULL,
  owner_area   enum('HR1','HR2','HR3','HR4','IT','Department') NOT NULL,
  action_url   varchar(255) DEFAULT NULL,
  due_date     date DEFAULT NULL,
  completed_at datetime DEFAULT NULL,
  completed_by char(36) DEFAULT NULL,
  created_at   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (task_id),
  KEY emp_done (employee_id, completed_at),
  CONSTRAINT fk_task_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS probation_reviews (
  review_id          char(36) NOT NULL,
  employee_id        char(36) NOT NULL,
  review_month       tinyint NOT NULL,
  due_date           date NOT NULL,
  attendance_summary longtext DEFAULT NULL CHECK (attendance_summary IS NULL OR json_valid(attendance_summary)),
  rating             tinyint DEFAULT NULL,
  recommendation     enum('Regularize','Do not regularize') DEFAULT NULL,
  comments           text,
  reviewed_by        char(36) DEFAULT NULL,
  submitted_at       datetime DEFAULT NULL,
  approved_by        char(36) DEFAULT NULL,
  approved_at        datetime DEFAULT NULL,
  status             enum('Due','Submitted','Approved','Returned') NOT NULL DEFAULT 'Due',
  PRIMARY KEY (review_id),
  UNIQUE KEY one_per_month (employee_id, review_month),
  CONSTRAINT fk_prob_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS recognitions (
  recognition_id   char(36) NOT NULL,
  from_employee_id char(36) NOT NULL,
  to_employee_id   char(36) NOT NULL,
  badge            enum('Team Player','Service Star','Above and Beyond','Innovator','Leadership') NOT NULL,
  message          varchar(500) NOT NULL,
  is_hidden        tinyint(1) NOT NULL DEFAULT 0,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (recognition_id),
  KEY to_emp (to_employee_id),
  CONSTRAINT fk_rec_from FOREIGN KEY (from_employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE,
  CONSTRAINT fk_rec_to   FOREIGN KEY (to_employee_id)   REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Default onboarding checklist for every new hire (department_id '' = all departments).
INSERT IGNORE INTO onboarding_templates (template_id, title, owner_area, days_after_hire, action_url, sort_order) VALUES
  (UUID(), 'Sign employment contract',                         'HR1',        0,  NULL,                          10),
  (UUID(), 'Attend company orientation',                       'HR1',        1,  NULL,                          20),
  (UUID(), 'Issue company ID and uniform',                      'Department', 1,  NULL,                          30),
  (UUID(), 'Create system accounts and email',                  'IT',         1,  NULL,                          40),
  (UUID(), 'Enroll face for the HR3 time clock',                'HR3',        1,  '/user/userProfile.php',       50),
  (UUID(), 'Assign first shift schedule',                       'HR3',        1,  '/shift/assignShift.php',      60),
  (UUID(), 'Confirm leave balances',                            'HR3',        3,  '/leave/leaveBalance.php',     70),
  (UUID(), 'Record government IDs (SSS, PhilHealth, Pag-IBIG, TIN)', 'HR4',   3,  '/employee/governmentIds.php', 80),
  (UUID(), 'Set up payroll bank account',                       'HR4',        5,  '/employee/governmentIds.php', 90),
  (UUID(), 'Complete mandatory training courses',               'HR2',        14, '/learning/myLearning.php',    100);


-- =====================================================================
-- PART 3. HR2 TALENT DEVELOPMENT  (hr3_employeedbhr3)
-- =====================================================================

CREATE TABLE IF NOT EXISTS competencies (
  competency_id char(36) NOT NULL,
  name          varchar(128) NOT NULL,
  category      enum('Core','Technical','Leadership') NOT NULL DEFAULT 'Core',
  description   text,
  created_at    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (competency_id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS position_competencies (
  position_id    char(36) NOT NULL,
  competency_id  char(36) NOT NULL,
  required_level tinyint NOT NULL DEFAULT 3,
  PRIMARY KEY (position_id, competency_id),
  CONSTRAINT fk_pc_pos  FOREIGN KEY (position_id)   REFERENCES positions (position_id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_comp FOREIGN KEY (competency_id) REFERENCES competencies (competency_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS competency_assessments (
  assessment_id char(36) NOT NULL,
  employee_id   char(36) NOT NULL,
  competency_id char(36) NOT NULL,
  level         tinyint NOT NULL,
  assessor_type enum('Self','Manager','HR') NOT NULL,
  assessed_by   char(36) DEFAULT NULL,
  notes         varchar(500) DEFAULT NULL,
  assessed_at   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (assessment_id),
  KEY emp_comp (employee_id, competency_id, assessed_at),
  CONSTRAINT fk_ca_emp  FOREIGN KEY (employee_id)   REFERENCES employees (employee_id) ON DELETE CASCADE,
  CONSTRAINT fk_ca_comp FOREIGN KEY (competency_id) REFERENCES competencies (competency_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS courses (
  course_id     char(36) NOT NULL,
  title         varchar(200) NOT NULL,
  description   text,
  category      varchar(64) DEFAULT NULL,
  is_mandatory  tinyint(1) NOT NULL DEFAULT 0,
  passing_score tinyint NOT NULL DEFAULT 70,
  status        enum('Draft','Published','Archived') NOT NULL DEFAULT 'Draft',
  created_by    char(36) DEFAULT NULL,
  created_at    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (course_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS course_lessons (
  lesson_id  char(36) NOT NULL,
  course_id  char(36) NOT NULL,
  title      varchar(200) NOT NULL,
  content    text NOT NULL,
  sort_order smallint NOT NULL DEFAULT 0,
  PRIMARY KEY (lesson_id),
  KEY course (course_id, sort_order),
  CONSTRAINT fk_lesson_course FOREIGN KEY (course_id) REFERENCES courses (course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS course_questions (
  question_id   char(36) NOT NULL,
  course_id     char(36) NOT NULL,
  question      varchar(500) NOT NULL,
  choices       longtext NOT NULL CHECK (json_valid(choices)),
  correct_index tinyint NOT NULL,
  sort_order    smallint NOT NULL DEFAULT 0,
  PRIMARY KEY (question_id),
  KEY course (course_id, sort_order),
  CONSTRAINT fk_q_course FOREIGN KEY (course_id) REFERENCES courses (course_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS course_enrollments (
  enrollment_id  char(36) NOT NULL,
  course_id      char(36) NOT NULL,
  employee_id    char(36) NOT NULL,
  status         enum('Enrolled','Completed','Failed') NOT NULL DEFAULT 'Enrolled',
  score          decimal(5,2) DEFAULT NULL,
  attempts       smallint NOT NULL DEFAULT 0,
  enrolled_at    datetime NOT NULL DEFAULT current_timestamp(),
  completed_at   datetime DEFAULT NULL,
  certificate_no varchar(32) DEFAULT NULL,
  PRIMARY KEY (enrollment_id),
  UNIQUE KEY one_per_course (course_id, employee_id),
  UNIQUE KEY certificate_no (certificate_no),
  CONSTRAINT fk_enr_course FOREIGN KEY (course_id)   REFERENCES courses (course_id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_emp    FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS training_sessions (
  session_id  char(36) NOT NULL,
  title       varchar(200) NOT NULL,
  description text,
  trainer     varchar(128) DEFAULT NULL,
  location    varchar(128) DEFAULT NULL,
  starts_at   datetime NOT NULL,
  ends_at     datetime NOT NULL,
  capacity    smallint DEFAULT NULL,
  status      enum('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled',
  created_by  char(36) DEFAULT NULL,
  created_at  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (session_id),
  KEY starts (starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS training_participants (
  session_id  char(36) NOT NULL,
  employee_id char(36) NOT NULL,
  attendance  enum('Invited','Present','Absent') NOT NULL DEFAULT 'Invited',
  rating      tinyint DEFAULT NULL,
  feedback    varchar(1000) DEFAULT NULL,
  PRIMARY KEY (session_id, employee_id),
  KEY emp (employee_id),
  CONSTRAINT fk_tp_session FOREIGN KEY (session_id)  REFERENCES training_sessions (session_id) ON DELETE CASCADE,
  CONSTRAINT fk_tp_emp     FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS succession_plans (
  plan_id               char(36) NOT NULL,
  position_id           char(36) NOT NULL,
  incumbent_employee_id char(36) DEFAULT NULL,
  risk                  enum('Low','Medium','High') NOT NULL DEFAULT 'Medium',
  notes                 text,
  created_at            datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (plan_id),
  UNIQUE KEY position (position_id),
  CONSTRAINT fk_sp_pos FOREIGN KEY (position_id) REFERENCES positions (position_id) ON DELETE CASCADE,
  CONSTRAINT fk_sp_emp FOREIGN KEY (incumbent_employee_id) REFERENCES employees (employee_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS succession_candidates (
  plan_id          char(36) NOT NULL,
  employee_id      char(36) NOT NULL,
  readiness        enum('Ready now','1-2 years','3+ years') NOT NULL DEFAULT '1-2 years',
  development_plan text,
  PRIMARY KEY (plan_id, employee_id),
  CONSTRAINT fk_sc_plan FOREIGN KEY (plan_id)     REFERENCES succession_plans (plan_id) ON DELETE CASCADE,
  CONSTRAINT fk_sc_emp  FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS ess_change_requests (
  request_id  char(36) NOT NULL,
  employee_id char(36) NOT NULL,
  field_name  enum('phone','personal_email','preferred_name') NOT NULL,
  old_value   varchar(254) DEFAULT NULL,
  new_value   varchar(254) NOT NULL,
  reason      varchar(500) DEFAULT NULL,
  status      enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  reviewed_by char(36) DEFAULT NULL,
  reviewed_at datetime DEFAULT NULL,
  created_at  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (request_id),
  KEY emp_status (employee_id, status),
  CONSTRAINT fk_ess_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Starter competency library for a hotel and restaurant.
INSERT IGNORE INTO competencies (competency_id, name, category, description) VALUES
  (UUID(), 'Guest Service',          'Core',       'Greets, listens and resolves guest needs courteously'),
  (UUID(), 'Communication',          'Core',       'Speaks and writes clearly with guests and co-workers'),
  (UUID(), 'Teamwork',               'Core',       'Cooperates and supports the team during busy shifts'),
  (UUID(), 'Food Safety and Hygiene','Technical',  'Follows food handling, sanitation and storage standards'),
  (UUID(), 'Point-of-Sale Operation','Technical',  'Processes orders, payments and voids correctly'),
  (UUID(), 'Housekeeping Standards', 'Technical',  'Cleans and prepares rooms to brand standards'),
  (UUID(), 'Coaching Others',        'Leadership', 'Trains and gives feedback to team members'),
  (UUID(), 'Shift Planning',         'Leadership', 'Plans staffing and tasks for a shift');


-- =====================================================================
-- PART 4. HR4 COMPENSATION, PAYROLL AND CORE HCM  (hr3_employeedbhr3)
-- =====================================================================

CREATE TABLE IF NOT EXISTS employee_job_history (
  history_id         char(36) NOT NULL,
  employee_id        char(36) NOT NULL,
  change_type        enum('Hire','Transfer','Promotion','Demotion','Regularization','Salary','Separation') NOT NULL,
  from_department_id char(36) DEFAULT NULL,
  to_department_id   char(36) DEFAULT NULL,
  from_position_id   char(36) DEFAULT NULL,
  to_position_id     char(36) DEFAULT NULL,
  from_salary        decimal(12,2) DEFAULT NULL,
  to_salary          decimal(12,2) DEFAULT NULL,
  effective_date     date NOT NULL,
  remarks            varchar(500) DEFAULT NULL,
  changed_by         char(36) DEFAULT NULL,
  created_at         datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (history_id),
  KEY emp_date (employee_id, effective_date),
  CONSTRAINT fk_jh_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_government_ids (
  employee_id   char(36) NOT NULL,
  sss_no        varchar(32) DEFAULT NULL,
  philhealth_no varchar(32) DEFAULT NULL,
  pagibig_no    varchar(32) DEFAULT NULL,
  tin           varchar(32) DEFAULT NULL,
  updated_at    datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (employee_id),
  CONSTRAINT fk_gov_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_bank_accounts (
  employee_id  char(36) NOT NULL,
  bank_name    varchar(64) NOT NULL,
  account_name varchar(128) NOT NULL,
  account_no   varchar(64) NOT NULL,
  updated_at   datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (employee_id),
  CONSTRAINT fk_bank_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS salary_grades (
  grade_id   char(36) NOT NULL,
  code       varchar(16) NOT NULL,
  name       varchar(64) NOT NULL,
  min_salary decimal(12,2) NOT NULL,
  max_salary decimal(12,2) NOT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (grade_id),
  UNIQUE KEY code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS compensation_adjustments (
  adjustment_id   char(36) NOT NULL,
  employee_id     char(36) NOT NULL,
  current_salary  decimal(12,2) NOT NULL,
  proposed_salary decimal(12,2) NOT NULL,
  reason          varchar(500) NOT NULL,
  effective_date  date NOT NULL,
  status          enum('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
  requested_by    char(36) NOT NULL,
  approved_by     char(36) DEFAULT NULL,
  decided_at      datetime DEFAULT NULL,
  created_at      datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (adjustment_id),
  KEY emp_status (employee_id, status),
  CONSTRAINT fk_adj_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS payroll_settings (
  setting_key varchar(64) NOT NULL,
  value       decimal(14,4) NOT NULL,
  label       varchar(200) NOT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS tax_brackets (
  bracket_id  char(36) NOT NULL,
  lower_bound decimal(14,2) NOT NULL,
  base_tax    decimal(14,2) NOT NULL,
  rate        decimal(6,4) NOT NULL,
  PRIMARY KEY (bracket_id),
  UNIQUE KEY lower_bound (lower_bound)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS payroll_periods (
  period_id   char(36) NOT NULL,
  name        varchar(64) NOT NULL,
  start_date  date NOT NULL,
  end_date    date NOT NULL,
  pay_date    date NOT NULL,
  status      enum('Open','Computed','Approved','Released') NOT NULL DEFAULT 'Open',
  computed_by char(36) DEFAULT NULL,
  computed_at datetime DEFAULT NULL,
  approved_by char(36) DEFAULT NULL,
  approved_at datetime DEFAULT NULL,
  released_by char(36) DEFAULT NULL,
  released_at datetime DEFAULT NULL,
  created_at  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (period_id),
  UNIQUE KEY dates (start_date, end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS payslips (
  payslip_id         char(36) NOT NULL,
  period_id          char(36) NOT NULL,
  employee_id        char(36) NOT NULL,
  monthly_salary     decimal(12,2) NOT NULL DEFAULT 0,
  regular_hours      decimal(7,2) NOT NULL DEFAULT 0,
  overtime_hours     decimal(7,2) NOT NULL DEFAULT 0,
  night_diff_hours   decimal(7,2) NOT NULL DEFAULT 0,
  holiday_hours      decimal(7,2) NOT NULL DEFAULT 0,
  late_minutes       int NOT NULL DEFAULT 0,
  undertime_hours    decimal(7,2) NOT NULL DEFAULT 0,
  unpaid_leave_days  decimal(5,2) NOT NULL DEFAULT 0,
  basic_pay          decimal(12,2) NOT NULL DEFAULT 0,
  overtime_pay       decimal(12,2) NOT NULL DEFAULT 0,
  night_diff_pay     decimal(12,2) NOT NULL DEFAULT 0,
  holiday_pay        decimal(12,2) NOT NULL DEFAULT 0,
  late_undertime_deduction decimal(12,2) NOT NULL DEFAULT 0,
  unpaid_leave_deduction   decimal(12,2) NOT NULL DEFAULT 0,
  gross_pay          decimal(12,2) NOT NULL DEFAULT 0,
  sss                decimal(12,2) NOT NULL DEFAULT 0,
  philhealth         decimal(12,2) NOT NULL DEFAULT 0,
  pagibig            decimal(12,2) NOT NULL DEFAULT 0,
  withholding_tax    decimal(12,2) NOT NULL DEFAULT 0,
  benefit_deductions decimal(12,2) NOT NULL DEFAULT 0,
  total_deductions   decimal(12,2) NOT NULL DEFAULT 0,
  net_pay            decimal(12,2) NOT NULL DEFAULT 0,
  timesheet_count    smallint NOT NULL DEFAULT 0,
  created_at         datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (payslip_id),
  UNIQUE KEY one_per_period (period_id, employee_id),
  KEY emp (employee_id),
  CONSTRAINT fk_ps_period FOREIGN KEY (period_id)   REFERENCES payroll_periods (period_id) ON DELETE CASCADE,
  CONSTRAINT fk_ps_emp    FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS benefit_plans (
  plan_id        char(36) NOT NULL,
  name           varchar(128) NOT NULL,
  provider       varchar(128) DEFAULT NULL,
  type           enum('HMO','Insurance','Allowance','Other') NOT NULL DEFAULT 'HMO',
  coverage       text,
  employee_share decimal(12,2) NOT NULL DEFAULT 0,
  employer_share decimal(12,2) NOT NULL DEFAULT 0,
  is_active      tinyint(1) NOT NULL DEFAULT 1,
  created_at     datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (plan_id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS benefit_enrollments (
  enrollment_id char(36) NOT NULL,
  plan_id       char(36) NOT NULL,
  employee_id   char(36) NOT NULL,
  dependents    tinyint NOT NULL DEFAULT 0,
  status        enum('Pending','Active','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  requested_at  datetime NOT NULL DEFAULT current_timestamp(),
  decided_by    char(36) DEFAULT NULL,
  decided_at    datetime DEFAULT NULL,
  PRIMARY KEY (enrollment_id),
  UNIQUE KEY one_per_plan (plan_id, employee_id),
  CONSTRAINT fk_be_plan FOREIGN KEY (plan_id)     REFERENCES benefit_plans (plan_id) ON DELETE CASCADE,
  CONSTRAINT fk_be_emp  FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS separations (
  separation_id       char(36) NOT NULL,
  employee_id         char(36) NOT NULL,
  type                enum('Resignation','Termination','End of Contract','Retirement') NOT NULL,
  reason              text NOT NULL,
  last_day            date NOT NULL,
  status              enum('Pending','Clearance','Completed','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  filed_by            char(36) NOT NULL,
  approved_by         char(36) DEFAULT NULL,
  approved_at         datetime DEFAULT NULL,
  other_deductions    decimal(12,2) NOT NULL DEFAULT 0,
  final_pay_amount    decimal(12,2) DEFAULT NULL,
  final_pay_breakdown longtext DEFAULT NULL CHECK (final_pay_breakdown IS NULL OR json_valid(final_pay_breakdown)),
  completed_by        char(36) DEFAULT NULL,
  completed_at        datetime DEFAULT NULL,
  created_at          datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (separation_id),
  KEY emp_status (employee_id, status),
  CONSTRAINT fk_sep_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS clearance_items (
  separation_id char(36) NOT NULL,
  area          enum('Department','HR3','IT','Payroll','Finance') NOT NULL,
  status        enum('Pending','Cleared') NOT NULL DEFAULT 'Pending',
  remarks       varchar(500) DEFAULT NULL,
  signed_by     char(36) DEFAULT NULL,
  signed_at     datetime DEFAULT NULL,
  PRIMARY KEY (separation_id, area),
  CONSTRAINT fk_ci_sep FOREIGN KEY (separation_id) REFERENCES separations (separation_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS exit_interviews (
  separation_id   char(36) NOT NULL,
  main_reason     enum('Career growth','Compensation','Work schedule','Management','Personal','Relocation','Other') NOT NULL,
  rating_job      tinyint NOT NULL,
  rating_manager  tinyint NOT NULL,
  rating_pay      tinyint NOT NULL,
  would_return    tinyint(1) NOT NULL DEFAULT 0,
  comments        text,
  submitted_at    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (separation_id),
  CONSTRAINT fk_exit_sep FOREIGN KEY (separation_id) REFERENCES separations (separation_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Payroll rules. Philippine 2025 statutory values: VERIFY against the latest SSS,
-- PhilHealth, Pag-IBIG and BIR circulars before real use. Edit them on Payroll > Rates.
INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('work_days_per_month',       22,      'Working days per month (daily rate = monthly / this)'),
  ('hours_per_day',             8,       'Hours per working day (hourly rate = daily / this)'),
  ('overtime_multiplier',       1.25,    'Overtime pay multiplier (125%)'),
  ('night_diff_rate',           0.10,    'Night differential premium, 10pm-6am (10%)'),
  ('regular_holiday_premium',   1.00,    'Extra pay for work on a regular holiday (+100%)'),
  ('special_holiday_premium',   0.30,    'Extra pay for work on a special holiday (+30%)'),
  ('sss_employee_rate',         0.05,    'SSS employee share of monthly salary credit (5%)'),
  ('sss_msc_min',               5000,    'SSS minimum monthly salary credit'),
  ('sss_msc_max',               35000,   'SSS maximum monthly salary credit'),
  ('philhealth_employee_rate',  0.025,   'PhilHealth employee share (half of 5%)'),
  ('philhealth_floor',          10000,   'PhilHealth income floor'),
  ('philhealth_ceiling',        100000,  'PhilHealth income ceiling'),
  ('pagibig_employee_rate',     0.02,    'Pag-IBIG employee share (2%)'),
  ('pagibig_max_base',          10000,   'Pag-IBIG maximum monthly compensation base');

-- BIR semi-monthly withholding tax table (TRAIN law, 2023 onwards).
INSERT IGNORE INTO tax_brackets (bracket_id, lower_bound, base_tax, rate) VALUES
  (UUID(),      0.00,     0.00, 0.0000),
  (UUID(),  10417.00,     0.00, 0.1500),
  (UUID(),  16667.00,   937.50, 0.2000),
  (UUID(),  33333.00,  4270.70, 0.2500),
  (UUID(),  83333.00, 16770.70, 0.3000),
  (UUID(), 333333.00, 91770.70, 0.3500);

-- Done.
