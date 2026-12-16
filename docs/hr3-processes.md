# HR3 processes (Workforce: time, schedules, leave, claims)

HR3 now works like the other departments: each process has one set of rules in `app/Support/`, every page and
channel (kiosk, approvals inbox, ATIERAbot, planner) calls the same rules, and tests check them.

| Rules | File | Used by |
|---|---|---|
| Clock, timesheets, absences, schedules | `app/Hr3/time.php` | `hr3/time-check/verify-python.php` (via `face-attendance.php`), `timesheet/*`, `timeAndattendance/*`, `hr3/shift/assign-shift.php`, `hr3/shift/shift-auto-balance.php`, `hr3/staffing/planner.php` |
| Leave | `app/Hr3/Leave/leave.php` | `hr3/leave/assign-leave.php`, `hr3/leave/leave-balance.php`, `hr3/time-attendance/absence-management.php` |
| Shift requests | `app/Hr3/Shift/shift-requests.php` | `hr3/shift/req-shift.php` |
| Claims | `app/Hr3/Claims/claims.php` | `hr3/claims/claims.php`, `hr3/claims/view-assign-claim.php` |
| Attendance exceptions and corrections | `app/Hr3/TimeAttendance/exceptions.php` | `hr3/time-attendance/exceptions.php`, `corrections.php`, `absence-management.php`, `time.php`, the kiosk, `php artisan hr3:attendance-exceptions` |
| Roster publishing | `app/Hr3/Shift/roster.php` (`hr3/roster-sql.php`) | `hr3/shift/publish.php`, `hr3/shift/assign-shift.php`, the dashboards, Self-Service, ATIERAbot |
| Cut-off | `app/Hr3/Timesheet/cutoff.php` | `hr3/timesheet/cutoff.php`, `hr4/payroll/periods.php` |

Install: import `database/migrations/20261113_chatbot_workflows.sql` for onboarding, then import
`20261216_hr3_process_fixes.sql`, `20261217_hr3_security_cleanup.sql`, `20261218_hr3_workforce_flow.sql` and
`20261219_chatbot_corrections_to_hr3.sql` (each safe to import twice). Then run `php artisan hr3:private-files --apply` once,
restart the Python face service, and run `php artisan hr3:attendance-exceptions` every night. Tests: `php artisan test tests/Feature/Hr3` and, on a disposable seeded database, the MariaDB suite
(`tests/Database/Hr3*Test.php`).

For a claim-only upgrade, run `php artisan hr3:private-files --claims-only` to preview
the move, then repeat with `--apply`. Run the migration before enabling receipt
downloads on the upgraded release. It verifies the private copy before updating
each attachment row and removing the original. Unreferenced claim files are
archived under `archived-claims/` on the private disk. Rows whose files are already
missing are reported. Receipts open through the claims attachment route after
the existing claim-scope and identity checks.

## The HR3 flow

HR3 is one pipeline. Each step feeds the next, and it ends when HR hands clean, approved time to HR4 payroll:

```
 HR1 new hire ─┐      CORE1 occupancy / CORE2 banquets ─┐
               ▼                                         ▼
 1 PLAN        Staffing planner → auto-balance → roster board → PUBLISH the week   (Shift & Schedule)
 2 CAPTURE     Kiosk clock-in / clock-out (Python face service, registered kiosk)  (Time & Attendance)
 3 EXCEPTIONS  exceptions · absences · corrections · overtime · official business · leave · shift requests
 4 CLOSE       Timesheets per cut-off (1–15, 16–end) → approve → HR closes the cut-off   (Timesheet & Cut-off)
 5 HAND-OFF    HR4 payroll computes from the approved timesheets
 Side flow:    Claims → endorse → approve → FIN Payments
```

The sidebar follows it: Shift & Schedule, Time & Attendance, Leave Management, Overtime & OB, Timesheet & Cut-off,
Claims & Reimbursement. The old HR3 pages and the new ones show the same permission-based tabs
(`hr_module_tabs_config()` in `app/System/hr.php`, shown by `hr_shell_open()` like every other department). Settings pages sit under
each module's **Configure** menu, and the HR3 settings have their own page (Time & Attendance → Configure →
Attendance rules).

## Settings

All in **Time & Attendance → Configure → Attendance rules** (HR) and Payroll → Contributions and settings (`payroll_settings`):

| Setting | Default | Meaning |
|---|---|---|
| `attendance_early_minutes` | 30 | Clock-in opens this many minutes before the shift (paid time starts at the shift start) |
| `attendance_grace_minutes` | 5 | A clock-in later than this is late, counted from the shift start |
| `attendance_clock_out_hours` | 6 | Clock-out is accepted until this many hours after the shift end |
| `overtime_min_minutes` | 30 | Time after the shift end counts as overtime only from this many minutes |
| `min_rest_hours` | 8 | Least rest between two shifts of the same person |
| `default_rest_day` | 7 (Sunday) | Weekly rest day for dates not scheduled yet (0 = none) |
| `leave_backdate_days` | 30 | Most days back a leave can be filed |
| `claim_filing_days` | 60 | Most days after the expense a claim can be filed |
| `absence_deduction` | 1 | Deduct unexcused absences in payroll |
| `rest_day_premium` / `special_holiday_rest_day_premium` / `regular_holiday_rest_day_premium` | 0.30 / 0.50 / 1.60 | Rest-day premiums |
| `attendance_correction_days` | 7 | Most days after the work day an attendance correction can be filed |
| `attendance_face_review_below` | 50 | A clock-in or clock-out with a face match under this % goes to HR |
| `attendance_late_pattern` / `attendance_absence_pattern` | 3 / 2 | When lates, and absences next to a rest day or holiday, become a pattern in one cut-off (0 = off) |
| `leave_max_off_percent` | 30 | Warn the leave approver above this % of the department off the same day |
| `roster_publish_from` (erp_settings) | two weeks after install | Weeks from this Monday on are seen by staff only once published |

## Shifts and schedules

- A day is a **shift**, a **rest day** (`status = 'rest_day'`) or **nothing scheduled**. A note alone does not make a work day.
- Hotel rotation: A 07:00–15:00, B 15:00–23:00, C 23:00–07:00, 8 hours each with a paid 20-minute meal
  (shortened meal in a hotel that runs non-stop). D 08:00–17:00 for office staff with an unpaid lunch hour.
  A break of 60 minutes or more is unpaid; a shorter one is working time.
- A change is refused on approved whole-day leave, on a day that already has a clock-in, on a date whose payroll is
  approved, with less than `min_rest_hours` of rest, and on past dates unless you are HR (schedule.manage: all).
- A shift on a rest day, or a 7th work day in a row (Labor Code art. 91), is saved as **rest-day work** and paid with the premium.
- **Auto-balance** gives everyone one rest day a week (staggered), the same shift for the whole week, and moves
  everyone one shift forward each week. Approved leave, clock-ins and (unless "replace" is ticked) days already
  scheduled are kept; demo shifts are not offered.

## Shift requests

| Type | What it does |
|---|---|
| Change of rest day | Off on one day, work another day of the same week instead (on the chosen shift) |
| Swap | Swap shifts with a co-worker of the same department. The co-worker accepts first, then the manager approves |
| Extra shift | Work a shift on a day (on a rest day it is rest-day work) |
| Half day | Retired: file half-day leave |

Employees file for themselves; managers for their department (approved at once, never their own). Approval checks
every schedule change first (all or nothing). Pending requests are cancelled, never deleted.

## Clock-in

The kiosk is `hr3/time-check/clockin-python.php` (local Python face service, no outside company). Its rule is `fa_decide()`:
clock-in from 30 minutes before the shift until it ends (late minutes are recorded), clock-out also after the shift
and the next morning of an overnight shift. Clock-out makes the day's timesheet at once.

## Timesheets

One per person and work date, from attendance (paid time inside the shift):

- **late** = minutes from the shift start when past the grace minutes; **undertime** = left before the end (+ break
  over the allowed minutes); **overtime** = after the end, from 30 minutes. Late and undertime never cancel each other.
- Approved leave days with no attendance get a leave row (paid: the shift's hours; unpaid: 0). Attendance always wins.
- Only **Pending** timesheets are recalculated; Approved and Rejected are final. A manual attendance correction sends
  the timesheet back to Pending. Nothing changes on a date whose payroll is approved or released.
- Approve / reject: `timesheet.approve` for the employee's department or all, never your own. The 15-day view uses
  1–15 and 16–end of month, and "approve period" decides only the pending timesheets in your scope.

## Absences

`hr3/time-attendance/cronjob-absence.php` (cron from the command line, or the button for attendance approvers):
a scheduled shift that has **ended** with no clock-in. Whole-day leave or official business covers it; a holiday is
recorded but excused; half-day leave leaves half a day. Leave approved later (sick leave on return) excuses it, and so
does official business approved later (filed on return, or approved after the shift ended): whole-day OB excuses the
day, part-day OB takes off half a day for each half working day it covers.
HR decides each absence: **unexcused** (deducted in payroll: one day's pay, half for a half day), **excused** (with
a reason) or **cover with leave** (files and approves leave, so the balance is used).

## Leave

- Days are **work days**: a scheduled shift counts, a rest day does not, an unscheduled date counts unless it is a
  holiday or the default rest day. Maternity and special leave for women count calendar days.
- Checks: valid dates (end not before start), at most `leave_backdate_days` back and a year ahead, no overlap,
  gender, months of service, attachment above the type's limit, and the balance minus pending requests.
- Leave types (`leave_types`): **yearly** balance, **per event** (maternity 105, paternity 7 for the first 4 births,
  special leave for women 60) or **none** (leave without pay).
- Approval: `leave.approve` for the department or all, never your own; the days and balance are checked again in the
  same transaction. Filing for someone else as their approver approves at once; your own leave goes to your approver.
- Cancel: pending by the employee or the approver; approved by the approver, or by the employee before it starts.
  The days go back, the leave timesheet days are removed and the absences it covered are unexcused again.
- Balances are per **year**. Leave → Leave Balance: **Start leave year** (December) gives next year's credits;
  **Close leave year** (from January 1) carries unused days over up to each type's limit and converts unused
  Service Incentive Leave to cash, paid in the next payroll (not taxed, reported as de minimis in BIR 1601-C).
  Balances are HR's (`leave.balance.manage`), never below the days used.

## Claims

Draft → **Submitted** (locked) → **Endorsed** by the department manager → **Approved** by Finance / Admin
(never their own claim, never the one who endorsed it) → **Paid** in FIN → Payments.
Submitting needs at least one expense, receipts for expense types that require them, no future expense or one older
than `claim_filing_days`, the expense type's per-line limit, and no duplicate in another claim. An approver can
**return** a claim to draft with a note, or reject it. Without another approver in the department, a submitted claim
goes straight to Finance. Employees see and change only their own claims.

## Holidays and payroll

Each holiday type has a **pay rule**: regular (+100% when worked), special (+30%) or none. Maundy Thursday, Good
Friday, Eid'l Fitr and Eid'l Adha are regular holidays. "Copy recurring to next year" copies fixed-date holidays;
holidays that move every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) are entered from that
year's proclamation. Payroll (`app/Hr4/hr4.php`) uses the pay rules, the rest-day premium, unexcused absences,
unpaid leave by its work days and the SIL conversion.

## Plan and publish the roster

- **Staffing planner** (first Shift & Schedule tab): staff needed per day for Housekeeping, Front Office and F&B from
  CORE1 occupancy and arrivals and CORE2 banquets, against the people scheduled; one-click assign.
- **Draft → Publish** (Shift & Schedule → Publish roster): a department's week is a draft while the manager builds it.
  Staff do not see it (My schedule, the dashboards, Self-Service and ATIERAbot show only published weeks) and changes
  send no messages. The page warns about people with nothing scheduled and the planner's gaps. **Publish the week**
  (`schedule.manage` for the department, or HR for any department) sends each person one message with their week.
  After that, any change tells the employee at once; staff ask for changes with shift requests.
- Weeks before `erp_settings.roster_publish_from` count as published (they were made before publishing existed);
  the migration sets it to the Monday two weeks after it was imported. Employees with no department always see their
  schedule. The kiosk uses the schedule whether or not it is published, so a forgotten publish never stops a clock-in.

## Attendance exceptions

Time & Attendance → **Exceptions** is one inbox for attendance problems, compared with the schedule. It replaces the old
anomaly check, which flagged a "missing break" on almost every kiosk day (the kiosk does not record breaks, and the
20-minute hotel meal needs no punch), never compared with the schedule, never checked a day again, and had no owner.

| Exception | When | Acts first | Severity | Can be closed as |
|---|---|---|---|---|
| Absent | a scheduled shift ended with no clock-in and no approved leave or official business | HR | action | unexcused (deducted), excused (with a reason), covered by leave |
| Missing clock-out | clocked in, still no clock-out `attendance_clock_out_hours` after the shift | employee (files a correction) | action | corrected, kept with no clock-out |
| Left early | clocked out before the shift end, no official business or half-day leave | manager | info under 30 min, else action | confirmed (deducted) |
| Overtime not approved | `overtime_min_minutes`+ after the shift, more than the approved + pending requests (only when payroll pays approved overtime only) | manager | action | overtime approved (an approved request is made), not paid |
| Worked on leave | clocked in on a day of approved whole-day leave | manager | action | checked |
| Weak face match | the face match at clock-in or clock-out under `attendance_face_review_below` % (the photos open from the row) | HR | serious | it is them, not them |
| Late pattern | late `attendance_late_pattern` times in one cut-off (each late is already deducted) | manager | action | talked with them, Notice to Explain sent |
| Absence pattern | `attendance_absence_pattern` unexcused absences next to a rest day or holiday in one cut-off | HR | serious | talked with them, Notice to Explain sent |

- Status: **Open** → (the employee explains: **Explained**) → **Resolved** or **Dismissed** (a false alarm, with a note;
  an absence cannot be dismissed, or payroll would still deduct it). The resolution, who and when are saved and audited.
- Who decides: `attendance.correction.approve` for the employee's department or everyone, never their own; HR items
  need company-wide scope. The decisions are in **My approvals** (manager items, and HR items for company-wide approvers).
- When the check runs: at every clock-out (that day), every night (`php artisan hr3:attendance-exceptions`: absences,
  timesheets and exceptions of the last 3 days and the current cut-off's patterns), after an attendance correction or
  HR entry, when the Exceptions page opens (at most every 10 minutes), and with **Check again** for chosen dates.
  An open exception whose cause is gone closes itself as *fixed*; one a person decided is never reopened.
- Messages: only fresh news (days from the last 3 days, patterns of the current cut-off). The employee gets one message
  per check; managers and HR get one per department for their items. The employee's dashboard shows what needs a look.
- Dates in a closed cut-off or an approved payroll are final and are not checked again. HR1 probation reviews count
  real exceptions only (not info, not dismissed, not fixed by a correction).

## Attendance corrections

Every change to a recorded clock time is a row in `attendance_corrections`, with the times before and after, who filed
it (`filed_by`; `requested_by` is kept for older code), why (`reason_type`: forgot, kiosk down, field work, wrong time, other, plus a note), who decided and when. The rules
are three functions in `app/Hr3/TimeAttendance/exceptions.php`; every page calls them:

- `hr3_correction_file()`: the day must be one of the employee's scheduled work days, not in the future, in an open
  cut-off and, for the employee, at most `attendance_correction_days` back (62 days for HR entering it for someone
  else). Times are typed as times of day and placed on the shift (`hr3_correction_times()`: a night shift's
  morning clock-out is the next day). A reason is required (a note too for "Other"); one pending correction per day.
  - **Employee** (`attendance.correction.request`): saved as Pending, the approvers are told and it shows in
    My Approvals.
  - **HR entry** (`attendance.correction.approve` for all departments, never themselves): approved at once with them
    as the approver. Department managers approve what employees file; they do not enter times themselves.
- `hr3_correction_approve()`: never your own, needs `attendance.correction.approve` for the department, and refuses
  when the cut-off closed after filing or the attendance changed since. It changes the attendance through
  `hr3_attendance_set()` (the timesheet goes back to Pending, an absence not yet deducted goes away, the day's
  exceptions are checked again and closed as *corrected*), tells the employee ("Your Thu, Dec 4 clock-out was
  corrected to 5:00 PM.") and writes the audit trail.
- `hr3_correction_reject()`: the same checks, a note is required (saved in `rejected_note`), attendance does not
  change, the employee is told why.

Pages: Time & Attendance → **Corrections** has the Waiting list (approve, or reject with a note), **File a
correction** (your own days only), **File for an employee** (HR; the day picker `correction-days.php` loads the
chosen employee's days and recorded times) and **History** (filter by employee, dates, status, source). **Fix** on
Exceptions (missing clock-out, left early, absent) and on Absences opens the same form filled in. The Attendance log no
longer has its own manual form, and an exception's Decide form no longer enters a clock-out. ATIERAbot files
corrections into the same table (they wait for another approver).

Security alerts (`app/System/security-alerts.php`): one employee filing more than 5 corrections in one cut-off, or one
person entering more than 5 for others in 7 days.


## Cut-off and hand-off to payroll

Timesheet & Cut-off → **Close the cut-off** shows, per 15-day period (department managers see their department, HR
everyone), what must be decided before payroll can trust it: open exceptions (not info), pending corrections, leave,
overtime, official business and shift requests, and timesheets not approved. Staff with no schedule are a warning.

- HR (`timesheet.approve` for everyone) closes a period once it has ended. Open items need an override reason; pending
  timesheets are then not paid. Closing makes the period final in HR3 (`hr3_locked()`): attendance, schedules, leave,
  absences and requests on its dates no longer change, and no new absences are recorded. Payroll officers are told.
- HR can reopen it with a reason until the payroll for those dates is approved. A period whose payroll is already
  approved or released is final without closing.
- Payroll → a period shows whether HR3 closed the cut-off for its dates.

## Leave calendar, blackouts and coverage

- Leave Management → **Leave calendar**: who is off each day (approved solid, pending dashed), holidays and blackout
  dates, and how many of the department are off.
- Leave → Configure → **Blackout dates** (HR): peak dates when planned leave cannot be filed, for everyone or one
  department. Leave types marked "can be filed on blackout dates" (sick, maternity, paternity, bereavement, special
  leave for women by default) still can. A request filed before a blackout was added only warns the approver.
- **Coverage**: on each pending request the approver sees the blackout and the days the department would be short: for
  the planner's areas (Housekeeping, Front Office, F&B) the people scheduled and not on leave against the planner's need;
  for other departments more than `leave_max_off_percent` of the department off.

## The 43 review findings

| # | Finding | Fixed in |
|---|---|---|
| 1, 27–29 | Clock-out refused after the shift; overnight morning; no early clock-in; 8-hour grace | `face-attendance.php` `fa_decide()` (the Face++ `verify.php` was later removed) |
| 2, 3, 30 | Overtime inflated by the break; late never saved; approved timesheets recalculated | `hr3_day_result()`, `hr3_timesheet_sync()` |
| 4, 31 | Timesheet approval without role or scope; 15-day periods | `hr3_timesheet_decide()`, `timesheet.php`, `timesheet15day.php` |
| 5, 32–35 | Absences not deducted; marked before the shift; holidays; open cron; separate sick path | `hr3_detect_absences()`, `absence-management.php`, `hr4.php` |
| 6–16 | Leave days, checks, balance, overlap, cancel, self-approval, years, leave types, late sick leave, timesheet overwrite | `hr3/leave.php`, leave pages, `hr3_leave_timesheet_sync()` |
| 17–21 | Half day, swap, day off, approval checks, open delete | `hr3/shift-requests.php`, `req-shift.php` |
| 22–26 | Schedule checks, random auto-balance, old `autoBalance.php`, no rest days, shift setup | `hr3_schedule_save()`, `shift-auto-balance.php`, migration |
| 36–41 | Claims flow, lock, submit checks, approver saved, manager step, owner checks | `hr3/claims.php`, claim pages, approvals inbox |
| 42–43 | Holiday premiums by name; recurring flag did nothing | `holiday_types.pay_rule`, `holiday.php`, `hr4.php` |

## Security and clean-up (second review, 17 findings)

| # | Finding | Fixed in |
|---|---|---|
| 1, 2, 13 | Timesheet sync API open to anyone, SQL injection, overwrote approved timesheets | Removed (not used): `timesheet_sync_api.php`, `timesheetSync.php`, `timesheetSyncOnline.php`, `api/timesheetApiOnline.php`, `syncOnlineToLocal/`, Settings → Sync To Cloud |
| 3, 17 | SQL built from the address, form or session | Prepared queries in `claims.php`, the calendar endpoints, the shift PDF exports, `assign-shift.php`, `assign-leave.php`, `time.php` |
| 4 | Medical certificates, receipts, clock-in and face photos in public folders | `app/Hr3/files.php` (storage/private/hr), `include/hr3-file.php` (permission check), `public/.htaccess` (old folders answer 404), `php artisan hr3:private-files` (moves old files) |
| 5, 6 | Face++ kiosk without a live check, one call per employee | Removed: `verify.php`, Face++ keys; `clockin.php` and `clock.php` redirect to the Python kiosk; new photos are checked by the local service (`hr3_face_photo_problem()`) |
| 7 | Location could be faked and lasted the whole session | `app/Hr3/TimeCheck/kiosk.php`: registered kiosk devices (Set Office Location → Kiosk devices), optional office network, location valid 15 minutes with a believable accuracy |
| 8 | Employee leave form script declared `leaveSelect` twice | `assign-leave.php` |
| 9 | Leave only for "Regular" contracts | Every active employee (`status IN (1, 2)`) |
| 10 | Attendance and timesheets keyed by account only | `employee_id` on both (backfilled), written by every clock-in path, read by payroll |
| 11 | No schedule = full pay without a warning | Payroll flags them (`HR4_NO_HR3_RECORD`); approval needs a confirmation |
| 12 | Editing a shift changed past days | Times of a worked shift are locked; shifts can be switched off; only HR changes shifts |
| 14 | Database time could differ from Manila | `SET time_zone = '+08:00'` on every main connection |
| 15 | Megabyte pages | Timesheet and attendance lists default to the last 31 days |
| 16 | Slow work on each request | Discord through the notification queue only, heartbeat once a minute, attendance insights cached 10 minutes |
| 17 | Duplicated code and settings | Receipts through `hr3c_add_attachment()` (one copy), `.env` through `app_env()`, no 0777 folders, unused face-api.js models and the Discord bot commands removed |

Kiosk set-up: open Time & Attendance → Configure → Office location and kiosks on the kiosk computer and press **Register this browser as a
kiosk**. From then on clock-in works only on registered kiosks (payroll setting `attendance_kiosk_only`). Optionally
enter the office's public IP address(es) under **Office network**.
