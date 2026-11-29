-- HR4 Diagnostic Scheduling (annual physical exam / executive check-up).
-- Employee files a request → HR approves and the system emails a referral slip to the partner clinic →
-- HR confirms the endorsement (or reschedules / moves it to another clinic) → the employee uploads the
-- routing slip after the check-up → HR encodes the clinic's statement of account (SOA) and closes it.
-- See docs/diagnostic-scheduling.md. Import after 20261207_login_security.sql. Safe to run more than once.
SET NAMES utf8mb4;

USE hr3_maindbhr3;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'diagnostic.request', 'HR4', 'File diagnostic / annual physical exam schedule requests'),
  (UUID(), 'diagnostic.approve', 'HR4', 'Approve, return, reschedule and endorse diagnostic requests'),
  (UUID(), 'diagnostic.setup',   'HR4', 'Set up partner clinics, packages and referral slip signatories'),
  (UUID(), 'diagnostic.bill',    'HR4', 'Encode clinic billing (SOA) and view diagnostic reports');

-- Every staff account has the Employee role, so everyone can file their own check-up request.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'diagnostic.request'
WHERE r.name = 'Employee';

-- HR (the same roles that manage Benefits) runs the whole process for the company.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r
JOIN permissions p ON p.name IN ('diagnostic.request', 'diagnostic.approve', 'diagnostic.setup', 'diagnostic.bill')
WHERE r.name IN ('Admin', 'Super Admin');

USE hr3_employeedbhr3;

-- Partner diagnostic clinics (one row per branch). The branch email receives the referral slip.
CREATE TABLE IF NOT EXISTS diag_branches (
  branch_id   char(36) NOT NULL,
  code        varchar(20) NOT NULL,
  name        varchar(120) NOT NULL,
  region      varchar(80) NOT NULL,
  contact_no  varchar(40) NOT NULL,
  email       varchar(160) NOT NULL,
  address     varchar(255) NOT NULL,
  is_active   tinyint(1) NOT NULL DEFAULT 1,
  created_at  datetime NOT NULL DEFAULT current_timestamp(),
  updated_at  datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (branch_id),
  UNIQUE KEY code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Check-up packages. tier decides who gets it: Manager (managers and up), Supervisor, Staff (everyone else).
CREATE TABLE IF NOT EXISTS diag_packages (
  package_id  char(36) NOT NULL,
  code        varchar(10) NOT NULL,
  name        varchar(120) NOT NULL,
  tier        enum('Manager','Supervisor','Staff') NOT NULL,
  tests       text NOT NULL,                 -- one test per line, printed on the referral slip
  is_active   tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (package_id),
  UNIQUE KEY code (code),
  UNIQUE KEY tier (tier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS diag_requests (
  request_id        char(36) NOT NULL,
  seq               int unsigned NOT NULL AUTO_INCREMENT,  -- running number in the Ref #
  ref_no            varchar(32) DEFAULT NULL,              -- DS + YYMMDD + department code + 7-digit series
  employee_id       char(36) NOT NULL,
  department_id     char(36) DEFAULT NULL,                 -- cost center
  branch_id         char(36) NOT NULL,
  schedule_date     date NOT NULL,
  -- Copied from the employee profile when filed, so the slip and reports keep what was true then.
  patient_name      varchar(160) NOT NULL,                 -- Last name, First name Middle initial
  age               tinyint unsigned NOT NULL,
  gender            varchar(16) NOT NULL,
  position_title    varchar(128) NOT NULL,
  cost_center       varchar(128) NOT NULL,
  mobile            varchar(32) NOT NULL,
  email             varchar(160) NOT NULL,
  package_id        char(36) DEFAULT NULL,
  status            enum('For Approval','Approved - Pending Confirmation','Confirmed / Endorsed','Completed','Billed / Closed','Returned','Cancelled')
                    NOT NULL DEFAULT 'For Approval',
  latest_note       varchar(500) DEFAULT NULL,             -- "Latest remarks / audit note"
  proposed_date     date DEFAULT NULL,                     -- HR's new date when returned for the patient to confirm
  referral_file     varchar(120) DEFAULT NULL,             -- private storage path of the referral slip PDF
  referral_sent_to  varchar(255) DEFAULT NULL,
  signatory_name    varchar(160) DEFAULT NULL,
  approved_by       char(36) DEFAULT NULL,
  approved_at       datetime DEFAULT NULL,
  endorsed_by       char(36) DEFAULT NULL,
  endorsed_at       datetime DEFAULT NULL,
  actual_checkup_date date DEFAULT NULL,
  routing_slip_file varchar(120) DEFAULT NULL,
  routing_slip_name varchar(160) DEFAULT NULL,
  completed_at      datetime DEFAULT NULL,
  soa_ref           varchar(40) DEFAULT NULL,
  soa_date          date DEFAULT NULL,
  soa_amount        decimal(12,2) DEFAULT NULL,
  soa_due_date      date DEFAULT NULL,
  billed_by         char(36) DEFAULT NULL,
  billed_at         datetime DEFAULT NULL,
  created_by        char(36) NOT NULL,
  created_at        datetime NOT NULL DEFAULT current_timestamp(),
  updated_at        datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (request_id),
  UNIQUE KEY seq (seq),
  UNIQUE KEY ref_no (ref_no),
  KEY emp_status (employee_id, status),
  KEY status_date (status, schedule_date),
  KEY branch (branch_id),
  CONSTRAINT fk_diag_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE,
  CONSTRAINT fk_diag_branch FOREIGN KEY (branch_id) REFERENCES diag_branches (branch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Every step of a request, newest last (the detail page shows it as a history).
CREATE TABLE IF NOT EXISTS diag_request_events (
  event_id    char(36) NOT NULL,
  request_id  char(36) NOT NULL,
  action      varchar(40) NOT NULL,
  note        varchar(500) DEFAULT NULL,
  actor_id    char(36) DEFAULT NULL,
  created_at  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (event_id),
  KEY request (request_id, created_at),
  CONSTRAINT fk_diag_event_request FOREIGN KEY (request_id) REFERENCES diag_requests (request_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Sample partner clinics (fictional; .example addresses never receive mail). HR edits them in Setup.
INSERT IGNORE INTO diag_branches (branch_id, code, name, region, contact_no, email, address, is_active) VALUES
  (UUID(), 'CF-CUBAO',   'CareFirst Diagnostics - Cubao',      'NCR - Quezon City', '(02) 8912-3401', 'cubao.referrals@carefirst-diagnostics.example',
   '3F Aurora Tower, Aurora Blvd., Cubao, Quezon City', 1),
  (UUID(), 'CF-ORTIGAS', 'CareFirst Diagnostics - Ortigas',    'NCR - Pasig',       '(02) 8634-2210', 'ortigas.referrals@carefirst-diagnostics.example',
   'G/F Emerald Plaza, Emerald Ave., Ortigas Center, Pasig City', 1),
  (UUID(), 'CF-BGC',     'CareFirst Diagnostics - BGC',        'NCR - Taguig',      '(02) 8856-7720', 'bgc.referrals@carefirst-diagnostics.example',
   '2F One Parkway, 28th St., Bonifacio Global City, Taguig', 1),
  (UUID(), 'MS-ERMITA',  'MetroScan Medical Center - Ermita',  'NCR - Manila',      '(02) 8521-0098', 'ermita.corporate@metroscan-medical.example',
   '1450 M.H. del Pilar St., Ermita, Manila', 1),
  (UUID(), 'MS-ALABANG', 'MetroScan Medical Center - Alabang', 'NCR - Muntinlupa',  '(02) 8809-4415', 'alabang.corporate@metroscan-medical.example',
   'Madrigal Business Park, Alabang, Muntinlupa City', 0);

-- Packages. A and B follow the spec (managers / supervisors); C is the hotel's standard APE, which also
-- covers the food-handler tests kitchen, F&B and housekeeping staff need for their health certificate.
INSERT IGNORE INTO diag_packages (package_id, code, name, tier, tests) VALUES
  (UUID(), 'A', 'Package A - Executive', 'Manager',
   'Complete blood count (CBC) with platelet\nFasting blood sugar (FBS) and HbA1c\nLipid profile\nCreatinine and blood uric acid\nSGPT / ALT\nUrinalysis\nChest X-ray (PA view)\nResting ECG\nTreadmill stress test\nWhole abdomen ultrasound\nEye and visual acuity exam\nPhysical exam by internist'),
  (UUID(), 'B', 'Package B - Supervisor', 'Supervisor',
   'Complete blood count (CBC)\nFasting blood sugar (FBS)\nLipid profile\nCreatinine\nSGPT / ALT\nUrinalysis\nFecalysis\nChest X-ray (PA view)\nResting ECG\nPhysical exam'),
  (UUID(), 'C', 'Package C - Standard APE / Food handler', 'Staff',
   'Complete blood count (CBC)\nUrinalysis\nFecalysis (food handler)\nChest X-ray (PA view)\nHepatitis B surface antigen screening\nDrug test (methamphetamine and THC)\nPhysical and dental exam');

-- Settings (edited on Diagnostic Scheduling → Setup). The signatory defaults to the employee whose position is HR Manager.
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('diag_signatory_employee', COALESCE((SELECT e.employee_id FROM employees e JOIN positions p ON p.position_id = e.position_id
                                         WHERE p.title = 'HR Manager' AND e.status IN (1, 2) ORDER BY e.created_at LIMIT 1), ''),
   'Employee who signs referral slips (HR Manager)'),
  ('diag_signatory_signature', '', 'E-signature image of the signatory (private storage path)'),
  ('diag_alt_signatory_name',  'General Manager', 'Signs instead when the signatory is the patient'),
  ('diag_alt_signatory_title', 'General Manager, ATIERA Hotel & Restaurant', 'Title of the alternate signatory'),
  ('diag_alt_signature',       '', 'E-signature image of the alternate signatory (private storage path)'),
  ('diag_cc_emails',           'hr.benefits@atiera.example', 'HR addresses copied on every referral email (comma separated)'),
  ('diag_clinic_inbox',        '', 'Extra clinic addresses that receive every referral (comma separated, optional)'),
  ('diag_bill_to',             'ATIERA Hotel & Restaurant', 'Company name the clinic bills');
