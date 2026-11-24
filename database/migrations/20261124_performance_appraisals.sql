-- HR1 Performance Management: appraisal cycles for REGULAR employees
-- (probationary employees keep using probation reviews).
--
-- Flow: HR opens a cycle -> manager sets KPI goals (weights = 100%) -> employee self-review
--       -> manager rates each goal -> HR approves (not the reviewer) -> employee acknowledges.
--
-- Import after 20261120_full_hr_modules.sql. Safe to run more than once.
-- phpMyAdmin: Import tab WITHOUT selecting a database. Terminal: mysql -u root < this file
SET NAMES utf8mb4;

USE hr3_maindbhr3;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'performance.self',   'HR1', 'Do my own appraisal self-review'),
  (UUID(), 'performance.review', 'HR1', 'Set KPI goals and rate employees in appraisals'),
  (UUID(), 'performance.manage', 'HR1', 'Open and close appraisal cycles, approve appraisals');

-- Every staff account has the Employee role: everyone does their own self-review.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'performance.self'
WHERE r.name = 'Employee';

-- Managers review their own department.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name = 'performance.review'
WHERE r.name = 'Manager';

-- Admin and Super Admin: everything.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('performance.self', 'performance.review', 'performance.manage')
WHERE r.name IN ('Admin', 'Super Admin');

USE hr3_employeedbhr3;

CREATE TABLE IF NOT EXISTS appraisal_cycles (
  cycle_id     char(36) NOT NULL,
  name         varchar(100) NOT NULL,
  cycle_type   enum('Annual','Mid-year','Quarterly') NOT NULL DEFAULT 'Annual',
  period_start date NOT NULL,
  period_end   date NOT NULL,
  due_date     date NOT NULL,
  status       enum('Open','Closed') NOT NULL DEFAULT 'Open',
  created_by   char(36) DEFAULT NULL,
  created_at   datetime NOT NULL DEFAULT current_timestamp(),
  closed_at    datetime DEFAULT NULL,
  PRIMARY KEY (cycle_id),
  UNIQUE KEY cycle_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS appraisals (
  appraisal_id       char(36) NOT NULL,
  cycle_id           char(36) NOT NULL,
  employee_id        char(36) NOT NULL,
  status             enum('Goal setting','Self-review','Manager review','Submitted','Returned','Approved') NOT NULL DEFAULT 'Goal setting',
  self_comments      text,
  self_submitted_at  datetime DEFAULT NULL,
  final_score        decimal(3,2) DEFAULT NULL,   -- weighted average of the manager's 1-5 goal scores
  overall_rating     varchar(30) DEFAULT NULL,    -- Outstanding / Exceeds / Meets / Needs improvement / Unsatisfactory
  strengths          text,
  improvements       text,
  recommendation     enum('None','Merit increase','Promotion','Training','Performance improvement plan') DEFAULT NULL,
  attendance_summary longtext DEFAULT NULL CHECK (attendance_summary IS NULL OR json_valid(attendance_summary)),
  reviewed_by        char(36) DEFAULT NULL,
  submitted_at       datetime DEFAULT NULL,
  return_note        varchar(500) DEFAULT NULL,
  approved_by        char(36) DEFAULT NULL,
  approved_at        datetime DEFAULT NULL,
  acknowledged_at    datetime DEFAULT NULL,
  employee_remarks   varchar(1000) DEFAULT NULL,
  created_at         datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (appraisal_id),
  UNIQUE KEY one_per_cycle (cycle_id, employee_id),
  KEY status_idx (status),
  CONSTRAINT fk_appr_cycle FOREIGN KEY (cycle_id) REFERENCES appraisal_cycles (cycle_id) ON DELETE CASCADE,
  CONSTRAINT fk_appr_emp   FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS appraisal_goals (
  goal_id       char(36) NOT NULL,
  appraisal_id  char(36) NOT NULL,
  title         varchar(150) NOT NULL,
  measure       varchar(300) DEFAULT NULL,      -- KPI / target, e.g. "Guest satisfaction 90%+"
  weight        tinyint NOT NULL,               -- percent; all goals of one appraisal add up to 100
  self_score    tinyint DEFAULT NULL,           -- 1-5
  manager_score tinyint DEFAULT NULL,           -- 1-5
  sort_order    smallint NOT NULL DEFAULT 0,
  PRIMARY KEY (goal_id),
  KEY appraisal_idx (appraisal_id, sort_order),
  CONSTRAINT fk_goal_appr FOREIGN KEY (appraisal_id) REFERENCES appraisals (appraisal_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
