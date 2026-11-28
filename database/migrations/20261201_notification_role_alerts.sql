-- Settings → Notification Management → "Alerts by group": when alerts are off for admins, managers or
-- employees, new notifications for that group also start with alerts off (no email, Discord or mobile app
-- alert; the bell inside ATIERA still shows them). Before this, the switch only changed notifications that
-- already existed, so new ones were still emailed.
-- Safe to run more than once. If your hosting does not allow triggers, the last statement fails on its own
-- and the page keeps working (it then says new notifications are not covered yet).
SET NAMES utf8mb4;
USE hr3_maindbhr3;

INSERT IGNORE INTO notification_role_status (recipient_role, is_enabled) VALUES ('admin', 1), ('manager', 1), ('employee', 1);

DROP TRIGGER IF EXISTS notifications_role_alerts;
CREATE TRIGGER notifications_role_alerts BEFORE INSERT ON notifications FOR EACH ROW
  SET NEW.is_enabled = IF(EXISTS (SELECT 1 FROM notification_role_status s WHERE s.recipient_role = NEW.recipient_role AND s.is_enabled = 0), 0, NEW.is_enabled);
