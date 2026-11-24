-- =====================================================================
-- Audit trail: every add, change, delete, approve, reject, login and logout.
--
-- Extends the existing user_audit_logs table (rows that are already there are kept).
-- app/Support/audit.php writes these columns; it still works before this file is
-- imported (the extra fields then go into `details`), so the import order does not matter.
-- Safe to import more than once.
-- =====================================================================
USE hr3_maindbhr3;

ALTER TABLE user_audit_logs
  ADD COLUMN IF NOT EXISTS action_group varchar(16) DEFAULT NULL COMMENT 'create | update | delete | approve | reject | login | logout | other' AFTER action,
  ADD COLUMN IF NOT EXISTS module      varchar(64)  DEFAULT NULL COMMENT 'leave, claims, employee, auth, ...' AFTER action_group,
  ADD COLUMN IF NOT EXISTS description varchar(255) DEFAULT NULL COMMENT 'One readable sentence' AFTER module,
  ADD COLUMN IF NOT EXISTS status      varchar(16)  NOT NULL DEFAULT 'success' COMMENT 'success | failed' AFTER description,
  ADD COLUMN IF NOT EXISTS actor_type  varchar(16)  NOT NULL DEFAULT 'user' COMMENT 'user | mobile | external | system | guest' AFTER status,
  ADD COLUMN IF NOT EXISTS actor_name  varchar(150) DEFAULT NULL COMMENT 'Kept even if the account is deleted later' AFTER actor_type,
  ADD COLUMN IF NOT EXISTS actor_role  varchar(100) DEFAULT NULL AFTER actor_name,
  ADD COLUMN IF NOT EXISTS method      varchar(8)   DEFAULT NULL AFTER actor_role,
  ADD COLUMN IF NOT EXISTS page        varchar(255) DEFAULT NULL AFTER method,
  ADD COLUMN IF NOT EXISTS ip_address  varchar(45)  DEFAULT NULL AFTER page,
  ADD COLUMN IF NOT EXISTS user_agent  varchar(255) DEFAULT NULL AFTER ip_address;

CREATE INDEX IF NOT EXISTS idx_audit_created ON user_audit_logs (created_at);
CREATE INDEX IF NOT EXISTS idx_audit_module_created ON user_audit_logs (module, created_at);
CREATE INDEX IF NOT EXISTS idx_audit_actor_created ON user_audit_logs (actor_user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_audit_action ON user_audit_logs (action);
CREATE INDEX IF NOT EXISTS idx_audit_group_created ON user_audit_logs (action_group, created_at);

-- Re-import: lift the no-edit rule while the older rows are filled in (it is added again below).
DROP TRIGGER IF EXISTS user_audit_logs_no_update;

-- Older rows: fill the module from the action name (e.g. "rbac.role.create" -> "rbac").
UPDATE user_audit_logs SET module = SUBSTRING_INDEX(action, '.', 1) WHERE module IS NULL;
UPDATE user_audit_logs SET action_group = CASE
    WHEN action REGEXP '(^|[._])(reject|decline|deny|cancel)' THEN 'reject'
    WHEN action REGEXP '(^|[._])(approve|accept|release|confirm)' THEN 'approve'
    WHEN action REGEXP '(^|[._])(delete|remove|archive|revoke)' THEN 'delete'
    WHEN action REGEXP '(^|[._])(create|add|insert|upload|enroll|assign|request|apply)' THEN 'create'
    WHEN action REGEXP '(^|[._])(update|edit|save|change|set|reset|submit)' THEN 'update'
    ELSE 'other' END
 WHERE action_group IS NULL;

-- Who may open the Audit trail page (Roles & Permissions > Audit trail).
INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'audit.view', 'SYS', 'View the audit trail of every user action');
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'audit.view'
WHERE r.name IN ('Super Admin', 'Admin');

-- Entries can be added but never edited. (Old entries are removed only by the
-- retention setting AUDIT_RETENTION_DAYS in .env.) If your hosting does not allow
-- triggers, this last statement fails on its own and everything above still applies.
CREATE TRIGGER user_audit_logs_no_update BEFORE UPDATE ON user_audit_logs FOR EACH ROW
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit trail entries cannot be changed.';
