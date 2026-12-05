-- Sample data for LOG1 Logistics 1 and FIN Financials. Import after 20261120_full_hr_seed.sql,
-- 20261121_administrative_seed.sql and database/migrations/20261127_logistics1_financials.sql.
-- Remove with 20261127_log1_fin_seed_remove.sql (run it before 20261120_full_hr_seed_remove.sql).
-- Every amount here also has its journal entry, so the trial balance and budgets add up.
--
-- Password for each listed account: Demo@12345
--   demo.procurement   Procurement Officer (Logistics)   demo.inventory   Inventory Officer (Logistics)
--   demo.accountant    Accountant (Finance)              demo.finmanager  Finance Manager (Finance)
--   demo.finance       Finance / cashier (already added by the HR seed)
--   demo.manager       Kitchen head: requests and approves Kitchen purchases (already added by the HR seed)
SET NAMES utf8mb4;
SET @pw = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; -- Demo@12345
SET @y = YEAR(CURDATE());

INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('dept-logistics', 'LOG', 'Logistics', 'Purchasing, storerooms and assets');
INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('pos-procurement', 'PRO', 'Procurement Officer', 'SG-2', 48, 'dept-logistics'),
  ('pos-storekeeper', 'STK', 'Storekeeper', 'SG-2', 48, 'dept-logistics'),
  ('pos-finmanager', 'FMG', 'Finance Manager', 'SG-4', 40, 'dept-finance');

INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at) VALUES
  ('user-procurement', 'demo.procurement', 'procurement@demo.atiera.test', @pw, 1, 1, NOW(), NOW()),
  ('user-inventory',   'demo.inventory',   'inventory@demo.atiera.test',   @pw, 1, 1, NOW(), NOW()),
  ('user-accountant',  'demo.accountant',  'accountant@demo.atiera.test',  @pw, 1, 1, NOW(), NOW()),
  ('user-finmanager',  'demo.finmanager',  'finmanager@demo.atiera.test',  @pw, 1, 1, NOW(), NOW());
INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('user-procurement', 'Pia',   'Procurement', 'Asia/Manila', 'en'),
  ('user-inventory',   'Iggy',  'Storekeeper', 'Asia/Manila', 'en'),
  ('user-accountant',  'Alma',  'Accountant',  'Asia/Manila', 'en'),
  ('user-finmanager',  'Felix', 'Fin. Manager', 'Asia/Manila', 'en');
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT d.user_id, r.role_id
  FROM (SELECT 'user-procurement' user_id, 'Procurement Officer' role UNION ALL
        SELECT 'user-inventory', 'Inventory Officer' UNION ALL
        SELECT 'user-accountant', 'Accountant' UNION ALL
        SELECT 'user-finmanager', 'Finance Manager' UNION ALL
        SELECT 'user-procurement', 'Employee' UNION ALL
        SELECT 'user-inventory', 'Employee' UNION ALL
        SELECT 'user-accountant', 'Employee' UNION ALL
        SELECT 'user-finmanager', 'Employee') d
  JOIN roles r ON r.name = d.role;

INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date,
                              department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT e.employee_id, e.code, e.first_name, e.last_name, e.gender, e.email, '09170000000', '2024-08-01', e.dept, e.pos,
       (SELECT contract_type_id FROM contract_types WHERE name = 'Regular' LIMIT 1), 1, 'PHP', e.salary, e.user_id
  FROM (SELECT 'emp-procurement' employee_id, 'EMP-011' code, 'Pia' first_name, 'Procurement' last_name, 'Female' gender, 'procurement@demo.atiera.test' email,
               'dept-logistics' dept, 'pos-procurement' pos, 26000 salary, 'user-procurement' user_id
        UNION ALL SELECT 'emp-inventory', 'EMP-012', 'Iggy', 'Storekeeper', 'Male', 'inventory@demo.atiera.test', 'dept-logistics', 'pos-storekeeper', 22000, 'user-inventory'
        UNION ALL SELECT 'emp-accountant', 'EMP-013', 'Alma', 'Accountant', 'Female', 'accountant@demo.atiera.test', 'dept-finance', 'pos-accountant', 30000, 'user-accountant'
        UNION ALL SELECT 'emp-finmanager', 'EMP-014', 'Felix', 'Fin. Manager', 'Male', 'finmanager@demo.atiera.test', 'dept-finance', 'pos-finmanager', 52000, 'user-finmanager') e;

-- ---------------------------------------------------------------------
-- Suppliers (one still waiting for accreditation)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO suppliers (supplier_id, code, name, category, contact_person, phone, email, address, tin, vat_registered, ewt_rate, payment_terms_days, status, status_note, reviewed_by, reviewed_at, created_by) VALUES
  ('sup-produce', 'SUP-01', 'Fresh Harvest Produce', 'Food & beverage', 'Lorna Cruz', '09171112222', 'orders@freshharvest.demo', 'Balintawak Market, Quezon City', '201-555-001-000', 1, 0.0100, 15, 'Accredited', 'BIR 2303 and business permit checked', 'user-procurement', NOW(), 'user-procurement'),
  ('sup-meat', 'SUP-02', 'Metro Meat Supply', 'Food & beverage', 'Ramon Tan', '09173334444', 'sales@metromeat.demo', 'Pasig City', '201-555-002-000', 1, 0.0100, 30, 'Accredited', 'BIR 2303, business permit and NMIS accreditation checked', 'user-procurement', NOW(), 'user-procurement'),
  ('sup-clean', 'SUP-03', 'CleanPro Hotel Supplies', 'Housekeeping & linen', 'Grace Lim', '09175556666', 'hello@cleanpro.demo', 'Makati City', '201-555-003-000', 1, 0.0100, 30, 'Accredited', 'Documents checked', 'user-procurement', NOW(), 'user-procurement'),
  ('sup-cool', 'SUP-04', 'CoolTech Aircon Services', 'Engineering & maintenance', 'Jun Reyes', '09177778888', 'service@cooltech.demo', 'Mandaluyong City', '201-555-004-000', 1, 0.0200, 30, 'Accredited', 'Documents checked', 'user-procurement', NOW(), 'user-procurement'),
  ('sup-new', 'SUP-05', 'Island Coffee Roasters', 'Food & beverage', 'Bea Santos', '09179990000', 'beans@islandcoffee.demo', 'Batangas', NULL, 0, 0.0100, 7, 'Pending', NULL, NULL, NULL, 'user-procurement');

-- ADM Legal: the linen contract from the Administrative seed now belongs to a LOG1 supplier.
UPDATE legal_matters SET supplier_id = 'sup-clean' WHERE matter_id = 'legal-linen';

-- ---------------------------------------------------------------------
-- Items and opening stock (posted: Dr inventory, Cr 3000 Owner's capital)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO inventory_items (item_id, sku, name, category, unit, reorder_level, avg_cost) VALUES
  ('item-rice',    'ITM-01', 'Jasmine rice',          'Food',                  'kg',   50,  52.0000),
  ('item-chicken', 'ITM-02', 'Chicken breast',        'Food',                  'kg',   20, 210.0000),
  ('item-oil',     'ITM-03', 'Cooking oil',           'Food',                  'L',    20,  95.0000),
  ('item-coffee',  'ITM-04', 'Coffee beans',          'Beverage',              'kg',    5, 780.0000),
  ('item-shampoo', 'ITM-05', 'Shampoo sachet',        'Guest amenities',       'pc',  300,   6.5000),
  ('item-soap',    'ITM-06', 'Bath soap 25g',         'Guest amenities',       'pc',  300,   8.0000),
  ('item-tissue',  'ITM-07', 'Toilet paper roll',     'Housekeeping supplies', 'roll', 200, 14.0000),
  ('item-towel',   'ITM-08', 'Bath towel, white',     'Linen',                 'pc',   40, 320.0000),
  ('item-filter',  'ITM-09', 'Aircon filter 1.5HP',   'Engineering parts',     'pc',   10, 450.0000),
  ('item-paper',   'ITM-10', 'Bond paper A4',         'Office supplies',       'ream', 10, 240.0000);

INSERT IGNORE INTO inventory_stock (item_id, storeroom_id, qty)
SELECT s.item_id, r.storeroom_id, s.qty FROM (
        SELECT 'item-rice' item_id, 'Kitchen storeroom' room, 80 qty UNION ALL
        SELECT 'item-chicken', 'Kitchen storeroom', 12 UNION ALL
        SELECT 'item-oil', 'Kitchen storeroom', 30 UNION ALL
        SELECT 'item-coffee', 'Bar storeroom', 4 UNION ALL
        SELECT 'item-shampoo', 'Housekeeping linen room', 600 UNION ALL
        SELECT 'item-soap', 'Housekeeping linen room', 250 UNION ALL
        SELECT 'item-tissue', 'Housekeeping linen room', 400 UNION ALL
        SELECT 'item-towel', 'Housekeeping linen room', 60 UNION ALL
        SELECT 'item-filter', 'Engineering store', 6 UNION ALL
        SELECT 'item-paper', 'Main warehouse', 25) s
  JOIN storerooms r ON r.name = s.room;

INSERT IGNORE INTO stock_movements (movement_id, item_id, storeroom_id, type, qty, unit_cost, total_cost, ref_type, note, created_by)
SELECT CONCAT('move-', s.item_id), s.item_id, s.storeroom_id, 'Receive', s.qty, i.avg_cost, ROUND(s.qty * i.avg_cost, 2), 'opening', 'Opening stock', 'user-inventory'
  FROM inventory_stock s JOIN inventory_items i ON i.item_id = s.item_id WHERE s.item_id LIKE 'item-%';

-- Opening balances: bank 2,000,000 and the stock above.
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, approved_by, posted_at) VALUES
  ('je-opening', 'JE-0001', DATE_FORMAT(CURDATE(), '%Y-01-01'), 'Opening balances: bank and storeroom stock', 'Opening balance', 'opening', 'Posted', 'user-accountant', 'user-finmanager', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, debit, credit, memo) VALUES
  ('jl-open-bank', 'je-opening', '1010', 2000000, 0, 'Opening bank balance');
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, debit, credit, memo)
SELECT CONCAT('jl-open-', a.account), 'je-opening', a.account, a.value, 0, 'Opening stock'
  FROM (SELECT CASE i.category WHEN 'Food' THEN '1200' WHEN 'Beverage' THEN '1210' WHEN 'Guest amenities' THEN '1220' WHEN 'Housekeeping supplies' THEN '1220' WHEN 'Linen' THEN '1220' ELSE '1230' END AS account,
               ROUND(SUM(s.qty * i.avg_cost), 2) AS value
          FROM inventory_stock s JOIN inventory_items i ON i.item_id = s.item_id WHERE s.item_id LIKE 'item-%' GROUP BY account) a;
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, debit, credit, memo)
SELECT 'jl-open-capital', 'je-opening', '3000', 0, SUM(debit), 'Opening balance' FROM fin_journal_lines WHERE entry_id = 'je-opening' AND line_id <> 'jl-open-capital';

-- ---------------------------------------------------------------------
-- Budgets for this year
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by) VALUES
  ('bud-kit-food',  @y, 'dept-kitchen', '5000',  600000, 'Food cost', 'user-finmanager'),
  ('bud-kit-bev',   @y, 'dept-kitchen', '5010',   80000, 'Beverage cost', 'user-finmanager'),
  ('bud-kit-rep',   @y, 'dept-kitchen', '5300',   60000, 'Kitchen equipment repairs', 'user-finmanager'),
  ('bud-kit-eng',   @y, 'dept-kitchen', '5310',   20000, 'Spare parts', 'user-finmanager'),
  ('bud-kit-sal',   @y, 'dept-kitchen', '5100', 2400000, 'Kitchen payroll', 'user-finmanager'),
  ('bud-kit-claim', @y, 'dept-kitchen', '5140',   30000, 'Reimbursements', 'user-finmanager'),
  ('bud-fro-amen',  @y, 'dept-front',   '5200',  150000, 'Guest amenities', 'user-finmanager'),
  ('bud-fro-util',  @y, 'dept-front',   '5400',  900000, 'Electricity and water', 'user-finmanager'),
  ('bud-fro-sal',   @y, 'dept-front',   '5100', 1800000, 'Front office payroll', 'user-finmanager'),
  ('bud-hr-sal',    @y, 'dept-hr',      '5100', 2000000, 'HR payroll', 'user-finmanager'),
  ('bud-hr-train',  @y, 'dept-hr',      '5800',  120000, 'Training', 'user-finmanager'),
  ('bud-adm-off',   @y, 'dept-admin',   '5500',   40000, 'Office supplies', 'user-finmanager');

-- ---------------------------------------------------------------------
-- Purchase requests at each step of the process (Kitchen, by demo.manager / demo.employee)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO purchase_requests (pr_id, pr_no, department_id, employee_id, purpose, needed_by, estimated_total, status, manager_by, manager_at, budget_by, budget_at, created_by) VALUES
  ('pr-1', 'PR-0001', 'dept-kitchen', 'emp-employee', 'Weekly kitchen supplies: waiting for the department head', DATE_ADD(CURDATE(), INTERVAL 5 DAY), 14250, 'Pending', NULL, NULL, NULL, NULL, 'user-employee'),
  ('pr-2', 'PR-0002', 'dept-kitchen', 'emp-manager', 'Banquet chicken for the Dec 12 event: waiting for the Finance budget check', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 42000, 'Budget check', 'user-admin', NOW(), NULL, NULL, 'user-manager'),
  ('pr-3', 'PR-0003', 'dept-kitchen', 'emp-manager', 'Kitchen hood cleaning and aircon filters: approved, ready to order', DATE_ADD(CURDATE(), INTERVAL 14 DAY), 11500, 'Approved', 'user-admin', NOW(), 'user-accountant', NOW(), 'user-manager');
INSERT IGNORE INTO purchase_request_lines (line_id, pr_id, item_id, description, unit, qty, est_unit_cost, account_code) VALUES
  ('prl-1a', 'pr-1', 'item-rice', 'Jasmine rice', 'kg', 100, 52, '5000'),
  ('prl-1b', 'pr-1', 'item-chicken', 'Chicken breast', 'kg', 30, 210, '5000'),
  ('prl-1c', 'pr-1', 'item-oil', 'Cooking oil', 'L', 25, 95, '5000'),
  ('prl-1d', 'pr-1', NULL, 'Delivery charge', 'trip', 1, 375, '5000'),
  ('prl-2a', 'pr-2', 'item-chicken', 'Chicken breast', 'kg', 200, 210, '5000'),
  ('prl-3a', 'pr-3', 'item-filter', 'Aircon filter 1.5HP', 'pc', 10, 450, '5310'),
  ('prl-3b', 'pr-3', NULL, 'Kitchen hood deep cleaning (service)', 'job', 1, 7000, '5300');
-- PR-0003 passed the budget check, so its estimate is committed.
INSERT IGNORE INTO fin_budget_usage (usage_id, fiscal_year, department_id, account_code, amount, kind, source, source_id) VALUES
  ('use-pr3a', @y, 'dept-kitchen', '5310', 4500, 'Committed', 'purchase_requests', 'pr-3'),
  ('use-pr3b', @y, 'dept-kitchen', '5300', 7000, 'Committed', 'purchase_requests', 'pr-3');
INSERT IGNORE INTO supplier_quotes (quote_id, pr_id, supplier_id, amount, delivery_days, notes, created_by) VALUES
  ('quote-3a', 'pr-3', 'sup-cool', 11200, 3, 'Includes filters and labor', 'user-procurement');

-- A department request to the storeroom.
INSERT IGNORE INTO stock_requests (request_id, request_no, department_id, employee_id, storeroom_id, purpose)
SELECT 'sr-1', 'SR-0001', 'dept-front', 'emp-adminofficer', storeroom_id, 'Room amenities for floor 3' FROM storerooms WHERE name = 'Housekeeping linen room';
INSERT IGNORE INTO stock_request_lines (line_id, request_id, item_id, qty_requested) VALUES
  ('srl-1a', 'sr-1', 'item-shampoo', 120),
  ('srl-1b', 'sr-1', 'item-soap', 120),
  ('srl-1c', 'sr-1', 'item-towel', 20);

-- ---------------------------------------------------------------------
-- Assets: an aircon due for maintenance, and a uniform issued to demo.employee (blocks her
-- Logistics clearance until returned). One open repair work order.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO assets (asset_id, asset_tag, name, category, serial_no, location, department_id, employee_id, supplier_id, purchase_date, cost, useful_life_months, status, maintenance_every_days, next_maintenance) VALUES
  ('asset-ac305', 'AST-0001', 'Split-type aircon 1.5HP', 'Room equipment', 'CT-15-88231', 'Room 305', 'dept-front', NULL, 'sup-cool', DATE_SUB(CURDATE(), INTERVAL 14 MONTH), 38500, 84, 'In use', 90, DATE_ADD(CURDATE(), INTERVAL 3 DAY)),
  ('asset-hood', 'AST-0002', 'Kitchen exhaust hood', 'Kitchen equipment', NULL, 'Main kitchen', 'dept-kitchen', NULL, NULL, DATE_SUB(CURDATE(), INTERVAL 30 MONTH), 125000, 120, 'In use', 60, DATE_SUB(CURDATE(), INTERVAL 2 DAY)),
  ('asset-uniform', 'AST-0003', 'Chef uniform set, size M', 'Uniform & tools', NULL, 'Issued', 'dept-kitchen', 'emp-employee', NULL, '2026-09-01', 2400, 24, 'In use', NULL, NULL);
INSERT IGNORE INTO asset_assignments (assignment_id, asset_id, employee_id, issued_at, issued_by, note) VALUES
  ('assign-uniform', 'asset-uniform', 'emp-employee', '2026-09-01 08:00:00', 'user-inventory', '2 jackets, 2 aprons, 1 cap');
INSERT IGNORE INTO maintenance_orders (wo_id, wo_no, asset_id, location, department_id, employee_id, type, priority, issue, status) VALUES
  ('wo-1', 'WO-0001', 'asset-ac305', 'Room 305', 'dept-front', 'emp-adminofficer', 'Repair', 'High', 'Guest reports the aircon is not cooling and drips water.', 'Open');

-- ---------------------------------------------------------------------
-- Receivables: a corporate customer with one unpaid invoice (Dr 1110, Cr 4000, Cr 2200).
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, address, tin, credit_limit, terms_days) VALUES
  ('cust-acme', 'CUS-01', 'Acme Corporation', 'Corporate', 'Travel desk', 'travel@acme.demo', '0285550000', 'BGC, Taguig', '009-555-100-000', 200000, 30),
  ('cust-agency', 'CUS-02', 'Island Hopper Travel', 'Travel agency', 'Mika Dela Rosa', 'book@islandhopper.demo', '09180001111', 'Cebu City', NULL, 100000, 15);
INSERT IGNORE INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, net_amount, vat_amount, total, created_by) VALUES
  ('inv-1', 'SI-0001', 'cust-acme', DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'Corporate stay, 5 rooms x 2 nights', 50000, 6000, 56000, 'user-accountant');
INSERT IGNORE INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES
  ('invl-1', 'inv-1', 'Deluxe room, 10 room-nights', '4000', 'dept-front', 50000);
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, posted_at) VALUES
  ('je-inv1', 'JE-0002', DATE_SUB(CURDATE(), INTERVAL 40 DAY), 'SI-0001 to Acme Corporation', 'Sales invoice', 'inv-1', 'Posted', 'user-accountant', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('jl-inv1-ar', 'je-inv1', '1110', NULL, 56000, 0, 'Acme Corporation'),
  ('jl-inv1-rev', 'je-inv1', '4000', 'dept-front', 0, 50000, 'Deluxe room, 10 room-nights'),
  ('jl-inv1-vat', 'je-inv1', '2200', NULL, 0, 6000, 'Output VAT');
