-- Demo data for LOG1 Logistics 1 and FIN Financials. Import after 20261120_full_hr_demo.sql,
-- 20261121_administrative_demo.sql and database/migrations/20261127_logistics1_financials.sql.
-- Remove with 20261127_log1_fin_demo_remove.sql (run it before 20261120_full_hr_demo_remove.sql).
-- Every amount here also has its journal entry, so the trial balance and budgets add up.
--
-- Every demo password: Demo@12345
--   demo.procurement   Procurement Officer (Logistics)   demo.inventory   Inventory Officer (Logistics)
--   demo.accountant    Accountant (Finance)              demo.finmanager  Finance Manager (Finance)
--   demo.finance       Finance / cashier (already in the HR demo)
--   demo.manager       Kitchen head: requests and approves Kitchen purchases (already in the HR demo)
SET NAMES utf8mb4;
SET @pw = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; -- Demo@12345
SET @y = YEAR(CURDATE());

USE hr3_employeedbhr3;
INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('demo-dept-logistics', 'DEMO-LOG', 'Logistics (Demo)', 'Purchasing, storerooms and assets');
INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('demo-pos-procurement', 'DEMO-PRO', 'Procurement Officer', 'SG-2', 48, 'demo-dept-logistics'),
  ('demo-pos-storekeeper', 'DEMO-STK', 'Storekeeper', 'SG-2', 48, 'demo-dept-logistics'),
  ('demo-pos-finmanager', 'DEMO-FMG', 'Finance Manager', 'SG-4', 40, 'demo-dept-finance');

USE hr3_maindbhr3;
INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at) VALUES
  ('demo-user-procurement', 'demo.procurement', 'procurement@demo.atiera.test', @pw, 1, 1, NOW(), NOW()),
  ('demo-user-inventory',   'demo.inventory',   'inventory@demo.atiera.test',   @pw, 1, 1, NOW(), NOW()),
  ('demo-user-accountant',  'demo.accountant',  'accountant@demo.atiera.test',  @pw, 1, 1, NOW(), NOW()),
  ('demo-user-finmanager',  'demo.finmanager',  'finmanager@demo.atiera.test',  @pw, 1, 1, NOW(), NOW());
INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('demo-user-procurement', 'Pia',   'Procurement (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-inventory',   'Iggy',  'Storekeeper (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-accountant',  'Alma',  'Accountant (Demo)',  'Asia/Manila', 'en'),
  ('demo-user-finmanager',  'Felix', 'Fin. Manager (Demo)', 'Asia/Manila', 'en');
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT d.user_id, r.role_id
  FROM (SELECT 'demo-user-procurement' user_id, 'Procurement Officer' role UNION ALL
        SELECT 'demo-user-inventory', 'Inventory Officer' UNION ALL
        SELECT 'demo-user-accountant', 'Accountant' UNION ALL
        SELECT 'demo-user-finmanager', 'Finance Manager' UNION ALL
        SELECT 'demo-user-procurement', 'Employee' UNION ALL
        SELECT 'demo-user-inventory', 'Employee' UNION ALL
        SELECT 'demo-user-accountant', 'Employee' UNION ALL
        SELECT 'demo-user-finmanager', 'Employee') d
  JOIN roles r ON r.name = d.role;

USE hr3_employeedbhr3;
INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date,
                              department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT e.employee_id, e.code, e.first_name, e.last_name, e.gender, e.email, '09170000000', '2024-08-01', e.dept, e.pos,
       (SELECT contract_type_id FROM contract_types WHERE name = 'Regular' LIMIT 1), 1, 'PHP', e.salary, e.user_id
  FROM (SELECT 'demo-emp-procurement' employee_id, 'DEMO-011' code, 'Pia' first_name, 'Procurement (Demo)' last_name, 'Female' gender, 'procurement@demo.atiera.test' email,
               'demo-dept-logistics' dept, 'demo-pos-procurement' pos, 26000 salary, 'demo-user-procurement' user_id
        UNION ALL SELECT 'demo-emp-inventory', 'DEMO-012', 'Iggy', 'Storekeeper (Demo)', 'Male', 'inventory@demo.atiera.test', 'demo-dept-logistics', 'demo-pos-storekeeper', 22000, 'demo-user-inventory'
        UNION ALL SELECT 'demo-emp-accountant', 'DEMO-013', 'Alma', 'Accountant (Demo)', 'Female', 'accountant@demo.atiera.test', 'demo-dept-finance', 'demo-pos-accountant', 30000, 'demo-user-accountant'
        UNION ALL SELECT 'demo-emp-finmanager', 'DEMO-014', 'Felix', 'Fin. Manager (Demo)', 'Male', 'finmanager@demo.atiera.test', 'demo-dept-finance', 'demo-pos-finmanager', 52000, 'demo-user-finmanager') e;

-- ---------------------------------------------------------------------
-- Suppliers (one still waiting for accreditation)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO suppliers (supplier_id, code, name, category, contact_person, phone, email, address, tin, vat_registered, ewt_rate, payment_terms_days, status, status_note, reviewed_by, reviewed_at, created_by) VALUES
  ('demo-sup-produce', 'SUP-DEMO-01', 'Fresh Harvest Produce (Demo)', 'Food & beverage', 'Lorna Cruz', '09171112222', 'orders@freshharvest.demo', 'Balintawak Market, Quezon City', '201-555-001-000', 1, 0.0100, 15, 'Accredited', 'BIR 2303 and business permit checked', 'demo-user-procurement', NOW(), 'demo-user-procurement'),
  ('demo-sup-meat', 'SUP-DEMO-02', 'Metro Meat Supply (Demo)', 'Food & beverage', 'Ramon Tan', '09173334444', 'sales@metromeat.demo', 'Pasig City', '201-555-002-000', 1, 0.0100, 30, 'Accredited', 'BIR 2303, business permit and NMIS accreditation checked', 'demo-user-procurement', NOW(), 'demo-user-procurement'),
  ('demo-sup-clean', 'SUP-DEMO-03', 'CleanPro Hotel Supplies (Demo)', 'Housekeeping & linen', 'Grace Lim', '09175556666', 'hello@cleanpro.demo', 'Makati City', '201-555-003-000', 1, 0.0100, 30, 'Accredited', 'Documents checked', 'demo-user-procurement', NOW(), 'demo-user-procurement'),
  ('demo-sup-cool', 'SUP-DEMO-04', 'CoolTech Aircon Services (Demo)', 'Engineering & maintenance', 'Jun Reyes', '09177778888', 'service@cooltech.demo', 'Mandaluyong City', '201-555-004-000', 1, 0.0200, 30, 'Accredited', 'Documents checked', 'demo-user-procurement', NOW(), 'demo-user-procurement'),
  ('demo-sup-new', 'SUP-DEMO-05', 'Island Coffee Roasters (Demo)', 'Food & beverage', 'Bea Santos', '09179990000', 'beans@islandcoffee.demo', 'Batangas', NULL, 0, 0.0100, 7, 'Pending', NULL, NULL, NULL, 'demo-user-procurement');

-- ADM Legal: the linen contract from the Administrative demo now belongs to a LOG1 supplier.
UPDATE legal_matters SET supplier_id = 'demo-sup-clean' WHERE matter_id = 'demo-legal-linen';

-- ---------------------------------------------------------------------
-- Items and opening stock (posted: Dr inventory, Cr 3000 Owner's capital)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO inventory_items (item_id, sku, name, category, unit, reorder_level, avg_cost) VALUES
  ('demo-item-rice',    'ITM-DEMO-01', 'Jasmine rice (Demo)',          'Food',                  'kg',   50,  52.0000),
  ('demo-item-chicken', 'ITM-DEMO-02', 'Chicken breast (Demo)',        'Food',                  'kg',   20, 210.0000),
  ('demo-item-oil',     'ITM-DEMO-03', 'Cooking oil (Demo)',           'Food',                  'L',    20,  95.0000),
  ('demo-item-coffee',  'ITM-DEMO-04', 'Coffee beans (Demo)',          'Beverage',              'kg',    5, 780.0000),
  ('demo-item-shampoo', 'ITM-DEMO-05', 'Shampoo sachet (Demo)',        'Guest amenities',       'pc',  300,   6.5000),
  ('demo-item-soap',    'ITM-DEMO-06', 'Bath soap 25g (Demo)',         'Guest amenities',       'pc',  300,   8.0000),
  ('demo-item-tissue',  'ITM-DEMO-07', 'Toilet paper roll (Demo)',     'Housekeeping supplies', 'roll', 200, 14.0000),
  ('demo-item-towel',   'ITM-DEMO-08', 'Bath towel, white (Demo)',     'Linen',                 'pc',   40, 320.0000),
  ('demo-item-filter',  'ITM-DEMO-09', 'Aircon filter 1.5HP (Demo)',   'Engineering parts',     'pc',   10, 450.0000),
  ('demo-item-paper',   'ITM-DEMO-10', 'Bond paper A4 (Demo)',         'Office supplies',       'ream', 10, 240.0000);

INSERT IGNORE INTO inventory_stock (item_id, storeroom_id, qty)
SELECT s.item_id, r.storeroom_id, s.qty FROM (
        SELECT 'demo-item-rice' item_id, 'Kitchen storeroom' room, 80 qty UNION ALL
        SELECT 'demo-item-chicken', 'Kitchen storeroom', 12 UNION ALL
        SELECT 'demo-item-oil', 'Kitchen storeroom', 30 UNION ALL
        SELECT 'demo-item-coffee', 'Bar storeroom', 4 UNION ALL
        SELECT 'demo-item-shampoo', 'Housekeeping linen room', 600 UNION ALL
        SELECT 'demo-item-soap', 'Housekeeping linen room', 250 UNION ALL
        SELECT 'demo-item-tissue', 'Housekeeping linen room', 400 UNION ALL
        SELECT 'demo-item-towel', 'Housekeeping linen room', 60 UNION ALL
        SELECT 'demo-item-filter', 'Engineering store', 6 UNION ALL
        SELECT 'demo-item-paper', 'Main warehouse', 25) s
  JOIN storerooms r ON r.name = s.room;

INSERT IGNORE INTO stock_movements (movement_id, item_id, storeroom_id, type, qty, unit_cost, total_cost, ref_type, note, created_by)
SELECT CONCAT('demo-move-', s.item_id), s.item_id, s.storeroom_id, 'Receive', s.qty, i.avg_cost, ROUND(s.qty * i.avg_cost, 2), 'opening', 'Opening stock (demo)', 'demo-user-inventory'
  FROM inventory_stock s JOIN inventory_items i ON i.item_id = s.item_id WHERE s.item_id LIKE 'demo-item-%';

-- Opening balances: bank 2,000,000 and the stock above.
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, approved_by, posted_at) VALUES
  ('demo-je-opening', 'JE-DEMO-0001', DATE_FORMAT(CURDATE(), '%Y-01-01'), 'Opening balances (demo): bank and storeroom stock', 'Opening balance', 'demo-opening', 'Posted', 'demo-user-accountant', 'demo-user-finmanager', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, debit, credit, memo) VALUES
  ('demo-jl-open-bank', 'demo-je-opening', '1010', 2000000, 0, 'Opening bank balance');
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, debit, credit, memo)
SELECT CONCAT('demo-jl-open-', a.account), 'demo-je-opening', a.account, a.value, 0, 'Opening stock'
  FROM (SELECT CASE i.category WHEN 'Food' THEN '1200' WHEN 'Beverage' THEN '1210' WHEN 'Guest amenities' THEN '1220' WHEN 'Housekeeping supplies' THEN '1220' WHEN 'Linen' THEN '1220' ELSE '1230' END AS account,
               ROUND(SUM(s.qty * i.avg_cost), 2) AS value
          FROM inventory_stock s JOIN inventory_items i ON i.item_id = s.item_id WHERE s.item_id LIKE 'demo-item-%' GROUP BY account) a;
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, debit, credit, memo)
SELECT 'demo-jl-open-capital', 'demo-je-opening', '3000', 0, SUM(debit), 'Opening balance' FROM fin_journal_lines WHERE entry_id = 'demo-je-opening' AND line_id <> 'demo-jl-open-capital';

-- ---------------------------------------------------------------------
-- Budgets for this year
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by) VALUES
  ('demo-bud-kit-food',  @y, 'demo-dept-kitchen', '5000',  600000, 'Food cost (demo)', 'demo-user-finmanager'),
  ('demo-bud-kit-bev',   @y, 'demo-dept-kitchen', '5010',   80000, 'Beverage cost (demo)', 'demo-user-finmanager'),
  ('demo-bud-kit-rep',   @y, 'demo-dept-kitchen', '5300',   60000, 'Kitchen equipment repairs (demo)', 'demo-user-finmanager'),
  ('demo-bud-kit-eng',   @y, 'demo-dept-kitchen', '5310',   20000, 'Spare parts (demo)', 'demo-user-finmanager'),
  ('demo-bud-kit-sal',   @y, 'demo-dept-kitchen', '5100', 2400000, 'Kitchen payroll (demo)', 'demo-user-finmanager'),
  ('demo-bud-kit-claim', @y, 'demo-dept-kitchen', '5140',   30000, 'Reimbursements (demo)', 'demo-user-finmanager'),
  ('demo-bud-fro-amen',  @y, 'demo-dept-front',   '5200',  150000, 'Guest amenities (demo)', 'demo-user-finmanager'),
  ('demo-bud-fro-util',  @y, 'demo-dept-front',   '5400',  900000, 'Electricity and water (demo)', 'demo-user-finmanager'),
  ('demo-bud-fro-sal',   @y, 'demo-dept-front',   '5100', 1800000, 'Front office payroll (demo)', 'demo-user-finmanager'),
  ('demo-bud-hr-sal',    @y, 'demo-dept-hr',      '5100', 2000000, 'HR payroll (demo)', 'demo-user-finmanager'),
  ('demo-bud-hr-train',  @y, 'demo-dept-hr',      '5800',  120000, 'Training (demo)', 'demo-user-finmanager'),
  ('demo-bud-adm-off',   @y, 'demo-dept-admin',   '5500',   40000, 'Office supplies (demo)', 'demo-user-finmanager');

-- ---------------------------------------------------------------------
-- Purchase requests at each step of the process (Kitchen, by demo.manager / demo.employee)
-- ---------------------------------------------------------------------
INSERT IGNORE INTO purchase_requests (pr_id, pr_no, department_id, employee_id, purpose, needed_by, estimated_total, status, manager_by, manager_at, budget_by, budget_at, created_by) VALUES
  ('demo-pr-1', 'PR-DEMO-0001', 'demo-dept-kitchen', 'demo-emp-employee', 'Weekly kitchen supplies (demo): waiting for the department head', DATE_ADD(CURDATE(), INTERVAL 5 DAY), 14250, 'Pending', NULL, NULL, NULL, NULL, 'demo-user-employee'),
  ('demo-pr-2', 'PR-DEMO-0002', 'demo-dept-kitchen', 'demo-emp-manager', 'Banquet chicken for the Dec 12 event (demo): waiting for the Finance budget check', DATE_ADD(CURDATE(), INTERVAL 10 DAY), 42000, 'Budget check', 'demo-user-admin', NOW(), NULL, NULL, 'demo-user-manager'),
  ('demo-pr-3', 'PR-DEMO-0003', 'demo-dept-kitchen', 'demo-emp-manager', 'Kitchen hood cleaning and aircon filters (demo): approved, ready to order', DATE_ADD(CURDATE(), INTERVAL 14 DAY), 11500, 'Approved', 'demo-user-admin', NOW(), 'demo-user-accountant', NOW(), 'demo-user-manager');
INSERT IGNORE INTO purchase_request_lines (line_id, pr_id, item_id, description, unit, qty, est_unit_cost, account_code) VALUES
  ('demo-prl-1a', 'demo-pr-1', 'demo-item-rice', 'Jasmine rice (Demo)', 'kg', 100, 52, '5000'),
  ('demo-prl-1b', 'demo-pr-1', 'demo-item-chicken', 'Chicken breast (Demo)', 'kg', 30, 210, '5000'),
  ('demo-prl-1c', 'demo-pr-1', 'demo-item-oil', 'Cooking oil (Demo)', 'L', 25, 95, '5000'),
  ('demo-prl-1d', 'demo-pr-1', NULL, 'Delivery charge', 'trip', 1, 375, '5000'),
  ('demo-prl-2a', 'demo-pr-2', 'demo-item-chicken', 'Chicken breast (Demo)', 'kg', 200, 210, '5000'),
  ('demo-prl-3a', 'demo-pr-3', 'demo-item-filter', 'Aircon filter 1.5HP (Demo)', 'pc', 10, 450, '5310'),
  ('demo-prl-3b', 'demo-pr-3', NULL, 'Kitchen hood deep cleaning (service)', 'job', 1, 7000, '5300');
-- PR-DEMO-0003 passed the budget check, so its estimate is committed.
INSERT IGNORE INTO fin_budget_usage (usage_id, fiscal_year, department_id, account_code, amount, kind, source, source_id) VALUES
  ('demo-use-pr3a', @y, 'demo-dept-kitchen', '5310', 4500, 'Committed', 'purchase_requests', 'demo-pr-3'),
  ('demo-use-pr3b', @y, 'demo-dept-kitchen', '5300', 7000, 'Committed', 'purchase_requests', 'demo-pr-3');
INSERT IGNORE INTO supplier_quotes (quote_id, pr_id, supplier_id, amount, delivery_days, notes, created_by) VALUES
  ('demo-quote-3a', 'demo-pr-3', 'demo-sup-cool', 11200, 3, 'Includes filters and labor', 'demo-user-procurement');

-- A department request to the storeroom.
INSERT IGNORE INTO stock_requests (request_id, request_no, department_id, employee_id, storeroom_id, purpose)
SELECT 'demo-sr-1', 'SR-DEMO-0001', 'demo-dept-front', 'demo-emp-adminofficer', storeroom_id, 'Room amenities for floor 3 (demo)' FROM storerooms WHERE name = 'Housekeeping linen room';
INSERT IGNORE INTO stock_request_lines (line_id, request_id, item_id, qty_requested) VALUES
  ('demo-srl-1a', 'demo-sr-1', 'demo-item-shampoo', 120),
  ('demo-srl-1b', 'demo-sr-1', 'demo-item-soap', 120),
  ('demo-srl-1c', 'demo-sr-1', 'demo-item-towel', 20);

-- ---------------------------------------------------------------------
-- Assets: an aircon due for maintenance, and a uniform issued to demo.employee (blocks her
-- Logistics clearance until returned). One open repair work order.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO assets (asset_id, asset_tag, name, category, serial_no, location, department_id, employee_id, supplier_id, purchase_date, cost, useful_life_months, status, maintenance_every_days, next_maintenance) VALUES
  ('demo-asset-ac305', 'AST-DEMO-0001', 'Split-type aircon 1.5HP (Demo)', 'Room equipment', 'CT-15-88231', 'Room 305', 'demo-dept-front', NULL, 'demo-sup-cool', DATE_SUB(CURDATE(), INTERVAL 14 MONTH), 38500, 84, 'In use', 90, DATE_ADD(CURDATE(), INTERVAL 3 DAY)),
  ('demo-asset-hood', 'AST-DEMO-0002', 'Kitchen exhaust hood (Demo)', 'Kitchen equipment', NULL, 'Main kitchen', 'demo-dept-kitchen', NULL, NULL, DATE_SUB(CURDATE(), INTERVAL 30 MONTH), 125000, 120, 'In use', 60, DATE_SUB(CURDATE(), INTERVAL 2 DAY)),
  ('demo-asset-uniform', 'AST-DEMO-0003', 'Chef uniform set, size M (Demo)', 'Uniform & tools', NULL, 'Issued', 'demo-dept-kitchen', 'demo-emp-employee', NULL, '2026-09-01', 2400, 24, 'In use', NULL, NULL);
INSERT IGNORE INTO asset_assignments (assignment_id, asset_id, employee_id, issued_at, issued_by, note) VALUES
  ('demo-assign-uniform', 'demo-asset-uniform', 'demo-emp-employee', '2026-09-01 08:00:00', 'demo-user-inventory', '2 jackets, 2 aprons, 1 cap');
INSERT IGNORE INTO maintenance_orders (wo_id, wo_no, asset_id, location, department_id, employee_id, type, priority, issue, status) VALUES
  ('demo-wo-1', 'WO-DEMO-0001', 'demo-asset-ac305', 'Room 305', 'demo-dept-front', 'demo-emp-adminofficer', 'Repair', 'High', 'Guest reports the aircon is not cooling and drips water (demo).', 'Open');

-- ---------------------------------------------------------------------
-- Receivables: a corporate customer with one unpaid invoice (Dr 1110, Cr 4000, Cr 2200).
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, address, tin, credit_limit, terms_days) VALUES
  ('demo-cust-acme', 'CUS-DEMO-01', 'Acme Corporation (Demo)', 'Corporate', 'Travel desk', 'travel@acme.demo', '0285550000', 'BGC, Taguig', '009-555-100-000', 200000, 30),
  ('demo-cust-agency', 'CUS-DEMO-02', 'Island Hopper Travel (Demo)', 'Travel agency', 'Mika Dela Rosa', 'book@islandhopper.demo', '09180001111', 'Cebu City', NULL, 100000, 15);
INSERT IGNORE INTO fin_invoices (invoice_id, invoice_no, customer_id, invoice_date, due_date, description, net_amount, vat_amount, total, created_by) VALUES
  ('demo-inv-1', 'SI-DEMO-0001', 'demo-cust-acme', DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_SUB(CURDATE(), INTERVAL 10 DAY), 'Corporate stay, 5 rooms x 2 nights (demo)', 50000, 6000, 56000, 'demo-user-accountant');
INSERT IGNORE INTO fin_invoice_lines (line_id, invoice_id, description, account_code, department_id, amount) VALUES
  ('demo-invl-1', 'demo-inv-1', 'Deluxe room, 10 room-nights', '4000', 'demo-dept-front', 50000);
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, posted_at) VALUES
  ('demo-je-inv1', 'JE-DEMO-0002', DATE_SUB(CURDATE(), INTERVAL 40 DAY), 'SI-DEMO-0001 to Acme Corporation (Demo)', 'Sales invoice', 'demo-inv-1', 'Posted', 'demo-user-accountant', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('demo-jl-inv1-ar', 'demo-je-inv1', '1110', NULL, 56000, 0, 'Acme Corporation (Demo)'),
  ('demo-jl-inv1-rev', 'demo-je-inv1', '4000', 'demo-dept-front', 0, 50000, 'Deluxe room, 10 room-nights'),
  ('demo-jl-inv1-vat', 'demo-je-inv1', '2200', NULL, 0, 6000, 'Output VAT');
