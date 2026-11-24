-- Self-Service and payroll upgrades:
--   applicant password reset, 13th-month pay run, encryption of government IDs and bank numbers,
--   Self-Service document requests (COE, BIR 2316, payslip copy), announcements and policies with
--   acknowledgment, official business (OB) requests and half-day leave.
-- Import after 20261120_full_hr_modules.sql and 20261121_overtime_requests.sql. Safe to run more than once.
-- After importing, run once:  php tools/encrypt-sensitive-data.php --init   (creates HR_DATA_KEY in .env and encrypts existing rows)
SET NAMES utf8mb4;

USE hr3_maindbhr3;

-- ---- Permissions ----
INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'document.request',    'HR2', 'Request a COE, BIR 2316 or payslip copy'),
  (UUID(), 'document.manage',     'HR2', 'Issue or reject document requests'),
  (UUID(), 'announcement.manage', 'HR2', 'Post announcements and policies'),
  (UUID(), 'ob.request',          'HR3', 'File official business'),
  (UUID(), 'ob.approve',          'HR3', 'Approve or reject official business');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN ('document.request', 'ob.request')
WHERE r.name = 'Employee';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN ('announcement.manage', 'ob.approve')
WHERE r.name = 'Manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('ob.approve', 'document.manage', 'announcement.manage')
WHERE r.name = 'HR3 Admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'document.manage'
WHERE r.name = 'Payroll Officer';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p
  ON p.name IN ('document.request', 'document.manage', 'announcement.manage', 'ob.request', 'ob.approve')
WHERE r.name IN ('Admin', 'Super Admin');

-- ---- Half-day leave (HR3) ----
ALTER TABLE leave_requests
  MODIFY COLUMN total_days decimal(5,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS half_day enum('AM','PM') DEFAULT NULL AFTER end_date;

USE hr3_employeedbhr3;

-- ---- Applicant password reset (HR1 careers portal) ----
ALTER TABLE applicants
  ADD COLUMN IF NOT EXISTS reset_token_hash char(64) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS reset_expires_at datetime DEFAULT NULL;

-- ---- Encryption at rest: encrypted values are longer than the plain numbers ----
ALTER TABLE employee_government_ids
  MODIFY COLUMN sss_no varchar(255) DEFAULT NULL,
  MODIFY COLUMN philhealth_no varchar(255) DEFAULT NULL,
  MODIFY COLUMN pagibig_no varchar(255) DEFAULT NULL,
  MODIFY COLUMN tin varchar(255) DEFAULT NULL;
ALTER TABLE employee_bank_accounts MODIFY COLUMN account_no varchar(255) NOT NULL;
ALTER TABLE applicant_documents MODIFY COLUMN id_number varchar(255) DEFAULT NULL;

-- ---- 13th-month pay run (HR4) ----
ALTER TABLE payroll_periods
  ADD COLUMN IF NOT EXISTS run_type enum('Regular','13th Month') NOT NULL DEFAULT 'Regular' AFTER name;
ALTER TABLE payslips
  ADD COLUMN IF NOT EXISTS notes varchar(500) DEFAULT NULL;
INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('thirteenth_month_tax_exempt', 90000, '13th-month pay and other benefits that are tax-exempt per year (TRAIN law)');

-- ---- Self-Service document requests (HR2 ESS) ----
CREATE TABLE IF NOT EXISTS document_requests (
  request_id        char(36) NOT NULL,
  employee_id       char(36) NOT NULL,
  doc_type          enum('COE','BIR2316','PayslipCopy') NOT NULL,
  purpose           varchar(255) NOT NULL,
  include_salary    tinyint(1) NOT NULL DEFAULT 0,   -- COE only
  tax_year          smallint(6) DEFAULT NULL,         -- BIR 2316 only
  period_id         char(36) DEFAULT NULL,            -- payslip copy only
  status            enum('Pending','Ready','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  file_path         varchar(255) DEFAULT NULL,        -- BIR 2316: PDF uploaded by HR (private storage)
  issued_data       longtext DEFAULT NULL CHECK (issued_data IS NULL OR json_valid(issued_data)),  -- COE text as issued
  verification_code char(12) DEFAULT NULL,
  processed_by      char(36) DEFAULT NULL,
  processed_at      datetime DEFAULT NULL,
  note              varchar(500) DEFAULT NULL,
  created_at        datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (request_id),
  UNIQUE KEY verification_code (verification_code),
  KEY emp_status (employee_id, status),
  KEY status_created (status, created_at),
  CONSTRAINT fk_docreq_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---- Announcements and policies (HR2 ESS) ----
CREATE TABLE IF NOT EXISTS announcements (
  announcement_id char(36) NOT NULL,
  title           varchar(200) NOT NULL,
  body            text NOT NULL,
  category        enum('Announcement','Policy','Memo') NOT NULL DEFAULT 'Announcement',
  department_id   char(36) DEFAULT NULL,                -- NULL = everyone
  requires_ack    tinyint(1) NOT NULL DEFAULT 0,
  attachment_path varchar(255) DEFAULT NULL,            -- optional PDF (private storage)
  expires_on      date DEFAULT NULL,
  status          enum('Published','Archived') NOT NULL DEFAULT 'Published',
  posted_by       char(36) NOT NULL,
  posted_by_name  varchar(128) NOT NULL,
  published_at    datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (announcement_id),
  KEY status_dept (status, department_id, published_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS announcement_acknowledgments (
  announcement_id char(36) NOT NULL,
  employee_id     char(36) NOT NULL,
  acknowledged_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (announcement_id, employee_id),
  CONSTRAINT fk_ack_announcement FOREIGN KEY (announcement_id) REFERENCES announcements (announcement_id) ON DELETE CASCADE,
  CONSTRAINT fk_ack_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---- Official business (HR3) ----
CREATE TABLE IF NOT EXISTS ob_requests (
  request_id   char(36) NOT NULL,
  employee_id  char(36) NOT NULL,
  work_date    date NOT NULL,
  whole_day    tinyint(1) NOT NULL DEFAULT 0,
  start_at     datetime NOT NULL,
  end_at       datetime NOT NULL,
  hours        decimal(5,2) NOT NULL,
  destination  varchar(200) NOT NULL,
  purpose      varchar(500) NOT NULL,
  filed_late   tinyint(1) NOT NULL DEFAULT 0,
  status       enum('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  requested_by char(36) NOT NULL,
  reviewed_by  char(36) DEFAULT NULL,
  reviewed_at  datetime DEFAULT NULL,
  review_note  varchar(500) DEFAULT NULL,
  created_at   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (request_id),
  KEY emp_date (employee_id, work_date),
  KEY status_date (status, work_date),
  CONSTRAINT fk_ob_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
