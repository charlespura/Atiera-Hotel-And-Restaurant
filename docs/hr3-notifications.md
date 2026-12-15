# Notifications across ATIERA

Every department uses one notification table, one bell and the same alert switches. Every notification is personal: it belongs to one person, who reads it, opens it and marks it read on their own. All notifications are saved through [app/Shared/Notifications/notification-writer.php](../app/Shared/Notifications/notification-writer.php):

- The newer modules (HR1, HR2, HR4, Administrative, LOG1, FIN, CORE1, CORE2, LOG2) call `hr_notify()` and `hr_notify_permission()` from [app/System/hr.php](../app/System/hr.php).
- The older HR3 pages, the old mobile app API, the Discord bot and ATIERAbot call the helpers in [app/Hr3/notifications.php](../app/Hr3/notifications.php).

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
- **Work or news.** A notification sent to someone because they approve it or do the work (`hr_notify_permission()`, `hr3_notify_approvers()`) is work waiting for them (`needs_action = 1`). It always shows in their bell, and a click opens the work page. Everything else is news about the person.
- **Alerts:** a notification with alerts off stays in the bell only (no email, Discord or browser pop-up). Settings → Notification Management can turn alerts on or off per notification or per department, for everyone. When a department is off, its new notifications start with alerts off; the writer checks this when it saves each one.
- **Preferences:** each person chooses Bell, Email and Discord for everything and per department (Settings → Notification Preferences). See [Preferences](#preferences).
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

HR1, HR2, HR4, Administrative, LOG1, FIN, CORE1, CORE2 and LOG2 call `hr_notify_permission()`; HR3 calls `hr3_notify_approvers()`. Both choose people by permission and department scope (`all`, or `department` in the employee's department), skip the person who did the action, stop at 200 people, and save through `app_notification_write()`, which applies the department alert switch. Every notification shows in the same bell and goes out by email, Discord and browser pop-up the same way.

Nothing sends to "every admin" or "every manager" by role name any more, and the writer refuses to save such a notification. The old triggers used to send those as one shared row, with one read flag for all of them: when one admin read it, it was read for every admin. [20261206_notification_upgrade.sql](../database/migrations/20261206_notification_upgrade.sql) turns each one into a personal copy for each person who could see it (every Super Admin, Admin and HR3 Admin; the Managers of that department), keeping whether it was read. The copies are bell only, so nobody is emailed about an old notification.

`hr_notify_permission()` takes these options:

- `'scope' => 'department'`: only people whose permission is limited to that department (the department head), not everyone with company-wide access.
- `'alerts' => false`: bell only.
- `'once' => true`: skip people who already have this notification (same type and ID). The reminder job uses it, so running it twice a day sends nothing new.
- `'action' => false`: news, not work (for example "Onboarding finished" and "Successor named"). Without it, the notification counts as work waiting for the person.

## Resignations and transfers

| When | Who is told | Alerts |
|---|---|---|
| An employee files a resignation | Users with `separation.approve` (HR), and the department head (`separation.clearance.sign` with department scope) | On |
| An employee is transferred to another department | The new department's head (`employee.view` with department scope) and the employee | On |

## Onboarding (HR1)

Each onboarding task belongs to an area. The people who do that area's work are told:

| Area | Who |
|---|---|
| HR1 | `recruitment.hire` |
| HR2 | `learning.course.manage` |
| HR3 | `schedule.manage` |
| HR4 | `payroll.run` |
| IT | `user.manage` |
| Department | The new hire's department head (`onboarding.task.complete` with department scope) |

| When | Who is told | Example | Alerts |
|---|---|---|---|
| An applicant is hired and their checklist is made | Each area, one message for its tasks. HR3 already gets "New hire ready for HR3 setup", so it gets no second message. | "Onboarding for Ella Cruz (Kitchen): Enroll in payroll (due Dec 3) and Set up payroll bank account (due Dec 5)." | On |
| HR adds a task by hand | That task's area | "Onboarding for Ella Cruz (Kitchen): Issue locker key (due Dec 4)." | On |
| The last open task is completed (by hand, by finishing the required courses, or by saving government IDs and bank account) | `recruitment.hire` | "Ella Cruz (Kitchen) finished onboarding: all 9 tasks are done." | Off (bell only) |
| Every morning (reminder job) | Each area, one message per department: tasks due tomorrow, due today or overdue | "Onboarding in Kitchen – Ella Cruz: Assign first shift (due tomorrow) and Enroll face (overdue since Dec 1)." | On when a task is due tomorrow or became overdue yesterday. Tasks that are only still overdue are listed again on Mondays, in the bell only, so nobody gets the same email every day. |

The reminder job is `php artisan notifications:reminders` (Laravel's own database settings apply). Run it once every morning, for example at 7:00 AM. `--date=2026-12-01` runs it as if it were that day, for testing.

## Competency and succession (HR2)

| When | Who is told | Example | Alerts |
|---|---|---|---|
| An employee rates themselves | Their department head (`competency.assess` with department scope) | "Tess Cruz rated themselves on 5 competencies. Add your rating to complete the assessment." | On |
| A manager or HR rates an employee | The employee | "Your manager rated 5 competencies. Below what your position needs: Food safety. Ask about training in HR2 Learning." | On |
| Someone is named a successor | The head of the department that owns the key position (`succession.plan.view` with department scope) | "Tess Cruz is a successor for Head Chef (readiness: 1-2 years)." | Off (bell only) |

Succession plans are confidential, so the candidate is not told and the message is never emailed or sent to Discord.

## How notifications are shown

- **Plain text only.** Titles and messages include text people typed, such as reasons and guest comments from the public booking site. The bell and the notifications page set them as plain text and never as HTML, so typed code cannot run in a staff member's browser. Email already escapes them. Discord messages cannot ping `@everyone`, `@here` or a role (`allowed_mentions`).
- **Icon and department.** Each notification type has an icon, a colour and a department tag, such as "LOG1 · Purchasing". All of them are set in `hr_notification_meta_map()` in [app/Shared/Notifications/notification-meta.php](../app/Shared/Notifications/notification-meta.php); the department tag also decides which department switches apply. Add a new type there, in `hr_notification_targets()` in [app/Shared/Notifications/notification-scope.php](../app/Shared/Notifications/notification-scope.php), and in the type names on Settings → Notification Management.
- **Unread count.** The badge counts every unread notification the person sees, not only the 20 in the bell list.
- **Notifications page.** It shows 50 at a time with "Load more", grouped by day (Today, Yesterday, then the date). The department and "Unread only" filters are applied by the server, so they cover every notification, not only the loaded ones.
- **Background tabs.** The bell checks for new notifications every 30 seconds while the tab is in front, and at once when the person comes back to it. A tab in the background does not ask the server. The check also releases the person's session before it reads the database, so it never makes their other requests wait.
- **Pop-up alerts.** Each browser can turn on "pop-up alerts" from the bell. While ATIERA is open, new notifications that have alerts on pop up on the computer or phone. The installed ATIERA web app also shows the unread count on its icon where the browser supports it.

## Discord job

There is one Discord job. The server's cron runs it every minute with `php artisan notifications:discord` (Laravel's own database settings apply). It records each attempt in `discord_notification_log`, so a notification is sent once and a refused DM is not retried every minute. It only sends notifications from the last day, so turning the job on does not send old ones. A notification whose department the person turned Discord off for is recorded as `skipped`.

The job's web address, `shared/settings/process-discord-notifications-cron.php`, works only for a signed-in HR administrator (`user.manage`), like "Send now" for email. Before, anyone who opened it ran the job and saw which notification went to which employee ID. The old name, `shared/settings/cron_send_discord_notifications.php`, runs the same job with the same check. Its own copy had an empty send function and never delivered a message.

## Email

Every notification with alerts on is emailed right away. When `Notifier` saves it, it writes a "Queued for sending" row to `email_log` and queues `SendNotificationEmail` once the action's database transaction commits. The queue worker (`php artisan queue:work`) sends it within seconds:

- **Who:** the person the notification is for. `Notifier::permission()` already picked them by permission and scope (RBAC), so an approver hears about requests in their department and HR with `all` scope hears about every department.
- **Which address:** their employee personal email, else their account email. Nobody else's.
- **Their choice:** Email off in Notification Preferences (for everything or for that department) means bell only; the log row says why.
- **One design:** `App\Mail\NotificationMail` with `resources/views/mail/notification.blade.php` and a plain-text part. Work waiting for the person has the subject "Action needed: …". The button opens the notification's open address, which marks it read and lands the person on the page their role may open.
- **Sending limits:** 20 emails a minute in all and 5 a minute to one person (`NOTIFICATION_EMAIL_PER_MINUTE`, `NOTIFICATION_EMAIL_PER_RECIPIENT_PER_MINUTE`; 0 turns a limit off). Over a limit the email waits and goes out a minute later. Gmail accounts can send about 500 a day.
- **Retries:** a failed send is tried again after 30 seconds, 2 minutes and 10 minutes. After that, or when no worker runs, the every-minute job sends it.
- **Rosters:** schedule notices wait 5 minutes, so a manager's quick edits become one email with the final schedule.

The every-minute job (`php artisan notifications:email`, and "Send now" on Email settings) is the backup. It skips emails still waiting in the queue until they are 15 minutes old and never emails anyone twice. It also looks back one day only, so turning email back on after a pause does not send week-old notifications.

With `QUEUE_CONNECTION=sync` (Docker's default) there is no worker: the email is sent inside the request, and a mail error is only logged.

## Preferences

Settings → Notification Preferences has two parts:

| Part | What it does | Saved in |
|---|---|---|
| Everything | Bell, Email and Discord for every notification | `notification_preferences` |
| By department | Bell, Email and Discord for each department: HR1, HR2, Self-Service, HR3, HR4, Administrative, Announcements, LOG1, FIN, CORE1, CORE2, LOG2, Other | `notification_department_preferences` |

A channel is on when both its "Everything" switch and its department switch are on. Work waiting for the person (requests to approve, tasks assigned to them) always shows in the bell, even when the bell is off; email and Discord follow the switches. Opening a notification from an email works either way. Which department a notification type belongs to is set in `hr_notification_meta_map()` in [app/Shared/Notifications/notification-meta.php](../app/Shared/Notifications/notification-meta.php).

Settings → Notification Management has the company-wide switch per department (`notification_department_status`): an HR administrator can turn alerts off for a whole department, for everyone. It replaces the Admins / Managers / Employees switches, which had nothing left to control once every notification was personal; each department started with the old Employees switch.

## Cleanup

The morning job (`php artisan notifications:reminders`) also deletes old notifications:

| Notifications | Deleted after |
|---|---|
| Read | 180 days |
| Unread | 1 year, so nobody loses something they never saw too soon |

Their email log rows go with them (foreign key), and the Discord logs lose rows whose notification is gone. Deletes run in batches of 5,000. A test run with `--date=` skips the cleanup, so it never deletes real notifications.

## Speed

The table has indexes for each person's latest notifications, their unread count, "already sent this one?" checks (type and ID) and the jobs' date windows (`20261206_notification_upgrade.sql`). Before, every bell check read the whole table.

## Mobile app

The mobile app is no longer used. Its notifications API (`mobileAppApi/mobile_notificationApi.php`) was removed: it accepted any `user_id` without a login token, so anyone with a user ID could read that person's notifications. Phone users can open ATIERA in the browser or install it as a web app.
