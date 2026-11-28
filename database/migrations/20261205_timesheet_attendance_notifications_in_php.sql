-- Timesheet and attendance notifications now come from PHP (app/Support/hr3_notifications.php, rules in
-- docs/hr3-notifications.md) instead of database triggers. These were the last HR3 notification triggers, and
-- they were never saved in this project, so a fresh install had no timesheet or attendance notifications.
-- The triggers told the employee about every status change, including copies made by the online/local sync,
-- sent one message per attendance issue (dozens after one check), and told every admin and manager by role.
-- Import it after updating the code: until then the triggers and the code both send these notifications.
-- Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

-- Timesheets: new timesheets go to users with timesheet.approve for the department (at most once a day per
-- department); approvals and rejections go to the employee, one message per employee.
DROP TRIGGER IF EXISTS trg_timesheet_status_notify;

-- Attendance issues: one message per employee for each anomaly check, and serious issues (score 30 or more)
-- to users with attendance.view for the department. Nothing in the code updates an issue, so the
-- "resolved" trigger never ran; it goes too.
DROP TRIGGER IF EXISTS trg_attendance_anomaly_notify;
DROP TRIGGER IF EXISTS trg_attendance_anomaly_update_notify;

-- Data rules stay: trg_claim_expense_* (claim totals) and user_audit_logs_no_update (the audit trail cannot be edited).
