-- =====================================================================
-- "My approvals" inbox, backup approvers and escalation (app/Support/approvals.php, public/approvals/inbox.php,
-- tools/cron/approval_escalations.php).
--   Inbox       everything waiting for the signed-in person's decision, from every department, in one list;
--               each item opens the page where it is decided (the rules stay on that page).
--   Backup      each approver names one backup. While the approver is on approved leave (or between the dates
--               given), the backup also holds the approver's approval permissions. The backup must work in the
--               approver's department, unless the approver approves company-wide. HR3 Admin can set or change
--               anyone's backup (approval.delegate.manage).
--   Escalation  an item waiting more than approval_escalation_days (3) is sent to the people who approve it
--               company-wide, once per item.
-- Import after 20261212_remittances_year_end.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'approval.delegate.manage', 'SYS', 'Set or change the backup approver of any approver');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'approval.delegate.manage'
WHERE r.name IN ('HR3 Admin', 'Admin', 'Super Admin');

CREATE TABLE IF NOT EXISTS approval_delegations (
  approver_user_id char(36)  NOT NULL,
  backup_user_id   char(36)  NOT NULL,
  starts_on        date      DEFAULT NULL,  -- optional fixed dates (a trip, training); empty = only while on approved leave
  ends_on          date      DEFAULT NULL,
  set_by           char(36)  DEFAULT NULL,
  updated_at       datetime  NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (approver_user_id),
  KEY backup (backup_user_id),
  CONSTRAINT fk_deleg_approver FOREIGN KEY (approver_user_id) REFERENCES users (user_id) ON DELETE CASCADE,
  CONSTRAINT fk_deleg_backup FOREIGN KEY (backup_user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO erp_settings (setting_key, value, description) VALUES
  ('approval_escalation_days', '3', 'Days an approval may wait before it is escalated to the company-wide approvers');
