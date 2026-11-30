-- =====================================================================
-- Permissions only: no page checks a role NAME or the old 'Admin' / 'Manager' / 'Employee' word any more.
-- The few checks that used role names now use these permissions, granted to exactly the roles that passed
-- the old name check, so nobody gains or loses access. Each can be ticked for any role in RBAC → Matrix.
--   security.2fa.required      2FA is required at sign-in, and the idle sign-out is capped at 15 minutes
--                              (was the role list Super Admin, Admin, HR3 Admin, Finance, Finance Manager,
--                              Accountant, Payroll Officer in app/Support/login_security.php)
--   system.settings.manage     Settings → Session timeout (was: Super Admin)
--   report.password.manage     Settings → PDF report password (was: Super Admin, Admin)
--   separation.clearance.hr3 / .payroll / .finance   which clearance line a person signs in Separation
--                              (was: HR3 Admin / Payroll Officer / Finance)
-- Import after 20261219_session_timeout.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'security.2fa.required', 'SYS', 'Must sign in with 2FA; idle sign-out capped at 15 minutes'),
  (UUID(), 'system.settings.manage', 'SYS', 'Change system settings such as the session timeout'),
  (UUID(), 'report.password.manage', 'SYS', 'Set the password that protects exported PDF reports'),
  (UUID(), 'separation.clearance.hr3', 'HR4', 'Sign the HR3 line of a separation clearance (attendance, leave)'),
  (UUID(), 'separation.clearance.payroll', 'HR4', 'Sign the Payroll line of a separation clearance'),
  (UUID(), 'separation.clearance.finance', 'HR4', 'Sign the Finance line of a separation clearance');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'security.2fa.required'
WHERE r.name IN ('Super Admin', 'Admin', 'HR3 Admin', 'Finance', 'Finance Manager', 'Accountant', 'Payroll Officer');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'system.settings.manage'
WHERE r.name = 'Super Admin';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'report.password.manage'
WHERE r.name IN ('Super Admin', 'Admin');

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p
  ON (p.name = 'separation.clearance.hr3' AND r.name = 'HR3 Admin')
  OR (p.name = 'separation.clearance.payroll' AND r.name = 'Payroll Officer')
  OR (p.name = 'separation.clearance.finance' AND r.name = 'Finance');
