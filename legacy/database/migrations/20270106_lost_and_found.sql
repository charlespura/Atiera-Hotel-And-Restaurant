-- CORE1 Lost & Found (docs/lost-and-found.md): any employee logs an item they found, Housekeeping keeps it
-- (chain of custody), the Front Desk answers guests who lost something (also from /booking/lost-found.php),
-- matches the item to its owner and releases it (pickup with a claim code, or courier COD). Items nobody
-- claims after 180 days (perishables: 1 day) are proposed for disposal and decided in the Approvals inbox.
-- Import after 20270105_kebab_case_pages.sql. Safe to run more than once.
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'lostfound.report',  'CORE1', 'Report an item you found (own: see the items I reported)'),
  (UUID(), 'lostfound.manage',  'CORE1', 'Lost & Found desk: receive and store found items, guest inquiries, match and release items'),
  (UUID(), 'lostfound.dispose', 'CORE1', 'Approve the disposal of unclaimed found items');

-- Every staff account can report a found item and follow it.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'own' FROM roles r JOIN permissions p ON p.name = 'lostfound.report' WHERE r.name = 'Employee';
-- Housekeeping keeps the items; the Front Desk talks to the guests.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN ('lostfound.report', 'lostfound.manage')
WHERE r.name IN ('Housekeeping Supervisor', 'Front Desk Officer');
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'lostfound.dispose' WHERE r.name = 'Housekeeping Supervisor';
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name LIKE 'lostfound.%' WHERE r.name IN ('Admin', 'Super Admin');

-- Item categories (Settings → Dropdown types). The behavior decides how an item is kept:
--   valuable    in the safe with a seal number, received by two people
--   cash        counted and turned over to FIN (cashier receipt number recorded)
--   perishable  kept 1 day only
INSERT IGNORE INTO hr_configurable_types (type_id, group_key, name, behavior_key, system_key, sort_order) VALUES
  (UUID(), 'lost_item_category', 'Electronics',            'valuable',   NULL,   10),
  (UUID(), 'lost_item_category', 'Jewelry and watches',    'valuable',   NULL,   20),
  (UUID(), 'lost_item_category', 'Wallets and bags',       'valuable',   NULL,   30),
  (UUID(), 'lost_item_category', 'IDs and documents',      'valuable',   NULL,   40),
  (UUID(), 'lost_item_category', 'Cash',                   'cash',       'cash', 50),
  (UUID(), 'lost_item_category', 'Clothing and shoes',     'standard',   NULL,   60),
  (UUID(), 'lost_item_category', 'Eyewear',                'standard',   NULL,   70),
  (UUID(), 'lost_item_category', 'Toiletries',             'standard',   NULL,   80),
  (UUID(), 'lost_item_category', 'Toys and books',         'standard',   NULL,   90),
  (UUID(), 'lost_item_category', 'Food and drinks',        'perishable', NULL,  100),
  (UUID(), 'lost_item_category', 'Others',                 'standard',   'other', 110);

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('lostfound_hold_days',       '180', 'Lost & Found: days an unclaimed item is kept before it is proposed for disposal'),
  ('lostfound_perishable_days', '1',   'Lost & Found: days a perishable item (food, drinks) is kept');

-- Guests who lost something: from the guest website, the front desk, a call or an email, or made by staff
-- from the hotel record (the last guest of the room where an item was found).
CREATE TABLE IF NOT EXISTS lost_inquiries (
  inquiry_id     char(36)     NOT NULL,
  ref_no         varchar(20)  NOT NULL,
  source         enum('Guest website','Front desk','Phone','Email','Hotel record') NOT NULL DEFAULT 'Front desk',
  guest_name     varchar(128) NOT NULL,
  email          varchar(128) DEFAULT NULL,
  phone          varchar(40)  DEFAULT NULL,
  guest_id       char(36)     DEFAULT NULL,
  reservation_id char(36)     DEFAULT NULL,
  category       varchar(100) DEFAULT NULL,
  description    varchar(500) NOT NULL,
  lost_place     varchar(160) DEFAULT NULL,
  lost_on        date         DEFAULT NULL,
  status         enum('Open','Matched','Resolved','Not found') NOT NULL DEFAULT 'Open',
  item_id        char(36)     DEFAULT NULL,
  close_note     varchar(255) DEFAULT NULL,
  created_by     char(36)     DEFAULT NULL,   -- NULL: the guest filed it on the website
  created_at     datetime     NOT NULL DEFAULT current_timestamp(),
  closed_at      datetime     DEFAULT NULL,
  PRIMARY KEY (inquiry_id),
  UNIQUE KEY ref_no (ref_no),
  KEY status (status),
  KEY item (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Found items. Status: Reported (logged, not yet with the custodian) → In storage → Matched → Claimed / Shipped;
-- or → For disposal → Disposed (back to In storage when the approver keeps it longer).
CREATE TABLE IF NOT EXISTS lost_items (
  item_id              char(36)      NOT NULL,
  tag_no               varchar(20)   NOT NULL,
  category             varchar(100)  NOT NULL,
  behavior             enum('standard','valuable','cash','perishable') NOT NULL DEFAULT 'standard',
  description          varchar(500)  NOT NULL,
  found_area           enum('Room','Restaurant','Other') NOT NULL DEFAULT 'Other',
  room_id              char(36)      DEFAULT NULL,
  outlet_id            char(36)      DEFAULT NULL,
  found_place          varchar(160)  DEFAULT NULL,   -- lobby, pool, table 4 …
  found_at             datetime      NOT NULL,
  found_by_employee_id char(36)      DEFAULT NULL,
  reported_by          char(36)      DEFAULT NULL,   -- user id
  photo_path           varchar(255)  DEFAULT NULL,
  cash_amount          decimal(12,2) DEFAULT NULL,
  status               enum('Reported','In storage','Matched','Claimed','Shipped','For disposal','Disposed') NOT NULL DEFAULT 'Reported',
  storage_location     varchar(64)   DEFAULT NULL,
  seal_no              varchar(40)   DEFAULT NULL,
  second_custodian     varchar(128)  DEFAULT NULL,   -- valuables: the second person at receipt
  fin_receipt_no       varchar(40)   DEFAULT NULL,   -- cash: FIN cashier receipt
  received_by          char(36)      DEFAULT NULL,
  received_at          datetime      DEFAULT NULL,
  hold_until           date          DEFAULT NULL,
  inquiry_id           char(36)      DEFAULT NULL,   -- the owner's inquiry once matched
  claim_code_hash      char(64)      DEFAULT NULL,
  release_method       enum('Pickup','Courier') DEFAULT NULL,
  claimant_name        varchar(128)  DEFAULT NULL,
  claimant_id_type     varchar(60)   DEFAULT NULL,   -- type of ID shown, never its number
  authorization_path   varchar(255)  DEFAULT NULL,   -- letter when someone else claims for the owner
  ship_address         varchar(255)  DEFAULT NULL,
  courier              varchar(60)   DEFAULT NULL,
  tracking_no          varchar(60)   DEFAULT NULL,
  released_by          char(36)      DEFAULT NULL,
  released_at          datetime      DEFAULT NULL,
  disposal_reason      varchar(255)  DEFAULT NULL,
  disposal_proposed_by char(36)      DEFAULT NULL,   -- NULL: proposed by the daily job
  disposal_proposed_at datetime      DEFAULT NULL,
  disposal_method      enum('Donate','Destroy','Give to finder','Turn over to FIN') DEFAULT NULL,
  disposal_witness     varchar(128)  DEFAULT NULL,
  disposed_by          char(36)      DEFAULT NULL,
  disposed_at          datetime      DEFAULT NULL,
  notes                varchar(500)  DEFAULT NULL,
  created_at           datetime      NOT NULL DEFAULT current_timestamp(),
  updated_at           datetime      NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (item_id),
  UNIQUE KEY tag_no (tag_no),
  KEY status (status, hold_until),
  KEY room (room_id, found_at),
  KEY reporter (reported_by),
  KEY inquiry (inquiry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Chain of custody: every step of an item, who did it and when.
CREATE TABLE IF NOT EXISTS lost_item_events (
  event_id   char(36)     NOT NULL,
  item_id    char(36)     NOT NULL,
  action     varchar(40)  NOT NULL,
  note       varchar(500) DEFAULT NULL,
  user_id    char(36)     DEFAULT NULL,
  created_at datetime(6)  NOT NULL DEFAULT current_timestamp(6),   -- microseconds keep same-second steps in order
  PRIMARY KEY (event_id),
  KEY item (item_id, created_at),
  CONSTRAINT fk_lost_event_item FOREIGN KEY (item_id) REFERENCES lost_items (item_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
