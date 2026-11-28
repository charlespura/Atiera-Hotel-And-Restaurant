-- LOG1 Logistics 1 (suppliers, procurement, warehouse and inventory, assets and maintenance,
-- logistics documents) and FIN Financials (general ledger, receivables, payables and
-- disbursement, budgets, reports). Both departments are integrated with HR and ADM through
-- these shared tables, not through APIs.
-- Import after 20261121_administrative_module.sql. Safe to run more than once.
SET NAMES utf8mb4;

USE hr3_maindbhr3;

-- ---------------------------------------------------------------------
-- Roles and permissions
-- ---------------------------------------------------------------------
INSERT IGNORE INTO roles (role_id, name, description) VALUES
  (UUID(), 'Procurement Officer', 'LOG1: suppliers, quotations and purchase orders'),
  (UUID(), 'Inventory Officer',   'LOG1: storerooms, receiving, issuing, assets and maintenance'),
  (UUID(), 'Accountant',          'FIN: journal entries, supplier bills, receivables and budget checks'),
  (UUID(), 'Finance Manager',     'FIN: approves payments, large POs, journal entries, budgets and over-budget spending');
UPDATE roles SET description = 'FIN cashier: releases payments (payroll, claims, suppliers) and records collections' WHERE name = 'Finance';

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'supplier.manage',          'LOG1', 'Add suppliers; accredit, blacklist or deactivate them'),
  (UUID(), 'purchase.request',         'LOG1', 'Create purchase requests for your department'),
  (UUID(), 'purchase.approve',         'LOG1', 'Approve your department''s purchase requests (department head)'),
  (UUID(), 'purchase.order',           'LOG1', 'Record supplier quotations and create purchase orders'),
  (UUID(), 'purchase.po.approve',      'LOG1', 'Approve purchase orders at or above the PO approval limit'),
  (UUID(), 'inventory.view',           'LOG1', 'View items and stock levels'),
  (UUID(), 'inventory.request',        'LOG1', 'Request items from a storeroom for your department'),
  (UUID(), 'inventory.manage',         'LOG1', 'Receive deliveries, issue stock, adjust and count'),
  (UUID(), 'asset.view',               'LOG1', 'View assets (own, department or all)'),
  (UUID(), 'asset.manage',             'LOG1', 'Register, assign and return assets; sign the Logistics clearance'),
  (UUID(), 'maintenance.request',      'LOG1', 'Report a broken asset or room item'),
  (UUID(), 'maintenance.manage',       'LOG1', 'Assign, work on and complete maintenance work orders'),
  (UUID(), 'logistics.documents.view', 'LOG1', 'Track logistics documents and attach files'),
  (UUID(), 'ledger.view',              'FIN',  'View the chart of accounts, journal and general ledger'),
  (UUID(), 'ledger.post',              'FIN',  'Prepare manual journal entries'),
  (UUID(), 'ledger.approve',           'FIN',  'Post manual journal entries prepared by others; manage the chart of accounts'),
  (UUID(), 'receivables.manage',       'FIN',  'Customers, sales invoices and collections (official receipts)'),
  (UUID(), 'payables.manage',          'FIN',  'Record supplier bills (3-way match) and prepare payment vouchers'),
  (UUID(), 'disbursement.approve',     'FIN',  'Approve payment vouchers'),
  (UUID(), 'disbursement.release',     'FIN',  'Release approved payments: payroll, claims, final pay and suppliers'),
  (UUID(), 'budget.view',              'FIN',  'View budgets and what is left (own department or all)'),
  (UUID(), 'budget.check',             'FIN',  'Do the Finance budget check on purchase requests'),
  (UUID(), 'budget.manage',            'FIN',  'Set department budgets'),
  (UUID(), 'budget.override',          'FIN',  'Allow spending over budget, with a written reason'),
  (UUID(), 'fin.reports.view',         'FIN',  'Financial statements, aging, budget vs actual and tax reports');

-- Every staff account: report broken items, see assets issued to them.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN ('maintenance.request', 'asset.view')
WHERE r.name = 'Employee';

-- Department heads: request, approve and track their department's purchases, stock and budget.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN (
  'purchase.request', 'purchase.approve', 'inventory.view', 'inventory.request', 'asset.view', 'maintenance.request',
  'budget.view', 'logistics.documents.view')
WHERE r.name = 'Manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'supplier.manage', 'purchase.request', 'purchase.order', 'inventory.view', 'asset.view', 'logistics.documents.view', 'budget.view')
WHERE r.name = 'Procurement Officer';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'purchase.request', 'inventory.view', 'inventory.request', 'inventory.manage', 'asset.view', 'asset.manage',
  'maintenance.request', 'maintenance.manage', 'logistics.documents.view')
WHERE r.name = 'Inventory Officer';
-- The Inventory Officer signs the HR4 Logistics clearance (assets returned).
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'separation.clearance.sign'
WHERE r.name = 'Inventory Officer';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'ledger.view', 'ledger.post', 'receivables.manage', 'payables.manage', 'budget.view', 'budget.check', 'fin.reports.view',
  'logistics.documents.view', 'inventory.view')
WHERE r.name = 'Accountant';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON (p.module = 'FIN' OR p.name IN (
  'purchase.po.approve', 'logistics.documents.view', 'inventory.view', 'asset.view'))
WHERE r.name = 'Finance Manager';

-- Finance (cashier) keeps claims.pay and payroll.release from the HR migration.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'disbursement.release', 'receivables.manage', 'ledger.view', 'budget.view', 'fin.reports.view')
WHERE r.name = 'Finance';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.module IN ('LOG1', 'FIN')
WHERE r.name IN ('Admin', 'Super Admin');

-- The cross-team APIs were removed on 2026-11-27; drop their stale health rows.
SET @hb := (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'api_heartbeat');
SET @sql := IF(@hb > 0, "DELETE FROM api_heartbeat WHERE api_name IN ('claimsApi.php','core1ApiShift.php','core2ApiShift.php','TimeandAttendance.php','timesheetApi.php','scheduleApi.php.php','scheduleManagerApi.php')", 'DO 0');
PREPARE hb_cleanup FROM @sql; EXECUTE hb_cleanup; DEALLOCATE PREPARE hb_cleanup;

-- Claims paid in FIN record who paid and when (columns the old claims API also used).
ALTER TABLE claims
  ADD COLUMN IF NOT EXISTS paid_by varchar(100) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS paid_at datetime DEFAULT NULL;

USE hr3_employeedbhr3;

-- ---------------------------------------------------------------------
-- Links into existing HR and ADM tables
-- ---------------------------------------------------------------------
ALTER TABLE clearance_items MODIFY COLUMN area enum('Department','HR3','IT','Payroll','Finance','Logistics') NOT NULL;
ALTER TABLE separations ADD COLUMN IF NOT EXISTS final_pay_paid_at datetime DEFAULT NULL;
ALTER TABLE job_requisitions
  ADD COLUMN IF NOT EXISTS budget_override_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS budget_override_reason varchar(500) DEFAULT NULL;
ALTER TABLE legal_matters ADD COLUMN IF NOT EXISTS supplier_id char(36) DEFAULT NULL;
ALTER TABLE legal_matters ADD INDEX IF NOT EXISTS supplier (supplier_id);

-- ---------------------------------------------------------------------
-- Shared settings and document numbers (PR-2026-0001, PO-..., JE-...)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS erp_settings (
  setting_key varchar(64)  NOT NULL,
  value       varchar(255) NOT NULL,
  description varchar(255) DEFAULT NULL,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('vat_rate',          '0.12',  'VAT rate on purchases from VAT-registered suppliers and on sales'),
  ('po_approval_from',  '50000', 'Purchase orders at or above this net amount (PHP) also need the Finance Manager'),
  ('three_quotes_from', '50000', 'Purchases at or above this estimate (PHP) need 3 supplier quotations'),
  ('invoice_tolerance', '1.00',  'Allowed difference (PHP) between a supplier invoice and the received value'),
  ('fin_go_live',       DATE_FORMAT(CURDATE(), '%Y-%m-%d'), 'HR payments released before this date were paid outside FIN and are not copied into the ledger');

CREATE TABLE IF NOT EXISTS erp_sequences (
  prefix  varchar(8) NOT NULL,
  year    smallint   NOT NULL,
  last_no int        NOT NULL DEFAULT 0,
  PRIMARY KEY (prefix, year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- FIN: chart of accounts and journal
-- =====================================================================
CREATE TABLE IF NOT EXISTS fin_accounts (
  account_code varchar(10)  NOT NULL,
  name         varchar(128) NOT NULL,
  type         enum('Asset','Liability','Equity','Revenue','Expense') NOT NULL,
  is_cash      tinyint(1)   NOT NULL DEFAULT 0,
  is_active    tinyint(1)   NOT NULL DEFAULT 1,
  description  varchar(255) DEFAULT NULL,
  PRIMARY KEY (account_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- A hotel and restaurant chart of accounts. Code ranges: 1 assets, 2 liabilities, 3 equity,
-- 4 revenue, 5 expenses. The system posts to these codes, so rename them but don't delete them.
INSERT IGNORE INTO fin_accounts (account_code, name, type, is_cash, description) VALUES
  ('1000', 'Cash on hand',                          'Asset', 1, 'Cashier and front desk cash'),
  ('1010', 'Cash in bank',                          'Asset', 1, 'Main operating bank account'),
  ('1020', 'Petty cash fund',                       'Asset', 1, NULL),
  ('1100', 'Accounts receivable - guests',          'Asset', 0, 'Guest ledger (Core 1 folios)'),
  ('1110', 'Accounts receivable - city ledger',     'Asset', 0, 'Corporate accounts, travel agencies, events'),
  ('1120', 'Advances to employees',                 'Asset', 0, NULL),
  ('1200', 'Inventory - food',                      'Asset', 0, NULL),
  ('1210', 'Inventory - beverage',                  'Asset', 0, NULL),
  ('1220', 'Inventory - housekeeping and amenities','Asset', 0, 'Guest amenities, cleaning supplies, linen'),
  ('1230', 'Inventory - engineering and general',   'Asset', 0, 'Spare parts, office and other supplies'),
  ('1300', 'Input VAT',                             'Asset', 0, 'VAT paid on purchases'),
  ('1310', 'Prepaid expenses',                      'Asset', 0, NULL),
  ('1500', 'Property and equipment',                'Asset', 0, 'Building improvements, vehicles, kitchen equipment'),
  ('1510', 'Furniture, fixtures and equipment',     'Asset', 0, NULL),
  ('1590', 'Accumulated depreciation',              'Asset', 0, 'Contra asset'),
  ('2000', 'Accounts payable - trade',              'Liability', 0, 'Supplier invoices to pay'),
  ('2010', 'Goods received not invoiced',           'Liability', 0, 'Received from suppliers, invoice not yet recorded'),
  ('2100', 'Salaries payable',                      'Liability', 0, NULL),
  ('2110', 'SSS contributions payable',             'Liability', 0, NULL),
  ('2120', 'PhilHealth contributions payable',      'Liability', 0, NULL),
  ('2130', 'Pag-IBIG contributions payable',        'Liability', 0, NULL),
  ('2140', 'Withholding tax payable - compensation','Liability', 0, 'BIR 1601-C'),
  ('2150', 'Withholding tax payable - expanded',    'Liability', 0, 'BIR 1601-EQ / 2307 to suppliers'),
  ('2160', 'Other payroll deductions payable',      'Liability', 0, 'Benefit and other deductions from pay'),
  ('2200', 'Output VAT payable',                    'Liability', 0, 'VAT charged on sales'),
  ('2300', 'Guest deposits and advance payments',   'Liability', 0, 'Room and event deposits'),
  ('2400', 'Accrued expenses',                      'Liability', 0, NULL),
  ('3000', 'Owner''s capital',                      'Equity', 0, NULL),
  ('3100', 'Retained earnings',                     'Equity', 0, NULL),
  ('4000', 'Room revenue',                          'Revenue', 0, NULL),
  ('4100', 'Food revenue',                          'Revenue', 0, NULL),
  ('4110', 'Beverage revenue',                      'Revenue', 0, NULL),
  ('4200', 'Banquet and events revenue',            'Revenue', 0, NULL),
  ('4300', 'Other operating revenue',               'Revenue', 0, 'Transport, laundry, spa and other services'),
  ('4900', 'Other income',                          'Revenue', 0, NULL),
  ('5000', 'Cost of food sold',                     'Expense', 0, NULL),
  ('5010', 'Cost of beverage sold',                 'Expense', 0, NULL),
  ('5100', 'Salaries and wages',                    'Expense', 0, 'Payroll and final pay'),
  ('5105', '13th month pay',                        'Expense', 0, NULL),
  ('5110', 'Employer contributions',                'Expense', 0, 'SSS, PhilHealth, Pag-IBIG employer share'),
  ('5120', 'Employee benefits',                     'Expense', 0, 'HMO and other benefits'),
  ('5140', 'Employee reimbursements',               'Expense', 0, 'Approved HR3 claims'),
  ('5200', 'Housekeeping supplies and amenities',   'Expense', 0, NULL),
  ('5210', 'Linen',                                 'Expense', 0, NULL),
  ('5300', 'Repairs and maintenance',               'Expense', 0, NULL),
  ('5310', 'Engineering supplies',                  'Expense', 0, NULL),
  ('5400', 'Utilities',                             'Expense', 0, 'Electricity, water, internet'),
  ('5500', 'Office supplies',                       'Expense', 0, NULL),
  ('5600', 'Transportation and fuel',               'Expense', 0, NULL),
  ('5700', 'Depreciation',                          'Expense', 0, NULL),
  ('5800', 'Training and development',              'Expense', 0, NULL),
  ('5900', 'Miscellaneous expense',                 'Expense', 0, 'Includes small invoice price differences'),
  ('5910', 'Inventory losses and adjustments',      'Expense', 0, 'Stock count differences, spoilage');

CREATE TABLE IF NOT EXISTS fin_journal (
  entry_id    char(36)     NOT NULL,
  entry_no    varchar(20)  NOT NULL,
  entry_date  date         NOT NULL,
  description varchar(255) NOT NULL,
  source      varchar(32)  NOT NULL DEFAULT 'Manual',  -- Manual, Payroll, Claim, Final pay, Receiving, Supplier bill, Payment, Stock issue, ...
  source_id   char(36)     DEFAULT NULL,               -- the record that caused it; one entry per system event
  status      enum('Draft','Posted','Void') NOT NULL DEFAULT 'Posted',
  created_by  char(36)     DEFAULT NULL,               -- NULL: written by the system
  approved_by char(36)     DEFAULT NULL,
  posted_at   datetime     DEFAULT NULL,
  created_at  datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (entry_id),
  UNIQUE KEY entry_no (entry_no),
  UNIQUE KEY one_per_event (source, source_id),
  KEY date_status (entry_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_journal_lines (
  line_id       char(36)      NOT NULL,
  entry_id      char(36)      NOT NULL,
  account_code  varchar(10)   NOT NULL,
  department_id char(36)      DEFAULT NULL,
  debit         decimal(14,2) NOT NULL DEFAULT 0,
  credit        decimal(14,2) NOT NULL DEFAULT 0,
  memo          varchar(255)  DEFAULT NULL,
  PRIMARY KEY (line_id),
  KEY entry (entry_id),
  KEY account_dept (account_code, department_id),
  CONSTRAINT fk_jl_entry   FOREIGN KEY (entry_id)     REFERENCES fin_journal (entry_id) ON DELETE CASCADE,
  CONSTRAINT fk_jl_account FOREIGN KEY (account_code) REFERENCES fin_accounts (account_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- FIN: budgets. Usage = commitments (approved PRs and POs not yet billed) + actual spending
-- (bills, payroll, claims). Available = budget - usage.
-- =====================================================================
CREATE TABLE IF NOT EXISTS fin_budgets (
  budget_id     char(36)      NOT NULL,
  fiscal_year   smallint      NOT NULL,
  department_id char(36)      NOT NULL,
  account_code  varchar(10)   NOT NULL,
  amount        decimal(14,2) NOT NULL DEFAULT 0,
  notes         varchar(255)  DEFAULT NULL,
  updated_by    char(36)      DEFAULT NULL,
  updated_at    datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (budget_id),
  UNIQUE KEY year_dept_account (fiscal_year, department_id, account_code),
  CONSTRAINT fk_budget_account FOREIGN KEY (account_code) REFERENCES fin_accounts (account_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_budget_usage (
  usage_id      char(36)      NOT NULL,
  fiscal_year   smallint      NOT NULL,
  department_id char(36)      NOT NULL,
  account_code  varchar(10)   NOT NULL,
  amount        decimal(14,2) NOT NULL,
  kind          enum('Committed','Actual') NOT NULL,
  source        varchar(32)   NOT NULL,   -- purchase_requests, purchase_orders, fin_bills, fin_vouchers
  source_id     char(36)      NOT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (usage_id),
  KEY lookup (fiscal_year, department_id, account_code),
  KEY source (source, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_budget_overrides (
  override_id   char(36)      NOT NULL,
  source        varchar(32)   NOT NULL,
  source_id     char(36)      NOT NULL,
  department_id char(36)      NOT NULL,
  account_code  varchar(10)   NOT NULL,
  amount        decimal(14,2) NOT NULL,   -- what was needed
  available     decimal(14,2) NOT NULL,   -- what was left at the time
  reason        varchar(500)  NOT NULL,
  approved_by   char(36)      NOT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (override_id),
  KEY source (source, source_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- FIN: receivables (city ledger customers, sales invoices, collections)
-- =====================================================================
CREATE TABLE IF NOT EXISTS fin_customers (
  customer_id    char(36)      NOT NULL,
  code           varchar(20)   NOT NULL,
  name           varchar(160)  NOT NULL,
  type           enum('Corporate','Travel agency','Government','Individual','Other') NOT NULL DEFAULT 'Corporate',
  contact_person varchar(128)  DEFAULT NULL,
  email          varchar(128)  DEFAULT NULL,
  phone          varchar(40)   DEFAULT NULL,
  address        varchar(255)  DEFAULT NULL,
  tin            varchar(20)   DEFAULT NULL,
  credit_limit   decimal(14,2) NOT NULL DEFAULT 0,
  terms_days     smallint      NOT NULL DEFAULT 30,
  is_active      tinyint(1)    NOT NULL DEFAULT 1,
  created_at     datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (customer_id),
  UNIQUE KEY code (code),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_invoices (
  invoice_id   char(36)      NOT NULL,
  invoice_no   varchar(20)   NOT NULL,
  customer_id  char(36)      NOT NULL,
  invoice_date date          NOT NULL,
  due_date     date          NOT NULL,
  description  varchar(255)  NOT NULL,
  source       varchar(32)   NOT NULL DEFAULT 'Manual',  -- later: Core 1 folio, Core 2 banquet
  source_id    char(36)      DEFAULT NULL,
  net_amount   decimal(14,2) NOT NULL,
  vat_amount   decimal(14,2) NOT NULL DEFAULT 0,
  total        decimal(14,2) NOT NULL,
  paid_amount  decimal(14,2) NOT NULL DEFAULT 0,
  status       enum('Unpaid','Partially paid','Paid','Void') NOT NULL DEFAULT 'Unpaid',
  created_by   char(36)      NOT NULL,
  created_at   datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (invoice_id),
  UNIQUE KEY invoice_no (invoice_no),
  KEY customer_status (customer_id, status),
  CONSTRAINT fk_inv_customer FOREIGN KEY (customer_id) REFERENCES fin_customers (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_invoice_lines (
  line_id       char(36)      NOT NULL,
  invoice_id    char(36)      NOT NULL,
  description   varchar(255)  NOT NULL,
  account_code  varchar(10)   NOT NULL,
  department_id char(36)      DEFAULT NULL,
  amount        decimal(14,2) NOT NULL,  -- before VAT
  PRIMARY KEY (line_id),
  KEY invoice (invoice_id),
  CONSTRAINT fk_invl_invoice FOREIGN KEY (invoice_id) REFERENCES fin_invoices (invoice_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fin_collections (
  collection_id   char(36)      NOT NULL,
  receipt_no      varchar(20)   NOT NULL,
  customer_id     char(36)      NOT NULL,
  invoice_id      char(36)      DEFAULT NULL,
  received_date   date          NOT NULL,
  amount          decimal(14,2) NOT NULL,
  method          enum('Cash','Check','Bank transfer','Card','E-wallet') NOT NULL DEFAULT 'Cash',
  reference_no    varchar(64)   DEFAULT NULL,
  deposit_account varchar(10)   NOT NULL DEFAULT '1010',
  notes           varchar(255)  DEFAULT NULL,
  received_by     char(36)      NOT NULL,
  created_at      datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (collection_id),
  UNIQUE KEY receipt_no (receipt_no),
  KEY invoice (invoice_id),
  CONSTRAINT fk_col_customer FOREIGN KEY (customer_id) REFERENCES fin_customers (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- LOG1: suppliers
-- =====================================================================
CREATE TABLE IF NOT EXISTS suppliers (
  supplier_id        char(36)     NOT NULL,
  code               varchar(20)  NOT NULL,
  name               varchar(160) NOT NULL,
  category           enum('Food & beverage','Housekeeping & linen','Engineering & maintenance','Office & IT','Services','Other') NOT NULL DEFAULT 'Other',
  contact_person     varchar(128) DEFAULT NULL,
  phone              varchar(40)  DEFAULT NULL,
  email              varchar(128) DEFAULT NULL,
  address            varchar(255) DEFAULT NULL,
  tin                varchar(20)  DEFAULT NULL,
  vat_registered     tinyint(1)   NOT NULL DEFAULT 1,
  ewt_rate           decimal(5,4) NOT NULL DEFAULT 0.0100,  -- expanded withholding: 1% goods, 2% services
  payment_terms_days smallint     NOT NULL DEFAULT 30,
  status             enum('Pending','Accredited','Blacklisted','Inactive') NOT NULL DEFAULT 'Pending',
  status_note        varchar(500) DEFAULT NULL,
  reviewed_by        char(36)     DEFAULT NULL,
  reviewed_at        datetime     DEFAULT NULL,
  created_by         char(36)     NOT NULL,
  created_at         datetime     NOT NULL DEFAULT current_timestamp(),
  updated_at         datetime     NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (supplier_id),
  UNIQUE KEY code (code),
  UNIQUE KEY name (name),
  KEY status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- LOG1: warehouse and inventory (weighted average cost)
-- =====================================================================
CREATE TABLE IF NOT EXISTS storerooms (
  storeroom_id  char(36)     NOT NULL,
  name          varchar(128) NOT NULL,
  department_id char(36)     DEFAULT NULL,
  is_active     tinyint(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (storeroom_id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO storerooms (storeroom_id, name) VALUES
  (UUID(), 'Main warehouse'),
  (UUID(), 'Kitchen storeroom'),
  (UUID(), 'Bar storeroom'),
  (UUID(), 'Housekeeping linen room'),
  (UUID(), 'Engineering store');

CREATE TABLE IF NOT EXISTS inventory_items (
  item_id       char(36)      NOT NULL,
  sku           varchar(32)   NOT NULL,
  name          varchar(160)  NOT NULL,
  category      enum('Food','Beverage','Guest amenities','Housekeeping supplies','Linen','Engineering parts','Office supplies','Other') NOT NULL DEFAULT 'Other',
  unit          varchar(16)   NOT NULL DEFAULT 'pc',
  reorder_level decimal(12,3) NOT NULL DEFAULT 0,
  avg_cost      decimal(12,4) NOT NULL DEFAULT 0,
  is_active     tinyint(1)    NOT NULL DEFAULT 1,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (item_id),
  UNIQUE KEY sku (sku),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS inventory_stock (
  item_id      char(36)      NOT NULL,
  storeroom_id char(36)      NOT NULL,
  qty          decimal(12,3) NOT NULL DEFAULT 0,
  PRIMARY KEY (item_id, storeroom_id),
  CONSTRAINT fk_stock_item FOREIGN KEY (item_id) REFERENCES inventory_items (item_id),
  CONSTRAINT fk_stock_room FOREIGN KEY (storeroom_id) REFERENCES storerooms (storeroom_id),
  CONSTRAINT stock_not_negative CHECK (qty >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
  movement_id   char(36)      NOT NULL,
  item_id       char(36)      NOT NULL,
  storeroom_id  char(36)      NOT NULL,
  type          enum('Receive','Issue','Adjustment','Transfer') NOT NULL,
  qty           decimal(12,3) NOT NULL,             -- + in, - out
  unit_cost     decimal(12,4) NOT NULL DEFAULT 0,
  total_cost    decimal(14,2) NOT NULL DEFAULT 0,
  department_id char(36)      DEFAULT NULL,         -- department charged for an issue
  ref_type      varchar(32)   DEFAULT NULL,         -- receiving_reports, stock_requests, maintenance_orders, count
  ref_id        char(36)      DEFAULT NULL,
  ref_no        varchar(20)   DEFAULT NULL,
  note          varchar(255)  DEFAULT NULL,
  created_by    char(36)      DEFAULT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (movement_id),
  KEY item_time (item_id, created_at),
  KEY ref (ref_type, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Department requests to a storeroom (issue slip).
CREATE TABLE IF NOT EXISTS stock_requests (
  request_id    char(36)     NOT NULL,
  request_no    varchar(20)  NOT NULL,
  department_id char(36)     NOT NULL,
  employee_id   char(36)     NOT NULL,              -- requester
  storeroom_id  char(36)     NOT NULL,
  purpose       varchar(255) NOT NULL,
  status        enum('Pending','Partially issued','Issued','Rejected','Cancelled') NOT NULL DEFAULT 'Pending',
  reviewed_by   char(36)     DEFAULT NULL,
  reviewed_at   datetime     DEFAULT NULL,
  review_note   varchar(500) DEFAULT NULL,
  created_at    datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (request_id),
  UNIQUE KEY request_no (request_no),
  KEY status (status),
  CONSTRAINT fk_sreq_room FOREIGN KEY (storeroom_id) REFERENCES storerooms (storeroom_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS stock_request_lines (
  line_id       char(36)      NOT NULL,
  request_id    char(36)      NOT NULL,
  item_id       char(36)      NOT NULL,
  qty_requested decimal(12,3) NOT NULL,
  qty_issued    decimal(12,3) NOT NULL DEFAULT 0,
  PRIMARY KEY (line_id),
  KEY request (request_id),
  CONSTRAINT fk_srl_request FOREIGN KEY (request_id) REFERENCES stock_requests (request_id) ON DELETE CASCADE,
  CONSTRAINT fk_srl_item FOREIGN KEY (item_id) REFERENCES inventory_items (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- LOG1: procurement. PR -> department head -> Finance budget check -> quotations -> PO
-- (Finance Manager approves POs from the limit) -> receiving -> FIN supplier bill -> payment.
-- =====================================================================
CREATE TABLE IF NOT EXISTS purchase_requests (
  pr_id           char(36)      NOT NULL,
  pr_no           varchar(20)   NOT NULL,
  department_id   char(36)      NOT NULL,
  employee_id     char(36)      NOT NULL,   -- requester
  purpose         varchar(255)  NOT NULL,
  needed_by       date          DEFAULT NULL,
  estimated_total decimal(14,2) NOT NULL DEFAULT 0,
  status          enum('Pending','Budget check','Approved','Rejected','Cancelled','Ordered') NOT NULL DEFAULT 'Pending',
  manager_by      char(36)      DEFAULT NULL,
  manager_at      datetime      DEFAULT NULL,
  budget_by       char(36)      DEFAULT NULL,
  budget_at       datetime      DEFAULT NULL,
  over_budget     tinyint(1)    NOT NULL DEFAULT 0,
  review_note     varchar(500)  DEFAULT NULL,
  created_by      char(36)      NOT NULL,
  created_at      datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at      datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (pr_id),
  UNIQUE KEY pr_no (pr_no),
  KEY dept_status (department_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS purchase_request_lines (
  line_id       char(36)      NOT NULL,
  pr_id         char(36)      NOT NULL,
  item_id       char(36)      DEFAULT NULL,  -- NULL: not a stock item (service, equipment)
  description   varchar(255)  NOT NULL,
  unit          varchar(16)   NOT NULL DEFAULT 'pc',
  qty           decimal(12,3) NOT NULL,
  est_unit_cost decimal(12,2) NOT NULL DEFAULT 0,
  account_code  varchar(10)   NOT NULL,      -- budget / expense account charged
  PRIMARY KEY (line_id),
  KEY pr (pr_id),
  CONSTRAINT fk_prl_pr FOREIGN KEY (pr_id) REFERENCES purchase_requests (pr_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS supplier_quotes (
  quote_id      char(36)      NOT NULL,
  pr_id         char(36)      NOT NULL,
  supplier_id   char(36)      NOT NULL,
  amount        decimal(14,2) NOT NULL,      -- quoted total before VAT
  delivery_days smallint      DEFAULT NULL,
  notes         varchar(255)  DEFAULT NULL,
  created_by    char(36)      NOT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (quote_id),
  UNIQUE KEY one_per_supplier (pr_id, supplier_id),
  CONSTRAINT fk_quote_pr FOREIGN KEY (pr_id) REFERENCES purchase_requests (pr_id) ON DELETE CASCADE,
  CONSTRAINT fk_quote_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS purchase_orders (
  po_id         char(36)      NOT NULL,
  po_no         varchar(20)   NOT NULL,
  pr_id         char(36)      DEFAULT NULL,
  supplier_id   char(36)      NOT NULL,
  department_id char(36)      NOT NULL,
  order_date    date          NOT NULL,
  expected_date date          DEFAULT NULL,
  net_total     decimal(14,2) NOT NULL DEFAULT 0,
  vat_total     decimal(14,2) NOT NULL DEFAULT 0,
  total         decimal(14,2) NOT NULL DEFAULT 0,
  status        enum('Pending approval','Issued','Partially received','Received','Closed','Cancelled') NOT NULL DEFAULT 'Pending approval',
  notes         varchar(500)  DEFAULT NULL,
  created_by    char(36)      NOT NULL,
  approved_by   char(36)      DEFAULT NULL,
  approved_at   datetime      DEFAULT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at    datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (po_id),
  UNIQUE KEY po_no (po_no),
  KEY supplier_status (supplier_id, status),
  CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS purchase_order_lines (
  line_id      char(36)      NOT NULL,
  po_id        char(36)      NOT NULL,
  item_id      char(36)      DEFAULT NULL,
  description  varchar(255)  NOT NULL,
  unit         varchar(16)   NOT NULL DEFAULT 'pc',
  qty          decimal(12,3) NOT NULL,
  unit_price   decimal(12,2) NOT NULL,        -- before VAT
  qty_received decimal(12,3) NOT NULL DEFAULT 0,
  account_code varchar(10)   NOT NULL,        -- expense or asset account for non-stock lines; budget account
  PRIMARY KEY (line_id),
  KEY po (po_id),
  CONSTRAINT fk_pol_po FOREIGN KEY (po_id) REFERENCES purchase_orders (po_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS receiving_reports (
  rr_id               char(36)      NOT NULL,
  rr_no               varchar(20)   NOT NULL,
  po_id               char(36)      NOT NULL,
  storeroom_id        char(36)      NOT NULL,
  received_date       date          NOT NULL,
  delivery_receipt_no varchar(64)   DEFAULT NULL,
  quality_rating      tinyint       NOT NULL DEFAULT 5,   -- 1 (poor) to 5 (excellent), feeds the supplier rating
  on_time             tinyint(1)    NOT NULL DEFAULT 1,
  total_value         decimal(14,2) NOT NULL DEFAULT 0,   -- received qty x PO price, before VAT
  bill_id             char(36)      DEFAULT NULL,         -- FIN bill that covers this delivery
  notes               varchar(255)  DEFAULT NULL,
  received_by         char(36)      NOT NULL,
  created_at          datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (rr_id),
  UNIQUE KEY rr_no (rr_no),
  KEY po (po_id),
  CONSTRAINT fk_rr_po FOREIGN KEY (po_id) REFERENCES purchase_orders (po_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS receiving_lines (
  line_id    char(36)      NOT NULL,
  rr_id      char(36)      NOT NULL,
  po_line_id char(36)      NOT NULL,
  qty        decimal(12,3) NOT NULL,
  unit_price decimal(12,2) NOT NULL,
  PRIMARY KEY (line_id),
  KEY rr (rr_id),
  CONSTRAINT fk_rl_rr FOREIGN KEY (rr_id) REFERENCES receiving_reports (rr_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- FIN: payables (supplier bills) and disbursement (payment vouchers)
-- =====================================================================
CREATE TABLE IF NOT EXISTS fin_bills (
  bill_id             char(36)      NOT NULL,
  bill_no             varchar(20)   NOT NULL,
  supplier_id         char(36)      NOT NULL,
  po_id               char(36)      DEFAULT NULL,        -- NULL: direct bill (utilities, services)
  supplier_invoice_no varchar(64)   NOT NULL,
  invoice_date        date          NOT NULL,
  due_date            date          NOT NULL,
  department_id       char(36)      NOT NULL,
  account_code        varchar(10)   DEFAULT NULL,        -- direct bills: expense account
  description         varchar(255)  NOT NULL,
  received_value      decimal(14,2) NOT NULL DEFAULT 0,  -- PO bills: value of the deliveries covered
  net_amount          decimal(14,2) NOT NULL,
  vat_amount          decimal(14,2) NOT NULL DEFAULT 0,
  gross_amount        decimal(14,2) NOT NULL,
  ewt_amount          decimal(14,2) NOT NULL DEFAULT 0,  -- withheld at payment (BIR 2307)
  match_status        enum('Matched','No PO') NOT NULL DEFAULT 'Matched',
  status              enum('Open','Paid','Void') NOT NULL DEFAULT 'Open',
  created_by          char(36)      NOT NULL,
  created_at          datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (bill_id),
  UNIQUE KEY bill_no (bill_no),
  UNIQUE KEY supplier_invoice (supplier_id, supplier_invoice_no),
  KEY status_due (status, due_date),
  CONSTRAINT fk_bill_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- One voucher per thing to pay. Supplier vouchers need the Finance Manager's approval; payroll,
-- claims and final pay arrive already approved in HR and only need to be released.
CREATE TABLE IF NOT EXISTS fin_vouchers (
  voucher_id    char(36)      NOT NULL,
  voucher_no    varchar(20)   NOT NULL,
  payee_type    enum('Supplier','Payroll','Employee claim','Final pay') NOT NULL,
  payee_name    varchar(160)  NOT NULL,
  source_type   varchar(32)   NOT NULL,   -- fin_bills, payroll_periods, claims, separations
  source_id     char(36)      NOT NULL,
  department_id char(36)      DEFAULT NULL,
  description   varchar(255)  NOT NULL,
  gross_amount  decimal(14,2) NOT NULL,
  ewt_amount    decimal(14,2) NOT NULL DEFAULT 0,
  net_amount    decimal(14,2) NOT NULL,   -- what leaves the bank
  status        enum('Pending approval','Approved','Released','Rejected','Void') NOT NULL DEFAULT 'Pending approval',
  method        enum('Cash','Check','Bank transfer','E-wallet') DEFAULT NULL,
  reference_no  varchar(64)   DEFAULT NULL,
  cash_account  varchar(10)   DEFAULT NULL,
  note          varchar(500)  DEFAULT NULL,
  prepared_by   char(36)      DEFAULT NULL,  -- NULL: created by the system from HR
  approved_by   char(36)      DEFAULT NULL,
  approved_at   datetime      DEFAULT NULL,
  released_by   char(36)      DEFAULT NULL,
  released_at   datetime      DEFAULT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (voucher_id),
  UNIQUE KEY voucher_no (voucher_no),
  UNIQUE KEY one_per_source (source_type, source_id),
  KEY status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- LOG1: assets and maintenance
-- =====================================================================
CREATE TABLE IF NOT EXISTS assets (
  asset_id               char(36)      NOT NULL,
  asset_tag              varchar(20)   NOT NULL,
  name                   varchar(160)  NOT NULL,
  category               enum('Furniture & fixtures','Kitchen equipment','Room equipment','IT equipment','Vehicle','Uniform & tools','Other') NOT NULL DEFAULT 'Other',
  serial_no              varchar(64)   DEFAULT NULL,
  location               varchar(128)  DEFAULT NULL,   -- room number, outlet, office
  department_id          char(36)      DEFAULT NULL,
  employee_id            char(36)      DEFAULT NULL,   -- issued to this employee (blocks their Logistics clearance)
  supplier_id            char(36)      DEFAULT NULL,
  po_id                  char(36)      DEFAULT NULL,
  purchase_date          date          DEFAULT NULL,
  cost                   decimal(14,2) NOT NULL DEFAULT 0,
  useful_life_months     smallint      DEFAULT NULL,
  status                 enum('In use','In storage','Under repair','Disposed') NOT NULL DEFAULT 'In storage',
  item_condition         enum('Good','Fair','Poor') NOT NULL DEFAULT 'Good',
  maintenance_every_days smallint      DEFAULT NULL,
  next_maintenance       date          DEFAULT NULL,
  notes                  varchar(500)  DEFAULT NULL,
  created_at             datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at             datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (asset_id),
  UNIQUE KEY asset_tag (asset_tag),
  KEY employee (employee_id),
  KEY department (department_id),
  KEY next_maintenance (next_maintenance)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS asset_assignments (
  assignment_id    char(36)     NOT NULL,
  asset_id         char(36)     NOT NULL,
  employee_id      char(36)     NOT NULL,
  issued_at        datetime     NOT NULL DEFAULT current_timestamp(),
  issued_by        char(36)     NOT NULL,
  returned_at      datetime     DEFAULT NULL,
  returned_by      char(36)     DEFAULT NULL,
  return_condition enum('Good','Fair','Poor','Lost') DEFAULT NULL,
  note             varchar(255) DEFAULT NULL,
  PRIMARY KEY (assignment_id),
  KEY asset (asset_id),
  KEY employee (employee_id),
  CONSTRAINT fk_aa_asset FOREIGN KEY (asset_id) REFERENCES assets (asset_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS maintenance_orders (
  wo_id         char(36)      NOT NULL,
  wo_no         varchar(20)   NOT NULL,
  asset_id      char(36)      DEFAULT NULL,
  location      varchar(128)  DEFAULT NULL,
  department_id char(36)      DEFAULT NULL,   -- charged for parts used
  employee_id   char(36)      NOT NULL,       -- reported by
  type          enum('Repair','Preventive') NOT NULL DEFAULT 'Repair',
  priority      enum('Low','Medium','High','Urgent') NOT NULL DEFAULT 'Medium',
  issue         varchar(500)  NOT NULL,
  status        enum('Open','In progress','Done','Cancelled') NOT NULL DEFAULT 'Open',
  assigned_to   char(36)      DEFAULT NULL,   -- employee who does the work
  resolution    varchar(500)  DEFAULT NULL,
  parts_cost    decimal(12,2) NOT NULL DEFAULT 0,
  completed_at  datetime      DEFAULT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at    datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (wo_id),
  UNIQUE KEY wo_no (wo_no),
  KEY status_priority (status, priority),
  KEY asset (asset_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- LOG1: files attached to any logistics document (quotation, delivery receipt, invoice scan)
-- =====================================================================
CREATE TABLE IF NOT EXISTS log_attachments (
  attachment_id      char(36)     NOT NULL,
  ref_type           varchar(32)  NOT NULL,
  ref_id             char(36)     NOT NULL,
  title              varchar(200) NOT NULL,
  file_path          varchar(255) NOT NULL,
  original_name      varchar(255) NOT NULL,
  file_size          int          NOT NULL DEFAULT 0,
  record_document_id char(36)     DEFAULT NULL,   -- copy filed in ADM Documents and records
  uploaded_by        char(36)     NOT NULL,
  uploaded_by_name   varchar(128) NOT NULL,
  created_at         datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (attachment_id),
  KEY ref (ref_type, ref_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
