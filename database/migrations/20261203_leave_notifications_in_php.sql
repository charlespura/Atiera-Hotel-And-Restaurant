-- Leave notifications now come from PHP (app/Support/hr3_notifications.php, rules in docs/hr3-notifications.md)
-- instead of database triggers, like Shift & Schedule in 20261202_hr3_notifications_in_php.sql.
-- Import it after updating the code: until then the old triggers and the code both send leave notifications.
-- Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

-- Leave: requests go to users with leave.approve for the employee's department; approvals, rejections and
-- cancellations go to the employee (approvals say how many days are left); balances given or changed by HR
-- appear in the employee's bell. The trigger told the employee about their own request and never about a decision.
DROP TRIGGER IF EXISTS trg_leave_request_notify;
DROP TRIGGER IF EXISTS trg_leave_balance_notify;
DROP TRIGGER IF EXISTS trg_leave_balance_initial_notify;

-- Alerts by group (Settings → Notification Management) are now applied when the code saves a notification
-- (app/Support/notification_writer.php), so the trigger from 20261201_notification_role_alerts.sql is not needed.
-- The claim, timesheet and attendance triggers check the group switch themselves.
DROP TRIGGER IF EXISTS notifications_role_alerts;
