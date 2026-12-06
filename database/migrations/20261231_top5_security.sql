-- Security hardening features 1–5. Import after 20261230_rate_limits.sql.
-- Adds identity confirmation, alerts, dual approval, bank change review and manager PIN fields.
-- Safe to import more than once.
SET NAMES utf8mb4;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS manager_pin_hash varchar(255) DEFAULT NULL COMMENT 'Hash of the manager override PIN',
  ADD COLUMN IF NOT EXISTS stepup_locked_until datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS manager_pin_locked_until datetime DEFAULT NULL;

ALTER TABLE fin_vouchers
  MODIFY COLUMN status enum('Pending approval','Pending 2nd approval','Approved','Released','Rejected','Void') NOT NULL DEFAULT 'Pending approval',
  ADD COLUMN IF NOT EXISTS approved2_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS approved2_at datetime DEFAULT NULL;

ALTER TABLE rest_orders
  ADD COLUMN IF NOT EXISTS void_requested_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS void_approved_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS void_requested_at datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS discount_requested_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS discount_approved_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS discount_requested_at datetime DEFAULT NULL;

ALTER TABLE rest_order_lines
  ADD COLUMN IF NOT EXISTS void_requested_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS void_approved_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS void_requested_at datetime DEFAULT NULL;

ALTER TABLE hotel_folio_items
  ADD COLUMN IF NOT EXISTS requested_by char(36) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS approved_by char(36) DEFAULT NULL;

CREATE TABLE IF NOT EXISTS security_stepup_attempts (
  attempt_id bigint unsigned NOT NULL AUTO_INCREMENT,
  user_id char(36) NOT NULL,
  attempted_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (attempt_id),
  KEY by_user_time (user_id, attempted_at),
  CONSTRAINT fk_stepup_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS manager_pin_attempts (
  attempt_id bigint unsigned NOT NULL AUTO_INCREMENT,
  manager_user_id char(36) NOT NULL,
  attempted_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (attempt_id),
  KEY by_manager_time (manager_user_id, attempted_at),
  CONSTRAINT fk_manager_pin_user FOREIGN KEY (manager_user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS security_alerts (
  alert_id char(36) NOT NULL,
  rule_key varchar(64) NOT NULL,
  severity enum('Medium','High') NOT NULL,
  actor_user_id char(36) DEFAULT NULL,
  target_user_id char(36) DEFAULT NULL,
  summary varchar(255) NOT NULL,
  details longtext DEFAULT NULL COMMENT 'JSON with audit reference and redacted event context',
  dedupe_key char(64) DEFAULT NULL,
  checked_by char(36) DEFAULT NULL,
  checked_at datetime DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (alert_id),
  KEY open_severity (checked_at, severity, created_at),
  KEY rule_dedupe (rule_key, dedupe_key, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS employee_bank_changes (
  change_id char(36) NOT NULL,
  employee_id char(36) NOT NULL,
  old_account_last4 char(4) DEFAULT NULL,
  new_bank_name varchar(64) NOT NULL,
  new_account_name varchar(128) NOT NULL,
  new_account_no text NOT NULL COMMENT 'Encrypted with HR_DATA_KEY by hr_encrypt()',
  new_account_last4 char(4) NOT NULL,
  requested_by char(36) NOT NULL,
  confirmed_by char(36) DEFAULT NULL,
  status enum('Pending','Confirmed','Cancelled') NOT NULL DEFAULT 'Pending',
  created_at datetime NOT NULL DEFAULT current_timestamp(),
  confirmed_at datetime DEFAULT NULL,
  PRIMARY KEY (change_id),
  KEY employee_status (employee_id, status, created_at),
  CONSTRAINT fk_bank_change_employee FOREIGN KEY (employee_id) REFERENCES employees (employee_id) ON DELETE CASCADE,
  CONSTRAINT fk_bank_change_requester FOREIGN KEY (requested_by) REFERENCES users (user_id),
  CONSTRAINT fk_bank_change_confirmer FOREIGN KEY (confirmed_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'security.alerts.receive', 'SYS', 'Receive and review security alerts'),
  (UUID(), 'frontdesk.supervise', 'CORE1', 'Approve hotel folio discounts and refunds as a manager');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'security.alerts.receive'
WHERE r.name = 'Super Admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'frontdesk.supervise'
WHERE r.name IN ('Super Admin', 'Admin', 'General Manager');

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('fin_dual_approval_amount', '100000', 'Voucher amount at or above which a second Finance approver is required'),
  ('pos_discount_manager_percent', '10', 'Restaurant discount percent above which a manager PIN is required'),
  ('hotel_discount_manager_amount', '1000', 'Hotel discount amount above which a manager PIN is required'),
  ('hotel_discount_manager_percent', '10', 'Hotel discount percent above which a manager PIN is required');
