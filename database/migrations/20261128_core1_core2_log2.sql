-- CORE1 Hotel (rooms and rates, reservations and online booking requests, front desk and folios,
-- housekeeping, guests and feedback), CORE2 Restaurant (menu and recipes, POS, kitchen display, tables,
-- banquets and events) and LOG2 Fleet (vehicles and drivers, trip requests and dispatch, fuel and
-- maintenance, transport costs). Connected to FIN, LOG1, ADM and HR through shared tables.
-- Import after 20261127_logistics1_financials.sql. Safe to run more than once.
SET NAMES utf8mb4;

USE hr3_maindbhr3;

INSERT IGNORE INTO roles (role_id, name, description) VALUES
  (UUID(), 'Front Desk Officer',      'CORE1: reservations, check-in and check-out, folios, night audit'),
  (UUID(), 'Housekeeping Supervisor', 'CORE1: assigns and inspects room cleaning, sets rooms out of order'),
  (UUID(), 'Room Attendant',          'CORE1: cleans the rooms assigned to them'),
  (UUID(), 'Restaurant Supervisor',   'CORE2: menu and recipes, voids and discounts, sales reports, banquets'),
  (UUID(), 'Restaurant Server',       'CORE2: takes orders, bills and takes payment, table bookings'),
  (UUID(), 'Kitchen Staff',           'CORE2: kitchen display'),
  (UUID(), 'Banquet Coordinator',     'CORE2: banquets and events, hall booking, deposits'),
  (UUID(), 'Fleet Dispatcher',        'LOG2: vehicles, drivers, trip dispatch, fuel and transport costs'),
  (UUID(), 'Driver',                  'LOG2: drives assigned trips and records odometer and fuel');

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'room.view',           'CORE1', 'View the room status board'),
  (UUID(), 'room.manage',         'CORE1', 'Manage room types, rooms and seasonal rates'),
  (UUID(), 'reservation.manage',  'CORE1', 'Create, confirm and cancel reservations; confirm online booking requests; deposits'),
  (UUID(), 'frontdesk.manage',    'CORE1', 'Check guests in and out, post folio charges and payments, run the night audit'),
  (UUID(), 'housekeeping.view',   'CORE1', 'See housekeeping tasks (own: the rooms assigned to me)'),
  (UUID(), 'housekeeping.manage', 'CORE1', 'Assign and inspect housekeeping tasks; set rooms out of order'),
  (UUID(), 'guest.manage',        'CORE1', 'Guest profiles, VIP and blacklist, guest feedback'),
  (UUID(), 'menu.manage',         'CORE2', 'Menu items, prices and recipes'),
  (UUID(), 'pos.use',             'CORE2', 'Take orders, send them to the kitchen, bill and take payment or charge to a room'),
  (UUID(), 'pos.supervise',       'CORE2', 'Void items and orders, give discounts, see restaurant sales'),
  (UUID(), 'kitchen.view',        'CORE2', 'Kitchen display: mark orders preparing and ready'),
  (UUID(), 'table.manage',        'CORE2', 'Restaurant tables and table reservations'),
  (UUID(), 'banquet.manage',      'CORE2', 'Banquets and events: quotes, hall booking, deposits and billing'),
  (UUID(), 'vehicle.manage',      'LOG2',  'Vehicles, registration and insurance, drivers and vehicle maintenance'),
  (UUID(), 'trip.request',        'LOG2',  'Request a vehicle trip (own, department or all)'),
  (UUID(), 'trip.dispatch',       'LOG2',  'Approve trips and assign vehicles and drivers'),
  (UUID(), 'trip.drive',          'LOG2',  'Drive assigned trips: start, finish and odometer'),
  (UUID(), 'fuel.manage',         'LOG2',  'Record fuel purchases (posted to FIN and the department budget)'),
  (UUID(), 'fleet.reports',       'LOG2',  'Transport cost reports per vehicle, department and trip type');

-- Every staff account may ask for a vehicle trip for their own work.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'trip.request' WHERE r.name = 'Employee';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name = 'trip.request' WHERE r.name = 'Manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
  'room.view', 'reservation.manage', 'frontdesk.manage', 'guest.manage', 'housekeeping.view', 'trip.request', 'maintenance.request')
WHERE r.name = 'Front Desk Officer';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('room.view', 'housekeeping.view', 'housekeeping.manage', 'maintenance.request')
WHERE r.name = 'Housekeeping Supervisor';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name IN ('inventory.view', 'inventory.request')
WHERE r.name IN ('Housekeeping Supervisor', 'Restaurant Supervisor');
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN ('housekeeping.view', 'maintenance.request') WHERE r.name = 'Room Attendant';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'room.view' WHERE r.name = 'Room Attendant';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.module = 'CORE2' WHERE r.name = 'Restaurant Supervisor';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('pos.use', 'table.manage') WHERE r.name = 'Restaurant Server';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'kitchen.view' WHERE r.name = 'Kitchen Staff';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('banquet.manage', 'table.manage') WHERE r.name = 'Banquet Coordinator';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.module = 'LOG2' AND p.name <> 'trip.drive' WHERE r.name = 'Fleet Dispatcher';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name IN ('trip.drive', 'trip.request') WHERE r.name = 'Driver';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'fleet.reports' WHERE r.name IN ('Accountant', 'Finance Manager');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.module IN ('CORE1', 'CORE2', 'LOG2')
WHERE r.name IN ('Admin', 'Super Admin');

USE hr3_employeedbhr3;

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('hotel_checkin_time',     '14:00', 'Standard check-in time'),
  ('hotel_checkout_time',    '12:00', 'Standard check-out time'),
  ('hotel_deposit_nights',   '1',     'Deposit asked to confirm a reservation, in nights of the room rate'),
  ('hotel_department_id',    '',      'Department that earns room revenue (Front Office); set on the Rooms page'),
  ('guest_transfer_fee',     '1500',  'Default airport or city transfer fee charged to the guest folio (VAT included)');

-- =====================================================================
-- CORE1 Hotel. Prices are per night and VAT-inclusive (as shown to guests); FIN splits the VAT.
-- =====================================================================
CREATE TABLE IF NOT EXISTS hotel_room_types (
  type_id           char(36)      NOT NULL,
  code              varchar(12)   NOT NULL,
  name              varchar(80)   NOT NULL,
  description       varchar(500)  DEFAULT NULL,
  max_guests        tinyint       NOT NULL DEFAULT 2,
  base_rate         decimal(12,2) NOT NULL,
  extra_person_rate decimal(12,2) NOT NULL DEFAULT 0,
  amenities         varchar(255)  DEFAULT NULL,
  sort_order        smallint      NOT NULL DEFAULT 0,
  is_active         tinyint(1)    NOT NULL DEFAULT 1,
  PRIMARY KEY (type_id),
  UNIQUE KEY code (code),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS hotel_rooms (
  room_id             char(36)     NOT NULL,
  room_no             varchar(10)  NOT NULL,
  type_id             char(36)     NOT NULL,
  floor               tinyint      NOT NULL DEFAULT 1,
  housekeeping_status enum('Clean','Dirty','Inspected','Out of order') NOT NULL DEFAULT 'Inspected',
  status_note         varchar(255) DEFAULT NULL,
  is_active           tinyint(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (room_id),
  UNIQUE KEY room_no (room_no),
  KEY type (type_id),
  CONSTRAINT fk_room_type FOREIGN KEY (type_id) REFERENCES hotel_room_types (type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Seasonal rates override the base rate for the nights they cover.
CREATE TABLE IF NOT EXISTS hotel_rates (
  rate_id    char(36)      NOT NULL,
  type_id    char(36)      NOT NULL,
  name       varchar(80)   NOT NULL,
  start_date date          NOT NULL,
  end_date   date          NOT NULL,
  rate       decimal(12,2) NOT NULL,
  PRIMARY KEY (rate_id),
  KEY type_dates (type_id, start_date, end_date),
  CONSTRAINT fk_rate_type FOREIGN KEY (type_id) REFERENCES hotel_room_types (type_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS hotel_guests (
  guest_id         char(36)     NOT NULL,
  first_name       varchar(80)  NOT NULL,
  last_name        varchar(80)  NOT NULL,
  email            varchar(128) DEFAULT NULL,
  phone            varchar(40)  DEFAULT NULL,
  address          varchar(255) DEFAULT NULL,
  nationality      varchar(60)  DEFAULT NULL,
  id_type          varchar(40)  DEFAULT NULL,
  id_number        varchar(255) DEFAULT NULL,   -- encrypted (HR_DATA_KEY), shown masked
  vip              tinyint(1)   NOT NULL DEFAULT 0,
  blacklisted      tinyint(1)   NOT NULL DEFAULT 0,
  blacklist_reason varchar(255) DEFAULT NULL,
  notes            varchar(500) DEFAULT NULL,   -- preferences: high floor, extra pillows…
  customer_id      char(36)     DEFAULT NULL,   -- FIN city-ledger account that pays for this guest
  created_at       datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (guest_id),
  KEY email (email),
  KEY name (last_name, first_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS hotel_reservations (
  reservation_id   char(36)      NOT NULL,
  res_no           varchar(20)   NOT NULL,
  guest_id         char(36)      NOT NULL,
  type_id          char(36)      NOT NULL,
  room_id          char(36)      DEFAULT NULL,
  arrival          date          NOT NULL,
  departure        date          NOT NULL,
  adults           tinyint       NOT NULL DEFAULT 1,
  children         tinyint       NOT NULL DEFAULT 0,
  rate             decimal(12,2) NOT NULL,          -- agreed average rate per night, VAT included
  stay_total       decimal(12,2) NOT NULL DEFAULT 0, -- quoted room total for the stay
  source           enum('Walk-in','Phone','Email','Online','Travel agency','Corporate') NOT NULL DEFAULT 'Phone',
  customer_id      char(36)      DEFAULT NULL,      -- company or agency that is billed (FIN city ledger)
  status           enum('Request','Confirmed','Checked in','Checked out','Cancelled','No-show') NOT NULL DEFAULT 'Confirmed',
  special_requests varchar(500)  DEFAULT NULL,
  deposit_required decimal(12,2) NOT NULL DEFAULT 0,
  deposit_applied  tinyint(1)    NOT NULL DEFAULT 0,
  checked_in_at    datetime      DEFAULT NULL,
  checked_out_at   datetime      DEFAULT NULL,
  cancel_reason    varchar(255)  DEFAULT NULL,
  feedback_token   char(32)      DEFAULT NULL,
  created_by       char(36)      DEFAULT NULL,      -- NULL: sent from the public booking page
  confirmed_by     char(36)      DEFAULT NULL,
  created_at       datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at       datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (reservation_id),
  UNIQUE KEY res_no (res_no),
  UNIQUE KEY feedback_token (feedback_token),
  KEY status_dates (status, arrival, departure),
  KEY room (room_id),
  KEY guest (guest_id),
  CONSTRAINT fk_res_guest FOREIGN KEY (guest_id) REFERENCES hotel_guests (guest_id),
  CONSTRAINT fk_res_type FOREIGN KEY (type_id) REFERENCES hotel_room_types (type_id),
  CONSTRAINT res_dates CHECK (departure > arrival)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The guest folio: charges (+) and payments (−). Every line posts its own FIN journal entry.
CREATE TABLE IF NOT EXISTS hotel_folio_items (
  item_id        char(36)      NOT NULL,
  reservation_id char(36)      NOT NULL,
  posted_date    date          NOT NULL,
  kind           enum('Room','Restaurant','Transport','Laundry','Minibar','Other','Discount','Payment','Deposit','City ledger','Refund') NOT NULL,
  description    varchar(255)  NOT NULL,
  amount         decimal(12,2) NOT NULL,
  method         varchar(20)   DEFAULT NULL,
  reference_no   varchar(64)   DEFAULT NULL,
  source         varchar(32)   NOT NULL,   -- Room night, rest_orders, fleet_trips, manual, …
  source_id      varchar(36)   NOT NULL,   -- the night (YYYY-MM-DD) for room charges, else the record id
  entry_id       char(36)      DEFAULT NULL,
  created_by     char(36)      DEFAULT NULL,
  created_at     datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (item_id),
  UNIQUE KEY once (reservation_id, source, source_id),
  KEY reservation (reservation_id, posted_date),
  CONSTRAINT fk_folio_res FOREIGN KEY (reservation_id) REFERENCES hotel_reservations (reservation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS hotel_hk_tasks (
  task_id      char(36)     NOT NULL,
  room_id      char(36)     NOT NULL,
  task_date    date         NOT NULL,
  kind         enum('Checkout clean','Stayover clean','Deep clean','Turndown') NOT NULL DEFAULT 'Checkout clean',
  employee_id  char(36)     DEFAULT NULL,   -- room attendant
  status       enum('Pending','In progress','Done','Inspected') NOT NULL DEFAULT 'Pending',
  notes        varchar(255) DEFAULT NULL,
  started_at   datetime     DEFAULT NULL,
  done_at      datetime     DEFAULT NULL,
  inspected_by char(36)     DEFAULT NULL,
  inspected_at datetime     DEFAULT NULL,
  created_at   datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (task_id),
  UNIQUE KEY one_per_day (room_id, task_date, kind),
  KEY date_status (task_date, status),
  KEY employee (employee_id, task_date),
  CONSTRAINT fk_hk_room FOREIGN KEY (room_id) REFERENCES hotel_rooms (room_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS hotel_feedback (
  feedback_id    char(36)   NOT NULL,
  reservation_id char(36)   NOT NULL,
  guest_id       char(36)   NOT NULL,
  rating         tinyint    NOT NULL,
  comments       text,
  source         enum('Guest','Staff') NOT NULL DEFAULT 'Guest',
  created_at     datetime   NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (feedback_id),
  UNIQUE KEY one_per_stay (reservation_id),
  CONSTRAINT fb_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- City-ledger invoices made from a guest folio are not voided from Receivables (no revenue entry of their own).
ALTER TABLE fin_invoices ADD INDEX IF NOT EXISTS source (source, source_id);

-- =====================================================================
-- CORE2 Restaurant. Menu prices are VAT-inclusive. A sale deducts each dish's recipe ingredients
-- (LOG1 inventory items) from the outlet's storeroom and posts revenue and cost of sales to FIN.
-- =====================================================================
CREATE TABLE IF NOT EXISTS rest_outlets (
  outlet_id     char(36)     NOT NULL,
  name          varchar(80)  NOT NULL,
  storeroom_id  char(36)     DEFAULT NULL,
  department_id char(36)     DEFAULT NULL,   -- earns the revenue, pays the cost of sales
  is_active     tinyint(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (outlet_id),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO rest_outlets (outlet_id, name, storeroom_id)
SELECT UUID(), o.name, (SELECT storeroom_id FROM storerooms WHERE name = o.room LIMIT 1)
  FROM (SELECT 'Main restaurant' AS name, 'Kitchen storeroom' AS room UNION ALL SELECT 'Lobby bar', 'Bar storeroom' UNION ALL SELECT 'Room service', 'Kitchen storeroom') o;

CREATE TABLE IF NOT EXISTS rest_menu_items (
  menu_item_id char(36)      NOT NULL,
  code         varchar(16)   NOT NULL,
  name         varchar(120)  NOT NULL,
  category     enum('Breakfast','Appetizers','Soups and salads','Mains','Desserts','Coffee and tea','Drinks','Alcohol') NOT NULL DEFAULT 'Mains',
  kind         enum('Food','Beverage') NOT NULL DEFAULT 'Food',   -- 4100 / 4110 revenue
  price        decimal(10,2) NOT NULL,
  description  varchar(255)  DEFAULT NULL,
  is_available tinyint(1)    NOT NULL DEFAULT 1,
  created_at   datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (menu_item_id),
  UNIQUE KEY code (code),
  UNIQUE KEY name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rest_recipe_lines (
  menu_item_id char(36)      NOT NULL,
  item_id      char(36)      NOT NULL,   -- LOG1 inventory item
  qty          decimal(12,4) NOT NULL,   -- per serving, in the item's unit
  PRIMARY KEY (menu_item_id, item_id),
  CONSTRAINT fk_recipe_menu FOREIGN KEY (menu_item_id) REFERENCES rest_menu_items (menu_item_id) ON DELETE CASCADE,
  CONSTRAINT fk_recipe_item FOREIGN KEY (item_id) REFERENCES inventory_items (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rest_tables (
  table_id  char(36)    NOT NULL,
  outlet_id char(36)    NOT NULL,
  name      varchar(20) NOT NULL,
  seats     tinyint     NOT NULL DEFAULT 4,
  is_active tinyint(1)  NOT NULL DEFAULT 1,
  PRIMARY KEY (table_id),
  UNIQUE KEY outlet_name (outlet_id, name),
  CONSTRAINT fk_table_outlet FOREIGN KEY (outlet_id) REFERENCES rest_outlets (outlet_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rest_table_bookings (
  booking_id  char(36)     NOT NULL,
  booking_no  varchar(20)  NOT NULL,
  outlet_id   char(36)     NOT NULL,
  table_id    char(36)     DEFAULT NULL,
  guest_name  varchar(120) NOT NULL,
  phone       varchar(40)  DEFAULT NULL,
  party_size  tinyint      NOT NULL DEFAULT 2,
  reserved_at datetime     NOT NULL,
  status      enum('Booked','Seated','Cancelled','No-show') NOT NULL DEFAULT 'Booked',
  notes       varchar(255) DEFAULT NULL,
  created_by  char(36)     NOT NULL,
  created_at  datetime     NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (booking_id),
  UNIQUE KEY booking_no (booking_no),
  KEY outlet_time (outlet_id, reserved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rest_orders (
  order_id        char(36)      NOT NULL,
  order_no        varchar(20)   NOT NULL,
  outlet_id       char(36)      NOT NULL,
  order_type      enum('Dine-in','Take-out','Room service') NOT NULL DEFAULT 'Dine-in',
  table_id        char(36)      DEFAULT NULL,
  reservation_id  char(36)      DEFAULT NULL,   -- CORE1 stay (room service or charge to room)
  guest_name      varchar(120)  DEFAULT NULL,
  covers          tinyint       NOT NULL DEFAULT 1,
  status          enum('Open','Paid','Charged to room','Void') NOT NULL DEFAULT 'Open',
  subtotal        decimal(12,2) NOT NULL DEFAULT 0,
  discount        decimal(12,2) NOT NULL DEFAULT 0,
  discount_reason varchar(120)  DEFAULT NULL,
  total           decimal(12,2) NOT NULL DEFAULT 0,
  payment_method  varchar(20)   DEFAULT NULL,
  amount_tendered decimal(12,2) DEFAULT NULL,
  reference_no    varchar(64)   DEFAULT NULL,
  server_id       char(36)      DEFAULT NULL,   -- employee who serves the table
  opened_by       char(36)      NOT NULL,
  closed_by       char(36)      DEFAULT NULL,
  opened_at       datetime      NOT NULL DEFAULT current_timestamp(),
  closed_at       datetime      DEFAULT NULL,
  void_reason     varchar(255)  DEFAULT NULL,
  stock_note      varchar(500)  DEFAULT NULL,   -- ingredients the storeroom did not have
  PRIMARY KEY (order_id),
  UNIQUE KEY order_no (order_no),
  KEY status (status),
  KEY outlet_date (outlet_id, closed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS rest_order_lines (
  line_id        char(36)      NOT NULL,
  order_id       char(36)      NOT NULL,
  menu_item_id   char(36)      NOT NULL,
  name           varchar(120)  NOT NULL,
  kind           enum('Food','Beverage') NOT NULL DEFAULT 'Food',
  qty            smallint      NOT NULL DEFAULT 1,
  unit_price     decimal(10,2) NOT NULL,
  kitchen_status enum('New','Preparing','Ready','Served','Void') NOT NULL DEFAULT 'New',
  notes          varchar(255)  DEFAULT NULL,   -- "no onions", "well done"
  sent_at        datetime      DEFAULT NULL,   -- NULL: not sent to the kitchen yet
  ready_at       datetime      DEFAULT NULL,
  void_reason    varchar(255)  DEFAULT NULL,
  created_at     datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (line_id),
  KEY order_id (order_id),
  KEY kitchen (kitchen_status, sent_at),
  CONSTRAINT fk_line_order FOREIGN KEY (order_id) REFERENCES rest_orders (order_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Banquets book an ADM hall (facility_reservations), take a deposit (FIN 2300) and are billed in FIN Receivables.
CREATE TABLE IF NOT EXISTS rest_events (
  event_id                char(36)      NOT NULL,
  event_no                varchar(20)   NOT NULL,
  customer_id             char(36)      NOT NULL,   -- FIN customer who is billed
  contact_name            varchar(120)  DEFAULT NULL,
  contact_phone           varchar(40)   DEFAULT NULL,
  event_name              varchar(160)  NOT NULL,
  event_type              enum('Wedding','Birthday','Debut','Corporate','Seminar','Reunion','Other') NOT NULL DEFAULT 'Other',
  event_date              date          NOT NULL,
  start_time              time          NOT NULL,
  end_time                time          NOT NULL,
  facility_id             char(36)      NOT NULL,   -- ADM hall
  pax                     smallint      NOT NULL,
  package                 varchar(255)  DEFAULT NULL,
  price_per_head          decimal(10,2) NOT NULL DEFAULT 0,
  other_charges           decimal(12,2) NOT NULL DEFAULT 0,
  total                   decimal(12,2) NOT NULL DEFAULT 0,   -- VAT included
  deposit_required        decimal(12,2) NOT NULL DEFAULT 0,
  deposit_paid            decimal(12,2) NOT NULL DEFAULT 0,
  status                  enum('Inquiry','Confirmed','Completed','Cancelled') NOT NULL DEFAULT 'Inquiry',
  facility_reservation_id char(36)      DEFAULT NULL,
  invoice_id              char(36)      DEFAULT NULL,
  coordinator_id          char(36)      DEFAULT NULL,
  notes                   text,
  created_by              char(36)      NOT NULL,
  created_at              datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at              datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (event_id),
  UNIQUE KEY event_no (event_no),
  KEY date_status (event_date, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =====================================================================
-- LOG2 Fleet
-- =====================================================================
CREATE TABLE IF NOT EXISTS fleet_vehicles (
  vehicle_id       char(36)     NOT NULL,
  plate_no         varchar(15)  NOT NULL,
  name             varchar(120) NOT NULL,
  type             enum('Van','Car','SUV','Pickup','Truck','Motorcycle','Bus') NOT NULL DEFAULT 'Van',
  seats            tinyint      NOT NULL DEFAULT 4,
  fuel_type        enum('Diesel','Gasoline','Electric') NOT NULL DEFAULT 'Diesel',
  odometer         int          NOT NULL DEFAULT 0,
  status           enum('Available','On trip','Under maintenance','Out of service') NOT NULL DEFAULT 'Available',
  or_cr_expiry     date         DEFAULT NULL,   -- LTO registration
  insurance_expiry date         DEFAULT NULL,
  department_id    char(36)     DEFAULT NULL,   -- pays for fuel when no requesting department
  asset_id         char(36)     DEFAULT NULL,   -- LOG1 asset register
  notes            varchar(500) DEFAULT NULL,
  created_at       datetime     NOT NULL DEFAULT current_timestamp(),
  updated_at       datetime     NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (vehicle_id),
  UNIQUE KEY plate_no (plate_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fleet_drivers (
  employee_id    char(36)     NOT NULL,
  license_no     varchar(30)  NOT NULL,
  license_type   varchar(40)  NOT NULL DEFAULT 'Professional',
  license_expiry date         NOT NULL,
  is_active      tinyint(1)   NOT NULL DEFAULT 1,
  notes          varchar(255) DEFAULT NULL,
  PRIMARY KEY (employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fleet_trips (
  trip_id        char(36)      NOT NULL,
  trip_no        varchar(20)   NOT NULL,
  purpose        varchar(255)  NOT NULL,
  trip_type      enum('Guest transfer','Staff trip','Supplier pickup','Delivery','Other') NOT NULL DEFAULT 'Staff trip',
  employee_id    char(36)      NOT NULL,   -- requester
  department_id  char(36)      DEFAULT NULL,
  reservation_id char(36)      DEFAULT NULL,   -- CORE1 guest for a transfer
  po_id          char(36)      DEFAULT NULL,   -- LOG1 purchase order for a supplier pickup
  pickup         varchar(160)  NOT NULL,
  destination    varchar(160)  NOT NULL,
  depart_at      datetime      NOT NULL,
  return_at      datetime      NOT NULL,
  passengers     tinyint       NOT NULL DEFAULT 1,
  vehicle_id     char(36)      DEFAULT NULL,
  driver_id      char(36)      DEFAULT NULL,   -- employee
  status         enum('Requested','Approved','Dispatched','Completed','Rejected','Cancelled') NOT NULL DEFAULT 'Requested',
  odometer_start int           DEFAULT NULL,
  odometer_end   int           DEFAULT NULL,
  charge_amount  decimal(10,2) NOT NULL DEFAULT 0,  -- guest transfer fee to the folio (VAT included)
  review_note    varchar(255)  DEFAULT NULL,
  approved_by    char(36)      DEFAULT NULL,
  approved_at    datetime      DEFAULT NULL,
  started_at     datetime      DEFAULT NULL,
  completed_at   datetime      DEFAULT NULL,
  created_by     char(36)      NOT NULL,
  created_at     datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (trip_id),
  UNIQUE KEY trip_no (trip_no),
  KEY status_time (status, depart_at),
  KEY vehicle_time (vehicle_id, depart_at),
  KEY driver (driver_id, depart_at),
  CONSTRAINT trip_times CHECK (return_at > depart_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS fleet_fuel_logs (
  fuel_id       char(36)      NOT NULL,
  vehicle_id    char(36)      NOT NULL,
  trip_id       char(36)      DEFAULT NULL,
  fuel_date     date          NOT NULL,
  liters        decimal(8,2)  NOT NULL,
  amount        decimal(10,2) NOT NULL,
  odometer      int           DEFAULT NULL,
  station       varchar(120)  DEFAULT NULL,
  receipt_no    varchar(40)   DEFAULT NULL,
  paid_from     varchar(10)   NOT NULL DEFAULT '1020',   -- FIN cash account
  department_id char(36)      DEFAULT NULL,
  created_by    char(36)      NOT NULL,
  created_at    datetime      NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (fuel_id),
  KEY vehicle_date (vehicle_id, fuel_date),
  CONSTRAINT fk_fuel_vehicle FOREIGN KEY (vehicle_id) REFERENCES fleet_vehicles (vehicle_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Vehicle repairs are LOG1 work orders; finishing one makes the vehicle available again.
ALTER TABLE maintenance_orders ADD COLUMN IF NOT EXISTS vehicle_id char(36) DEFAULT NULL;

-- ---------------------------------------------------------------------
-- ADM vehicles move to LOG2 (decided 2026-11-28). The vehicle keeps the facility's id; its plate is
-- set to TBD-… until the dispatcher enters it. Future vehicle bookings become LOG2 trips.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO fleet_vehicles (vehicle_id, plate_no, name, type, seats, status, notes)
SELECT facility_id, CONCAT('TBD-', UPPER(LEFT(REPLACE(facility_id, '-', ''), 6))), name, 'Van', COALESCE(capacity, 10), 'Available',
       CONCAT('Moved from ADM Facilities. ', COALESCE(description, ''))
  FROM facilities WHERE type = 'Vehicle';

INSERT IGNORE INTO fleet_trips (trip_id, trip_no, purpose, trip_type, employee_id, department_id, pickup, destination, depart_at, return_at, passengers, vehicle_id, status, approved_by, approved_at, created_by)
SELECT r.reservation_id, CONCAT('TRP-ADM-', UPPER(LEFT(REPLACE(r.reservation_id, '-', ''), 8))), r.purpose, 'Staff trip', r.employee_id, e.department_id,
       'Hotel', 'See purpose', r.start_at, r.end_at, COALESCE(r.attendees, 1), r.facility_id,
       IF(r.status = 'Approved', 'Approved', 'Requested'), r.reviewed_by, r.reviewed_at, r.requested_by
  FROM facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id AND f.type = 'Vehicle'
  JOIN employees e ON e.employee_id = r.employee_id
 WHERE r.status IN ('Pending', 'Approved') AND r.end_at > NOW();
UPDATE facility_reservations r JOIN facilities f ON f.facility_id = r.facility_id AND f.type = 'Vehicle'
   SET r.status = 'Cancelled', r.review_note = 'Moved to LOG2 Fleet as a trip request'
 WHERE r.status IN ('Pending', 'Approved') AND r.end_at > NOW();
UPDATE facilities SET is_active = 0, description = 'Moved to LOG2 Fleet: vehicles are requested as trips' WHERE type = 'Vehicle';
