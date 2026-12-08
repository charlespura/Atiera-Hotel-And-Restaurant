# Project architecture

The system uses PHP pages with shared application code, views and assets. Workspace navigation keeps the sidebar, global search and chatbot in the current document while replacing page content, without an iframe. Feature URLs remain unchanged through handlers under `public/` so bookmarks, forms, AJAX calls, integrations continue to use the same endpoints. Feature handlers retain their existing queries, permissions and form processing.

## Folder responsibilities

| Location | Responsibility |
| --- | --- |
| `app/Http/Controllers/` | Implementations behind the public login, logout, chat-history, configuration, help, error and legacy navigation URLs, and behind modules already split into controller, service and view (`Payroll/`, `Leave/`, `Claims/`, `Employee/`, `Overtime/`, `Shift/`, `Timesheet/`, `TimeAttendance/`, `TimeCheck/`, `Recruitment/`, `Applicants/`, `Onboarding/`, `Recognition/`, `Performance/`, `Learning/`, `Training/`, `Competency/`, `Succession/`, `Benefits/`, `Compensation/`, `Loans/`, `Separation/`, `Staffing/`, `Analytics/`, `Fleet/`, `Administrative/`, `Hotel/`, `Restaurant/`, `Financials/`, `Logistics/`, `Rbac/`, `Approvals/`, `Announcements/`, `Ess/`, `Executive/`, `Diagnostics/`, `Settings/`, `User/`; see [Modules split into controller, service and view](#modules-split-into-controller-service-and-view)). |
| `app/Hr4/Payroll/` | HR4 payroll rules as namespaced classes (`Atiera\Hr4\Payroll`): payroll runs, rates, remittance reports and service charge. |
| `app/Hr3/Leave/` | HR3 leave pages' data and rules (`Atiera\Hr3\Leave`): requests, blackouts, the calendar, balances and leave types, over the leave rules in `app/Hr3/Leave/leave.php`. |
| `app/Hr3/Claims/` | HR3 claims pages' data (`Atiera\Hr3\Claims`): claims by employee, one claim with its expenses and receipts, budgets, and claim expense types. The claim rules stay in `app/Hr3/Claims/claims.php`. |
| `app/Shared/Employee/` | Employee master data (`Atiera\Shared\Employee`): the staff list, adding and changing employees, departments and positions, employment types, job history, government IDs and the payroll bank account. |
| `app/Hr3/Overtime/` | HR3 overtime and official business requests (`Atiera\Hr3\Overtime`): filing, cancelling, approving or rejecting a request, and the lists the pages show. The shared request rules (payroll lock, filing window, day context) stay in `app/Hr3/requests.php`. |
| `app/Hr3/Shift/` | HR3 shifts and schedules (`Atiera\Hr3\Shift`): the shift list, request statuses, holidays and holiday types, the roster grid and My schedule, auto-balance, the no-shift list, the department schedule list and the shift request lists. The schedule, roster and shift request rules stay in `app/Hr3/time.php`, `roster.php` and `shift-requests.php`. |
| `app/Hr3/Timesheet/` | HR3 timesheets and the HR3 dashboard data (`Atiera\Hr3\Timesheet`): the timesheet list, decisions and downloads, the pay-period review, the timesheet report and the cut-off page data. The timesheet, cut-off and dashboard rules stay in `app/Hr3/time.php`, `app/Hr3/Timesheet/cutoff.php` and `app/Shared/dashboard.php`. |
| `app/Hr3/TimeAttendance/` | HR3 time and attendance (`Atiera\Hr3\TimeAttendance`): the attendance rules, absences (manual absences, detection, the list), the exceptions inbox list and check, the correction lists, break in / break out and the attendance log table. The absence, exception and correction rules stay in `app/Hr3/TimeAttendance/exceptions.php` and `app/Hr3/time.php`. |
| `app/Hr3/TimeCheck/` | HR3 clock-in places (`Atiera\Hr3\TimeCheck`): office locations and the clock-in office network. Kiosk devices stay in `app/Hr3/TimeCheck/kiosk.php`; the face clock-in rules stay in `app/Hr3/TimeCheck/face-attendance.php`. |
| `app/Hr1/Recruitment/` | HR1 recruitment (`Atiera\Hr1\Recruitment`): manpower requests, job postings, the applicant pipeline and offers lists, interview scorecards and one application's stages, interviews, offer and documents. Hiring and the stage log stay in `app/Hr1/hr1.php`. |
| `app/Hr1/Onboarding/` | HR1 onboarding (`Atiera\Hr1\Onboarding`): the pre-employment requirements list, new hires' task checklists and the onboarding templates. Document review stays in `app/Hr1/hr1.php` and the task notifications in `app/Hr1/Onboarding/onboarding-notifications.php`. |
| `app/Hr1/Recognition/` | HR1 recognition wall (`Atiera\Hr1\Recognition`): posting a recognition, hiding posts, the wall and the most recognized people. |
| `app/Hr1/Performance/` | HR1 performance (`Atiera\Hr1\Performance`): appraisal cycles, KPI goals, the manager's rating and HR approval, the employee's self-review and acknowledgment, and probation reviews with regularization. Scores, labels and attendance summaries stay in `app/Hr1/hr1.php`. |
| `app/Hr2/Learning/` | HR2 learning (`Atiera\Hr2\Learning`): the course catalog, enrolment, lessons and quiz questions, marking the quiz (with certificates, and the onboarding task once every mandatory course is passed), and My learning with session ratings. |
| `app/Hr2/Training/` | HR2 training sessions (`Atiera\Hr2\Training`): creating a session with its ADM room and FIN training budget, participants (HR3 leave and shift clashes), attendance, completing and cancelling. |
| `app/Hr2/Competency/` | HR2 competencies (`Atiera\Hr2\Competency`): the competency library and the levels each position requires, ratings (self, manager, HR) with their notifications, and the gap report. |
| `app/Hr2/Succession/` | HR2 succession (`Atiera\Hr2\Succession`): plans for key positions, candidates with their readiness and fit; candidates are not told. |
| `app/Hr4/Benefits/` | HR4 benefits (`Atiera\Hr4\Benefits`): benefit plans and types (a used type keeps its name and is deactivated, not deleted), enrolment requests, HR decisions and direct enrolment. |
| `app/Hr4/Compensation/` | HR4 compensation (`Atiera\Hr4\Compensation`): salary grades and position grades, and salary adjustments (proposed by one person, decided by another; approval updates the salary and the job history). |
| `app/Hr4/Loans/` | HR4 loans (`Atiera\Hr4\Loans`): an employee's loan requests, HR approval (which becomes a FIN payment voucher), cancelling and stopping, government loans from agency billings, and loan types with their accounts. The loan rules shared with payroll and final pay stay in `app/Hr4/Loans/loans.php`. |
| `app/Hr4/Separation/` | HR4 separation (`Atiera\Hr4\Separation`): recording and approving a separation, who signs each clearance area (HR3 and Logistics check for open items), the exit interview, final pay deductions, completing it (final pay becomes a FIN voucher), and separation types. Final pay itself stays in `app/Hr4/hr4.php`. |
| `app/Hr3/Staffing/` | HR3 staffing planner (`Atiera\Hr3\Staffing`): the planner settings, and assigning free employees through the HR3 schedule rules. Needs and free employees stay in `app/Hr3/Staffing/workforce.php`. |
| `app/Hr4/Analytics/` | HR analytics (`Atiera\Hr4\Analytics`): the overview figures and charts, for one department or the company. |
| `app/Log2/Fleet/` | LOG2 fleet (`Atiera\Log2\Fleet`): trip requests through approval, dispatch and finish (fuel and odometer), and the vehicle and driver register, maintenance hand-off to LOG1 and fuel purchases posted to FIN. |
| `app/Adm/Administrative/` | ADM (`Atiera\Adm\Administrative`): facility bookings and the facility list, legal items and their notes, the records register (versions, archiving, disposal) and visitors (pre-registration, walk-ins, check-in and out). |
| `app/Core1/Hotel/` | CORE1 hotel (`Atiera\Core1\Hotel`): room types, rooms and seasonal rates, the website details, guest profiles and feedback, reservations (with the overbooking guard), the front desk (check-in, folio, city ledger, check-out, night audit) and housekeeping. The posting helpers stay in `app/Core1/core1.php`. |
| `app/Core2/Restaurant/` | CORE2 restaurant (`Atiera\Core2\Restaurant`): the kitchen display, tables and table bookings (online requests included), the menu, recipes and outlets, the point of sale (manager-approved voids and discounts), QR orders and kiosks, and banquets (hall booking, deposits, billing, cancellation). The posting helpers stay in `app/Core2/core2.php` and `app/Core2/Restaurant/qr-ordering.php`. |
| `app/Fin/Financials/` | FIN (`Atiera\Fin\Financials`): budgets and their usage, the general ledger (manual journal entries, posting, reversal, chart of accounts), payables (3-way matched and direct supplier bills, payment approval and release), receivables (customers, invoices, collections) and the report balances. The posting helpers stay in `app/Fin/fin.php`. |
| `app/Log1/Logistics/` | LOG1 (`Atiera\Log1\Logistics`): suppliers and their accreditation, purchase requests with the department head and budget check, quotations and purchase orders with receiving, stock requests, items, counts and adjustments, assets with work orders and parts, and the logistics document register with attachments. The stock and posting helpers stay in `app/Log1/log1.php`. |
| `app/Shared/Rbac/` | Roles and permissions (`Atiera\Shared\Rbac`): creating, describing and deleting roles, the permission matrix, adding and removing users' roles, and the read-only audit trail's queries. The permission checks themselves stay in `app/System/hr.php`. |
| `app/Shared/Approvals/` | My approvals (`Atiera\Shared\Approvals`): setting and removing an approver's backup. What waits for a decision stays in `app/Shared/Approvals/approvals.php`. |
| `app/Shared/Announcements/` | Announcements (`Atiera\Shared\Announcements`): who may read and manage an announcement, posting with notifications, acknowledgments, archiving and the lists. |
| `app/Hr2/Ess/` | Employee self-service (`Atiera\Hr2\Ess`): document requests (COE, BIR 2316, payslip copies) and issuing them, profile change requests and their approval, resignation, and the home page and payslip list queries. |
| `app/Shared/Executive/` | Owner / GM dashboard (`Atiera\Shared\Executive`): the month filter's period and the figures for every department (the queries themselves are in `app/Shared/Executive/executive.php`). |
| `app/Hr4/Diagnostics/` | Diagnostic scheduling (`Atiera\Hr4\Diagnostics`): filing a check-up request and every step after it (approve, return, confirm, reschedule, change clinic, cancel, complete, bill), clinic setup, and the billing reports. |
| `app/Shared/Settings/` | System settings pages (`Atiera\Shared\Settings`): payment and manager approval limits, the session timeout, security alerts, each person's notification preferences, the configurable dropdown types, the notification alert switches and the email delivery log. |
| `app/Shared/User/` | Account pages (`Atiera\Shared\User`): export protection (per-report passwords and looking one up), personal settings (two-factor status, the linked Discord account), my profile, changing your password, the user account list (edit, delete) and creating accounts (one or many). The access rules stay in `app/Shared/User/user-accounts.php` and the sign-in rules in `app/System/login-security.php`. |
| `app/Exceptions/` | `ValidationException`: a rule refused the action; its message is what the person sees. |
| `app/Http/Middleware/` | Existing active-account check used by the protected-page bootstrap. |
| `app/Services/` | Services with no department and no namespace: the ATIERAbot chatbot (`Chatbot/`), the guest kiosk assistant (`Kiosk/`) and the account and device verification emails (`Mail/`). |
| `app/System/` | The core every department uses: database, sign-in and session security, CSRF and form tokens, RBAC and page access, navigation, audit trail, exports, backups, cron status. Shared core helpers use the `app_` / `APP_` (or `hr_`) prefix. |
| `app/<Dept>/*.php` and `app/<Dept>/<Module>/*.php` (lowercase) | A department's function helpers sit next to its classes: helpers used by the whole department at the department folder (`app/Hr3/time.php`, `app/Hr4/hr4.php`, `app/Fin/fin.php`), helpers of one module in that module's folder (`app/Hr3/Shift/roster.php`). HR3's own functions keep the `hr3_` prefix. See [folder-map.md](folder-map.md). |
| `bootstrap/` | Filesystem paths and protected-page initialization. |
| `config/` | Shared asset manifest, keyboard shortcuts, connection configuration and private implementations for the three existing heartbeat endpoints. |
| `resources/views/` | Authentication, error and help templates; module pages (`payroll/`); layout fragments; reusable components and partials. |
| `resources/css/` | Editable Tailwind source. |
| `public/assets/css/` | Browser stylesheets, including generated Tailwind and shared theme/component styles. |
| `public/assets/js/` | Browser controllers for themes, navigation and components. |
| `public/assets/vendor/` | Bundled browser dependencies, including the QR-code script. |
| `database/schema/` | SQL schema snapshot of the one database, stored as `atiera_db.sql` (see [database.md](database.md)). It is not an automatic migration runner. |
| `storage/cache/mpdf/` | Generated PDF/font caches. |
| `storage/reports/` | Temporary CSV, Excel, ZIP and report artifacts. |
| `lib/` | Bundled PHP dependencies outside Composer, currently the Google Authenticator library. |
| `vendor/` | Composer-installed PHP dependencies. |
| `tests/` | `unit/` (the `npm test` suite), `php/` (offline PHP checks CI runs), `database/` (checks against a real database), `browser/` (Chrome and end-to-end checks), plus shared `support/`, `fixtures/` and `test.env`. |
| `tools/diagnostics/` | Developer diagnostics moved out of the public root. These may send email or contact external services. |
| `docs/` | Project and UI documentation. `docs/archive/` holds the old unreferenced PHP prototype as a text artifact. |

`public/` is the only browser-facing directory. It contains the existing feature folders (`employee/`, `timeAndattendance/`, `timeCheck/`, `shift/`, `timesheet/`, `leave/`, `claims/`, `user/`, `settings/`), APIs, admin/SSO pages and compatibility integration endpoints. Their URL paths are unchanged. Database connection implementations formerly in and now live in `config/database/`. Scheduled email processing moved to `tools/cron/email-notifications.php`; update external cron commands accordingly.

`public/include/` contains existing public endpoints and standalone pages, such as search, notifications, NFC checks, report downloads, system help and the download-app page. Shared presentation fragments belong in `resources/views/partials/`, rather than being added to `include/`.

`public/uploads/`, `public/picture/` and feature-specific upload locations retain the same paths relative to the web root. They contain application or user files and are separate from generated cache storage.

## Public URLs and internal implementations

Files directly inside `public/` that represent existing URLs are small adapters. They load their implementation with an anchored filesystem path and preserve the existing request method, parameters and response behavior.

| Public URL file | Internal implementation |
| --- | --- |
| `index.php` | `app/Http/Controllers/Auth/LoginController.php` and `resources/views/auth/login.php` |
| `logout.php` | `app/Http/Controllers/Auth/LogoutController.php` |
| `get-chat-history.php` | `app/Http/Controllers/Chat/GetHistoryController.php` |
| `save-chat-history.php` | `app/Http/Controllers/Chat/SaveHistoryController.php` |
| `not-found.php` | `app/Http/Controllers/Errors/NotFoundController.php` and `resources/views/errors/404.php` |
| `skill-and-technology.php` | `app/Http/Controllers/Help/TechnologyController.php` and `resources/views/help/technology.php` |
| `app-shell.php` | `app/Http/Controllers/Legacy/LegacyShellController.php` |
| `fullscreen.php` | `app/Http/Controllers/Legacy/LegacyFullscreenController.php` |
| `chatbot.php` | `resources/views/components/chatbot.php` |

## Department folders

Every module sits inside its department's folder, the same way in all four places, so a path tells you the department:

| Part | Example (HR3 Leave) |
| --- | --- |
| Address (URL) | `/hr3/leave/assign-leave.php`, listed in `app/Http/routes.php` (no file: `public/router.php` runs it) |
| Controller | `app/Http/Controllers/Hr3/Leave/AssignLeaveController.php` |
| Service | `app/Hr3/Leave/LeaveRequestService.php` (namespace `Atiera\Hr3\Leave`) |
| View | `resources/views/hr3/leave/assign-leave.php` |

| Folder | Department | Modules |
| --- | --- | --- |
| `hr1` / `Hr1` | HR1 Talent Acquisition | recruitment, applicants, onboarding, performance, recognition |
| `hr2` / `Hr2` | HR2 Talent Development | competency, learning, training, succession, ess (self-service) |
| `hr3` / `Hr3` | HR3 Workforce | shift, staffing, timeAndattendance, timeCheck, leave, overtime, timesheet, claims |
| `hr4` / `Hr4` | HR4 Compensation and HCM | payroll, loans, compensation, benefits, diagnostics, separation, analytics |
| `adm` / `Adm` | ADM Administrative | administrative |
| `core1` / `Core1` | CORE1 Hotel | hotel |
| `core2` / `Core2` | CORE2 Restaurant | restaurant |
| `log1` / `Log1` | LOG1 Logistics 1 | logistics |
| `log2` / `Log2` | LOG2 Fleet | fleet |
| `fin` / `Fin` | FIN Financials | financials |
| `shared` / `Shared` | Used by every department | employee, announcements, approvals, executive, rbac, settings, user (`app/Shared/User`) |

The list lives in one place, `app_department_modules()` in `bootstrap/paths.php`.

### One router, no file per page

Pages have no file under `public/`. `app/Http/routes.php` lists every address and its controller, and
`public/.htaccess` sends any `.php` address with no real file to `public/router.php`. The router finds the address after
the site's folder, answers an old address that moved with a 308 to its new one (`app/Http/redirects.php`, the ?query is
kept), and looks the address up in the routes (an unknown one is a 404), makes the request look like the old page file (`SCRIPT_NAME`,
`SCRIPT_FILENAME`, `PHP_SELF`), defines `APP_ROUTE` and runs the controller. Department pages sign the user in first (`bootstrap/app.php`); the site
pages at the end of the list (logout, chat endpoints, help, the old app-shell bookmarks) check sign-in themselves, after
`app/System/audit-request.php` (idle timeout, form token, audit trail), as their old files did.
The page gate, audit trail, form token check and sign-in checks read the page from `app_current_page()`, and "does this
page exist?" checks use `app_page_exists()` (both in `bootstrap/paths.php`), so a routed page and a real file behave the
same. Files that do their own work stay real files in their department folder: downloads (`hr1/applicants/file.php`),
JSON endpoints, the clock-in kiosk (`hr3/time-check/`), cron jobs, sign-in steps (`shared/user/`).

The only page files left at the top of `public/` are `index.php` (the sign-in page: Apache opens it for the bare site
address) and `router.php`.

A new page: write its controller and view, then add one line to `app/Http/routes.php`. A page that moves: add its old
address to `app/Http/redirects.php`.

Pages outside any department stay at the top of `public/`: the login (`index.php`), `include/`, `api/`, `kiosk/`, `booking/`, `careers/` and `verify/`.

Addresses from before the folders (`/leave/assign-leave.php`) still work: `.htaccess` (both copies) sends them to the new
address with a 308 redirect, which keeps POST forms working, and old `app-shell.php?page=` bookmarks go through
`app_department_path()`. A new module goes into its department's folder in all four places and into
`app_department_modules()`.

### Shared helpers (app/Support)

`app/Support/` uses the same department folders. Each file is a set of plain functions (no classes) that pages,
services and cron jobs load with `require_once APP_ROOT . '/app/Support/<folder>/<file>.php'`.

| Folder | What is in it |
| --- | --- |
| `system/` | What every request needs: database (`db.php`), settings (`env.php`), sessions, sign-in security, passkeys, roles and permissions (`rbac.php`, `page-access.php`), form tokens, rate limits, encryption, the audit trail, navigation, exports, backups, system status, the page helpers (`hr.php`, `hr-pages.php`) |
| `shared/` | Features every department uses: My approvals, the home dashboard, the GM dashboard, the Live Office, profile, user accounts, notifications |
| `hr1/` | Recruitment, the careers portal, onboarding notifications |
| `hr3/` | Time, leave, claims, rosters, exceptions, cut-off, staffing (`workforce.php`), the clock-in kiosk and the face service |
| `hr4/` | Payroll, loans, remittances, service charge, diagnostic scheduling |
| `core1/` | Hotel, the guest website (`booking.php`, `site.php`) and the guest kiosk |
| `core2/` | Restaurant and QR ordering |
| `log1/`, `log2/`, `fin/` | Logistics, fleet and financials |

## Modules split into controller, service and view

Feature pages are moving, one module at a time, from one file that does everything to three parts. The public URL does not change, and neither does what the page does or shows: before a module moves, its pages are recorded for every role and every button, and the recording must match afterwards.

| Part | Location | Does |
| --- | --- | --- |
| Address | `/<department>/<module>/<page>.php` in `app/Http/routes.php` | `public/router.php` signs the user in (`bootstrap/app.php`) and loads the controller. There is no page file. |
| Controller | `app/Http/Controllers/<Department>/<Module>/<Page>Controller.php` | Permission checks, form token, reading the request, flash messages and redirects; gathers what the page shows and loads the view. |
| Service | `app/<Department>/<Module>/*Service.php` (namespace `Atiera\<Department>\<Module>`) | The rules and the database: what may happen, what is saved, the audit trail and notifications. Refusals throw `Atiera\Exceptions\ValidationException` with the message the person sees (database errors stay errors; Payroll, split first, still throws `RuntimeException`). Classes load by name: `Atiera\Hr3\Leave\LeaveTypeService` is `app/Hr3/Leave/LeaveTypeService.php` (`bootstrap/paths.php`). No request or HTML. |
| View | `resources/views/<department>/<module>/<page>.php` | Only the HTML. It receives ready values (listed in the comment at its top) and never queries the database. |

The existing `hr_*` and department helpers (`app/Support/`) stay as they are; services call them.

| Module | Public pages | Controllers | Services | Views |
| --- | --- | --- | --- | --- |
| HR4 Payroll | `hr4/payroll/periods.php`, `contributions.php`, `remittances.php`, `service-charge.php` | `app/Http/Controllers/Hr4/Payroll/` | `app/Hr4/Payroll/PayrollPeriodService.php`, `PayrollRateService.php`, `RemittanceService.php`, `ServiceChargeService.php` | `resources/views/hr4/payroll/` |
| HR3 Leave | `hr3/leave/assign-leave.php`, `blackouts.php`, `calendar.php`, `leave-balance.php`, `employee-leave-balance.php`, `leave-type.php` | `app/Http/Controllers/Hr3/Leave/` | `app/Hr3/Leave/LeaveRequestService.php`, `LeaveBlackoutService.php`, `LeaveCalendarService.php`, `LeaveBalanceService.php`, `LeaveTypeService.php` | `resources/views/hr3/leave/` |
| HR3 Claims | `hr3/claims/claims.php`, `view-assign-claim.php`, `employee-claims-list.php`, `employee-claims-detail.php`, `claims-view.php`, `expenses-type.php` | `app/Http/Controllers/Hr3/Claims/` | `app/Hr3/Claims/ClaimService.php`, `ExpenseTypeService.php` | `resources/views/hr3/claims/` |
| Employee | `shared/employee/employee.php`, `addemployee.php`, `view-personal-details.php`, `job-history.php`, `government-ids.php`, `contract-type.php`, `department-type.php`, `position-type.php` | `app/Http/Controllers/Shared/Employee/` | `app/Shared/Employee/EmployeeService.php`, `NewEmployeeService.php`, `OrganizationService.php`, `ContractTypeService.php`, `JobHistoryService.php`, `GovernmentIdService.php` | `resources/views/shared/employee/` |
| HR3 Overtime | `hr3/overtime/requests.php`, `official-business.php` | `app/Http/Controllers/Hr3/Overtime/` | `app/Hr3/Overtime/OvertimeRequestService.php`, `OfficialBusinessService.php` | `resources/views/hr3/overtime/` |
| HR3 Shift | `hr3/shift/add-shift.php`, `assign-shift.php`, `holiday.php`, `no-shift.php`, `pdfreport.php`, `publish.php`, `req-shift.php`, `shift-auto-balance.php`, `status-type.php`, `view-shift.php` (the calendar feed, calendar download, PDF export and Discord callback stay single files) | `app/Http/Controllers/Hr3/Shift/` | `app/Hr3/Shift/ShiftService.php`, `RequestStatusService.php`, `HolidayService.php`, `RosterService.php`, `AutoBalanceService.php`, `NoShiftService.php`, `ScheduleListService.php`, `ShiftRequestService.php` | `resources/views/hr3/shift/` |
| HR3 Timesheet | `hr3/timesheet/dashboard.php`, `timesheet.php`, `timesheet15day.php`, `timesheet-report.php`, `cutoff.php` (the old dashboard and location addresses stay redirects) | `app/Http/Controllers/Hr3/Timesheet/` | `app/Hr3/Timesheet/TimesheetService.php`, `TimesheetExportService.php`, `PayPeriodService.php`, `TimesheetReportService.php`, `CutoffService.php`, `DashboardService.php` | `resources/views/hr3/timesheet/` |
| HR3 Time & Attendance | `hr3/time-attendance/time.php`, `absence-management.php`, `corrections.php`, `exceptions.php`, `rules.php` (the JSON endpoints, the absence job and the anomaly checker stay single files) | `app/Http/Controllers/Hr3/TimeAttendance/` | `app/Hr3/TimeAttendance/AttendanceLogService.php`, `AbsenceService.php`, `CorrectionService.php`, `ExceptionService.php`, `RulesService.php` | `resources/views/hr3/time-attendance/` |
| HR3 Time check | `hr3/time-check/set-office-location.php` (the kiosk page, the face and location JSON endpoints and the old kiosk addresses stay single files) | `app/Http/Controllers/Hr3/TimeCheck/` | `app/Hr3/TimeCheck/OfficeLocationService.php` | `resources/views/hr3/time-check/` |
| HR1 Recruitment | `hr1/recruitment/requisitions.php`, `postings.php`; `hr1/applicants/application.php`, `interviews.php`, `offers.php`, `pipeline.php` (the private file download stays a single file) | `app/Http/Controllers/Hr1/Recruitment/`, `app/Http/Controllers/Hr1/Applicants/` | `app/Hr1/Recruitment/RequisitionService.php`, `PostingService.php`, `ApplicationService.php`, `InterviewService.php`, `PipelineService.php` | `resources/views/hr1/recruitment/`, `resources/views/hr1/applicants/` |
| HR1 Onboarding | `hr1/onboarding/requirements.php`, `tasks.php`, `templates.php` | `app/Http/Controllers/Hr1/Onboarding/` | `app/Hr1/Onboarding/RequirementService.php`, `TaskService.php`, `TemplateService.php` | `resources/views/hr1/onboarding/` |
| HR1 Recognition | `hr1/recognition/wall.php` | `app/Http/Controllers/Hr1/Recognition/` | `app/Hr1/Recognition/RecognitionService.php` | `resources/views/hr1/recognition/` |
| HR1 Performance | `hr1/performance/appraisals.php`, `my-appraisal.php`, `probation.php` | `app/Http/Controllers/Hr1/Performance/` | `app/Hr1/Performance/AppraisalService.php`, `SelfReviewService.php`, `ProbationService.php` | `resources/views/hr1/performance/` |
| HR2 Learning | `hr2/learning/courses.php`, `course.php`, `my-learning.php` | `app/Http/Controllers/Hr2/Learning/` | `app/Hr2/Learning/CourseService.php`, `MyLearningService.php` | `resources/views/hr2/learning/` |
| HR2 Training | `hr2/training/sessions.php` | `app/Http/Controllers/Hr2/Training/` | `app/Hr2/Training/SessionService.php` | `resources/views/hr2/training/` |
| HR2 Competency | `hr2/competency/library.php`, `assessments.php` | `app/Http/Controllers/Hr2/Competency/` | `app/Hr2/Competency/LibraryService.php`, `AssessmentService.php` | `resources/views/hr2/competency/` |
| HR2 Succession | `hr2/succession/plans.php` | `app/Http/Controllers/Hr2/Succession/` | `app/Hr2/Succession/PlanService.php` | `resources/views/hr2/succession/` |
| HR4 Benefits | `hr4/benefits/plans.php`, `types.php`, `my-benefits.php` | `app/Http/Controllers/Hr4/Benefits/` | `app/Hr4/Benefits/PlanService.php`, `EnrollmentService.php` | `resources/views/hr4/benefits/` |
| HR4 Compensation | `hr4/compensation/grades.php`, `adjustments.php` | `app/Http/Controllers/Hr4/Compensation/` | `app/Hr4/Compensation/GradeService.php`, `AdjustmentService.php` | `resources/views/hr4/compensation/` |
| HR4 Loans | `hr4/loans/my-loans.php`, `requests.php`, `types.php` | `app/Http/Controllers/Hr4/Loans/` | `app/Hr4/Loans/LoanService.php`, `LoanTypeService.php` | `resources/views/hr4/loans/` |
| HR4 Separation | `hr4/separation/requests.php`, `types.php` | `app/Http/Controllers/Hr4/Separation/` | `app/Hr4/Separation/SeparationService.php`, `TypeService.php` | `resources/views/hr4/separation/` |
| HR3 Staffing | `hr3/staffing/planner.php` | `app/Http/Controllers/Hr3/Staffing/` | `app/Hr3/Staffing/PlannerService.php` | `resources/views/hr3/staffing/` |
| HR Analytics | `hr4/analytics/overview.php` | `app/Http/Controllers/Hr4/Analytics/` | `app/Hr4/Analytics/OverviewService.php` | `resources/views/hr4/analytics/` |
| LOG2 Fleet | `log2/fleet/trips.php`, `log2/fleet/vehicles.php`, `log2/fleet/costs.php` | `app/Http/Controllers/Log2/Fleet/` | `app/Log2/Fleet/TripService.php`, `app/Log2/Fleet/VehicleService.php` | `resources/views/log2/fleet/` |
| ADM Administrative | `adm/administrative/facilities.php`, `adm/administrative/legal.php`, `adm/administrative/records.php`, `adm/administrative/visitors.php` | `app/Http/Controllers/Adm/Administrative/` | `app/Adm/Administrative/FacilityService.php`, `LegalService.php`, `RecordService.php`, `VisitorService.php` | `resources/views/adm/administrative/` |
| CORE1 Hotel | `core1/hotel/rooms.php`, `core1/hotel/website.php`, `core1/hotel/guests.php`, `core1/hotel/reservations.php`, `core1/hotel/frontdesk.php`, `core1/hotel/housekeeping.php` | `app/Http/Controllers/Core1/Hotel/` | `app/Core1/Hotel/RoomService.php`, `WebsiteService.php`, `GuestService.php`, `ReservationService.php`, `FrontDeskService.php`, `HousekeepingService.php` | `resources/views/core1/hotel/` |
| CORE2 Restaurant | `core2/restaurant/kitchen.php`, `core2/restaurant/tables.php`, `core2/restaurant/menu.php`, `core2/restaurant/pos.php`, `core2/restaurant/qr.php`, `core2/restaurant/banquets.php` | `app/Http/Controllers/Core2/Restaurant/` | `app/Core2/Restaurant/KitchenService.php`, `TableService.php`, `MenuService.php`, `PosService.php`, `QrService.php`, `BanquetService.php` | `resources/views/core2/restaurant/` |
| FIN Financials | `fin/financials/budgets.php`, `fin/financials/ledger.php`, `fin/financials/payables.php`, `fin/financials/receivables.php`, `fin/financials/reports.php` | `app/Http/Controllers/Fin/Financials/` | `app/Fin/Financials/BudgetService.php`, `LedgerService.php`, `PayablesService.php`, `ReceivablesService.php`, `ReportService.php` | `resources/views/fin/financials/` |
| LOG1 Logistics | `log1/logistics/assets.php`, `log1/logistics/documents.php`, `log1/logistics/inventory.php`, `log1/logistics/orders.php`, `log1/logistics/requests.php`, `log1/logistics/suppliers.php` | `app/Http/Controllers/Log1/Logistics/` | `app/Log1/Logistics/AssetService.php`, `DocumentService.php`, `InventoryService.php`, `OrderService.php`, `RequestService.php`, `SupplierService.php` | `resources/views/log1/logistics/` |
| Roles & Permissions | `shared/rbac/roles.php`, `shared/rbac/matrix.php`, `shared/rbac/assignments.php`, `shared/rbac/audit-trail.php` | `app/Http/Controllers/Shared/Rbac/` | `app/Shared/Rbac/RbacService.php`, `AuditTrailService.php` | `resources/views/shared/rbac/` |
| My approvals | `shared/approvals/inbox.php` | `app/Http/Controllers/Shared/Approvals/` | `app/Shared/Approvals/ApprovalService.php` | `resources/views/shared/approvals/` |
| Announcements | `shared/announcements/board.php` | `app/Http/Controllers/Shared/Announcements/` | `app/Shared/Announcements/AnnouncementService.php` | `resources/views/shared/announcements/` |
| Self-Service | `hr2/ess/home.php`, `hr2/ess/documents.php`, `hr2/ess/payslips.php`, `hr2/ess/profile-requests.php`, `hr2/ess/resign.php` | `app/Http/Controllers/Hr2/Ess/` | `app/Hr2/Ess/DocumentRequestService.php`, `HomeService.php`, `ProfileRequestService.php`, `ResignationService.php` | `resources/views/hr2/ess/` |
| Executive | `shared/executive/dashboard.php`, `shared/executive/live-office.php` (the `live-office-feed.php` JSON feed stays as it is) | `app/Http/Controllers/Shared/Executive/` | `app/Shared/Executive/DashboardService.php` | `resources/views/shared/executive/` |
| Diagnostics | `hr4/diagnostics/new.php`, `hr4/diagnostics/requests.php`, `hr4/diagnostics/reports.php`, `hr4/diagnostics/setup.php` (the `file.php` download stays as it is) | `app/Http/Controllers/Hr4/Diagnostics/` | `app/Hr4/Diagnostics/RequestService.php`, `ReportService.php`, `SetupService.php` | `resources/views/hr4/diagnostics/` |
| Settings (part) | `shared/settings/approval-rules.php`, `shared/settings/session-timeout.php`, `shared/settings/security-alerts.php`, `shared/settings/notification-preferences.php`, `shared/settings/chatbot-review.php` | `app/Http/Controllers/Shared/Settings/` | `app/Shared/Settings/ApprovalRuleService.php`, `SessionTimeoutService.php`, `SecurityAlertService.php`, `NotificationPreferenceService.php` (chatbot review uses `app/Services/Chatbot/ChatbotReview.php`) | `resources/views/shared/settings/` |
| Settings (part) | `shared/settings/configurable-types.php`, `shared/settings/notification-management.php`, `shared/settings/email-dashboard.php`, `shared/settings/module-name.php`, `shared/settings/view-notification.php` | `app/Http/Controllers/Shared/Settings/` | `app/Shared/Settings/ConfigurableTypeService.php`, `NotificationAlertService.php`, `EmailLogService.php` (system status uses `app/System/system-status.php`) | `resources/views/shared/settings/` |
| User (part) | `shared/user/pdf-report-password.php`, `shared/user/user-log.php`, `shared/user/setting.php`, `shared/user/role-type.php` | `app/Http/Controllers/Shared/User/` | `app/Shared/User/ExportProtectionService.php`, `AccountSettingsService.php`, `app/Shared/Rbac/RoleTypeService.php` | `resources/views/shared/user/` |
| User (part) | `shared/user/profile.php`, `shared/user/change-password.php`, `shared/user/user-profile.php`, `shared/user/create-user.php`, `shared/user/security.php` | `app/Http/Controllers/Shared/User/` | `app/Shared/User/ProfileService.php`, `PasswordService.php`, `UserAccountService.php`, `AccountCreationService.php` (sign-in & security uses `app/System/login-security.php` and `passkeys.php`) | `resources/views/shared/user/` |

The former shell redirects valid saved bookmarks to their native PHP page. It does not render an iframe. `app/System/navigation.php` validates destinations against explicit UI-page lists, preserves filters and anchors, and removes obsolete `embed` parameters. Invalid destinations fall back to the dashboard; legacy POST requests receive HTTP 405 instead of silently discarding the submitted body.

Feature handlers are still responsible for their existing queries, role checks, form processing and responses. Their shared layout includes now point directly to the canonical view files. Former root helpers such as the former `sidebar.php`, `profile.php` and `loader.php` have been replaced by their shared view locations; they are not additional application pages.

## Workspace navigation

`bootstrap/app.php` starts the response preparation in `app/System/page-response.php` after authentication checks. Complete workspace documents with the shared shell markers receive an allowlist of UI routes, inert page-script descriptors and markers for page-specific styles. The scripts inside the persistent shell and the shared assets stay outside that page lifecycle. Standalone documents and documents using module scripts keep their ordinary response behavior.

`public/assets/js/navigation.js` intercepts ordinary same-origin links and GET filter forms only when their destination appears in `app_navigation_pages()`. It fetches the existing PHP URL with the current session; the destination still performs all server-side access checks. Once a complete eligible HTML response is available, it replaces the content column beside the sidebar and any page-owned body dialogs, updates page styles and title, and initializes the new page scripts. It does not replace the sidebar, mobile navigation, global search or chatbot. The content column includes panels outside `<main>` on older feature pages.

URLs, filters and anchors remain visible in the address bar. History entries support Back/Forward and restore the content column's scroll position. New page navigation moves focus to its heading and announces loading/completion. Modified clicks and new-tab links retain browser behavior.

POST forms, uploads, delete/approval actions, exports, downloads, logout and authentication/standalone flows retain native navigation. Mutation, token and export query parameters are excluded before fetching. Links or forms can explicitly opt out with `data-native-navigation`. An expired session, access gate, unsuitable response or failed initialization opens the destination as a normal document; the retry bypasses enhancement once when needed. The existing `app-shell.php` remains a bookmark redirect rather than a rendering container.

Existing AJAX action handlers still own their requests and responses; partial navigation does not convert them into page visits or resubmit them.

`public/assets/js/page-runtime.js` gives each displayed page a disposable JavaScript scope. It preserves classic-script ordering and variables across the page's script blocks, binds existing inline handlers, and queues DOM-ready callbacks. External libraries are shared; common jQuery, DataTables and Select2 loads are deduplicated across visits. Leaving a page disposes its timers, listeners, pending requests, observers, plugin instances and tracked media/resources. Page-specific globals and styles are removed; persistent shell behavior continues. Add cleanup for custom resources with the `hr:page-dispose` lifecycle described in [UI architecture](ui-architecture.md).

## Bootstrap and filesystem paths

`bootstrap/paths.php` can be loaded by a view, CLI command, API or report without starting a session or opening a database connection. It defines:

- `APP_ROOT`: the absolute private project directory.
- `APP_PUBLIC_ROOT`: the `public/` directory.
- `app_public_path($relative)`: a filesystem path beneath `public/`.
- `app_path($relative)`: a project filesystem path.
- `app_storage_path($relative)`: a path beneath `storage/`.
- `app_mpdf_temp_dir()`: a writable PDF cache directory, creating it if needed and using a system temporary fallback when necessary.

`app_path()`, `app_public_path()` and `app_storage_path()` only construct filesystem paths. They do not create directories or generate browser URLs. Use the existing public URLs for links and fetch calls.

Protected native feature pages require `bootstrap/app.php` before request handlers or HTML output. It loads paths and navigation support, starts the session, checks the user and employee identifiers, applies the existing 15-minute inactivity limit, and loads `app/Http/Middleware/ensure-active-user.php`. Page-specific permissions remain in their feature handlers.

For a feature handler located inside `public/shared/user/` or another public module:

```php
<?php
require_once dirname(__DIR__, 2) . '/bootstrap/app.php';

// Existing request handling and page-specific access checks follow.
```

Standalone exports and endpoints that only need filesystem paths load `bootstrap/paths.php` instead. Moving a helper does not require changing an endpoint's authentication flow.

## Shared views and assets

The shared views have specific responsibilities:

- `resources/views/layouts/sidebar.php` isolates the navigation fragment's PHP variables from its caller; `navigation.php` marks the persistent navigation, global search and chatbot region.
- `resources/views/layouts/header.php` renders the account, clock, notification and shortcut controls.
- `resources/views/components/` contains the chatbot, connection-status indicator and fullscreen control.
- `resources/views/partials/` contains the asset loader, accessibility menu, cookie notice, global search, translation and keyboard-shortcut UI.

`config/keyboard-shortcuts.php` stores shortcut definitions and related helpers; the keyboard-shortcut view renders their dialog. Public notification and search endpoints remain under `include/`.

`config/assets.php` is the ordered list of shared browser assets. `resources/views/partials/assets.php` reads it, chooses the installation's public prefix, adds modification-time versions and emits each shared asset once per request. Theme initialization runs before deferred UI scripts. Page-specific styles and dependencies can be loaded after the shared assets.

Keep `page-runtime.js` before the other UI controllers and `navigation.js` after them in the manifest. Shared scripts initialize once per document; page-specific scripts belong to their feature response. Do not add page behavior to the persistent shell merely to make it survive navigation.

```sh
npm ci
npm run build:css
npm test
```

The build reads `resources/css/tailwind.css` and writes `public/assets/css/tailwind.css`. Commit/deploy the generated stylesheet with template changes that add utilities. The source excludes dependencies, storage, tests and documentation, and declares the finite classes assembled by PHP. Browsers use the compiled CSS; there is no runtime Tailwind CDN compiler.

Legacy requests for `src/output.css`, `css/styles.css` and `js/qrcode.min.js` are internally rewritten to their canonical assets by Apache. Application code uses the new paths directly. New assets belong in `public/assets/`, with editable Tailwind source under `resources/css/`.

See [UI architecture](ui-architecture.md) for theme behavior, shared actions, icon fields, table styles, dialogs and navigation controls.

## Runtime storage and dependencies

The PHP process needs write access to `storage/cache/mpdf/` and `storage/reports/`. Match directory ownership and write permissions to the deployment's PHP user. Existing directory permissions and files were preserved during the move.

mPDF uses `app_mpdf_temp_dir()` for its cache. If the project cache cannot be created or written, the helper chooses a stable, per-application and per-user directory beneath the operating system's temporary directory. It throws an exception if neither location can be written. PDF and email markup retain their own output styles.

Old cache trees are retained under `storage/cache/mpdf/legacy/`; the existing saved report is under `storage/reports/`. `storage/.gitignore` keeps generated artifacts out of future commits while retaining directory placeholders. Uploads and pictures were not moved into this cache.

Run `composer install` to install the dependencies declared by `composer.json` and its lockfile. Composer manages `vendor/`; do not place application code there. `lib/google-authenticator/` is the existing bundled library with its own license and is not managed by the root Composer installation. The existing shift exporter dependencies now live in `lib/shift/vendor/`, outside the web root. Install them with `composer install --working-dir=lib/shift`; its Composer manifest and lockfile moved together. Consolidating dependency installations is a separate change that requires compatibility checks.

The schema snapshot was relocated without executing it or changing database contents. Review and run any required database setup deliberately; building assets and running offline tests do not import the snapshot.

## Serving and developer tools

Set Apache's DocumentRoot to `public/`, with `AllowOverride All` for that directory and `mod_rewrite` enabled. See [public-root deployment](public-root.md) and [the XAMPP virtual-host example](apache-vhost.conf). The repository-level `.htaccess` preserves existing `/AtieraHotelAndRestaurant/` URLs for XAMPP installations still serving the parent `htdocs` directory; it routes browser requests into `public/` and denies private files. `public/.htaccess` disables directory listings, denies dotfiles and private paths, preserves legacy asset URLs, and prevents script execution in the existing upload directories. Other web servers need equivalent rules.

Only one thin adapter lives under `public/config/`: `heartbeat.php`. It includes its private implementation in `config/`. The rest of the configuration remains outside the document root.

`tools/` contains CLI developer scripts and scheduled jobs. Inspect a diagnostic before running it: the mail test can send a message, and integration examples can contact external services. Do not publish replacement test URLs. Run scheduled email work using `php tools/cron/email-notifications.php`.

Environment files and service account keys remain outside `public/` and out of source control. Existing media URLs and upload/database path values are preserved. Direct media downloads retain their existing access behavior: a public directory does not apply session checks to images or attachments. Confidential uploads need a separately authorized download handler and private storage; see [security notes](security.md).

When adding code, use `app/` for shared server behavior, `resources/views/` for markup, `public/assets/` for browser files and `storage/` for generated runtime artifacts. Existing public PHP handlers are retained for compatibility; new shared business behavior should be extracted into `app/` rather than duplicated across pages. Avoid adding application pages or feature folders to the project root.
