-- New account flow (public/user/createUser.php, app/Support/user_accounts.php).
-- 1. Accounts start with an emailed invite (password_resets, 48 hours) or a one-time password the person
--    must change at first sign-in (must_change_password, expires after temp_password_expires).
-- 2. An employee without an email can still get an account (one-time password), so email may be empty.
-- 3. user.invite: who may create accounts. Admins for everyone; managers only for their department and
--    only roles that do not control accounts, settings or money.

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS must_change_password tinyint(1) NOT NULL DEFAULT 0 COMMENT '1: signed in with a one-time password; must set their own first',
  ADD COLUMN IF NOT EXISTS temp_password_expires datetime DEFAULT NULL COMMENT 'the one-time password stops working after this',
  ADD COLUMN IF NOT EXISTS invited_at datetime DEFAULT NULL COMMENT 'last invite or one-time password sent';

ALTER TABLE users MODIFY email varchar(254) DEFAULT NULL;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'user.invite', 'SYS', 'Create sign-in accounts for employees and send their invites');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'user.invite'
WHERE r.name IN ('Super Admin', 'Admin');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'department' FROM roles r JOIN permissions p ON p.name = 'user.invite'
WHERE r.name = 'Manager';
