# ATIERA HR System: Full Upgrade and Improvement List

> **Archived on 15 December 2026.** This file was written for the old plain-PHP app (before the move to Laravel 13). Most file paths and line numbers in it no longer exist, and many items were fixed during the move. It is kept as history. The current list is [docs/improvement-guide.md](../improvement-guide.md).

This is the to-do list for making the whole system better: every function, every process, and the platform underneath. It also answers whether to add an **Administrative** module.

**How this file relates to the other guides**

- [improvement-guide.md](improvement-guide.md) lists **bugs in the original HR3 code** (B01–B19: API logins, clock-out, leave balance math and so on). Fix those first. This file does not repeat them.
- [full-hr-roadmap.md](../full-hr-roadmap.md) explains how HR1, HR2 and HR4 were designed. [full-hr-testing-guide.md](../full-hr-testing-guide.md) shows how to test what exists today.
- This file is about **what to add or upgrade next**.

**Labels used below**

| Label | Meaning |
| --- | --- |
| **Missing** | The system does not have it yet (checked in the code) |
| **Partial** | Part of it exists; the item says what is missing |
| **Upgrade** | It works; this makes it better |
| **Done** | Built after this list was written (date in the row) |
| **P1** | Do next, ideally before the capstone defense |
| **P2** | After P1 is stable |
| **P3** | Future or optional |
| **S / M / L** | Effort: S ≈ 1 day, M ≈ 2–4 days, L ≈ 1–2 weeks (one developer, including testing) |

---

## Contents

1. [Should you add an Administrative module?](#1-should-you-add-an-administrative-module)
2. [The top 15, in order](#2-the-top-15-in-order)
3. [Whole-process improvements (all modules)](#3-whole-process-improvements-all-modules)
4. [HR1 Talent acquisition](#4-hr1-talent-acquisition)
5. [HR2 Talent development](#5-hr2-talent-development)
6. [HR3 Workforce operations](#6-hr3-workforce-operations)
7. [HR4 Compensation and HR intelligence](#7-hr4-compensation-and-hr-intelligence)
8. [New HR modules worth adding](#8-new-hr-modules-worth-adding)
9. [Platform: access, security, chatbot, mobile, integrations](#9-platform-access-security-chatbot-mobile-integrations)
10. [Quality, deployment and operations](#10-quality-deployment-and-operations)
11. [Suggested phases](#11-suggested-phases)
12. [How to add any new module to this codebase](#12-how-to-add-any-new-module-to-this-codebase)

---

## 1. Should you add an Administrative module?

**Done (Nov 21, 2026).** The Super Admin hub (`HRSuperadmin/`) and the HR3 SSO receiver were removed: they were not used, and their open registration page and MD5 passwords were a security risk. The Administrative department was built inside this system as its own sidebar section, **ADM · Administrative**, with its own role (*Administrative Officer*) and permissions:

| Module | Page | What it does | Connects to |
| --- | --- | --- | --- |
| Facilities reservation | [adm/administrative/facilities.php](../../public/adm/administrative/facilities.php) | Rooms, halls, equipment, vehicles; clash and capacity checks; approval | HR2 training and meetings book rooms |
| Documents and records | [adm/administrative/records.php](../../public/adm/administrative/records.php) | Access levels, versions, retention and disposal, audited downloads | Legal items link to stored contracts and permits |
| Legal management | [adm/administrative/legal.php](../../public/adm/administrative/legal.php) | Contracts, permits and licenses, cases; expiry warnings; notes | Labor cases; department-scoped for managers |
| Visitor management | [adm/administrative/visitors.php](../../public/adm/administrative/visitors.php) | Pre-registration, check-in/out, host notification, visitor log | HR1 on-site interviews pre-register applicants |

Still to do for this department: email reminders for expiring permits and contracts (a daily cron), facility booking from the training session form, and an Administrative dashboard with charts.

### Option B: HR administration inside this system (recommended in any case)

These are admin functions that belong to HR itself. Some exist in pieces under *Settings*; this would bring them together.

| Function | Status | What to add |
| --- | --- | --- |
| Company settings (name, logo, pay schedule, work week, grace minutes) | Partial | One settings page instead of values spread through code and `payroll_settings` |
| Organization structure (departments, positions, reporting lines, org chart) | Partial | Reporting manager per employee and an org chart view |
| Approval rules (who approves what, how many levels) | Missing | See [§3.1](#31-one-approval-engine-for-every-request) |
| Audit log viewer | Partial | `user_audit_logs` is written; add a searchable page with filters and export |
| Announcements and policies (handbook, memos, acknowledgment) | Done (Nov 21, 2026) | [/shared/announcements/board.php](../../public/shared/announcements/board.php) |
| Data privacy requests | Missing | See [§9.2](#92-security-and-data-privacy) |
| Backup and restore | Done (Nov 29, 2026) | Encrypted daily backup with a restore test: [backups.md](../backups.md) |
| System health | Partial | [shared/settings/system-health.php](../../public/shared/settings/system-health.php) exists; add HR1–HR4 checks (cron last run, email, storage) |

---

## 2. The top 15, in order

| # | Item | Why first | Where |
| --- | --- | --- | --- |
| 1 | Fix improvement-guide P0 bugs (B01 API login, B02 access, B03 forms, B06 uploads) | Security problems beat new features | [improvement-guide.md](improvement-guide.md) |
| 2 | Convert old HR3 pages' inner role checks to permissions | The page gate stops wrong pages; inside a page, data is still filtered by old role names | §6 |
| 3 | ~~Applicant forgot password~~ **Done (Nov 21, 2026)** | Careers sign-in → Forgot password? | §4.1 |
| 4 | Email the applicant when an interview is scheduled | Today only offers are emailed; interviews show only on the portal | §4.3 |
| 5 | One approval engine plus a ~~"My approvals" inbox~~ (**inbox, backups and escalation done Nov 29, 2026**) | Configurable approval levels per request type are still to do | §3.1 |
| 6 | Payroll: ~~13th-month run~~ (**done Nov 21, 2026**), ~~loans and cash advances~~ (**done Nov 29, 2026**) | Done: [payroll-upgrades.md](../payroll-upgrades.md) | §7.1 |
| 7 | ~~Government remittance reports (SSS, PhilHealth, Pag-IBIG, BIR)~~ **Done (Nov 29, 2026)** | Payroll → Remittances ([payroll-upgrades.md](../payroll-upgrades.md#remittance-reports)) | §7.1 |
| 8 | Leave accrual and pro-rating | New hires get the full year's leave on day one (known limitation) | §6.2 |
| 9 | ~~Overtime request and pre-approval~~ **Done (Nov 21, 2026)** | HR3 → Overtime; payroll pays only approved overtime | §6.3 |
| 10 | Performance appraisal (beyond probation) | Only probation reviews exist; succession and pay raises need ratings | §8.1 |
| 11 | Document expiry tracking (NBI, health card, contracts) | Hotels must keep food-handler health cards valid | §3.4 |
| 12 | ~~Encrypt government IDs and bank accounts at rest~~ **Done (Nov 21, 2026)** | AES-256-GCM, key `HR_DATA_KEY` in `.env` | §9.2 |
| 13 | Chatbot tools for HR1/HR2/HR4 | It explains those modules but can't read their records | §9.3 |
| 14 | Connect payroll and claims to FIN1 Financials | Today money leaves HR without a ledger entry | §9.5 |
| 15 | Automated browser tests and a ~~CI pipeline~~ (**CI done Nov 29, 2026**) | Browser tests for the main flows are still missing | §10 |

---

## 3. Whole-process improvements (all modules)

### 3.1 One approval engine for every request

**Partial · P1 · L.** Each module now has its own approve/reject buttons and rules (leave, claims, timesheets, requisitions, offers, probation, adjustments, payroll, separation, profile changes, benefits). **Done (Nov 29, 2026):** the "My approvals" inbox for every department, backup approvers while on leave and escalation after 3 days ([approvals.md](../approvals.md)). Still to do: the approval rules table (levels and amount limits as settings) and approving from email.

- One `approval_rules` table: request type, department, level 1/2/3 approver (role or person), amount limits (for example claims over ₱5,000 need Finance).
- **Delegation:** when an approver is on approved leave, their approvals go to a named backup automatically.
- **Escalation:** a request waiting more than N days notifies the approver's manager.
- **"My approvals" inbox:** one page and one dashboard card listing everything waiting for me, from HR1 to HR4.
- **Approve from email or the mobile app** with a one-time signed link.
- Keep the rule that nobody approves their own request (already enforced for payroll, corrections and probation).

### 3.2 Notifications

**Partial · P2 · M.** The bell is now per person and per role, and every click opens a page the viewer can use.

- Send HR1/HR2/HR4 events by **email and Discord**, not just the bell (HR3 already uses both).
- **Push notifications** in the mobile app.
- **Daily digest** option ("You have 4 approvals and 2 reminders").
- Reminders before deadlines: probation review due, offer expiring, course due, document expiring, contract ending.
- Per-type preferences (mute recognition, keep payslips).

### 3.3 Generated documents

**Partial · P2 · M.** Payslips print from the browser, and the Certificate of Employment prints after separation.

- PDF templates with the company letterhead: offer letter, employment contract, COE (on request, not only after separation), payslip, training certificate, notice to explain, clearance form.
- A **verification code / QR** on each document so a bank or another employer can confirm it is genuine.
- Password-protected payslip PDFs by email (mPDF is already installed for HR3 reports).
- Optional e-signature: draw or type a signature with time, IP and a hash stored.

### 3.4 Document expiry and the 201 file

**Missing · P1 · M.** Requirements are uploaded once at hire, with no expiry date.

- Add `expires_on` to employee documents. This matters most for **health cards and sanitary permits for kitchen and food-service staff**, NBI clearance, professional licenses and contracts.
- Alerts 30 days and 7 days before expiry, to the employee and HR.
- A report of everyone with expired documents, by department.
- Option: block scheduling a food handler whose health card has expired.

### 3.5 Employee life-cycle automation

**Upgrade · P2 · M.**

- Status timeline per employee: applicant → probationary → regular → transferred / promoted → resigned / terminated, with dates.
- Automatic reminders: probation month 3 and 5 (exists), contract end for project and seasonal staff, 5-year service awards, retirement age.
- **Rehire eligibility** flag on separation, checked automatically when the same person applies again.

### 3.6 Reports and exports everywhere

**Partial · P2 · M.**

- Every list page: export to Excel/CSV and PDF with the same filters on screen.
- Scheduled reports: for example a weekly attendance summary emailed to managers on Monday.
- A report builder for HR (choose columns and filters, save the report).

---

## 4. HR1 Talent acquisition

### 4.1 Careers portal

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Forgot password / reset password** for applicant accounts | Done (Nov 21, 2026) | — | — |
| "Save job" and **job alerts** by email for a department or keyword | Missing | P2 | M |
| Google Jobs listing: add `JobPosting` structured data (schema.org) to each job page | Missing | P2 | S |
| Share buttons (Facebook, Messenger, copy link) per job | Missing | P2 | S |
| Profile reuse: keep resume and details so the next application takes one click | Partial | P2 | M |
| Filipino language toggle | Missing | P3 | M |
| Resume parsing to pre-fill the form | Missing | P3 | L |
| Accessibility check (keyboard, screen reader, contrast) on all careers pages | Upgrade | P2 | S |

### 4.2 Requisitions and job postings

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Budget check** against FIN1 Budget Management before approval | Missing | P2 | M |
| Headcount plan per department (approved positions vs filled) | Missing | P2 | M |
| Salary range must fall inside the position's salary grade | Missing | P1 | S |
| Post to external job boards (JobStreet, Indeed, Facebook Jobs) by feed or copy | Missing | P3 | M |
| Posting templates per position | Missing | P2 | S |

### 4.3 Applicant tracking, interviews and offers

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Email the applicant when an interview is scheduled**, with an `.ics` calendar file | Missing (only offers are emailed) | P1 | S |
| Interview reminders (24 hours before) to the applicant and panel | Missing | P2 | S |
| Applicant self-scheduling: pick from open interview slots | Missing | P3 | M |
| Structured scorecard per position (questions and weights) | Partial | P2 | M |
| Applicant source tracking (walk-in, Facebook, referral, JobStreet) and cost per hire | Missing | P2 | S |
| **Talent pool:** keep good rejected applicants and invite them to new jobs | Missing | P2 | M |
| Employee referral program with referral bonus tracking | Missing | P3 | M |
| Bulk actions (move, reject with a template email) | Missing | P2 | S |
| Email templates (rejection, shortlist, requirements reminder) | Missing | P2 | S |
| Offer letter PDF and e-signature acceptance | Partial | P2 | M |
| Duplicate applicant detection (same email, phone or name and birth date) | Missing | P2 | S |

### 4.4 Requirements, hire and onboarding

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Expiry dates on requirements (health card, NBI) | Missing | P1 | S |
| Onboarding view for the new hire in Self-Service ("my first-week checklist") | Partial | P2 | S |
| **Uniform, locker and equipment issuance** checklist (with return at clearance) | Missing | P2 | M |
| Buddy or mentor assignment | Missing | P3 | S |
| Welcome email with the first-day schedule, place and contact person | Missing | P2 | S |
| Pre-boarding: let the hire fill in emergency contacts, bank and dependents before day 1 | Missing | P2 | M |

### 4.5 Probation and recognition

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Criteria templates per position (linked to competencies) | Missing | P2 | M |
| Regularization or non-regularization letter generated from the decision | Missing | P2 | S |
| Recognition points, badges, "Employee of the Month" voting | Partial | P3 | M |
| Recognition shown in performance appraisal | Missing | P3 | S |

---

## 5. HR2 Talent development

### 5.1 Competencies

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Level descriptions (what level 1–5 looks like) per competency | Partial | P2 | S |
| Self, manager and peer (360) ratings with comparison | Partial | P3 | M |
| **Gap → course:** automatically suggest or assign courses for each gap | Missing | P2 | M |
| Skills matrix per department (who can cover which station or shift) | Missing | P2 | M |

### 5.2 Learning (LMS)

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Due dates** for mandatory courses and reminders | Missing | P1 | S |
| **Recertification:** course expires after N months (for example yearly food-safety refresher) | Missing | P2 | S |
| Certificate PDF with a verification code | Partial | P2 | S |
| Video and file lessons (upload or YouTube link) | Partial (text lessons only) | P2 | M |
| Random question order and question banks | Missing | P3 | S |
| Completion report per department and course | Partial | P2 | S |
| Learning paths (a set of courses for a position) | Missing | P3 | M |

### 5.3 Training sessions

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Training needs analysis (requests from managers and gaps) | Missing | P2 | M |
| Training cost and budget per session (linked to FIN1) | Missing | P3 | M |
| QR attendance check-in for sessions | Missing | P2 | S |
| Evaluation form after training (reaction and learning) | Partial | P2 | S |
| Room booking through Administrative facilities reservation | Missing | P3 | M |
| External training requests (seminar fee, approval, certificate upload) | Missing | P2 | M |

### 5.4 Succession

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **9-box grid** (performance × potential), which needs the appraisal module (§8.1) | Missing | P2 | M |
| Individual development plan (IDP) per successor | Missing | P2 | M |
| Key-position risk report (no ready successor, incumbent near retirement) | Missing | P3 | S |

### 5.5 Employee self-service

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Document requests:** COE, BIR 2316, payslip copy, with a verification code ([/hr2/ess/documents.php](../../public/hr2/ess/documents.php)) | Done (Nov 21, 2026) | — | — |
| Overtime request: **File overtime** shortcut on the Self-Service home | Done (Nov 21, 2026) | — | — |
| Loan and cash advance request: Self-Service → My loans ([/hr4/loans/my-loans.php](../../public/hr4/loans/my-loans.php)) | Done (Nov 29, 2026) | — | — |
| More fields in profile change requests: address, civil status, emergency contact, dependents (today only mobile number, personal email and preferred name) | Partial | P2 | S |
| Announcements and policy acknowledgment ([/shared/announcements/board.php](../../public/shared/announcements/board.php)) | Done (Nov 21, 2026) | — | — |
| Same Self-Service pages in the mobile app | Missing | P2 | L |

---

## 6. HR3 Workforce operations

Start with the bug list in [improvement-guide.md](improvement-guide.md). The items below are upgrades on top of those fixes.

### 6.1 Access inside old pages

**Done (2026-11-30).** The page gate ([app/System/page-access.php](../../app/System/page-access.php)) blocks pages a role should not open, and inside each page the rows are filtered by `hr_view_scope('permission')`. The old `$_SESSION['roles']` word, `hr3_role()` and `hr_has_role()` are removed; see the README section *Roles and access (RBAC)*.

### 6.2 Leave

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Monthly accrual and pro-rating** for new hires | Missing | P1 | M |
| Carry-over limits and expiry of unused leave each year | Missing | P2 | M |
| Team leave calendar and "too many people off that day" warning | Missing | P2 | M |
| Leave conversion to cash (year end and final pay) | Partial (final pay only) | P2 | S |
| Half-day leave | Done (Nov 21, 2026) | — | — |
| Option to skip rest days and holidays when counting leave days | Missing | P2 | S |

### 6.3 Overtime and attendance

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Overtime request and pre-approval**, with only approved overtime going to payroll ([/hr3/overtime/requests.php](../../public/hr3/overtime/requests.php)) | Done (Nov 21, 2026) | — | — |
| Overtime premiums by day type (rest day, holiday, night) instead of one 125% rate | Missing | P2 | M |
| Manager files overtime for a team member (assigned overtime) | Missing | P3 | S |
| Official business (OB) requests ([/hr3/overtime/official-business.php](../../public/hr3/overtime/official-business.php)) | Done (Nov 21, 2026) | — | — |
| Undertime requests (leave early with approval) | Missing | P2 | S |
| Liveness check on face clock-in (blink or turn) against photo spoofing | Missing | P2 | M |
| Kiosk mode (one shared tablet at the staff entrance) | Missing | P3 | M |
| Offline clock-in on mobile that syncs later | Missing | P3 | L |

### 6.4 Shifts and schedules

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Staffing from forecast:** suggest headcount per shift from hotel occupancy and banquet events (Core 1/2 data) | Missing | P3 | L |
| Shift swap board (employees offer and take shifts, manager approves) | Partial | P2 | M |
| Labor cost per shift and per day, shown while scheduling | Missing | P2 | M |
| Rest-day rule check (one rest day after 6 working days) when assigning | Missing | P2 | S |
| Block scheduling staff with expired health cards (§3.4) | Missing | P3 | S |

### 6.5 Claims and timesheets

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Send approved claims to FIN1 Disbursement and receive "paid" back | Missing | P2 | M |
| Claim limits per type and role (per diem, meals, transport) | Missing | P2 | S |
| Receipt photo from the phone camera; optional OCR of amount and date | Partial | P3 | M |
| Lock timesheets once their payroll is released | Missing | P1 | S |

---

## 7. HR4 Compensation and HR intelligence

### 7.1 Payroll

The current payroll is a teaching implementation (see the testing guide's limitations). To make it complete for a Philippine company:

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **13th-month pay run** (December, from basic pay earned in the year) | Done (Nov 21, 2026) | — | — |
| **Loans and cash advances:** SSS and Pag-IBIG salary loans, company advances, with installments deducted each period ([payroll-upgrades.md](../payroll-upgrades.md)) | Done (Nov 29, 2026) | — | — |
| **Government remittance reports:** SSS R3 / contribution list, PhilHealth RF-1, Pag-IBIG MCRF, BIR 1601-C | Done (Nov 29, 2026): Excel and PDF in each agency's layout, not the agencies' upload files | — | — |
| Year-end tax: annualized withholding, BIR 2316 per employee, alphalist | Done (Nov 29, 2026): adjustment in the last December payroll and the alphalist; BIR 2316 was already in Self-Service | — | — |
| **Service charge distribution** (hotel and restaurant: 100% to covered employees, RA 11360) | Done (Nov 29, 2026): [payroll-upgrades.md](../payroll-upgrades.md#service-charge-ra-11360) | — | — |
| Bank payroll file export (the bank's upload format) | Missing | P2 | S |
| Payroll journal entry sent to FIN1 General Ledger | Missing | P2 | M |
| Variance report before approval (this period vs last period, per employee) | Missing | P1 | S |
| Retro pay (late salary adjustments added to the next payroll) | Missing | P3 | M |
| Night differential that excludes break time (known limitation) | Partial | P2 | S |
| Payslip by email as a password-protected PDF | Partial (print only) | P2 | S |

### 7.2 Compensation

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Annual salary review cycle (budget, merit matrix by rating, approvals) | Missing | P2 | L |
| Compa-ratio (salary vs midpoint of grade) per employee and department | Missing | P2 | S |
| Allowances (rice, transportation, meal) per position or person, paid through payroll | Partial ("Allowance" exists only as a benefit plan type) | P2 | M |
| Minimum wage update tool (apply a new regional wage order to everyone affected) | Missing | P2 | S |

### 7.3 Benefits

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Dependents list with relationship and birth date (not only a count) | Partial | P2 | S |
| HMO utilization and benefit cost report | Missing | P3 | M |
| Government benefit filing help (SSS maternity and sickness notification) | Missing | P3 | M |
| Open enrollment period (enroll only during set dates) | Missing | P3 | S |

### 7.4 Core HR, separation and analytics

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Org chart and reporting manager per employee | Missing | P2 | M |
| Contract tracking for project and seasonal staff, with end-date alerts | Missing | P2 | S |
| Exit interview analytics (top reasons for leaving, by department) | Partial (answers are saved) | P2 | S |
| Final pay sent to FIN1 Disbursement and released within 30 days (DOLE guideline) | Partial | P2 | M |
| Analytics trends over 12 months (not only totals), with drill-down to the list | Partial | P2 | M |
| More HR metrics: absenteeism rate, overtime %, labor cost % of revenue, training hours per employee | Missing | P2 | M |
| Turnover risk flag (lates, absences, no raise in 2 years, low rating) | Missing | P3 | M |

---

## 8. New HR modules worth adding

| Module | What it does | Where it fits | Priority | Effort |
| --- | --- | --- | --- | --- |
| **8.1 Performance appraisal** | Goals/KPIs, mid-year and annual review, ratings, calibration | HR1 lists "Performance Management (Initial)"; full cycles fit HR2 | P1 | L |
| **8.2 Employee relations and discipline** | Incident report → notice to explain → hearing → decision, following DOLE's twin-notice rule | HR4 Core HR, or Administrative Legal | P2 | L |
| **8.3 Announcements and policies** | Done (Nov 21, 2026): memos, policies, acknowledgment tracking | HR2 | — | — |
| **8.4 Overtime and official business** | Done (Nov 21, 2026) | HR3 | — | — |
| **8.5 Loans and cash advances** | Done (Nov 29, 2026): requests, approval, FIN payout, installment schedule, payroll deduction, final pay | HR4 | — | — |
| **8.6 Health and safety** | Workplace incidents, first aid, safety trainings, health cards | HR3/HR4, with Administrative Legal | P3 | M |
| **8.7 Employee surveys** | Engagement and pulse surveys with anonymous results | HR2 | P3 | M |
| **8.8 Manpower planning** | Yearly headcount and cost plan per department, linked to requisitions and the FIN1 budget | HR1 + FIN1 | P3 | L |

---

## 9. Platform: access, security, chatbot, mobile, integrations

### 9.1 Roles and permissions (RBAC)

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Temporary access with an end date (for example an acting manager for 2 weeks) | Missing | P2 | M |
| Access review report: who has which permission, for a yearly check | Missing | P2 | S |
| Field-level control: hide salary columns unless `employee.sensitive.view` everywhere (old pages included) | Partial | P1 | M |
| Separation-of-duties rules as settings (who cannot hold two roles together, for example Payroll Officer + Finance) | Missing | P3 | M |

### 9.2 Security and data privacy

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| API authentication for every HR3 API and mobile API (improvement guide B01) | Missing | P1 | L |
| **Encrypt** government ID numbers and bank account numbers in the database ([app/System/crypto.php](../../app/System/crypto.php)) | Done (Nov 21, 2026) | — | — |
| Require two-factor login for Admin, Payroll Officer and Finance | Partial (2FA exists, optional) | P1 | S |
| Data Privacy Act requests: an employee or applicant asks for a copy, correction or deletion of their data; HR tracks the request | Missing | P2 | M |
| Retention schedule per record type (applicants: 1 year, done; payroll: years required by law; CCTV: days) | Partial | P2 | M |
| Security headers (Content-Security-Policy, HSTS) and login rate limits on every login form | Partial | P2 | S |
| Breach response steps and a named Data Protection Officer in the privacy policy | Missing | P2 | S |

### 9.3 ATIERAbot (chatbot)

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Read tools for HR1/HR2/HR4: "my application status", "my courses due", "my benefits", "when is payday" | Missing | P1 | M |
| Guided actions: enroll in a course, request a COE, file overtime | Missing | P2 | M |
| Manager questions: "who in my team has expired health cards?", "pending approvals for me" | Missing | P2 | M |
| Applicant chatbot on the careers portal (questions about jobs and hiring steps, no staff data) | Missing | P3 | M |
| Answer-quality test set for the HR1–HR4 guide (extend `php artisan chatbot:eval`) | Missing | P2 | S |
| Replace the sample policy with the HR-approved handbook | Partial | P1 | S (HR's time) |

### 9.4 Mobile app

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Mobile APIs for payslips, courses, benefits, recognition and Self-Service (today the mobile APIs cover HR3 only) | Missing | P2 | L |
| "My approvals" in the app for managers | Missing | P2 | M |
| Push notifications | Missing | P2 | M |

### 9.5 Integrations with other ATIERA departments

| From → To | What should flow | Status | Priority |
| --- | --- | --- | --- |
| HR4 payroll → FIN General Ledger and Disbursement | Payroll journal, net pay to release | **Done (Nov 27, 2026)**: released in FIN → Payments ([log1-fin.md](../log1-fin.md)) | — |
| HR3 claims → FIN Disbursement | Approved claims to pay; "paid" status back | **Done (Nov 27, 2026)** | — |
| HR4 final pay → FIN Disbursement | Final pay of completed separations | **Done (Nov 27, 2026)** | — |
| HR1 requisitions → FIN Budget Management | Is there budget for this headcount? | **Done (Nov 27, 2026)**: blocked over budget unless a Finance Manager overrides | — |
| Logistics → HR | Uniform and equipment issued to each employee, returned at clearance | **Done (Nov 27, 2026)**: HR4 Logistics clearance area | — |
| Core 1/2 → HR3 | Occupancy and event forecast for staffing | **Done (Nov 28, 2026)**: *Staffing outlook* card and the HR3 *Staffing planner*, which suggests free employees and assigns shifts ([department-links.md](../department-links.md)) | — |
| HR3 → LOG2, CORE1, LOG1 | Leave and shifts before assigning drivers, room attendants and technicians | **Done (Nov 28, 2026)**: approved leave blocks; no shift warns | — |
| Core 1/2 ↔ FIN, LOG1, LOG2, ADM | Folios, sales, recipes, banquets, transfers, shared halls | **Done (Nov 28, 2026)** | — |
| HR ↔ Administrative | Interview visitors, LOG1 suppliers ↔ ADM Legal contracts and HR2 training-room booking done (training cost also commits the FIN budget); disciplinary cases in Legal still to do | Partial | P3 |
| SSO hub → all | Removed on Nov 21, 2026 (not used) | — | — |

**Architecture decision (made Nov 27, 2026):** this is the one system for all ten ATIERA departments (HR1–HR4, ADM, CORE1, CORE2, LOG1, LOG2, FIN; all built by Nov 28, 2026), built by one developer. Departments connect through the shared database and helper functions; the integration APIs for other teams were removed.

### 9.6 Interface

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| Bring every old HR3 page to the shared components (buttons, tables, dialogs) | Partial | P2 | L |
| Accessibility audit (WCAG 2.1 AA): keyboard, labels, contrast, screen reader | Partial | P2 | M |
| Filipino language option for employee pages | Missing | P3 | L |
| Friendlier 403 page inside the normal layout, with links to what the person can open | Upgrade | P2 | S |
| Empty states that say what to do next on every list | Partial | P3 | S |

---

## 10. Quality, deployment and operations

| Improvement | Status | Priority | Effort |
| --- | --- | --- | --- |
| **Browser tests** for the main flows (apply → hire → payroll → separation) with demo accounts | Missing | P1 | M |
| **CI pipeline** (GitHub Actions) running `npm test`, PHP tests and PHP lint on every push | Done (Nov 29, 2026): [ci.yml](../../.github/workflows/ci.yml), which also installs a new database and restores its backup | — | — |
| Staging server for testing before production | Missing | P2 | M |
| Migration runner that records which SQL files ran (instead of importing by hand) | Missing | P2 | M |
| **Automatic daily database backup** plus a tested restore | Done (Nov 29, 2026): [backups.md](../backups.md) | — | — |
| Background job queue for emails and notifications (so pages don't wait for the mail server) | Missing | P2 | M |
| Database indexes and pagination review for big tables (attendance, notifications, audit logs) | Partial | P2 | S |
| Error logging and uptime alerts (cron jobs that stop running, email failures) | Partial | P2 | S |
| Clean up old test notifications and demo rows before production | Missing | P1 | S |

---

## 11. Suggested phases

| Phase | Focus | Items |
| --- | --- | --- |
| **Phase 1: before the defense** | Safe, complete, demo-ready | Improvement-guide P0 bugs · old-page permissions (§6.1) · interview emails · loans · leave pro-rating · backups · CI and browser tests · approved handbook in the chatbot |
| **Phase 2: first release** | Daily HR work is easy | Approval engine and inbox · remittance reports · document expiry · performance appraisal · FIN1 connections · mobile Self-Service · reports and exports |
| **Phase 3: growth** | Smarter and connected | staffing from occupancy · 9-box and IDPs · analytics trends and risk flags · surveys · applicant chatbot · Filipino language |

---

## 12. How to add any new module to this codebase

Use these steps for a new HR module (for example Announcements). The Overtime module ([/hr3/overtime/requests.php](../../public/hr3/overtime/requests.php), [20261121_overtime_requests.sql](../../database/migrations/20261121_overtime_requests.sql)) follows them and is a good example to copy. Administrative pages built on the same codebase follow them too.

1. **Tables and permissions:** create a new file in `database/migrations/` (for example `2026xxxx_announcements.sql`). Add the tables, then `INSERT IGNORE` the new permissions into `permissions` and grant them to roles in `role_permissions` with a scope (own, department or all).
2. **Pages:** create them under `public/<module>/`. Start each page with `hr_require('your.permission')`, and use the helpers in [app/System/hr.php](../../app/System/hr.php) (`hr_shell_open()`, `hr_csrf_check()`, `hr_all()`, `hr_exec()`) and the shared components (`ui-button`, `ui-table`, `data-ui-confirm`).
3. **Navigation:** add the page to the sidebar and module tabs in [app/System/navigation.php](../../app/System/navigation.php) and `hr_module_tabs_config()` in `hr.php`.
4. **Search and chatbot links:** add one line to [app/System/hr-pages.php](../../app/System/hr-pages.php). Global search and ATIERAbot then offer the page only to people with the permission.
5. **Notifications:** send with `hr_notify_permission()` (approvers) or `hr_notify()` (one person). Add the source table and its pages to `hr_notification_targets()` in [app/Shared/Notifications/notification-scope.php](../../app/Shared/Notifications/notification-scope.php), so a click opens the right page.
6. **Old pages only:** if you protect an existing HR3 page, add it to `hr_page_access_rules()` in [app/System/page-access.php](../../app/System/page-access.php).
7. **Audit:** call `hr_audit()` on every approve, reject, delete and money change.
8. **Tests and docs:** add checks to `tests/` (see [tests/php/notification-links.php](../../tests/php/notification-links.php) for a small example), demo rows to the seed, a scenario to [full-hr-testing-guide.md](../full-hr-testing-guide.md), and a line to the README module table.
