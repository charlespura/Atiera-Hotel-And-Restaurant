# Project architecture

The system uses PHP pages with shared application code, views and assets. Workspace navigation keeps the sidebar, global search and chatbot in the current document while replacing page content, without an iframe. Feature URLs remain unchanged through handlers under `public/` so bookmarks, forms, AJAX calls, integrations continue to use the same endpoints. Feature handlers retain their existing queries, permissions and form processing.

## Folder responsibilities

| Location | Responsibility |
| --- | --- |
| `app/Http/Controllers/` | Implementations behind the public login, logout, chat-history, configuration, help, error and legacy navigation URLs, and behind modules already split into controller, service and view (`Payroll/`, `Leave/`, `Claims/`, `Employee/`, `Overtime/`, `Shift/`, `Timesheet/`, `TimeAttendance/`, `TimeCheck/`, `Recruitment/`, `Applicants/`, `Onboarding/`, `Recognition/`, `Performance/`, `Learning/`, `Training/`, `Competency/`, `Succession/`, `Benefits/`, `Compensation/`, `Loans/`, `Separation/`, `Staffing/`, `Analytics/`, `Fleet/`, `Administrative/`, `Hotel/`, `Restaurant/`, `Financials/`, `Logistics/`, `Rbac/`, `Approvals/`, `Announcements/`, `Ess/`, `Executive/`, `Diagnostics/`, `Settings/`, `User/`; see [Modules split into controller, service and view](#modules-split-into-controller-service-and-view)). |
| `app/Payroll/` | HR4 payroll rules as namespaced classes (`Atiera\Payroll`): payroll runs, rates, remittance reports and service charge. |
| `app/Leave/` | HR3 leave pages' data and rules (`Atiera\Leave`): requests, blackouts, the calendar, balances and leave types, over the leave rules in `app/Support/hr3/leave.php`. |
| `app/Claims/` | HR3 claims pages' data (`Atiera\Claims`): claims by employee, one claim with its expenses and receipts, budgets, and claim expense types. The claim rules stay in `app/Support/hr3/claims.php`. |
| `app/Employee/` | Employee master data (`Atiera\Employee`): the staff list, adding and changing employees, departments and positions, employment types, job history, government IDs and the payroll bank account. |
| `app/Overtime/` | HR3 overtime and official business requests (`Atiera\Overtime`): filing, cancelling, approving or rejecting a request, and the lists the pages show. The shared request rules (payroll lock, filing window, day context) stay in `app/Support/hr3/requests.php`. |
| `app/Shift/` | HR3 shifts and schedules (`Atiera\Shift`): the shift list, request statuses, holidays and holiday types, the roster grid and My schedule, auto-balance, the no-shift list, the department schedule list and the shift request lists. The schedule, roster and shift request rules stay in `app/Support/hr3/time.php`, `roster.php` and `shift_requests.php`. |
| `app/Timesheet/` | HR3 timesheets and the HR3 dashboard data (`Atiera\Timesheet`): the timesheet list, decisions and downloads, the pay-period review, the timesheet report and the cut-off page data. The timesheet, cut-off and dashboard rules stay in `app/Support/hr3/time.php`, `app/Support/hr3/cutoff.php` and `app/Support/dashboard.php`. |
| `app/TimeAttendance/` | HR3 time and attendance (`Atiera\TimeAttendance`): the attendance rules, absences (manual absences, detection, the list), the exceptions inbox list and check, the correction lists, break in / break out and the attendance log table. The absence, exception and correction rules stay in `app/Support/hr3/exceptions.php` and `app/Support/hr3/time.php`. |
| `app/TimeCheck/` | HR3 clock-in places (`Atiera\TimeCheck`): office locations and the clock-in office network. Kiosk devices stay in `app/Support/kiosk.php`; the face clock-in rules stay in `app/Support/face_attendance.php`. |
| `app/Recruitment/` | HR1 recruitment (`Atiera\Recruitment`): manpower requests, job postings, the applicant pipeline and offers lists, interview scorecards and one application's stages, interviews, offer and documents. Hiring and the stage log stay in `app/Support/hr1.php`. |
| `app/Onboarding/` | HR1 onboarding (`Atiera\Onboarding`): the pre-employment requirements list, new hires' task checklists and the onboarding templates. Document review stays in `app/Support/hr1.php` and the task notifications in `app/Support/onboarding_notifications.php`. |
| `app/Recognition/` | HR1 recognition wall (`Atiera\Recognition`): posting a recognition, hiding posts, the wall and the most recognized people. |
| `app/Performance/` | HR1 performance (`Atiera\Performance`): appraisal cycles, KPI goals, the manager's rating and HR approval, the employee's self-review and acknowledgment, and probation reviews with regularization. Scores, labels and attendance summaries stay in `app/Support/hr1.php`. |
| `app/Learning/` | HR2 learning (`Atiera\Learning`): the course catalog, enrolment, lessons and quiz questions, marking the quiz (with certificates, and the onboarding task once every mandatory course is passed), and My learning with session ratings. |
| `app/Training/` | HR2 training sessions (`Atiera\Training`): creating a session with its ADM room and FIN training budget, participants (HR3 leave and shift clashes), attendance, completing and cancelling. |
| `app/Competency/` | HR2 competencies (`Atiera\Competency`): the competency library and the levels each position requires, ratings (self, manager, HR) with their notifications, and the gap report. |
| `app/Succession/` | HR2 succession (`Atiera\Succession`): plans for key positions, candidates with their readiness and fit; candidates are not told. |
| `app/Benefits/` | HR4 benefits (`Atiera\Benefits`): benefit plans and types (a used type keeps its name and is deactivated, not deleted), enrolment requests, HR decisions and direct enrolment. |
| `app/Compensation/` | HR4 compensation (`Atiera\Compensation`): salary grades and position grades, and salary adjustments (proposed by one person, decided by another; approval updates the salary and the job history). |
| `app/Loans/` | HR4 loans (`Atiera\Loans`): an employee's loan requests, HR approval (which becomes a FIN payment voucher), cancelling and stopping, government loans from agency billings, and loan types with their accounts. The loan rules shared with payroll and final pay stay in `app/Support/loans.php`. |
| `app/Separation/` | HR4 separation (`Atiera\Separation`): recording and approving a separation, who signs each clearance area (HR3 and Logistics check for open items), the exit interview, final pay deductions, completing it (final pay becomes a FIN voucher), and separation types. Final pay itself stays in `app/Support/hr4.php`. |
| `app/Staffing/` | HR3 staffing planner (`Atiera\Staffing`): the planner settings, and assigning free employees through the HR3 schedule rules. Needs and free employees stay in `app/Support/workforce.php`. |
| `app/Analytics/` | HR analytics (`Atiera\Analytics`): the overview figures and charts, for one department or the company. |
| `app/Fleet/` | LOG2 fleet (`Atiera\Fleet`): trip requests through approval, dispatch and finish (fuel and odometer), and the vehicle and driver register, maintenance hand-off to LOG1 and fuel purchases posted to FIN. |
| `app/Administrative/` | ADM (`Atiera\Administrative`): facility bookings and the facility list, legal items and their notes, the records register (versions, archiving, disposal) and visitors (pre-registration, walk-ins, check-in and out). |
| `app/Hotel/` | CORE1 hotel (`Atiera\Hotel`): room types, rooms and seasonal rates, the website details, guest profiles and feedback, reservations (with the overbooking guard), the front desk (check-in, folio, city ledger, check-out, night audit) and housekeeping. The posting helpers stay in `app/Support/core1.php`. |
| `app/Restaurant/` | CORE2 restaurant (`Atiera\Restaurant`): the kitchen display, tables and table bookings (online requests included), the menu, recipes and outlets, the point of sale (manager-approved voids and discounts), QR orders and kiosks, and banquets (hall booking, deposits, billing, cancellation). The posting helpers stay in `app/Support/core2.php` and `app/Support/qr_ordering.php`. |
| `app/Financials/` | FIN (`Atiera\Financials`): budgets and their usage, the general ledger (manual journal entries, posting, reversal, chart of accounts), payables (3-way matched and direct supplier bills, payment approval and release), receivables (customers, invoices, collections) and the report balances. The posting helpers stay in `app/Support/fin.php`. |
| `app/Logistics/` | LOG1 (`Atiera\Logistics`): suppliers and their accreditation, purchase requests with the department head and budget check, quotations and purchase orders with receiving, stock requests, items, counts and adjustments, assets with work orders and parts, and the logistics document register with attachments. The stock and posting helpers stay in `app/Support/log1.php`. |
| `app/Rbac/` | Roles and permissions (`Atiera\Rbac`): creating, describing and deleting roles, the permission matrix, adding and removing users' roles, and the read-only audit trail's queries. The permission checks themselves stay in `app/Support/hr.php`. |
| `app/Approvals/` | My approvals (`Atiera\Approvals`): setting and removing an approver's backup. What waits for a decision stays in `app/Support/approvals.php`. |
| `app/Announcements/` | Announcements (`Atiera\Announcements`): who may read and manage an announcement, posting with notifications, acknowledgments, archiving and the lists. |
| `app/SelfService/` | Employee self-service (`Atiera\SelfService`): document requests (COE, BIR 2316, payslip copies) and issuing them, profile change requests and their approval, resignation, and the home page and payslip list queries. |
| `app/Executive/` | Owner / GM dashboard (`Atiera\Executive`): the month filter's period and the figures for every department (the queries themselves are in `app/Support/executive.php`). |
| `app/Diagnostics/` | Diagnostic scheduling (`Atiera\Diagnostics`): filing a check-up request and every step after it (approve, return, confirm, reschedule, change clinic, cancel, complete, bill), clinic setup, and the billing reports. |
| `app/Settings/` | System settings pages (`Atiera\Settings`): payment and manager approval limits, the session timeout, security alerts, each person's notification preferences, the configurable dropdown types, the notification alert switches and the email delivery log. |
| `app/Account/` | Account pages (`Atiera\Account`): export protection (per-report passwords and looking one up), personal settings (two-factor status, the linked Discord account), my profile, changing your password, the user account list (edit, delete) and creating accounts (one or many). The access rules stay in `app/Support/user_accounts.php` and the sign-in rules in `app/Support/login_security.php`. |
| `app/Exceptions/` | `ValidationException`: a rule refused the action; its message is what the person sees. |
| `app/Middleware/` | Existing active-account check used by the protected-page bootstrap. |
| `app/Services/Mail/` | Account and device verification email helpers. |
| `app/Support/` | Shared authentication, navigation, page-response preparation, JSON/database response and employee-sync helpers. |
| `app/Support/hr3/` | The HR3 department (time and attendance, leave, shifts, timesheets, claims), kept in its own folder like the other departments' modules (`hr1.php`, `core1.php`, `fin.php`, …). Shared core helpers use the `app_` / `APP_` prefix; only HR3's own functions keep `hr3_`. |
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
| `tests/` | Offline regression checks and isolated presentation fixtures. |
| `tools/diagnostics/` | Developer diagnostics moved out of the public root. These may send email or contact external services. |
| `docs/` | Project and UI documentation. `docs/archive/` holds the old unreferenced PHP prototype as a text artifact. |

`public/` is the only browser-facing directory. It contains the existing feature folders (`employee/`, `timeAndattendance/`, `timeCheck/`, `shift/`, `timesheet/`, `leave/`, `claims/`, `user/`, `settings/`), APIs, admin/SSO pages and compatibility integration endpoints. Their URL paths are unchanged. Database connection implementations formerly in and now live in `config/database/`. Scheduled email processing moved to `tools/cron/email_notifications.php`; update external cron commands accordingly.

`public/include/` contains existing public endpoints and standalone pages, such as search, notifications, NFC checks, report downloads, system help and the download-app page. Shared presentation fragments belong in `resources/views/partials/`, rather than being added to `include/`.

`public/uploads/`, `public/picture/` and feature-specific upload locations retain the same paths relative to the web root. They contain application or user files and are separate from generated cache storage.

## Public URLs and internal implementations

Files directly inside `public/` that represent existing URLs are small adapters. They load their implementation with an anchored filesystem path and preserve the existing request method, parameters and response behavior.

| Public URL file | Internal implementation |
| --- | --- |
| `index.php` | `app/Http/Controllers/Auth/LoginController.php` and `resources/views/auth/login.php` |
| `logout.php` | `app/Http/Controllers/Auth/LogoutController.php` |
| `get_chat_history.php` | `app/Http/Controllers/Chat/GetHistoryController.php` |
| `save_chat_history.php` | `app/Http/Controllers/Chat/SaveHistoryController.php` |
| `notFound.php` | `app/Http/Controllers/Errors/NotFoundController.php` and `resources/views/errors/404.php` |
| `skillAndTechnology.php` | `app/Http/Controllers/Help/TechnologyController.php` and `resources/views/help/technology.php` |
| `app-shell.php` | `app/Http/Controllers/LegacyShellController.php` |
| `fullscreen.php` | `app/Http/Controllers/LegacyFullscreenController.php` |
| `chatbot.php` | `resources/views/components/chatbot.php` |

## Modules split into controller, service and view

Feature pages are moving, one module at a time, from one file that does everything to three parts. The public URL does not change, and neither does what the page does or shows: before a module moves, its pages are recorded for every role and every button, and the recording must match afterwards.

| Part | Location | Does |
| --- | --- | --- |
| Public page | `public/<module>/<page>.php` | Keeps the URL and signs the user in (`bootstrap/app.php`), then loads the controller. Nothing else. |
| Controller | `app/Http/Controllers/<Module>/<Page>Controller.php` | Permission checks, form token, reading the request, flash messages and redirects; gathers what the page shows and loads the view. |
| Service | `app/<Module>/*Service.php` (namespace `Atiera\<Module>`) | The rules and the database: what may happen, what is saved, the audit trail and notifications. Refusals throw `Atiera\Exceptions\ValidationException` with the message the person sees (database errors stay errors; Payroll, split first, still throws `RuntimeException`). Classes load by name: `Atiera\Leave\LeaveTypeService` is `app/Leave/LeaveTypeService.php` (`bootstrap/paths.php`). No request or HTML. |
| View | `resources/views/<module>/<page>.php` | Only the HTML. It receives ready values (listed in the comment at its top) and never queries the database. |

The existing `hr_*` and department helpers (`app/Support/`) stay as they are; services call them.

| Module | Public pages | Controllers | Services | Views |
| --- | --- | --- | --- | --- |
| HR4 Payroll | `payroll/periods.php`, `contributions.php`, `remittances.php`, `serviceCharge.php` | `app/Http/Controllers/Payroll/` | `app/Payroll/PayrollPeriodService.php`, `PayrollRateService.php`, `RemittanceService.php`, `ServiceChargeService.php` | `resources/views/payroll/` |
| HR3 Leave | `leave/assignLeave.php`, `blackouts.php`, `calendar.php`, `leaveBalance.php`, `employeeLeaveBalance.php`, `leaveType.php` | `app/Http/Controllers/Leave/` | `app/Leave/LeaveRequestService.php`, `LeaveBlackoutService.php`, `LeaveCalendarService.php`, `LeaveBalanceService.php`, `LeaveTypeService.php` | `resources/views/leave/` |
| HR3 Claims | `claims/claims.php`, `viewAssignClaim.php`, `employee_claims_list.php`, `employee_claims_detail.php`, `claimsView.php`, `expensesType.php` | `app/Http/Controllers/Claims/` | `app/Claims/ClaimService.php`, `ExpenseTypeService.php` | `resources/views/claims/` |
| Employee | `employee/employee.php`, `addemployee.php`, `viewPersonalDetails.php`, `jobHistory.php`, `governmentIds.php`, `contractType.php`, `departmentType.php`, `positionType.php` | `app/Http/Controllers/Employee/` | `app/Employee/EmployeeService.php`, `NewEmployeeService.php`, `OrganizationService.php`, `ContractTypeService.php`, `JobHistoryService.php`, `GovernmentIdService.php` | `resources/views/employee/` |
| HR3 Overtime | `overtime/requests.php`, `officialBusiness.php` | `app/Http/Controllers/Overtime/` | `app/Overtime/OvertimeRequestService.php`, `OfficialBusinessService.php` | `resources/views/overtime/` |
| HR3 Shift | `shift/addShift.php`, `assignShift.php`, `holiday.php`, `noShift.php`, `pdfreport.php`, `publish.php`, `reqShift.php`, `shiftAutoBalance.php`, `statusType.php`, `viewShift.php` (the calendar feed, calendar download, PDF export and Discord callback stay single files) | `app/Http/Controllers/Shift/` | `app/Shift/ShiftService.php`, `RequestStatusService.php`, `HolidayService.php`, `RosterService.php`, `AutoBalanceService.php`, `NoShiftService.php`, `ScheduleListService.php`, `ShiftRequestService.php` | `resources/views/shift/` |
| HR3 Timesheet | `timesheet/dashboard.php`, `timesheet.php`, `timesheet15day.php`, `timesheetReport.php`, `cutoff.php` (the old dashboard and location addresses stay redirects) | `app/Http/Controllers/Timesheet/` | `app/Timesheet/TimesheetService.php`, `TimesheetExportService.php`, `PayPeriodService.php`, `TimesheetReportService.php`, `CutoffService.php`, `DashboardService.php` | `resources/views/timesheet/` |
| HR3 Time & Attendance | `timeAndattendance/time.php`, `absenceManagement.php`, `corrections.php`, `exceptions.php`, `rules.php` (the JSON endpoints, the absence job and the anomaly checker stay single files) | `app/Http/Controllers/TimeAttendance/` | `app/TimeAttendance/AttendanceLogService.php`, `AbsenceService.php`, `CorrectionService.php`, `ExceptionService.php`, `RulesService.php` | `resources/views/time-attendance/` |
| HR3 Time check | `timeCheck/setOfficeLocation.php` (the kiosk page, the face and location JSON endpoints and the old kiosk addresses stay single files) | `app/Http/Controllers/TimeCheck/` | `app/TimeCheck/OfficeLocationService.php` | `resources/views/time-check/` |
| HR1 Recruitment | `recruitment/requisitions.php`, `postings.php`; `applicants/application.php`, `interviews.php`, `offers.php`, `pipeline.php` (the private file download stays a single file) | `app/Http/Controllers/Recruitment/`, `app/Http/Controllers/Applicants/` | `app/Recruitment/RequisitionService.php`, `PostingService.php`, `ApplicationService.php`, `InterviewService.php`, `PipelineService.php` | `resources/views/recruitment/`, `resources/views/applicants/` |
| HR1 Onboarding | `onboarding/requirements.php`, `tasks.php`, `templates.php` | `app/Http/Controllers/Onboarding/` | `app/Onboarding/RequirementService.php`, `TaskService.php`, `TemplateService.php` | `resources/views/onboarding/` |
| HR1 Recognition | `recognition/wall.php` | `app/Http/Controllers/Recognition/` | `app/Recognition/RecognitionService.php` | `resources/views/recognition/` |
| HR1 Performance | `performance/appraisals.php`, `myAppraisal.php`, `probation.php` | `app/Http/Controllers/Performance/` | `app/Performance/AppraisalService.php`, `SelfReviewService.php`, `ProbationService.php` | `resources/views/performance/` |
| HR2 Learning | `learning/courses.php`, `course.php`, `myLearning.php` | `app/Http/Controllers/Learning/` | `app/Learning/CourseService.php`, `MyLearningService.php` | `resources/views/learning/` |
| HR2 Training | `training/sessions.php` | `app/Http/Controllers/Training/` | `app/Training/SessionService.php` | `resources/views/training/` |
| HR2 Competency | `competency/library.php`, `assessments.php` | `app/Http/Controllers/Competency/` | `app/Competency/LibraryService.php`, `AssessmentService.php` | `resources/views/competency/` |
| HR2 Succession | `succession/plans.php` | `app/Http/Controllers/Succession/` | `app/Succession/PlanService.php` | `resources/views/succession/` |
| HR4 Benefits | `benefits/plans.php`, `types.php`, `myBenefits.php` | `app/Http/Controllers/Benefits/` | `app/Benefits/PlanService.php`, `EnrollmentService.php` | `resources/views/benefits/` |
| HR4 Compensation | `compensation/grades.php`, `adjustments.php` | `app/Http/Controllers/Compensation/` | `app/Compensation/GradeService.php`, `AdjustmentService.php` | `resources/views/compensation/` |
| HR4 Loans | `loans/myLoans.php`, `requests.php`, `types.php` | `app/Http/Controllers/Loans/` | `app/Loans/LoanService.php`, `LoanTypeService.php` | `resources/views/loans/` |
| HR4 Separation | `separation/requests.php`, `types.php` | `app/Http/Controllers/Separation/` | `app/Separation/SeparationService.php`, `TypeService.php` | `resources/views/separation/` |
| HR3 Staffing | `staffing/planner.php` | `app/Http/Controllers/Staffing/` | `app/Staffing/PlannerService.php` | `resources/views/staffing/` |
| HR Analytics | `analytics/overview.php` | `app/Http/Controllers/Analytics/` | `app/Analytics/OverviewService.php` | `resources/views/analytics/` |
| LOG2 Fleet | `fleet/trips.php`, `fleet/vehicles.php`, `fleet/costs.php` | `app/Http/Controllers/Fleet/` | `app/Fleet/TripService.php`, `app/Fleet/VehicleService.php` | `resources/views/fleet/` |
| ADM Administrative | `administrative/facilities.php`, `administrative/legal.php`, `administrative/records.php`, `administrative/visitors.php` | `app/Http/Controllers/Administrative/` | `app/Administrative/FacilityService.php`, `LegalService.php`, `RecordService.php`, `VisitorService.php` | `resources/views/administrative/` |
| CORE1 Hotel | `hotel/rooms.php`, `hotel/website.php`, `hotel/guests.php`, `hotel/reservations.php`, `hotel/frontdesk.php`, `hotel/housekeeping.php` | `app/Http/Controllers/Hotel/` | `app/Hotel/RoomService.php`, `WebsiteService.php`, `GuestService.php`, `ReservationService.php`, `FrontDeskService.php`, `HousekeepingService.php` | `resources/views/hotel/` |
| CORE2 Restaurant | `restaurant/kitchen.php`, `restaurant/tables.php`, `restaurant/menu.php`, `restaurant/pos.php`, `restaurant/qr.php`, `restaurant/banquets.php` | `app/Http/Controllers/Restaurant/` | `app/Restaurant/KitchenService.php`, `TableService.php`, `MenuService.php`, `PosService.php`, `QrService.php`, `BanquetService.php` | `resources/views/restaurant/` |
| FIN Financials | `financials/budgets.php`, `financials/ledger.php`, `financials/payables.php`, `financials/receivables.php`, `financials/reports.php` | `app/Http/Controllers/Financials/` | `app/Financials/BudgetService.php`, `LedgerService.php`, `PayablesService.php`, `ReceivablesService.php`, `ReportService.php` | `resources/views/financials/` |
| LOG1 Logistics | `logistics/assets.php`, `logistics/documents.php`, `logistics/inventory.php`, `logistics/orders.php`, `logistics/requests.php`, `logistics/suppliers.php` | `app/Http/Controllers/Logistics/` | `app/Logistics/AssetService.php`, `DocumentService.php`, `InventoryService.php`, `OrderService.php`, `RequestService.php`, `SupplierService.php` | `resources/views/logistics/` |
| Roles & Permissions | `rbac/roles.php`, `rbac/matrix.php`, `rbac/assignments.php`, `rbac/auditTrail.php` | `app/Http/Controllers/Rbac/` | `app/Rbac/RbacService.php`, `AuditTrailService.php` | `resources/views/rbac/` |
| My approvals | `approvals/inbox.php` | `app/Http/Controllers/Approvals/` | `app/Approvals/ApprovalService.php` | `resources/views/approvals/` |
| Announcements | `announcements/board.php` | `app/Http/Controllers/Announcements/` | `app/Announcements/AnnouncementService.php` | `resources/views/announcements/` |
| Self-Service | `ess/home.php`, `ess/documents.php`, `ess/payslips.php`, `ess/profileRequests.php`, `ess/resign.php` | `app/Http/Controllers/Ess/` | `app/SelfService/DocumentRequestService.php`, `HomeService.php`, `ProfileRequestService.php`, `ResignationService.php` | `resources/views/ess/` |
| Executive | `executive/dashboard.php`, `executive/liveOffice.php` (the `liveOfficeFeed.php` JSON feed stays as it is) | `app/Http/Controllers/Executive/` | `app/Executive/DashboardService.php` | `resources/views/executive/` |
| Diagnostics | `diagnostics/new.php`, `diagnostics/requests.php`, `diagnostics/reports.php`, `diagnostics/setup.php` (the `file.php` download stays as it is) | `app/Http/Controllers/Diagnostics/` | `app/Diagnostics/RequestService.php`, `ReportService.php`, `SetupService.php` | `resources/views/diagnostics/` |
| Settings (part) | `settings/approvalRules.php`, `settings/sessionTimeout.php`, `settings/security_alerts.php`, `settings/notificationPreferences.php`, `settings/chatbotReview.php` | `app/Http/Controllers/Settings/` | `app/Settings/ApprovalRuleService.php`, `SessionTimeoutService.php`, `SecurityAlertService.php`, `NotificationPreferenceService.php` (chatbot review uses `app/Services/Chatbot/ChatbotReview.php`) | `resources/views/settings/` |
| Settings (part) | `settings/configurableTypes.php`, `settings/notificationManagement.php`, `settings/email_dashboard.php`, `settings/module_name.php`, `settings/viewNotification.php` | `app/Http/Controllers/Settings/` | `app/Settings/ConfigurableTypeService.php`, `NotificationAlertService.php`, `EmailLogService.php` (system status uses `app/Support/system_status.php`) | `resources/views/settings/` |
| User (part) | `user/pdfReportPassword.php`, `user/userLog.php`, `user/setting.php`, `user/roleType.php` | `app/Http/Controllers/User/` | `app/Account/ExportProtectionService.php`, `AccountSettingsService.php`, `app/Rbac/RoleTypeService.php` | `resources/views/user/` |
| User (part) | `user/profile.php`, `user/changePassword.php`, `user/userProfile.php`, `user/createUser.php`, `user/security.php` | `app/Http/Controllers/User/` | `app/Account/ProfileService.php`, `PasswordService.php`, `UserAccountService.php`, `AccountCreationService.php` (sign-in & security uses `app/Support/login_security.php` and `passkeys.php`) | `resources/views/user/` |

The former shell redirects valid saved bookmarks to their native PHP page. It does not render an iframe. `app/Support/navigation.php` validates destinations against explicit UI-page lists, preserves filters and anchors, and removes obsolete `embed` parameters. Invalid destinations fall back to the dashboard; legacy POST requests receive HTTP 405 instead of silently discarding the submitted body.

Feature handlers are still responsible for their existing queries, role checks, form processing and responses. Their shared layout includes now point directly to the canonical view files. Former root helpers such as the former `sidebar.php`, `profile.php` and `loader.php` have been replaced by their shared view locations; they are not additional application pages.

## Workspace navigation

`bootstrap/app.php` starts the response preparation in `app/Support/page_response.php` after authentication checks. Complete workspace documents with the shared shell markers receive an allowlist of UI routes, inert page-script descriptors and markers for page-specific styles. The scripts inside the persistent shell and the shared assets stay outside that page lifecycle. Standalone documents and documents using module scripts keep their ordinary response behavior.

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

Protected native feature pages require `bootstrap/app.php` before request handlers or HTML output. It loads paths and navigation support, starts the session, checks the user and employee identifiers, applies the existing 15-minute inactivity limit, and loads `app/Middleware/ensure-active-user.php`. Page-specific permissions remain in their feature handlers.

For a feature handler located inside `public/user/` or another public module:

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

`tools/` contains CLI developer scripts and scheduled jobs. Inspect a diagnostic before running it: the mail test can send a message, and integration examples can contact external services. Do not publish replacement test URLs. Run scheduled email work using `php tools/cron/email_notifications.php`.

Environment files and service account keys remain outside `public/` and out of source control. Existing media URLs and upload/database path values are preserved. Direct media downloads retain their existing access behavior: a public directory does not apply session checks to images or attachments. Confidential uploads need a separately authorized download handler and private storage; see [security notes](security.md).

When adding code, use `app/` for shared server behavior, `resources/views/` for markup, `public/assets/` for browser files and `storage/` for generated runtime artifacts. Existing public PHP handlers are retained for compatibility; new shared business behavior should be extracted into `app/` rather than duplicated across pages. Avoid adding application pages or feature folders to the project root.
