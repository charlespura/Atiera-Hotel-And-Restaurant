-- HR3 notifications now come from PHP (app/Support/hr3_notifications.php, rules in docs/hr3-notifications.md)
-- instead of database triggers. The triggers were never saved in this project (a fresh install had no HR3
-- notifications), wrote one notification per database row (a week of shifts made 10 or more), could not tell
-- who acted (admins were told about their own changes) and sent everything to every admin.
-- Each section removes the triggers whose notifications the code now sends. Safe to run more than once.
-- Data rules stay: trg_claim_expense_* keep each claim's total equal to its expenses.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

-- Shift & Schedule: one message per employee and week; shift requests go to schedule managers, decisions to the employee.
DROP TRIGGER IF EXISTS trg_employee_schedule_notify;
DROP TRIGGER IF EXISTS trg_employee_schedule_update_notify;
DROP TRIGGER IF EXISTS trg_shift_request_notify;
