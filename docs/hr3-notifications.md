# Notifications across ATIERA

Every department uses one notification table, one bell and the same alert switches. All notifications are saved through [app/Support/notification_writer.php](../app/Support/notification_writer.php):

- The newer modules (HR1, HR2, HR4, Administrative, LOG1, FIN, CORE1, CORE2, LOG2) call `hr_notify()` and `hr_notify_permission()` from [app/Support/hr.php](../app/Support/hr.php).
- The older HR3 pages, the mobile app API, the Discord bot and ATIERAbot call the helpers in [app/Support/hr3_notifications.php](../app/Support/hr3_notifications.php).

HR3 notifications used to come from database triggers. Those triggers were never saved in this project, so a fresh install had no HR3 notifications. They also:

- wrote one notification per database row, so a week of shifts made 10 or more;
- could not tell who acted, so admins were told about their own changes;
- sent everything to every admin.

Each part moves to PHP with a migration that removes its triggers: [20261202](../database/migrations/20261202_hr3_notifications_in_php.sql) for Shift & Schedule, [20261203](../database/migrations/20261203_leave_notifications_in_php.sql) for Leave, [20261204](../database/migrations/20261204_claim_notifications_in_php.sql) for Claims, [20261205](../database/migrations/20261205_timesheet_attendance_notifications_in_php.sql) for Timesheets and attendance issues. No notification triggers are left; the only triggers are data rules. Import each one after updating the code; until then the trigger and the code both send. Data rules stay in the database: `trg_claim_expense_*` keep each claim's total equal to its expenses, and `user_audit_logs_no_update` stops anyone editing the audit trail. A backup of the original triggers can be made with `SHOW CREATE TRIGGER` before importing.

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

## Timesheets

| When | Who is told | Example | Alerts |
|---|---|---|---|
| New timesheets are made from attendance (when the Timesheets or 15-day page opens) | Users with `timesheet.approve` for the department, at most once a day per department | "New timesheets are waiting for approval in Kitchen: Ella Cruz (Mar 1–3)." | On |
| Timesheets are approved or rejected: Timesheets page, 15-day period, mobile app, chatbot API | The employee, one message per employee | "Your 2 timesheets for Mar 1–2 (16.5 hours, 0.5 hours overtime) were approved." / "Your timesheet for Wed, Mar 3 (7.5 hours) was not approved. Reason: Clock-out is missing." | On |

Only timesheets whose status really changes get a message, so approving one twice sends nothing. The online/local timesheet sync copies records and never notifies; the old trigger told the employee again for every copied change.

## Attendance issues

| When | Who is told | Example | Alerts |
|---|---|---|---|
| The anomaly check (Time Anomaly page) finds issues | The employee, one message per check | "Your attendance shows issues on Wed, Mar 3 (incomplete shift); Tue, Mar 2 (short shift, missing break) and Mon, Mar 1 (missing break). If this is wrong, request an attendance correction." | On when one issue is serious (score 30 or more), otherwise bell only |
| A serious issue is found (score 30 or more) | Users with `attendance.view` for the department or for everyone, one message per department | "The attendance check found issues to review in Kitchen: Ella Cruz – Tue, Mar 2 (short shift, missing break)." | On |

The trigger sent one message per issue (dozens after one check) to managers and admins by role name. Its "issue resolved" part never ran, because nothing updates an issue.

## Same rules as the other departments

HR1, HR2, HR4, Administrative, LOG1, FIN, CORE1, CORE2 and LOG2 call `hr_notify_permission()`; HR3 calls `hr3_notify_approvers()`. Both choose people by permission and department scope (`all`, or `department` in the employee's department), skip the person who did the action, stop at 200 people, and save through `app_notification_write()`, which applies the group alert switch. Every notification shows in the same bell and goes out by email, Discord and the mobile app the same way.
