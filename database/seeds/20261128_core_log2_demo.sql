-- Demo data for CORE1 Hotel, CORE2 Restaurant and LOG2 Fleet. Import after the HR, ADM and LOG1/FIN demo seeds
-- and database/migrations/20261128_core1_core2_log2.sql. Remove with 20261128_core_log2_demo_remove.sql
-- (run it first, before the other demo remove scripts). Every amount has its journal entry.
--
-- Every demo password: Demo@12345
--   demo.frontdesk    Front Desk Officer        demo.housekeeping  Housekeeping Supervisor   demo.attendant  Room Attendant
--   demo.restaurant   Restaurant Supervisor     demo.server        Restaurant Server         demo.cook       Kitchen Staff
--   demo.banquet      Banquet Coordinator       demo.dispatcher    Fleet Dispatcher          demo.driver     Driver
SET NAMES utf8mb4;
SET @pw = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; -- Demo@12345

USE hr3_employeedbhr3;
INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('demo-dept-housekeeping', 'DEMO-HSK', 'Housekeeping (Demo)', 'Room cleaning and linen'),
  ('demo-dept-fnb', 'DEMO-FNB', 'Food & Beverage (Demo)', 'Restaurant, bar, room service and banquets');
INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('demo-pos-frontdesk-officer', 'DEMO-FDO', 'Front Desk Officer', 'SG-2', 48, 'demo-dept-front'),
  ('demo-pos-hk-supervisor', 'DEMO-HKS', 'Housekeeping Supervisor', 'SG-3', 48, 'demo-dept-housekeeping'),
  ('demo-pos-attendant', 'DEMO-RA', 'Room Attendant', 'SG-1', 48, 'demo-dept-housekeeping'),
  ('demo-pos-fnb-supervisor', 'DEMO-FBS', 'Restaurant Supervisor', 'SG-3', 48, 'demo-dept-fnb'),
  ('demo-pos-server', 'DEMO-SRV', 'Restaurant Server', 'SG-1', 48, 'demo-dept-fnb'),
  ('demo-pos-cook', 'DEMO-COOK', 'Line Cook', 'SG-1', 48, 'demo-dept-fnb'),
  ('demo-pos-banquet', 'DEMO-BQT', 'Banquet Coordinator', 'SG-2', 48, 'demo-dept-fnb'),
  ('demo-pos-dispatcher', 'DEMO-DSP', 'Fleet Dispatcher', 'SG-2', 48, 'demo-dept-logistics'),
  ('demo-pos-driver', 'DEMO-DRV', 'Driver', 'SG-1', 48, 'demo-dept-logistics');

USE hr3_maindbhr3;
INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at)
SELECT CONCAT('demo-user-', u.k), CONCAT('demo.', u.k), CONCAT(u.k, '@demo.atiera.test'), @pw, 1, 1, NOW(), NOW()
  FROM (SELECT 'frontdesk' k UNION ALL SELECT 'housekeeping' UNION ALL SELECT 'attendant' UNION ALL SELECT 'restaurant' UNION ALL SELECT 'server'
        UNION ALL SELECT 'cook' UNION ALL SELECT 'banquet' UNION ALL SELECT 'dispatcher' UNION ALL SELECT 'driver') u;
INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('demo-user-frontdesk', 'Faye', 'Front Desk (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-housekeeping', 'Helen', 'Housekeeping (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-attendant', 'Ana', 'Attendant (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-restaurant', 'Rico', 'Restaurant (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-server', 'Sam', 'Server (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-cook', 'Carlo', 'Cook (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-banquet', 'Bianca', 'Banquets (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-dispatcher', 'Dante', 'Dispatcher (Demo)', 'Asia/Manila', 'en'),
  ('demo-user-driver', 'Dino', 'Driver (Demo)', 'Asia/Manila', 'en');
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT d.user_id, r.role_id FROM (
        SELECT 'demo-user-frontdesk' user_id, 'Front Desk Officer' role UNION ALL SELECT 'demo-user-housekeeping', 'Housekeeping Supervisor'
        UNION ALL SELECT 'demo-user-attendant', 'Room Attendant' UNION ALL SELECT 'demo-user-restaurant', 'Restaurant Supervisor'
        UNION ALL SELECT 'demo-user-server', 'Restaurant Server' UNION ALL SELECT 'demo-user-cook', 'Kitchen Staff'
        UNION ALL SELECT 'demo-user-banquet', 'Banquet Coordinator' UNION ALL SELECT 'demo-user-dispatcher', 'Fleet Dispatcher'
        UNION ALL SELECT 'demo-user-driver', 'Driver') d JOIN roles r ON r.name = d.role;
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT CONCAT('demo-user-', u.k), r.role_id FROM (SELECT 'frontdesk' k UNION ALL SELECT 'housekeeping' UNION ALL SELECT 'attendant' UNION ALL SELECT 'restaurant'
        UNION ALL SELECT 'server' UNION ALL SELECT 'cook' UNION ALL SELECT 'banquet' UNION ALL SELECT 'dispatcher' UNION ALL SELECT 'driver') u JOIN roles r ON r.name = 'Employee';

USE hr3_employeedbhr3;
INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT e.id, e.code, e.fn, e.ln, e.g, CONCAT(e.k, '@demo.atiera.test'), '09170000000', '2024-08-01', e.dept, e.pos, (SELECT contract_type_id FROM contract_types WHERE name = 'Regular' LIMIT 1), 1, 'PHP', e.salary, CONCAT('demo-user-', e.k)
  FROM (SELECT 'demo-emp-frontdesk' id, 'DEMO-015' code, 'Faye' fn, 'Front Desk (Demo)' ln, 'Female' g, 'frontdesk' k, 'demo-dept-front' dept, 'demo-pos-frontdesk-officer' pos, 22000 salary
        UNION ALL SELECT 'demo-emp-housekeeping', 'DEMO-016', 'Helen', 'Housekeeping (Demo)', 'Female', 'housekeeping', 'demo-dept-housekeeping', 'demo-pos-hk-supervisor', 26000
        UNION ALL SELECT 'demo-emp-attendant', 'DEMO-017', 'Ana', 'Attendant (Demo)', 'Female', 'attendant', 'demo-dept-housekeeping', 'demo-pos-attendant', 16500
        UNION ALL SELECT 'demo-emp-restaurant', 'DEMO-018', 'Rico', 'Restaurant (Demo)', 'Male', 'restaurant', 'demo-dept-fnb', 'demo-pos-fnb-supervisor', 28000
        UNION ALL SELECT 'demo-emp-server', 'DEMO-019', 'Sam', 'Server (Demo)', 'Male', 'server', 'demo-dept-fnb', 'demo-pos-server', 16500
        UNION ALL SELECT 'demo-emp-cook', 'DEMO-020', 'Carlo', 'Cook (Demo)', 'Male', 'cook', 'demo-dept-fnb', 'demo-pos-cook', 18000
        UNION ALL SELECT 'demo-emp-banquet', 'DEMO-021', 'Bianca', 'Banquets (Demo)', 'Female', 'banquet', 'demo-dept-fnb', 'demo-pos-banquet', 24000
        UNION ALL SELECT 'demo-emp-dispatcher', 'DEMO-022', 'Dante', 'Dispatcher (Demo)', 'Male', 'dispatcher', 'demo-dept-logistics', 'demo-pos-dispatcher', 23000
        UNION ALL SELECT 'demo-emp-driver', 'DEMO-023', 'Dino', 'Driver (Demo)', 'Male', 'driver', 'demo-dept-logistics', 'demo-pos-driver', 17500) e;

-- Revenue departments for the demo (only when not set yet).
UPDATE erp_settings SET value = 'demo-dept-front' WHERE setting_key = 'hotel_department_id' AND value = '';
UPDATE rest_outlets SET department_id = 'demo-dept-fnb' WHERE department_id IS NULL;
INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by) VALUES
  ('demo-bud-fnb-food', YEAR(CURDATE()), 'demo-dept-fnb', '5000', 400000, 'Restaurant food cost (demo)', 'demo-user-finmanager'),
  ('demo-bud-log-fuel', YEAR(CURDATE()), 'demo-dept-logistics', '5600', 120000, 'Fleet fuel (demo)', 'demo-user-finmanager'),
  ('demo-bud-hsk-amen', YEAR(CURDATE()), 'demo-dept-housekeeping', '5200', 180000, 'Guest amenities (demo)', 'demo-user-finmanager');

-- =====================================================================
-- CORE1 Hotel: room types, rooms, guests and reservations at each step
-- =====================================================================
INSERT IGNORE INTO hotel_room_types (type_id, code, name, description, max_guests, base_rate, extra_person_rate, amenities, sort_order) VALUES
  ('demo-rt-std', 'STD', 'Standard Room (Demo)', 'Cozy room with a queen bed, ideal for business travelers.', 2, 3200, 0, 'Queen bed · Wi-Fi · smart TV', 1),
  ('demo-rt-dlx', 'DLX', 'Deluxe Room (Demo)', 'Larger room with a city view and breakfast for two.', 3, 4500, 800, 'King bed · city view · breakfast for 2', 2),
  ('demo-rt-ste', 'STE', 'Executive Suite (Demo)', 'Separate living area, bathtub and lounge access.', 4, 8500, 1000, 'King bed · living room · bathtub · lounge', 3);
INSERT IGNORE INTO hotel_rates (rate_id, type_id, name, start_date, end_date, rate) VALUES
  ('demo-rate-xmas', 'demo-rt-dlx', 'Christmas season (Demo)', CONCAT(YEAR(CURDATE()), '-12-20'), CONCAT(YEAR(CURDATE()) + 1, '-01-03'), 5500);
INSERT IGNORE INTO hotel_rooms (room_id, room_no, type_id, floor, housekeeping_status, status_note) VALUES
  ('demo-room-101', 'D101', 'demo-rt-std', 1, 'Inspected', NULL), ('demo-room-102', 'D102', 'demo-rt-std', 1, 'Clean', NULL),
  ('demo-room-103', 'D103', 'demo-rt-std', 1, 'Inspected', NULL), ('demo-room-104', 'D104', 'demo-rt-std', 1, 'Dirty', NULL),
  ('demo-room-105', 'D105', 'demo-rt-std', 1, 'Inspected', NULL), ('demo-room-106', 'D106', 'demo-rt-std', 1, 'Out of order', 'Aircon leak, waiting for parts (demo)'),
  ('demo-room-201', 'D201', 'demo-rt-dlx', 2, 'Inspected', NULL), ('demo-room-202', 'D202', 'demo-rt-dlx', 2, 'Clean', NULL),
  ('demo-room-203', 'D203', 'demo-rt-dlx', 2, 'Inspected', NULL), ('demo-room-204', 'D204', 'demo-rt-dlx', 2, 'Inspected', NULL),
  ('demo-room-205', 'D205', 'demo-rt-dlx', 2, 'Clean', NULL),
  ('demo-room-301', 'D301', 'demo-rt-ste', 3, 'Inspected', NULL), ('demo-room-302', 'D302', 'demo-rt-ste', 3, 'Inspected', NULL);

INSERT IGNORE INTO hotel_guests (guest_id, first_name, last_name, email, phone, nationality, vip, notes, customer_id) VALUES
  ('demo-guest-1', 'Maria', 'Santos (Demo)', 'maria.santos@demo.atiera.test', '09181112222', 'Filipino', 1, 'Prefers a high floor and extra pillows', NULL),
  ('demo-guest-2', 'John', 'Miller (Demo)', 'john.miller@demo.atiera.test', '09183334444', 'American', 0, NULL, NULL),
  ('demo-guest-3', 'Aiko', 'Tanaka (Demo)', 'aiko.tanaka@demo.atiera.test', '09185556666', 'Japanese', 0, NULL, NULL),
  ('demo-guest-4', 'Paolo', 'Reyes (Demo)', 'paolo.reyes@demo.atiera.test', '09187778888', 'Filipino', 0, 'Acme travel desk books for him', 'demo-cust-acme');

INSERT IGNORE INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, room_id, arrival, departure, adults, rate, stay_total, source, customer_id, status, special_requests, deposit_required, deposit_applied, checked_in_at, created_by, confirmed_by) VALUES
  ('demo-res-1', 'RES-DEMO-0001', 'demo-guest-1', 'demo-rt-dlx', 'demo-room-201', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY), 2, 4500, 9000, 'Phone', NULL, 'Confirmed', 'Airport pickup at 1 PM, flight PR 101', 4500, 0, NULL, 'demo-user-frontdesk', 'demo-user-frontdesk'),
  ('demo-res-2', 'RES-DEMO-0002', 'demo-guest-2', 'demo-rt-std', 'demo-room-102', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1, 3200, 6400, 'Email', NULL, 'Checked in', NULL, 3200, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'demo-user-frontdesk', 'demo-user-frontdesk'),
  ('demo-res-3', 'RES-DEMO-0003', 'demo-guest-3', 'demo-rt-ste', NULL, DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 10 DAY), 2, 8500, 25500, 'Online', NULL, 'Request', 'Anniversary trip, quiet room please', 0, 0, NULL, NULL, NULL),
  ('demo-res-4', 'RES-DEMO-0004', 'demo-guest-4', 'demo-rt-dlx', 'demo-room-202', DATE_SUB(CURDATE(), INTERVAL 1 DAY), CURDATE(), 1, 4500, 4500, 'Corporate', 'demo-cust-acme', 'Checked in', NULL, 0, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'demo-user-frontdesk', 'demo-user-frontdesk');

-- Folios and their journal entries (prices include VAT: 3,200 = 2,857.14 + 342.86; 4,500 = 4,017.86 + 482.14).
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, posted_at) VALUES
  ('demo-je-c1', 'JE-DEMO-1001', CURDATE(), 'RES-DEMO-0001: deposit (demo)', 'Folio', 'demo-folio-1', 'Posted', 'demo-user-frontdesk', NOW()),
  ('demo-je-c2', 'JE-DEMO-1002', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'RES-DEMO-0002: deposit (demo)', 'Folio', 'demo-folio-2', 'Posted', 'demo-user-frontdesk', NOW()),
  ('demo-je-c3', 'JE-DEMO-1003', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'RES-DEMO-0002: deposit applied at check-in (demo)', 'Deposit applied', 'demo-res-2', 'Posted', 'demo-user-frontdesk', NOW()),
  ('demo-je-c4', 'JE-DEMO-1004', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'RES-DEMO-0002: room night (demo)', 'Folio', 'demo-folio-3', 'Posted', 'demo-user-frontdesk', NOW()),
  ('demo-je-c5', 'JE-DEMO-1005', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'RES-DEMO-0004: room night (demo)', 'Folio', 'demo-folio-4', 'Posted', 'demo-user-frontdesk', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('demo-jl-c1a', 'demo-je-c1', '1010', NULL, 4500, 0, 'Bank transfer'), ('demo-jl-c1b', 'demo-je-c1', '2300', NULL, 0, 4500, 'RES-DEMO-0001'),
  ('demo-jl-c2a', 'demo-je-c2', '1010', NULL, 3200, 0, 'Card'), ('demo-jl-c2b', 'demo-je-c2', '2300', NULL, 0, 3200, 'RES-DEMO-0002'),
  ('demo-jl-c3a', 'demo-je-c3', '2300', NULL, 3200, 0, NULL), ('demo-jl-c3b', 'demo-je-c3', '1100', NULL, 0, 3200, 'RES-DEMO-0002'),
  ('demo-jl-c4a', 'demo-je-c4', '1100', NULL, 3200, 0, 'RES-DEMO-0002'), ('demo-jl-c4b', 'demo-je-c4', '4000', 'demo-dept-front', 0, 2857.14, 'Room night'), ('demo-jl-c4c', 'demo-je-c4', '2200', NULL, 0, 342.86, 'Output VAT'),
  ('demo-jl-c5a', 'demo-je-c5', '1100', NULL, 4500, 0, 'RES-DEMO-0004'), ('demo-jl-c5b', 'demo-je-c5', '4000', 'demo-dept-front', 0, 4017.86, 'Room night'), ('demo-jl-c5c', 'demo-je-c5', '2200', NULL, 0, 482.14, 'Output VAT');
INSERT IGNORE INTO hotel_folio_items (item_id, reservation_id, posted_date, kind, description, amount, method, reference_no, source, source_id, entry_id, created_by) VALUES
  ('demo-folio-1', 'demo-res-1', CURDATE(), 'Deposit', 'Deposit · Bank transfer', -4500, 'Bank transfer', 'BDO-DEMO-1', 'manual', 'demo-folio-1', 'demo-je-c1', 'demo-user-frontdesk'),
  ('demo-folio-2', 'demo-res-2', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'Deposit', 'Deposit · Card', -3200, 'Card', 'APPR-DEMO-2', 'manual', 'demo-folio-2', 'demo-je-c2', 'demo-user-frontdesk'),
  ('demo-folio-3', 'demo-res-2', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Room', 'Room D102 · night of yesterday', 3200, NULL, NULL, 'Room night', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '%Y-%m-%d'), 'demo-je-c4', 'demo-user-frontdesk'),
  ('demo-folio-4', 'demo-res-4', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Room', 'Room D202 · night of yesterday', 4500, NULL, NULL, 'Room night', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '%Y-%m-%d'), 'demo-je-c5', 'demo-user-frontdesk');

INSERT IGNORE INTO hotel_hk_tasks (task_id, room_id, task_date, kind, employee_id, status) VALUES
  ('demo-hk-1', 'demo-room-104', CURDATE(), 'Checkout clean', 'demo-emp-attendant', 'Pending'),
  ('demo-hk-2', 'demo-room-102', CURDATE(), 'Stayover clean', 'demo-emp-attendant', 'Pending'),
  ('demo-hk-3', 'demo-room-205', CURDATE(), 'Checkout clean', 'demo-emp-attendant', 'Done');

-- =====================================================================
-- CORE2 Restaurant: menu with recipes (LOG1 demo items), tables, a booking and a banquet
-- =====================================================================
INSERT IGNORE INTO rest_menu_items (menu_item_id, code, name, category, kind, price, description) VALUES
  ('demo-menu-adobo', 'MNU-DEMO-01', 'Chicken adobo rice meal (Demo)', 'Mains', 'Food', 320, 'Braised chicken in soy and vinegar, with rice'),
  ('demo-menu-grill', 'MNU-DEMO-02', 'Grilled chicken (Demo)', 'Mains', 'Food', 380, 'Half chicken with garlic rice'),
  ('demo-menu-friedrice', 'MNU-DEMO-03', 'Garlic fried rice platter (Demo)', 'Mains', 'Food', 280, 'Good for 3'),
  ('demo-menu-halo', 'MNU-DEMO-04', 'Halo-halo (Demo)', 'Desserts', 'Food', 180, 'Shaved ice with sweet beans and leche flan'),
  ('demo-menu-brewed', 'MNU-DEMO-05', 'Brewed coffee (Demo)', 'Coffee and tea', 'Beverage', 120, NULL),
  ('demo-menu-iced', 'MNU-DEMO-06', 'Iced coffee (Demo)', 'Coffee and tea', 'Beverage', 150, NULL),
  ('demo-menu-shake', 'MNU-DEMO-07', 'Mango shake (Demo)', 'Drinks', 'Beverage', 160, NULL);
INSERT IGNORE INTO rest_recipe_lines (menu_item_id, item_id, qty) VALUES
  ('demo-menu-adobo', 'demo-item-chicken', 0.25), ('demo-menu-adobo', 'demo-item-rice', 0.2), ('demo-menu-adobo', 'demo-item-oil', 0.02),
  ('demo-menu-grill', 'demo-item-chicken', 0.35), ('demo-menu-grill', 'demo-item-rice', 0.2), ('demo-menu-grill', 'demo-item-oil', 0.02),
  ('demo-menu-friedrice', 'demo-item-rice', 0.45), ('demo-menu-friedrice', 'demo-item-oil', 0.04),
  ('demo-menu-brewed', 'demo-item-coffee', 0.015), ('demo-menu-iced', 'demo-item-coffee', 0.02);
INSERT IGNORE INTO rest_tables (table_id, outlet_id, name, seats)
SELECT CONCAT('demo-table-', t.n), o.outlet_id, t.n, t.seats FROM rest_outlets o
  JOIN (SELECT 'T1' n, 4 seats UNION ALL SELECT 'T2', 4 UNION ALL SELECT 'T3', 4 UNION ALL SELECT 'T4', 4 UNION ALL SELECT 'T5', 2 UNION ALL SELECT 'T6', 2 UNION ALL SELECT 'T7', 6 UNION ALL SELECT 'T8', 8) t
 WHERE o.name = 'Main restaurant';
INSERT IGNORE INTO rest_tables (table_id, outlet_id, name, seats)
SELECT CONCAT('demo-table-', t.n), o.outlet_id, t.n, 2 FROM rest_outlets o JOIN (SELECT 'B1' n UNION ALL SELECT 'B2' UNION ALL SELECT 'B3') t WHERE o.name = 'Lobby bar';
INSERT IGNORE INTO rest_table_bookings (booking_id, booking_no, outlet_id, table_id, guest_name, phone, party_size, reserved_at, notes, created_by)
SELECT 'demo-tbl-1', 'TBL-DEMO-0001', o.outlet_id, 'demo-table-T7', 'Lim family (Demo)', '09190001111', 6, CONCAT(CURDATE(), ' 19:00:00'), 'Birthday, cake at 8 PM', 'demo-user-server'
  FROM rest_outlets o WHERE o.name = 'Main restaurant';

-- A confirmed wedding in an ADM hall, with a deposit (OR + Dr 1010, Cr 2300).
INSERT IGNORE INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, terms_days) VALUES
  ('demo-cust-santos', 'CUS-DEMO-03', 'Santos–Reyes Wedding (Demo)', 'Individual', 'Liza Santos', 'liza.santos@demo.atiera.test', '09192223333', 0);
INSERT IGNORE INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at)
SELECT 'demo-resv-wedding', facility_id, 'demo-emp-banquet', 'Banquet EVT-DEMO-0001: Santos–Reyes wedding reception (Demo)',
       CONCAT(DATE_ADD(CURDATE(), INTERVAL 20 DAY), ' 16:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 20 DAY), ' 22:00:00'), 150, 'Approved', 'demo-user-banquet', 'demo-user-banquet', NOW()
  FROM facilities WHERE name = 'Function Hall A' LIMIT 1;
INSERT IGNORE INTO rest_events (event_id, event_no, customer_id, contact_name, contact_phone, event_name, event_type, event_date, start_time, end_time, facility_id, pax, package,
                                price_per_head, other_charges, total, deposit_required, deposit_paid, status, facility_reservation_id, coordinator_id, notes, created_by)
SELECT 'demo-evt-1', 'EVT-DEMO-0001', 'demo-cust-santos', 'Liza Santos', '09192223333', 'Santos–Reyes wedding reception (Demo)', 'Wedding', DATE_ADD(CURDATE(), INTERVAL 20 DAY), '16:00:00', '22:00:00',
       facility_id, 150, 'Package B: 5-course plated dinner, iced tea, cake', 1200, 15000, 195000, 97500, 50000, 'Confirmed', 'demo-resv-wedding', 'demo-emp-banquet', 'White and gold theme; 2 vegetarian guests', 'demo-user-banquet'
  FROM facilities WHERE name = 'Function Hall A' LIMIT 1;
INSERT IGNORE INTO fin_collections (collection_id, receipt_no, customer_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES
  ('demo-col-wedding', 'OR-DEMO-0001', 'demo-cust-santos', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 50000, 'Bank transfer', 'BPI-DEMO-55', '1010', 'Deposit EVT-DEMO-0001', 'demo-user-banquet');
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, posted_at) VALUES
  ('demo-je-c6', 'JE-DEMO-1006', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'OR-DEMO-0001 deposit for EVT-DEMO-0001 (demo)', 'Collection', 'demo-col-wedding', 'Posted', 'demo-user-banquet', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('demo-jl-c6a', 'demo-je-c6', '1010', NULL, 50000, 0, 'Bank transfer'), ('demo-jl-c6b', 'demo-je-c6', '2300', NULL, 0, 50000, 'Santos–Reyes Wedding (Demo)');

-- =====================================================================
-- LOG2 Fleet: two vehicles (insurance of one expires soon), a driver, trips and a fuel log
-- =====================================================================
INSERT IGNORE INTO fleet_vehicles (vehicle_id, plate_no, name, type, seats, fuel_type, odometer, status, or_cr_expiry, insurance_expiry, department_id, notes) VALUES
  ('demo-veh-hiace', 'DEMO 1001', 'Toyota Hiace (Demo)', 'Van', 12, 'Diesel', 45210, 'Available', DATE_ADD(CURDATE(), INTERVAL 6 MONTH), DATE_ADD(CURDATE(), INTERVAL 20 DAY), 'demo-dept-logistics', 'Airport transfers and staff trips'),
  ('demo-veh-innova', 'DEMO 2002', 'Toyota Innova (Demo)', 'SUV', 7, 'Diesel', 23100, 'Available', DATE_ADD(CURDATE(), INTERVAL 10 MONTH), DATE_ADD(CURDATE(), INTERVAL 9 MONTH), 'demo-dept-logistics', 'VIP transfers');
INSERT IGNORE INTO fleet_drivers (employee_id, license_no, license_type, license_expiry) VALUES
  ('demo-emp-driver', 'N01-23-456789', 'Professional', DATE_ADD(CURDATE(), INTERVAL 1 YEAR));
INSERT IGNORE INTO fleet_trips (trip_id, trip_no, purpose, trip_type, employee_id, department_id, reservation_id, pickup, destination, depart_at, return_at, passengers, vehicle_id, driver_id, status, charge_amount, approved_by, approved_at, created_by) VALUES
  ('demo-trip-1', 'TRP-DEMO-0001', 'Airport transfer for Maria Santos (Demo) (RES-DEMO-0001)', 'Guest transfer', 'demo-emp-frontdesk', 'demo-dept-front', 'demo-res-1', 'NAIA Terminal 3', 'Hotel',
   CONCAT(CURDATE(), ' 12:30:00'), CONCAT(CURDATE(), ' 15:00:00'), 2, NULL, NULL, 'Requested', 1500, NULL, NULL, 'demo-user-frontdesk'),
  ('demo-trip-2', 'TRP-DEMO-0002', 'Bank deposit and supplier documents (Demo)', 'Staff trip', 'demo-emp-accountant', 'demo-dept-finance', NULL, 'Hotel', 'BDO Makati branch',
   CONCAT(DATE_ADD(CURDATE(), INTERVAL 1 DAY), ' 09:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 1 DAY), ' 11:00:00'), 1, 'demo-veh-innova', 'demo-emp-driver', 'Approved', 0, 'demo-user-dispatcher', NOW(), 'demo-user-accountant');
-- Petty cash fund for fuel, and one fill-up last week (Dr 5600 Logistics, Cr 1020).
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, approved_by, posted_at) VALUES
  ('demo-je-c7', 'JE-DEMO-1007', DATE_FORMAT(CURDATE(), '%Y-01-01'), 'Opening petty cash fund (demo)', 'Opening balance', 'demo-petty', 'Posted', 'demo-user-accountant', 'demo-user-finmanager', NOW()),
  ('demo-je-c8', 'JE-DEMO-1008', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'Fuel DEMO 1001 · 40 L (demo)', 'Fuel', 'demo-fuel-1', 'Posted', 'demo-user-dispatcher', NULL, NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('demo-jl-c7a', 'demo-je-c7', '1020', NULL, 20000, 0, 'Petty cash'), ('demo-jl-c7b', 'demo-je-c7', '3000', NULL, 0, 20000, 'Opening balance'),
  ('demo-jl-c8a', 'demo-je-c8', '5600', 'demo-dept-logistics', 2400, 0, 'DEMO 1001'), ('demo-jl-c8b', 'demo-je-c8', '1020', NULL, 0, 2400, 'Fuel');
INSERT IGNORE INTO fleet_fuel_logs (fuel_id, vehicle_id, fuel_date, liters, amount, odometer, station, receipt_no, paid_from, department_id, created_by) VALUES
  ('demo-fuel-1', 'demo-veh-hiace', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 40, 2400, 45050, 'Petron EDSA (Demo)', 'SI-88123', '1020', 'demo-dept-logistics', 'demo-user-dispatcher');
INSERT IGNORE INTO fin_budget_usage (usage_id, fiscal_year, department_id, account_code, amount, kind, source, source_id) VALUES
  ('demo-use-fuel1', YEAR(CURDATE()), 'demo-dept-logistics', '5600', 2400, 'Actual', 'fleet_fuel_logs', 'demo-fuel-1');

-- =====================================================================
-- HR3 links: staffing planner departments, shifts for the hotel and fleet staff, and one approved leave
-- (the dispatch and housekeeping pickers show who is on shift; the driver is on leave in three days)
-- =====================================================================
UPDATE erp_settings SET value = 'demo-dept-housekeeping' WHERE setting_key = 'staffing_dept_housekeeping' AND value = '';
UPDATE erp_settings SET value = 'demo-dept-front' WHERE setting_key = 'staffing_dept_frontoffice' AND value = '';
UPDATE erp_settings SET value = 'demo-dept-fnb' WHERE setting_key = 'staffing_dept_fnb' AND value = '';
USE hr3_maindbhr3;
INSERT IGNORE INTO employee_schedules (schedule_id, employee_id, shift_id, work_date, status, notes) VALUES
  ('demo-sched-c1', 'demo-emp-driver', 'demo-shift-day', CURDATE(), 'scheduled', 'Demo'),
  ('demo-sched-c2', 'demo-emp-driver', 'demo-shift-day', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'scheduled', 'Demo'),
  ('demo-sched-c3', 'demo-emp-attendant', 'demo-shift-day', CURDATE(), 'scheduled', 'Demo'),
  ('demo-sched-c4', 'demo-emp-attendant', 'demo-shift-day', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'scheduled', 'Demo'),
  ('demo-sched-c5', 'demo-emp-frontdesk', 'demo-shift-day', CURDATE(), 'scheduled', 'Demo'),
  ('demo-sched-c6', 'demo-emp-server', 'demo-shift-day', CURDATE(), 'scheduled', 'Demo');
INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, created_at)
SELECT 'demo-emp-driver', leave_type_id, DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 1, 'Approved', 'Demo vacation (driver)', NOW()
  FROM leave_types WHERE leave_name = 'Vacation Leave'
   AND NOT EXISTS (SELECT 1 FROM leave_requests WHERE employee_id = 'demo-emp-driver' AND reason = 'Demo vacation (driver)')
 LIMIT 1;
USE hr3_employeedbhr3;

-- =====================================================================
-- Guest website: photos for the demo room types (sample photos shipped with the system) and one online
-- table request waiting in CORE2 → Tables → Online requests
-- =====================================================================
INSERT IGNORE INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order) VALUES
  ('demo-photo-std-1', 'room_type', 'demo-rt-std', 'asset:room-standard-1.jpg', 'Standard Room', 1),
  ('demo-photo-std-2', 'room_type', 'demo-rt-std', 'asset:room-standard-2.jpg', 'Standard Room with a work corner', 2),
  ('demo-photo-dlx-1', 'room_type', 'demo-rt-dlx', 'asset:room-deluxe-1.jpg', 'Deluxe Room', 1),
  ('demo-photo-dlx-2', 'room_type', 'demo-rt-dlx', 'asset:room-deluxe-2.jpg', 'Deluxe Room at night', 2),
  ('demo-photo-ste-1', 'room_type', 'demo-rt-ste', 'asset:room-suite-1.jpg', 'Executive Suite living area', 1),
  ('demo-photo-ste-2', 'room_type', 'demo-rt-ste', 'asset:room-suite-2.jpg', 'Executive Suite bedroom', 2);
INSERT IGNORE INTO rest_table_bookings (booking_id, booking_no, outlet_id, guest_name, phone, email, party_size, reserved_at, status, source, notes)
SELECT 'demo-tbl-online-1', 'TBL-DEMO-0002', outlet_id, 'Paolo Reyes (Demo)', '+63 900 000 0001', 'paolo.reyes@demo.atiera.test', 4,
       CONCAT(DATE_ADD(CURDATE(), INTERVAL 2 DAY), ' 19:00:00'), 'Requested', 'Online', 'Birthday dinner, cake at 8 PM (demo)'
  FROM rest_outlets WHERE name = 'Main restaurant' LIMIT 1;
