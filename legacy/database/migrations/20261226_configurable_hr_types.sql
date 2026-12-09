-- Configurable HR4 business types: loans, benefits and separations.
-- Keep the entered type name on each record for history; inactive types remain readable.
SET NAMES utf8mb4;

UPDATE permissions SET description = 'Request an active company loan type' WHERE name = 'loan.request';
UPDATE permissions SET description = 'Configure loan types, enter agency loans, see every loan and stop deductions' WHERE name = 'loan.manage';

CREATE TABLE IF NOT EXISTS hr_loan_types (
  loan_type_id char(36) NOT NULL,
  name         varchar(100) NOT NULL,
  category     enum('Company','Government') NOT NULL,
  agency       varchar(100) NOT NULL DEFAULT 'None',
  account_code varchar(10) NOT NULL,
  is_active    tinyint(1) NOT NULL DEFAULT 1,
  created_at   datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (loan_type_id),
  UNIQUE KEY uq_hr_loan_type_name (name),
  KEY category_active (category, is_active),
  CONSTRAINT fk_hr_loan_type_account FOREIGN KEY (account_code) REFERENCES fin_accounts (account_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Keep the migration safe to rerun against an installation that already created the first draft of this table.
ALTER TABLE hr_loan_types MODIFY agency varchar(100) NOT NULL DEFAULT 'None';

INSERT IGNORE INTO hr_loan_types (loan_type_id, name, category, agency, account_code) VALUES
  (UUID(), 'Cash advance',                   'Company',    'None',     '1120'),
  (UUID(), 'Salary loan',                    'Company',    'None',     '1120'),
  (UUID(), 'SSS salary loan',                'Government', 'SSS',      '2115'),
  (UUID(), 'SSS calamity loan',              'Government', 'SSS',      '2115'),
  (UUID(), 'Pag-IBIG multi-purpose loan',    'Government', 'Pag-IBIG', '2135'),
  (UUID(), 'Pag-IBIG calamity loan',         'Government', 'Pag-IBIG', '2135');

ALTER TABLE employee_loans MODIFY loan_type varchar(100) NOT NULL;

CREATE TABLE IF NOT EXISTS hr_benefit_types (
  benefit_type_id char(36) NOT NULL,
  name            varchar(100) NOT NULL,
  is_active       tinyint(1) NOT NULL DEFAULT 1,
  created_at      datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (benefit_type_id),
  UNIQUE KEY uq_hr_benefit_type_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO hr_benefit_types (benefit_type_id, name) VALUES
  (UUID(), 'HMO'), (UUID(), 'Insurance'), (UUID(), 'Allowance'), (UUID(), 'Other');

ALTER TABLE benefit_plans MODIFY type varchar(100) NOT NULL DEFAULT 'HMO';

CREATE TABLE IF NOT EXISTS hr_separation_types (
  separation_type_id char(36) NOT NULL,
  name               varchar(100) NOT NULL,
  system_key         varchar(50) DEFAULT NULL,
  is_active          tinyint(1) NOT NULL DEFAULT 1,
  created_at         datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (separation_type_id),
  UNIQUE KEY uq_hr_separation_type_name (name),
  UNIQUE KEY uq_hr_separation_type_system_key (system_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO hr_separation_types (separation_type_id, name, system_key) VALUES
  (UUID(), 'Resignation', 'resignation'), (UUID(), 'Termination', NULL),
  (UUID(), 'End of Contract', 'end_of_contract'), (UUID(), 'Retirement', NULL);

ALTER TABLE separations MODIFY type varchar(100) NOT NULL;
