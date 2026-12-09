-- =====================================================================
-- HR4 government remittance reports and the year-end tax adjustment (app/Support/remittances.php,
-- public/payroll/remittances.php).
--   Monthly: SSS contribution list (R3 layout) and SSS loan list, PhilHealth RF-1, Pag-IBIG MCRF and loan
--            list, BIR 1601-C, all from released payslips; PDF and Excel through the protected exports.
--   Yearly:  BIR alphalist of employees (1604-C schedule) with tax due vs withheld.
--   Year-end adjustment: the last regular payroll of December works out each employee's tax for the whole
--            year (annual table below) and withholds the shortfall or refunds the excess (payslips.tax_adjustment).
-- Import after 20261211_service_charge.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE payslips
  ADD COLUMN IF NOT EXISTS tax_adjustment decimal(12,2) NOT NULL DEFAULT 0
    COMMENT 'Year-end adjustment: + more tax withheld, - refund (last December payroll)' AFTER withholding_tax;

-- TRAIN law annual income tax table (2023 onwards): tax = base + rate x (taxable - lower bound).
CREATE TABLE IF NOT EXISTS annual_tax_brackets (
  bracket_id  char(36)      NOT NULL,
  lower_bound decimal(14,2) NOT NULL,
  base_tax    decimal(14,2) NOT NULL,
  rate        decimal(6,4)  NOT NULL,
  PRIMARY KEY (bracket_id),
  UNIQUE KEY lower_bound (lower_bound)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO annual_tax_brackets (bracket_id, lower_bound, base_tax, rate) VALUES
  (UUID(), 0,          0,          0),
  (UUID(), 250000,     0,          0.15),
  (UUID(), 400000,     22500,      0.20),
  (UUID(), 800000,     102500,     0.25),
  (UUID(), 2000000,    402500,     0.30),
  (UUID(), 8000000,    2202500,    0.35);

INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('year_end_adjustment', 1, 'Year-end tax adjustment in the last December payroll (1 = yes, 0 = no)');

-- The employer's registration numbers printed on every report (Payroll → Remittances → Employer details).
INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('employer_name',          'ATIERA Hotel & Restaurant', 'Registered employer name on remittance reports'),
  ('employer_address',       '',                          'Registered business address'),
  ('employer_tin',           '',                          'Employer TIN (BIR), e.g. 000-000-000-00000'),
  ('employer_rdo',           '',                          'BIR Revenue District Office code'),
  ('employer_sss_no',        '',                          'SSS employer number'),
  ('employer_philhealth_no', '',                          'PhilHealth employer number (PEN)'),
  ('employer_pagibig_no',    '',                          'Pag-IBIG employer ID');
