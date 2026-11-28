-- Settings → Notification Management → "Alerts by group": the on/off row for admins, managers and employees.
-- When a group is off, new notifications for it start with alerts off (no email, Discord or mobile app alert;
-- the bell inside ATIERA still shows them). The code applies this when it saves a notification
-- (app/Support/notification_writer.php). An earlier version of this file added a trigger for it;
-- 20261203_leave_notifications_in_php.sql removes that trigger from databases that have it.
-- Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

INSERT IGNORE INTO notification_role_status (recipient_role, is_enabled) VALUES ('admin', 1), ('manager', 1), ('employee', 1);

DROP TRIGGER IF EXISTS notifications_role_alerts;
