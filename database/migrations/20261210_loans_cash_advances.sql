-- =====================================================================
-- HR4 Loans and cash advances (public/loans/, app/Support/loans.php).
--
-- Company loans (cash advance, salary loan): the employee asks in Self-Service, HR approves, Finance
-- releases the money in FIN → Payments (Dr 1120 Advances to employees), and every payroll deducts one
-- installment until it is paid. No interest; at most one month's salary over up to 12 payrolls (settings).
-- Government loans (SSS, Pag-IBIG): the payroll officer enters the monthly amortization from the
-- agency's billing; payroll deducts half of it each semi-monthly payroll and FIN adds it to the SSS or
-- Pag-IBIG loans payable, which the remittance reports list.
-- An unpaid company loan is deducted from final pay when the employee leaves.
-- Import after 20261209_payroll_employer_shares.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'loan.request', 'HR4', 'Ask for a cash advance or salary loan'),
  (UUID(), 'loan.approve', 'HR4', 'Approve or reject company loans and cash advances'),
  (UUID(), 'loan.manage',  'HR4', 'Enter SSS and Pag-IBIG loans, see every loan, stop deductions');

-- Everyone can ask for their own; the HR head (Admin) approves; the payroll officer keeps the loan list.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'loan.request' WHERE r.name = 'Employee';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'loan.manage' WHERE r.name = 'Payroll Officer';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('loan.request', 'loan.approve', 'loan.manage')
WHERE r.name IN ('Admin', 'Super Admin');

CREATE TABLE IF NOT EXISTS employee_loans (
  loan_id       char(36)      NOT NULL,
  loan_no       varchar(20)   NOT NULL,
  employee_id   char(36)      NOT NULL,
  loan_type     enum('Cash advance','Salary loan','SSS salary loan','SSS calamity loan','Pag-IBIG multi-purpose loan','Pag-IBIG calamity loan') NOT NULL,
  principal     decimal(12,2) NOT NULL,             -- company: amount lent; government: balance still to pay through payroll
  installment   decimal(12,2) NOT NULL,             -- deducted from each semi-monthly payroll
  installments  smallint      NOT NULL,
  reference_no  varchar(40)   DEFAULT NULL,         -- SSS or Pag-IBIG loan number
  reason        varchar(500)  DEFAULT NULL,
  start_date    date          DEFAULT NULL,         -- payrolls ending on or after this date deduct it
  status        enum('Pending','Approved','Rejected','Cancelled','Active','Paid','Stopped') NOT NULL DEFAULT 'Pending',
  requested_by  char(36)      DEFAULT NULL,
  reviewed_by   char(36)      DEFAULT NULL,
  reviewed_at   datetime      DEFAULT NULL,
  review_note   varchar(500)  DEFAULT NULL,
  released_at   datetime      DEFAULT NULL,         -- company loans: when Finance paid out the money
  closed_at     datetime      DEFAULT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (loan_id),
  UNIQUE KEY loan_no (loan_no),
  KEY emp_status (employee_id, status),
  KEY status (status),
  CONSTRAINT fk_loan_emp FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One row per loan per payslip (removed with the payslip when payroll is recomputed), or per final pay.
CREATE TABLE IF NOT EXISTS employee_loan_deductions (
  deduction_id   char(36)      NOT NULL,
  loan_id        char(36)      NOT NULL,
  payslip_id     char(36)      DEFAULT NULL,
  period_id      char(36)      DEFAULT NULL,
  separation_id  char(36)      DEFAULT NULL,
  amount         decimal(12,2) NOT NULL,
  created_at     datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (deduction_id),
  UNIQUE KEY loan_payslip (loan_id, payslip_id),
  KEY period (period_id),
  CONSTRAINT fk_loan_ded_loan FOREIGN KEY (loan_id) REFERENCES employee_loans (loan_id) ON DELETE CASCADE,
  CONSTRAINT fk_loan_ded_slip FOREIGN KEY (payslip_id) REFERENCES payslips (payslip_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

ALTER TABLE payslips
  ADD COLUMN IF NOT EXISTS loan_deductions decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'Loan and cash advance installments' AFTER benefit_deductions;

-- FIN pays out company loans like any other voucher.
ALTER TABLE fin_vouchers
  MODIFY payee_type enum('Supplier','Payroll','Employee claim','Final pay','Employee loan') NOT NULL;

INSERT IGNORE INTO fin_accounts (account_code, name, type, is_cash, description) VALUES
  ('2115', 'SSS loans payable',      'Liability', 0, 'SSS salary and calamity loan amortizations deducted from pay'),
  ('2135', 'Pag-IBIG loans payable', 'Liability', 0, 'Pag-IBIG multi-purpose and calamity loan amortizations deducted from pay');

INSERT IGNORE INTO payroll_settings (setting_key, value, label) VALUES
  ('loan_max_salary_months', 1,  'Company loans: most an employee may borrow, in months of salary'),
  ('loan_max_installments',  12, 'Company loans: most payrolls to pay one back over (semi-monthly)');
