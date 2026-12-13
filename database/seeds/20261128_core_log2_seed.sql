-- Sample data for CORE1 Hotel, CORE2 Restaurant and LOG2 Fleet. Import after the HR, ADM and LOG1/FIN seeds
-- and database/migrations/20261128_core1_core2_log2.sql. Remove with 20261128_core_log2_seed_remove.sql
-- (run it first, before the other seed removal scripts). Every amount has its journal entry.
--
-- Password for each listed account: Demo@12345
--   demo.frontdesk    Front Desk Officer        demo.housekeeping  Housekeeping Supervisor   demo.attendant  Room Attendant
--   demo.restaurant   Restaurant Supervisor     demo.server        Restaurant Server         demo.cook       Kitchen Staff
--   demo.banquet      Banquet Coordinator       demo.dispatcher    Fleet Dispatcher          demo.driver     Driver
SET NAMES utf8mb4;
SET @pw = '$2y$10$UARLBg9r5.lUfXSY0zUJku8BIMlEOalV6/.bH7M8eXfZJ6JECU21i'; -- Demo@12345

INSERT IGNORE INTO departments (department_id, code, name, description) VALUES
  ('dept-housekeeping', 'HSK', 'Housekeeping', 'Room cleaning and linen'),
  ('dept-fnb', 'FNB', 'Food & Beverage', 'Restaurant, bar, room service and banquets');
-- A fresh install already has a Food & Beverage department (code FNB) with its own id, so the insert above is
-- skipped there: everything below uses whichever department holds the code.
SET @fnb = (SELECT department_id FROM departments WHERE code = 'FNB' LIMIT 1);
INSERT IGNORE INTO positions (position_id, code, title, grade, default_hours_per_week, department_id) VALUES
  ('pos-frontdesk-officer', 'FDO', 'Front Desk Officer', 'SG-2', 48, 'dept-front'),
  ('pos-hk-supervisor', 'HKS', 'Housekeeping Supervisor', 'SG-3', 48, 'dept-housekeeping'),
  ('pos-attendant', 'RA', 'Room Attendant', 'SG-1', 48, 'dept-housekeeping'),
  ('pos-fnb-supervisor', 'FBS', 'Restaurant Supervisor', 'SG-3', 48, @fnb),
  ('pos-server', 'SRV', 'Restaurant Server', 'SG-1', 48, @fnb),
  ('pos-cook', 'COOK', 'Line Cook', 'SG-1', 48, @fnb),
  ('pos-banquet', 'BQT', 'Banquet Coordinator', 'SG-2', 48, @fnb),
  ('pos-dispatcher', 'DSP', 'Fleet Dispatcher', 'SG-2', 48, 'dept-logistics'),
  ('pos-driver', 'DRV', 'Driver', 'SG-1', 48, 'dept-logistics');

INSERT IGNORE INTO users (user_id, username, email, password_hash, is_active, is_verified, consent_accepted_at, created_at)
SELECT CONCAT('user-', u.k), CONCAT('demo.', u.k), CONCAT(u.k, '@demo.atiera.test'), @pw, 1, 1, NOW(), NOW()
  FROM (SELECT 'frontdesk' k UNION ALL SELECT 'housekeeping' UNION ALL SELECT 'attendant' UNION ALL SELECT 'restaurant' UNION ALL SELECT 'server'
        UNION ALL SELECT 'cook' UNION ALL SELECT 'banquet' UNION ALL SELECT 'dispatcher' UNION ALL SELECT 'driver') u;
INSERT IGNORE INTO user_profiles (user_id, first_name, last_name, timezone, locale) VALUES
  ('user-frontdesk', 'Faye', 'Front Desk', 'Asia/Manila', 'en'),
  ('user-housekeeping', 'Helen', 'Housekeeping', 'Asia/Manila', 'en'),
  ('user-attendant', 'Ana', 'Attendant', 'Asia/Manila', 'en'),
  ('user-restaurant', 'Rico', 'Restaurant', 'Asia/Manila', 'en'),
  ('user-server', 'Sam', 'Server', 'Asia/Manila', 'en'),
  ('user-cook', 'Carlo', 'Cook', 'Asia/Manila', 'en'),
  ('user-banquet', 'Bianca', 'Banquets', 'Asia/Manila', 'en'),
  ('user-dispatcher', 'Dante', 'Dispatcher', 'Asia/Manila', 'en'),
  ('user-driver', 'Dino', 'Driver', 'Asia/Manila', 'en');
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT d.user_id, r.role_id FROM (
        SELECT 'user-frontdesk' user_id, 'Front Desk Officer' role UNION ALL SELECT 'user-housekeeping', 'Housekeeping Supervisor'
        UNION ALL SELECT 'user-attendant', 'Room Attendant' UNION ALL SELECT 'user-restaurant', 'Restaurant Supervisor'
        UNION ALL SELECT 'user-server', 'Restaurant Server' UNION ALL SELECT 'user-cook', 'Kitchen Staff'
        UNION ALL SELECT 'user-banquet', 'Banquet Coordinator' UNION ALL SELECT 'user-dispatcher', 'Fleet Dispatcher'
        UNION ALL SELECT 'user-driver', 'Driver') d JOIN roles r ON r.name = d.role;
INSERT IGNORE INTO user_roles (user_id, role_id)
SELECT CONCAT('user-', u.k), r.role_id FROM (SELECT 'frontdesk' k UNION ALL SELECT 'housekeeping' UNION ALL SELECT 'attendant' UNION ALL SELECT 'restaurant'
        UNION ALL SELECT 'server' UNION ALL SELECT 'cook' UNION ALL SELECT 'banquet' UNION ALL SELECT 'dispatcher' UNION ALL SELECT 'driver') u JOIN roles r ON r.name = 'Employee';

INSERT IGNORE INTO employees (employee_id, employee_code, first_name, last_name, gender, personal_email, phone, hire_date, department_id, position_id, contract_type_id, status, salary_currency, salary_amount, user_id)
SELECT e.id, e.code, e.fn, e.ln, e.g, CONCAT(e.k, '@demo.atiera.test'), '09170000000', '2024-08-01', e.dept, e.pos, (SELECT contract_type_id FROM contract_types WHERE name = 'Regular' LIMIT 1), 1, 'PHP', e.salary, CONCAT('user-', e.k)
  FROM (SELECT 'emp-frontdesk' id, 'EMP-015' code, 'Faye' fn, 'Front Desk' ln, 'Female' g, 'frontdesk' k, 'dept-front' dept, 'pos-frontdesk-officer' pos, 22000 salary
        UNION ALL SELECT 'emp-housekeeping', 'EMP-016', 'Helen', 'Housekeeping', 'Female', 'housekeeping', 'dept-housekeeping', 'pos-hk-supervisor', 26000
        UNION ALL SELECT 'emp-attendant', 'EMP-017', 'Ana', 'Attendant', 'Female', 'attendant', 'dept-housekeeping', 'pos-attendant', 16500
        UNION ALL SELECT 'emp-restaurant', 'EMP-018', 'Rico', 'Restaurant', 'Male', 'restaurant', @fnb, 'pos-fnb-supervisor', 28000
        UNION ALL SELECT 'emp-server', 'EMP-019', 'Sam', 'Server', 'Male', 'server', @fnb, 'pos-server', 16500
        UNION ALL SELECT 'emp-cook', 'EMP-020', 'Carlo', 'Cook', 'Male', 'cook', @fnb, 'pos-cook', 18000
        UNION ALL SELECT 'emp-banquet', 'EMP-021', 'Bianca', 'Banquets', 'Female', 'banquet', @fnb, 'pos-banquet', 24000
        UNION ALL SELECT 'emp-dispatcher', 'EMP-022', 'Dante', 'Dispatcher', 'Male', 'dispatcher', 'dept-logistics', 'pos-dispatcher', 23000
        UNION ALL SELECT 'emp-driver', 'EMP-023', 'Dino', 'Driver', 'Male', 'driver', 'dept-logistics', 'pos-driver', 17500) e;

-- Revenue departments for the seeded records (only when not set yet).
UPDATE erp_settings SET value = 'dept-front' WHERE setting_key = 'hotel_department_id' AND value = '';
UPDATE rest_outlets SET department_id = @fnb WHERE department_id IS NULL;
INSERT IGNORE INTO fin_budgets (budget_id, fiscal_year, department_id, account_code, amount, notes, updated_by) VALUES
  ('bud-fnb-food', YEAR(CURDATE()), @fnb, '5000', 400000, 'Restaurant food cost', 'user-finmanager'),
  ('bud-log-fuel', YEAR(CURDATE()), 'dept-logistics', '5600', 120000, 'Fleet fuel', 'user-finmanager'),
  ('bud-hsk-amen', YEAR(CURDATE()), 'dept-housekeeping', '5200', 180000, 'Guest amenities', 'user-finmanager');

-- =====================================================================
-- CORE1 Hotel: room types, rooms, guests and reservations at each step
-- =====================================================================
INSERT IGNORE INTO hotel_room_types (type_id, code, name, description, max_guests, base_rate, extra_person_rate, amenities, sort_order) VALUES
  ('rt-std', 'STD', 'Standard Room', 'Cozy room with a queen bed, ideal for business travelers.', 2, 3200, 0, 'Queen bed · Wi-Fi · smart TV', 1),
  ('rt-dlx', 'DLX', 'Deluxe Room', 'Larger room with a city view and breakfast for two.', 3, 4500, 800, 'King bed · city view · breakfast for 2', 2),
  ('rt-ste', 'STE', 'Executive Suite', 'Separate living area, bathtub and lounge access.', 4, 8500, 1000, 'King bed · living room · bathtub · lounge', 3);
INSERT IGNORE INTO hotel_rates (rate_id, type_id, name, start_date, end_date, rate) VALUES
  ('rate-xmas', 'rt-dlx', 'Christmas season', CONCAT(YEAR(CURDATE()), '-12-20'), CONCAT(YEAR(CURDATE()) + 1, '-01-03'), 5500);
INSERT IGNORE INTO hotel_rooms (room_id, room_no, type_id, floor, housekeeping_status, status_note) VALUES
  ('room-101', 'D101', 'rt-std', 1, 'Inspected', NULL), ('room-102', 'D102', 'rt-std', 1, 'Clean', NULL),
  ('room-103', 'D103', 'rt-std', 1, 'Inspected', NULL), ('room-104', 'D104', 'rt-std', 1, 'Dirty', NULL),
  ('room-105', 'D105', 'rt-std', 1, 'Inspected', NULL), ('room-106', 'D106', 'rt-std', 1, 'Out of order', 'Aircon leak, waiting for parts'),
  ('room-201', 'D201', 'rt-dlx', 2, 'Inspected', NULL), ('room-202', 'D202', 'rt-dlx', 2, 'Clean', NULL),
  ('room-203', 'D203', 'rt-dlx', 2, 'Inspected', NULL), ('room-204', 'D204', 'rt-dlx', 2, 'Inspected', NULL),
  ('room-205', 'D205', 'rt-dlx', 2, 'Clean', NULL),
  ('room-301', 'D301', 'rt-ste', 3, 'Inspected', NULL), ('room-302', 'D302', 'rt-ste', 3, 'Inspected', NULL);

INSERT IGNORE INTO hotel_guests (guest_id, first_name, last_name, email, phone, nationality, vip, notes, customer_id) VALUES
  ('guest-1', 'Maria', 'Santos', 'maria.santos@demo.atiera.test', '09181112222', 'Filipino', 1, 'Prefers a high floor and extra pillows', NULL),
  ('guest-2', 'John', 'Miller', 'john.miller@demo.atiera.test', '09183334444', 'American', 0, NULL, NULL),
  ('guest-3', 'Aiko', 'Tanaka', 'aiko.tanaka@demo.atiera.test', '09185556666', 'Japanese', 0, NULL, NULL),
  ('guest-4', 'Paolo', 'Reyes', 'paolo.reyes@demo.atiera.test', '09187778888', 'Filipino', 0, 'Acme travel desk books for him', 'cust-acme');

INSERT IGNORE INTO hotel_reservations (reservation_id, res_no, guest_id, type_id, room_id, arrival, departure, adults, rate, stay_total, source, customer_id, status, special_requests, deposit_required, deposit_applied, checked_in_at, created_by, confirmed_by) VALUES
  ('res-1', 'RES-0001', 'guest-1', 'rt-dlx', 'room-201', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 2 DAY), 2, 4500, 9000, 'Phone', NULL, 'Confirmed', 'Airport pickup at 1 PM, flight PR 101', 4500, 0, NULL, 'user-frontdesk', 'user-frontdesk'),
  ('res-2', 'RES-0002', 'guest-2', 'rt-std', 'room-102', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1, 3200, 6400, 'Email', NULL, 'Checked in', NULL, 3200, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'user-frontdesk', 'user-frontdesk'),
  ('res-3', 'RES-0003', 'guest-3', 'rt-ste', NULL, DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 10 DAY), 2, 8500, 25500, 'Online', NULL, 'Request', 'Anniversary trip, quiet room please', 0, 0, NULL, NULL, NULL),
  ('res-4', 'RES-0004', 'guest-4', 'rt-dlx', 'room-202', DATE_SUB(CURDATE(), INTERVAL 1 DAY), CURDATE(), 1, 4500, 4500, 'Corporate', 'cust-acme', 'Checked in', NULL, 0, 1, DATE_SUB(NOW(), INTERVAL 1 DAY), 'user-frontdesk', 'user-frontdesk');

-- Folios and their journal entries (prices include VAT: 3,200 = 2,857.14 + 342.86; 4,500 = 4,017.86 + 482.14).
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, posted_at) VALUES
  ('je-c1', 'JE-1001', CURDATE(), 'RES-0001: deposit', 'Folio', 'folio-1', 'Posted', 'user-frontdesk', NOW()),
  ('je-c2', 'JE-1002', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'RES-0002: deposit', 'Folio', 'folio-2', 'Posted', 'user-frontdesk', NOW()),
  ('je-c3', 'JE-1003', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'RES-0002: deposit applied at check-in', 'Deposit applied', 'res-2', 'Posted', 'user-frontdesk', NOW()),
  ('je-c4', 'JE-1004', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'RES-0002: room night', 'Folio', 'folio-3', 'Posted', 'user-frontdesk', NOW()),
  ('je-c5', 'JE-1005', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'RES-0004: room night', 'Folio', 'folio-4', 'Posted', 'user-frontdesk', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('jl-c1a', 'je-c1', '1010', NULL, 4500, 0, 'Bank transfer'), ('jl-c1b', 'je-c1', '2300', NULL, 0, 4500, 'RES-0001'),
  ('jl-c2a', 'je-c2', '1010', NULL, 3200, 0, 'Card'), ('jl-c2b', 'je-c2', '2300', NULL, 0, 3200, 'RES-0002'),
  ('jl-c3a', 'je-c3', '2300', NULL, 3200, 0, NULL), ('jl-c3b', 'je-c3', '1100', NULL, 0, 3200, 'RES-0002'),
  ('jl-c4a', 'je-c4', '1100', NULL, 3200, 0, 'RES-0002'), ('jl-c4b', 'je-c4', '4000', 'dept-front', 0, 2857.14, 'Room night'), ('jl-c4c', 'je-c4', '2200', NULL, 0, 342.86, 'Output VAT'),
  ('jl-c5a', 'je-c5', '1100', NULL, 4500, 0, 'RES-0004'), ('jl-c5b', 'je-c5', '4000', 'dept-front', 0, 4017.86, 'Room night'), ('jl-c5c', 'je-c5', '2200', NULL, 0, 482.14, 'Output VAT');
INSERT IGNORE INTO hotel_folio_items (item_id, reservation_id, posted_date, kind, description, amount, method, reference_no, source, source_id, entry_id, created_by) VALUES
  ('folio-1', 'res-1', CURDATE(), 'Deposit', 'Deposit · Bank transfer', -4500, 'Bank transfer', 'BDO-1', 'manual', 'folio-1', 'je-c1', 'user-frontdesk'),
  ('folio-2', 'res-2', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 'Deposit', 'Deposit · Card', -3200, 'Card', 'APPR-2', 'manual', 'folio-2', 'je-c2', 'user-frontdesk'),
  ('folio-3', 'res-2', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Room', 'Room D102 · night of yesterday', 3200, NULL, NULL, 'Room night', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '%Y-%m-%d'), 'je-c4', 'user-frontdesk'),
  ('folio-4', 'res-4', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 'Room', 'Room D202 · night of yesterday', 4500, NULL, NULL, 'Room night', DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 1 DAY), '%Y-%m-%d'), 'je-c5', 'user-frontdesk');

INSERT IGNORE INTO hotel_hk_tasks (task_id, room_id, task_date, kind, employee_id, status) VALUES
  ('hk-1', 'room-104', CURDATE(), 'Checkout clean', 'emp-attendant', 'Pending'),
  ('hk-2', 'room-102', CURDATE(), 'Stayover clean', 'emp-attendant', 'Pending'),
  ('hk-3', 'room-205', CURDATE(), 'Checkout clean', 'emp-attendant', 'Done');

-- =====================================================================
-- CORE2 Restaurant: menu with recipes (LOG1 seeded items), tables, a booking and a banquet
-- =====================================================================
INSERT IGNORE INTO rest_menu_items (menu_item_id, code, name, category, kind, price, description) VALUES
  ('menu-adobo', 'MNU-01', 'Chicken adobo rice meal', 'Mains', 'Food', 320, 'Braised chicken in soy and vinegar, with rice'),
  ('menu-grill', 'MNU-02', 'Grilled chicken', 'Mains', 'Food', 380, 'Half chicken with garlic rice'),
  ('menu-friedrice', 'MNU-03', 'Garlic fried rice platter', 'Mains', 'Food', 280, 'Good for 3'),
  ('menu-halo', 'MNU-04', 'Halo-halo', 'Desserts', 'Food', 180, 'Shaved ice with sweet beans and leche flan'),
  ('menu-brewed', 'MNU-05', 'Brewed coffee', 'Coffee and tea', 'Beverage', 120, NULL),
  ('menu-iced', 'MNU-06', 'Iced coffee', 'Coffee and tea', 'Beverage', 150, NULL),
  ('menu-shake', 'MNU-07', 'Mango shake', 'Drinks', 'Beverage', 160, NULL);
INSERT IGNORE INTO rest_recipe_lines (menu_item_id, item_id, qty) VALUES
  ('menu-adobo', 'item-chicken', 0.25), ('menu-adobo', 'item-rice', 0.2), ('menu-adobo', 'item-oil', 0.02),
  ('menu-grill', 'item-chicken', 0.35), ('menu-grill', 'item-rice', 0.2), ('menu-grill', 'item-oil', 0.02),
  ('menu-friedrice', 'item-rice', 0.45), ('menu-friedrice', 'item-oil', 0.04),
  ('menu-brewed', 'item-coffee', 0.015), ('menu-iced', 'item-coffee', 0.02);
INSERT IGNORE INTO rest_tables (table_id, outlet_id, name, seats)
SELECT CONCAT('table-', t.n), o.outlet_id, t.n, t.seats FROM rest_outlets o
  JOIN (SELECT 'T1' n, 4 seats UNION ALL SELECT 'T2', 4 UNION ALL SELECT 'T3', 4 UNION ALL SELECT 'T4', 4 UNION ALL SELECT 'T5', 2 UNION ALL SELECT 'T6', 2 UNION ALL SELECT 'T7', 6 UNION ALL SELECT 'T8', 8) t
 WHERE o.name = 'Main restaurant';
INSERT IGNORE INTO rest_tables (table_id, outlet_id, name, seats)
SELECT CONCAT('table-', t.n), o.outlet_id, t.n, 2 FROM rest_outlets o JOIN (SELECT 'B1' n UNION ALL SELECT 'B2' UNION ALL SELECT 'B3') t WHERE o.name = 'Lobby bar';
INSERT IGNORE INTO rest_table_bookings (booking_id, booking_no, outlet_id, table_id, guest_name, phone, party_size, reserved_at, notes, created_by)
SELECT 'tbl-1', 'TBL-0001', o.outlet_id, 'table-T7', 'Lim family', '09190001111', 6, CONCAT(CURDATE(), ' 19:00:00'), 'Birthday, cake at 8 PM', 'user-server'
  FROM rest_outlets o WHERE o.name = 'Main restaurant';

-- A confirmed wedding in an ADM hall, with a deposit (OR + Dr 1010, Cr 2300).
INSERT IGNORE INTO fin_customers (customer_id, code, name, type, contact_person, email, phone, terms_days) VALUES
  ('cust-santos', 'CUS-03', 'Santos–Reyes Wedding', 'Individual', 'Liza Santos', 'liza.santos@demo.atiera.test', '09192223333', 0);
INSERT IGNORE INTO facility_reservations (reservation_id, facility_id, employee_id, purpose, start_at, end_at, attendees, status, requested_by, reviewed_by, reviewed_at)
SELECT 'resv-wedding', facility_id, 'emp-banquet', 'Banquet EVT-0001: Santos–Reyes wedding reception',
       CONCAT(DATE_ADD(CURDATE(), INTERVAL 20 DAY), ' 16:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 20 DAY), ' 22:00:00'), 150, 'Approved', 'user-banquet', 'user-banquet', NOW()
  FROM facilities WHERE name = 'Function Hall A' LIMIT 1;
INSERT IGNORE INTO rest_events (event_id, event_no, customer_id, contact_name, contact_phone, event_name, event_type, event_date, start_time, end_time, facility_id, pax, package,
                                price_per_head, other_charges, total, deposit_required, deposit_paid, status, facility_reservation_id, coordinator_id, notes, created_by)
SELECT 'evt-1', 'EVT-0001', 'cust-santos', 'Liza Santos', '09192223333', 'Santos–Reyes wedding reception', 'Wedding', DATE_ADD(CURDATE(), INTERVAL 20 DAY), '16:00:00', '22:00:00',
       facility_id, 150, 'Package B: 5-course plated dinner, iced tea, cake', 1200, 15000, 195000, 97500, 50000, 'Confirmed', 'resv-wedding', 'emp-banquet', 'White and gold theme; 2 vegetarian guests', 'user-banquet'
  FROM facilities WHERE name = 'Function Hall A' LIMIT 1;
INSERT IGNORE INTO fin_collections (collection_id, receipt_no, customer_id, received_date, amount, method, reference_no, deposit_account, notes, received_by) VALUES
  ('col-wedding', 'OR-0001', 'cust-santos', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 50000, 'Bank transfer', 'BPI-55', '1010', 'Deposit EVT-0001', 'user-banquet');
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, posted_at) VALUES
  ('je-c6', 'JE-1006', DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'OR-0001 deposit for EVT-0001', 'Collection', 'col-wedding', 'Posted', 'user-banquet', NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('jl-c6a', 'je-c6', '1010', NULL, 50000, 0, 'Bank transfer'), ('jl-c6b', 'je-c6', '2300', NULL, 0, 50000, 'Santos–Reyes Wedding');

-- =====================================================================
-- LOG2 Fleet: two vehicles (insurance of one expires soon), a driver, trips and a fuel log
-- =====================================================================
INSERT IGNORE INTO fleet_vehicles (vehicle_id, plate_no, name, type, seats, fuel_type, odometer, status, or_cr_expiry, insurance_expiry, department_id, notes) VALUES
  ('veh-hiace', 'NAB 1001', 'Toyota Hiace', 'Van', 12, 'Diesel', 45210, 'Available', DATE_ADD(CURDATE(), INTERVAL 6 MONTH), DATE_ADD(CURDATE(), INTERVAL 20 DAY), 'dept-logistics', 'Airport transfers and staff trips'),
  ('veh-innova', 'NAB 2002', 'Toyota Innova', 'SUV', 7, 'Diesel', 23100, 'Available', DATE_ADD(CURDATE(), INTERVAL 10 MONTH), DATE_ADD(CURDATE(), INTERVAL 9 MONTH), 'dept-logistics', 'VIP transfers');
INSERT IGNORE INTO fleet_drivers (employee_id, license_no, license_type, license_expiry) VALUES
  ('emp-driver', 'N01-23-456789', 'Professional', DATE_ADD(CURDATE(), INTERVAL 1 YEAR));
INSERT IGNORE INTO fleet_trips (trip_id, trip_no, purpose, trip_type, employee_id, department_id, reservation_id, pickup, destination, depart_at, return_at, passengers, vehicle_id, driver_id, status, charge_amount, approved_by, approved_at, created_by) VALUES
  ('trip-1', 'TRP-0001', 'Airport transfer for Maria Santos (RES-0001)', 'Guest transfer', 'emp-frontdesk', 'dept-front', 'res-1', 'NAIA Terminal 3', 'Hotel',
   CONCAT(CURDATE(), ' 12:30:00'), CONCAT(CURDATE(), ' 15:00:00'), 2, NULL, NULL, 'Requested', 1500, NULL, NULL, 'user-frontdesk'),
  ('trip-2', 'TRP-0002', 'Bank deposit and supplier documents', 'Staff trip', 'emp-accountant', 'dept-finance', NULL, 'Hotel', 'BDO Makati branch',
   CONCAT(DATE_ADD(CURDATE(), INTERVAL 1 DAY), ' 09:00:00'), CONCAT(DATE_ADD(CURDATE(), INTERVAL 1 DAY), ' 11:00:00'), 1, 'veh-innova', 'emp-driver', 'Approved', 0, 'user-dispatcher', NOW(), 'user-accountant');
-- Petty cash fund for fuel, and one fill-up last week (Dr 5600 Logistics, Cr 1020).
INSERT IGNORE INTO fin_journal (entry_id, entry_no, entry_date, description, source, source_id, status, created_by, approved_by, posted_at) VALUES
  ('je-c7', 'JE-1007', DATE_FORMAT(CURDATE(), '%Y-01-01'), 'Opening petty cash fund', 'Opening balance', 'petty', 'Posted', 'user-accountant', 'user-finmanager', NOW()),
  ('je-c8', 'JE-1008', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 'Fuel NAB 1001 · 40 L', 'Fuel', 'fuel-1', 'Posted', 'user-dispatcher', NULL, NOW());
INSERT IGNORE INTO fin_journal_lines (line_id, entry_id, account_code, department_id, debit, credit, memo) VALUES
  ('jl-c7a', 'je-c7', '1020', NULL, 20000, 0, 'Petty cash'), ('jl-c7b', 'je-c7', '3000', NULL, 0, 20000, 'Opening balance'),
  ('jl-c8a', 'je-c8', '5600', 'dept-logistics', 2400, 0, 'NAB 1001'), ('jl-c8b', 'je-c8', '1020', NULL, 0, 2400, 'Fuel');
INSERT IGNORE INTO fleet_fuel_logs (fuel_id, vehicle_id, fuel_date, liters, amount, odometer, station, receipt_no, paid_from, department_id, created_by) VALUES
  ('fuel-1', 'veh-hiace', DATE_SUB(CURDATE(), INTERVAL 6 DAY), 40, 2400, 45050, 'Petron EDSA', 'SI-88123', '1020', 'dept-logistics', 'user-dispatcher');
INSERT IGNORE INTO fin_budget_usage (usage_id, fiscal_year, department_id, account_code, amount, kind, source, source_id) VALUES
  ('use-fuel1', YEAR(CURDATE()), 'dept-logistics', '5600', 2400, 'Actual', 'fleet_fuel_logs', 'fuel-1');

-- =====================================================================
-- HR3 links: staffing planner departments, shifts for the hotel and fleet staff, and one approved leave
-- (the dispatch and housekeeping pickers show who is on shift; the driver is on leave in three days)
-- =====================================================================
UPDATE erp_settings SET value = 'dept-housekeeping' WHERE setting_key = 'staffing_dept_housekeeping' AND value = '';
UPDATE erp_settings SET value = 'dept-front' WHERE setting_key = 'staffing_dept_frontoffice' AND value = '';
UPDATE erp_settings SET value = @fnb WHERE setting_key = 'staffing_dept_fnb' AND value = '';
INSERT IGNORE INTO employee_schedules (schedule_id, employee_id, shift_id, work_date, status, notes) VALUES
  ('sched-c1', 'emp-driver', 'shift-day', CURDATE(), 'scheduled', NULL),
  ('sched-c2', 'emp-driver', 'shift-day', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'scheduled', NULL),
  ('sched-c3', 'emp-attendant', 'shift-day', CURDATE(), 'scheduled', NULL),
  ('sched-c4', 'emp-attendant', 'shift-day', DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'scheduled', NULL),
  ('sched-c5', 'emp-frontdesk', 'shift-day', CURDATE(), 'scheduled', NULL),
  ('sched-c6', 'emp-server', 'shift-day', CURDATE(), 'scheduled', NULL);
INSERT INTO leave_requests (employee_id, leave_type_id, start_date, end_date, total_days, status, reason, created_at)
SELECT 'emp-driver', leave_type_id, DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 1, 'Approved', 'Vacation', NOW()
  FROM leave_types WHERE leave_name = 'Vacation Leave'
   AND NOT EXISTS (SELECT 1 FROM leave_requests WHERE employee_id = 'emp-driver' AND reason = 'Vacation')
 LIMIT 1;

-- =====================================================================
-- Guest website: photos for the seeded room types (sample photos shipped with the system) and one online
-- table request waiting in CORE2 → Tables → Online requests
-- =====================================================================
INSERT IGNORE INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order) VALUES
  ('photo-std-1', 'room_type', 'rt-std', 'asset:room-standard-1.jpg', 'Standard Room', 1),
  ('photo-std-2', 'room_type', 'rt-std', 'asset:room-standard-2.jpg', 'Standard Room with a work corner', 2),
  ('photo-dlx-1', 'room_type', 'rt-dlx', 'asset:room-deluxe-1.jpg', 'Deluxe Room', 1),
  ('photo-dlx-2', 'room_type', 'rt-dlx', 'asset:room-deluxe-2.jpg', 'Deluxe Room at night', 2),
  ('photo-ste-1', 'room_type', 'rt-ste', 'asset:room-suite-1.jpg', 'Executive Suite living area', 1),
  ('photo-ste-2', 'room_type', 'rt-ste', 'asset:room-suite-2.jpg', 'Executive Suite bedroom', 2);
INSERT IGNORE INTO rest_table_bookings (booking_id, booking_no, outlet_id, guest_name, phone, email, party_size, reserved_at, status, source, notes)
SELECT 'tbl-online-1', 'TBL-0002', outlet_id, 'Paolo Reyes', '+63 900 000 0001', 'paolo.reyes@demo.atiera.test', 4,
       CONCAT(DATE_ADD(CURDATE(), INTERVAL 2 DAY), ' 19:00:00'), 'Requested', 'Online', 'Birthday dinner, cake at 8 PM'
  FROM rest_outlets WHERE name = 'Main restaurant' LIMIT 1;

-- Sample photos for the seeded dishes (free Unsplash-licence photos in public/assets/site/photos/, sources in
-- docs/booking-site.md). Staff replace them under Menu and recipes; only dishes that exist and have no photo get one.
INSERT IGNORE INTO site_photos (photo_id, owner_type, owner_id, file, caption, sort_order)
SELECT CONCAT('sample-', m.menu_item_id), 'menu_item', m.menu_item_id, s.file, m.name, 1
  FROM (SELECT 'menu-adobo' AS id, 'asset:dish-adobo.jpg' AS file
        UNION ALL SELECT 'menu-friedrice', 'asset:dish-garlic-rice.jpg'
        UNION ALL SELECT 'menu-grill', 'asset:dish-grilled-chicken.jpg'
        UNION ALL SELECT 'menu-halo', 'asset:dish-halo-halo.jpg'
        UNION ALL SELECT 'menu-brewed', 'asset:dish-brewed-coffee.jpg'
        UNION ALL SELECT 'menu-iced', 'asset:dish-iced-coffee.jpg'
        UNION ALL SELECT 'menu-shake', 'asset:dish-mango-shake.jpg') s
  JOIN rest_menu_items m ON m.menu_item_id = s.id
 WHERE NOT EXISTS (SELECT 1 FROM site_photos p WHERE p.owner_type = 'menu_item' AND p.owner_id = m.menu_item_id);
