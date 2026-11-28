# HR3 notifications

HR3 notifications are sent from PHP when something happens, through [app/Support/hr3_notifications.php](../app/Support/hr3_notifications.php). They used to come from database triggers. Those triggers were never saved in this project, so a fresh install had no HR3 notifications. They also:

- wrote one notification per database row, so a week of shifts made 10 or more;
- could not tell who acted, so admins were told about their own changes;
- sent everything to every admin.

[Migration 20261202_hr3_notifications_in_php.sql](../database/migrations/20261202_hr3_notifications_in_php.sql) removes each trigger once the code sends its notifications. The data rules stay: `trg_claim_expense_*` keep each claim's total equal to its expenses. A backup of the original triggers can be made with `SHOW CREATE TRIGGER` before importing the migration.

## Rules

- **The employee** hears about decisions and changes that concern them.
- **Approvers** hear about work waiting for them: users whose HR3 permission covers the employee's department (scope `all`, or `department` in that department). Overtime & OB already worked this way.
- **Nobody is told about their own action.** Mobile APIs and the Discord bot pass the acting user; web pages use the signed-in user.
- **One message per action.** Schedule changes are merged into one message per employee and week. While that message is unread, less than 30 minutes old and not yet emailed or sent to Discord, later changes update it instead of adding another.
- **Alerts:** a notification with alerts off stays in the bell only (no email, Discord or mobile app). Settings → Notification Management can turn alerts on or off per notification or per group.
- A notification that fails is logged and never stops the action that caused it.

## Shift & Schedule

| When | Who is told | Example | Alerts |
|---|---|---|---|
| A schedule is saved or changed: roster, quick assign, copy week, auto balance, staffing planner, mobile app, ATIERAbot | The employee, once per week changed | "Your schedule for Nov 24 – 30 changed. Mon–Fri: Morning (8:00 AM – 5:00 PM). Sat–Sun: off." | On |
| A shift request is filed | Users with `schedule.manage` for the employee's department | "Tess asked for an extra shift on Wed, Nov 26: Evening (4:00 PM – 1:00 AM)." | On |
| A shift request is approved or rejected, or filed by an Admin or Manager (approved at once) | The employee | "Your request for an extra shift on Wed, Nov 26 was approved. Your schedule is updated." | On |

Saving only a note does not notify anyone. An approved request is applied to the schedule when it is approved; the Shift Requests page no longer re-applies every approved request on each visit (that re-created shifts for approved days off and reset half days).

## Still sent by database triggers

Leave requests, leave balance, claims, timesheet and attendance issues move to PHP in the next steps.
