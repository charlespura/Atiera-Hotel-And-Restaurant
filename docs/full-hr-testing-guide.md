# Full HR: Install and Test Guide

How to install the HR1, HR2 and HR4 modules on top of HR3, and how to test each one yourself.
The design behind them is in [full-hr-roadmap.md](full-hr-roadmap.md).

---

## 1. Install

On this Mac, all of this is **already done**. Repeat it on another computer or server.

1. **Back up the database**: `atiera_db` (every department is in this one database, see [database.md](database.md)).
2. **Import the tables:** [database/migrations/20261120_full_hr_modules.sql](../database/migrations/20261120_full_hr_modules.sql).
   - phpMyAdmin: click **atiera_db** first, then open **Import**, choose the file and click **Go**.
   - Terminal: `mysql -u root atiera_db < database/migrations/20261120_full_hr_modules.sql`
   - It creates 39 tables, 7 roles and 65 permissions.
   - Existing **Admin** accounts also get **Super Admin**.
   - It's safe to run more than once.
   - Then import [database/migrations/20261121_overtime_requests.sql](../database/migrations/20261121_overtime_requests.sql) for HR3 overtime requests, and [database/migrations/20261121_self_service_upgrades.sql](../database/migrations/20261121_self_service_upgrades.sql) for documents, announcements, official business, half-day leave, the 13th-month run and applicant password reset.
   - For performance appraisals (regular employees) import [database/migrations/20261124_performance_appraisals.sql](../database/migrations/20261124_performance_appraisals.sql).
   - For the Administrative department import [database/migrations/20261121_administrative_module.sql](../database/migrations/20261121_administrative_module.sql), and for its demo data [database/seeds/20261121_administrative_seed.sql](../database/seeds/20261121_administrative_seed.sql) (remove it with `20261121_administrative_seed_remove.sql`, before the main demo remove file).
   - Run `php tools/encrypt-sensitive-data.php --init` once (with XAMPP: `/Applications/XAMPP/xamppfiles/bin/php tools/encrypt-sensitive-data.php --init`). It adds `HR_DATA_KEY` to `.env` and encrypts stored government ID and bank numbers. Back up that key: without it the numbers cannot be read.
   - **Already imported an earlier copy?** Also import [database/migrations/20261121_rbac_access_fixes.sql](../database/migrations/20261121_rbac_access_fixes.sql). It removes the employee directory from the Recruiter and Training Officer roles. A fresh import of the first file already includes this.
3. **(Optional) Import the demo data:** [database/seeds/20261120_full_hr_seed.sql](../database/seeds/20261120_full_hr_seed.sql). It adds one account per role plus sample data.
4. **Make the private upload folder writable** by the web server. Resumes and IDs are stored here, never under `public/`.
   - XAMPP on Mac: `chmod -R 777 storage/private`
   - Linux server: `chown -R www-data storage/private`
5. **Server only:**
   - Requires MariaDB 10.4 or newer.
   - Set `MAIL_HOST`, `MAIL_USERNAME` and `MAIL_PASSWORD` in `.env` so emails are sent. On `localhost`, links are shown on screen instead, marked **Local dev mode**.
   - Add a daily cron job: `php tools/cron/hr1-retention.php`. It deletes applications rejected more than a year ago, as promised in the applicant consent text.

To remove the demo data later: [database/seeds/20261120_full_hr_seed_remove.sql](../database/seeds/20261120_full_hr_seed_remove.sql). To reset, run the remove file, then the demo file again.

---

## 2. Demo accounts

Sign in at `http://localhost/AtieraHotelAndRestaurant/`. Every staff password is **`Demo@12345`**.

> Use a separate browser profile or private window per account, or sign out between accounts. The careers portal has its own separate login.

| Username | Role | Department | Try this |
| --- | --- | --- | --- |
| `demo.admin` | Admin (HR head) | Human Resources | Approve requisitions, offers, payroll, probation; view analytics |
| `demo.manager` | Manager | Kitchen | Request headcount, interview, approve offers, probation reviews |
| `demo.recruiter` | Recruiter | Human Resources | Job postings, pipeline, offers, verify documents, **Hire** |
| `demo.interviewer` | Interviewer | Kitchen | Score interviews assigned to them (sees nothing else) |
| `demo.employee` | Employee (probation) | Kitchen | Self-Service, courses, recognition, resignation |
| `demo.trainer` | Training Officer | Human Resources | Courses, quizzes, training sessions, competencies, succession |
| `demo.hr3admin` | HR3 Admin | Human Resources | Sign the HR3 clearance |
| `demo.payroll` | Payroll Officer | Finance | Compute payroll, salary adjustments, government IDs |
| `demo.finance` | Finance (cashier) | Finance | Release payroll, claims, final pay and supplier payments in FIN → Payments; collections; Finance clearance |
| `demo.adminofficer` | Administrative Officer | Administration | Facilities, documents and records, legal, visitors (from `database/seeds/20261121_administrative_seed.sql`) |
| `demo.procurement` | Procurement Officer | Logistics | Suppliers, quotations, purchase orders (from `database/seeds/20261127_log1_fin_seed.sql`) |
| `demo.inventory` | Inventory Officer | Logistics | Receive deliveries, issue storeroom requests, counts, assets, work orders, Logistics clearance |
| `demo.accountant` | Accountant | Finance | Budget check, supplier bills, invoices, manual journal entries |
| `demo.finmanager` | Finance Manager | Finance | Approve payments, POs from ₱50,000, journal entries and over-budget spending; set budgets |
| `demo.frontdesk` | Front Desk Officer | Front Office | Reservations, check-in and check-out, folios, night audit (from `database/seeds/20261128_core_log2_seed.sql`) |
| `demo.housekeeping` / `demo.attendant` | Housekeeping Supervisor / Room Attendant | Housekeeping | Plan and inspect cleaning / clean assigned rooms |
| `demo.restaurant` / `demo.server` / `demo.cook` | Restaurant Supervisor / Server / Kitchen Staff | Food & Beverage | POS with voids and discounts / POS and tables / kitchen display |
| `demo.banquet` | Banquet Coordinator | Food & Beverage | Banquets and events, hall booking, deposits |
| `demo.dispatcher` / `demo.driver` | Fleet Dispatcher / Driver | Logistics | Vehicles, dispatch, fuel and costs / own trips |
| `demo.gm` | General Manager | Executive Office | GM dashboard, view-only access to every department (from `database/seeds/20261214_operations_seed.php`) |
| `applicant@demo.atiera.test` | Careers applicant | — | Apply at `http://localhost/AtieraHotelAndRestaurant/careers/` (password `Demo@12345`) |

Your own Admin account is also **Super Admin**. It's the only account that can edit the permission matrix.

---

## 3. Test scenarios

Expected results are for a fresh demo import. Each step names the account to use.

### A. Hiring: job posting to employee in HR3 (HR1 → HR3)

1. **demo.manager** → *Recruitment → Requisitions* → request 1 **Kitchen Steward**. Status: Pending.
2. **demo.manager** tries to approve it. Not possible: the manager has no approve right.
   **demo.admin** approves it.
3. **demo.recruiter** → *Recruitment → Job postings*. The demo **Commis Cook** posting is already Published. You can also create a posting from the request you just approved.
4. **Careers portal** (`/careers/`, a private window) → **Create an applicant account**.
   - The verify link appears on screen (Local dev mode). Open it.
   - Apply for **Commis Cook** with a PDF resume. Answering **No** to a Yes/No question flags a knock-out.
   - You receive a reference such as `APP-2026-00001`.
5. **demo.recruiter** → *Applicants → Pipeline* → open the applicant → **Move stage** to Shortlisted.
6. **demo.recruiter** → **Schedule an interview** with the panel **Ivan Interviewer** and **Marco Manager**. The applicant sees the interview on the careers portal.
7. **demo.interviewer** → *Applicants → Interviews* → submit a scorecard.
   - The pipeline shows only this one applicant.
   - Opening any other application by URL gives **403**.
8. **demo.recruiter** → **Prepare an offer**. The recruiter can't approve it.
9. **demo.manager** (or demo.admin) → *Applicants → Offers* → **Approve and send**.
10. **Careers portal** → *My applications* → **Accept offer** → upload some requirements. A non-PDF renamed to `.pdf` is refused.
11. **demo.recruiter** → *Onboarding → Requirements* → **Verify** the uploaded files and **Waive** the rest. The **Hire** button enables only after this.
12. **demo.recruiter** → **Hire applicant**. In one step this creates:
    - the employee code and record in HR3's **Employee** list
    - a staff login with the Employee role and a set-password link
    - HR3 leave balances and government IDs from the requirements
    - the 201-file documents
    - 10 onboarding tasks, month-3 and month-5 probation reviews, and mandatory course enrollment
13. Open the set-password link, set a password, then sign in as the new hire. Their Self-Service and HR3 pages work.
14. **demo.hr3admin** or **demo.admin**: the onboarding tasks link to HR3 pages. "Assign first shift" opens Shift & Schedule.

### B. Probation and regularization (HR1 + HR3 data)

1. **demo.manager** → *Probation Reviews* → *All* → open Ella's **month 5** review.
   - HR3 attendance is shown: days present, late minutes, anomalies, leave.
   - Rate her, choose **Regularize** and submit.
2. **demo.manager** can't approve their own review.
3. **demo.admin** → **Approve and regularize**. Ella's contract becomes **Regular**, and a job-history entry is added.

### B2. Performance appraisals for regular employees (HR1 + HR3 data)

1. **demo.admin** → *Performance* → **Open a new cycle** (e.g. "2026 Annual Appraisal"). Every active **regular** employee gets an appraisal; probationary ones (Ella) are left out because they have probation reviews.
2. **demo.manager** → *Performance* → *Needs goals* → open **Ivan Interviewer** → **Load standard hotel KPIs** (or add your own). Weights must add up to exactly 100% before **Send to employee for self-review** works.
3. **demo.manager** opens their own appraisal: they can't set their own goals (403). Only someone above them (demo.admin) can.
4. **demo.interviewer** → *Self-Service → My appraisal* → rate each goal 1–5, add comments, send.
5. **demo.manager** → *To rate* → rate each goal, fill in strengths, areas to improve and a recommendation. The score is the weighted average (e.g. 4.30 = Exceeds expectations). HR3 attendance for the period is attached.
6. **demo.manager** can't approve their own rating (403). **demo.admin** → *For HR approval* → **Approve** (or **Return** with a note). A *Merit increase* or *Promotion* recommendation links to Compensation.
7. **demo.interviewer** reads the result and clicks **I have read my appraisal**. The list shows *Acknowledged*.

### C. Learning and onboarding integration (HR2)

1. **demo.employee** → *Learning (LMS)* → *Food Safety Basics* → take the quiz.
   - Wrong answers fail (70% is needed).
   - The right answers are 2nd, 2nd, 1st.
2. Passing issues certificate `CERT-2026-00001` (*My learning → certificate → Print*).
3. Her onboarding task **"Complete mandatory training courses"** completes automatically.

### D. Training vs HR3 shifts (HR2 + HR3)

1. **demo.trainer** → *Training* → new session on **Nov 7, 2026, 23:00–23:45**.
2. Add **Ella** as a participant. She is flagged **Conflict: Night (Demo) 22:00–06:00**, read from the HR3 schedule.
3. Mark attendance → **Present**. Ella can then rate the session in *My learning*.

### E. Payroll from HR3 data (HR3 → HR4 → Finance)

The demo includes approved HR3 data for Nov 1–15, 2026 for Ella: a timesheet with 4 h OT, 25 min late and 1 h undertime, a night shift, a holiday shift on Nov 1, and 1 unpaid leave day.

1. **demo.payroll** → *Payroll* → new period **Nov 1–15, 2026** → **Compute payroll from HR3**.
2. Open Ella's payslip. The expected numbers are in the table below.
3. **demo.payroll** can't approve their own computation.
   **demo.admin** → **Approve**.
4. **demo.payroll** can't release it.
   **demo.finance** → **Release payroll**.
5. **demo.employee** → *Self-Service → My payslips* now shows the payslip. Unreleased or other people's payslips give 403.

Expected payslip for Ella:

| Item | Amount | From |
| --- | --- | --- |
| Basic pay | ₱8,250.00 | ₱16,500 ÷ 2 |
| Overtime | ₱468.75 | 4 h × ₱93.75 × 1.25 |
| Night differential | ₱75.00 | 8 h between 10 PM and 6 AM × 10% |
| Holiday premium | ₱225.00 | 8 h on Nov 1 (special non-working day) × 30% |
| Less: late and undertime | −₱132.81 | 25 min + 1 h |
| Less: unpaid leave | −₱750.00 | 1 day |
| **Gross pay** | **₱8,135.94** | |
| SSS | ₱412.50 | |
| PhilHealth | ₱206.25 | |
| Pag-IBIG | ₱100.00 | |
| Withholding tax | ₱0 | |
| **Net pay** | **₱7,417.19** | |

Rates are editable in *Payroll → Rates and tax table* (demo.admin). They're 2025 values: verify before real use.

### F. Benefits and compensation flow into payroll (HR4)

1. **demo.employee** → *Self-Service → My benefits* → request the **Core HMO Plan**.
   **demo.admin** → *Benefits* → **Approve**.
2. **demo.payroll** → *Compensation → Salary adjustments* → propose ₱18,000 for Ella.
   **demo.admin** approves. Payroll can't approve its own proposal.
3. **demo.payroll** → compute a **Nov 16–30** period. Ella's payslip shows:
   - basic pay ₱9,000
   - HMO deduction −₱250
   - net pay ₱7,975.00

### G. Self-Service profile change (HR2)

**demo.employee** → *Self-Service → Profile requests* → change mobile number. **demo.manager** approves, and the employee record updates.

### H. Separation: the end of employment (HR4 → HR3)

1. Sign in as an employee, for example the new hire from scenario A → *Self-Service → Resignation* → file it.
2. **demo.admin** → *Separation* → **Approve and start clearance**. Five items are created.
3. Each area signs its own item:

   | Area | Signed by |
   | --- | --- |
   | Department | **demo.manager** |
   | HR3 | **demo.hr3admin** |
   | IT | **demo.admin** |
   | Payroll | **demo.payroll** |
   | Finance | **demo.finance** |

   - Another area's item can't be signed: you get **403**.
   - HR3 refuses to clear while the person has pending leave, unapproved timesheets or unpaid claims.
4. **demo.admin** → **Complete separation**. This:
   - computes final pay (unpaid salary, unused leave, pro-rated 13th month)
   - sets the employee to **Terminated**
   - deactivates their login
   - removes future shifts
   - provides a printable **Certificate of Employment**
5. That employee's login is refused from now on, so HR3 clock-in is blocked too.

### J. Overtime requests (HR3 → HR4)

1. **demo.employee** → *HR3 · Operations → Overtime* (or **File overtime** on the Self-Service home) → file tomorrow 6:00 PM to 9:00 PM with a reason. Result: Pending, 3 h. demo.manager, demo.hr3admin and the admins get a bell notification.
2. File 8:00 PM to 10:00 PM on the same day. Refused: it overlaps the first request.
3. File a date more than 7 days ago. Refused. A past date within 7 days is accepted and marked **Filed late**.
4. **demo.recruiter** has no Overtime approvals. Posting an approval directly gives **403**.
5. **demo.manager** → *Overtime* → the request shows the scheduled shift and the clock-in/out for that day. **Reject** without a note is refused. **Approve** works, and Ella's notification opens the Overtime page.
6. **demo.manager** files their own overtime. It does not appear in their approval list, and approving it directly is refused.
7. Payroll: with the payroll setting *Pay only approved overtime requests* = 1 (default), computing a period pays only overtime covered by approved requests. The compute message reports any unapproved hours. Set it to 0 on *Payroll → Rates and tax table* to pay all timesheet overtime as before.
8. After a payroll period is **Approved**, overtime for its dates can no longer be filed, approved or rejected.

### K. Half-day leave (HR3)

1. **demo.employee** → *Leave Management* → request Vacation Leave, Duration **Half day: afternoon**. Result: one date, **0.5 (PM)**, Pending.
2. **demo.manager** approves it. Ella's used Vacation Leave goes up by exactly **0.5**.
3. Payroll does not deduct undertime for the half day on leave (up to half a working day), and unpaid half-day leave deducts 0.5 day.

### L. Official business (HR3)

1. **demo.employee** → *Overtime & OB → Official business* → tomorrow, **Whole day**, where and why. It uses Ella's scheduled shift (or 8:00–17:00 with a 1-hour break when none): 8 h.
2. A second request overlapping it is refused. **demo.recruiter** approving it gets **403**.
3. **demo.manager** approves it. An approved whole-day OB is not recorded as an absence by the absence job, and payroll excuses late/undertime on that date up to the OB hours.

### M. Document requests (HR2 Self-Service)

1. **demo.employee** → *Self-Service → Documents* → request a **Certificate of Employment** (tick *Show my monthly salary*) and a **BIR Form 2316** for last year.
2. **demo.hr3admin** → same page → **Issue** the COE; for the 2316 choose the signed PDF and **Upload and issue**.
3. Ella gets two notifications. *View / print* shows the COE with a verification code; *Download* opens the 2316 PDF. Another employee opening either link gets **403**.
4. Open `/verify/document.php` (no login), enter the code: **Valid document**. A wrong code: **Not found**.
5. HR cannot issue their own document request: another HR person must.

### N. Announcements and policies (HR2)

1. **demo.hr3admin** → *Announcements* → post a **Policy** for **Everyone** with *Employees must click "I have read this"*. Everyone with a staff login is notified.
2. **demo.manager** posts a memo. It always goes to the Kitchen department only.
3. **demo.employee** sees both; the Self-Service home says 1 policy needs acknowledgment. Click **I have read and understood this**.
4. **demo.hr3admin** → *Who read it*: 1 of N acknowledged. **demo.payroll** (Finance) does not see the Kitchen memo. **demo.employee** cannot post (403).

### O. 13th-month pay (HR4)

1. **demo.payroll** → *Payroll → 13th-month pay* → year 2026, pay date Dec 15 → **Create 13th-month run** → **Compute 13th-month pay**.
2. Each payslip is 1/12 of basic pay earned in 2026: released payslips plus the monthly salary for half-months without released payroll, minus unpaid leave. Ella (hired Sep 1, ₱16,500): 8 half-months = ₱66,000 minus 1 unpaid leave day ₱750 → **₱5,437.50**. Full-year employees get one month's salary.
3. No SSS, PhilHealth, Pag-IBIG or tax is deducted (tax-exempt up to ₱90,000). A second run for the same year is refused.
4. An approved 13th-month run does not lock overtime or OB for the year (only regular payroll does). Final pay subtracts any 13th-month pay already released that year.

### P. Applicant forgot password and encryption

1. Careers sign-in → **Forgot password?** → applicant@demo.atiera.test → the reset link (shown on screen in local dev mode) → new password → signed in. The link works once and for 1 hour. An unknown email shows the same message.
2. Encryption: in phpMyAdmin, `employee_government_ids.sss_no` starts with `enc:v1:`. The *Government IDs* page still shows the masked number to the employee and the full number to payroll.

### Q. Administrative department (ADM)

1. **Facilities:** **demo.employee** books the Training Room at a time that overlaps the demo booking: allowed (it is only Pending). Booking the Board Room for 20 people: refused (holds 12). **demo.adminofficer** approves the demo booking, then tries to approve Ella's: refused because it clashes. Ella books that slot again: refused. The officer's own bookings are approved at once.
2. **Documents and records:** **demo.adminofficer** uploads three PDFs: *All staff*, *Department only* (Kitchen) and *Restricted*. **demo.employee** sees only the All staff one, **demo.manager** (Kitchen) also the Kitchen one, the officer all three. Opening a document you cannot see gives 403. Upload a new version: v2. *Dispose* is refused until the retention period has ended; after that it deletes the files and keeps the register entry.
3. **Legal:** the officer sees the four demo items with *Expired* / *Expires in N days* / *Deadline in N days*. **demo.manager** sees only Kitchen items; **demo.employee** gets 403. Add a note, close, add a permit.
4. **Visitors:** **demo.manager** sees *Jose Supplier* under My visitors. The officer checks him in (badge, type of ID): Marco gets *Your visitor has arrived*; then check out. **demo.employee** pre-registers her own visitor (she cannot choose another host) and cannot check anyone in (403). Walk-ins check in at once.
5. **HR1 link:** **demo.recruiter** schedules an **on-site** interview: the applicant appears on the visitors board with the first panel member as host. Cancelling the interview cancels the visit; online interviews add no visitor.

### I. RBAC checks

| Try | Expected |
| --- | --- |
| **demo.employee** opens `/hr1/applicants/pipeline.php` | 403 |
| **demo.manager** opens `/hr1/recruitment/postings.php` | 403 |
| **demo.admin** → *Roles & Permissions → User roles* → give **demo.employee** the **Interviewer** role | Ella's sidebar gains **Applicants** on her next click |
| **demo.admin** tries to grant **Admin** | Refused: only a Super Admin can |
| **demo.admin** tries to edit the matrix | Refused (needs Super Admin). Your own admin account can. |
| Global search for "payroll" | Shows payroll pages to demo.payroll and nothing to demo.employee |
| **demo.employee** opens `/shared/employee/employee.php`, `/hr3/leave/employee-leave-balance.php`, `/hr3/time-attendance/absence-management.php` or `/shared/user/user-log.php` | 403 (old HR3 pages are now behind the page access gate) |
| **demo.payroll** opens `/shared/employee/addemployee.php` | 403 (adding or editing employees needs `employee.edit` with all scope: HR admins only) |
| **demo.manager** opens `/shared/employee/addemployee.php` | 403. Managers still see their department's master list, shifts, leave and timesheets |
| **demo.recruiter** or **demo.trainer** looks at the sidebar | No **Employee** link: their roles don't include the employee directory |
| **demo.employee** opens another employee's claims (`/hr3/claims/employee-claims-detail.php?employee_id=…`) | 403 |
| **demo.employee** opens the header bell | Only Ella's own notifications. A new requisition notifies only people who can approve requisitions |
| Any account clicks a notification (for example **Leave Balance Assigned** as demo.interviewer) | Opens a page that role can use, such as *My Leave Balance*, never a 403. The server chooses the link per viewer (`hr_notification_link()`) |

---

### CORE1, CORE2 and LOG2

The hotel, restaurant, banquet and fleet scenarios are in [CORE1, CORE2 and LOG2, section 8](core1-core2-log2.md#8-try-it-with-the-demo-accounts).

### Guest website

The public website with room and table requests, and the staff pages that edit it: [guest website, section 6](booking-site.md#6-try-it-with-the-demo-accounts).

### Department links

HR3 leave and shift checks in LOG2 dispatch, CORE1 housekeeping and LOG1 work orders, the HR2 training room (ADM) and budget (FIN), the HR3 staffing planner and ATIERAbot's new datasets: [how the 10 departments connect, section 7](department-links.md#7-try-it-with-the-demo-accounts).

### LOG1 and FIN

The purchasing, payment, budget and clearance scenarios are in [LOG1 and FIN, section 6](log1-fin.md#6-try-it-with-the-demo-accounts). Payroll is now released by **demo.finance** in *FIN → Payments* instead of on the HR4 payroll page.

### L. Operations demo: GM dashboard, service charge, loans, remittances and My approvals

Load the operations demo once, after the other demo seeds:

```bash
php database/seeds/20261214_operations_seed.php            # remove later with --remove
```

It runs about ten seconds. It adds two months (from the 1st of last month to yesterday) of hotel stays, restaurant bills, banquets, attendance, a cash advance, an SSS loan and released payrolls, all through the system's own code. It also adds **demo.gm** (General Manager).

1. **demo.gm** → *GM Dashboard*. Check occupancy, ADR, RevPAR, revenue by stream, labor cost, cash and everything waiting for a decision. Switch the period to last month. The *Payroll* page is closed to the GM (view only).
2. **demo.restaurant** → *POS*: a dine-in bill shows the 10% service charge line; a take-out bill has none.
3. **demo.payroll** → *Payroll → Service charge*: what each payroll shared, the days each person worked, and *Waiting to be shared*. The managerial positions get no share. **demo.admin** can change the rate and the managerial positions.
4. **demo.employee** → *Self-Service → My loans*: the cash advance with its balance and schedule. Ask for another one: it is refused while one is open.
5. **demo.admin** → *My Approvals*: the waiting salary loan, leave, overtime and the current payroll (its payroll period page shows the service charge shared). **Open the page to decide**, approve the loan, then **demo.finance** pays it out in *FIN → Payments*.
6. **demo.payroll** → *Payroll → Remittances*, month = last month: SSS (with MPF and EC), the SSS loan list, PhilHealth, Pag-IBIG and BIR 1601-C. The PDF / Excel buttons ask to confirm your identity.
7. **demo.manager** → *My Approvals* → name **demo.interviewer** as backup. Give demo.manager an approved leave that includes today. **demo.interviewer** then sees "You are covering for Marco Manager" and can approve Kitchen leave in *Leave Management*.

---

## 4. How the modules connect

| From → To | What flows | Where |
| --- | --- | --- |
| HR1 → HR3 | Hire creates the employee record, login, leave balances, onboarding tasks | [app/Support/hr1/hr1.php](../app/Support/hr1/hr1.php) `hr1_hire()` |
| HR1 → HR2 | New hires are enrolled in mandatory courses | `hr1_hire()` |
| HR3 → HR1 | Attendance, lateness, anomalies, absences and leave go into probation reviews | `hr1_attendance_summary()` |
| HR2 → HR1 | Finishing required courses completes the onboarding task | [hr2/learning/course.php](../public/hr2/learning/course.php) |
| HR3 → HR2 | Training sessions are checked against HR3 shifts; people on approved leave are not added | [hr2/training/sessions.php](../public/hr2/training/sessions.php) |
| HR2 → ADM, FIN | A session books its room in ADM Facilities and commits its cost to the FIN training budget | same |
| HR3 → LOG2, CORE1, LOG1 | Drivers, room attendants and technicians on approved leave cannot be assigned | [app/Support/hr3/workforce.php](../app/Support/hr3/workforce.php) |
| CORE1, CORE2 → HR3 | The staffing planner turns occupancy and banquets into shifts to fill | [hr3/staffing/planner.php](../public/hr3/staffing/planner.php) |
| HR3 → HR4 | Approved timesheets, attendance (night diff, holidays) and unpaid leave go into payroll | [app/Support/hr4/hr4.php](../app/Support/hr4/hr4.php) `hr4_compute_period()` |
| HR4 → HR4 | Approved salary adjustments and active HMO enrollments go into payroll | same |
| HR4 → HR3 | Transfers change the department, so managers' HR3 scope follows. Separation deactivates the login and clock-in and removes future shifts. | [shared/employee/job-history.php](../public/shared/employee/job-history.php), `hr4_complete_separation()` |
| HR3 → HR4 | HR3 clearance is blocked by pending leave, timesheets or claims | `hr4_hr3_clearance_issues()` |
| All | Approvals write to `user_audit_logs`. The header bell notifies only the people whose permission covers the record (per user, by scope) | `hr_audit()`, `hr_notify_permission()`, [app/Support/shared/notification-scope.php](../app/Support/shared/notification-scope.php) |

---

## 5. Known limitations

- **Old HR3 pages now have a page access gate.** [app/Support/system/page-access.php](../app/Support/system/page-access.php) maps each old page to the permission and minimum scope it needs, and returns 403 otherwise. Inside a page, the old code still filters by role name (Admin, Manager, Finance, Employee); converting those filters to permissions is a separate task.
- **The existing HR3 APIs still have no authentication** (`employeesApi.php`, `claimsApi.php`, …). They were left unchanged so other teams' systems keep working.
- **The Superadmin hub and HR3 SSO login were removed** (2026-11-21). Staff sign in through the normal login page only.
- **Payroll is a teaching implementation.** Not included:
  - the agencies' upload files (SSS R3 text, BIR alphalist DAT): the remittance reports are Excel and PDF
  - a bank payroll file
  - night differential that excludes breaks (it counts the whole clock-in to clock-out time between 10 PM and 6 AM)
- **New hires get their full yearly leave entitlement**, not pro-rated. Final pay converts unused Vacation and Service Incentive leave.
- **The account header** shows the person's highest role (for example *Training Officer* instead of *Employee*). Users with several roles see only that one.
- **Demo data does not create bell notifications.** The demo SQL writes straight to the database, and every HR3 notification is now sent by the app. To see them, file, approve or change something in the app. The remove script still deletes notifications for demo people.
- **The dashboard follows permissions.** The view depends on the `attendance.view` scope: all → HR Dashboard, department → Department Dashboard, own → My Dashboard. The new **HR1–HR4 at a glance** cards appear per permission. The salary-total card needs `employee.sensitive.view` at department or all scope, so Managers no longer see it.
- **Settings → Email Notification** is limited to HR administrators (`user.manage`). Before, any signed-in user could open the email logs or trigger a send.
- **The new pages use HR3's shared components** (`ui-button`, `ui-action`, `ui-table`, the shared confirm dialog) and HR3's layout: the form panel on top, the list below.
- **Careers portal** looks like a job board: search by keyword, department and job type; sort by newest or closing date; a job list with the selected job's details beside it (stacked on phones). *My applications* shows a progress bar per application.
- **ATIERAbot** answers general questions as well as HR questions. It can explain the HR1–HR4 processes from [resources/chatbot/knowledge/hr-modules-guide.md](../resources/chatbot/knowledge/hr-modules-guide.md) and links only the HR1–HR4 pages the user's role can open. Its record tools still read HR3 data only.
