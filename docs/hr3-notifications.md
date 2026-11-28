# Notifications across ATIERA

Every department uses one notification table, one bell and the same alert switches. All notifications are saved through [app/Support/notification_writer.php](../app/Support/notification_writer.php):

- The newer modules (HR1, HR2, HR4, Administrative, LOG1, FIN, CORE1, CORE2, LOG2) call `hr_notify()` and `hr_notify_permission()` from [app/Support/hr.php](../app/Support/hr.php).
- The older HR3 pages, the mobile app API, the Discord bot and ATIERAbot call the helpers in [app/Support/hr3_notifications.php](../app/Support/hr3_notifications.php).

HR3 notifications used to come from database triggers. Those triggers were never saved in this project, so a fresh install had no HR3 notifications. They also:

- wrote one notification per database row, so a week of shifts made 10 or more;
- could not tell who acted, so admins were told about their own changes;
- sent everything to every admin.

Each part moves to PHP with a migration that removes its triggers: [20261202](../database/migrations/20261202_hr3_notifications_in_php.sql) for Shift & Schedule, [20261203](../database/migrations/20261203_leave_notifications_in_php.sql) for Leave, [20261204](../database/migrations/20261204_claim_notifications_in_php.sql) for Claims. Import each one after updating the code; until then the trigger and the code both send. Data rules stay in the database: `trg_claim_expense_*` keep each claim's total equal to its expenses. A backup of the original triggers can be made with `SHOW CREATE TRIGGER` before importing.

## Rules

- **The employee** hears about decisions and changes that concern them.
- **Approvers** hear about work waiting for them: users whose HR3 permission covers the employee's department (scope `all`, or `department` in that department). Overtime & OB already worked this way.
- **Nobody is told about their own action.** Mobile APIs and the Discord bot pass the acting user; web pages use the signed-in user.
- **One message per action.** Schedule changes are merged into one message per employee and week. While that message is unread, less than 30 minutes old and not yet emailed or sent to Discord, later changes update it instead of adding another.
- **Alerts:** a notification with alerts off stays in the bell only (no email, Discord or mobile app). Settings → Notification Management can turn alerts on or off per notification or per group. When a group is off, its new notifications start with alerts off; the writer checks this when it saves each one.
- A notification that fails is logged and never stops the action that caused it.

## Shift & Schedule

| When | Who is told | Example | Alerts |
|---|---|---|---|
| A schedule is saved or changed: roster, quick assign, copy week, auto balance, staffing planner, mobile app, ATIERAbot | The employee, once per week changed | "Your schedule for Nov 24 – 30 changed. Mon–Fri: Morning (8:00 AM – 5:00 PM). Sat–Sun: off." | On |
| A shift request is filed | Users with `schedule.manage` for the employee's department | "Tess asked for an extra shift on Wed, Nov 26: Evening (4:00 PM – 1:00 AM)." | On |
| A shift request is approved or rejected, or filed by an Admin or Manager (approved at once) | The employee | "Your request for an extra shift on Wed, Nov 26 was approved. Your schedule is updated." | On |

Saving only a note does not notify anyone. An approved request is applied to the schedule when it is approved; the Shift Requests page no longer re-applies every approved request on each visit (that re-created shifts for approved days off and reset half days).

## Leave

| When | Who is told | Example | Alerts |
|---|---|---|---|
| A leave request is filed: Leave page, mobile app, ATIERAbot | Users with `leave.approve` for the employee's department | "Tess Cruz requested Vacation Leave for Dec 1–3 (3 days). Reason: Family trip." | On |
| A leave request is approved, or filed by an Admin or Manager (approved at once) | The employee | "Your Vacation Leave for Dec 1–3 (3 days) was approved. You have 12 days of Vacation Leave left." | On |
| A leave request is rejected or cancelled by someone else | The employee | "Your Vacation Leave for Dec 1–3 (3 days) was not approved." | On |
| HR gives or changes a leave balance | The employee | "Your Vacation Leave balance was changed from 15 days to 16 days." | Off (bell only) |

Leave messages are sent at the end of the request, after the balance is updated, so an approval shows the days really left; a change that was rolled back sends nothing. An approval does not also send a balance message. New hires' first balances (created when HR1 hires an applicant) do not send one message per leave type.

## Claims

| When | Who is told | Example | Alerts |
|---|---|---|---|
| A claim is submitted: Claims page, mobile app, chatbot API | Users with `claims.approve` for the employee's department | "Tess Cruz submitted claim 20261128093012 for ₱1,250.00 (Transportation). Purpose: Taxi to the supplier." | On |
| A claim is approved | The employee | "Your claim 20261128093012 for ₱1,250.00 (Transportation) was approved. Finance will release the payment." | On |
| A peso claim is approved | Users with `disbursement.release` (it appears in FIN → Payments, like approved payroll) | "Tess Cruz's claim 20261128093012 for ₱1,250.00 (Transportation) was approved. Pay it in FIN → Payments." | On |
| A claim in another currency is approved | Users with `claims.pay` for the employee's department | "… was approved. Mark it paid in Claims after paying it." | On |
| A claim is rejected, or cancelled by someone else | The employee, with the reason | "Your claim 20261128093012 for ₱1,250.00 (Transportation) was not approved. Reason: No official receipt." | On |
| A claim is marked paid in the mobile app or chatbot API | The employee | "Your claim 20261128093012 for ₱1,250.00 (Transportation) was paid." | On |

A draft (Initiated) tells nobody until it is submitted. FIN → Payments sends its own "Claim paid" message with the payment method, so it does not use these helpers; before, the trigger sent a second one. A bulk action tells only the employees whose claims it changed.

## Still sent by database triggers

Timesheet decisions and attendance issues. These triggers check the group switch in Settings → Notification Management themselves (they skip the notification when the group is off). They move to PHP in the next steps.
