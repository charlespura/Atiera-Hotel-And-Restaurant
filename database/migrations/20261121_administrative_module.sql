-- ADM Administrative department: facilities reservation, documents and records (archiving),
-- legal management (contracts, permits, cases) and visitor management.
-- Import after 20261120_full_hr_modules.sql. Safe to run more than once.
SET NAMES utf8mb4;

USE hr3_maindbhr3;

INSERT IGNORE INTO roles (role_id, name, description) VALUES
  (UUID(), 'Administrative Officer', 'ADM: facilities, documents and records, legal, visitors');

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'facility.reserve', 'ADM', 'Book rooms, halls, equipment and vehicles'),
  (UUID(), 'facility.manage',  'ADM', 'Manage facilities and approve reservations'),
  (UUID(), 'records.view',     'ADM', 'View archived documents (by access level)'),
  (UUID(), 'records.manage',   'ADM', 'Upload, version, archive and dispose documents'),
  (UUID(), 'legal.view',       'ADM', 'View contracts, permits and cases'),
  (UUID(), 'legal.manage',     'ADM', 'Manage contracts, permits and cases'),
  (UUID(), 'visitor.register', 'ADM', 'Pre-register your own visitors'),
  (UUID(), 'visitor.manage',   'ADM', 'Check visitors in and out; full visitor log');

-- Every staff account: book facilities, see "All staff" documents, pre-register own visitors.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN ('facility.reserve', 'records.view', 'visitor.register')
WHERE r.name = 'Employee';

-- Managers: their department's documents and legal items.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN ('records.view', 'legal.view')
WHERE r.name = 'Manager';

-- Administrative Officer, Admin and Super Admin: the whole Administrative department.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.module = 'ADM'
WHERE r.name IN ('Administrative Officer', 'Admin', 'Super Admin');

USE hr3_employeedbhr3;

-- ---- Facilities reservation ----
CREATE TABLE IF NOT EXISTS facilities (
  facility_id char(36) NOT NULL,
  name        varchar(128) NOT NULL,
  type        enum('Room','Hall','Equipment','Vehicle') NOT NULL DEFAULT 'Room',
  location    varchar(128) DEFAULT NULL,
  capacity    smallint(6) DEFAULT NULL,
  description varchar(500) DEFAULT NULL,
  is_active   tinyint(1) NOT NULL DEFAULT 1,
  created_at  datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (facility_id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS facility_reservations (
  reservation_id char(36) NOT NULL,
  facility_id    char(36) NOT NULL,
  employee_id    char(36) NOT NULL,
  purpose        varchar(255) NOT NULL,
  start_at       datetime NOT NULL,
  end_at         datetime NOT NULL,
  attendees      smallint(6) DEFAULT NULL,
  status         enum('Pending','Approved','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  requested_by   char(36) NOT NULL,
  reviewed_by    char(36) DEFAULT NULL,
  reviewed_at    datetime DEFAULT NULL,
  review_note    varchar(500) DEFAULT NULL,
  created_at     datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (reservation_id),
  KEY facility_time (facility_id, start_at, end_at),
  KEY status_start (status, start_at),
  CONSTRAINT fk_resv_facility FOREIGN KEY (facility_id) REFERENCES facilities (facility_id),
  CONSTRAINT fk_resv_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO facilities (facility_id, name, type, location, capacity, description) VALUES
  (UUID(), 'Function Hall A', 'Hall', 'Ground floor', 200, 'Banquets, town halls and large trainings'),
  (UUID(), 'Training Room', 'Room', '2nd floor', 30, 'Classroom setup with whiteboard and TV'),
  (UUID(), 'Board Room', 'Room', '3rd floor', 12, 'Meetings and interviews'),
  (UUID(), 'Projector set', 'Equipment', 'Admin office', NULL, 'Projector, screen and speaker'),
  (UUID(), 'Hotel service van', 'Vehicle', 'Basement parking', 10, 'Official trips; driver assigned by Admin');

-- ---- Documents and records (archiving) ----
CREATE TABLE IF NOT EXISTS records_documents (
  document_id     char(36) NOT NULL,
  title           varchar(200) NOT NULL,
  category        enum('Policy','Contract','Permit','Memo','Form','Report','Employee file','Other') NOT NULL DEFAULT 'Other',
  description     varchar(500) DEFAULT NULL,
  department_id   char(36) DEFAULT NULL,
  access          enum('All staff','Department','Restricted') NOT NULL DEFAULT 'Department',
  retention_years smallint(6) DEFAULT NULL,
  dispose_after   date DEFAULT NULL,
  status          enum('Active','Archived','Disposed') NOT NULL DEFAULT 'Active',
  current_version smallint(6) NOT NULL DEFAULT 1,
  created_by      char(36) NOT NULL,
  created_at      datetime NOT NULL DEFAULT current_timestamp(),
  updated_at      datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (document_id),
  KEY status_category (status, category),
  KEY department (department_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS records_versions (
  version_id     char(36) NOT NULL,
  document_id    char(36) NOT NULL,
  version_no     smallint(6) NOT NULL,
  file_path      varchar(255) DEFAULT NULL,       -- private storage; NULL after disposal
  original_name  varchar(255) NOT NULL,
  file_size      int(11) NOT NULL DEFAULT 0,
  note           varchar(500) DEFAULT NULL,
  uploaded_by    char(36) NOT NULL,
  uploaded_by_name varchar(128) NOT NULL,
  created_at     datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (version_id),
  UNIQUE KEY document_version (document_id, version_no),
  CONSTRAINT fk_version_doc FOREIGN KEY (document_id) REFERENCES records_documents (document_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---- Legal management: contracts, permits and licenses, cases ----
CREATE TABLE IF NOT EXISTS legal_matters (
  matter_id        char(36) NOT NULL,
  type             enum('Contract','Permit','Case') NOT NULL,
  title            varchar(200) NOT NULL,
  counterparty     varchar(200) DEFAULT NULL,   -- supplier, agency or other party
  reference_no     varchar(100) DEFAULT NULL,
  department_id    char(36) DEFAULT NULL,
  start_date       date DEFAULT NULL,
  end_date         date DEFAULT NULL,           -- contract end, permit expiry or case deadline
  amount           decimal(14,2) DEFAULT NULL,  -- contract value
  next_action      varchar(255) DEFAULT NULL,   -- e.g. hearing, renewal filing
  next_action_date date DEFAULT NULL,
  status           enum('Open','Closed') NOT NULL DEFAULT 'Open',
  document_id      char(36) DEFAULT NULL,       -- linked file in Documents and records
  owner_name       varchar(128) NOT NULL,
  created_by       char(36) NOT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  updated_at       datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (matter_id),
  KEY type_status (type, status),
  KEY end_date (end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS legal_notes (
  note_id         char(36) NOT NULL,
  matter_id       char(36) NOT NULL,
  note            text NOT NULL,
  created_by_name varchar(128) NOT NULL,
  created_at      datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (note_id),
  KEY matter (matter_id, created_at),
  CONSTRAINT fk_note_matter FOREIGN KEY (matter_id) REFERENCES legal_matters (matter_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ---- Visitor management ----
CREATE TABLE IF NOT EXISTS visitors (
  visit_id         char(36) NOT NULL,
  visitor_name     varchar(128) NOT NULL,
  company          varchar(128) DEFAULT NULL,
  phone            varchar(32) DEFAULT NULL,
  purpose          varchar(255) NOT NULL,
  host_employee_id char(36) DEFAULT NULL,
  host_name        varchar(128) NOT NULL,
  expected_at      datetime NOT NULL,
  checked_in_at    datetime DEFAULT NULL,
  checked_out_at   datetime DEFAULT NULL,
  badge_no         varchar(20) DEFAULT NULL,
  id_type          varchar(40) DEFAULT NULL,      -- type of ID shown only; the ID number is not stored
  status           enum('Expected','Inside','Left','Cancelled') NOT NULL DEFAULT 'Expected',
  source           enum('Manual','Interview') NOT NULL DEFAULT 'Manual',
  source_id        char(36) DEFAULT NULL,         -- interviews.interview_id for applicants
  registered_by    char(36) NOT NULL,
  created_at       datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (visit_id),
  KEY expected (expected_at),
  KEY status (status),
  KEY source (source, source_id),
  CONSTRAINT fk_visit_host FOREIGN KEY (host_employee_id) REFERENCES employees (employee_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
