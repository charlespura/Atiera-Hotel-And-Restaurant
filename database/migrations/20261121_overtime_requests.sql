-- HR3 Overtime requests: employees file overtime before working it (or right after, in an emergency),
-- an approver decides, and HR4 payroll pays only approved overtime.
-- Import after 20261120_full_hr_modules.sql. Safe to run more than once.
SET NAMES utf8mb4;

USE hr3_maindbhr3;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'overtime.request', 'HR3', 'File overtime requests'),
  (UUID(), 'overtime.approve', 'HR3', 'Approve or reject overtime requests');

-- Every staff account has the Employee role, so everyone can file their own overtime.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'overtime.request'
WHERE r.name = 'Employee';

-- Managers approve their department; HR3 Admin approves everyone.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name = 'overtime.approve'
WHERE r.name = 'Manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'overtime.approve'
WHERE r.name = 'HR3 Admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('overtime.request', 'overtime.approve')
WHERE r.name IN ('Admin', 'Super Admin');

USE hr3_employeedbhr3;

CREATE TABLE IF NOT EXISTS overtime_requests (
  request_id   char(36) NOT NULL,
  employee_id  char(36) NOT NULL,
  work_date    date NOT NULL,
  start_at     datetime NOT NULL,
  end_at       datetime NOT NULL,             -- may be the next day for overnight overtime
  hours        decimal(5,2) NOT NULL,
  reason       varchar(500) NOT NULL,
  filed_late   tinyint(1) NOT NULL DEFAULT 0,  -- filed after the overtime started (emergency)
  status       enum('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  requested_by char(36) NOT NULL,
  reviewed_by  char(36) DEFAULT NULL,
  reviewed_at  datetime DEFAULT NULL,
  review_note  varchar(500) DEFAULT NULL,
  created_at   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (request_id),
  KEY emp_date (employee_id, work_date),
  KEY status_date (status, work_date),
  CONSTRAINT fk_ot_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 1 = payroll pays only overtime covered by approved requests; 0 = pays all approved-timesheet overtime (old behavior).
INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('overtime_requires_approval', 1, 'Pay only approved overtime requests (1 = yes, 0 = pay all timesheet overtime)');
