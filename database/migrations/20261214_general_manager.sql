-- =====================================================================
-- General Manager role and the Owner / GM dashboard (public/executive/dashboard.php, app/Support/executive.php).
-- The dashboard puts every department on one screen: occupancy, ADR and RevPAR, revenue by stream,
-- F&B covers and average check, labor cost %, cash, receivables and payables, budget use, stock, fleet,
-- people today and everything waiting for a decision.
-- The General Manager only views: company-wide view permissions, no approvals, no edits.
-- Import after 20261213_approvals_inbox.sql. Safe to import more than once.
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO permissions (permission_id, name, module, description) VALUES
  (UUID(), 'executive.dashboard.view', 'SYS', 'See the Owner / GM dashboard (all departments)');

INSERT IGNORE INTO roles (role_id, name, description) VALUES
  (UUID(), 'General Manager', 'Runs the hotel and restaurant: sees every department''s figures and lists (view only).');

-- View-only, company-wide.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name IN (
    'executive.dashboard.view', 'analytics.view', 'employee.view', 'attendance.view', 'leave.view', 'schedule.view', 'timesheet.view',
    'recruitment.application.view', 'succession.plan.view', 'room.view', 'housekeeping.view', 'inventory.view', 'asset.view',
    'logistics.documents.view', 'ledger.view', 'budget.view', 'fin.reports.view', 'fleet.reports', 'records.view', 'legal.view')
WHERE r.name = 'General Manager';

INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.role_id, p.permission_id, 'all' FROM roles r JOIN permissions p ON p.name = 'executive.dashboard.view'
WHERE r.name IN ('Admin', 'Super Admin');
