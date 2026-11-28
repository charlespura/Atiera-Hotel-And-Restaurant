-- Notification upgrade (docs/hr3-notifications.md):
--   1. Indexes, so the bell, the unread count and the email and Discord jobs stay fast as the table grows.
--   2. needs_action: work waiting for this person (they were told because they approve it or do the work).
--      It always shows in the bell, even when the person turned the bell off for that department.
--   3. Alerts by department (Settings → Notification Management) instead of the old Admins / Managers /
--      Employees groups. Each department starts with the old Employees switch (on unless it was turned off).
--   4. Bell, email and Discord per department for each person (Settings → Notification Preferences).
--   5. Old shared notifications (the old triggers sent them to "every admin" or "every manager of a
--      department", with one read flag for all of them) become one personal copy for each person who could
--      see them, keeping whether it was read. The copies are history: bell only, never emailed or sent to Discord.
--      Email log rows of the shared notifications go with them (email_log deletes with its notification).
-- Import it after updating the code. Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

-- 1 and 2. Every notification is personal, so the bell reads "this person's latest" and "this person's unread".
ALTER TABLE notifications
  ADD COLUMN IF NOT EXISTS needs_action tinyint(1) NOT NULL DEFAULT 0
    COMMENT '1 = work waiting for this person: always shows in the bell' AFTER is_enabled,
  ADD INDEX IF NOT EXISTS idx_notifications_recipient (recipient_id, created_at),
  ADD INDEX IF NOT EXISTS idx_notifications_unread (recipient_id, is_read),
  ADD INDEX IF NOT EXISTS idx_notifications_source (source_table, source_id),
  ADD INDEX IF NOT EXISTS idx_notifications_created (created_at);

-- 3. Company-wide alert switch per department (department codes: app/Support/notification_meta.php).
CREATE TABLE IF NOT EXISTS notification_department_status (
  department varchar(20) NOT NULL,
  is_enabled tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 = no email, Discord or pop-up alerts; the bell still shows them',
  updated_by char(36) DEFAULT NULL,
  updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (department)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT IGNORE INTO notification_department_status (department, is_enabled)
SELECT d.department, COALESCE((SELECT s.is_enabled FROM notification_role_status s WHERE s.recipient_role = 'employee'), 1)
  FROM (SELECT 'HR1' AS department UNION ALL SELECT 'HR2' UNION ALL SELECT 'Self-Service' UNION ALL SELECT 'HR3'
        UNION ALL SELECT 'HR4' UNION ALL SELECT 'ADM' UNION ALL SELECT 'Announcements' UNION ALL SELECT 'LOG1'
        UNION ALL SELECT 'FIN' UNION ALL SELECT 'CORE1' UNION ALL SELECT 'CORE2' UNION ALL SELECT 'LOG2'
        UNION ALL SELECT 'ATIERA') d;

-- 4. Per person and department. A row exists only once the person saves the grid; no row means all on.
--    The "everything" switches stay in notification_preferences.
CREATE TABLE IF NOT EXISTS notification_department_preferences (
  user_id char(36) NOT NULL,
  department varchar(20) NOT NULL,
  is_in_app_enabled tinyint(1) NOT NULL DEFAULT 1,
  is_email_enabled tinyint(1) NOT NULL DEFAULT 1,
  is_discord_enabled tinyint(1) NOT NULL DEFAULT 1,
  updated_at timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (user_id, department)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 5. Shared notifications → personal copies. needs_action = 1, so a copy opens the work page (as the shared one did).
START TRANSACTION;

-- "Admin" notifications were shown to every Super Admin, Admin and HR3 Admin.
INSERT INTO notifications
  (recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_read, is_enabled, needs_action, created_at)
SELECT 'employee', a.user_id, n.department_id, n.source_table, n.source_id, n.title, n.message, n.is_read, 0, 1, n.created_at
  FROM notifications n
  JOIN (SELECT DISTINCT ur.user_id
          FROM user_roles ur
          JOIN roles r ON r.role_id = ur.role_id AND r.name IN ('Super Admin', 'Admin', 'HR3 Admin')
          JOIN users u ON u.user_id = ur.user_id AND u.is_active = 1) a
 WHERE n.recipient_role = 'admin';

-- "Manager" notifications were shown to every Manager whose own department is the notification's department.
INSERT INTO notifications
  (recipient_role, recipient_id, department_id, source_table, source_id, title, message, is_read, is_enabled, needs_action, created_at)
SELECT 'employee', m.user_id, n.department_id, n.source_table, n.source_id, n.title, n.message, n.is_read, 0, 1, n.created_at
  FROM notifications n
  JOIN (SELECT DISTINCT ur.user_id, e.department_id
          FROM user_roles ur
          JOIN roles r ON r.role_id = ur.role_id AND r.name = 'Manager'
          JOIN users u ON u.user_id = ur.user_id AND u.is_active = 1
          JOIN hr3_employeedbhr3.employees e ON e.user_id = ur.user_id) m ON m.department_id = n.department_id
 WHERE n.recipient_role = 'manager';

DELETE FROM notifications WHERE recipient_role IN ('admin', 'manager');

COMMIT;

-- notification_role_status (the old group switches) is no longer read. It is kept so this file can run again.
