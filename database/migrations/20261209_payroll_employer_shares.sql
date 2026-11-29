-- =====================================================================
-- HR4 payroll: the employer's share of SSS (with EC), PhilHealth and Pag-IBIG on every payslip.
-- Until now payroll worked out only what is deducted from the employee. The remittance reports
-- (20261212_remittances_year_end.sql) and the FIN journal need the employer share as well: FIN posts it
-- as Employer contributions (5110) and adds it to the SSS, PhilHealth and Pag-IBIG payables.
-- Rates are payroll settings (Payroll → Rates and tax table). Verify them against the latest circulars.
-- Import after 20261127_logistics1_financials.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE payslips
  ADD COLUMN IF NOT EXISTS sss_msc decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'SSS monthly salary credit used' AFTER pagibig,
  ADD COLUMN IF NOT EXISTS sss_er decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'SSS employer share (this payslip)' AFTER sss_msc,
  ADD COLUMN IF NOT EXISTS sss_ec decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Employees Compensation, paid by the employer' AFTER sss_er,
  ADD COLUMN IF NOT EXISTS philhealth_er decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'PhilHealth employer share' AFTER sss_ec,
  ADD COLUMN IF NOT EXISTS pagibig_er decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Pag-IBIG employer share' AFTER philhealth_er;

-- 2025 rates: SSS 15% of the monthly salary credit (employee 5%, employer 10%), EC ₱10 below a ₱15,000 credit and
-- ₱30 from ₱15,000; credits above ₱20,000 go to the Mandatory Provident Fund (MPF). PhilHealth 5% shared equally.
-- Pag-IBIG 2% + 2% of up to ₱10,000.
INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('sss_employer_rate',        0.10,  'SSS employer share of monthly salary credit (10%)'),
  ('sss_ec_threshold',         15000, 'SSS EC: monthly salary credit from which EC is the higher amount'),
  ('sss_ec_low',               10,    'SSS EC per month below the threshold'),
  ('sss_ec_high',              30,    'SSS EC per month from the threshold'),
  ('sss_mpf_threshold',        20000, 'SSS: monthly salary credit above this goes to the MPF (WISP)'),
  ('philhealth_employer_rate', 0.025, 'PhilHealth employer share (half of 5%)'),
  ('pagibig_employer_rate',    0.02,  'Pag-IBIG employer share (2%)');
