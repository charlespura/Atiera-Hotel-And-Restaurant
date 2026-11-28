-- Claim notifications now come from PHP (app/Support/hr3_notifications.php, rules in docs/hr3-notifications.md)
-- instead of database triggers. The triggers told every admin and manager about each draft as soon as it was
-- created, told the employee about their own claim, and told every admin about each decision.
-- Import it after updating the code: until then the triggers and the code both send claim notifications.
-- Safe to run more than once.
SET NAMES utf8mb4;
USE hr3_maindbhr3;

-- Claims: a submitted claim goes to users with claims.approve for the employee's department; approvals,
-- rejections, payments and cancellations go to the employee; an approved claim also goes to whoever pays it
-- (FIN → Payments for peso claims, claims.pay for other currencies).
DROP TRIGGER IF EXISTS trg_claim_notify;
DROP TRIGGER IF EXISTS trg_claim_status_update_notify;

-- Data rules stay: trg_claim_expense_insert / _update / _delete keep each claim's total equal to its expenses.
