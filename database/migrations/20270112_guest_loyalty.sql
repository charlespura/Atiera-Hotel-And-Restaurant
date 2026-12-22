-- CORE1 Guest loyalty points (docs/loyalty.md): members, the points history, one-time codes for using points,
-- and the member and points on a restaurant bill. A member's balance is always the sum of loyalty_points; no total
-- is stored, so every change is a row that can be traced. Import after 20270111_privacy_consents.sql.
-- Safe to run more than once.
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'loyalty.enroll', 'CORE1', 'Loyalty members: enroll guests, see points and ask for a change of points'),
  (UUID(), 'loyalty.manage', 'CORE1', 'Loyalty program: approve changes of points as a manager, pause members, set the rules, see the reports');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'loyalty.enroll'
WHERE r.name IN ('Front Desk Officer', 'Restaurant Supervisor', 'Admin', 'Super Admin');
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'loyalty.manage'
WHERE r.name IN ('General Manager', 'Admin', 'Super Admin');

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('loyalty_enabled',               '1',      'Loyalty: 1 lets guests join, earn and use points, 0 pauses the program (balances are kept)'),
  ('loyalty_pesos_per_point',       '100',    'Loyalty: pesos paid (after discounts, without service charge) that earn one point'),
  ('loyalty_point_value',           '1',      'Loyalty: pesos one point takes off a bill'),
  ('loyalty_min_redeem',            '100',    'Loyalty: fewest points a guest can use at a time'),
  ('loyalty_max_bill_percent',      '50',     'Loyalty: largest part of a bill, in percent, that points can pay'),
  ('loyalty_expiry_months',         '12',     'Loyalty: months without earning or using points before they expire (0: never)'),
  ('loyalty_expiry_warning_days',   '30',     'Loyalty: days before points expire that the guest is emailed'),
  ('loyalty_silver_spend',          '50000',  'Loyalty: pesos spent in 12 months to reach Silver'),
  ('loyalty_gold_spend',            '150000', 'Loyalty: pesos spent in 12 months to reach Gold'),
  ('loyalty_silver_bonus_percent',  '25',     'Loyalty: extra points Silver members earn, in percent'),
  ('loyalty_gold_bonus_percent',    '50',     'Loyalty: extra points Gold members earn, in percent'),
  ('loyalty_birthday_points',       '100',    'Loyalty: points given on a member''s birthday (0: none)');

-- One membership per guest and per email. The email is kept here, apart from the guest profile: the one-time code for
-- using points goes to it, so changing it needs a manager. Birthday without the year (no need to know the age).
CREATE TABLE IF NOT EXISTS loyalty_members (
  member_id         char(36)     NOT NULL,
  member_no         varchar(20)  NOT NULL,
  guest_id          char(36)     NOT NULL,
  email             varchar(128) NOT NULL,
  status            enum('Active','Paused') NOT NULL DEFAULT 'Active',
  status_note       varchar(255) DEFAULT NULL,
  birth_month       tinyint      DEFAULT NULL,
  birth_day         tinyint      DEFAULT NULL,
  join_source       enum('Front desk','Website') NOT NULL DEFAULT 'Front desk',
  joined_at         datetime     NOT NULL DEFAULT current_timestamp(),
  last_activity_at  datetime     NOT NULL DEFAULT current_timestamp(),   -- last earned or used points; starts the expiry clock
  expiry_warned_at  datetime     DEFAULT NULL,
  created_by        char(36)     DEFAULT NULL,   -- NULL: joined on the website
  PRIMARY KEY (member_id),
  UNIQUE KEY member_no (member_no),
  UNIQUE KEY guest (guest_id),
  UNIQUE KEY email (email),
  KEY birthday (birth_month, birth_day),
  KEY activity (last_activity_at),
  CONSTRAINT fk_loyalty_member_guest FOREIGN KEY (guest_id) REFERENCES hotel_guests (guest_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The points history: + earned, − used. `once` lets a stay or a bill earn only one time, whatever is clicked twice,
-- and one emailed code be used (and given back) only one time.
CREATE TABLE IF NOT EXISTS loyalty_points (
  entry_id     bigint unsigned NOT NULL AUTO_INCREMENT,
  member_id    char(36)        NOT NULL,
  kind         enum('Earned','Used','Returned','Bonus','Adjusted','Expired') NOT NULL,
  points       int             NOT NULL,
  amount       decimal(12,2)   NOT NULL DEFAULT 0,   -- pesos: what earned the points, or what they took off the bill
  source       varchar(32)     NOT NULL,             -- hotel_reservations, rest_orders, loyalty_codes, birthday, expiry, manual
  source_id    varchar(64)     NOT NULL,
  description  varchar(255)    NOT NULL,
  requested_by char(36)        DEFAULT NULL,
  approved_by  char(36)        DEFAULT NULL,
  created_at   datetime        NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (entry_id),
  UNIQUE KEY once (kind, source, source_id),
  KEY member (member_id, entry_id),
  KEY created (created_at),
  CONSTRAINT fk_loyalty_points_member FOREIGN KEY (member_id) REFERENCES loyalty_members (member_id) ON DELETE CASCADE,
  CONSTRAINT loyalty_points_not_zero CHECK (points <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The code emailed to the member before points are used. It works once, for one bill and one number of points.
CREATE TABLE IF NOT EXISTS loyalty_codes (
  code_id    char(36)    NOT NULL,
  member_id  char(36)    NOT NULL,
  source     varchar(32) NOT NULL,   -- hotel_reservations or rest_orders
  source_id  char(36)    NOT NULL,
  points     int         NOT NULL,
  code_hash  char(64)    NOT NULL,
  attempts   tinyint     NOT NULL DEFAULT 0,
  expires_at datetime    NOT NULL,
  used_at    datetime    DEFAULT NULL,
  created_by char(36)    DEFAULT NULL,
  created_at datetime    NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (code_id),
  KEY bill (source, source_id, created_at),
  KEY member (member_id, created_at),
  CONSTRAINT fk_loyalty_code_member FOREIGN KEY (member_id) REFERENCES loyalty_members (member_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- The member on a restaurant bill, and the points used on it (their own line, beside the manual discount).
ALTER TABLE rest_orders
  ADD COLUMN IF NOT EXISTS member_id char(36) DEFAULT NULL COMMENT 'Loyalty member who earns the points of this bill',
  ADD COLUMN IF NOT EXISTS member_added_by char(36) DEFAULT NULL COMMENT 'Staff member who put the loyalty member on the bill',
  ADD COLUMN IF NOT EXISTS points_used int NOT NULL DEFAULT 0 COMMENT 'Loyalty points used on this bill',
  ADD COLUMN IF NOT EXISTS points_discount decimal(12,2) NOT NULL DEFAULT 0 COMMENT 'What the loyalty points take off (VAT included)',
  ADD INDEX IF NOT EXISTS member (member_id, closed_at);
