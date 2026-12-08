# ATIERA Hotel & Restaurant System (all 10 departments)

One system for ATIERA Hotel & Restaurant. It has **10 subsystems (HR1–HR4, Administrative, Core 1 Hotel, Core 2 Restaurant, Logistics 1, Logistics 2 and Financials) with 60 modules plus a guest website**, one staff login, role-based access control (RBAC), per-user notifications and an AI assistant (ATIERAbot). It covers the guest's stay and meals, the whole employee life cycle, and the money, supplies and vehicles around them. The departments share one database and call each other's functions directly; there are no integration APIs between them.

| Subsystem | What it covers | Modules |
| --- | --- | :---: |
| **HR1 Talent acquisition** | Careers portal, requisitions and job postings, applicant tracking, pre-employment requirements and hiring, onboarding, probation, recognition | 7 |
| **HR2 Talent development** | Competencies, online courses (LMS), training sessions, succession planning, employee self-service (with COE, BIR 2316 and payslip-copy requests), announcements and policies | 6 |
| **HR3 Workforce operations** | Time and attendance, shifts, timesheets, leave (with half-day), claims, overtime and official business requests, user management, HR dashboard | 8 |
| **HR4 Compensation and HR intelligence** | 201 file and encrypted government IDs, payroll and payslips with a 13th-month run, loans and cash advances, salary grades and adjustments, benefits/HMO, diagnostic check-up scheduling, resignation and clearance, HR analytics | 8 |
| **ADM Administrative** | Facilities reservation, documents and records (archiving), legal management (contracts, permits, cases), visitor management | 4 |
| **CORE1 Hotel** | Front desk and guest folio with night audit, reservations and online booking requests, rooms and seasonal rates, housekeeping, guests and feedback, the guest website's hotel details and photos | 6 |
| **CORE2 Restaurant** | POS (dine-in, take-out, room service, charge to room) with the 10% service charge for staff, digital room service and QR table ordering from the guest's phone ([docs/qr-ordering.md](docs/qr-ordering.md)), a self-service kiosk with an AI helper for food orders and room requests ([docs/kiosk.md](docs/kiosk.md)), kitchen display, tables and bookings, menu and recipes, banquets and events | 6 |
| **LOG1 Logistics 1** | Suppliers and accreditation, purchase requests with budget check, quotations and purchase orders with receiving, warehouse and inventory, assets and maintenance, logistics documents | 6 |
| **LOG2 Logistics 2** | Vehicle trips and dispatch, vehicles and drivers, fuel and transport costs | 3 |
| **FIN Financials** | Payables and disbursement (supplier bills, payroll, claims, final pay), receivables and collections, general ledger and chart of accounts, budget management, financial reports, government remittances | 6 |
| **Total** | | **60** |

Shared by every module: roles and permissions with own / department / all scope, a page access gate, a **My approvals** inbox of everything waiting for your decision with backup approvers and escalation ([docs/approvals.md](docs/approvals.md)), an **Owner / GM dashboard** with occupancy, ADR, RevPAR, revenue, labor cost and cash for all departments ([docs/gm-dashboard.md](docs/gm-dashboard.md)), encryption of government ID and bank numbers, an **audit trail** of every change, sign-in and sign-out, **PDF and Excel exports protected by a one-time password per file**, a **Confirm it's you** check before risky actions, **two-person rules** for money and bank changes, a **manager PIN** for voids, discounts and refunds, **security alerts** for admins, uploads that are cleaned and checked before saving, notifications sent only to the people a record concerns, global search, step-by-step **Help** guides for daily work, and ATIERAbot.

More detail: [how the 10 departments connect](docs/department-links.md), [guest website](docs/booking-site.md), [project architecture](docs/architecture.md), [folder map](docs/folder-map.md) (where each kind of file goes), [UI architecture](docs/ui-architecture.md), [feature inventory](docs/features.md), [full HR roadmap](docs/full-hr-roadmap.md) and the [full HR testing guide](docs/full-hr-testing-guide.md) (demo accounts and step-by-step test scenarios). What to build or improve next, including an Administrative module, is in the [system upgrade plan](docs/system-upgrade-plan.md).

---

## Table of contents
1. [How the whole system works](#how-the-whole-system-works)
2. [Modules and screenshots](#modules-and-screenshots)
   - [HR1 Talent acquisition](#hr1-talent-acquisition-7-modules)
   - [HR2 Talent development](#hr2-talent-development-6-modules)
   - [HR3 Workforce operations](#hr3-workforce-operations-8-modules)
   - [HR4 Compensation and HR intelligence](#hr4-compensation-and-hr-intelligence-8-modules)
   - [ADM Administrative](#adm-administrative-4-modules)
   - [CORE1 Hotel, CORE2 Restaurant, LOG2 Fleet](#core1-hotel-core2-restaurant-and-log2-fleet)
   - [LOG1 Logistics 1](#log1-logistics-1-6-modules)
   - [FIN Financials](#fin-financials-5-modules)
3. [Roles and access (RBAC)](#roles-and-access-rbac)
4. [Audit trail](#audit-trail)
5. [Sign-in security](#sign-in-security)
6. [Risky actions, two-person rules and alerts](#risky-actions-two-person-rules-and-alerts)
7. [Protected PDF and Excel exports](#protected-pdf-and-excel-exports)
8. [Help guides for staff](#help-guides-for-staff)
9. [Install the database](#install-the-database)
10. [AI chatbot functions and role permissions](#ai-chatbot-functions-and-role-permissions)
11. [Technologies & Deployment](#technologies--deployment)
12. [Local development](#local-development)
13. [Running with Docker](#running-with-docker)

---

## How the whole system works

Every step below is a page in the system. Each step hands its data to the next, so nothing is typed twice: the hire creates the HR3 employee, HR3 timesheets feed payroll, and a separation closes the account.

```mermaid
flowchart LR
  A[Manpower request<br>HR1] --> B[Job posting<br>careers portal]
  B --> C[Applicant applies<br>and is screened]
  C --> D[Interview<br>and job offer]
  D --> E[Requirements<br>and hire]
  E --> F[Onboarding<br>and probation]
  F --> G[Daily work in HR3<br>shifts, attendance,<br>leave, claims, timesheets]
  G --> H[Payroll and payslips<br>HR4]
  G --> I[Learning, training,<br>competencies HR2]
  H --> J[Benefits, salary<br>adjustments]
  G --> K[Resignation,<br>clearance, final pay]
  H --> L[HR analytics]
  K --> L
  H --> M[FIN payments<br>and ledger]
  K --> M
  N[Purchase request<br>LOG1] --> O[Budget check<br>FIN]
  O --> P[Purchase order,<br>receiving, stock]
  P --> M
  Q[Hotel occupancy CORE1,<br>banquets CORE2] --> R[Staffing planner<br>HR3]
  R --> G
  G -. leave and shifts .-> S[Driver dispatch LOG2,<br>housekeeping CORE1,<br>work orders LOG1]
  I --> T[Training room ADM,<br>training budget FIN]
  T --> M
```

Every link between the departments, with the code that does it, is in [how the 10 departments connect](docs/department-links.md).

1. **Request headcount (HR1).** A department manager files a manpower request with the position, number of slots and salary range. An HR approver approves or rejects it.
2. **Post the job.** A recruiter turns the approved request into a job posting with screening questions. Published jobs appear on the public careers portal (`/careers/`), where applicants search by keyword, department and job type.
3. **Apply and screen.** Applicants create a separate careers account, upload a resume, answer the questions and get a reference number. Recruiters move each application through the pipeline: New → Screening → Shortlisted → Assessment → Interview → Offer → Hired or Rejected. Applicants follow their own progress under *My applications*. *My profile* keeps a saved resume, cover letter (typed, or as a PDF or Word file) and screening answers, which fill in every new application; when a job asks nothing new, **Quick apply** sends it in one click. Applicants are signed out after 15 minutes without activity, with a 2-minute warning first.
4. **Interview and offer.** Interviews are scheduled with a panel and each interviewer submits a scorecard. A job offer is approved, then sent, and the applicant accepts or declines it online.
5. **Requirements and hire.** The applicant uploads the pre-employment requirements (NBI, SSS, PhilHealth, Pag-IBIG, TIN, PSA, medical, photo). HR verifies each one. **Hire** creates the employee record, the staff login, the government IDs and the onboarding checklist in one step.
6. **Onboarding and probation.** HR, IT, the department and payroll complete their onboarding tasks. The manager submits month-3 and month-5 probation reviews and HR approves regularization.
7. **Daily work (HR3).** The employee is scheduled for shifts, clocks in with face recognition, files leave (whole or half days), claims, overtime and official business, and has timesheets approved by the manager. Only approved overtime is paid, and approved official business is not counted as absent, late or undertime. Announcements and policies reach everyone, with an "I have read this" acknowledgment where needed. Self-Service brings the employee's own information and requests together in one place.
8. **Develop people (HR2).** Employees take online courses with quizzes and certificates and attend training sessions. Managers rate competencies against the position's requirements, and HR keeps succession plans for key positions.
9. **Pay and benefits (HR4).** Payroll is computed per period from approved HR3 timesheets, leave and attendance, with SSS, PhilHealth, Pag-IBIG and withholding tax. One person computes, a different person approves, and then Finance releases it in **FIN → Payments**, which posts the payroll journal entry. Employees see their payslips only after release. Each December a 13th-month run pays 1/12 of the basic pay earned in the year. Employees can enroll in benefit plans and request a COE, BIR 2316 or payslip copy, and approved salary adjustments update the 201 file.
10. **Separation.** An employee files a resignation in Self-Service. After approval, the Department, HR3, IT, Logistics, Payroll and Finance each sign the clearance. Logistics can sign only when every asset and uniform issued to the employee is returned. The final pay goes to FIN as a payment voucher. HR then completes the separation: final pay is computed, the account is deactivated and a Certificate of Employment can be printed.
11. **Measure.** HR analytics shows headcount, hires, separations, turnover, recruitment figures and payroll totals for the viewer's scope.
12. **Administrative support (ADM).** Staff book rooms and equipment, the Administrative office keeps official documents with retention rules, tracks contracts, permits and legal cases before they expire, and checks visitors in and out. Applicants with an on-site interview are already expected at the front desk.
13. **Buy and stock (LOG1).** A department sends a purchase request. The department head approves it, Finance checks the department's budget, and Procurement collects quotations (three from ₱50,000) and sends a purchase order to an accredited supplier (POs from ₱50,000 also need the Finance Manager). The storeroom receives the delivery, which updates stock at the PO price, and departments request items from the storerooms. Equipment is registered as an asset, issued to employees and maintained through work orders.
14. **Pay, bill and report (FIN).** The supplier's invoice must match the PO and the delivery (3-way match) before it is recorded. The Finance Manager approves the payment voucher and the cashier releases it, withholding the supplier's EWT. Payroll, claims and final pay arrive from HR already approved and only need to be released. Corporate customers are invoiced and their payments recorded with official receipts. Every one of these steps writes its own journal entry, so the trial balance, income statement and balance sheet are always up to date; see [LOG1 and FIN](docs/log1-fin.md).

---

## Modules and screenshots

Screenshots use demo data only (the `database/seeds/20261120_full_hr_seed.sql` seed plus a few sample applicants) and are taken as the demo account that would normally use each page. All images are in [docs/screenshots/](docs/screenshots/).

### HR1 Talent acquisition (7 modules)

| # | Module | What it does | Main users |
| --- | --- | --- | --- |
| 1 | Careers portal | Public job board with search, filters, job details, applicant accounts with password reset and auto sign-out when idle, online application with Quick apply, saved profile (resume, cover letter file, answers) and status tracking | Applicants |
| 2 | Requisitions and job postings | Manpower requests with approval; job postings with screening questions and open/close dates | Managers, recruiters |
| 3 | Applicant tracking | Pipeline board, interviews and scorecards, job offers with approval | Recruiters, interviewers |
| 4 | Pre-employment requirements and hire | Requirement upload, verification and waivers; one-step hire into HR3 | Recruiters |
| 5 | Onboarding | Checklist per new hire from templates, with owners and due dates | HR, IT, managers |
| 6 | Probation reviews | Month-3 and month-5 evaluations, regularization approval | Managers, HR |
| 7 | Recognition wall | Coworker thanks and recognition | Everyone |

| Careers portal | Applicant pipeline |
| --- | --- |
| ![Public careers portal with job search and job details](docs/screenshots/hr1-careers-portal.png) | ![Applicant pipeline board by stage](docs/screenshots/hr1-applicant-pipeline.png) |
| **Manpower requisitions** | **Job postings** |
| ![Manpower request form](docs/screenshots/hr1-requisitions.png) | ![New job posting form with screening questions](docs/screenshots/hr1-job-postings.png) |
| **Onboarding** | **Probation reviews** |
| ![Onboarding tasks for new hires](docs/screenshots/hr1-onboarding.png) | ![Probation reviews due](docs/screenshots/hr1-probation.png) |

### HR2 Talent development (6 modules)

| # | Module | What it does | Main users |
| --- | --- | --- | --- |
| 1 | Competency management | Competency library, position requirements, assessments and skill-gap report | Training officers, managers |
| 2 | Learning (LMS) | Courses with lessons, quizzes, pass marks, certificates and required courses | Everyone |
| 3 | Training management | Classroom sessions, participants and attendance | Training officers |
| 4 | Succession planning | Successors and readiness for key positions | HR, management |
| 5 | Employee self-service | Own summary, profile change requests, document requests (COE, BIR 2316, payslip copy with a verification code), payslips, benefits, government IDs and resignation | Every employee |
| 6 | Announcements and policies | Company-wide or department posts, PDF attachments, "I have read this" acknowledgment and a report of who has read it | Everyone; HR and managers post |

| Courses (LMS) | Self-Service home |
| --- | --- |
| ![Course catalog with required course](docs/screenshots/hr2-courses.png) | ![Employee self-service home](docs/screenshots/hr2-self-service.png) |
| **Competencies** | **Training sessions** |
| ![Competency library](docs/screenshots/hr2-competencies.png) | ![New training session form](docs/screenshots/hr2-training.png) |

### HR3 Workforce operations (8 modules)

#### HR3.1 Time and Attendance
**Local face recognition with Time Anomaly Detection**  

- **Face Recognition** (the main clock-in kiosk, `hr3/time-check/clockin-python.php`): backed by a small Python service (FastAPI) that runs **entirely on this computer**, with no Face++ or other cloud service, so no staff face leaves the machine. The browser follows the face with Google MediaPipe, which gives a real eye-closed score, so blinks are not missed with narrow eyes or glasses. It waits for a blink and a small head turn, then sends three frames. The service checks them again (MediaPipe) and recognises the employee by comparing face fingerprints (OpenCV YuNet + SFace) with every reference photo in one step, in well under a second. The kiosk shows a mirrored camera with a face oval, the three steps, a large Clock In / Clock Out button (or Enter), and a result card with the captured photo, the time and the shift or hours worked. It follows the app's light and dark mode, has a full-screen button, and keeps the screen awake. The old Face++ kiosk was retired: `hr3/time-check/clockin.php` and `hr3/time-check/clock.php` now open this page. Reference photos and clock-in photos are private files (`storage/private/hr`), shown only through `include/hr3-file.php`. See [Python face service](#python-face-service).
- Attendance logs: Clock In/Out, Breaks, Hours Worked, Photos, Remarks  
- Anomaly Detection: missing breaks, short/incomplete shifts, missing clock-ins/outs  
- PDF export for attendance logs and anomalies  
- Admin tools: manual clock in/out, filtering, date range selection
- <img width="800" height="600" alt="Screenshot 2025-12-31 at 3 28 18 PM" src="https://github.com/user-attachments/assets/4c4fc1f5-34ab-42ac-94ea-d40182f1b650"/>
---

#### HR3.2 Shift & Schedule Management
**Department-Based Scheduling with Discord Integration**  

- Assign shifts by department, role, week, and templates  
- View, filter, and download schedules  
- Monitor employees with no assigned shifts  
- **Staffing planner**: staff needed vs scheduled for the next 7 days in Housekeeping, Front Office and Food & Beverage, worked out from hotel occupancy, arrivals and banquet guests; suggests free employees and assigns their shifts in one click  
- Other departments check HR3 before giving someone work: a driver, room attendant, technician or trainee on approved leave cannot be assigned, and no shift gives an overtime warning  

- Employee shift requests: add, swap, remove, change schedule  
- **Discord Bot**: notifications for new shifts and request updates  
- Slash command `/request_shift` for employee requests  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 32 32 PM" src="https://github.com/user-attachments/assets/195e93df-d697-4ec1-a543-03617e47c633" />
---

#### HR3.3 Timesheet Management
**Admin Timesheet Review, Approval & Reporting**  

- Filter and view timesheets by employee, department, position, status, or date  
- Track total hours, overtime, undertime, break duration  
- Approve or reject timesheets individually or in bulk  
- Generate PDF reports for selected periods  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 33 34 PM" src="https://github.com/user-attachments/assets/112c6935-9354-45d2-b01c-cf9fecfa0e85" />

---

#### HR3.4 Leave Management
**Leave Tracking, Approval & Balance Management**  

- Assign leave with type, dates, reason, and optional attachment  
- **Half-day leave** (morning or afternoon) counts as 0.5 day from the balance  
- Manage leave requests: pending, approved, rejected  
- Track leave balances per employee and leave type  
- PDF reports of leave activity and balances  
- Monitor upcoming leaves  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 33 58 PM" src="https://github.com/user-attachments/assets/d32aef28-bbce-4d09-8be2-ccebe71fd49f" />

---

#### HR3.5 Claims & Reimbursement
**Expense Submission, Approval & Reimbursement Tracking**  

- Employee claim submission: event, currency, expenses, notes, attachments  
- Admin claim management: approve, reject, mark as paid  
- Track claim statuses: pending, approved, paid, rejected, cancelled  
- Automatic total calculations and PDF export  
<img  width="800" height="600" alt="Screenshot 2025-12-31 at 3 34 15 PM" src="https://github.com/user-attachments/assets/d7d8a9e4-1b9e-4f61-9759-dca2791ae1d0" />

---

#### HR3.6 User Management
**Account Administration, Security & PDF Protection**  

- Create accounts for employees who have none: pick the employee, take the suggested roles (from their department and position), then send an **invite link** by email (valid 48 hours) or, for staff without an email, give a **one-time password** (valid 72 hours) that must be changed at first sign-in. Admins create accounts for everyone; managers (`user.invite` with department scope) only for their own department and only roles that do not control accounts, settings or money  
- My profile: address, timezone and locale are saved at once; phone, personal email, preferred name and the emergency contact are asked for and a manager approves them. The employee record holds the real phone number and the account copy follows it  
- Monitor login activity: active vs inactive, success/failure logs  
- Security: Two-Factor Authentication (2FA), quick sign-in, failed login monitoring  
- Export protection: one-time passwords for PDF and Excel exports (see [Protected PDF and Excel exports](#protected-pdf-and-excel-exports))  
- Audit trail of every user action (see [Audit trail](#audit-trail))  
- Discord integration for notifications  
<img width="800" height="600" alt="Screenshot 2025-12-31 at 3 34 37 PM" src="https://github.com/user-attachments/assets/25e5b9c1-fc76-42ac-b77e-eeb259f85afa" />

---

#### HR3.7 HR Dashboard
**Centralized HR Overview & Analytics**  

- **RBAC-aware:** each person sees the dashboard for their scope (own, department or all) plus an *HR1–HR4 at a glance* row with only the cards their role allows  

- Key metrics: total employees, active employees, total claims, leave requests, attendance today, anomalies  
- Visual analytics: leave distribution, anomaly ratio, employee status, weekly attendance trend, leave request status, claims over time  
- Quick access to detailed modules  
- Export charts and reports as PDFs  
<img width="800" height="600" alt="Screenshot 2025-12-31 at 3 34 55 PM" src="https://github.com/user-attachments/assets/7dc694c7-2163-4f03-9b8b-9903060a0183" />

![HR3 department dashboard with the HR1–HR4 overview cards (manager view, demo data)](docs/screenshots/hr3-dashboard.png)

#### HR3.8 Overtime and Official Business
**File, approve and pay only approved overtime; excuse approved official business**  

- Employees file overtime with the date, start and end time (overnight supported) and the reason, before working it; emergencies can be filed up to 7 days after and are marked *filed late*  
- Managers approve their department and HR3 Admin approves everyone; nobody approves their own overtime, and a rejection needs a note  
- Approvers see the scheduled shift and the actual clock-in/out for that day next to each request  
- HR4 payroll pays only overtime covered by approved requests (payroll setting `overtime_requires_approval`); unapproved timesheet overtime is reported when payroll is computed  
- A request can no longer change once that date's payroll is approved or released  
- **Official business (OB):** whole day (uses the scheduled shift) or a time range, with destination and purpose; once approved it is not counted as absent, late or undertime and payroll does not deduct it, while attendance stays as clocked  
- Found under *HR3 · Operations → Overtime & OB* and as **File overtime** / **Official business** in Self-Service

### HR4 Compensation and HR intelligence (8 modules)

| # | Module | What it does | Main users |
| --- | --- | --- | --- |
| 1 | 201 file and government IDs | Job history (hire, transfer, promotion, salary change) and masked SSS, PhilHealth, Pag-IBIG, TIN and bank details | HR, payroll |
| 2 | Payroll and payslips | Payroll periods computed from HR3, contribution and tax tables with the employer share of SSS (with EC), PhilHealth and Pag-IBIG, compute → approve → release, printable payslips, yearly 13th-month run, the service charge shared by days worked (RA 11360), government remittance reports (also in FIN) and the year-end tax adjustment | Payroll officers, finance, employees |
| 3 | Loans and advances | Cash advances and salary loans with approval (FIN pays them out, payroll deducts the installments, final pay settles the rest) and SSS / Pag-IBIG loan amortizations ([details](docs/payroll-upgrades.md)) | Employees, payroll officers, finance |
| 4 | Compensation | Salary grades with ranges and salary adjustments with approval | HR, payroll |
| 5 | Benefits | Benefit plans (HMO, insurance), enrollment requests with dependents | HR, employees |
| 6 | Diagnostic scheduling | Annual physical exam / executive check-up: request → HR approval with an auto-generated referral slip emailed to the partner clinic → clinic confirmation, reschedule or transfer → routing slip upload → clinic SOA, with utilization and billing reports ([guide](docs/diagnostic-scheduling.md)) | Employees, HR |
| 7 | Separation and clearance | Resignation, approval, five-area clearance, final pay, Certificate of Employment | HR, department heads, IT, payroll, finance |
| 8 | HR analytics | Headcount, hires, separations, turnover, recruitment, HR3 and payroll figures by scope | HR, managers |

| Payroll rates and tax table | Salary grades |
| --- | --- |
| ![Payroll contribution rates and withholding tax table](docs/screenshots/hr4-payroll-rates.png) | ![Salary grades](docs/screenshots/hr4-salary-grades.png) |
| **My benefits** | **Resignation** |
| ![Benefit plans with enrollment](docs/screenshots/hr4-benefits.png) | ![Resignation form](docs/screenshots/hr4-resignation.png) |
| **HR analytics** | **Roles and permissions** |
| ![HR analytics, department view](docs/screenshots/hr4-analytics.png) | ![RBAC permission matrix](docs/screenshots/rbac-matrix.png) |

---

### ADM Administrative (4 modules)

The Administrative department sits in its own sidebar section, **ADM · Administrative**, with its own role, *Administrative Officer*.

| # | Module | What it does | Main users |
| --- | --- | --- | --- |
| 1 | Facilities reservation | Book rooms, function halls, equipment and vehicles; clash and capacity checks; approval; 7-day schedule | Everyone books; Administrative office approves |
| 2 | Documents and records | Official documents with access levels (All staff, Department, Restricted), version history, retention period and disposal, audited downloads | Administrative office; staff read what is shared with them |
| 3 | Legal management | Contracts, permits and licenses, and cases with expiry and deadline warnings, next actions, notes and linked documents | Administrative office; managers see their department |
| 4 | Visitor management | Hosts pre-register visitors; the front desk checks them in and out with a badge and the type of ID; the host is notified; visitor log | Everyone hosts; front desk manages |

### CORE1 Hotel, CORE2 Restaurant and LOG2 Fleet

Sidebar sections **CORE1 · Hotel**, **CORE2 · Restaurant** and **LOG2 · Fleet**, plus the **guest website** at `/booking/` (rooms with photos and live prices, restaurants and menu, events, online room and table requests that staff confirm; see [docs/booking-site.md](docs/booking-site.md)). Each guest charge, sale, deposit and fuel purchase posts its own FIN journal entry; restaurant bills and airport transfers go on the room folio; recipes take ingredients from LOG1 storerooms; banquets and staff share the ADM hall list. Details, ledger entries and a demo walkthrough: [docs/core1-core2-log2.md](docs/core1-core2-log2.md).

| Department | Modules |
| --- | --- |
| CORE1 Hotel | Front desk and folio (check-in, charges, payments, city ledger, check-out, night audit) · Reservations (availability, online requests, deposits, no-shows) · Rooms and rates · Housekeeping · Guests and feedback · Website (hotel details and photos for the guest website) · guest website and feedback pages |
| CORE2 Restaurant | POS · Kitchen display · QR orders (room service and table QR orders, QR codes, kiosks) · Tables and bookings · Menu and recipes (food cost) · Banquets and events |
| LOG2 Fleet | Trips (request, dispatch, drive, guest transfer fee) · Vehicles and drivers (registration, insurance, license, repairs) · Fuel and transport costs |

### LOG1 Logistics 1 (6 modules)

Sidebar section **LOG1 · Logistics**. The process and the accounting behind each step are in [docs/log1-fin.md](docs/log1-fin.md).

| # | Module | What it does | Main users |
| --- | --- | --- | --- |
| 1 | Suppliers | Supplier list with TIN, VAT status, EWT rate and terms; accreditation and blacklisting; on-time and quality rating from deliveries; contracts from ADM Legal; POs and bills | Procurement |
| 2 | Purchase requests | Department requests with estimated costs → department head → Finance budget check (blocked over budget unless a Finance Manager approves with a reason); prefilled from low stock | Every department head; Finance |
| 3 | Purchase orders and receiving | Quotations (3 from ₱50,000; a reason when not the cheapest), POs to accredited suppliers, Finance Manager approval from ₱50,000, partial and full receiving into a storeroom with quality rating | Procurement, storekeeper, Finance Manager |
| 4 | Warehouse and inventory | Stock per storeroom at weighted average cost, low-stock alerts, department issue slips charged to the department, counts, write-offs, transfers, opening stock, movement log | Storekeeper; departments request |
| 5 | Assets and maintenance | Asset register with book value, issue to and return from employees (blocks the HR4 clearance until returned), repair work orders with parts from stock, preventive maintenance schedule | Storekeeper and maintenance; everyone reports problems |
| 6 | Logistics documents | One register of PRs, POs, receiving reports, bills, issue slips and work orders; the chain from request to payment; attachments that can be filed in ADM Records | Logistics, Finance, department heads |

### FIN Financials (6 modules)

Sidebar section **FIN · Financials**. Every amount is posted by one shared function (`fin_post()` in [app/Fin/fin.php](app/Fin/fin.php)), so the books always match the modules.

| # | Module | What it does | Main users |
| --- | --- | --- | --- |
| 1 | Payables and payments | Supplier bills with a 3-way match (PO, delivery, invoice) or against the budget; one payment queue for suppliers, HR4 payroll, HR3 claims and final pay; approve, then release by bank transfer, check or cash with EWT withheld | Accountant, Finance Manager, cashier |
| 2 | Receivables | City-ledger customers with credit limits and terms, sales invoices with VAT, payments and deposits with official receipt numbers, voiding with a reversing entry | Accountant, cashier |
| 3 | General ledger | Hotel chart of accounts, journal with links to the source document, manual entries (prepared by one person, posted by another), reversals, account ledger with running balance | Accountant, Finance Manager |
| 4 | Budgets | Yearly budget per department and account; committed (approved requests, open POs) and spent (bills, payroll, claims); what used each budget; over-budget approvals | Finance Manager; department heads see their own |
| 5 | Financial reports | Summary, trial balance, income statement per department, balance sheet, AR and AP aging, VAT and BIR 2307 withholding per supplier | Finance |
| 6 | Government remittances | The monthly SSS R3, PhilHealth RF-1, Pag-IBIG MCRF and BIR 1601-C reports and the yearly BIR alphalist, in each agency's column layout, built from released payslips; the same page as HR4 *Payroll → Remittances*, shown in the FIN sidebar for Finance staff who do not run payroll | Finance, payroll officers |

---

## Roles and access (RBAC)

Access is controlled by roles. Each role holds permissions with a scope: **own** records, own **department**, or **all**. A person can hold several roles, and the widest scope wins. The sidebar, every page, global search, notifications, the dashboard and the chatbot all use the same permissions, so a link a person cannot use is not shown, and opening it directly returns *403 Access denied*.

| Role | Main access |
| --- | --- |
| Employee | Own attendance, shifts, leave, claims, overtime, official business, timesheets, payslips, documents, courses, benefits, resignation (every staff user has this role) |
| Manager | Own department's people, schedules, approvals (leave, overtime, official business, timesheets…), department announcements, interviews, probation reviews and analytics |
| Recruiter | Job postings, applicant pipeline, offers, requirements, hire |
| Interviewer | Only the interviews assigned to them |
| Training Officer | Courses, training sessions, competencies, succession |
| Payroll Officer | Payroll and 13th-month runs, salary adjustments, government IDs, document requests, leave balances for payroll |
| Finance | Cashier: releases payments in FIN (payroll, claims, final pay, suppliers), records collections, finance clearance |
| HR3 Admin | All HR3 records, HR3 clearance, document requests, company announcements |
| Administrative Officer | Facilities and bookings, documents and records, legal items, visitors and the front desk |
| Procurement Officer | Suppliers and accreditation, quotations, purchase orders |
| Inventory Officer | Receiving deliveries, storerooms and issue slips, stock counts, assets, work orders, Logistics clearance |
| Accountant | Supplier bills (3-way match), receivables, manual journal entries, the budget check on purchase requests |
| Finance Manager | Approves supplier payments, POs from ₱50,000, manual journal entries and over-budget spending; sets budgets |
| Front Desk Officer, Housekeeping Supervisor, Room Attendant | CORE1: front desk and reservations; cleaning plan and inspection; own rooms |
| Restaurant Supervisor, Restaurant Server, Kitchen Staff, Banquet Coordinator | CORE2: everything incl. voids and sales; POS and tables; kitchen display; banquets |
| Fleet Dispatcher, Driver | LOG2: vehicles, dispatch, fuel and costs; own trips |
| Admin / Super Admin | Everything; only Super Admin edits the permission matrix |

**Access comes from permissions only.** No page, endpoint or chatbot tool checks a role name or an "Admin / Manager / Employee" word. Pages that show a list three ways (everyone / my department / only me) ask `hr_view_scope('permission')` in [app/System/rbac.php](app/System/rbac.php), which answers `all`, `department` or `own`:

| Pages | Permission that decides the scope |
| --- | --- |
| Leave | `leave.approve` |
| Shifts | `schedule.manage` |
| Claims | `claims.approve` |
| Timesheets | `timesheet.approve` |
| Attendance and dashboard | `attendance.view` |
| Employees | `employee.view` |
| User and settings menus | `hr_admin_menu_scope()`: `user.manage` (all) manages accounts; department approvers can view |

A few checks that used to name a role now have their own permission, granted to the same roles, so access did not change (migration `20261220_permissions_only.sql`; tick them for any role in *Roles & Permissions → Matrix*):

| Permission | Decides | Held by |
| --- | --- | --- |
| `security.2fa.required` | 2FA required at sign-in; idle sign-out capped at 15 minutes | Super Admin, Admin, HR3 Admin, Finance, Finance Manager, Accountant, Payroll Officer |
| `system.settings.manage` | Settings → Session timeout | Super Admin |
| `report.password.manage` | Settings → PDF report password | Super Admin, Admin |
| `separation.clearance.hr3` / `.payroll` / `.finance` | Which clearance line a person signs | HR3 Admin / Payroll Officer / Finance |

Role names are still shown (header, audit trail, chat header), only never used to decide access. If permissions cannot be loaded, a page refuses instead of guessing. `tests/php/permission-scopes.php` (with `HR3_RBAC_DB_TEST=1`) checks every seeded role against what it could do before.

The Admin, Manager and Employee roles keep their old behavior, except that only `user.manage` (Admin, Super Admin) may edit or delete user accounts on *User Management → User Profile*; managers can only view it. Creating accounts needs `user.invite`: Admin and Super Admin for everyone, Manager for their own department. Likewise, saving an employee record (*Employee → Edit*) needs `employee.edit` (Admin, Super Admin) and others see it read-only within their `employee.view` scope; filing an attendance correction for an employee (*Time & Attendance → Corrections → File for an employee*) needs `attendance.correction.approve` for that employee; and changing absences or penalties needs `attendance.correction.approve` for all departments. Super Admin and HR3 Admin now get the HR view on HR3 pages, a Payroll Officer sees all attendance, and Finance approves and pays claims but sees only their own timesheets and attendance.

Demo accounts for each role (password `Demo@12345`) are listed in the [full HR testing guide](docs/full-hr-testing-guide.md#2-demo-accounts).

---

## Audit trail

Every change a user makes is recorded: adding, editing and deleting records, approvals and rejections, uploads, exports, sign-ins (including failed and blocked ones), sign-outs and session timeouts. This covers web pages and the API endpoints. Admins open it under **Administration → Audit Trail** (Roles & Permissions → *Audit trail*), or with the *Activity* link next to a user.

- **Who, what, where and when:** the person and their role, the module, a plain description (for example *Approved leave of Maria Santos (Nov 25 to Nov 27, 3 day(s))*), success or failure, IP address and device.
- **Before and after:** edits such as employee records and salaries show which fields changed, from what to what.
- **Filters and export:** user, module, action type (create, update, delete, approve, reject, login, logout), result, channel (web, mobile app, outside system) and date range, with PDF, Excel and CSV export.
- **Nothing secret is stored:** passwords, codes and tokens are saved as `[hidden]`; SSS, TIN, PhilHealth, Pag-IBIG and bank numbers keep only their last 4 characters.
- **Read-only:** entries cannot be edited or deleted from the system (a database trigger blocks changes). Old entries are removed after `AUDIT_RETENTION_DAYS` (default 365).
- **Complete by design:** every PHP page or endpoint either loads the shared bootstrap or `app/System/audit-request.php`, and a test fails if a new file forgets it.

Details: [docs/audit-trail.md](docs/audit-trail.md).

---

## Sign-in security

Staff sign in with a password, a **passkey** (Face ID, Touch ID, Windows Hello), Remember me, or **Quick / QR sign-in** approved from a phone that is already signed in ("Is this you?" shows the other browser first).

- **Locks:** per account and per IP address, separately. reCAPTCHA appears after 2 failures, and the page never reveals which accounts exist.
- **Second step:** 2FA by authenticator app on every password sign-in. It is **required** for admins and money roles. Without 2FA, a new browser needs an email code.
- **Sign-in & security** (profile menu) manages 2FA, passkeys, the sessions where you are signed in (sign out any of them) and your trusted browsers.
- **Alerts:** a sign-in from a new browser shows in the bell and sends an email with a one-time **This wasn't me** link that signs the account out everywhere.
- **Sessions:** a new session ID at every sign-in, hashed cookies, Remember me that detects copied cookies, and a "Still there?" warning before the 15-minute idle sign-out.

Details, rules and the live-server checklist: [docs/login-security.md](docs/login-security.md). `npm run test:e2e` checks every flow against the local database.

---

## Risky actions, two-person rules and alerts

On top of the sign-in, the system protects the actions that could do the most harm (migration `20261231_top5_security.sql`):

- **Confirm it's you.** Changing roles and permissions, creating or deleting users, approving or sending back payroll, posting or reversing journal entries, downloading a backup, changing security settings and your own 2FA, passkeys and devices first ask for your password or passkey. One confirmation lasts 5 minutes and the server checks it on every page. Five wrong tries block it for 15 minutes, even after signing out. The Claims lock and protected exports use the same check (`app/System/step-up.php`).
- **Two people for money.** Whoever prepared or approved a payment, or computed or approved a payroll, cannot release it. Payments of ₱100,000 or more wait for a second, different Finance approver. A changed payroll bank account waits for another HR person to confirm it, the employee is told, and the old account is used until then. The person who filed a purchase or manpower request cannot override its budget.
- **Manager PIN at the till.** Voiding a dish already sent to the kitchen or a whole order, restaurant discounts above 10%, hotel discounts above ₱1,000 or 10% of the balance, and every hotel refund need a different manager to type their username and six-digit PIN on the cashier's screen. Managers set the PIN in *Sign-in & security* (easy PINs are refused); 5 wrong tries lock it for 15 minutes. Receipts, folios and the *Voids, discounts and refunds* reports show who asked and who approved.
- **Approval limits.** *Settings → Approval limits* changes the two-approver amount and the discount limits above.
- **Security alerts.** Every audit entry is checked against a short list of rules: an account locked, password spraying from one IP, a powerful role given, someone else's 2FA removed, a backup downloaded, an export of more than 1,000 rows, a bank account change, money approved or released between 10 PM and 6 AM, failed Confirm-it's-you or manager PIN tries, and 5 voids or refunds by one person in a day. People with `security.alerts.receive` (Super Admin) get a bell, email or Discord message, at most once per 30 minutes per alert. *Settings → Security alerts* lists them with *Mark as checked*, and the dashboard shows unchecked High alerts.
- **Safe uploads.** JPG and PNG uploads, face photos and clock-in photos are saved again, which drops the GPS location and anything hidden in the file. PDFs with scripts, program launches or embedded files are refused, as are old `.doc` files and `.docx` files with macros or that unpack past 50 MB. Applicants keep up to 20 files and 30 MB, with 20 uploads an hour. When `clamdscan` is installed, uploads are also virus-scanned by the running ClamAV service.

The full security review and the live-server checklist are in [docs/security-audit.md](docs/security-audit.md).

---

## Protected PDF and Excel exports

Report tables across HR1–HR4, Administrative and System pages have **Export: PDF | Excel** buttons. The export contains every row that matches the current search and filters, not only the visible page. The Timesheet, Attendance, Shift and Audit Trail reports keep their own layout and use the same protection.

Each exported file gets its own export ID and a *Confidential* watermark with the name of the person who exported it, and is recorded in the audit trail. Admins choose the protection per report under **Settings → Export Protection**:

| Level | What happens | Default for |
| --- | --- | --- |
| No password | The file downloads straight away | Schedules, requisitions, postings, competencies, training, facilities, analytics |
| One-time password | A new random password locks this one file; it is shown once, with Copy and Download buttons | Personal data: attendance, leave, claims, employees, appraisals, applicants, records, legal, visitors, user accounts |
| One-time password + confirm identity | The person also re-enters their own login password first | Payroll, salary grades and adjustments, audit trail |

- Sharing a file's password opens only that file, never anyone's account. Send the file and the password separately.
- PDFs are locked directly. Excel and CSV files come inside a ZIP locked with AES-256; open it with 7-Zip or WinRAR (Windows), or The Unarchiver or Keka (Mac). The built-in Windows and Mac ZIP tools cannot open AES-locked files.
- If a password is lost, an admin can look it up in *Recent exports* on the same page; the lookup is recorded in the audit trail. Locked files can be downloaded by their creator for 24 hours.
- To give another page's tables export buttons, add the page to `hr_export_reports()` in `app/System/export.php`.

Details: [docs/report-exports.md](docs/report-exports.md).

---

## Help guides for staff

**Help** in the user menu opens *System Help* with 20 short step-by-step guides for the daily work: booking, check-in, the guest folio, check-out, night audit, housekeeping, the POS, the kitchen display, the manager PIN, clock-in, attendance corrections, leave, the timesheet cut-off, payroll, payslips and new accounts. Each guide follows the buttons and rules of its page, and people see only the guides for pages they can open (`public/include/system-help.php`).

---

## Install the database

Every department's tables are in **one database, `atiera_db`** ([docs/database.md](docs/database.md); until 2026-11-29 there were two, `hr3_maindbhr3` and `hr3_employeedbhr3`). Create it with `utf8mb4_general_ci`, import the schema snapshot `database/schema/atiera_db.sql`, then the files below, always **with `atiera_db` selected**: in phpMyAdmin click `atiera_db` first and then **Import**; with the `mysql` client run `mysql -u root atiera_db < <file>`. The SQL files have no `USE` line, so they go into the selected database:

1. `database/migrations/20261120_full_hr_modules.sql`: all HR1, HR2 and HR4 tables, roles, permissions and default settings.
2. `database/migrations/20261121_overtime_requests.sql`: the HR3 overtime requests table, its permissions and the payroll setting.
3. `database/migrations/20261121_rbac_access_fixes.sql`: access corrections for existing installations.
4. `database/migrations/20261121_self_service_upgrades.sql`: document requests, announcements, official business, half-day leave, 13th-month runs, applicant password reset and wider columns for encryption.
5. `database/migrations/20261121_administrative_module.sql`: the Administrative department (facilities, records, legal, visitors), its role and permissions.
6. `database/migrations/20261124_performance_appraisals.sql`: appraisal cycles, KPI goals, self-review and approval for regular employees.
7. `database/migrations/20261124_audit_trail.sql`: audit trail columns, indexes, the no-edit rule and the `audit.view` permission.
8. `database/migrations/20261124_export_protection.sql`: export protection settings and the export register.
9. `database/migrations/20261124_hr3_core_columns.sql`, then `database/migrations/20261124_hr3_core_tables.sql`: HR3 columns and tables that were missing from the schema file (sign-in columns such as failed tries, trusted devices and email codes, leave attachments, paid leave types, anomaly scores; sign-in logs, notifications, holidays, absences, office locations, email and Discord logs, system-health heartbeats). Needed on a new installation; on an existing database they change nothing.
10. `database/migrations/20261124_careers_quick_apply.sql`: saved applicant profile for Quick apply (resume, cover letter file and text, saved answers) and cover letter files on applications.
11. `database/migrations/20261127_logistics1_financials.sql`: LOG1 and FIN tables, the four new roles and their permissions, the hotel chart of accounts, five storerooms and the settings (VAT, PO approval and quotation limits). Payments released before this import are not copied into the ledger.
12. `database/migrations/20261128_core1_core2_log2.sql`: CORE1, CORE2 and LOG2 tables, nine roles and their permissions, three restaurant outlets and the hotel settings. It also moves ADM vehicles (and their future bookings) to LOG2.
13. `database/migrations/20261129_booking_site.sql`: public hotel and restaurant booking website fields and online table requests.
14. `database/migrations/20261130_booking_customer_accounts.sql`: optional customer sign-up, email verification and the guest booking dashboard.
15. `database/migrations/20261201_notification_role_alerts.sql`: the on/off switch per group (admins, managers, employees) in Settings → Notification Management. When a group is off, its new notifications also start with alerts off.
16. `database/migrations/20261202_hr3_notifications_in_php.sql`: removes the Shift & Schedule triggers that created notifications; the code now sends them (see `docs/hr3-notifications.md`). Import it after updating the code. The claim-total triggers stay.
17. `database/migrations/20261203_leave_notifications_in_php.sql`: removes the leave triggers that created notifications, and the group alerts trigger from earlier versions of migration 15; the code now does both. Import it after updating the code, or leave notifications arrive twice.
18. `database/migrations/20261204_claim_notifications_in_php.sql`: removes the claim triggers that created notifications; the code now sends them. Import it after updating the code. The claim-total triggers stay.
19. `database/migrations/20261205_timesheet_attendance_notifications_in_php.sql`: removes the last notification triggers (timesheet decisions and attendance issues); the code now sends them. Import it after updating the code. Only data rules stay as triggers: claim totals and the read-only audit trail.
20. `database/migrations/20261206_notification_upgrade.sql`: notification indexes, alerts by department (instead of the groups from migration 15), Bell / Email / Discord per department for each person, and personal copies of the old shared admin and manager notifications. Import it after updating the code; until then every department and preference counts as on.
21. `database/migrations/20261207_login_security.sql`: trusted browsers, signed-in sessions, passkeys, new-sign-in alerts and the Quick/QR sign-in approval columns (see [docs/login-security.md](docs/login-security.md)). Run `composer install` first (passkeys use `lbuchs/webauthn`). Everyone signs in once more afterwards.
22. `database/migrations/20261208_diagnostic_scheduling.sql`, if it is not in yet: HR4 diagnostic check-up scheduling ([docs/diagnostic-scheduling.md](docs/diagnostic-scheduling.md)).
23. `database/migrations/20261209_payroll_employer_shares.sql`: the employer share of SSS (with EC), PhilHealth and Pag-IBIG on every payslip, posted by FIN as 5110 Employer contributions.
24. `database/migrations/20261210_loans_cash_advances.sql`: cash advances, salary loans and SSS / Pag-IBIG loans deducted by payroll, paid out by FIN, settled from final pay ([docs/payroll-upgrades.md](docs/payroll-upgrades.md)).
25. `database/migrations/20261211_service_charge.sql`: the 10% service charge on restaurant bills and banquets, shared with covered staff by every payroll (RA 11360).
26. `database/migrations/20261212_remittances_year_end.sql`: the annual tax table, the year-end tax adjustment and the employer details for the remittance reports.
27. `database/migrations/20261213_approvals_inbox.sql`: My approvals, backup approvers and escalation ([docs/approvals.md](docs/approvals.md)).
28. `database/migrations/20261214_general_manager.sql`: the General Manager role and the Owner / GM dashboard ([docs/gm-dashboard.md](docs/gm-dashboard.md)).
29. `database/migrations/20261215_live_office_presence.sql`: the page each signed-in person has open right now, for the Live Office (one row per person, replaced on every new page, deleted at sign-out; no history).
30. `database/migrations/20261216_hr3_process_fixes.sql`: the HR3 rules ([docs/hr3-processes.md](docs/hr3-processes.md)): clock-in and overtime settings, the shift times and the office shift D, rest-day work, yearly leave balances, the claim endorsement step, holiday pay rules and the payslip lines.
31. `database/migrations/20261217_hr3_security_cleanup.sql`: registered kiosk devices, the office network setting and `employee_id` on attendance and timesheets. Then run `php tools/hr3-private-files.php --apply` once (moves old leave, claim and clock-in files to `storage/private/hr`) and restart the Python face service.
32. `database/migrations/20261218_hr3_workforce_flow.sql`: the HR3 flow ([docs/hr3-processes.md](docs/hr3-processes.md), "The HR3 flow"): attendance exceptions and corrections, the face match of each clock-in, the timesheet cut-off, roster publishing, leave blackout dates and the new HR3 settings. Then run `php tools/cron/attendance-exceptions.php` once a night.
33. `database/migrations/20261219_session_timeout.sql`: the `system_settings` table and the idle sign-out time the Super Admin sets in *Settings → Session timeout* (5–60 minutes, starts at 15; roles that must use 2FA never get more than 15).
34. `database/migrations/20261220_permissions_only.sql`: the permissions that replaced the old role-name checks (`security.2fa.required`, `system.settings.manage`, `report.password.manage` and the separation clearance lines), granted to the same roles, so nobody gains or loses access.
35. `database/migrations/20261221_qr_ordering.sql`: digital room service and QR table ordering ([docs/qr-ordering.md](docs/qr-ordering.md)): a QR key for every table and room, the guests' QR orders and the two QR settings. Open *Restaurant → QR orders → QR codes* once to make the codes, then print them.
36. `database/migrations/20261222_kiosk.sql`: self-service kiosks with the AI helper ([docs/kiosk.md](docs/kiosk.md)): the `guest_kiosks` table, kiosk food orders in the QR queue (take-out and the kiosk), the `Kiosk` source on POS bills and reservations, and the two kiosk settings. Add a kiosk in *Restaurant → QR orders → Kiosks* and open its link on the kiosk screen.
37. `database/migrations/20261223_chatbot_review.sql`: ATIERAbot answers people marked Incorrect and chose to share, the `chatbot.review` permission (Super Admin and Admin) and *Settings → ATIERAbot review* ([docs/chatbot.md](docs/chatbot.md), "Reviewing wrong answers"). Shared answers are deleted after 90 days by the daily `notification-reminders.php` job.
38. `database/migrations/20261224_calendar_feed.sql`: the private calendar link on *Shift → My schedule* ("Add to Google Calendar" and "Sync to device"). Google and phones cannot sign in, so each employee's link carries a random secret; it shows published weeks only and *Reset link* makes a new one. The link uses `BASE_URL` from `.env`, so it works only when that address can be reached from the internet.
39. `database/migrations/20261225_menu_item_photos.sql`: dish photos for *Menu and recipes*, shown on the QR menu, the kiosk, the POS, the kitchen display and incoming QR orders, with sample photos for the demo dishes.
40. `database/migrations/20261226_configurable_hr_types.sql`: configurable loan, benefit and separation types. Import after the loans, benefits, FIN accounts and separation tables exist. It seeds the current types and keeps historical labels intact.
41. `database/migrations/20261227_configurable_employment_types.sql`: configurable employment types in employee and recruitment forms. It preserves the built-in Probationary and Regular workflow roles while allowing other types to be added, deactivated and (when unused) deleted.
42. `database/migrations/20261228_configurable_dropdown_types.sql`: configurable appraisal, recognition, legal, restaurant, fleet, records, facilities, visitor, supplier, asset, banquet, competency, customer, announcement and housekeeping dropdown values. Import after all module tables have been created; it preserves built-in values used by system workflows.
43. `database/migrations/20261229_hr3_configurable_dropdowns.sql`: moves shift request and claim event types into Configurable dropdowns while keeping their existing IDs and HR3 rules. Import after `20261228_configurable_dropdown_types.sql`.
44. `database/migrations/20261230_rate_limits.sql`: attempt counts per IP address for the public forms (guest and applicant sign-in, forgot password, bookings, QR orders, kiosk, document checks, face clock-in; `app/System/rate-limit.php`). Until it is imported those forms keep only their per-session limits.
45. `database/migrations/20261231_top5_security.sql`: Confirm it's you, security alerts, the two-person rules for payments and bank changes, the manager PIN and the approval limits ([Risky actions, two-person rules and alerts](#risky-actions-two-person-rules-and-alerts)).
46. `database/migrations/20270101_attendance_corrections_one_table.sql`: attendance corrections in one table ([docs/hr3-processes.md](docs/hr3-processes.md), "Attendance corrections"): `source` (Employee, or HR entry: entered by an approver for someone else and approved at once) and `reason_type` (the reason chosen in the form). The Attendance log's manual clock-in form is gone: HR uses *Time & Attendance → Corrections → File for an employee*.
47. `database/migrations/20270102_profile_editing.sql`: the emergency contact on the employee record, profile change requests for it, and one phone number (the account copies the employee record's).
48. `database/migrations/20270103_user_invites.sql`: the new account flow (invite link or one-time password that must be changed at first sign-in), accounts without an email, and the `user.invite` permission (Admin and Super Admin for everyone, Manager for their department).
49. Optional demo data: `database/seeds/20261120_full_hr_seed.sql`, then `database/seeds/20261121_administrative_seed.sql` (adds `demo.adminofficer`), then `database/seeds/20261127_log1_fin_seed.sql` (adds `demo.procurement`, `demo.inventory`, `demo.accountant`, `demo.finmanager`, suppliers, stock, budgets and a customer), then `database/seeds/20261128_core_log2_seed.sql` (adds `demo.frontdesk`, `demo.housekeeping`, `demo.attendant`, `demo.restaurant`, `demo.server`, `demo.cook`, `demo.banquet`, `demo.dispatcher`, `demo.driver`, rooms, a menu, a wedding, vehicles and trips). Then, after every migration above, `php database/seeds/20261214_operations_seed.php`: two months of hotel stays, restaurant bills, banquets, attendance, loans and released payrolls made by the system's own code, plus `demo.gm` (General Manager), for the GM dashboard, service charge, loans, remittances and My approvals. Remove them later in reverse order: `php database/seeds/20261214_operations_seed.php --remove`, `20261128_core_log2_seed_remove.sql`, `20261127_log1_fin_seed_remove.sql`, `20261121_administrative_seed_remove.sql`, then `20261120_full_hr_seed_remove.sql`.

Then run `php tools/encrypt-sensitive-data.php --init` once. It creates the encryption key `HR_DATA_KEY` in `.env` and encrypts the government ID and bank numbers already stored. **Back up that key with your database backups and copy it to the production server's `.env`**: without it the encrypted numbers cannot be read.

Then sign in with your Admin account and assign roles under *System → Roles & Permissions*. Run `php tools/cron/hr1-retention.php` daily to delete applications rejected more than a year ago, as the applicant consent text promises. Run `php tools/cron/notification-reminders.php` every morning (onboarding reminders, and old notifications deleted: read after 180 days, unread after a year) and `php tools/cron/discord-notifications.php` every minute (Discord DMs). Run `php tools/cron/approval-escalations.php` every morning (approvals waiting more than 3 days go to the company-wide approvers). Run `php tools/cron/lost-found-expiry.php` every morning (found items nobody claimed within 180 days go to the disposal approvers, [docs/lost-and-found.md](docs/lost-and-found.md)). Run `php tools/cron/attendance-exceptions.php` every night after midnight (absences, timesheets and attendance exceptions of the last 3 days, compared with the schedule). Run `php tools/cron/backup-database.php` every night: it saves an encrypted copy of `atiera_db` (14 daily and 8 weekly copies are kept) and restores it into a test database to prove it works ([docs/backups.md](docs/backups.md)). *Settings → Monitoring & maintenance → Scheduled jobs* shows when each job last ran and how it went (saved in `storage/logs/cron_status.json`), and marks a job **Late** when it has not run on time, which usually means cron is not set up or has stopped. The Super Admin (`system.settings.manage`) can press **Run now** on any job except the every-minute Discord job.

Every push to `main` is checked by GitHub Actions ([.github/workflows/ci.yml](.github/workflows/ci.yml)). It runs a PHP syntax check of every file, `npm test` and the offline PHP checks. It also installs a brand-new `atiera_db` from the schema, every migration (twice) and every demo seed, then backs it up and restores it. On that database it runs the [department flow tests](docs/database-flow-tests.md): each department's main process with the demo accounts (purchase-to-pay, hotel stay, restaurant orders, fleet trips, hiring, training, facilities and visitors), rolled back afterwards.

---

## AI chatbot functions and role permissions

ATIERAbot is the assistant for every user of the whole system, not only HR3. It uses Groq to understand questions, permission-scoped tools for current records in every module (HR3 tools, plus `get_module_records` for HR1, HR2, HR4, Administrative, overtime and official business, LOG1, FIN, CORE1, CORE2 and LOG2), and local documents for guidance (how to apply, onboarding, courses, payslips, benefits, resignation, facilities, records, legal, visitors). It links only the pages the user's role can open. It also answers general questions (general knowledge, writing, translation, math) but never presents them as company policy or system data. The chatbot displays the user's access scope below its header. **More** contains guided workflows such as leave submission, attendance correction, claim drafts, onboarding and CSV exports.

Permissions follow the same RBAC as the pages (*System → Roles & Permissions*), reloaded from the database on every message (`app/Services/Chatbot/ChatbotAccess.php`). Each tool uses the scope of its own permission: for example attendance answers use `attendance.view`, leave answers `leave.view`, and each module dataset the permission of its page. So a Payroll Officer sees attendance for all departments but only their own schedules, and Super Admin sees everything. Asking the AI to act as an administrator does not grant access. In the table, **Admin** means any role with all-department `leave.approve` and `schedule.manage` (Super Admin, Admin, HR3 Admin), and **Manager** a role with department scope. Department scope without a verified department falls back to the user's own records. If RBAC cannot be loaded, the old role names are used (Admin, HR Admin, HR3 Admin = all; Manager = department).

The chatbot returns business amounts (budgets left, purchase order and bill totals, invoice balances, sales, stock value, fuel and cash balances), with sums over all matching records. It never returns salary or pay amounts, claim or final-pay amounts, contract values, contact details of employees, guests, suppliers or customers, government IDs, TIN or bank details, resumes or private comments; it links the page instead. Guest names are shown to front-office roles only.

| Module data (read only, `get_module_records`) | Employee | Manager | Admin / specialist role |
| --- | --- | --- | --- |
| HR1: job openings, recognition wall | Published / wall | Same | All postings (recruiters) |
| HR1: requisitions, applications, interviews, job offers | No (interview panel seats only) | Department | All (Recruiter, Admin) |
| HR1: onboarding tasks, probation, appraisals | Own | Department | All |
| HR2: courses, enrollments, training, competencies, document and profile requests | Own | Department | All (Training Officer, HR) |
| HR2: succession plans | No | Department | All |
| HR2: announcements | For everyone + own department | Same | Same |
| HR3: overtime, official business | Own | Department | All |
| HR4: payslips (no amounts), benefits, separations | Own (released payslips) | Department (separations) | All (Payroll Officer, Admin) |
| HR4: payroll periods, headcount | No | Department headcount | All |
| ADM: facilities and booking schedule | Yes, plus own bookings | Same | All (Administrative Officer) |
| ADM: records, legal matters, visitors | All-staff records, own visitors | Department records and legal | All (Administrative Officer) |
| LOG1: purchase requests, purchase orders, stock levels, suppliers, work orders | Own requests and work orders | Department requests, orders and budget | All (purchasing, storekeeper, Finance) |
| FIN: budgets, payments (employee pay hidden), supplier bills, receivables, cash position | No | Department budget | All (Accountant, Finance Manager) |
| CORE1: rooms, occupancy, reservations, housekeeping tasks, guest feedback | Room attendants: own rooms | Same | All (Front Desk Officer, Housekeeping Supervisor) |
| CORE2: sales per day, open orders, menu, banquets | Servers and kitchen: open orders, menu | Same | All (Restaurant Supervisor, Banquet Coordinator) |
| LOG2: trips, vehicles, fuel | Own requests; drivers their trips | Department requests | All (Fleet Dispatcher) |

| Chatbot function | Employee | Manager | Admin |
| --- | --- | --- | --- |
| Read schedules, attendance, balances, leave, claims and timesheets | Own records | Own or department | Own or all departments |
| Employee directory, account statistics and login activity | Own permitted details | Department | All permitted details |
| Read holidays and system guidance | Yes | Yes | Yes |
| Submit a leave request | Own; Pending | Own or department; Pending | Any employee; Pending |
| Cancel Pending leave | Own | Own or department | Any employee |
| Approve Pending leave | No | Department | Any employee |
| Request an attendance correction | Own | Own or department | Any employee |
| Approve/reject an attendance correction | No | Department; another person's request | All departments; another person's request |
| Create a reimbursement draft | Own | Own or department | Any employee |
| Create an onboarding checklist | No | Department | Any employee |
| View onboarding tasks / mark a task complete | Own | Own or department | Any employee |
| Download attendance, schedule, leave or timesheet CSV | Own | Own or department | Own, named department or all departments |
| Create holidays and shift types | No | No | Yes |
| Assign an existing shift across selected dates/weekdays | No | Department | Any employee |

### Reading records and guidance

- **Schedules:** today, tomorrow, yesterday or custom date ranges; assigned shifts, off days, shift times and employees without shifts.
- **Attendance:** clock-in/out, recorded hours, anomaly categories, and scheduled workdays without clock-in. Missing records are not treated as confirmed absences or approved days off.
- **Leave:** allocated/used/remaining balances, request dates, statuses, pending requests and request numbers.
- **Claims:** claim references, draft/submission status and creation dates. Amounts and attachments remain on the Claims page.
- **Timesheets:** periods, hours, overtime, undertime, late minutes and approval status.
- **People and accounts:** scoped employee directory, department/position counts, verified-account statistics and permitted login activity.
- **Holidays, navigation and help:** current holiday records, verified internal page links, local application guides, and verified Manila date/time. Missing company policies are identified as unavailable.
- **Workflow tracking:** correction request IDs/status/review notes, onboarding checklist IDs/task numbers/due dates/completion, and claim draft references. Request lists show up to 50 recent records and disclose truncation.

Common personal questions such as “My shift today,” “My leave balance,” “My pending leave,” “My claims” and “My timesheet” read fresh system data without using AI capacity. English and Tagalog aliases are supported. Custom questions and guided actions use AI tool calls. Saved answers retain their original timestamp; ask again for refreshed records.

### Making a change through chat

1. Describe the action. The chatbot asks for missing names, dates, types, reasons, shift hours or task details and looks up actual available choices.
2. Review the server-generated preview. It lists the exact employee, dates, values and affected records.
3. Select **Confirm change** to apply it, or **Cancel** before confirmation. Typing “yes” alone does not save a change.
4. Read the completion message and returned draft reference or workflow ID. Refresh the related module page to view the updated records.

Previews expire after ten minutes. Confirmation reloads the current account permissions and rechecks the underlying records. Duplicate confirmations return the saved result instead of repeating the write. Every successful change is recorded in `user_audit_logs`; related writes roll back together on failure. Saved previews cannot be executed from chat history. After an interrupted confirmation, retry the same confirmation button to retrieve or finish that action safely.

| Workflow | Example message | Result after confirmation |
| --- | --- | --- |
| Holiday creation | “Add Founding Day on November 17–19, 2026, using [an existing holiday type].” | Creates the listed holiday dates; an existing holiday type and explicit name are required. |
| New shift type | “Create shift D, Day Shift, 09:00–18:00, break 60 minutes, not overnight.” | Creates the new unique shift code and hours. |
| Weekday assignment | “Assign shift D to Charles Pura from November 1–30, 2026, Monday to Friday only.” | Adds the selected weekdays; lists existing identical assignments as unchanged and blocks conflicting schedules, off days, approved leave or overnight overlap. |
| Leave submission | “Request Test Vacation leave from November 20–21, 2026, for personal time.” | Creates Pending leave after type, gender, balance, maximum-day and overlap checks. Uses calendar days, including weekends. Managers/admins still need a separate approval action. |
| Leave approval | “Approve Charles Pura’s pending leave covering November 17, 2026.” | Approves one matching Pending request and deducts its stored days once. The preview shows the entire request even if the message mentions one included date. |
| Leave cancellation | “Cancel my pending leave request #123.” | Changes only a Pending request to Cancelled; used days are unchanged. Approved leave uses the existing Leave page workflow. |
| Attendance correction request | “For November 10, 2026, request my clock-out to be corrected to 2026-11-10 17:00 because I missed clocking out.” | Creates a Pending correction request and returns its workflow ID. Attendance stays unchanged until another reviewer approves. |
| Attendance correction review | “Approve correction [workflow ID]; I verified the times.” | An authorized independent reviewer applies the requested timestamps and recalculates hours using recorded breaks, or rejects without altering attendance. Stale attendance and incomplete/conflicting breaks require review. Existing timesheet summaries still follow the normal Timesheet sync process. |
| Reimbursement draft | “Create a reimbursement draft for Test Transport, PHP, for my work-related transport.” | Creates an Initiated claim and returns its reference. Add expense lines, amounts and attachments on the Claims page before submitting. |
| Onboarding checklist | “Create a first-day checklist for Charles Pura: read the staff guide by November 20, 2026, and complete orientation by November 21, 2026.” | Stores assigned tasks and due dates; returns the checklist ID. It does not create accounts or send messages. |
| Onboarding completion | “Complete task 1 in onboarding checklist [checklist ID].” | Marks that task complete; the checklist becomes Completed when every task is complete. |
| CSV report | “Generate my attendance CSV for November 1–30, 2026.” | Generates a Download CSV button immediately; no change confirmation is needed for an export. Managers can request department reports; admins can name a department or request all accessible employees. |

CSV exports include at most 1,000 rows across at most 366 calendar days and require a narrower request if the result is larger. Exports use the same role scope as chat records, exclude private contact details, photos, claim amounts and attachments, and neutralize spreadsheet formulas. CSV contents are not copied into saved chat history. Existing password-protected PDF/report downloads retain their normal module workflows.

### Chatbot screenshot

The screenshot below uses the actual chatbot component and inert demo data. It demonstrates the Admin scope label and a shift preview with confirmation controls; it is not evidence of a saved HR change.

![ATIERAbot Admin scope and shift creation preview, using demo data](docs/screenshots/chatbot-actions.png)

Employee self-service shows its own scope and available workflows. This example prepares a reimbursement draft:

![ATIERAbot Employee scope and reimbursement draft preview, using demo data](docs/screenshots/chatbot-employee.png)

### Chatbot setup and verification

Configure the server-side `GROQ_API_CHATBOT` key and optionally `GROQ_CHATBOT_MODEL` and `GROQ_CHATBOT_FALLBACK_MODEL` (default `openai/gpt-oss-20b`; `none` disables it). Apply the additive workflow migration once before using attendance corrections or onboarding:

```sh
php tools/migrate-chatbot-workflows.php
```

That CLI helper uses the configured local main database. For another deployment, apply `database/migrations/20261113_chatbot_workflows.sql` to its main HR database with that deployment's database credentials. It creates only `chatbot_workflows`; it does not replace existing HR tables. The schema snapshot predates this table, so new installations need the migration too. Chatbot confirmations continue to use the existing `user_audit_logs` table.

```sh
npm test
HR3_CHATBOT_ACTION_DB_TEST=1 php tests/database/chatbot-actions-database.php
HR3_CHATBOT_ACTION_DB_TEST=1 php tests/database/chatbot-workflows-database.php
```

Measure answer quality against the real AI with canned HR data (no employee records are sent):

```sh
php tools/chatbot-eval.php
```

It scores tool choice, answer content, cited sources and safe behavior, and saves a report in `storage/reports/`. See [Responsible AI in ATIERAbot](docs/chatbot-responsible-ai.md) for privacy, human oversight and evaluation details.

The database fixtures write only connection-local temporary tables; existing HR records are untouched. Regenerate the screenshot HTML with `php tests/php/chatbot-preview.php > /tmp/atiera-chatbot-preview.html` and capture it with an isolated browser profile. See [the chatbot technical guide](docs/chatbot.md) for provider limits, shared capacity, retrieval, audit behavior and other configuration.

## Technologies & Deployment

### Front-End
- **HTML, CSS, JavaScript**  
- **Tailwind CSS** for responsive UI  

### Back-End & API
- **PHP** for server-side logic and custom APIs  
- **Composer** with **mPDF** (password-protected PDFs) and **PhpSpreadsheet** (Excel exports in AES-256 ZIP files)  
- **Google reCAPTCHA** for form security  
- **Google Authenticator (PHP)** for 2FA  

### Authentication & Database
- **Firebase Authentication** for secure login and sessions  

### Notifications & Integrations
- **Discord Bot API** for shift notifications and requests  

### Deployment & Workflow
- Hosted on **https://manage.indevfinite.com/**  


This suite provides a **complete HR management solution** for HR3 Atiera Hotel & Restaurant, ensuring:

- Accurate attendance tracking  
- Efficient scheduling and shift management  
- Streamlined leave and claims processing  
- Secure user authentication, a complete audit trail and password-protected exports  
- Centralized HR analytics for informed decision-making  



## Local development

The browser-facing application lives in `public/`. Shared PHP code, configuration, templates, database files and dependencies live outside that web root:

```text
AtieraHotelAndRestaurant/
├── app/                # Controllers, services, middleware and shared helpers
├── bootstrap/          # Application initialization and filesystem paths
├── config/             # Private configuration and database connections
├── database/           # SQL schema
├── docs/               # Architecture and deployment guides
├── lib/                # Bundled PHP libraries and legacy export dependencies
├── public/             # Apache DocumentRoot: pages, APIs, assets and existing media
├── resources/          # Views, Tailwind source and chatbot knowledge
├── storage/            # Private generated reports, caches and logs
├── tests/              # Regression checks and presentation fixtures
├── tools/              # CLI diagnostics, demo tooling and scheduled jobs
├── vendor/             # Composer dependencies
└── node_modules/       # Local frontend build dependencies
```

Set Apache's **DocumentRoot to `AtieraHotelAndRestaurant/public`** and enable its `.htaccess` rules. A ready-to-adapt XAMPP virtual-host example is in [docs/apache-vhost.conf](docs/apache-vhost.conf); see [public-folder deployment](docs/public-root.md) for setup and verification. The repository `.htaccess` also preserves existing `http://localhost/AtieraHotelAndRestaurant/` URLs when XAMPP still serves the parent `htdocs` directory. Pages keep their existing URLs such as `/shared/user/profile.php` and `/api/chatbot-api.php`; do not add `public` to application links.

```sh
composer install
npm ci
npm run build:css
npm test
```

The second Composer command installs the existing legacy shift exporter's separate dependencies.

All passwords, API keys and database settings live in `.env`, never in the code. Copy [.env.example](.env.example) to `.env` and fill it in. On your own computer set `APP_ENV=local`; this turns on local conveniences (the `LOCAL_DB_*` database settings, no reCAPTCHA, email links shown on screen). On the live server set `APP_ENV=production`, or leave it out, so the `PROD_DB_*` settings and every login check apply. The environment is never guessed from the web address. The one database is `atiera_db` and its schema snapshot is `database/schema/atiera_db.sql`; dependency installation does not create or migrate the database. Keep environment files and service account keys out of source control and outside `public/`.

Tailwind source lives in `resources/css/tailwind.css`; the build writes `public/assets/css/tailwind.css`. `config/assets.php` declares browser URLs relative to the public root, in load order. Use `app_path()` for private project files, `app_public_path()` for browser files on disk, and `app_storage_path()` for runtime files. These helpers create filesystem paths, not URLs.

`public/index.php`, `logout.php`, chat-history files and `app-shell.php` remain thin adapters to controllers in `app/Http/Controllers/`. Existing feature pages and API handlers live in their corresponding folders inside `public/`. Put new shared business behavior in `app/`, templates in `resources/views/`, and browser files in `public/assets/`.

The PHP process needs write access to `storage/cache/mpdf/`, `storage/reports/`, `storage/private/exports/` (protected exports, kept 24 hours) and existing upload directories under `public/`. Existing uploads and pictures retain their relative URL and database paths. Public placement does not require login for media downloads; page and API access remains controlled by each handler's session and role checks. See [security notes](docs/security.md) for existing upload-access limitations.

Workspace navigation uses `app/System/page-response.php`, `public/assets/js/navigation.js` and `page-runtime.js`. Keep shared assets in manifest order, add new UI destinations to the existing navigation allowlist, and use `data-native-navigation` for full-document flows. See [UI architecture](docs/ui-architecture.md) for lifecycle and fallback rules.

Scheduled email processing now runs as `php tools/cron/email-notifications.php`; update any external cron entry that used `shared/settings/cron_email_notifications.php`. Diagnostics in `tools/` may contact external services or send mail and should only be run deliberately in development.

### Code style

Every PHP file follows [PSR-12](https://www.php-fig.org/psr/psr-12/), the standard style of modern PHP, checked by [PHP CS Fixer](https://cs.symfony.com/) with the rules in [.php-cs-fixer.dist.php](.php-cs-fixer.dist.php). Editors that read [.editorconfig](.editorconfig) (VS Code with the EditorConfig extension, PhpStorm) use the same indentation and line endings automatically.

```sh
composer tools:install   # once: installs PHP CS Fixer in tools/php-cs-fixer, apart from the app's packages
composer lint            # check the style; CI runs this on every push and pull request
composer lint:fix        # fix the style in place
```

The fixer only changes layout (spaces, indentation, braces, blank lines), never what the code does. The one-time reformat of the whole codebase is listed in [.git-blame-ignore-revs](.git-blame-ignore-revs), so `git blame` still shows who last changed each line's code; run `git config blame.ignoreRevsFile .git-blame-ignore-revs` once in your clone (GitHub does this automatically).

### Python face service

The **Face Recognition** tab, the sign-in page's "Face recognition" link and the clock-in shortcuts open `hr3/time-check/clockin-python.php`, which needs the service in `python/face_service/` to be running.

**Turning it on and off.** The Super Admin uses the **Face recognition** card on Settings → System Health (Turn on / Turn off, with a 🟢/🔴 status). The page only saves the switch (`face_service_enabled` in `system_settings`); it never starts a program itself, because Apache runs as another user (`daemon`) that cannot use the service's `.venv`. A small helper, `python/face_service/watch.sh`, does the starting and stopping. macOS runs it in the background whenever you are signed in. It checks the switch every 5 seconds through `tools/face-service-switch.php` and starts `start.sh` or stops the service to match. Install the helper once:

```sh
python/face_service/install-autostart.sh     # once; uninstall-autostart.sh removes it
```

After that nobody needs Terminal. The switch is ON unless someone turns it off, so the service also starts after a restart. While it is off, the kiosk says so and staff ask HR to enter the attendance. Output goes to `storage/logs/face_service.log`. Running `python/face_service/start.sh` by hand in Terminal still works too.

The first run creates `.venv`, installs the packages (FastAPI, Uvicorn, MediaPipe, which brings OpenCV and NumPy) and downloads three model files (about 43 MB) into `python/face_service/models/`. It also downloads MediaPipe's browser files (about 10 MB) into `public/assets/vendor/mediapipe/`, so the clock-in page loads them from this computer instead of from the internet; until then the page uses the internet copy. Each download is checked against its SHA-256, and none of these files are in git. After that it starts in a few seconds. Running it again while it is already running just says so.

It listens on `127.0.0.1:5001` only and reads `.env`: `FACE_SERVICE_TOKEN` (a random secret of at least 24 characters that PHP sends with every request) and, optionally, `FACE_SERVICE_URL` and `FACE_MATCH_THRESHOLD` (default 0.40). When the service is turned off or not running, the kiosk says so and asks staff to have HR enter the attendance.

| Model | Job | Licence |
|---|---|---|
| OpenCV YuNet | finds faces | MIT |
| OpenCV SFace | turns a face into 128 numbers; two photos of one person give similar numbers | Apache 2.0 |
| Google MediaPipe Face Landmarker | eye-closed scores and face points for the live check (browser and server) | Apache 2.0 |

How a clock-in works:
1. The browser keeps three frames: eyes open, the blink, and the turned head.
2. `verify-python.php` sends them to the service with the list of reference photos.
3. The service finds the one face in each frame and measures the eyes and the head angle. It checks that the eyes are open, then closed, that the head turned, and that all three frames show the same person.
4. It compares the main frame's fingerprint with every employee's. The best match must reach the threshold and clearly beat the next person.
5. PHP then applies the clock-in rules from `app/Hr3/TimeCheck/face-attendance.php` ([docs/hr3-processes.md](docs/hr3-processes.md)): clock-in from 30 minutes before the shift until it ends (late minutes are recorded), clock-out also after the end of a shift and the next morning of an overnight shift.

Reference photos are turned into fingerprints once and saved in `python/face_service/data/` (not in git); a changed photo is read again. The live check stops printed photos and photo swaps. A video replayed on a phone screen could still pass, and a dedicated anti-spoofing model would be the next step for that.

The service's tests use a fake engine and run inside `npm test` once the `.venv` exists. With the models downloaded, they also run the real models on the staff reference photos:

```sh
cd python/face_service && .venv/bin/python -m unittest discover -s tests -t .
```

## Running with Docker

Docker runs the app without XAMPP: PHP 8.2 + Apache (serving `public/`), MariaDB 10.11 and phpMyAdmin.

```sh
docker compose up -d --build
```

| Service    | URL                    |
|------------|------------------------|
| HR3 app    | http://localhost:8080  |
| phpMyAdmin | http://localhost:8081  |
| MariaDB    | `127.0.0.1:3307` (user `root`, no password) |

- On the first start, MariaDB creates `atiera_db` and loads `database/schema/atiera_db.sql` and then `database/migrations/*.sql` into it. That only happens while the `db-data` volume is empty. To reload the schema from scratch, run `docker compose down -v` (this **deletes** the Docker database), then `docker compose up -d`.
- The project folder is mounted into the container, so code edits show up immediately. `.env`, `firebase-admin-key.json` and `vision-api-sa.json` are read from the project root as usual. They are excluded from the image.
- The app reaches the database as `localhost` through MariaDB's shared Unix socket, so the `LOCAL_DB_*` settings in `.env` work unchanged. The `.env` must contain `APP_ENV=local` (see [.env.example](.env.example)); without it the app uses the production settings.
- Change ports with `HR3_HTTP_PORT`, `HR3_PMA_PORT` or `HR3_DB_PORT`, e.g. `HR3_HTTP_PORT=9000 docker compose up -d`.
- Missing `vendor/` folders are installed automatically when the container starts. Run CLI tools inside the container, e.g. `docker compose exec app php tools/migrate-chatbot-workflows.php`.
- Logs: `docker compose logs -f app`. Stop: `docker compose down`.
