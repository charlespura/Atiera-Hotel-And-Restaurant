# HR3 Atiera Hotel & Restaurant — What to Improve, Explained Simply

This is the complete improvement guide in simple language. **The review is finished. The application repairs below are still to do.** Only this document has been updated.

Think of your project as the hotel's staff notebook. It records who worked, when they worked, who took leave, and who needs money back. You already have those features. The next job is to make sure the right people can use them and the notebook tells the same story on every page.

For each task, read **What is wrong → Why it matters → What to do → Done when**. The code references are there to help you or a teammate find the place to work.

**What the labels mean:**

- **Confirmed:** the problem or limitation is visible in the code.
- **Needs testing:** we must try it in a safe test copy before saying it works or fails.
- **Suggested addition:** something useful you can add after the main repairs.
- **P0 urgent:** do these first, especially access and record-protection problems.
- **P1 before defense:** finish these before presenting the project.
- **P2 optional:** do these when the main work is stable and you have time.
- **Effort:** small ≈ up to one team-day; medium ≈ 1–3; large ≈ 3–7 or more. These are rough estimates, including checking the fix.

**What was checked:** The original review read the README, docs, relevant code, database setup files, deployment file, and existing tests. It passed **91 offline tests** and syntax checks for **252 project PHP files**. Those checks help, but they do not prove every calculation, approval, or live connection works. They were not rerun for this wording-only update. No application code, database, or live service was changed or contacted. No passwords, private keys, or employee records are included here. Code line numbers refer to the reviewed checkout and can move after edits.

## 1. Current project overview and existing strengths

Your project already has the main pieces:

| Existing feature | What it does in simple words | Evidence |
| --- | --- | --- |
| Attendance and face recognition | Records arrival, breaks, and departure; uses Face++ to compare faces | `timeCheck/clockin.php:128,264–335`; `timeCheck/verify.php:55–145,260–315` |
| Shift schedules and requests | Tells employees when to work and lets them ask for changes | `shift/assignShift.php:79–168`; `shift/reqShift.php:197–253` |
| Timesheets and approvals | Adds working hours and lets reviewers approve them | `timesheet/timesheet.php:276–284`; `timesheet/timesheet15day.php:257–312` |
| Leave and balances | Handles time-off requests and remaining leave days | `leave/assignLeave.php:370–471`; `mobileAppApi/mobile_leaveApi.php:943–972` |
| Claims and reimbursements | Records expenses and money to return to employees | `claims/claims.php`; `mobileAppApi/mobile_claimsApi.php:1396–1415,1542–1566` |
| Login and security controls | Checks passwords, supports extra login codes, and expires inactive sessions | `app/Http/Controllers/Auth/LoginController.php:124–258,647–734`; `bootstrap/app.php:11–26` |
| Dashboards and reports | Shows summaries and downloadable records | `timesheet/dashboard.php`; `timesheet/timesheetReport.php` |
| Shared interface and tests | Provides themes, phone navigation, keyboard controls, and existing automated checks | `docs/ui-architecture.md:54–74`; `tests/components.test.cjs`; `tests/ui-navigation.test.cjs` |

There are useful details to keep:

- The database already prevents two schedule rows for the same employee and date (`database/schema/atiera_db.sql:527`).
- Claims already have automatic total calculations in database rules called **triggers** (`database/schema/atiera_db.sql:308–373`). Check that these rules are installed before adding another calculation.
- Mobile leave cancellation already returns approved leave days inside a **transaction**: related changes succeed together or are undone together (`mobileAppApi/mobile_leaveApi.php:943–972`). Reuse that idea for the web version.
- Employee import already handles several connection failures safely (`app/Support/employee_sync.php:3–81`; `tests/employee-sync-offline.php:61–104`).
- Private-folder access rules already exist in `.htaccess:12–14,36–38,51–58`. Check that the deployed server actually follows them.

The current PHP structure can support these repairs. Most work below improves features you already built.

## 2. Confirmed bugs or incomplete workflows

### B01. Check who is using each API

> **Update 2026-11-27:** the integration APIs listed here were removed (every department is now built in this system, see [LOG1 and FIN](log1-fin.md)). What remains open is the mobile app API (`mobileAppApi/`) and `api/timesheetApiOnline.php`.

**Confirmed code gaps · P0 urgent · Effort: large.** Whether an outside person can reach them on the deployed server still needs testing.

- **What is wrong:** An API is a door used by the phone app or another system. Some doors accept a user ID without proving who sent it. Some also put that input directly into database commands.
- **Why it matters:** Writing another person's name on a form must not let someone become that person or read their salary.
- **What to do:** Require a checked login session or login token for every private API. Get the user's identity and role from that proof. Give other systems their own limited access. Use prepared database queries, which keep user input separate from database instructions. Return only the information the caller needs.
- **Done when:** No login means no private data. An employee cannot become a manager by changing `user_id`. Strange input produces a safe error. Mobile login gives valid proof of identity only after all required login steps, including extra verification, finish.
- **Where in code:** `api/employeesApi.php:3–36`; `api/TimeandAttendance.php:37–142`; `mobileAppApi/mobile_timesheetApi.php:19–60`; `mobileAppApi/mobile_profileApi.php:35–56,205–225,265–295`; `mobileAppApi/mobile_auth.php:225–229`.

### B02. Check what each person is allowed to do

**Confirmed · P0 urgent · Effort: large.** Repair the listed routes first, then check similar routes.

- **What is wrong:** Some pages hide buttons but do not check permission when the actual save, approval, or download request arrives. A period approval can update people outside the manager's department.
- **Why it matters:** A hidden button is not a lock. Employees should handle their own records, managers their allowed department, and administrators their assigned duties.
- **What to do:** Add the same permission checks to every read, change, approval, batch action, and export. Check both the person's role and the owner/department of the target record. Refuse access when required department information is missing. Limit role assignment to the agreed authorized people.
- **Done when:** Direct requests cannot bypass the rules. An employee cannot approve timesheets or assign roles. A manager cannot read or change another department's records. Approving a selected group changes only the reviewed, allowed records. Reports follow the same rules as their tables.
- **Where in code:** Accounts: `user/createUser.php:36–41,127–156`, `user/roleType.php:29–89`. Employee/schedule changes: `employee/updateEmployee.php:1–48`, `shift/save_schedule.php:1–177`. Timesheets: `timesheet/timesheet_action.php:9–53`, `timesheet/timesheet.php:143–165`, `timesheet/timesheet15day.php:263–275`, `timesheet/fetch_timesheet_details.php:29–57`. Claims/leave: `claims/claims.php:211–238,337–375,471–506`, `leave/assignLeave.php:424–445`. Reports: `timeAndattendance/attendance_report_pdf.php:4–77`, `timeAndattendance/attendance_anomaly_report_csv.php:1–50`, `timesheet/timesheetReport.php:60–93`.

### B03. Make changes require a proper submitted form

**Confirmed · P0 urgent · Effort: medium.**

- **What is wrong:** Opening some links can approve leave or delete records. The reviewed change handlers also lack checks for a form security token, called a **CSRF token**.
- **Why it matters:** Opening an old link or being sent to a link should not secretly change hotel records.
- **What to do:** Use protected POST requests for changes. POST means an explicit submission, rather than an ordinary page visit. Check a session-bound CSRF token before changing anything. After a successful form, redirect to a normal results page. Still check permissions and the record's current status.
- **Done when:** Visiting a URL alone never approves or deletes anything. A missing or wrong token is refused. Valid forms still work. Refresh or Back does not repeat the change.
- **Where in code:** `leave/assignLeave.php:417–445`; `user/roleType.php:72–89`; `employee/deleteEmployee.php:36–65`.

### B04. Keep secret keys and login codes out of public code and logs

**Confirmed · P0 urgent · Effort: medium.** The review did not test whether any key is still valid or was misused.

- **What is wrong:** Some service keys are written directly in source files. Login verification codes are logged. Some pages display detailed internal errors.
- **Why it matters:** Think of these as spare keys to the hotel. They need private storage. Error messages should help users without showing the contents of the office drawer.
- **What to do:** Move secrets to private server configuration. Have the owner replace exposed keys. Stop logging login codes and tokens. Log safe error details privately; show users a short useful message.
- **Done when:** Source and logs contain no real secret values or login codes. Missing settings show a safe message. Errors do not reveal database commands, keys, or private paths. Replacement keys are never copied into this document.
- **Where in code:** `timeCheck/verify.php:17–18`; `user/createUser.php:24–25`; `app/Http/Controllers/Auth/LoginController.php:43,306–308,348,363–364,404`; `app/Middleware/ensure-active-user.php:3–4`.

### B05. Make extra login verification work honestly in the demo

**Confirmed code behavior · P1 before defense · Effort: medium.** Server and cookie settings need testing.

- **What is wrong:** The app chooses a development shortcut from the requested hostname. In that mode it accepts any nonempty extra login code. Some successful login paths also keep the old session ID.
- **Why it matters:** The defense should show a real code check. A session ID is like a visitor pass; issue a fresh pass after the person proves who they are.
- **What to do:** Choose development settings from trusted server configuration. Turn bypasses off for the security demonstration. Refresh the session ID after login. Check the same required steps across normal, remembered, quick/QR, SSO, and mobile login. Verify secure cookie settings on HTTPS.
- **Done when:** Wrong extra codes fail. Changing the requested hostname cannot turn on a shortcut. Login creates a new session ID. Used recovery/QR codes cannot work again. Logout and account deactivation stop access.
- **Where in code:** `app/Http/Controllers/Auth/LoginController.php:9–13,550–598,657–662`; `app/Support/auth_helpers.php:81–119` (the `hr3/sso-login.php` part no longer applies: the SSO receiver was removed on 2026-11-21).

### B06. Check uploaded files and keep employee documents private

**Confirmed validation gap · P0 urgent · Effort: medium.** Public downloading or execution depends on server settings and needs testing.

- **What is wrong:** Reference-photo upload trusts the filename extension without strong checks that the file is a real allowed image. A profile response exposes a face token. Existing receipts, leave attachments, and clock photos need consistent protection too.
- **Why it matters:** A file named like a picture may contain something else. Employee photos and documents belong in a locked drawer.
- **What to do:** Check actual file type, allowed extension, and size; safely decode/re-save images; use safe filenames. Prevent uploaded files from running as programs. Store private files outside public folders where possible and check permission before downloads. Remove unnecessary face tokens from responses. Write simple consent, retention, and deletion rules.
- **Done when:** Fake images, executable files, and oversized uploads are refused. Valid images/receipts work. Another employee's private files cannot be downloaded. Demo photos can be removed using the documented process without destroying business history.
- **Where in code:** `user/createUser.php:64–74`; `mobileAppApi/mobile_profileApi.php:216`; `.htaccess:12`; `docs/architecture.md:34`; `docs/security.md:138–153`.

### B07. Make the database setup match what the app expects

**Confirmed mismatch in project files · P1 before defense · Effort: medium.** The installed databases were not inspected.

- **What is wrong:** The saved database setup is missing some fields/tables that the code uses, including login details, leave attachments, claim payment details, anomaly scores, and timesheet sync status. QR setup is in a separate file.
- **Why it matters:** It is like a recipe missing ingredients. Your current copy may work while a teammate's fresh installation fails.
- **What to do:** Prepare a complete setup and ordered update files using fake demo data. Include both databases, required lookup values, existing claim-total rules, and the QR setup. Add appropriate rules against duplicate attendance/balances after checking existing data. Protect attendance history when a schedule is cancelled or deleted.
- **Done when:** A teammate builds a fresh test database from the provided files. Main workflows use valid tables/fields. Duplicate submissions do not create duplicate records. Cancelling a schedule with attendance cannot silently erase the attendance.
- **Where in code:** Compare `database/schema/atiera_db.sql:95–103,385–409,594–613,890–908,1048–1071` with `timeAndattendance/anomaly_checker.php:112–117`, `api/claimsApi.php:224–226`, `leave/assignLeave.php:370–382`, `timesheet/timesheet_action.php:51`, and `user/createUser.php:129–135`. QR: `docs/qr_login_schema.sql:4–19`. History deletion: `database/schema/atiera_db.sql:70–74`; `mobileAppApi/mobile_shiftApi.php:417–445`.

### B08. Let employees clock out correctly, including night shifts

**Confirmed · P1 before defense · Effort: medium.**

- **What is wrong:** The clock-out request goes through clock-in time checks first. It can be refused after the shift ends. The app can choose today's shift before yesterday's open night shift. A manual night-shift correction can save the wrong departure date.
- **Why it matters:** Someone working 10 PM to 6 AM should leave on the next date. Their completed shift should not look unfinished or backwards.
- **What to do:** Find an open attendance record first. Apply arrival rules to arrival and departure rules to departure. Use full dates and times, save the corrected next-day date, and prevent duplicate submissions.
- **Done when:** A permitted clock-out after shift end succeeds. A 1 AM departure closes the correct earlier night shift. A 10 PM–6 AM correction saves next-day clock-out. Double-clicking does not create two records.
- **Where in code:** `timeCheck/clockin.php:128`; `timeCheck/verify.php:94–121,239–260`; `timeAndattendance/time.php:812–820,832,847`.

### B09. Make attendance, breaks, leave, and timesheets count time the same way

**Confirmed differences · P1 before defense · Effort: large.** Agree the hotel's counting rules first.

- **What is wrong:** Some places count all time between arrival and departure; another subtracts breaks. Timesheets compare these different numbers. Leave credit assumes eight hours and skips weekends. Opening pages can change approved totals or replace worked time with leave time.
- **Why it matters:** If the agreed rule is nine hours present minus one unpaid break, everyone should see eight worked hours. The same day must not tell different stories on different pages.
- **What to do:** Write down the rules for breaks, leave credit, overtime, lateness, undertime, and rounding. Use one shared calculator. Apply the agreed leave-day rule consistently. If leave counts working days, use the employee's actual roster rather than assuming weekends are days off. Show worked time separately from leave credit. Flag days containing both. Recalculate through a controlled action/job and require review when approved numbers change.
- **Done when:** Normal, late, night, half-day, no-break, long-break, weekend-leave, and unpaid-leave examples agree everywhere. Open shifts are handled clearly. Merely viewing a page never silently changes an approved total. Corrections and leave cancellations update the right records once, with history.
- **Where in code:** `timeCheck/verify.php:296–315`; `timeAndattendance/time.php:815–820,1737–1740`; `timesheet/timesheet.php:55–141,201–245`; `timesheet/timesheet15day.php:39–62`.

### B10. Fix group approval and period reports

**Confirmed · P1 before defense · Effort: small.** Apply B02's permission rules too.

- **What is wrong:** Sending several selected timesheets mixes their IDs into one value. The update has a wrong field name and a wrong parameter count. The PDF groups month-end dates differently from the screen. Some exports reuse the same temporary filenames.
- **Why it matters:** Selecting three employees should update those three allowed records. A screen and its printed report should show the same period and totals. Two users' downloads should stay separate.
- **What to do:** Send each selected ID correctly, fix the update query, and report the real changed-row count. Share one period rule: days 1–15 and days 16–month-end. Use matching field names and private unique temporary export files.
- **Done when:** One or several selected records update correctly; an empty/bad list is refused. February, leap February, 30-day months, and day 31 match across screen, details, and PDF. Simultaneous exports stay separate.
- **Where in code:** `timesheet/timesheet.php:2131–2134`; `timesheet/timesheet_action.php:28–33`; `timesheet/timesheet15day.php:111–119,182,294–312`; `timeAndattendance/attendance_anomaly_report_csv.php:71,94`.

### B11. Make a shift request wait for approval, then apply it once

**Confirmed · P0 urgent · Effort: medium.**

- **What is wrong:** A pending mobile shift request can already change the schedule. Opening the web request page also reapplies old approved requests and can overwrite later edits.
- **Why it matters:** Asking for a day off is not the same as getting permission. Opening a notebook should not rewrite the roster.
- **What to do:** Change the roster only during an authorized move from Pending to Approved. Save approval and roster changes together. Remove the page-load replay. Handle each request type properly and preserve attendance history.
- **Done when:** Sending or rejecting a request leaves the roster unchanged. Approval changes the intended schedule once. Repeating approval or reopening the page does nothing extra. Later manual edits remain intact.
- **Where in code:** `mobileAppApi/mobile_shiftApi.php:336–350,387–390,417–445`; `shift/reqShift.php:197–253,299–316`.

### B12. Check schedule conflicts through every way of saving

**Confirmed inconsistent checks · P1 before defense · Effort: medium.** Agree staffing rules first.

- **What is wrong:** Some save paths check approved leave and others do not. A night shift can overlap the next date's shift. Auto-balance randomly chooses shifts and can replace existing assignments.
- **Why it matters:** One employee cannot be in two places at once or be expected at work during approved leave. A reviewed roster should not disappear unexpectedly.
- **What to do:** Reuse the same leave, employee, overlap, and history checks for web, mobile, request approval, and auto-balance. Preserve existing assignments by default. Show proposed changes before saving; require an explicit choice to replace assignments.
- **Done when:** Every save path refuses the same leave/overnight conflicts. Adjacent shifts that do not overlap work. The saved auto-balance matches its preview and clearly reports any unfilled staffing need.
- **Where in code:** Existing checks: `shift/assignShift.php:129–149,1697`; `mobileAppApi/mobile_addShiftApi.php:512–524`. Other paths: `shift/save_schedule.php:123–134`; `mobileAppApi/mobile_shift_api.php:558–569`; `mobileAppApi/mobile_shiftApi.php:417–462`; `shift/shiftAutoBalance.php:118–152`.

### B13. Make leave days behave like a correct remaining balance

**Confirmed · P1 before defense · Effort: medium.**

- **What is wrong:** Web approval can deduct the same leave again. Cancellation's refund code is disabled. Web/mobile date and balance checks differ. Requests can overlap, and approval does not reliably recheck what balance remains.
- **Why it matters:** If someone has five days and takes two, they should have three. Clicking approval again should still leave three. Cancelling approved leave should return the days once.
- **What to do:** Check valid dates, overlapping Pending/Approved requests, and available days. Decide whether pending requests reserve days. Save status and balance together in a transaction. Deduct only on the first valid approval; return days only on a valid approved cancellation. Keep approved history.
- **Done when:** Approving twice deducts once; cancelling twice refunds once. Cancelling pending leave changes no used days. Reversed dates and overlapping requests fail. Two four-day requests cannot both use a five-day balance. A failed update leaves both status and balance unchanged. Timesheets/absence records agree afterward.
- **Where in code:** `leave/assignLeave.php:424–471,497–501,1252–1274`; `mobileAppApi/mobile_leaveApi.php:329–374,943–972,1031–1033,1081–1091`.

### B14. Make claims follow the same money and approval rules

**Confirmed differences · P1 before defense · Effort: medium.** Installed total-calculation rules still need testing.

- **What is wrong:** The website can submit empty claims, approve a draft, accept unchecked amounts, and edit submitted expenses. Mobile uses stronger rules. Payment checks and updates are separate. Some summaries add different currencies together.
- **Why it matters:** A draft is not ready for approval. A reviewed amount should stay the same. PHP 100 plus USD 100 cannot become one meaningful total of 200.
- **What to do:** Agree one path: draft/Initiated → Submitted → Approved or Rejected; Approved → Paid. Define allowed cancellations and corrections. Require valid positive money amounts and expense dates. Protect status changes from double processing and record the authenticated payer/time/reference. Verify the existing claim-total triggers. Show totals per currency, or use PHP-only demo settings.
- **Done when:** Web/mobile refuse empty, zero, negative, or invalid claims. Submitted/approved/paid items cannot change silently. Repeated payment records one change. Sample expenses 0.10 + 0.20 give 0.30 in details, totals, and reports. Different currencies stay separate and each total explains which statuses it includes.
- **Where in code:** `claims/claims.php:336–349,394–415,482–497`; `mobileAppApi/mobile_claimsApi.php:672,1396–1415,1542–1566,1198–1213`; `api/claimsApi.php:200–228`; `claims/employee_claims_detail.php:205–224`; `database/schema/atiera_db.sql:308–373`.

### B15. Wait until the right time before saying someone is absent or their shift is incomplete

**Confirmed · P1 before defense · Effort: medium.**

- **What is wrong:** Checks can flag a shift before it finishes and skip records that were already checked. Overnight matching can use the wrong date. Anomaly checking reads a fixed live URL instead of necessarily using the current installation's records. Approved leave is already checked and recorded as Excused/Approved Leave, but old records still need updating when facts change.
- **Why it matters:** Someone whose shift starts tonight should not be called absent this morning. A corrected record should stop showing the old problem.
- **What to do:** Use local records and the full scheduled start/end time. Check unfinished shifts only after the agreed cutoff. Respect shifts with no required break. Update or resolve old flags when clock-out, correction, or leave information changes. Keep review history and require review before penalties.
- **Done when:** Future/active shifts are not prematurely flagged. Night shifts and no-break shifts classify correctly. Corrections remove or reclassify the adverse flag, preserving intended excused history. Running the check again creates no duplicates and never mixes local and production records.
- **Where in code:** `timeAndattendance/anomaly_checker.php:11,35–41,62–69`; `timeAndattendance/cronjobAbsence.php:27–34,76–91,107–145,159–175`.

### B16. Make the dashboard explainable and match the records

**Confirmed differences · P1 before defense · Effort: medium.**

- **What is wrong:** Some chart dates disappear when nobody attended. Empty results use a different date window. Some money totals combine currencies. Attendance-health counts use different kinds of records. A department chart lacks manager filtering. Some confidence/productivity numbers are assumptions rather than measured evidence.
- **Why it matters:** If a panel member asks where a number came from, you should be able to count the source records and get the same answer.
- **What to do:** Write a simple definition for every number: who is counted, which dates/statuses/currency, and who may see it. Include zero days. Reuse report filters. Explain local anomaly analysis as rules with formulas and limits; remove unsupported confidence/impact claims. Explain Face++ recognition separately.
- **Done when:** Seven days show seven matching chart labels, including zero days. Reports and cards agree. Health stays between 0% and 100% using matching groups. Managers see their permitted department. Every displayed score has an explainable calculation and sample count.
- **Where in code:** `timesheet/dashboard.php:79–85,99–100,141–160,182–205,619,735–736,762,1001`; `timeAndattendance/time.php:278,526,555`.

### B17. Make scheduled notifications send correctly and lead to the right page

**Confirmed incomplete paths · P1 before defense · Effort: medium.**

- **What is wrong:** The scheduled email task loads a page that requires a logged-in person, so normal unattended execution stops. Email retry tracking can skip people who still need delivery. One Discord sender is empty; other logging/success paths are inconsistent. Some email links point to old pages.
- **Why it matters:** A message is useful only if it reaches the right person once and its link works.
- **What to do:** Keep a reusable sender separate from the protected settings page. Give scheduled jobs their own controlled entry point. Track success/failure separately for each recipient, add safe retries/timeouts, and use one working delivery log. Build links from the configured website address and existing routes.
- **Done when:** Fake-send tests cover failure, partial delivery, retry, rate limits, and success. Successful recipients receive no duplicate on a second/concurrent run; failed recipients can retry. Scheduled tasks run without browser cookies. All message links point to existing allowed pages. Automated tests send no real messages.
- **Where in code:** `settings/cron_email_notifications.php:12–16`; `settings/emailNotification.php:2,64–71,92–97,503–513,573,592`; `settings/cron_send_discord_notifications.php:43–45,137–139`; `settings/process_discord_notifications_cron.php:116–118,136–155`; `settings/send_discord_notification.php:59–61`.

### B18. Handle outside-service failures without misleading the user

**Confirmed limitations · P1 before defense · Effort: medium.** Actual provider availability/accuracy needs testing.

- **What is wrong:** Missing Discord settings can stop schedule saving. Face++ comparison errors can end as “face not recognized,” and matching many employees can take a long time. Firebase fallback lacks clear timeout/error handling.
- **Why it matters:** A broken messenger should not stop you writing the roster. A broken face service should not tell an employee their face is wrong.
- **What to do:** Save authorized schedule work separately from notification delivery and show delivery status. Put time limits on service calls. Distinguish an unmatched face from an unavailable service. Restrict matching to eligible active users and reduce candidates using a controlled employee/kiosk identity. Use safe retries without repeating business changes.
- **Done when:** Fake outages finish within the time limit and show truthful messages. A schedule saves once when notifications are unavailable. Face/provider failure writes no attendance, and inactive users cannot clock. Firebase failure never bypasses login checks. Keep existing good employee-feed failure handling.
- **Where in code:** `shift/save_schedule.php:54–95`; `shift/shiftAutoBalance.php:32–34`; `timeCheck/verify.php:55–87,162–194`; `mobileAppApi/mobile_auth.php:173–181`.

### B19. Decide how employee imports should handle later changes

**Confirmed initial-import limitation · P1 before defense · Effort: medium.** Agree which system owns each field.

- **What is wrong:** Import skips employees already in the database. A later upstream department/status change therefore stays old locally. Several related inserts are not protected together, and one browser's duplicate-request protection does not cover another browser.
- **Why it matters:** Someone transferred to another department may keep appearing under the old manager. An interrupted import can leave only part of the needed data.
- **What to do:** Agree which fields come from HR1 and which belong to HR3. Either safely update owned fields by stable employee ID, or clearly support initial import only with a controlled later-update procedure. Preserve local account/photo links. Use transactions and database rules against duplicates.
- **Done when:** Reimport makes no duplicates. Changed upstream fields follow the agreed rule. Local links remain intact. Interrupted/concurrent imports do not leave partial or conflicting employee information.
- **Where in code:** `employee/syncEmployee.php:43–48,51–172`; `assets/js/employee-sync.js:13`.

## 3. Improvements needed before the capstone defense

### D01. Add tests for the important business rules

**Confirmed coverage gap · P1 before defense · Effort: medium.**

- **What needs improving:** Existing tests are useful, but mostly check interface/navigation behavior, login guards, and import failures.
- **Why it matters:** A working button does not prove the number behind it is correct.
- **What to do:** Keep current tests. Add small sample cases for each repaired calculation, approval, permission, and retry. Use fake service replies and a separate disposable database with fake employees for database checks.
- **Done when:** Each repaired serious bug has a test that would have caught it. One documented command runs offline checks. Database tests cannot accidentally use production. Results clearly show passes, failures, and skipped checks.
- **Evidence:** `package.json:4`; `tests/partial-navigation-README.md:3,34,38`; B08–B15 above.

### D02. Check a release before uploading it

**Confirmed deployment gap · P1 before defense · Effort: medium.**

- **What needs improving:** The deployment file uploads the checked-out project without first running tests or building/checking all required pieces.
- **Why it matters:** A last-minute upload should not break the working demo or copy private files.
- **What to do:** Run tests, PHP syntax checks, dependency checks, and the CSS build before release. Upload a clearly defined package. Keep secrets, private uploads, generated reports, and Git metadata out. Preserve server-owned settings/data. Keep a previous working release and restore instructions.
- **Done when:** Failed checks block upload. A clean test installation has its styles, libraries, and PDF tools. Rollback restores the application without replacing employee data/uploads. Needed folder permissions are documented.
- **Evidence:** `.github/workflows/deploy.yml:12–24`; `README.md:139–158`; `docs/architecture.md:122–130`.

### D03. Write a setup recipe and practice the defense story

**Confirmed documentation gaps · P1 before defense · Effort: medium.**

- **What needs improving:** The guide does not yet give another student every setup/demo/recovery step. The Firebase description also needs to match the actual web-session/mobile-fallback implementation.
- **Why it matters:** A recipe should let another person make the same result. Your explanation should match the software the panel sees.
- **What to do:** Document PHP/database requirements, both database installs, placeholder-only settings, base URL/timezone, HTTPS camera/location needs, libraries, writable folders, jobs, and restore steps. Draw the database and role/integration flows. Agree the HR counting/approval rules. Prepare fake accounts/data for each role and a short timed demonstration with success and safe failure cases.
- **Done when:** A teammate installs the test copy using the guide alone. The demo covers schedule → clock/break/out → anomaly review → approved timesheet/report, leave cancellation/balance, claim approval/payment, and a refused unauthorized action. Explain implemented/unfinished/planned work honestly. A fake-data backup restores the demo.
- **Evidence:** `README.md:119,139–158`; `mobileAppApi/mobile_auth.php:164–188`; `app/Http/Controllers/Config/FirebaseController.php:23`; `settings/emailNotification.php:27–46`; `docs/security.md:40–44`; `bootstrap/app.php:1–29`.

### D04. Give the clock page clear errors and a way to retry

**Confirmed missing failure handling · P1 before defense · Effort: small.**

- **What is wrong:** Failed model loading can leave “Loading models…” forever. Camera failures lack retry. Denied location can repeatedly reload the page.
- **Why it matters:** Employees need to know what happened and what button to press next.
- **What to do:** Show separate loading, permission, connection, verification, and success/failure messages. Offer retry and permission instructions. Announce useful changes to screen readers. Enable submission only when required checks pass; prevent overlapping attempts and clean up camera resources.
- **Done when:** Simulated missing models, denied camera/location, and slow/failed requests all show a helpful recoverable state. Keyboard/screen-reader users can follow it. Retrying never submits duplicate attendance.
- **Evidence:** `timeCheck/clockin.php:124,235–238,253–256,326,381–385`.

### V01. Try the real pages on phones, keyboards, and printed reports

**Needs testing · P1 before defense · Effort: medium.** Responsive/accessibility features already exist; these are checks for remaining problems.

- **What to check:** Small screens, large text/zoom, keyboard use, colors/themes, dialogs, navigation, errors, tables, uploads, and exports.
- **Why it matters:** Every important button must remain reachable and every report must tell the same story as its page.
- **What to do:** Walk the main tasks using fake records at 320/375px, tablet, desktop, both themes, and 200% zoom. Try Tab/Enter/Escape, Back/Forward, expired login, and revisiting pages. Compare PDF/CSV/Excel with matching screen filters and permissions.
- **Done when:** No essential control is cut off. Wide tables scroll; dialogs keep/return keyboard focus; errors have clear labels. Revisits do not duplicate actions or leave cameras running. Reports match the allowed screen records/totals, including empty/month-end cases. Record any untested case as untested.
- **Evidence:** `timeCheck/clockin.php:62,118`; `docs/ui-architecture.md:54–74,123`; `tests/partial-navigation-README.md`.

### V02. Test face/location checks and explain their limits

**Needs testing · P1 before defense · Effort: medium.**

- **What to check:** Correct/wrong faces, lighting, photo/replay attempts, location limits, old location approval, service delays, and inactive users. Browser blink/movement and location checks already exist.
- **Why it matters:** Detecting a blink in the browser does not by itself prove that every submitted picture came from a live person in the hotel.
- **What to do:** Start with fake service replies. Later, with separate authorization, use consenting demo users to measure actual results. Give capture/location approval a short expiry and a one-use server-issued check. Explain that browser location can be supplied or changed by the device. Keep an authorized, logged manual correction fallback.
- **Done when:** Old/repeated submissions fail, failed checks write no attendance, and measured accuracy/limitations are recorded. The defense shows both success and safe failure and avoids claiming stronger protection than was tested.
- **Evidence:** `timeCheck/clockin.php:264–335`; `timeCheck/verify.php:6–9,151–190`; `timeCheck/geoLocation.php:13–14,57`.

### V03. Check that the server's locks and recovery steps work

**Needs testing · P1 before defense · Effort: small.** Existing access rules are present; public exposure is not claimed as proven.

- **What to check:** Private file/folder access, safe uploads, HTTPS/login cookies, error output, job execution, PDF storage, temporary-file cleanup, and backup restore.
- **Why it matters:** A written “keep out” rule helps only if the server follows it.
- **What to do:** Test a separate local deployment with harmless sample files/data. Check private paths are refused without displaying contents. Verify configuration by setting name/presence only. Test restoring fake data. A live provider check needs separate authorization; this review does not perform it.
- **Done when:** Private paths are denied, public assets work, uploads cannot run programs, logs hide secrets, reports stay separate/private, scheduled jobs and storage work, and a fake backup restores. Keep live-service and installed-schema results clearly labelled.
- **Evidence:** `.htaccess:12–14,36–38,51–58`; `docs/architecture.md:122–140`.

## 4. Useful additional features within the current project scope

### A01. Show who changed a record and why

**Suggested addition · P2 optional · Effort: medium.** Required history for the main repairs should be included in those repairs.

- **What to improve:** Extend existing manual corrections and audit logs. An audit log is a change-history notebook. You can later add an employee request for a missed-punch correction if users need it.
- **Why it matters:** If hours or leave days change, you can answer who changed them, what changed, and why.
- **What to do:** Record the original value, new value, reason, actor, reviewer, and time. Keep permissions on the history. Exclude secrets and unnecessary face information.
- **Done when:** Approved corrections show their history and trigger the right review/calculation once. Rejected requests change no attendance. Authorized people can inspect history without exposing private information.
- **Evidence:** Manual changes: `timeAndattendance/time.php:804–847`. Existing audit table: `database/schema/atiera_db.sql:928–939`. Approvals: `timesheet/timesheet_action.php:51–53`; `leave/assignLeave.php:439–455`.

### A02. Add a simple “ready for demo?” check to system health

**Suggested addition · P2 optional · Effort: small.** System health already exists.

- **What to improve:** Extend the existing health page or produce a small read-only checklist/report for mismatched records and missing setup pieces.
- **Why it matters:** It is easier to fix a missing setting or unfinished shift before the panel arrives.
- **What to do:** Check required setting names/schema, last job/import result, open shifts, attendance/leave collisions, unmatched timesheets, inconsistent balances, and claim-total mismatches. Link to existing review pages. Do not change records or contact providers automatically.
- **Done when:** Fake inconsistent records are found; healthy examples pass. Results respect permissions and hide private details. “Service not checked” stays different from “service available.”
- **Evidence:** `settings/system_health.php`; `docs/features.md:359–369`; B07, B09, B15 above.

## 5. Optional future enhancements

### F01. Allow several breaks in one shift if the hotel needs them

**Future enhancement · P2 optional · Effort: large.** Current single-break tracking already exists.

- **Possible improvement:** Record several separate breaks instead of one pair of break times.
- **Why it matters:** Some future hotel schedules may need a meal break and other breaks recorded separately.
- **What to do:** Confirm the actual need first. Later add separate break records, decide paid/unpaid rules, and use the shared time calculator. Preserve old records.
- **Done when:** Several breaks, an unfinished break, and a night-shift break calculate correctly. Overlapping breaks are refused. Old records/reports still work.
- **Evidence:** `database/schema/atiera_db.sql:54–69` stores one `break_in`/`break_out` pair.

### F02. Keep next year's leave balance separate from this year's

**Future enhancement · P2 optional · Effort: medium.** Leave balance management already exists.

- **Possible improvement:** Add explicit leave years/periods and approved carryover rules.
- **Why it matters:** Giving next year's days should not erase the story of this year's leave.
- **What to do:** For the defense, explain the supported current-year/manual-reset policy. Later store balances by employee, leave type, and period, using only the hotel's agreed allocation/carryover rules.
- **Done when:** Two years' balances remain separate. Repeating a year-end allocation does not give days twice. Old approvals still match their period, and opening a page never resets a balance.
- **Evidence:** `database/schema/atiera_db.sql:484–497,633–639` has balances and annual type limits but no balance-period field.

## 6. A prioritized implementation checklist

Work through one small example at a time: **reproduce it with fake data → fix it → check it → mark it done**. Large tasks can be split by endpoint or workflow. Keep optional additions until after the main repairs.

These boxes are intentionally unchecked because the application repairs have not been implemented in this review.

- [ ] **First, secure access:** B01–B03. Check identity, permission, record ownership, department, and protected form submission.
- [ ] **Protect private information:** B04 and B06. Remove exposed secrets/codes and secure uploads/downloads.
- [ ] **Stop wrong or repeated changes:** B02, B11, B13. Scope approvals and make each approval/refund count once.
- [ ] **Prepare a complete test installation:** B07 and D03. Match the database setup to the code and use fake records.
- [ ] **Fix time and report numbers:** B08–B10. Check arrival/departure, night shifts, breaks, leave credit, approved totals, and exports.
- [ ] **Make scheduling and claims consistent:** B12, B14. Check conflicts, approval states, money, currencies, and repeated payment.
- [ ] **Update flags and summaries correctly:** B15–B16. Clear/reclassify old problems and match dashboard numbers to reports.
- [ ] **Finish login, jobs, and connections:** B05, B17–B19. Verify real login steps, safe failures/retries, notification links, and import policy.
- [ ] **Prepare the release and presentation:** D01–D04. Add focused tests, guard deployment, write the setup/demo recipe, and improve clock-page errors.
- [ ] **Record real test results:** V01–V03. Try actual layouts, report parity, recognition/location limits, server settings, and fake-data recovery.
- [ ] **Then consider extras:** A01–A02 and F01–F02, only when time and real requirements support them.

**The five most valuable tasks to do first:**

1. **Put working locks on every private door.** Check who the user is and whether that user may read, change, approve, or download that record. **Done when:** changing an ID or sending a direct request cannot bypass permission. See B01–B03.
2. **Lock away private keys and employee files.** Remove keys/login codes from source and logs, replace exposed keys through the owner, and protect uploads/downloads. **Done when:** harmless invalid files are refused and private information stays private. See B04 and B06.
3. **Make one approval count once.** A request must wait for approval; repeated approval must not repeat the change. **Done when:** double approval, refresh, and page reopening cannot deduct leave twice or rewrite a roster. See B02, B11, B13.
4. **Write a complete setup recipe.** Provide the right database structure, fake data, and steps to rebuild the project. **Done when:** a teammate installs a fresh test copy using the guide alone. See B07 and D03.
5. **Make every time page give the same answer.** Use one agreed rule for day/night shifts, breaks, leave, and reports. **Done when:** sample calculations match everywhere and approved totals stay trustworthy. See B08–B10 and D01.
