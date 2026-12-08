<?php

/**
 * Every page address and the controller that draws it: 'hr3/leave/assign-leave.php' (the URL under the site,
 * public/hr3/leave/assign-leave.php before) => app/Http/Controllers/Hr3/Leave/AssignLeaveController.php.
 * public/router.php reads this list; there is no file per page under public/ any more. Files that do their own work
 * (downloads, JSON endpoints, the clock-in kiosk, cron jobs, sign-in steps) are still real files under public/, and so
 * is public/index.php (the sign-in page, opened for the bare site address).
 * Department pages sign the user in first (bootstrap/app.php). The site pages at the end handle sign-in themselves;
 * the router runs app/System/audit-request.php before them (idle timeout, form token, audit trail).
 * A new page: add its line here, in its department's group (docs/architecture.md, "Department folders").
 * Old addresses that moved are in app/Http/redirects.php.
 */

return [
    // HR1 Talent Acquisition
    'hr1/applicants/application.php' => 'Hr1/Applicants/ApplicationController.php',
    'hr1/applicants/interviews.php' => 'Hr1/Applicants/InterviewsController.php',
    'hr1/applicants/offers.php' => 'Hr1/Applicants/OffersController.php',
    'hr1/applicants/pipeline.php' => 'Hr1/Applicants/PipelineController.php',
    'hr1/onboarding/requirements.php' => 'Hr1/Onboarding/RequirementsController.php',
    'hr1/onboarding/tasks.php' => 'Hr1/Onboarding/TasksController.php',
    'hr1/onboarding/templates.php' => 'Hr1/Onboarding/TemplatesController.php',
    'hr1/performance/appraisals.php' => 'Hr1/Performance/AppraisalsController.php',
    'hr1/performance/my-appraisal.php' => 'Hr1/Performance/MyAppraisalController.php',
    'hr1/performance/probation.php' => 'Hr1/Performance/ProbationController.php',
    'hr1/recognition/wall.php' => 'Hr1/Recognition/WallController.php',
    'hr1/recruitment/postings.php' => 'Hr1/Recruitment/PostingsController.php',
    'hr1/recruitment/requisitions.php' => 'Hr1/Recruitment/RequisitionsController.php',

    // HR2 Talent Development
    'hr2/competency/assessments.php' => 'Hr2/Competency/AssessmentsController.php',
    'hr2/competency/library.php' => 'Hr2/Competency/LibraryController.php',
    'hr2/ess/documents.php' => 'Hr2/Ess/DocumentsController.php',
    'hr2/ess/home.php' => 'Hr2/Ess/HomeController.php',
    'hr2/ess/payslips.php' => 'Hr2/Ess/PayslipsController.php',
    'hr2/ess/profile-requests.php' => 'Hr2/Ess/ProfileRequestsController.php',
    'hr2/ess/resign.php' => 'Hr2/Ess/ResignController.php',
    'hr2/learning/course.php' => 'Hr2/Learning/CourseController.php',
    'hr2/learning/courses.php' => 'Hr2/Learning/CoursesController.php',
    'hr2/learning/my-learning.php' => 'Hr2/Learning/MyLearningController.php',
    'hr2/succession/plans.php' => 'Hr2/Succession/PlansController.php',
    'hr2/training/sessions.php' => 'Hr2/Training/SessionsController.php',

    // HR3 Workforce
    'hr3/claims/claims.php' => 'Hr3/Claims/ClaimsController.php',
    'hr3/claims/claims-view.php' => 'Hr3/Claims/ClaimsViewController.php',
    'hr3/claims/employee-claims-detail.php' => 'Hr3/Claims/EmployeeClaimsDetailController.php',
    'hr3/claims/employee-claims-list.php' => 'Hr3/Claims/EmployeeClaimsListController.php',
    'hr3/claims/expenses-type.php' => 'Hr3/Claims/ExpensesTypeController.php',
    'hr3/claims/view-assign-claim.php' => 'Hr3/Claims/ViewAssignClaimController.php',
    'hr3/leave/assign-leave.php' => 'Hr3/Leave/AssignLeaveController.php',
    'hr3/leave/blackouts.php' => 'Hr3/Leave/BlackoutsController.php',
    'hr3/leave/calendar.php' => 'Hr3/Leave/CalendarController.php',
    'hr3/leave/employee-leave-balance.php' => 'Hr3/Leave/EmployeeLeaveBalanceController.php',
    'hr3/leave/leave-balance.php' => 'Hr3/Leave/LeaveBalanceController.php',
    'hr3/leave/leave-type.php' => 'Hr3/Leave/LeaveTypeController.php',
    'hr3/overtime/official-business.php' => 'Hr3/Overtime/OfficialBusinessController.php',
    'hr3/overtime/requests.php' => 'Hr3/Overtime/RequestsController.php',
    'hr3/shift/add-shift.php' => 'Hr3/Shift/AddShiftController.php',
    'hr3/shift/assign-shift.php' => 'Hr3/Shift/AssignShiftController.php',
    'hr3/shift/holiday.php' => 'Hr3/Shift/HolidayController.php',
    'hr3/shift/no-shift.php' => 'Hr3/Shift/NoShiftController.php',
    'hr3/shift/pdfreport.php' => 'Hr3/Shift/PdfreportController.php',
    'hr3/shift/publish.php' => 'Hr3/Shift/PublishController.php',
    'hr3/shift/req-shift.php' => 'Hr3/Shift/ReqShiftController.php',
    'hr3/shift/shift-auto-balance.php' => 'Hr3/Shift/ShiftAutoBalanceController.php',
    'hr3/shift/status-type.php' => 'Hr3/Shift/StatusTypeController.php',
    'hr3/shift/view-shift.php' => 'Hr3/Shift/ViewShiftController.php',
    'hr3/staffing/planner.php' => 'Hr3/Staffing/PlannerController.php',
    'hr3/time-attendance/absence-management.php' => 'Hr3/TimeAttendance/AbsenceManagementController.php',
    'hr3/time-attendance/corrections.php' => 'Hr3/TimeAttendance/CorrectionsController.php',
    'hr3/time-attendance/exceptions.php' => 'Hr3/TimeAttendance/ExceptionsController.php',
    'hr3/time-attendance/rules.php' => 'Hr3/TimeAttendance/RulesController.php',
    'hr3/time-attendance/time.php' => 'Hr3/TimeAttendance/TimeController.php',
    'hr3/time-check/set-office-location.php' => 'Hr3/TimeCheck/SetOfficeLocationController.php',
    'hr3/timesheet/cutoff.php' => 'Hr3/Timesheet/CutoffController.php',
    'hr3/timesheet/dashboard.php' => 'Hr3/Timesheet/DashboardController.php',
    'hr3/timesheet/timesheet.php' => 'Hr3/Timesheet/TimesheetController.php',
    'hr3/timesheet/timesheet15day.php' => 'Hr3/Timesheet/Timesheet15dayController.php',
    'hr3/timesheet/timesheet-report.php' => 'Hr3/Timesheet/TimesheetReportController.php',

    // HR4 Compensation and HCM
    'hr4/analytics/overview.php' => 'Hr4/Analytics/OverviewController.php',
    'hr4/benefits/my-benefits.php' => 'Hr4/Benefits/MyBenefitsController.php',
    'hr4/benefits/plans.php' => 'Hr4/Benefits/PlansController.php',
    'hr4/benefits/types.php' => 'Hr4/Benefits/TypesController.php',
    'hr4/compensation/adjustments.php' => 'Hr4/Compensation/AdjustmentsController.php',
    'hr4/compensation/grades.php' => 'Hr4/Compensation/GradesController.php',
    'hr4/diagnostics/new.php' => 'Hr4/Diagnostics/NewController.php',
    'hr4/diagnostics/reports.php' => 'Hr4/Diagnostics/ReportsController.php',
    'hr4/diagnostics/requests.php' => 'Hr4/Diagnostics/RequestsController.php',
    'hr4/diagnostics/setup.php' => 'Hr4/Diagnostics/SetupController.php',
    'hr4/loans/my-loans.php' => 'Hr4/Loans/MyLoansController.php',
    'hr4/loans/requests.php' => 'Hr4/Loans/RequestsController.php',
    'hr4/loans/types.php' => 'Hr4/Loans/TypesController.php',
    'hr4/payroll/contributions.php' => 'Hr4/Payroll/ContributionsController.php',
    'hr4/payroll/periods.php' => 'Hr4/Payroll/PeriodsController.php',
    'hr4/payroll/remittances.php' => 'Hr4/Payroll/RemittancesController.php',
    'hr4/payroll/service-charge.php' => 'Hr4/Payroll/ServiceChargeController.php',
    'hr4/separation/requests.php' => 'Hr4/Separation/RequestsController.php',
    'hr4/separation/types.php' => 'Hr4/Separation/TypesController.php',

    // ADM Administrative
    'adm/administrative/facilities.php' => 'Adm/Administrative/FacilitiesController.php',
    'adm/administrative/legal.php' => 'Adm/Administrative/LegalController.php',
    'adm/administrative/records.php' => 'Adm/Administrative/RecordsController.php',
    'adm/administrative/visitors.php' => 'Adm/Administrative/VisitorsController.php',

    // CORE1 Hotel
    'core1/hotel/frontdesk.php' => 'Core1/Hotel/FrontdeskController.php',
    'core1/hotel/guests.php' => 'Core1/Hotel/GuestsController.php',
    'core1/hotel/housekeeping.php' => 'Core1/Hotel/HousekeepingController.php',
    'core1/hotel/lost-found.php' => 'Core1/Hotel/LostFoundController.php',
    'core1/hotel/reservations.php' => 'Core1/Hotel/ReservationsController.php',
    'core1/hotel/rooms.php' => 'Core1/Hotel/RoomsController.php',
    'core1/hotel/website.php' => 'Core1/Hotel/WebsiteController.php',

    // CORE2 Restaurant
    'core2/restaurant/banquets.php' => 'Core2/Restaurant/BanquetsController.php',
    'core2/restaurant/kitchen.php' => 'Core2/Restaurant/KitchenController.php',
    'core2/restaurant/menu.php' => 'Core2/Restaurant/MenuController.php',
    'core2/restaurant/pos.php' => 'Core2/Restaurant/PosController.php',
    'core2/restaurant/qr.php' => 'Core2/Restaurant/QrController.php',
    'core2/restaurant/tables.php' => 'Core2/Restaurant/TablesController.php',

    // LOG1 Logistics 1
    'log1/logistics/assets.php' => 'Log1/Logistics/AssetsController.php',
    'log1/logistics/documents.php' => 'Log1/Logistics/DocumentsController.php',
    'log1/logistics/inventory.php' => 'Log1/Logistics/InventoryController.php',
    'log1/logistics/orders.php' => 'Log1/Logistics/OrdersController.php',
    'log1/logistics/requests.php' => 'Log1/Logistics/RequestsController.php',
    'log1/logistics/suppliers.php' => 'Log1/Logistics/SuppliersController.php',

    // LOG2 Fleet
    'log2/fleet/costs.php' => 'Log2/Fleet/CostsController.php',
    'log2/fleet/trips.php' => 'Log2/Fleet/TripsController.php',
    'log2/fleet/vehicles.php' => 'Log2/Fleet/VehiclesController.php',

    // FIN Financials
    'fin/financials/budgets.php' => 'Fin/Financials/BudgetsController.php',
    'fin/financials/ledger.php' => 'Fin/Financials/LedgerController.php',
    'fin/financials/payables.php' => 'Fin/Financials/PayablesController.php',
    'fin/financials/receivables.php' => 'Fin/Financials/ReceivablesController.php',
    'fin/financials/reports.php' => 'Fin/Financials/ReportsController.php',

    // Shared (every department)
    'shared/announcements/board.php' => 'Shared/Announcements/BoardController.php',
    'shared/approvals/inbox.php' => 'Shared/Approvals/InboxController.php',
    'shared/employee/addemployee.php' => 'Shared/Employee/AddemployeeController.php',
    'shared/employee/contract-type.php' => 'Shared/Employee/ContractTypeController.php',
    'shared/employee/department-type.php' => 'Shared/Employee/DepartmentTypeController.php',
    'shared/employee/employee.php' => 'Shared/Employee/EmployeeController.php',
    'shared/employee/government-ids.php' => 'Shared/Employee/GovernmentIdsController.php',
    'shared/employee/job-history.php' => 'Shared/Employee/JobHistoryController.php',
    'shared/employee/position-type.php' => 'Shared/Employee/PositionTypeController.php',
    'shared/employee/view-personal-details.php' => 'Shared/Employee/ViewPersonalDetailsController.php',
    'shared/executive/dashboard.php' => 'Shared/Executive/DashboardController.php',
    'shared/executive/live-office.php' => 'Shared/Executive/LiveOfficeController.php',
    'shared/rbac/assignments.php' => 'Shared/Rbac/AssignmentsController.php',
    'shared/rbac/audit-trail.php' => 'Shared/Rbac/AuditTrailController.php',
    'shared/rbac/matrix.php' => 'Shared/Rbac/MatrixController.php',
    'shared/rbac/roles.php' => 'Shared/Rbac/RolesController.php',
    'shared/settings/approval-rules.php' => 'Shared/Settings/ApprovalRulesController.php',
    'shared/settings/chatbot-review.php' => 'Shared/Settings/ChatbotReviewController.php',
    'shared/settings/configurable-types.php' => 'Shared/Settings/ConfigurableTypesController.php',
    'shared/settings/email-dashboard.php' => 'Shared/Settings/EmailDashboardController.php',
    'shared/settings/module-name.php' => 'Shared/Settings/ModuleNameController.php',
    'shared/settings/notification-management.php' => 'Shared/Settings/NotificationManagementController.php',
    'shared/settings/notification-preferences.php' => 'Shared/Settings/NotificationPreferencesController.php',
    'shared/settings/security-alerts.php' => 'Shared/Settings/SecurityAlertsController.php',
    'shared/settings/session-timeout.php' => 'Shared/Settings/SessionTimeoutController.php',
    'shared/settings/view-notification.php' => 'Shared/Settings/ViewNotificationController.php',
    'shared/user/change-password.php' => 'Shared/User/ChangePasswordController.php',
    'shared/user/create-user.php' => 'Shared/User/CreateUserController.php',
    'shared/user/pdf-report-password.php' => 'Shared/User/PdfReportPasswordController.php',
    'shared/user/profile.php' => 'Shared/User/ProfileController.php',
    'shared/user/role-type.php' => 'Shared/User/RoleTypeController.php',
    'shared/user/security.php' => 'Shared/User/SecurityController.php',
    'shared/user/setting.php' => 'Shared/User/SettingController.php',
    'shared/user/user-log.php' => 'Shared/User/UserLogController.php',
    'shared/user/user-profile.php' => 'Shared/User/UserProfileController.php',

    // Site pages outside the departments (no sign-in by the router: each controller checks what it needs)
    'logout.php' => 'Auth/LogoutController.php',
    'not-found.php' => 'Errors/NotFoundController.php',
    'app-shell.php' => 'Legacy/LegacyShellController.php',
    'fullscreen.php' => 'Legacy/LegacyFullscreenController.php',
    'skill-and-technology.php' => 'Help/TechnologyController.php',
    'chatbot.php' => 'Chat/ChatbotPageController.php',
    'get-chat-history.php' => 'Chat/GetHistoryController.php',
    'save-chat-history.php' => 'Chat/SaveHistoryController.php',
    'api/chatbot.php' => 'Chat/AssistantController.php',
];
