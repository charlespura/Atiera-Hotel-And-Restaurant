# HR3 processes (Workforce: time, schedules, leave, claims)

HR3 now works like the other departments: each process has one set of rules in `app/Support/`, every page and
channel (kiosk, approvals inbox, ATIERAbot, planner) calls the same rules, and tests check them.

| Rules | File | Used by |
|---|---|---|
| Clock, timesheets, absences, schedules | `app/Support/hr3_time.php` | `timeCheck/verifyPython.php` (via `face_attendance.php`), `timesheet/*`, `timeAndattendance/*`, `shift/save_schedule.php`, `shift/shiftAutoBalance.php`, `staffing/planner.php` |
| Leave | `app/Support/hr3_leave.php` | `leave/assignLeave.php`, `leave/leaveBalance.php`, `timeAndattendance/absenceManagement.php` |
| Shift requests | `app/Support/hr3_shift_requests.php` | `shift/reqShift.php` |
| Claims | `app/Support/hr3_claims.php` | `claims/claims.php`, `claims/viewAssignClaim.php` |

Install: import `database/migrations/20261216_hr3_process_fixes.sql` and `20261217_hr3_security_cleanup.sql` (both safe
to import twice), then run `php tools/hr3_private_files.php --apply` once and restart the Python face service. Tests:
`npm test` (`tests/hr3-processes.test.cjs`) and, on a copy of the database,
`LOCAL_DB_NAME=<copy> HR3_OPERATIONS_DB_TEST=1 php tests/hr3-processes-database.php`.

## Settings

All in **Payroll → Contributions and settings** (`payroll_settings`):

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

The kiosk is `timeCheck/clockinPython.php` (local Python face service, no outside company). Its rule is `fa_decide()`:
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

`timeAndattendance/cronjobAbsence.php` (cron from the command line, or the button for attendance approvers):
a scheduled shift that has **ended** with no clock-in. Whole-day leave or official business covers it; a holiday is
recorded but excused; half-day leave leaves half a day. Leave approved later (sick leave on return) excuses it.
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
year's proclamation. Payroll (`app/Support/hr4.php`) uses the pay rules, the rest-day premium, unexcused absences,
unpaid leave by its work days and the SIL conversion.

## The 43 review findings

| # | Finding | Fixed in |
|---|---|---|
| 1, 27–29 | Clock-out refused after the shift; overnight morning; no early clock-in; 8-hour grace | `face_attendance.php` `fa_decide()` (the Face++ `verify.php` was later removed) |
| 2, 3, 30 | Overtime inflated by the break; late never saved; approved timesheets recalculated | `hr3_day_result()`, `hr3_timesheet_sync()` |
| 4, 31 | Timesheet approval without role or scope; 15-day periods | `hr3_timesheet_decide()`, `timesheet_action.php`, `timesheet15day.php` |
| 5, 32–35 | Absences not deducted; marked before the shift; holidays; open cron; separate sick path | `hr3_detect_absences()`, `absenceManagement.php`, `hr4.php` |
| 6–16 | Leave days, checks, balance, overlap, cancel, self-approval, years, leave types, late sick leave, timesheet overwrite | `hr3_leave.php`, leave pages, `hr3_leave_timesheet_sync()` |
| 17–21 | Half day, swap, day off, approval checks, open delete | `hr3_shift_requests.php`, `reqShift.php` |
| 22–26 | Schedule checks, random auto-balance, old `autoBalance.php`, no rest days, shift setup | `hr3_schedule_save()`, `shiftAutoBalance.php`, migration |
| 36–41 | Claims flow, lock, submit checks, approver saved, manager step, owner checks | `hr3_claims.php`, claim pages, approvals inbox |
| 42–43 | Holiday premiums by name; recurring flag did nothing | `holiday_types.pay_rule`, `holiday.php`, `hr4.php` |

## Security and clean-up (second review, 17 findings)

| # | Finding | Fixed in |
|---|---|---|
| 1, 2, 13 | Timesheet sync API open to anyone, SQL injection, overwrote approved timesheets | Removed (not used): `timesheet_sync_api.php`, `timesheetSync.php`, `timesheetSyncOnline.php`, `api/timesheetApiOnline.php`, `syncOnlineToLocal/`, Settings → Sync To Cloud |
| 3, 17 | SQL built from the address, form or session | Prepared queries in `claims.php`, the calendar endpoints, the shift PDF exports, `assignShift.php`, `assignLeave.php`, `time.php` |
| 4 | Medical certificates, receipts, clock-in and face photos in public folders | `app/Support/hr3_files.php` (storage/private/hr), `include/hr3File.php` (permission check), `public/.htaccess` (old folders answer 404), `tools/hr3_private_files.php` (moves old files) |
| 5, 6 | Face++ kiosk without a live check, one call per employee | Removed: `verify.php`, Face++ keys; `clockin.php` and `clock.php` redirect to the Python kiosk; new photos are checked by the local service (`hr3_face_photo_problem()`) |
| 7 | Location could be faked and lasted the whole session | `app/Support/kiosk.php`: registered kiosk devices (Set Office Location → Kiosk devices), optional office network, location valid 15 minutes with a believable accuracy |
| 8 | Employee leave form script declared `leaveSelect` twice | `assignLeave.php` |
| 9 | Leave only for "Regular" contracts | Every active employee (`status IN (1, 2)`) |
| 10 | Attendance and timesheets keyed by account only | `employee_id` on both (backfilled), written by every clock-in path, read by payroll |
| 11 | No schedule = full pay without a warning | Payroll flags them (`HR4_NO_HR3_RECORD`); approval needs a confirmation |
| 12 | Editing a shift changed past days | Times of a worked shift are locked; shifts can be switched off; only HR changes shifts |
| 14 | Database time could differ from Manila | `SET time_zone = '+08:00'` on every main connection |
| 15 | Megabyte pages | Timesheet and attendance lists default to the last 31 days |
| 16 | Slow work on each request | Discord through the notification queue only, heartbeat once a minute, attendance insights cached 10 minutes |
| 17 | Duplicated code and settings | Receipts through `hr3c_add_attachment()` (one copy), `.env` through `hr3_env()`, no 0777 folders, unused face-api.js models and the Discord bot commands removed |

Kiosk set-up: open Time & Attendance → Set Office Location on the kiosk computer and press **Register this browser as a
kiosk**. From then on clock-in works only on registered kiosks (payroll setting `attendance_kiosk_only`). Optionally
enter the office's public IP address(es) under **Office network**.
