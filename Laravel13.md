# Moving ATIERA to Laravel 13 + Inertia.js + React

This guide explains how this project moves from its own PHP router and PHP views to **Laravel 13** on the server,
**Inertia.js v3** between server and browser, and **React** for the pages. It also shows how **every department keeps
the same process**: the same steps, statuses, approvals, permissions, ledger postings and data.

- **Status:** every page has moved and `legacy/` was removed in Phase 9 (2026-12-13); the last commit that has it is
  `230cec6`. `laravel-13` has been merged into `main`, which is now the only working branch. The phase notes below are the
  record; the sections after them are the original plan (written 2026-12-09).
- **Paths:** in the plan sections, paths such as `app/Log1/Logistics/RequestService.php` mean the old PHP app's
  files, which sat under `legacy/` from [Step 0](#6-step-0-create-the-laravel-project) until Phase 9.
- **Business rules:** the department guides in `docs/` stay the description of each process. This guide does not change
  any rule; it only says where each rule will live.

### Latest continuation: HR3 shift definitions (2026-12-10)

- The HR3 leave pages were migrated in the preceding commits. Shift definitions now use
  `app/Hr3/Shift/ShiftService.php`, `app/Http/Controllers/Hr3/Shift/AddShiftController.php` and
  `resources/js/pages/hr3/shift/add-shift.tsx`, through `/hr3/shift/add-shift`.
- `schedule.manage` with department scope can view; all scope can add, edit, switch on/off and delete.
  Worked shifts keep their times, breaks and overnight setting. Assigned shifts cannot be deleted.
  SQL, refusal messages, audit names and the existing database are preserved.
- GET/HEAD requests to `/hr3/shift/add-shift.php` redirect with their query string. Already-open legacy forms
  can still submit through the bridge. The old controller and view remain until the department's demo is complete.
- Verification: `tests/Feature/Hr3/Shift/ShiftDefinitionsTest.php` covers permissions, mutations, audit events,
  worked and future assignments, validation and old links. `tests/Database/Hr3ShiftDefinitionsTest.php` compares
  lists and mutation results against the legacy service on a disposable seeded MariaDB database.
- Next: the remaining HR3 scheduling pages (assignment, publishing, requests and auto-balance),
  then attendance, timesheets, overtime/official business and claims. Payroll still requires the comparison in phase 6.

### Latest continuation: HR3 holidays and holiday types (2026-12-10)

- `/hr3/shift/holiday` now uses `HolidayController`, `App\Hr3\Shift\HolidayService` and the React holiday page.
  Both tabs keep their add/edit/delete actions, year/month filters, current-year statistics and next holiday.
- Department-scoped `schedule.manage` can view; all scope can change holidays and types. Pay rules, paid/unpaid
  settings, audit actions, and refusal messages are preserved. A type used by any holiday cannot be deleted.
- Recurring copy keeps fixed dates and skips inactive/nonrecurring holidays, February 29 when invalid next year,
  and names already present in the destination year. Copying the same year twice does not duplicate holidays.
- Old GET/HEAD links to `/hr3/shift/holiday.php` redirect with the query string; existing legacy POST forms still work.
- Verification: `tests/Feature/Hr3/Shift/HolidaysTest.php` checks permissions, all actions, audits, dates, filters,
  statistics and redirects. `tests/Database/Hr3HolidaysTest.php` compares reads and the same mutation scenario against
  the legacy service on disposable MariaDB, including recurring copies and protected type deletion.
- Next: shift assignment, followed by the remaining scheduling pages listed above.

### Current workflow: one submodule per change (2026-12-10)

Migrate one submodule, test it, then commit and push it to `laravel-13` before starting the next.
Keep the service, controller, and React page separate, as with shift definitions and holidays.
Do not activate unfinished pages from a larger module in that commit.

### Latest continuation: HR3 Claims expense types (2026-12-10)

- Only `/hr3/claims/expenses-type` is switched to Laravel in this change, using `ExpenseTypeService`,
  `ExpensesTypeController`, and `resources/js/pages/hr3/claims/expenses-type.tsx`.
- `claims.approve` with department scope can view; all scope can save/delete. Per-line limits, receipt
  requirements, active status, validation messages and `claims.expense_type.*` audit events are preserved.
- A type used by claim expenses is deactivated instead of deleted, preserving the existing claim history.
  Its limits and receipt requirements still live in the same table used by the remaining legacy claim workflow.
- Old GET/HEAD links to `expenses-type.php` redirect with their query string. Already-open legacy forms can submit.
- Verification: `tests/Feature/Hr3/Claims/ExpenseTypesTest.php` and `tests/Database/Hr3ClaimExpenseTypesTest.php`
  check scopes, create/update/delete/deactivate, validation, audit events, redirects and parity with the legacy service.
- Still pending in Claims: filing/workflow and receipts, claims-to-review, employee list/detail, budget summary
  and its protected JSON endpoint. Their unfinished bulk draft is saved separately in Git stash and is not activated.
- Shift assignment and the remaining scheduling pages also remain pending; migrating expense types does not mark
  the scheduling module complete.

### Latest continuation: HR3 claim filing and receipts (2026-12-11)

- `/hr3/claims/claims` now uses `ClaimsController`, `ClaimService`, `ClaimWorkflow`, `ClaimsLock`, and
  `resources/js/pages/hr3/claims/claims.tsx`. This change switches only claim filing and its receipt downloads.
- Draft creation, expenses, receipts, submission, endorsement, approval, return, rejection and cancellation keep
  their existing SQL, status transitions, validation messages, audit actions, notifications and permission scopes.
  A claimant cannot decide their own claim; the endorser cannot also give final approval. FIN still pays approved claims.
- Password checks last five minutes and share the existing database-backed lockout. Showing amounts requires
  another password check; hiding amounts removes the values from server responses. Verification and visibility
  stay synchronized with the legacy claim pages while they remain in use.
- Receipt uploads keep private storage, file validation and record ownership checks. Existing claim receipt links
  through `include/hr3-file.php?kind=claim&id=...` redirect to the protected Laravel download. Other HR file kinds
  continue through legacy. Old claim-page GET/HEAD links keep their query string; existing legacy forms can submit.
- Verification: `tests/Feature/Hr3/Claims/ClaimsFilingTest.php` covers permissions, password expiry/lockout,
  amount hiding, expenses/receipts, approval separation, return/rejection/cancellation, redirects and native-session
  compatibility. `tests/Database/Hr3ClaimsFilingTest.php` compares the legacy workflow and verifies the FIN voucher,
  Paid status and balanced claim journal on a disposable test database.
- Next Claims submodule: claims-to-review (`view-assign-claim`). Employee list/detail and the budget page/JSON
  endpoint still use legacy. The separately saved bulk draft is reference material, not a completed migration.

### Latest continuation: HR3 Claims to review (2026-12-11)

- `/hr3/claims/view-assign-claim` now uses `ViewAssignClaimController`, the additional review queries in
  `ClaimService`, the existing `ClaimsLock`, and `resources/js/pages/hr3/claims/view-assign-claim.tsx`.
- Page access still requires `claims.view`. Records are selected using `claims.approve` scope (own, department,
  all); a missing approval permission or department falls back to own scope, as in legacy.
- Grouped employee counts, dashboard metrics, every filter, quick links, and password/show-hide controls are
  preserved. Metrics cover the whole scope while filters restrict the employee table. Amounts are masked on the
  server until revealed. SQL grouping names every selected nonaggregate column for Laravel's strict SQL mode.
- Review remains read-only: claim decisions stay on the filing page. Employee detail links still load the legacy
  page. Resetting the selected draft clears both Laravel and native-session selections without deleting a claim.
- Old GET/HEAD links retain their query strings. Existing legacy forms remain supported by the bridge.
- Verification: `tests/Feature/Hr3/Claims/ClaimsReviewTest.php` checks scopes, filters, locked/hidden data,
  expiry, redirects and read-only/reset behavior. `tests/Database/Hr3ClaimsReviewTest.php` compares all filter
  families and metrics against legacy for the demo employee, manager and admin on disposable MariaDB.
- Next Claims submodule: employee claims detail. Employee list and budget summary/JSON are also still pending;
  their saved bulk draft has not been activated.

### Latest continuation: HR3 employee claims detail (2026-12-11)

- `/hr3/claims/employee-claims-detail?employee_id=...` now uses `EmployeeClaimsDetailController`, the employee/history
  queries in `ClaimService`, `ClaimsLock`, and `resources/js/pages/hr3/claims/employee-claims-detail.tsx`.
- Both page entry and the selected employee are checked against `claims.view`; approval permission does not broaden
  this page's viewing scope. Missing employees redirect to filing. Full history, status counts, currency, dates,
  remarks and totals keep the legacy behavior, including inactive employees' history when the viewer is authorized.
- Password/show-hide controls retain the employee selection. Locked responses omit the history; hidden responses
  mask every amount and the total. Employee props contain only the identity, department and position shown on the
  page, excluding payroll and contact fields. Claim decisions remain on the filing page.
- Review links now use Inertia to open the detail page. Legacy employee-detail GET/HEAD links redirect with their
  query string; the legacy employee list still works through those links.
- Verification: `tests/Feature/Hr3/Claims/EmployeeClaimsDetailTest.php` covers scopes, all statuses, totals,
  passwords, private fields, empty/missing employees, read-only behavior and redirects. The corresponding
  `tests/Database/Hr3EmployeeClaimsDetailTest.php` compares temporary seven-status histories and page access with
  legacy on disposable MariaDB; all sample records are rolled back.
- Next Claims submodule: employee claims list. Budget summary and its protected JSON endpoint remain pending.

### Latest continuation: HR3 employee claims list (2026-12-11)

- `/hr3/claims/employee-claims-list` now uses `EmployeeClaimsListController`, `ClaimService::employeesWithClaims()`
  and `resources/js/pages/hr3/claims/employee-claims-list.tsx`.
- Entry still requires `claims.view`; rows use `claims.approve` scope with the legacy own-scope fallback when the
  approval permission or department is missing. Current employees (statuses 1 and 2) include zero-claim employees;
  inactive employees are excluded. Pending counts include Submitted/Endorsed, and totals include every claim status.
- The list preserves legacy's direct access to aggregate totals. Individual histories retain their password and
  amount-visibility controls. Names link to the migrated detail page; review navigation now uses Inertia.
- Old GET/HEAD links from bookmarks, notifications and the chatbot retain their query string. The legacy bridge
  still accepts already-open legacy requests. Native list routes are read-only.
- Verification: `tests/Feature/Hr3/Claims/EmployeeClaimsListTest.php` checks entry, scopes, totals, zero-claim/on-leave
  employees, inactive exclusion, missing staff links and redirects. `tests/Database/Hr3EmployeeClaimsListTest.php`
  compares three demo scopes with legacy using temporary employee/claim records, rolled back on disposable MariaDB.
- Next Claims submodule: budget summary and its protected JSON endpoint. This is the remaining Claims page.

### Latest continuation: HR3 timesheet list (2026-12-11)

- `/hr3/timesheet/timesheet` now uses `TimesheetController`, `App\Hr3\Timesheet\TimesheetService` and
  `resources/js/pages/hr3/timesheet/timesheet.tsx`. The timesheet rules from legacy `app/Hr3/time.php` live in
  `TimeRules` (day arithmetic, payroll and cut-off locks, holidays) and `TimesheetSync` (attendance and approved leave
  become Pending timesheets; Approved, Rejected and locked dates are never recalculated). `TimesheetNotices` keeps the
  waiting, decided and changed messages, and `TimesheetExportService` keeps the protected PDF, Excel and CSV downloads.
- `timesheet.view` opens the page; everyone sees their own. `timesheet.approve` at department or all scope approves
  or rejects one or many Pending timesheets, never their own, never outside their department, never on a date whose
  payroll is approved or whose cut-off is closed. Flash messages, skip reasons, audit names and notifications match legacy.
- The sync writes rows by reading first and then updating Pending rows or inserting new ones, instead of MariaDB's
  `ON DUPLICATE KEY UPDATE`, so the same code runs on SQLite in tests. Approved official business still covers
  absences through the existing `AbsenceService`. Notifications are sent during the request, not at shutdown.
- Old GET/HEAD links to `timesheet.php` redirect with their query string; already-open legacy forms can still submit.
- Verification: `tests/Feature/Hr3/Timesheet/TimesheetTest.php` covers the day arithmetic, sync, missing clock-out,
  locks, leave timesheets, scopes, decisions, notifications, form messages and old links.
  `tests/Database/Hr3TimesheetTest.php` compares the rules, day results and list with the legacy code on disposable MariaDB.
- Next: the 15-day cut-off review, the timesheet report, the cut-off page and the HR3 dashboard (all done below).

### Latest continuation: HR3 cut-off review (15-day timesheet) (2026-12-11)

- `/hr3/timesheet/timesheet15day` now uses `Timesheet15dayController`, `App\Hr3\Timesheet\PayPeriodService` and
  `resources/js/pages/hr3/timesheet/timesheet15day.tsx`.
- Entry needs `timesheet.approve` at department or all scope, as in legacy page access. The list shows the
  semi-monthly pay periods (1–15, 16 to month end) with employees, timesheets, pending, hours and a Mixed status;
  `?period=` shows one period's employees. Approving or rejecting a period decides its Pending timesheets through the
  same rules as the list (own, outside the department and payroll-locked dates are skipped), with the legacy messages,
  `timesheet.period.*` audit events and one notification per employee. `?view_pdf` / `?download_pdf` still give the
  protected PDF of period totals.
- Legacy grouped periods with MariaDB's `IF`, `DATE_FORMAT` and `LAST_DAY`; the service now reads the rows and groups
  them by `TimeRules::halfMonth()`, which gives the same periods and totals on MariaDB and SQLite.
- Old GET/HEAD links to `timesheet15day.php` redirect with their query string; already-open legacy forms can submit.
- Verification: `tests/Feature/Hr3/Timesheet/Timesheet15dayTest.php` covers periods, Mixed status, the employee
  breakdown, period decisions with skips and locks, messages, access and old links. `tests/Database/Hr3TimesheetTest.php`
  also compares the period totals with the legacy service and opens the page as the seeded manager and HR3 admin.

### Latest continuation: HR3 timesheet report (2026-12-11)

- `/hr3/timesheet/timesheet-report` now uses `TimesheetReportController`, `App\Hr3\Timesheet\TimesheetReportService`
  and `resources/js/pages/hr3/timesheet/timesheet-report.tsx`.
- Entry needs `timesheet.view` at department or all scope, as in legacy page access. Managers pick from their
  department and HR from everyone (`timesheet.approve` view scope); employees without a login are left out of the
  picker. The totals, approved count, date-range note, empty states and `?download_pdf=1` protected PDF match legacy.
- The sidebar link is shown to `timesheet.approve` holders, because the shared page data lists permission names but
  not scopes; people with department `timesheet.view` but no approval permission can still open the address.
- Old GET/HEAD links to `timesheet-report.php` redirect with their query string. The page has no forms.
- Verification: `tests/Feature/Hr3/Timesheet/TimesheetReportTest.php` covers the picker, scope, totals, another
  department's employee, access and old links. `tests/Database/Hr3TimesheetTest.php` compares the employee lists and
  rows with the legacy service on disposable MariaDB.

### Latest continuation: HR3 cut-off and hand-off to payroll (2026-12-11)

- `/hr3/timesheet/cutoff` now uses `CutoffController`, `App\Hr3\Timesheet\CutoffService` and
  `resources/js/pages/hr3/timesheet/cutoff.tsx`. The service carries the rules of legacy `app/Hr3/Timesheet/cutoff.php`:
  the periods, the checklist, closing, reopening and `payrollStatus()` (for the HR4 payroll page later).
- Entry needs `timesheet.approve` at department or all scope, or `payroll.run`, as in legacy. Managers see their
  department's checklist; HR and payroll pick a department or everyone. Only HR (`timesheet.approve` all) closes a
  finished period, with an override reason when items are open, and reopens it with a reason until a regular payroll
  for those dates is approved. The messages, audit actions (`timesheet.cutoff.close` / `.reopen`) and the `payroll.run`
  notifications match legacy.
- "Check again" and closing run the absence check (`AbsenceService::detect`), the timesheet sync and the attendance
  exception check (`ExceptionService::recheckScheduled`), in the legacy order. The exception check runs the absence
  check once more on its own; it does nothing the second time.
- Old GET/HEAD links to `cutoff.php` redirect with their query string; posts to `cutoff.php` still work.
- Verification: `tests/Feature/Hr3/Timesheet/CutoffTest.php` covers access, scope, the default period, the checklist
  counts, closing with and without open items, reopening and the payroll-approved block.
  `tests/Database/Hr3TimesheetTest.php` compares the checklists, periods and payroll status line with legacy on
  disposable MariaDB, and closes and reopens a period there inside a rolled-back transaction.

### Latest continuation: HR3 dashboard (2026-12-11)

- `/hr3/timesheet/dashboard`, the home page after sign-in, now uses `DashboardController`,
  `App\Hr3\Timesheet\DashboardService` (My day, workforce, personal view; legacy `dash_my_day()`, `dash_workforce()`,
  `dash_personal()`), `App\Hr3\Timesheet\DashboardOverview` (department snapshot, "Needs your attention" and quick
  actions; legacy `dash_overview()`, `dash_quick_actions()`) and `resources/js/pages/hr3/timesheet/dashboard.tsx`.
  It opens for every signed-in person; each block checks its own permission and scope, as in legacy. HR3 is now
  fully on Laravel.
- Shared ports used by the dashboard and kept for the phase 7 shared pages: `App\Shared\Approvals\ApprovalInbox`
  (`approvals_for_me()`, `approvals_link()`, the escalation days), `App\Shared\Notifications\NotificationRoutes`
  (notification meta and `hr_notification_link()`) and `App\Shared\Navigation\PageAccess` (`app_page_exists()`,
  `hr_notification_page_allowed()`, `dash_link()`, `hr_scope_at_least()`). Links stay on the old `.php` addresses,
  which open the legacy page or redirect to its Laravel page.
- The two charts and the today ring are drawn as SVG in the page instead of Chart.js from a CDN, so no new package was
  added; each chart keeps its "Show as table". Filters apply on change, the snapshot search and group chips work in
  the page (the chosen chip is no longer remembered per browser), and the last net pay is not sent to people without
  `payslip.view` (legacy loaded it and hid it).
- Old GET/HEAD links to `dashboard.php` redirect with their query string. A "Dashboard" link heads the sidebar.
- Verification: `tests/Feature/Hr3/Timesheet/DashboardTest.php` covers sign-in, the old address, the late/absent rule
  with grace minutes, the time labels, the display role and page links. `tests/Database/Hr3DashboardTest.php`
  compares every block with the legacy functions for 17 demo accounts across all departments, the department filter
  and period, and renders the page for a manager and an employee on disposable MariaDB (inside rolled-back transactions).

### Latest continuation: HR4 Compensation and HCM (2026-12-11)

HR4 moves one page per commit, in this order: benefit types, plans, my benefits; salary grades, adjustments;
separation types; loan types, my loans, loan requests; analytics; payroll contributions, remittances,
service charge, periods; diagnostics setup, new, requests, reports; separation requests. Each page keeps its
`.php` address as a 308 redirect for GET/HEAD links, and forms already open on a legacy page still post there.
Feature tests share `tests/Feature/Hr4/Hr4Schema.php`; MariaDB parity tests share `tests/Database/Hr4Parity.php`
(the legacy side runs as a demo account inside `hr_tx()` and is rolled back).

- **Benefit types** (`/hr4/benefits/types`): `App\Hr4\Benefits\PlanService` (the whole legacy service, plans
  included), `Hr4\Benefits\TypesController`, `resources/js/pages/hr4/benefits/types.tsx`. Company-wide
  `benefits.manage` only. A type used by plans keeps its name and is deactivated instead of deleted (info message),
  with the same `hr4.benefit_type.*` audit events. Tests: `BenefitTypesTest`, `Hr4BenefitTypesTest`.
- **Benefit plans** (`/hr4/benefits/plans`): `EnrollmentService` (the whole legacy service, the employee's
  request and cancel included), `Hr4\Benefits\PlansController`, `plans.tsx`. Any `benefits.manage` scope, as
  before. The plan form opens on the page instead of a modal and keeps what was typed after an error. The
  `ON DUPLICATE KEY UPDATE` writes became read-then-write on the `one_per_plan` key (same rows, also runs on SQLite).
  Tests: `BenefitPlansTest`, `Hr4BenefitPlansTest`.
- **My benefits** (`/hr4/benefits/my-benefits`): `Hr4\Benefits\MyBenefitsController`, `my-benefits.tsx`, using
  `EnrollmentService::plansFor/request/cancelOwn`. `benefits.enroll`; HR is told of each request as before.
  Tests: `MyBenefitsTest`, `Hr4MyBenefitsTest`.
- **Salary grades** (`/hr4/compensation/grades`): `App\Hr4\Compensation\GradeService`, `GradesController`,
  `compensation/grades.tsx`. `compensation.manage` or `compensation.approve` (both may edit, as before). Position
  grades still save when the dropdown changes. Tests: `SalaryGradesTest`, `Hr4SalaryGradesTest`.
- **Salary adjustments** (`/hr4/compensation/adjustments`): `AdjustmentService`, `AdjustmentsController`,
  `compensation/adjustments.tsx`. Proposing needs `compensation.manage`, deciding `compensation.approve`, and the
  person who proposed cannot decide. Approval updates the salary and writes the job history in one transaction,
  with the `hr4.compensation.*` audit event. Tests: `SalaryAdjustmentsTest`, `Hr4SalaryAdjustmentsTest`.
- **Separation types** (`/hr4/separation/types`): `Separation\TypeService`, `Separation\TypesController`,
  `separation/types.tsx`. Only `separation.approve` at scope `all` can open it. A type used by separations keeps its
  name and is deactivated instead of deleted; workflow types (`system_key`: Resignation, End of Contract) stay active
  and cannot be removed. Audits `hr4.separation_type.*`. Tests: `SeparationTypesTest`, `Hr4SeparationTypesTest`.
- **Loan types** (`/hr4/loans/types`): `Loans\LoanTypeService`, `Loans\TypesController`, `loans/types.tsx`. Only
  `loan.manage` at scope `all`. Company loans need an active non-cash Asset account, government loans a Liability
  account and an agency (SSS and Pag-IBIG spellings are normalised). A type used by loans only changes availability;
  deleting it deactivates it. Audits `hr4.loan_type.*`. Tests: `LoanTypesTest`, `Hr4LoanTypesTest`.
- **My loans** (`/hr4/loans/my-loans`, `loan.request`): `Loans\LoanService` (request, cancelOwn, mine, limits,
  schedule and the request rules from legacy `loans.php`), `Loans\MyLoansController`, `loans/my-loans.tsx`. Loan
  numbers come from `BudgetGuard::nextNumber('LN')` (same `erp_sequences` row as `erp_next_no`); limits read
  `payroll_settings` like `hr_setting()`. The schedule is worked out on the server. Tests: `MyLoansTest`,
  `Hr4MyLoansTest`.
- **Loans and cash advances** (`/hr4/loans/requests`, `loan.approve` or `loan.manage`): `LoanService` gains decide,
  cancel, stop, addGovernment, approvalQueues, list and outstanding; `Loans\RequestsController`, `loans/requests.tsx`.
  Approving or cancelling runs `HrVoucherSync::sync()` in place of `fin_sync_hr_vouchers()`, so the FIN payment voucher
  is created or voided as before. Each action checks the permission against the loan's employee (`hr_target`).
  `Lookups::employees()` takes an optional `Access::scopeWhere()` filter for `hr_employee_options($permission)`. The
  legacy parity harness turns audits off, so audits are checked in the feature test. Tests: `LoanRequestsTest`,
  `Hr4LoanRequestsTest`.
- **HR analytics** (`/hr4/analytics/overview`, `analytics.view`): `Analytics\OverviewService` keeps the legacy
  MariaDB queries word for word, except that the payroll query groups by `pp.period_id, pp.name, pp.end_date`, because
  Laravel's strict MySQL mode turns on `ONLY_FULL_GROUP_BY` (same rows, since `period_id` is the key). Managers see their
  own department (`Access::for()['department_id']` in place of `$_SESSION['department_id']`). The Chart.js CDN charts
  are drawn as SVG and bars in `analytics/overview.tsx`, each with the same "Show data" table. The class is not final
  so the sqlite feature test can stub the queries; `Hr4AnalyticsOverviewTest` adds payroll, recruitment, separation and
  attendance rows on both sides and compares every figure and chart for all three periods, with and without the
  department limit. Tests: `AnalyticsOverviewTest`, `Hr4AnalyticsOverviewTest`.
- **Payroll rates** (`/hr4/payroll/contributions`, `payroll.run` or `payroll.approve`; only `payroll.approve` saves):
  `Payroll\PayrollRules` holds the arithmetic from `app/Hr4/hr4.php` (`hr_setting`, `hr4_statutory`,
  `hr4_employer_shares`, `hr4_withholding_tax`, `hr4_annual_tax`, `hr4_overlap_days`, `hr4_night_hours`) with the
  same rounding, for this page and the payroll computation that follows. `Payroll\PayrollRateService`,
  `Payroll\ContributionsController`, `payroll/contributions.tsx`. Setting values and bracket rates are formatted in
  PHP as the legacy page printed them (trailing zeros dropped, rate × 100), so the page shows the same numbers.
  `Hr4PayrollRatesTest` compares contributions, employer shares and both taxes for a spread of salaries, the example
  payslip and a save against legacy. Tests: `PayrollRatesTest`, `Hr4PayrollRatesTest`.
- **Government remittances** (`/hr4/payroll/remittances`, `payroll.run`, `payroll.approve` or `fin.reports.view`;
  only `payroll.approve` saves the employer details): `Payroll\RemittanceService` ports `remittances.php` (SSS R3 with
  the MPF split, PhilHealth RF-1, Pag-IBIG MCRF, SSS / Pag-IBIG / other loan lists, BIR 1601-C and the yearly
  alphalist) from released payslips only, with the government IDs masked unless `employee.sensitive.view` is `all`.
  `Loans\LoanAccounts::AGENCY_SQL` names a loan's agency. The loan query's `GROUP BY` lists every selected column for
  MySQL strict mode, and the employer details are saved with `upsert`. `?module=fin` only changes the title, as in the
  legacy page. The legacy PDF / Excel table exports are not ported yet (no page has them in Laravel).
  `Payroll\RemittancesController`, `payroll/remittances.tsx`. Tests: `RemittancesTest`, `Hr4RemittancesTest` (every
  report for two months and an invalid month, with full and masked IDs, plus the employer save, against legacy).
- **Service charge** (`/hr4/payroll/service-charge`, `payroll.run` or `payroll.approve`; only `payroll.approve` saves):
  `Payroll\ServiceChargeRules` ports `service-charge.php` (rate, bill types, banquets, collected, days worked, the
  per-payroll distribution rounded down to the centavo, the pool row and what is waiting), reading `erp_settings`
  only as `erp_setting()` did; the payroll computation will use it. `Payroll\ServiceChargeService` keeps the page's
  lists and the settings and managerial-position saves (`upsert` instead of `ON DUPLICATE KEY`).
  `Payroll\ServiceChargeController`, `payroll/service-charge.tsx`. Tests: `ServiceChargeTest`,
  `Hr4ServiceChargeTest` (collection, days worked, two payrolls' shares and pools, waiting, the page lists and both
  saves, against legacy). The HR analytics parity test now puts departments with equal headcounts in name order on
  both sides, because MySQL returns those ties in no fixed order.
- **Payroll periods** (`/hr4/payroll/periods`, `payroll.run`, `payroll.approve` or `payroll.release`; create and
  compute need `payroll.run`): `Payroll\PayrollCompute` ports `hr4_compute_period()` (basic pay, approved HR3
  timesheets, unpaid leave by counted dates, unexcused absences saved on the absence, night differential, holiday and
  rest-day premiums by pay rule, SIL conversion, overtime capped by approved requests, late/undertime minus official
  business and half-day leave, service charge shares, statutory and employer shares, benefits, withholding tax, the
  December year-end adjustment with its refund cap, loan installments and the HR3-records check),
  `hr4_compute_thirteenth_month()`, `hr4_year_end_adjustment()`, `hr4_excused_hours()` and `hr4_unscheduled()` with the
  legacy SQL and rounding. `Loans\LoanAccounts::payrollDeductions()` ports `loan_payroll_deductions()`.
  `Payroll\PayrollPeriodService` keeps create, compute (audited), approve (FIN voucher through `HrVoucherSync`, a
  `disbursement.release` notification, audited) and send back. Approve and send back post to their own routes,
  `/hr4/payroll/periods/approve` and `/reopen`, with `permission:payroll.approve` and the `step-up` middleware
  (`approve payroll`, `send payroll back`), as FIN does. A compute's success and warnings show together. Release stays
  in FIN → Payments. `Payroll\PeriodsController`, `payroll/periods.tsx`. Tests: `PeriodsTest`, `Hr4PayrollPeriodsTest`
  (two December payrolls computed, the first recomputed, and the 13th-month run, every payslip column, loan lines,
  absences, SIL conversion, service charge pools and statuses, plus create, approve rules and the page, against legacy).
- **Diagnostic scheduling** (`/hr4/diagnostics/setup` with `diagnostic.setup`; `/new` with `diagnostic.request`;
  `/requests` with `diagnostic.request`, `diagnostic.approve` or `diagnostic.bill`; `/reports` with `diagnostic.bill`;
  `/file` for the referral slip, routing slip and signature images): `App\Hr4\Diagnostics\Diagnostics` (the legacy
  `diagnostics.php` helpers: status steps, ref numbers, profile, tier and package, signatory, mpdf referral slip, email),
  `SetupService`, `RequestService`, `ReportService`, four controllers and `hr4/diagnostics/{setup,new,requests,reports}.tsx`,
  with the legacy wording and rules (no self-approval, approver and billing steps checked against the request's
  employee before they run, one open request per employee). Settings stay in `erp_settings` (`diag_*`), saved with an
  upsert in place of `ON DUPLICATE KEY UPDATE`; the ref number reads the row's `seq` back instead of `insert_id`.
  Uploads go through `UploadStore`; files stay in `storage/private/hr`. The referral email uses Laravel `Mail` (skipped
  on a local machine, like `hr_is_local()`); the legacy "dev" flash with the slip link becomes a notice on the request
  page. `Diagnostics` is scoped per request so the controller sees those notices. Exports use the legacy protected
  export (`diagnostics`). The `.php` pages, `file.php` included, redirect to the new routes. Forms post through the
  shared `resources/js/lib/form-post.ts` (confirm text, the pressed button's value, multipart files). Tests:
  `Hr4/Diagnostics/DiagnosticsTest` and `Hr4DiagnosticsTest` (submit, approve with the automatic package, clinic change,
  date sent back, confirm, SOA, list, reports, history and notifications, against legacy; the routing-slip upload and
  the audit events are covered by the SQLite test only).
- **Separation requests** (`/hr4/separation/requests`): `App\Hr4\Separation\SeparationService` (the legacy
  service with the final pay helpers of `hr4.php`: `hr4_final_pay`, `hr4_hr3_clearance_issues`,
  `hr4_complete_separation`, and LOG1's open assets; `LoanAccounts::openCompanyBalances()` and `settleFinalPay()`),
  `Separation\RequestsController`, `separation/requests.tsx` with the printable certificate of employment (`?coe=1`,
  the app logo instead of the legacy `picture/logo2.png`). `separation.clearance.sign` or `separation.approve` opens
  it; a signer only opens employees within their clearance scope and signs only the areas `canSign()` allows.
  Recording, approving/rejecting, the exit interview and deductions need `separation.approve`. Completing posts to
  `/hr4/separation/requests/complete` behind `step-up:complete a separation and deactivate the employee account`
  (employee Terminated, account deactivated, later shifts removed, loans settled, final pay as a FIN voucher, or a
  journal entry when loans take all of it). Messages and the `hr4.separation.complete` audit are unchanged; the
  complete confirmation is a browser confirm. Tests: `SeparationRequestsTest` (permissions and scope, every action and
  message, step-up, completion effects, certificate) and `Hr4SeparationRequestsTest` (two employees through the whole
  flow against legacy, one with a final pay voucher and one whose loans take all of it, the second completed through
  the route). On MySQL the audit row uses its own connection, so the parity test points `audit` at the test
  connection (the deactivated user row is locked by the test transaction).

**HR4 is complete:** all 19 pages run on Laravel.

### Latest continuation: Phase 6 leftovers (2026-12-12)

The standalone HR files that are not in `legacy/app/Http/routes.php` move one per commit.

- **HR1 private file download** (`/hr1/applicants/file`): `Hr1\Applicants\FileController` sends résumés and cover
  letters (`recruitment.application.view` on the application, so the interview panel can open them), pre-employment
  requirements (`onboarding.document.verify`) and 201-file documents (`employee.sensitive.view` on the employee).
  `App\Support\PrivateFile` is the shared `hr_send_private_file()` (Diagnostics files use it too). The `.php` address
  redirects (308). Test: `Hr1/Applicants/ApplicantFileTest`.
- **HR3 attendance report PDF** (`/hr3/time-attendance/employee-attendance-report`): `AttendanceReportService` (the
  legacy query in the `attendance.view` scope, the three date messages as 400 text, the same landscape layout) and
  `AttendanceReportController`; the legacy export protection through `TimesheetExportService::sendPdf()` (now with
  an orientation). The Attendance log links to the new address; the `.php` address redirects (308). Test:
  `Hr3/TimeAttendance/AttendanceReportTest`.
- **HR3 absence detection runner** (`cronjob-absence.php`): `AbsenceDetection` (dates, `all`, `stats`, windows of 92
  days over `AbsenceService::detect()`), the command `php artisan hr3:detect-absences [all|start end|stats ...]`
  and `AbsenceDetectionController`, which keeps the browser address `/hr3/time-attendance/cronjob-absence.php` and its
  JSON for attendance approvers (signed-out requests now go to sign-in instead of a 403 JSON). The daily
  `hr3:attendance-exceptions` schedule already detects absences. Tests in `AbsenceManagementTest`.
- **HR3 clock-in kiosk** (`/hr3/time-check/clockin-python.php`, `verify-python.php`, `geo-location.php`, exact
  addresses kept for kiosk devices, no sign-in): `KioskController` with `KioskGuard` (registered kiosk, office
  network, location less than 15 minutes old), `FaceService` (the loopback-only Python face service, ON/OFF switch),
  `FaceAttendance` (the clock-in / clock-out rule and the save, then the timesheet and this employee's exception scan
  through the new `ExceptionService::scanEmployee()`), `Hr3Files` (private camera photos, reference photo paths) and
  `App\Support\RateLimit` (the `rate_limits` table). The page is `resources/views/hr3/clockin-python.blade.php`, the
  legacy markup unchanged with `partials/legacy-assets` for the shared `assets/` files (linked into `public/` during
  the move) and `assets/js/face-clock-python.js`. Test: `Hr3/TimeCheck/KioskTest`.

**Phase 6 is complete:** every HR1–HR4 page and HR file runs on Laravel. Before switching for real, compute one
payroll period in both systems on a copy of the real database and compare every payslip (the MariaDB parity tests do
this on the demo data).

### Latest continuation: Phase 5 leftovers, the guest website (2026-12-12)

`/booking/` keeps its addresses (emails, printed links). `App\Core1\Booking\BookingSite` is `booking.php` and
`site.php` (site info with the legacy defaults, flash messages, attempt limits per session and per address, mobile
numbers, the guest account in the Laravel session with the 30-minute idle sign-out, table slots, opening hours);
`resources/views/booking/layout.blade.php` is `booking_head/open/close`. Routes in `routes/booking.php`.

- **Photos and feedback**: `Booking\PhotoController` (`photo.php`, only files registered in `site_photos`) and
  `Booking\FeedbackController` (`feedback.php`, once per checked-out stay, low ratings tell guest managers).
  Test: `Booking/BookingPagesTest`.
- **Lost & Found for guests**: `Booking\LostFoundController` (`lost-found.php`): report (honeypot, 3 an hour, the mobile
  check) through `LostFoundService::createInquiry()` and the status check through the new
  `LostFoundService::guestStatus()`. Only rule messages reach the guest; database errors are not shown.
  Test: `Booking/LostFoundGuestTest`.
- **QR ordering for guests**: `Booking\OrderController` (`order.php`) on the new `App\Core2\Restaurant\QrGuestService`
  (the guest half of `qr-ordering.php`: target, room stay and last-name check, opening hours, menu, cart, totals with
  service charge, placing the order, guest status; staff accept in `QrService` as before). Test: `Booking/QrOrderTest`.
- **Guest accounts**: `Booking\AccountController` (`account.php`): sign-up (same checks and messages), the emailed
  verification and reset links (hashed tokens, 1 day / 1 hour; local development shows the link on screen), sign-in,
  sign-out, the 30-minute idle sign-out, and the list of room and table requests made with the email. The signed-in
  guest is kept in the Laravel session now, so guests signed in on the old page sign in once more.
  Test: `Booking/GuestAccountTest`.
- **Landing page**: `Booking\HomeController` (`/booking/` and `index.php`): the stay planner with free rooms and the
  stay price, the room request (`HotelOperations` availability, quote and guest), the table request, the "My booking"
  lookup. Its view `resources/views/booking/index.php` is the legacy markup as a plain PHP view (helper calls replaced),
  between the `booking._open` / `booking._close` partials. Test: `Booking/HomePageTest`.

Checked against the legacy site on the same database: every guest page renders the same HTML apart from the form
token and file version stamps (landing page in four states, account, register, forgot, lost & found, its status,
feedback, order).

- **Self-service kiosk** (`/kiosk/`, `api.php`, `status.php`, exact addresses kept for kiosk screens):
  `Kiosk\GuestKioskController` on `App\Core1\Booking\GuestKiosk` (`guest-kiosk.php`: device key, menu with AI codes,
  cart in the session, food orders into the QR queue paid at the counter, stay checks, free rooms, room requests).
  `api.php` checks the kiosk session's token itself (excluded from `PreventRequestForgery`) so an expired screen gets
  the `{code: token}` answer with a fresh token, as `assets/js/kiosk.js` expects. The AI helper uses
  `App\Services\Kiosk\KioskAssistant` with `App\Services\Chatbot\GroqClient`, `ChatbotProviderBudget`,
  `ChatbotStorage` (now `storage/chatbot`) and `GroqRateLimitException`, ported for ATIERAbot too
  (`services.groq.*`). Only rule messages are passed back to the model. Test: `Booking/GuestKioskTest`.

**Phase 5 is complete:** the guest website and the kiosk run on Laravel.

### Latest continuation: Phase 7, shared pages (2026-12-12)

Shared pages live in `routes/departments/shared.php`, `App\Shared\…`, `Http\Controllers\Shared\…` and
`resources/js/pages/shared/…`; each keeps its `.php` address as a 308 redirect.

- **Employment types** (`/shared/employee/contract-type`): `Shared\Employee\ContractTypeService`,
  `ContractTypeController`, `shared/employee/contract-type.tsx`. Company-wide `employee.edit` only; built-in types
  keep their name and probation setting, used types keep the probation setting and are deactivated instead of
  deleted; audits `hr1.contract_type.*`. Tests: `Shared/Employee/ContractTypeTest`, `SharedContractTypesTest`.
- **Departments and positions** (`/shared/employee/department-type`, `/position-type`): `Shared\Employee\OrganizationService`
  and two controllers; company-wide `employee.edit` (the legacy page-access rule), same plain add / edit / delete as
  before (a position's unknown department means every department). The legacy modals became a side panel.
  Test: `Shared/Employee/OrganizationTypesTest`.
- **201 file and job history** (`/shared/employee/job-history`): `Shared\Employee\JobHistoryService` and
  `EmployeeRecords` (`hr_employee()`, position options); `employee.view` in scope, `employee.status.change` records a
  transfer, promotion or demotion (master record + history, audit `hr4.employee.*`, notices). Salaries are left out of
  the page data for viewers without `employee.sensitive.view` (legacy only hid them on screen).
  Test: `Shared/Employee/JobHistoryTest`.
- **Government IDs and bank account** (`/shared/employee/government-ids`): `Shared\Employee\GovernmentIdService`
  (encrypted with `FieldCrypto`, a change to an existing bank account waits for another HR person, onboarding tasks
  closed, audits `hr4.employee.government_ids` / `bank.change.*`). Bank changes and confirmations need a fresh step-up
  through the new `App\Support\StepUp` (only when bank details are sent, as before). Viewers who cannot edit get
  masked numbers only. Test: `Shared/Employee/GovernmentIdsTest`.
- **Employee list and delete** (`/shared/employee/employee`, POST `/shared/employee/delete-employee`):
  `Shared\Employee\EmployeeService::search()` in the `employee.view` scope with the name, department and position
  filters; company-wide `employee.edit` deletes one or several (audit `employee.employee.delete`). A failed delete says
  the employee still has linked records instead of showing the database error. Test: `Shared/Employee/EmployeeListTest`.
- **Employee details and edit** (`/shared/employee/view-personal-details`, replacing `update-employee.php` too):
  `EmployeeService::update()` with the legacy checks (position in the department unless unchanged, active employment
  type, date checks), the account phone sync, and `App\Shared\User\UserAccounts` turning the account off when the
  status becomes Terminated (sessions ended, remembered devices forgotten, audit `user.disable`). Read-only for other
  viewers; the salary is shown only with `employee.sensitive.view` (legacy showed it to every viewer).
  Test: `Shared/Employee/PersonalDetailsTest`.
- **Add employee** (`/shared/employee/addemployee`): `Shared\Employee\NewEmployeeService` with every legacy check and
  message, and the optional sign-in account through `App\Shared\User\UserAccounts::createAccount()` (the account rules
  of `user-accounts.php`: creator scope, role blocks, username suggestion, emailed invite or one-time password, audits
  `user.create`, `rbac.role.add`, `user.invite.sent`), ready for the Create user page. Test: `Shared/Employee/AddEmployeeTest`.

The employee pages are done (the standalone `update-employee.php` and `delete-employee.php` are replaced too).

- **Helpdesk** (`/shared/helpdesk/new`, `my-tickets`, `queue`, `ticket`, `admin`, `dashboard`):
  `App\Shared\Helpdesk\TicketService` (requests to a department, assign / pick up, status workflow with SLA pauses,
  comments and internal notes, cancel / confirm / reopen, a hotel room taken out of order and given back, categories,
  SLA rules), `SlaService` (deadlines, 75% warnings, breach escalation; `php artisan helpdesk:sla-check`, scheduled every
  five minutes) and `HelpdeskReportService` (MySQL date functions). One `HelpdeskController`; private photos through
  `PrivateFile`. The workflow SQL is portable (no `FIELD()`, `<=>`, `INSERT IGNORE … UUID()`), so it also runs in the
  SQLite feature tests. Tests: `Shared/Helpdesk/HelpdeskTest`, `SharedHelpdeskTest` (dashboard, queue, SLA rules).
- **My approvals** (`/shared/approvals/inbox`): the existing `ApprovalInbox::forMe()` plus the new
  `Shared\Approvals\BackupApprovers` (own backup with the department / company-wide rule, dates or approved leave,
  HR's list of everyone's backups for `approval.delegate.manage`, audits `approvals.backup.*`, notices).
  Tests: `Shared/Approvals/InboxTest`, `SharedApprovalsTest` (counts, backup choices and permissions for demo approvers).
- **Announcements** (`/shared/announcements/board`): `App\Shared\Announcements\AnnouncementService` (HR posts to
  everyone or a department, managers to their own; optional PDF through `UploadStore`; notifies the audience; "I have
  read this"; archive; who-read-it report). `?file=` opens the attachment for its audience only, `?report=` shows the
  acknowledgments. The stored file path is no longer sent to the browser. Test: `Shared/Announcements/BoardTest`.
- **Settings: approval limits, security alerts, email dashboard** (`/shared/settings/approval-rules`,
  `security-alerts`, `email-dashboard`): `App\Shared\Settings\{ApprovalRuleService,SecurityAlertService,EmailLogService}`.
  Saving the limits is a separate POST route behind `step-up:change payment and manager approval limits`. The email
  totals use PHP dates instead of `CURDATE()` / `DATE_SUB()`, and the alerts use `CASE` instead of `FIELD()`, so the
  SQLite tests run them. Test: `Shared/Settings/SettingsPagesTest`.
- **Settings: session timeout, notification preferences** (`/shared/settings/session-timeout`,
  `notification-preferences`): `SessionTimeoutService` (5–60 minutes, audited, save behind
  `step-up:change the session timeout`; `EnsureSessionIsValid` still applies it) and `NotificationPreferenceService`
  (Bell / Email / Discord for everything and per department; Discord switches kept while Discord is not connected;
  saving without the department table keeps the "everything" switches and warns). Same test file.
- **Roles & permissions** (`/shared/rbac/roles`, `matrix`, `assignments`): `App\Shared\Rbac\RbacService` and one
  `RbacController` (role.assign or rbac.manage to view; rbac.manage creates, renames custom roles, describes, deletes,
  edits the matrix; Admin / Super Admin only by rbac.manage; never your own roles; one Super Admin stays). Step-up for
  create / delete, matrix saves and role changes (`StepUp::fresh` in the controller). `FIELD()` became `CASE`,
  `GROUP_CONCAT` a second query. The old **Settings > Role types** page (`shared/user/role-type.php`) let company-wide
  `role.assign` rename or delete any role, built-in ones too, with no audit; it now redirects to Roles, which gained a
  rename for custom roles. Tests: `Shared/Rbac/RbacTest`, `SharedRbacTest` (lists and order match legacy).
- **Audit trail** (`/shared/rbac/audit-trail`, audit.view): `App\Shared\Rbac\AuditTrailService` (filters, portable
  date range and totals, the group and module labels from `app/System/audit.php`), server-paged list of 50, one entry
  with names behind its ids. `?export=pdf|xlsx|csv` goes through `ProtectedExport` (below; the report's default level
  is "confirm", so the Laravel step-up comes first). The legacy export query gained the `audit_id` tiebreaker the list
  already used. Tests: `Shared/Rbac/AuditTrailPageTest` (including a real PDF and Excel export that opens only with its
  password), `SharedRbacTest::test_audit_trail_lists_match_legacy`.
- **Protected exports and Settings > Export protection** (`/shared/user/pdf-report-password`, GET `/include/export-download.php`):
  `App\Support\Exports\ProtectedExport` is the port of `legacy/app/System/export.php` (the report list and default
  levels, export IDs `EXP-YYMMDD-XXXX`, watermark, one-time password per file: PDF locked with mPDF, Excel / CSV in an
  AES-256 ZIP, the "Export ready" page `resources/views/exports/ready.blade.php`, the `report_exports` register with the
  password encrypted by `FieldCrypto`, 24-hour download for the creator only, cleanup, audits `export.*`). Files stay
  under `legacy/storage/private/exports` (new `legacy_storage` disk), so the legacy export pages and the Laravel
  download read the same rows. The HR3 timesheet, 15-day, timesheet report, schedule, shift report and attendance
  report exports (`TimesheetReportLayout` holds the timesheet PDF layout), the HR4 diagnostics ledger and the audit
  trail now use it instead of `require`-ing the legacy file, so they no longer need the legacy session.
  `Shared\User\ExportProtectionService` and `ExportProtectionController` with `shared/user/pdf-report-password.tsx`:
  admins and managers open it (legacy page access), `report.password.manage` changes the levels and looks up the
  password of a recent export (audited `export.password.view`); sidebar link for `report.password.manage`. The export
  tests build real files, so `phpunit.xml` sets `memory_limit` to 512M (the full run peaks near PHP's default 128 MB).
  Tests: `Exports/ProtectedExportTest`, `Exports/ExportProtectionPageTest`. No MariaDB parity test yet.
- **Change password** (`/shared/user/change-password`; `.php` 308s with its query, so `?first=1` from the sign-in
  and `EnsureSessionIsValid` still lands here): `Shared\User\PasswordService` keeps the legacy checks, their order and
  messages (leading spaces included), bcrypt hashes, the one-time password reset (`must_change_password = 0`,
  `temp_password_expires = NULL`) and `app_auth_after_password_change()` (other `user_sessions` ended with
  `password_changed`, `user_devices` remember tokens cleared). `ChangePasswordController` takes `must_change_password`
  and the session hash from the legacy session, unsets `must_change_password` there after a change, forgets the
  `remember_me` cookie, and the page `shared/user/change-password.tsx` sends the person to `/logout.php` after 5 seconds.
  Anyone signed in opens it (no permission, as before); link in the user menu (the legacy header had it there).
  Changes: errors and success come back as flash messages after a redirect; the generator uses `crypto.getRandomValues`
  and a fair shuffle instead of `Math.random`; the 5-second sign-out is a GET to `/logout.php` (the legacy fallback)
  instead of the CSRF POST. Tests: `Shared/User/ChangePasswordTest`, parity `Database/SharedChangePasswordTest`.
- **User log** (`/shared/user/user-log`; admins and managers, the legacy page-access rule): `Shared\User\UserLogService`
  (30 days of successful and failed sign-ins counted in PHP, the legacy "100.00" / "0.00" rates when nobody tried; the
  list server-paged by 50 with the roles from a second query instead of `GROUP_CONCAT`) and `UserLogController` with
  `shared/user/user-log.tsx`. Changes: the search matches every word (legacy matched the whole text against
  `CONCAT_WS`), a Result filter and Sort by / Order replace the DataTables column sort, the bars can be focused with the
  keyboard. Sidebar "Login logs" for `user.manage`. Tests: `Shared/User/UserLogTest`, parity `Database/SharedUserLogTest`.
- **My settings** (`/shared/user/setting`; anyone signed in): `Shared\User\AccountSettingsService` (two-factor status,
  linked Discord account, the ATIERAbot answers this person shared: purge past 90 days, list, delete all with the audit
  `chatbot.review_shared_deleted`) and `SettingController` with `shared/user/setting.tsx`. "Connect with Discord" is
  GET `/shared/user/setting/discord-connect`; the state-and-back step moved into `DiscordLinkService::start()`, which the
  Roster uses too, and the callback returns to `setting.php` (308 here). Changes: an account without an employee record
  gets the page with a note instead of a redirect / "employee_id not found" error; the Settings module heartbeat is not
  kept; the user menu has "My profile" (still `profile.php`) and "Settings". Test: `Shared/User/SettingTest`.
- **My profile** (`/shared/user/profile`; anyone signed in; `/settings/profile` and the user menu go here):
  `Shared\User\ProfileService` (account with role names from a second query, the self-edit checks and messages,
  `user.profile.self_update` audit, pending requests per detail) and `ProfileController` with `shared/user/profile.tsx`.
  "Request a change" uses `Hr2\Ess\ProfileRequestService::submit()` after the `ess.profile.update` check; date problems
  use `EmployeeService::dateProblems()`; the display role uses `DashboardController::displayRole()`. Changes: form
  errors come back as validation errors (`mine`, `request`) so the dialog stays open with what was typed; the language
  list keeps a stored value outside the list. **Sign-in & security** (`security.php`) waits for Phase 8: it uses the
  same TOTP, recovery code, passkey and trusted-browser code as the sign-in pages. Tests: `Shared/User/ProfileTest`,
  parity `Database/SharedProfileTest`.
- **User accounts** (`/shared/user/user-profile`; admins and managers view, the legacy page-access rule; company-wide
  `user.manage` acts through POST): `Shared\User\UserAccountService` (the list with `ua_status()` and its columns, roles
  from a second query, the totals with PHP dates, `blockReason()` = `ua_account_block_reason()`, profile and face photo
  edit, delete) on top of `UserAccounts` (invite, one-time password, turn on / off). `UploadStore::storeFace()` is
  `hr3_store_face()` (JPG / PNG / WebP, cleaned, scanned, `private:faces/<hex>.<ext>`). Step-up for one-time password,
  turn on / off and delete, after the block check (legacy order). Changes: the edit checks the phone (11 digits) and the
  timezone (legacy saved anything), creates the profile row when missing (legacy's UPDATE did nothing), and is audited
  `user.profile.update`; delete runs in one transaction, is audited `user.delete` and says so when other records still
  point to the account; the one-time password shows in a notice instead of a flash string; the photo is checked before
  anything is saved. Sidebar "User accounts" for `user.manage`. Tests: `Shared/User/UserAccountsTest`, parity
  `Database/SharedUserAccountsTest`.
- **Create account** (`/shared/user/create-user`; `user.invite` for a department, company-wide `user.invite` /
  `user.manage` for everyone): `Shared\User\AccountCreationService` (`departmentArea()`, `suggestedRoles()`, the employees
  without an account in the creator's reach, `createMany()` up to 50) on top of `UserAccounts::createAccount()`;
  `CreateUserController` with `shared/user/create-user.tsx` (One person: who, access, sign-in, review; Several people:
  the same roles for everyone ticked). Every create needs a fresh step-up. Changes: the page shows "Confirm it's you"
  before the form is filled when the step-up is not fresh (legacy asked after submit, which lost the typed form); errors
  come back as `form` validation errors with the input kept; results are flashed once (`account_results`). The
  "no longer employed" filter is `(e.status IS NULL OR e.status <> 4)` (same result as legacy `COALESCE`, portable).
  Sidebar "Create account". Tests: `Shared/User/CreateUserTest`, parity `Database/SharedCreateUserTest`.

The user pages are done except **Sign-in & security**, which moves with Phase 8.
- **Dropdown types** (`/shared/settings/configurable-types`; each group's permission at its minimum scope, company-wide
  by default): `Shared\Settings\ConfigurableTypeService` (`GROUPS` = `hr_configurable_type_groups()`, usage by name and by
  id for the mirrored groups, save / remove with the legacy rules and messages, mirror tables `request_types` and
  `claim_event_types` kept in step, audits `configurable_type.*`) and `ConfigurableTypesController` with
  `shared/settings/configurable-types.tsx`. The "More HR3 settings" links are a fixed list of the HR3 tabs marked
  `configure` (same permissions and scopes). Changes: form errors come back as validation errors (`type`), the mirror
  `updated_at` uses PHP time instead of `NOW()`, every "Manage types" link points at the new address, sidebar
  "Dropdown types". Tests: `Shared/Settings/ConfigurableTypesTest`, parity `Database/SharedConfigurableTypesTest`
  (every group's list and usage, add / duplicate / empty / remove).
- **Notification management** (`/shared/settings/notification-management`; company-wide `user.manage`, the legacy
  controller's rule): `Shared\Settings\NotificationAlertService` (type labels, department switch that also covers the
  existing notifications, one notification's switch, filters, who a notification is about and who received it, one
  query per table) and `NotificationRoutes::departmentsSql()` (= `hr_notification_departments_sql()`, 'ATIERA' is
  everything not listed). Server-paged by 25, newest first. Changes: a search box (title / message, the legacy table
  search) replaces the DataTables column sort; the "last N days" filter and the names use PHP instead of
  `NOW() - INTERVAL` and `CONCAT_WS`; the department switch is an UPDATE-or-INSERT in a transaction instead of
  `ON DUPLICATE KEY`. Sidebar "Notification management" for `user.manage`. Tests:
  `Shared/Settings/NotificationManagementTest`, parity `Database/SharedNotificationManagementTest`.
- **Notifications page and the bell feed** (`/shared/settings/view-notification`; anyone signed in):
  `App\Shared\Notifications\NotificationFeed` (= `notification-scope.php` + the include/ endpoints: own notifications,
  departments hidden from the bell except `needs_action`, per-department summary with `CASE` instead of
  `SUM(is_read = 0)`, "load more" cursor, mark read / all read, open) and `Settings\NotificationsController`.
  Laravel now serves GET `/include/get-notifications.php` (also for the legacy pages' bell) and
  `/include/open-notification.php` (email links); the React page marks read through POST `/shared/notifications/read`
  and `/read-all` (Laravel CSRF). **The legacy `include/mark-as-read.php` and `mark-all-as-read.php` stay** for the
  legacy header's bell (it sends the legacy form token) until Phase 9. `unreadNotifications` is now a real shared prop
  (the sidebar shows "Notifications (n)"). A click opens the link with a full page load, since it may still be a legacy
  page. Tests: `Shared/Settings/NotificationsTest`, parity `Database/SharedNotificationsTest`.
- **ATIERAbot review** (`/shared/settings/chatbot-review`; `chatbot.review` route middleware):
  `Shared\Settings\ChatbotReviewService` (the store and the review rules of `ChatbotReview`: statuses, reasons, the
  evaluation test case with its legacy messages, `casesFile()`) and `ChatbotReviewController` with
  `shared/settings/chatbot-review.tsx` (status cards, list by 50, one answer with the decision form, test-case JSON
  download, audits `chatbot.review_updated` / `chatbot.review_cases_exported`). `redact()` and `sourceTitles()` stay
  with the chatbot itself (moved later). Changes: the purge and `reviewed_at` use PHP time; a wrong test case comes
  back as a `review` validation error with the form kept; the test-case fields are disabled unless the status is Test
  case. Sidebar "ATIERAbot review". Tests: `Shared/Settings/ChatbotReviewTest`, parity `Database/SharedChatbotReviewTest`.
- **GM dashboard** (`/shared/executive/dashboard`; `executive.dashboard.view` route middleware):
  `Shared\Executive\DashboardService` (= `DashboardService` + `executive.php`: period, revenue by stream from the ledger,
  labor, rooms / ADR / RevPAR with the VAT split, restaurant, today, money with `LedgerService::balance()`, logistics with
  `StockLedger::lowStock()`, waiting from `ApprovalInbox::sources()` (a source whose SQL cannot run is skipped, as
  before), 30-day trend) and `Shared\Executive\DashboardController` with `shared/executive/dashboard.tsx`. Chart.js is
  replaced by two inline SVG charts (stacked revenue bars with the validated three-colour palette and a legend, an
  occupancy line) with hover read-outs and "Show as table". Dates use Carbon (`subMonthNoOverflow` for the month
  before, as `strtotime('-1 month')` on the 1st). The "Open" links go to the Laravel addresses. Sidebar "GM dashboard".
  Tests: `Shared/Executive/DashboardTest`, parity `Database/SharedExecutiveDashboardTest` (this month and two months
  ago, every figure).
- **Live Office** (`/shared/executive/live-office`, feed `/shared/executive/live-office/feed` and the old
  `live-office-feed.php` address; `executive.dashboard.view`): `Shared\Executive\LiveOffice` (= `live-office.php`: zones,
  scenes, staff and status, online users, viewing, events after a cursor, today's counts) and `Shared\Executive\Presence`
  (= `presence.php`, with the page titles of `hr-pages.php`). The page is a **full Blade page**
  (`resources/views/executive/live-office.blade.php`, the legacy markup and styles with the theme tokens it needs), not an
  Inertia page, so the unchanged 3D scene (copied to `public/assets/js/live-office.js`, three.js from the import map)
  keeps its own timers and listeners; the sidebar item uses the new `NavItem.reload` (a normal link). **New:**
  `RecordPresence` middleware notes the page on every Laravel page load (GET answered with HTML or an Inertia page, not
  partial reloads or JSON) as `<path>.php`, so people on Laravel pages show up in the Live Office again (only legacy pages
  did before). The Live Office feed and the bell feed are "passive" routes in `EnsureSessionIsValid` (polling does not
  count as activity, as before). `AuditTrail::group()` is now public static. Delete `legacy/public/assets/js/live-office.js`
  with legacy/. Tests: `Shared/Executive/LiveOfficeTest`, parity `Database/SharedLiveOfficeTest`.
- **Scheduled jobs and backups** (artisan): `backup:run`, `backup:tool`, `approvals:escalate`, `hr1:retention`,
  `lostfound:expire`, `notifications:reminders`, `notifications:email`, `notifications:discord`, `face:switch`, all in
  `routes/console.php` (`php artisan schedule:run` every minute replaces the crontab of `tools/cron/*.php`).
  `App\System\Backup\Backup` keeps the legacy file format (tested both ways). `TrackedCommand` / `App\System\CronJobs`
  write the same `cron_status.json`. Shared files live under `config('atiera.data_root')` (default `storage/` since
  Phase 9). The face helper (`python/face_service/watch.sh`) calls `php artisan face:switch` (Phase 9).
- **System status and Monitoring & Maintenance** (`/shared/settings/system-status`, `/system-health`; company-wide
  `user.manage`): `App\System\SystemStatus` (= `system-status.php`, ages in PHP) and `Settings\SystemController`; backups
  (download after a step-up), "Run now" through `CronJobs::runNow()` (Artisan), the face switch, 10-second refresh with
  partial reloads. Tests: `Shared/Settings/SystemPagesTest`, parity `Database/SystemStatusTest` (department status, and a
  real backup restored into `atiera_db_test_restore`).
- **Email and Discord notification settings** (`/shared/settings/email-notification`, `/discord-management-notification`;
  company-wide `user.manage`): `EmailSettingsController` (summary, Send now after a step-up, `?view=1` logs, `?diagnose=1`,
  `?stats=1` JSON) and `DiscordConsoleController` (connected people, waiting notifications, send ticked / all / test after
  a step-up, last 50 sent). The old `process-discord-notifications-cron.php` and `send-discord-notification.php` addresses
  open the console; the job itself is `php artisan notifications:discord`. Change: the console's discord_log rows now keep
  the recipient (legacy passed it under the wrong key). Test: `Shared/Settings/DeliverySettingsTest`.
- **Header tools and System Help**: the Laravel header (`components/header-tools.tsx` in `app-sidebar-header.tsx`) now has
  what the legacy header had: page search (`SearchIndex` = `search-index.php`, served at `/include/search.php`), the
  notification bell (polls every 30 s), the server clock with today's details (`ClockInfo` = `clock-info.php`, at
  `/include/clock-info.php`), System Help (`/shared/help`, guides in `resources/data/help-guides.php`, the narrated
  walkthrough, the ATIERAbot commands; `include/system-help.php` 308s) and full screen (`POST /shared/header/fullscreen`).
  The PDF / Excel table export (`table-export.js`) became an **Export** menu in the header on report pages
  (`tableExport` shared prop from `ProtectedExport::REPORTS`, `POST /shared/exports/table`): it lists the page's report
  tables and sends the rows on screen (paged lists export the page shown). The legacy pages keep their own
  `update-fullscreen-pref.php` and `export-table.php` (legacy form token) until Phase 9. Tests: `Shared/HeaderTest`,
  parity `Database/SharedHeaderTest` (search for two accounts).
- **Site leftovers** (`SiteController`, `routes/web.php`): `verify/document.php` is a public Blade page
  (`verify-document.blade.php`; 20 checks per session and 60 per address in 10 minutes via `RateLimiter`),
  `skill-and-technology.php` an Inertia page (`resources/data/technology.json`), `app-shell.php?page=` a safe redirect,
  `fullscreen.php` / `not-found.php` go to the dashboard, `config/heartbeat.php` answers 204 (the heartbeat list is
  read-only history now), `shared/employee/update-employee.php` 308s to the employee details page. Test: `SiteTest`.
- **ATIERAbot** (`App\Services\Chatbot`, `Shared\ChatbotController`): the legacy services are ported with their SQL
  unchanged (tools read through `Db`; `DbHrActionStore` is the confirmation store). `ChatbotHr3` gives the write tools
  the HR3 rules and notifications on the Laravel services (leave and schedule notices after commit, correction
  decisions through `CorrectionService::decide`, `RosterService::notifyScheduleChanged`). `ChatbotIdentity` reads the
  employee, roles and permissions fresh on every message (`Access`). Addresses: `POST /api/chatbot.php` (JSON or
  NDJSON progress, confirm, feedback), `/get-chat-history.php`, `/save-chat-history.php`, `/chatbot.php` (the panel on
  its own page), `/api/chatbot-api.php` and `/api/chatbotApi.php` (the two chatbot actions, else 410). The panel is
  `resources/views/chatbot/widget.blade.php`, included by `app.blade.php` on staff pages outside the React root, so it
  stays open between Inertia visits; it never breaks a page (`ChatbotWidget::data` returns null on any error). The
  page catalog is `resources/data/hr-module-pages.php`; knowledge is `resources/chatbot/knowledge`. Changes: CSRF is
  Laravel's token (no separate `chatbot_csrf`); page links are checked against Laravel routes, and a page whose old
  `.php` address is not a Laravel route is linked at its Laravel address; `redact()` / `sourceTitles()` / `add()` are in
  `ChatbotReviewService`. Fixed: `GroqClient` (ported earlier for the kiosk) rejected every tool call because
  `stdClass` was not imported. Tests: `Shared/ChatbotTest`, parity `Database/ChatbotParityTest` (tools, links and
  shortcuts for admin/manager/employee; preview + confirm of leave, claim draft and shift assignment).
  The legacy `tests/php/chatbot-*.php` checks pass against the Laravel classes and should be ported when legacy tests go.
- **Old page addresses** (`LegacyAddressController`, `resources/data/legacy-addresses.php`, 130 entries): the renamed
  pages of the legacy `app/Http/redirects.php` and the 19 pages whose old `.php` address still opened the legacy page
  (HR1 recruitment/applicants/onboarding, HR2 ESS/learning/competency/succession/training) answer with a 308 to their
  Laravel address, keeping the query (GET, HEAD and POST, as legacy `router.php`). `public/legacy.php` hands them to
  Laravel. After this, only the sign-in steps and a few legacy-page helpers still reach legacy code. Test:
  `LegacyAddressTest` (every target is a Laravel route, except the sign-in steps that move in Phase 8).

## Phase 8: sign-in in Laravel (2026-12-13)

- `App\Support\Auth\LoginSecurity` (port of `login-security.php`, same SQL and limits), `AuthMail`, `Passkeys`.
- Controllers in `app/Http/Controllers/Auth`: `LoginController` (`/`, `/index.php`: password, 2FA, email code,
  remember me), `AccountController` (logout, keepalive, forgot/reset password, verify email, not-me, terms,
  privacy), `SignInLinkController` (passkeys, Quick and QR sign-in, Approve a sign-in), `SecurityController`
  (Sign-in & security). Routes: `routes/auth.php`. Guest pages are Blade (`resources/views/auth/*`, converted
  from the legacy markup); Sign-in & security and Approve a sign-in are React pages.
- Session state lives in the Laravel session (`last_activity`, `step_up_until`, `must_*`, `auth_method`);
  `user_sessions.session_hash` is sha256 of the Laravel session ID. `LegacySessionBridge`, `LEGACY_BRIDGE` and
  `public/legacy.php` are removed: no request reaches legacy code. `atiera_device` / `remember_me` cookies are
  not encrypted, so trusted browsers keep working.
- Tests: `Database/SignInTest` (password + email code, 2FA, session ended elsewhere, Quick sign-in, 2FA setup).
- Left for Phase 9: move legacy/public assets, database, storage, tools; delete legacy/; CI/Docker/docs.
  Optional later: rewrite the guest sign-in pages as `.tsx`; passkey option on the step-up page.

## Phase 9: clean-up, legacy/ goes (2026-12-13)

- **Web files:** `legacy/public/assets` (css, js, vendor, media, pwa, site), `legacy/public/picture`,
  `manifest.webmanifest` and `sw.js` are now in `public/`. The shared stylesheet/script list
  (`legacy/config/assets.php`) is `resources/data/page-assets.php`, loaded by `partials/page-assets.blade.php`
  (was `legacy-assets`) on the Blade sign-in, kiosk and export pages. `Asset::v()`, `BookingSite::asset()`, the
  help videos, the kiosk scripts and the PDF logos read `public_path()` only. Docker no longer aliases
  `legacy/public`. MediaPipe for the Python clock-in page is now looked for in `public/assets/vendor/mediapipe`
  (still gitignored; the kiosk uses the CDN until it is downloaded there).
  Until legacy/ is deleted, `legacy/public/{assets,picture,manifest.webmanifest,sw.js}` and
  `legacy/config/assets.php` are symlinks to the new places, so the old test suite still reads them.
- **Database files:** the schema is `database/schema/`, the SQL migrations sit beside Laravel's in
  `database/migrations/` (Laravel's migrator only runs `*.php`, and the pages' "import database/migrations/…sql"
  messages stay right), the demo seeds are `database/seeds/`. CI, docker-compose and System status read them there;
  `legacy/database/{schema,migrations,seeds}` are symlinks until legacy/ goes. The operations demo is
  now `php artisan demo:operations` (`--remove` takes it out again); it goes through the Laravel services and gives
  the same stays, bills, payslips and journal entries as the old `database/seeds/20261214_operations_seed.php`.
- **Face service:** `python/face_service/` now sits at the project root (`legacy/python/face_service` is a symlink
  until legacy/ goes). Its `../..` is the Laravel root, so it reads the root `.env`, the photos in
  `storage/private/hr/faces` and downloads MediaPipe into `public/assets/vendor/mediapipe`, the same folders Laravel
  uses. `watch.sh` asks `php artisan face:switch`. Run `install-autostart.sh` again once after pulling, because the
  LaunchAgent holds the old path.
- **Stored files:** backups, reports, chatbot data, `logs/cron_status.json` and the private staff files now live
  under Laravel's `storage/` (`config('atiera.data_root')`, still `ATIERA_DATA_ROOT` to point elsewhere). The disks
  are renamed `data` (was `legacy_storage`) and `private_files` (was `legacy_private`, `storage/private/hr`). Claims,
  leave and kiosk uploads stay in `public/hr3/...`. On a machine that already has files under `legacy/storage` or
  `legacy/public/**/uploads`, run `php artisan atiera:move-legacy-files` to see what would move, then add `--apply`
  (it copies, checks the size and SHA-256, then removes the old copy, and never overwrites). Docker mounts
  `storage/*` and `public/hr3/*` at the Laravel paths now. Test: `System/MoveLegacyFilesTest`.
- **Tools as artisan commands:** `php tools/…` becomes `php artisan …`:
  `chatbot-eval.php` → `chatbot:eval` (`--dry-run`, `--only=`, `--delay=`, `--no-fallback`; the logic is
  `App\Services\Chatbot\ChatbotEvaluation`, the report goes to `reports/` in the data folder),
  `chatbot-quality-report.php` → `chatbot:quality-report`, `chatbot-review-cases.php` → `chatbot:review-cases`
  (`--write`; `--local` is gone, Laravel's database settings apply), `encrypt-sensitive-data.php` →
  `atiera:encrypt-sensitive-data` (`--init`), `hr3-private-files.php` → `hr3:private-files` (`--apply`). The evaluation
  dataset is `resources/chatbot/eval/` (`chatbot-eval.json`, the reviewed cases, and `role-permissions.php`, which the
  old test fixture now reads). Already ported earlier: the cron jobs (`schedule:run`), `backup-restore.php` →
  `backup:tool`, `face-service-switch.php` → `face:switch`, `helpdesk-sla-check.php` → `helpdesk:sla-check`. The
  operations demo seed is `demo:operations` (`--remove`). Left behind with legacy/, on purpose:
  `migrate-chatbot-workflows.php` (it only imported one SQL migration, which every install now applies),
  `diagnostics/mail.php` and `diagnostics/timesheet-api.php` (one-off connection checks; System status shows email delivery, and `chatbot:eval` reaches the
  chatbot provider), `php-cs-fixer/` (the legacy code style tool; Laravel uses Pint) and `demo/` (the narrated
  demo recorder clicks through the old PHP pages by their element IDs, so it would need rewriting for the React pages;
  the finished video in `public/assets/media/demo` stays).
  Test: `System/ToolCommandsTest`.
- **Old PHP checks as Laravel tests:** the offline checks in `legacy/tests/php` are now PHPUnit tests that run the
  Laravel classes. The chatbot ones are `tests/Feature/Chatbot/Chatbot*Test.php` (access, actions, assistant, budget
  workflow, clock, Groq client, knowledge, navigation, provider budget, quality, quick replies, reply guard, review);
  their question fixture is `tests/Fixtures/chatbot-questions.json`. The shared ones are `System/CronJobsTest`,
  `Shared/Navigation/PermissionScopesTest`, `Shared/Notifications/NotificationLinksTest` and `AppShellTest` (the
  old app-shell bookmarks; the Laravel shell now also opens bookmarks from before the department folders and the old
  clock-in addresses, as the legacy shell did). The two opt-in database checks run with the MariaDB suite:
  `Database/ChatbotDataToolsTest` and `Database/SeededRoleScopesTest`. Their expectations were brought up to date where
  the old scripts had gone stale (they were not in CI): only the roles in `role-permissions.php` have permissions in
  the chatbot fixture, `restaurant_order_status` needs one exact order number, and on a fresh install Admin and Super
  Admin hold every permission that is in the schema dump, so they are left out of the "who holds it" lists.
  `chatbot-preview.php` (README screenshots of the old widget) is not a test and goes with legacy/.
- **Browser-script checks:** the Node tests in `legacy/tests/unit` that still apply are in `tests/js` and run with
  `npm run test:js` (CI step "Browser-script, shipped-asset and face service checks"): the theme, page runtime, menu
  and component scripts in `public/assets/js`, the shipped jQuery, DataTables, fonts, photos and QR files (no other
  site is loaded), the kiosk and Live Office scripts, the face service settings and its own Python tests, and several
  PHP processes sharing one AI budget (`tests/js/support/chatbot-budget-worker.php`). The ones that read legacy pages
  or the old chatbot widget go with legacy/. The root `.env.example` now lists every setting Laravel and the face
  service read (backup key, audit retention, reCAPTCHA, face service, Groq kiosk model).
- **Old database checks:** the MariaDB parity tests find the old code they compare with through
  `Tests\Database\OldCode::root()`: `LEGACY_ROOT` when it is set (else `legacy/` while it was still here), else the
  comparison is skipped. `operations-seed-left` (proves `demo:operations --remove` leaves nothing) is now
  `tests/ci/operations-seed-left.php` and runs on Laravel's own database connection. The other scripts in
  `legacy/tests/database` drive the old services (department flows, HR3 processes, Lost & Found, the dashboards on the
  operations demo); the Laravel pages they match are covered by `Database/MigratedWorkflowsTest` and the parity tests,
  and CI keeps running the old scripts from the same frozen copy as a check that the current database still suits them.
- **legacy/ removed:** the last commit that has it is `230cec66a4c82d9d702b1c2dd47bdaa6dab7ea4f` (`LEGACY_COMMIT` in
  `ci.yml`). A tag would keep it safe if this branch is ever squashed; tag it with
  `git tag legacy-final 230cec6 && git push origin legacy-final` (it could not be pushed from the session that removed
  legacy/). CI fetches that commit, unpacks it whole (so the links inside it still resolve), runs `composer install` in
  its `legacy/` folder and sets `LEGACY_ROOT` for the parity tests and the old database scripts; locally,
  `git worktree add ../atiera-legacy 230cec6`, `composer install` in
  `../atiera-legacy/legacy`, then `LEGACY_ROOT=../atiera-legacy/legacy php artisan test --testsuite=MariaDB`.
  Without it those comparisons skip (74 of the 121 MariaDB tests) and the rest still run. `PageAccess::exists()`
  asks Laravel's router instead of reading `legacy/app/Http/routes.php`. CI no longer installs or lints legacy code
  and backs up with `php artisan backup:run` / `backup:tool list`. Docker no longer installs legacy packages or copies
  `.env` into `legacy/`; `LEGACY_BRIDGE` and the `PROD_DB_*` settings are gone (nothing read them). `.gitignore` and
  `.dockerignore` ignore a leftover `legacy/` folder, so an old checkout's `.env` and uploads there are never
  committed or built into the image; move them with `atiera:move-legacy-files --apply` (README). The guides in
  `docs/` now point at the artisan commands and Laravel tests; `architecture.md`, `folder-map.md` and
  `ui-architecture.md` are rewritten for Laravel.
- **Final check against main (Dec 13, 2026):** main has no commits since this branch left it (both at `bd77511`).
  Laravel answers all 161 addresses in main's `app/Http/routes.php` and all 113 old addresses in `redirects.php`.
  Of main's 71 `public/**/*.php` files, 63 keep their address; the other 8 are replaced: `shared/user/step-up` and
  `shared/employee/delete-employee` (same address without `.php`), `include/mark-as-read` / `mark-all-as-read`
  (`/shared/notifications/read`, `/read-all`), `include/update-fullscreen-pref` and `include/export-table` (header
  routes in `HeaderController`), and `include/search-index.php` / `router.php`, which were never pages. Every main
  migration is in `database/migrations`; of the seeds, only `20261214_operations_seed.php` is gone, replaced by
  `php artisan demo:operations`. Every main tool and cron job is an artisan command or `schedule:run` entry, or is
  listed above as left behind (the demo recorder). Pint, PHP lint, the build, types, 457 feature tests, 121 MariaDB
  tests (with `LEGACY_ROOT`) and `npm run test:js` pass. Ready for review; since merged into main.
  Found when run locally: a real web server runs `public/index.php` for `/index.php`, so Laravel sees the sign-in
  form's POST to `index.php` as a POST to `/`; `routes/auth.php` now accepts both (`SignInTest` posts the way a server does).
  Also found when run locally: every page under the sidebar layout was blank, because the sidebar's tooltips had no
  `TooltipProvider` (shadcn's `SidebarProvider` normally adds one; it is back in `components/ui/sidebar.tsx`). No test
  rendered React, so `tests/Database/ReactPagesTest.php` now opens every React page without address parameters as
  demo.admin and demo.employee and saves the page props (`REACT_PAGE_DUMP`), and `npm run test:react`
  (`tests/react/pages.test.tsx`) renders each with them; CI runs both. It also caught the leave types page calling
  `toFixed` on MariaDB's decimal strings.

## Contents

1. [The short answer](#1-the-short-answer)
2. [What changes and what stays the same](#2-what-changes-and-what-stays-the-same)
3. [Rules for the whole move](#3-rules-for-the-whole-move)
4. [What you need first](#4-what-you-need-first)
5. [The new folder layout](#5-the-new-folder-layout)
6. [Step 0: create the Laravel project](#6-step-0-create-the-laravel-project)
7. [Step 1: the legacy bridge (old pages keep working)](#7-step-1-the-legacy-bridge-old-pages-keep-working)
8. [Step 2: the shared foundation](#8-step-2-the-shared-foundation)
9. [Step 3: convert one page (worked example: LOG1 purchase requests)](#9-step-3-convert-one-page-worked-example-log1-purchase-requests)
10. [The flow of every department](#10-the-flow-of-every-department)
11. [How the departments connect](#11-how-the-departments-connect)
12. [Things that are not normal pages](#12-things-that-are-not-normal-pages)
13. [Order of work](#13-order-of-work)
14. [Proving that the process did not change](#14-proving-that-the-process-did-not-change)
15. [Mistakes to avoid](#15-mistakes-to-avoid)
16. [When the move is finished](#16-when-the-move-is-finished)
17. [References](#17-references)

---

## 1. The short answer

1. Keep the **same database** (`atiera_db`): every table, row, status and setting. Nothing is re-entered or converted.
2. Create a Laravel 13 app with the **React starter kit** and move the current code into `legacy/` inside it.
3. A small **legacy bridge** keeps every old page running, so the system works the whole time while pages move
   **one department at a time**.
4. For each page:
   - the **address** moves to `routes/departments/<dept>.php`;
   - the **controller** keeps its name;
   - the **service** (the rules) is copied almost line for line;
   - the **view** becomes a React page.
5. A page is switched over only when its **feature tests** and the department's **demo script** give the same results
   as the old page. Then the old page is deleted and its old address redirects to the new one.

## 2. What changes and what stays the same

### What changes

| Part | Today | After the move |
| --- | --- | --- |
| Routing | `public/router.php` + `app/Http/routes.php` (`hr3/leave/assign-leave.php`) | Laravel routes in `routes/departments/*.php` (`/hr3/leave/assign-leave`) |
| Page HTML | PHP views in `resources/views/<dept>/<module>/*.php` | React pages in `resources/js/pages/<dept>/<module>/*.tsx`, sent by `Inertia::render()` |
| Page switching without reload | `navigation.js` + `page-runtime.js` | Inertia visits with a **persistent layout** (sidebar, search and chatbot stay mounted) |
| Database code | mysqli helpers `hr_one()`, `hr_all()`, `hr_exec()`, `hr_tx()` | Laravel's database layer (`DB`, Eloquent) through a small `Db` class, on the **same** database |
| Sign-in check per request | `bootstrap/app.php` | Laravel middleware (`auth` + the same checks, see [8.3](#83-the-checks-every-page-runs)) |
| Permissions | `hr_can()` reading `$_SESSION['permissions']` | Laravel `Gate`, reading the **same** `roles`, `permissions`, `role_permissions` and `user_roles` tables |
| Form token (CSRF) | `csrf-guard.php` + `csrf.js` | Built into Laravel and Inertia |
| Flash messages | `hr_flash()` | `->with('success', '...')`, shown by the React layout |
| Scheduled jobs | `tools/cron/*.php` | Artisan commands + Laravel's scheduler |
| CSS build | Tailwind 4 CLI | Tailwind 4 through Vite |
| Tests | `npm test` (Node) + `tests/database/*.php` | Pest feature tests (`php artisan test`) |
| PHP version | 8.2 (Docker, CI), 7.4 in this PC's XAMPP command line | **8.3 or newer** (Laravel 13 needs it) |

### What stays the same

- The database `atiera_db`, all of its tables and all the data in it.
- Every **process**: the steps, the statuses (`Pending → Budget check → Approved`), who may do each step, and the rule
  that nobody approves their own request.
- **Permission names, scopes and roles** (`purchase.approve` with `own`, `department` or `all`), including backup
  approvers.
- **Ledger postings**: each event posts the same accounts as in [log1-fin.md](docs/log1-fin.md) §2 and
  [core1-core2-log2.md](docs/core1-core2-log2.md) §4.
- **Settings keys** (`erp_settings`, `payroll_settings`, HR3 attendance rules) and their defaults.
- **Audit trail action names** (`log1.pr.approve`) and the `user_audit_logs` table.
- **Notifications**: the same `notifications` table, the same people, bell + email + Discord.
- **Encrypted data**: government IDs and bank accounts keep the `enc:v1:` format and the same `HR_DATA_KEY`.
- **Files**: uploads and private files keep their folders.
- **Addresses printed or shared outside the system**: table and room QR codes (`/booking/order.php?k=`), document
  checks (`/verify/document.php`), calendar feeds, kiosk devices, links in emails and old notifications.
- The **Python face service**, the **ATIERAbot** provider (Groq), mPDF, PhpSpreadsheet, PHPMailer and passkeys
  (`lbuchs/webauthn`).

## 3. Rules for the whole move

1. **Same database, no data migration.** Laravel connects to `atiera_db` as it is.
2. **Freeze features during the move.** No new rules while a department is being moved. A bug fix goes into both
   copies (old and new) until the old one is deleted. Write improvement ideas down for later.
3. **One department at a time.** Unconverted pages keep running through the legacy bridge.
4. **Copy rules; do not rewrite them.** A service keeps its SQL, its checks, its error messages, its audit action names
   and its notifications. Only the helper calls change (table in [8.8](#88-old-helper--laravel)).
5. **The server decides.** React may hide a button, but every action is checked again on the server, exactly as
   `hr_require()` does today.
6. **Never break an outside link.** Every old address redirects to its new one, keeping the `?query`.
7. **A page switches only after proof.** Feature tests pass, and the department's demo script gives the same results
   ([section 14](#14-proving-that-the-process-did-not-change)).

## 4. What you need first

| Tool | Version | Notes |
| --- | --- | --- |
| PHP | **8.3** (newer works too) | Laravel 13 needs 8.3 or newer. This PC's XAMPP PHP is 7.4.33, and XAMPP's own installers stop at PHP 8.2. Either replace XAMPP's `php` folder with the PHP 8.3 **Thread Safe** ZIP from windows.php.net (keep your `php.ini` settings), or use Laravel Herd for Windows. Choose 8.3 rather than 8.4 for now: the old code runs on 8.2 today, and 8.3 is the smallest step for it. PHP 8.2 itself gets security fixes only until 31 Dec 2026. |
| PHP extensions | `pdo_mysql`, `mysqli`, `mbstring`, `openssl`, `gd`, `zip`, `intl`, `bcmath`, `sodium`, `fileinfo`, `curl` | `mysqli` is still needed by the old pages until they are gone. |
| Composer | 2.x | |
| Node.js | 22 LTS or newer | For Vite and React. CI uses Node 20 today; raise it. |
| Database | XAMPP's MariaDB is fine | Same server, same `atiera_db`. |
| Laravel installer | `composer global require laravel/installer` | |

**Before anything else:** run the old system and its tests on PHP 8.3 and fix any warnings. Then you know that later
problems come from the move, not from PHP.

## 5. The new folder layout

Department and module names stay the same in every layer, as in [folder-map.md](docs/folder-map.md). If you know the
department (`log1`) and the module (`logistics`), you know where every file is.

```text
atiera/                                   repository root = Laravel 13 app
├─ app/
│  ├─ Http/
│  │  ├─ Controllers/Log1/Logistics/RequestsController.php    same controller names as today
│  │  ├─ Middleware/                       LegacySessionBridge, EnsureSessionIsValid, RequireAnyPermission, HandleInertiaRequests
│  │  └─ Requests/Log1/Logistics/          form checks (FormRequest classes)
│  ├─ Log1/Logistics/RequestService.php    the rules (namespace App\Log1\Logistics, was Atiera\Log1\Logistics)
│  ├─ Hr1/ Hr2/ Hr3/ Hr4/ Adm/ Core1/ Core2/ Log2/ Fin/ Shared/   one folder per department, as today
│  ├─ Models/                              User, Employee, Department, ...
│  ├─ Support/                             Db, Access (permissions), AuditTrail, Notifier, Settings, FieldCrypto, UploadStore
│  ├─ Services/                            Chatbot/, Kiosk/, Mail/ (no department, as today)
│  ├─ Console/Commands/                    the old tools/cron jobs
│  └─ Exceptions/RuleViolation.php         "a rule said no", the message the person sees
├─ routes/
│  ├─ web.php                              loads the department files
│  ├─ departments/hr1.php … fin.php, shared.php
│  ├─ guest.php                            booking site, careers portal, kiosks, document check
│  └─ console.php                          the schedule (old cron jobs)
├─ resources/
│  ├─ js/
│  │  ├─ app.tsx                           Inertia start-up (from the starter kit)
│  │  ├─ layouts/app-layout.tsx            sidebar, header, search, notifications, chatbot
│  │  ├─ components/hr/                    Badge, PageTabs, ConfirmDialog, Timeline, ...
│  │  ├─ lib/format.ts                     money(), date(), dateTime()
│  │  └─ pages/log1/logistics/requests/    index.tsx, show.tsx, create.tsx
│  ├─ css/app.css
│  └─ views/app.blade.php                  the one Blade file Inertia needs
├─ database/migrations/                    NEW changes only, as Laravel migrations
├─ public/
│  ├─ index.php                            Laravel's front door (asks legacy.php first during the move)
│  ├─ legacy.php                           the legacy bridge (deleted at the end)
│  └─ assets/  uploads/  picture/          linked to legacy/public/… during the move (same URLs)
├─ tests/Feature/Log1/Logistics/PurchaseRequestsTest.php
├─ legacy/                                 the current system, unchanged, until every page has moved
└─ docs/                                   stays; department guides are the process reference
```

| Today | After the move |
| --- | --- |
| `app/Http/routes.php` line `'log1/logistics/requests.php' => …` | `routes/departments/log1.php` |
| `app/Http/Controllers/Log1/Logistics/RequestsController.php` (one file, `action` switch) | Same name, one method per action (`index`, `show`, `store`, `review`, …) |
| `app/Log1/Logistics/RequestService.php` (`Atiera\…`) | `app/Log1/Logistics/RequestService.php` (`App\…`) |
| `app/Log1/log1.php`, `app/Fin/fin.php` (function helpers) | Classes: `App\Log1\Logistics\StockLedger`, `App\Fin\Financials\JournalPoster`, … ([section 11](#11-how-the-departments-connect)) |
| `resources/views/log1/logistics/requests.php` | `resources/js/pages/log1/logistics/requests/{index,show,create}.tsx` |
| `app/System/*.php` | `app/Support/*` and Laravel middleware |
| `tools/cron/*.php` | `app/Console/Commands/*` + `routes/console.php` |
| `database/schema/` + 56 dated `.sql` migrations | Kept in `legacy/database/` as the starting point; new changes as Laravel migrations |

## 6. Step 0: create the Laravel project

Work on a branch, so `main` keeps working.

```powershell
git switch -c laravel-13

# 1. Move the current system into legacy/. Move-Item also moves files Git does not track (.env, vendor, uploads).
#    Git sees the moves as renames, so "git log --follow" still shows each file's history.
New-Item -ItemType Directory legacy | Out-Null
'app','bootstrap','config','database','lib','public','python','resources','storage','tests','tools','vendor',
'composer.json','composer.lock','package.json','package-lock.json','.htaccess','.php-cs-fixer.dist.php','.env' |
  ForEach-Object { Move-Item $_ legacy/ }
git add -A
git commit -m "chore: move the current system into legacy/"

# 2. Create a new Laravel 13 app in another folder. Choose: React starter kit, Pest, MySQL.
#    Answer No when it offers to run the migrations.
laravel new C:\temp\atiera-l13

# 3. Copy it in. /XC /XN /XO skips files that already exist (README.md, .gitignore, .editorconfig, .gitattributes):
#    merge Laravel's .gitignore lines into ours by hand.
robocopy C:\temp\atiera-l13 . /E /XD .git node_modules vendor /XC /XN /XO

# 4. Packages the old code uses, so services can keep using them
composer install
composer require mpdf/mpdf phpoffice/phpspreadsheet phpmailer/phpmailer lbuchs/webauthn
npm install
```

### 6.1 Connect the same database

`.env` (never committed; copy the secrets from `legacy/.env`):

```dotenv
APP_NAME="ATIERA Hotel & Restaurant"
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=atiera_db
DB_USERNAME=root
DB_PASSWORD=
DB_COLLATION=utf8mb4_general_ci   # the collation of the existing tables

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync             # emails are sent during the request, as today; a queue worker can come later

LEGACY_BRIDGE=true                # old pages and the old sign-in are still in use
HR_DATA_KEY=                      # the SAME value as legacy/.env: it decrypts government IDs and bank accounts
```

`config/app.php`: `'timezone' => 'Asia/Manila',`

`config/database.php`, in the `mysql` connection: `'timezone' => '+08:00',` (the old `hr_db()` sets the same time
zone, so `NOW()` stays Philippine time).

`config/atiera.php` (new):

```php
<?php

return [
    'legacy_bridge' => (bool) env('LEGACY_BRIDGE', false),
    'data_key' => env('HR_DATA_KEY'),
];
```

### 6.2 Fix Laravel's default migrations before the first `migrate`

The database already has a `users` table, and a `notifications` table with a different layout from Laravel's.

1. In `database/migrations/0001_01_01_000000_create_users_table.php`, delete the `users` and `password_reset_tokens`
   parts. Keep `sessions`, but make its user column match our keys:
   `$table->char('user_id', 36)->nullable()->index();` (instead of `foreignId('user_id')`).
2. Keep the `cache` and `jobs` migrations.
3. Do **not** run `php artisan notifications:table`, and do not use Laravel's `database` notification channel.
4. Back up `atiera_db` (`mysqldump`), then run `php artisan migrate`. It adds only `migrations`, `sessions`, `cache`,
   `cache_locks`, `jobs`, `job_batches` and `failed_jobs`.

**The starting point of the database stays the old one:** `legacy/database/schema/atiera_db.sql` plus the 56 dated
`.sql` files, imported the way CI does it today. Every change after the move is a Laravel migration. Do not use
`php artisan schema:dump` while the old files are the starting point.

**Test database:** create `atiera_db_test`, import the same schema and migrations plus the demo seeds, and point
`phpunit.xml` at it (`DB_DATABASE=atiera_db_test`, `LEGACY_BRIDGE=false`).

### 6.3 Turn off the starter kit's own sign-in for now

The starter kit comes with its own sign-in, registration and two-factor pages. Turn off those routes for now (remove
them from `routes/web.php` and the kit's auth service provider). They would treat the `users` table differently: our
`users.two_factor_secret` already holds Google Authenticator secrets in the old format. Keep the kit's React components;
they are a good start for [phase 8](#13-order-of-work).

## 7. Step 1: the legacy bridge (old pages keep working)

During the move both systems answer from one web root (Laravel's `public/`):

```text
browser ─► public/index.php ─► public/legacy.php: is this an old page?
                                   ├─ yes ─► run it exactly as before (old session, old form token, old sign-in)
                                   └─ no  ─► Laravel answers (new pages, and 404)
```

**Why a separate file at the top, and not a Laravel controller?** The old code uses global variables (`$GLOBALS` 36
times, `global` 4 times) and calls `exit`. It must run at global scope, the way Apache ran it, before Laravel starts.

### 7.1 `public/legacy.php`

```php
<?php

/**
 * Old pages that have not moved to Laravel yet. public/index.php asks this file first.
 * An old page runs exactly as before (global scope, old session, old form token, old sign-in) and this file returns
 * true. For anything else it returns false and Laravel answers.
 * When a page moves: delete its old file or its line in legacy/app/Http/routes.php, and add its old address to
 * legacy/app/Http/redirects.php. Delete this file when legacy/ is empty.
 */

$legacyRoot = dirname(__DIR__) . '/legacy';
$legacyPublic = realpath($legacyRoot . '/public');
$legacyPath = ltrim(rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');
if ($legacyPublic === false || str_contains($legacyPath, "\0")) {
    return false;
}
if ($legacyPath === '') {
    $legacyPath = 'index.php'; // the old sign-in page, until it moves
} elseif (str_ends_with($legacyPath, '/') && is_dir($legacyPublic . '/' . $legacyPath)) {
    $legacyPath .= 'index.php'; // /booking/, /careers/, /kiosk/ open their index.php, as Apache did
}

// Only .php addresses, never from upload folders or hidden folders (the old public/.htaccess refused them too).
if (!str_ends_with($legacyPath, '.php') || preg_match('~(^|/)\.|^(uploads|picture)/~i', $legacyPath)) {
    return false;
}

// 1. A real old file: the sign-in page, downloads, JSON endpoints, kiosks, guest sites, sign-in steps.
$legacyFile = realpath($legacyPublic . '/' . $legacyPath);
if ($legacyFile !== false && str_starts_with($legacyFile, $legacyPublic . DIRECTORY_SEPARATOR) && is_file($legacyFile)) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/' . $legacyPath;
    $_SERVER['SCRIPT_FILENAME'] = $legacyFile;
    chdir(dirname($legacyFile));
    require $legacyFile;
    return true;
}

// 2. An old routed page, or an old address that moved (legacy/app/Http/routes.php and redirects.php).
$legacyRoutes = require $legacyRoot . '/app/Http/routes.php';
$legacyRedirects = require $legacyRoot . '/app/Http/redirects.php';
if (isset($legacyRoutes[$legacyPath]) || isset($legacyRedirects[$legacyPath])) {
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/router.php';
    $_SERVER['SCRIPT_FILENAME'] = $legacyPublic . DIRECTORY_SEPARATOR . 'router.php';
    require $legacyPublic . '/router.php';
    return true;
}

return false; // 3. Not an old page: Laravel answers.
```

At the top of Laravel's `public/index.php`, after its `use` lines:

```php
// During the move: old pages run in the old code first (public/legacy.php). Remove when legacy/ is gone.
if (require __DIR__ . '/legacy.php') {
    return;
}
```

Laravel's own `public/.htaccess` already sends every address that is not a real file (also `*.php`) to `index.php`,
so the bridge needs no new rewrite rule. Add these to `public/.htaccess`, above Laravel's rules:

- **Block scripts in upload folders:** `RewriteRule ^(uploads|picture)/.*\.(php|phtml|phar)$ - [F,NC]`
- **Guest folders without the slash:** `RewriteRule ^(booking|careers|kiosk|verify)$ /$1/ [R=301,L]` (Apache added
  the slash before, because they were real folders)
- **Copy what the old `.htaccess` still does:** the 308 rules for addresses from before the department folders
  (`/leave/assign-leave.php`), the old asset aliases (`src/output.css`, `css/styles.css`, `js/qrcode.min.js`), and the
  deny rules for dotfiles.

**Same URLs for static files.** Link the old public folders into Laravel's `public/`, so old and new pages use the same
URLs and both write uploads to the same place. Directory junctions need no administrator rights on Windows; use
`ln -s` on Linux.

```powershell
cmd /c mklink /J public\assets  legacy\public\assets
cmd /c mklink /J public\uploads legacy\public\uploads
cmd /c mklink /J public\picture legacy\public\picture
```

Also copy or link the other static files from `legacy/public` (`manifest.webmanifest`, `sw.js`, images in the guest
folders). The service worker `sw.js` may cache old pages: change its cache version when pages move.

### 7.2 One sign-in for both systems

The sign-in page stays old until [phase 8](#13-order-of-work), so the old PHP session (cookie `PHPSESSID`) decides who
is signed in. Laravel reads it on every new page:

```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the sign-in page is old, the old PHP session decides who is signed in. Same person: carry on. Nobody: sign
 * out here too (logout, idle timeout or "Wasn't me" happened in an old page). Activity on new pages also keeps the
 * old idle timer running. Delete this class and LEGACY_BRIDGE when sign-in has moved to Laravel.
 */
final class LegacySessionBridge
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!config('atiera.legacy_bridge')) {
            return $next($request);
        }

        $userId = $this->legacyUserId();
        if ($userId === null) {
            if (Auth::check()) {
                Auth::logout();
                $request->session()->invalidate();
            }
            return $next($request); // the auth middleware then sends the guest to /index.php
        }
        if (Auth::id() !== $userId) {
            Auth::loginUsingId($userId);
            $request->session()->regenerate();
        }
        return $next($request);
    }

    private function legacyUserId(): ?string
    {
        if (!isset($_COOKIE[session_name()])) {
            return null;
        }
        session_start(['cache_limiter' => '']);
        $userId = !empty($_SESSION['user_id']) && !empty($_SESSION['employee_id']) ? (string) $_SESSION['user_id'] : null;
        // Apply the same idle rule as app_idle_expired() here (ported as App\Support\Auth\IdleTimeout).
        if ($userId !== null) {
            $_SESSION['last_activity'] = time();
        }
        session_write_close();
        return $userId;
    }
}
```

Register it in `bootstrap/app.php` (the starter kit already has a `web(append: [...])` list: put the bridge **first**
in it, so the shared page data sees the signed-in user):

```php
->withMiddleware(function (Middleware $middleware): void {
    $middleware->encryptCookies(except: ['PHPSESSID']);   // the old session cookie is not Laravel's
    $middleware->redirectGuestsTo('/index.php');          // the old sign-in page, until it moves
    $middleware->web(append: [
        \App\Http\Middleware\LegacySessionBridge::class,
        \App\Http\Middleware\HandleInertiaRequests::class,
        // ... the starter kit's other entries
    ]);
    $middleware->alias([
        'permission' => \App\Http\Middleware\RequireAnyPermission::class,
        'session.checks' => \App\Http\Middleware\EnsureSessionIsValid::class,
        'step-up' => \App\Http\Middleware\RequireStepUp::class,
    ]);
})
->withExceptions(function (Exceptions $exceptions): void {
    // A rule said no ("You cannot approve your own request"): back to the page with the message, like hr_flash('danger').
    $exceptions->render(function (\App\Exceptions\RuleViolation $e, \Illuminate\Http\Request $request) {
        return $request->expectsJson()
            ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
            : back()->with('danger', $e->getMessage());
    });
})
```

**Checkpoint:** after Step 1, open the system. Every old page, the sign-in, the kiosks and the guest sites must work
exactly as before, now through Laravel's `public/`. Nothing has moved yet.

## 8. Step 2: the shared foundation

Build these once, before the first department. Every department uses them.

### 8.1 The user

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $table = 'users';
    protected $primaryKey = 'user_id';       // char(36) UUID, as today
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;              // users has created_at only
    protected $authPasswordName = 'password_hash';   // bcrypt from password_hash(): Laravel's Hash::check reads it
    protected $hidden = ['password_hash', 'remember_token', 'two_factor_secret', 'face_token'];

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class, 'user_id', 'user_id');
    }

    public function displayName(): string
    {
        $employee = $this->employee;
        return $employee ? trim($employee->first_name . ' ' . $employee->last_name) : $this->username;
    }
}
```

The same three lines (`$primaryKey`, `$incrementing = false`, `$keyType = 'string'`) go into every model, because
every table uses `char(36)` UUID keys. Tables without `updated_at` need `public $timestamps = false;` or
`const UPDATED_AT = null;`.

### 8.2 Permissions: the same rule as `hr_can()`

```php
<?php

namespace App\Support\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Roles → permissions → scope (own, department, all), the widest scope across a user's roles. The same tables and
 * the same rule as legacy/app/System/rbac.php. Loaded once per request, so a role change applies on the next click.
 */
final class Access
{
    private const RANK = ['own' => 1, 'department' => 2, 'all' => 3];

    /** @var array<string, array{permissions: array<string, string>, employee_id: ?string, department_id: ?string}> */
    private array $loaded = [];

    public function for(User $user): array
    {
        return $this->loaded[$user->user_id] ??= $this->load($user->user_id);
    }

    public function scope(User $user, string $permission): ?string
    {
        return $this->for($user)['permissions'][$permission] ?? null;
    }

    /** Without $target: may this user use the feature? With $target: may they act on THIS record? */
    public function can(User $user, string $permission, ?array $target = null): bool
    {
        $scope = $this->scope($user, $permission);
        if ($scope === null) {
            return false;
        }
        if ($target === null || $scope === 'all') {
            return true;
        }
        $me = $this->for($user);
        if ($scope === 'department' && $me['department_id'] && ($target['department_id'] ?? null) === $me['department_id']) {
            return true;
        }
        return $me['employee_id'] !== null && (
            ($target['employee_id'] ?? null) === $me['employee_id']
            || in_array($me['employee_id'], $target['assigned_employee_ids'] ?? [], true)
        );
    }

    /** The rows this user may see for $permission (the old erp_scope_where()). */
    public function scopeWhere(User $user, string $permission, string $alias): array
    {
        $me = $this->for($user);
        return match ($this->scope($user, $permission)) {
            'all' => ['1 = 1', []],
            'department' => ["({$alias}.department_id = ? OR {$alias}.employee_id = ?)", [$me['department_id'] ?? '', $me['employee_id'] ?? '']],
            'own' => ["{$alias}.employee_id = ?", [$me['employee_id'] ?? '']],
            default => ['1 = 0', []],
        };
    }

    private function load(string $userId): array
    {
        $permissions = [];
        $rows = DB::select(
            'SELECT p.name AS permission, rp.scope
               FROM user_roles ur
               JOIN role_permissions rp ON rp.role_id = ur.role_id
               JOIN permissions p ON p.permission_id = rp.permission_id
              WHERE ur.user_id = ?',
            [$userId]
        );
        foreach ($rows as $row) {
            if (!isset(self::RANK[$row->scope])) {
                continue;
            }
            $current = $permissions[$row->permission] ?? null;
            if ($current === null || self::RANK[$row->scope] > self::RANK[$current]) {
                $permissions[$row->permission] = $row->scope;
            }
        }
        $employee = DB::selectOne('SELECT employee_id, department_id FROM employees WHERE user_id = ? LIMIT 1', [$userId]);
        // Backup approvers: port hr_merge_delegated_approvals() here, unchanged (approval_delegations).
        return [
            'permissions' => $permissions,
            'employee_id' => $employee?->employee_id,
            'department_id' => $employee?->department_id,
        ];
    }
}
```

`Target::of($row)` returns the same array as the old `hr_target($row)`, and `Me::of($user)` returns the same array as
`hr_me()` (`user_id`, `employee_id`, `department_id`, `name`). Ported services keep their signatures.

Connect it to Laravel's `Gate` in `app/Providers/AppServiceProvider.php`:

```php
public function register(): void
{
    $this->app->scoped(Access::class);       // one per request
    $this->app->scoped(AuditTrail::class);
}

public function boot(): void
{
    // Every permission name ("purchase.approve") is decided by the same rule as hr_can().
    Gate::before(function (User $user, string $ability, array $arguments) {
        if (!str_contains($ability, '.')) {
            return null;                     // not a permission name: policies decide
        }
        return app(Access::class)->can($user, $ability, $arguments[0] ?? null);
    });
}
```

How to use it:

| Old | Laravel |
| --- | --- |
| `hr_require_any('purchase.request', 'purchase.approve')` at the top of a page | `->middleware('permission:purchase.request,purchase.approve')` on the route |
| `hr_require('purchase.approve', hr_target($pr))` | `Gate::authorize('purchase.approve', [Target::of($pr)])` |
| `hr_can('budget.check')` | `Gate::allows('budget.check')` |
| `erp_scope_where('purchase.request', 'pr')` | `$access->scopeWhere($user, 'purchase.request', 'pr')` |

Always wrap the target in `[ ]`: Gate treats a plain array as the list of arguments.

```php
final class RequireAnyPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        foreach ($permissions as $permission) {
            if ($request->user() && Gate::allows($permission)) {
                return $next($request);
            }
        }
        abort(403, 'You do not have permission to open this page or do this action.');
    }
}
```

### 8.3 The checks every page runs

`legacy/bootstrap/app.php` runs these on every department page. Each becomes middleware, in the same order, for the
route group of every department (`['auth', 'session.checks']`):

| Today (`bootstrap/app.php`) | Laravel |
| --- | --- |
| Signed in (`user_id` and `employee_id` in the session) | `auth` (+ `LegacySessionBridge` during the move) |
| Idle timeout (`app_idle_expired()`) | `IdleTimeout` (same setting, Settings → Session timeout) |
| Active account (`ensure-active-user.php`) | `EnsureSessionIsValid`: inactive user → signed out |
| Session ended elsewhere, first-time password, required 2FA (`app_auth_check_session()`) | `EnsureSessionIsValid`: the same three answers and the same allowed pages |
| Security headers (`app_auth_security_headers()`) | `EnsureSessionIsValid` (or a `SecurityHeaders` middleware) |
| Form token (`app_csrf_guard()`) | Laravel's CSRF check (automatic) |
| Permissions loaded fresh (`hr_refresh_session_access()`) | `Access` (scoped: loaded once per request) |
| Audit trail safety net (`app_audit_watch_request()`) | `AuditRequest` terminable middleware ([8.5](#85-audit-trail-notifications-settings-encryption-files)) |
| Page gate (`hr_enforce_page_access()`) | `permission:` on each route |
| Workspace navigation (`page-response.php`) | Inertia |

High-impact actions that ask for the password again today (`data-step-up`, `app/System/step-up.php`) get the `step-up`
middleware on their route. It keeps the same 5-minute window and the same lockout after five failures.

### 8.4 Shared page data and the layout

`app/Http/Middleware/HandleInertiaRequests.php` sends what every page needs:

```php
public function share(Request $request): array
{
    $user = $request->user();

    return [
        ...parent::share($request),
        'auth' => $user ? [
            'user' => ['id' => $user->user_id, 'name' => $user->displayName()],
            // Names only, to show or hide menu items. Never used to allow an action: the server checks again.
            'permissions' => array_keys(app(Access::class)->for($user)['permissions']),
        ] : null,
        'navigation' => fn () => $user ? app(Navigation::class)->for($user) : [],  // the same sidebar as today
        'flash' => [
            'success' => fn () => $request->session()->get('success'),
            'info' => fn () => $request->session()->get('info'),
            'danger' => fn () => $request->session()->get('danger'),
        ],
        'unreadNotifications' => fn () => $user ? app(Notifier::class)->unreadCount($user) : 0,
    ];
}
```

`resources/js/layouts/app-layout.tsx` replaces `hr_shell_open()`, `sidebar.php`, `header.php` and `navigation.js`.
Inertia keeps the layout mounted between pages, so the sidebar, global search and the chatbot conversation stay as
they are, which is what `navigation.js` does today:

```tsx
import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Sidebar } from '@/components/hr/sidebar';
import { Header } from '@/components/hr/header';
import { Flash } from '@/components/hr/flash';
import { Chatbot } from '@/components/hr/chatbot';
import type { SharedProps } from '@/types';

export default function AppLayout({ children }: { children: ReactNode }) {
    const { navigation, flash } = usePage<SharedProps>().props;

    return (
        <div className="flex h-screen overflow-hidden">
            <Sidebar items={navigation} />
            <div className="flex min-w-0 flex-1 flex-col overflow-y-auto">
                <Header />
                <main className="p-4">
                    <Flash messages={flash} />
                    {children}
                </main>
            </div>
            <Chatbot />
        </div>
    );
}
```

- **Sidebar links to pages that have not moved** must be plain `<a href>` (a full page load). Inertia's `<Link>`
  only works for Inertia pages. Give each menu item an `inertia: true|false` flag in the navigation config.
- **Same look during the move:** in `resources/views/app.blade.php`, load the same shared stylesheets as the old pages
  (`legacy/config/assets.php`), and use the same CSS classes in React (`hr-card`, `ui-button`, `ui-table`, `hr-badge`).
  Users then see one system, not two. Check that the starter kit's base styles do not change the old look. You can
  switch to the kit's components later, department by department.
- **Build these small components first:** `Badge` (was `hr_badge()`), `money()`, `date()` and `dateTime()` (were
  `hr_money()`, `hr_date()`, `hr_datetime()`), `PageTabs` (was `hr_module_tabs()`), `ConfirmDialog` (was
  `data-ui-confirm`), `Dialog` (was `hr_edit_modal_*`), `Timeline`, `EmptyState`, and a table with server-side
  filters (was DataTables).

### 8.5 Audit trail, notifications, settings, encryption, files

Port each as a class with the **same rules and the same tables**:

| Today | Laravel | Must stay the same |
| --- | --- | --- |
| `app_audit()` / `hr_audit()` (`app/System/audit.php`) | `App\Support\Audit\AuditTrail::log($action, $details)` | Table `user_audit_logs`, action names, masking of secrets and government or bank numbers, retention. A failed log never breaks the page. |
| `app_audit_watch_request()` | `AuditRequest` terminable middleware: for every changing request without a named entry | It skips requests that already wrote a named entry, as today. |
| `hr_notify()` / `hr_notify_permission()` | `App\Support\Notifications\Notifier::user()` / `::permission()` | Table `notifications`, who receives what, email and Discord delivery, each person's preferences. |
| `hr_setting()`, `erp_settings`, `payroll_settings` | `App\Support\Settings::get('key', $default)` | Keys and defaults. |
| `app/System/crypto.php` | `App\Support\FieldCrypto` (copy it) | `enc:v1:` format and `HR_DATA_KEY`. **Do not** use Laravel's `Crypt`: it uses `APP_KEY` and could not read the existing data. |
| `hr_store_upload()`, `hr_validate_uploaded_pdf()`, `hr_scan_uploaded_file()` | `App\Support\Files\UploadStore` | The same checks: a renamed non-PDF is refused, images are re-encoded, size limits. |
| `hr_send_private_file()` | A controller action that checks access, then `response()->download()` | Private files stay under `storage/private/…`. During the move, point a Laravel disk at `legacy/storage/private`. |
| `app/System/export.php` (CSV, Excel, PDF, export passwords) | `App\Support\Exports\ProtectedExport`, same mPDF and PhpSpreadsheet | Per-report export passwords and the export log. |
| `hr_send_mail()` (PHPMailer) | Laravel `Mail` (or the same PHPMailer wrapper first) | Same templates and recipients. |

### 8.6 The `Db` class: ported SQL stays the same

Services today work with arrays (`$pr['status']`). This class gives the old helpers over Laravel's connection, so SQL
and array code can be copied unchanged:

```php
<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** The old hr_all / hr_one / hr_val / hr_exec / hr_tx over Laravel's connection. Rows are arrays, as before. */
final class Db
{
    public static function all(string $sql, array $params = []): array
    {
        return array_map(static fn (object $row): array => (array) $row, DB::select($sql, $params));
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = DB::selectOne($sql, $params);
        return $row === null ? null : (array) $row;
    }

    public static function val(string $sql, array $params = []): mixed
    {
        $row = self::one($sql, $params);
        return $row === null ? null : reset($row);
    }

    /** INSERT, UPDATE or DELETE: the number of affected rows. */
    public static function exec(string $sql, array $params = []): int
    {
        return DB::affectingStatement($sql, $params);
    }

    /** One transaction: committed, or rolled back and rethrown on any error (the old hr_tx / erp_tx). */
    public static function tx(callable $work): mixed
    {
        return DB::transaction($work);
    }
}
```

Use Eloquent models for **new** code and simple lists (types, settings). Keep the copied SQL in ported services until
the department is stable; change it later, with its tests in place.

### 8.7 Exceptions

```php
<?php

namespace App\Exceptions;

/** A business rule said no. The message is exactly what the person sees (the old RuntimeException message). */
final class RuleViolation extends \RuntimeException
{
}
```

Services throw `RuleViolation` where they threw `RuntimeException` with a message for the user. The handler in
`bootstrap/app.php` ([7.2](#72-one-sign-in-for-both-systems)) returns to the page with a red message, as
`hr_flash('danger', …)` does. Controllers no longer need `try/catch`.

### 8.8 Old helper → Laravel

| Old | Laravel |
| --- | --- |
| `hr_one()`, `hr_all()`, `hr_val()`, `hr_exec()` | `Db::one()`, `Db::all()`, `Db::val()`, `Db::exec()` |
| `hr_tx()`, `erp_tx()` | `Db::tx()` |
| `hr_uuid()` | `(string) Str::uuid()` (same UUID v4 format) |
| `hr_is_post()` + `hr_in('action')` switch | One route and one controller method per action |
| `hr_in('x')`, `hr_get('x')` | `$request->input('x')`, `$request->query('x')`, checked by a `FormRequest` |
| `hr_date_in('x')` | `$request->date('x')?->format('Y-m-d')` |
| `hr_csrf_field()`, `hr_csrf_check()` | Nothing to write: Laravel and Inertia handle the token |
| `hr_require()`, `hr_require_any()`, `hr_can()` | `Gate::authorize()`, `permission:` middleware, `Gate::allows()` ([8.2](#82-permissions-the-same-rule-as-hr_can)) |
| `hr_forbidden()` | `abort(403, '...')` |
| `hr_me()`, `hr_target($row)` | `Me::of($request->user())`, `Target::of($row)` |
| `throw new RuntimeException('message')` | `throw new RuleViolation('message')` |
| `hr_flash('success', 'x'); hr_redirect(hr_self([...]));` | `return to_route('...', [...])->with('success', 'x');` |
| `hr_audit()` | `$this->audit->log()` |
| `hr_notify()`, `hr_notify_permission()` | `$this->notify->user()`, `$this->notify->permission()` |
| `hr_e()` | Nothing: React escapes text |
| `hr_money()`, `hr_date()`, `hr_datetime()`, `hr_badge()` | `money()`, `date()`, `dateTime()`, `<Badge>` in React |
| `hr_head()` + `hr_shell_open()` | `<Head title>` + `AppLayout` |
| `app_url('/x/y.php')` | `route('x.y')` or `url('/x/y')` |
| `require APP_ROOT . '/resources/views/…'` (with local variables) | `Inertia::render('dept/module/page', [...props])` |

## 9. Step 3: convert one page (worked example: LOG1 purchase requests)

The process (from `RequestsController.php` today, unchanged):

```text
Department (purchase.request) asks ─► Department head (purchase.approve, department scope) approves; never their own
  ─► Finance (budget.check) checks the FIN budget per expense account
       within budget: Approved, amount committed │ over budget: blocked; only a Finance Manager
                                                 │ (budget.override) approves, with a written reason
  ─► Procurement (purchase.order) gets quotations and creates the PO (orders page)
Cancel (requester or head, before ordering) frees the committed budget.
```

### 9.1 Old addresses → new routes

Rule for every page: **new address = old address without `.php`**. A record gets `/{id}`. Each POST `action` becomes
its own route.

| Today | New | Controller method |
| --- | --- | --- |
| `GET requests.php` and `?tab=approve` | `GET /log1/logistics/requests` and `?tab=approve` | `index` |
| `GET requests.php?id=X` | `GET /log1/logistics/requests/X` | `show` |
| `GET requests.php?new=1`, `?prefill=low`, `?helpdesk_id=T` | `GET /log1/logistics/requests/create` (same `?prefill`, `?helpdesk_id`) | `create` |
| `POST action=create` | `POST /log1/logistics/requests` | `store` |
| `POST action=approve` / `reject` | `POST /log1/logistics/requests/X/review` (`decision`) | `review` |
| `POST action=budget_approve` / `budget_reject` | `POST /log1/logistics/requests/X/budget` (`decision`) | `budget` |
| `POST action=budget_override` | `POST /log1/logistics/requests/X/override` (with `step-up`) | `override` |
| `POST action=cancel` | `POST /log1/logistics/requests/X/cancel` | `cancel` |

### 9.2 Routes

`routes/web.php`:

```php
<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'session.checks'])->group(function () {
    foreach (['hr1', 'hr2', 'hr3', 'hr4', 'adm', 'core1', 'core2', 'log1', 'log2', 'fin', 'shared'] as $department) {
        require __DIR__ . "/departments/{$department}.php";
    }
});

require __DIR__ . '/guest.php'; // booking site, careers portal, kiosks, document check (their own sign-in)
```

`routes/departments/log1.php`:

```php
<?php

use App\Http\Controllers\Log1\Logistics\RequestsController;
use Illuminate\Support\Facades\Route;

Route::prefix('log1/logistics')->name('log1.logistics.')->group(function () {
    Route::controller(RequestsController::class)
        ->prefix('requests')->name('requests.')
        ->middleware('permission:purchase.request,purchase.approve,budget.check,purchase.order')
        ->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');   // before /{pr}
            Route::post('/', 'store')->name('store');
            Route::get('/{pr}', 'show')->name('show');
            Route::post('/{pr}/review', 'review')->name('review');
            Route::post('/{pr}/budget', 'budget')->name('budget');
            Route::post('/{pr}/override', 'override')->middleware('step-up')->name('override');
            Route::post('/{pr}/cancel', 'cancel')->name('cancel');
        });

    // assets, documents, inventory, orders, suppliers: the same pattern
});
```

### 9.3 Controller

The controller does what it does today: checks permissions, reads the request, calls the service, sends the page
data. The rules stay in the service.

```php
<?php

namespace App\Http\Controllers\Log1\Logistics;

use App\Http\Controllers\Controller;
use App\Http\Requests\Log1\Logistics\DecisionRequest;
use App\Http\Requests\Log1\Logistics\StorePurchaseRequest;
use App\Log1\Logistics\RequestService;
use App\Support\Access\Me;
use App\Support\Access\Target;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** LOG1 purchase requests. The rules are in App\Log1\Logistics\RequestService (unchanged process). */
final class RequestsController extends Controller
{
    public function __construct(private RequestService $requests)
    {
    }

    /** The lists (tabs). Old links with ?id= and ?new=1 (bookmarks, notifications, emails) still work. */
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->filled('id')) {
            return to_route('log1.logistics.requests.show', $request->query('id'));
        }
        if ($request->boolean('new') || $request->query('prefill') === 'low' || $request->filled('helpdesk_id')) {
            return to_route('log1.logistics.requests.create', $request->only('prefill', 'helpdesk_id'));
        }

        $user = $request->user();
        $tabs = $this->requests->tabs($user);   // same tabs and counts as today, by permission
        $tab = array_key_exists((string) $request->query('tab'), $tabs) ? (string) $request->query('tab') : array_key_first($tabs);

        return Inertia::render('log1/logistics/requests/index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'requests' => $this->requests->listForTab($tab, $user),
            'checks' => $tab === 'budget' ? $this->requests->checksFor($this->requests->listForTab('budget', $user)) : [],
        ]);
    }

    public function show(Request $request, string $pr): Response
    {
        $row = $this->findVisible($pr);
        $mine = RequestService::isMine($row, Me::of($request->user()));

        return Inertia::render('log1/logistics/requests/show', [
            'pr' => $row,
            'lines' => $this->requests->lines($pr),
            'purchaseOrder' => $this->requests->latestOrder($pr),     // the old view queried this itself
            'approverNames' => $this->requests->approverNames($row),  // so did this; React pages never query
            'check' => $row['status'] === 'Budget check' && Gate::allows('budget.check')
                ? $this->requests->check((int) date('Y'), $row)
                : null,
            'mine' => $mine,
            'can' => [
                'review' => $row['status'] === 'Pending' && !$mine && Gate::allows('purchase.approve', [Target::of($row)]),
                'budget' => $row['status'] === 'Budget check' && !$mine && Gate::allows('budget.check'),
                'override' => Gate::allows('budget.override'),
                'cancel' => in_array($row['status'], ['Pending', 'Budget check', 'Approved'], true)
                    && ($mine || Gate::allows('purchase.approve', [Target::of($row)])),
            ],
        ]);
    }

    public function store(StorePurchaseRequest $request): RedirectResponse
    {
        Gate::authorize('purchase.request');
        [$id, $number] = $this->requests->create(
            $this->requests->departmentFor($request->user()),
            $request->validated('purpose'),
            $request->validated('needed_by'),
            $request->validated('lines'),
            Me::of($request->user()),
            $request->validated('helpdesk_ticket_id'),
        );

        return to_route('log1.logistics.requests.show', $id)->with('success', "$number sent to your department head for approval.");
    }

    public function review(DecisionRequest $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($pr);
        Gate::authorize('purchase.approve', [Target::of($row)]);
        $approve = $request->validated('decision') === 'approve';
        $this->requests->review($row, $approve, (string) $request->validated('note', ''), Me::of($request->user()));

        return to_route('log1.logistics.requests.show', $pr)->with(
            $approve ? 'success' : 'info',
            $row['pr_no'] . ($approve ? ' approved. Finance will check the budget next.' : ' rejected.')
        );
    }

    public function budget(DecisionRequest $request, string $pr): RedirectResponse
    {
        Gate::authorize('budget.check');
        $row = $this->findVisible($pr);
        $me = Me::of($request->user());
        $note = (string) $request->validated('note', '');

        if ($request->validated('decision') === 'reject') {
            $this->requests->budgetReject($row, $note, $me);
            return to_route('log1.logistics.requests.show', $pr)->with('info', $row['pr_no'] . ' returned to the requester.');
        }
        $this->requests->budgetApprove($row, (int) date('Y'), false, $note, $me, static fn () => null);
        return to_route('log1.logistics.requests.show', $pr)->with('success', $row['pr_no'] . ' approved and the budget is committed.');
    }

    public function override(DecisionRequest $request, string $pr): RedirectResponse
    {
        Gate::authorize('budget.check');
        $row = $this->findVisible($pr);
        $this->requests->budgetApprove(
            $row, (int) date('Y'), true, (string) $request->validated('note', ''), Me::of($request->user()),
            static fn () => Gate::authorize('budget.override'),
        );
        return to_route('log1.logistics.requests.show', $pr)
            ->with('success', $row['pr_no'] . ' approved over budget. The reason is saved in the audit trail.');
    }

    public function cancel(Request $request, string $pr): RedirectResponse
    {
        $row = $this->findVisible($pr);
        $mine = RequestService::isMine($row, Me::of($request->user()));
        abort_unless($mine || Gate::allows('purchase.approve', [Target::of($row)]), 403);
        $this->requests->cancel($row);

        return to_route('log1.logistics.requests.show', $pr)
            ->with('info', $row['pr_no'] . ' cancelled' . ($row['status'] === 'Approved' ? '; its budget is free again.' : '.'));
    }

    private function findVisible(string $id): array
    {
        $row = $this->requests->find($id) ?? abort(404, 'Purchase request not found.');
        abort_unless($this->requests->visible($row), 403);
        return $row;
    }
}
```

### 9.4 Form checks

A `FormRequest` checks only the shape of the input (type, length). The business rules and their messages stay in the
service, so the inbox, ATIERAbot and every other caller get the same rules and the same wording.

```php
<?php

namespace App\Http\Requests\Log1\Logistics;

use Illuminate\Foundation\Http\FormRequest;

final class DecisionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['sometimes', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
```

### 9.5 Service: copied, with the helper calls swapped

Only the namespace, the exception class and the helper calls change. SQL, checks, messages, audit action names and
notifications stay exactly the same:

```php
<?php

namespace App\Log1\Logistics;               // was Atiera\Log1\Logistics

use App\Exceptions\RuleViolation;            // was RuntimeException
use App\Fin\Financials\BudgetGuard;          // was fin_budget_check() / fin_budget_record() in fin.php
use App\Support\Audit\AuditTrail;
use App\Support\Db;
use App\Support\Format;
use App\Support\Notifications\Notifier;

final class RequestService
{
    public function __construct(
        private AuditTrail $audit,
        private Notifier $notify,
        private BudgetGuard $budgets,
    ) {
    }

    /** The department head approves (on to the budget check) or rejects (with a reason) a pending request. */
    public function review(array $pr, bool $approve, string $note, array $me): void
    {
        if ($pr['status'] !== 'Pending') {
            throw new RuleViolation('This request is no longer waiting for the department head.');
        }
        if (self::isMine($pr, $me)) {
            throw new RuleViolation('You cannot approve your own request. Another approver must review it.');
        }
        if (!$approve && $note === '') {
            throw new RuleViolation('Write why the request is rejected.');
        }
        $action = $approve ? 'approve' : 'reject';
        Db::exec(
            "UPDATE purchase_requests SET status = ?, manager_by = ?, manager_at = NOW(), review_note = ? WHERE pr_id = ? AND status = 'Pending'",
            [$approve ? 'Budget check' : 'Rejected', $me['user_id'], $note ?: null, $pr['pr_id']]
        );
        $this->audit->log('log1.pr.' . $action, ['pr_no' => $pr['pr_no'], 'note' => $note]);   // same action names
        if ($approve) {
            $this->notify->permission(
                'budget.check',
                null,
                'purchase_requests',
                $pr['pr_id'],
                'Budget check needed',
                $pr['pr_no'] . ' (' . $pr['department_name'] . ', ' . Format::money($pr['estimated_total']) . ') was approved by the department head.'
            );
        }
        // ... the requester's notification: unchanged, $this->notify->user(...)
    }

    // create(), budgetApprove(), budgetReject(), cancel(), find(), lines(), list(): copied the same way.
}
```

### 9.6 React pages

`resources/js/pages/log1/logistics/requests/index.tsx` (the lists):

```tsx
import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/hr/badge';
import { PageTabs } from '@/components/hr/page-tabs';
import { money } from '@/lib/format';

type Row = {
    pr_id: string;
    pr_no: string;
    department_name: string;
    requester: string;
    purpose: string;
    estimated_total: string;
    status: string;
    over_budget: number;
    po_no: string | null;
};

type Props = {
    tab: string;
    tabs: Record<string, { label: string; count: number | null }>;
    requests: Row[];
};

const base = '/log1/logistics/requests';

export default function PurchaseRequests({ tab, tabs, requests }: Props) {
    return (
        <>
            <Head title={`Purchase Requests | ${tabs[tab].label}`} />
            <PageTabs tabs={tabs} current={tab} href={(key) => (key === 'new' ? `${base}/create` : `${base}?tab=${key}`)} />

            <div className="ui-table-scroll">
                <table className="ui-table">
                    <thead>
                        <tr>
                            <th>PR</th>
                            <th>Department</th>
                            <th>Purpose</th>
                            <th className="hr-num">Estimate</th>
                            <th>Status</th>
                            <th>PO</th>
                        </tr>
                    </thead>
                    <tbody>
                        {requests.map((pr) => (
                            <tr key={pr.pr_id}>
                                <td data-label="PR">
                                    <Link className="hr-link" href={`${base}/${pr.pr_id}`}>{pr.pr_no}</Link>
                                </td>
                                <td data-label="Department">{pr.department_name}</td>
                                <td data-label="Purpose">{pr.purpose}</td>
                                <td data-label="Estimate" className="hr-num">{money(pr.estimated_total)}</td>
                                <td data-label="Status">
                                    <Badge status={pr.status} /> {pr.over_budget ? <Badge status="Over budget" /> : null}
                                </td>
                                <td data-label="PO">{pr.po_no ?? '—'}</td>
                            </tr>
                        ))}
                        {requests.length === 0 && (
                            <tr>
                                <td colSpan={6} className="hr-muted">No purchase requests here.</td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </>
    );
}

PurchaseRequests.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
```

`show.tsx`, the department head's approval card (the budget card follows the same pattern):

```tsx
import { useForm } from '@inertiajs/react';

type Can = { review: boolean; budget: boolean; override: boolean; cancel: boolean };

function ReviewCard({ prId, can }: { prId: string; can: Can }) {
    const form = useForm({ note: '' });

    const send = (decision: 'approve' | 'reject') => {
        form.transform((data) => ({ ...data, decision }));
        form.post(`/log1/logistics/requests/${prId}/review`, { preserveScroll: true, onSuccess: () => form.reset() });
    };

    if (!can.review) {
        return null; // the server decides; this only hides a button it would refuse anyway
    }

    return (
        <section className="hr-card">
            <div className="hr-card-title">Department head approval</div>
            <div className="hr-form">
                <label className="hr-field">
                    <span>Note (needed to reject)</span>
                    <input value={form.data.note} maxLength={500} onChange={(e) => form.setData('note', e.target.value)} />
                </label>
                <div className="hr-actions">
                    <button type="button" className="ui-button ui-button-primary" disabled={form.processing} onClick={() => send('approve')}>
                        Approve
                    </button>
                    <button type="button" className="ui-button ui-button-secondary" disabled={form.processing} onClick={() => send('reject')}>
                        Reject
                    </button>
                </div>
            </div>
        </section>
    );
}
```

"Approve over budget" uses `ConfirmDialog` with the same text as today ("Approve over budget?", "The reason and your
name are saved in the audit trail."). Its route has the `step-up` middleware, so the password prompt appears as
`data-step-up` does now.

### 9.7 Feature tests

Tests run on `atiera_db_test` with the demo seeds, inside a transaction that is rolled back after each test. The
examples follow the demo script in [log1-fin.md](docs/log1-fin.md) §6.

```php
<?php

use App\Models\User;
use App\Support\Db;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);   // never RefreshDatabase: it drops every table

function demo(string $username): User
{
    return User::where('username', $username)->firstOrFail();
}

function prId(string $number): string
{
    return Db::val('SELECT pr_id FROM purchase_requests WHERE pr_no = ?', [$number]);
}

it('sends a request approved by the department head to the Finance budget check', function () {
    $pr = prId('PR-DEMO-0001');

    $this->actingAs(demo('demo.manager'))
        ->post("/log1/logistics/requests/{$pr}/review", ['decision' => 'approve'])
        ->assertRedirect("/log1/logistics/requests/{$pr}")
        ->assertSessionHas('success');

    expect(Db::val('SELECT status FROM purchase_requests WHERE pr_id = ?', [$pr]))->toBe('Budget check');
});

it('refuses a rejection without a reason, with the same message as before', function () {
    $pr = prId('PR-DEMO-0001');

    $this->actingAs(demo('demo.manager'))
        ->post("/log1/logistics/requests/{$pr}/review", ['decision' => 'reject'])
        ->assertSessionHas('danger', 'Write why the request is rejected.');

    expect(Db::val('SELECT status FROM purchase_requests WHERE pr_id = ?', [$pr]))->toBe('Pending');
});

it('does not let an employee without purchase.approve decide', function () {
    $this->actingAs(demo('demo.employee'))
        ->post('/log1/logistics/requests/' . prId('PR-DEMO-0001') . '/review', ['decision' => 'approve'])
        ->assertForbidden();
});
```

### 9.8 Switch the page over

1. All tests for the page pass, and the department's demo script gives the same results ([section 14](#14-proving-that-the-process-did-not-change)).
2. Delete `'log1/logistics/requests.php' => …` from `legacy/app/Http/routes.php`.
3. Add `'log1/logistics/requests.php' => 'log1/logistics/requests'` to `legacy/app/Http/redirects.php`. The old router
   keeps the `?query`, and `index()` turns `?id=` and `?new=1` into the new addresses. Links in old notifications and
   emails keep working.
4. Set `inertia: true` for the page in the navigation config.
5. Delete the old controller and view from `legacy/`. Keep the old service file until no old page uses it.
6. New notifications link to the new address (`/log1/logistics/requests/{id}`).

## 10. The flow of every department

Each department below has:

- its **flow**, which does not change;
- the **rules that must not change** (the feature tests check these);
- where it **lives in Laravel**.

The full rules are in the department guides in `docs/`.

Unless a row says otherwise:

- addresses are `/<dept>/<module>/<page>` (the old address without `.php`);
- controllers keep today's names under `App\Http\Controllers\<Dept>\<Module>\`;
- services keep today's names under `App\<Dept>\<Module>\`;
- React pages go in `resources/js/pages/<dept>/<module>/<page>/`.

### 10.1 HR1 Talent Acquisition

```text
Manpower request (manager) ─► approved by another person, with the FIN 5100 salary budget check
  ─► Job posting (recruiter) ─► Careers portal: applicant account, application, screening answers, privacy consent
  ─► Screening ─► Interview (each panel member scores 1–5 and recommends)
  ─► Offer: recruiter prepares, a different person approves and sends ─► applicant accepts
  ─► Pre-employment requirements: uploaded, then verified or waived
  ─► HIRE, in one transaction: employee + login + leave balances + government IDs + 201 file
        + 10 onboarding tasks + month-3 and month-5 probation reviews + mandatory course enrolment
  ─► Onboarding tasks ─► Probation review (manager rates, another person approves) ─► Regular
Regular staff: appraisal cycle ─► goals (weights add up to 100%) ─► self-review ─► manager rating ─► HR approval ─► acknowledgment
Side: Recognition wall
```

**Must not change:** every stage change is written to `application_stage_history`. **Hire** is enabled only when every
requirement is verified or waived. Nobody approves their own requisition, offer, probation review or rating.
Interviewers see only their own applicants (others get 403). Uploads are checked and stored privately.

| Module | Pages | Services |
| --- | --- | --- |
| Recruitment | `requisitions`, `postings` | `RequisitionService`, `PostingService` |
| Applicants | `pipeline`, `application`, `interviews`, `offers`; download `hr1/applicants/file.php` | `ApplicationService`, `InterviewService`, `PipelineService` |
| Onboarding | `requirements`, `tasks`, `templates` | `RequirementService`, `TaskService`, `TemplateService` |
| Performance | `appraisals`, `my-appraisal`, `probation` | `AppraisalService`, `SelfReviewService`, `ProbationService` |
| Recognition | `wall` | `RecognitionService` |
| Hire rule | (no page) | `hr1_hire()` in `app/Hr1/hr1.php` → `App\Hr1\Recruitment\HireService` |
| Careers portal | `/careers/` (index, account, apply, my-applications, profile, file) | `applicant` guard; own session as today (`ATIERA_CAREERS`) |

### 10.2 HR2 Talent Development

```text
Learning:    course ─► enrol ─► lessons ─► quiz (70% to pass) ─► certificate (CERT-YYYY-NNNNN)
             └─► when every mandatory course is passed, the new hire's onboarding task completes by itself
Training:    session ─► room or hall from ADM Facilities (clash and capacity checked; approved at once for
             facility managers, otherwise Pending and the Administrative office is notified)
             ─► estimated cost committed to the paying department's 5800 budget (over budget: budget.override + reason)
             ─► participants (HR3: people on approved leave are skipped, shift clashes are flagged)
             ─► attendance ─► completed; Finance's trainer bill replaces the commitment
             Cancel ─► room booking cancelled and commitment released
Competency:  library ─► required level per position ─► ratings (self, manager, HR) ─► gap report
Succession:  plan for a key position ─► candidates with readiness and fit (candidates are not told)
Self-service: home; document requests (COE, BIR 2316, payslip copy) issued by another HR person with a verification
             code; profile change requests ─► approved ─► employee record updated; resignation ─► HR4 separation;
             released payslips only
```

| Module | Pages | Services |
| --- | --- | --- |
| Learning | `courses`, `course`, `my-learning` | `CourseService`, `MyLearningService` |
| Training | `sessions` | `SessionService` |
| Competency | `library`, `assessments` | `LibraryService`, `AssessmentService` |
| Succession | `plans` | `PlanService` |
| Self-service (`ess`) | `home`, `documents`, `payslips`, `profile-requests`, `resign` | `HomeService`, `DocumentRequestService`, `ProfileRequestService`, `ResignationService` |
| Document check (public) | `/verify/document.php` | **Keep this exact address**: it is printed on documents |

### 10.3 HR3 Workforce

HR3 is one pipeline that ends with clean, approved time for HR4 payroll ([hr3-processes.md](docs/hr3-processes.md)):

```text
1 PLAN        Staffing planner (CORE1 occupancy, CORE2 banquets) ─► auto-balance ─► roster ─► PUBLISH the week
2 CAPTURE     Kiosk clock-in / clock-out (local Python face service, registered kiosk)
3 EXCEPTIONS  exceptions · absences · corrections · overtime · official business · leave · shift requests
4 CLOSE       Timesheets per cut-off (1–15, 16–end) ─► approve ─► HR closes the cut-off
5 HAND-OFF    HR4 payroll computes from the approved timesheets
Side flow:    Claims: Draft ─► Submitted (locked) ─► Endorsed by the manager ─► Approved by Finance/Admin ─► Paid in FIN
```

**Must not change:**

- Nobody approves their own leave, overtime, official business, timesheet, correction or claim. A claim is also
  never approved by the person who endorsed it.
- Nothing changes on a date whose payroll is approved or released.
- Only **Pending** timesheets are recalculated.
- A shift change is refused on approved whole-day leave, on a day with a clock-in, or with less than `min_rest_hours`
  of rest.
- Leave checks: dates, backdating, overlap, gender, months of service, attachments, balance minus pending requests.
- The settings in [hr3-processes.md](docs/hr3-processes.md) keep their keys and defaults.

| Module | Pages | Services |
| --- | --- | --- |
| Shift | `add-shift`, `assign-shift`, `holiday`, `no-shift`, `pdfreport`, `publish`, `req-shift`, `shift-auto-balance`, `status-type`, `view-shift`; files: `calendar-feed`, `download-calendar`, `exportpdf`, `shift-schedulereport`, `discord-callback` | `ShiftService`, `RequestStatusService`, `HolidayService`, `RosterService`, `AutoBalanceService`, `NoShiftService`, `ScheduleListService`, `ShiftRequestService` |
| Staffing | `planner` | `PlannerService` (+ `workforce.php` → `Availability`) |
| Time & Attendance | `time`, `absence-management`, `corrections`, `exceptions`, `rules`; its JSON endpoints and the absence job | `AttendanceLogService`, `AbsenceService`, `CorrectionService`, `ExceptionService`, `RulesService` |
| Time check | `set-office-location`; kiosk files `clockin-python`, `verify-python`, `geo-location` | `OfficeLocationService` (+ `kiosk.php`, `face-attendance.php`) |
| Leave | `assign-leave`, `blackouts`, `calendar`, `leave-balance`, `employee-leave-balance`, `leave-type` | `LeaveRequestService`, `LeaveBlackoutService`, `LeaveCalendarService`, `LeaveBalanceService`, `LeaveTypeService` |
| Overtime & OB | `requests`, `official-business` | `OvertimeRequestService`, `OfficialBusinessService` |
| Timesheet & cut-off | `dashboard`, `timesheet`, `timesheet15day`, `timesheet-report`, `cutoff` | `TimesheetService`, `TimesheetExportService`, `PayPeriodService`, `TimesheetReportService`, `CutoffService`, `DashboardService` |
| Claims | `claims`, `claims-view`, `employee-claims-list`, `employee-claims-detail`, `view-assign-claim`, `expenses-type` | `ClaimService`, `ExpenseTypeService` |

**Keep exact addresses** for the clock-in kiosk (kiosk devices open it) and the calendar feed (staff subscribed to it
in their calendar apps).

### 10.4 HR4 Compensation and HCM

```text
Payroll:      period (1–15 or 16–end) ─► compute from approved HR3 timesheets, leave, holidays, approved overtime,
              loans and benefits ─► approved by a different person ─► FIN releases the voucher
              ─► period Released ─► payslips visible in Self-service
              Also: 13th-month runs, service charge sharing, remittances (SSS, PhilHealth, Pag-IBIG, BIR), year-end
Compensation: salary grades ─► adjustment proposed by one person, decided by another ─► salary and job history updated
Benefits:     plans and types ─► enrolment request ─► HR decision ─► payroll deduction
Loans:        request ─► HR approval ─► FIN payment voucher ─► payroll deductions; government loans from agency billings
Diagnostics:  request ─► approve / return ─► confirm ─► reschedule / change clinic / cancel ─► complete ─► bill
Separation:   resignation (Self-service) or termination ─► approve ─► clearance per area (Department, HR3, IT, Payroll,
              Finance, Logistics; HR3 and LOG1 refuse while items are open) ─► exit interview
              ─► complete: final pay (FIN voucher), status Terminated, login deactivated, future shifts removed, COE
Analytics:    overview for one department or the company
```

**Must not change:** payroll figures to the centavo (Ella's payslip in
[full-hr-testing-guide.md](docs/full-hr-testing-guide.md) scenario E is the test). Contribution tables are read by
effective date. The person who computes payroll cannot approve or release it. Only released payslips are visible.

| Module | Pages | Services |
| --- | --- | --- |
| Payroll | `periods`, `contributions`, `remittances`, `service-charge` | `PayrollPeriodService`, `PayrollRateService`, `RemittanceService`, `ServiceChargeService` (+ `hr4.php` → `PayrollComputeService`) |
| Compensation | `grades`, `adjustments` | `GradeService`, `AdjustmentService` |
| Benefits | `plans`, `types`, `my-benefits` | `PlanService`, `EnrollmentService` |
| Loans | `my-loans`, `requests`, `types` | `LoanService`, `LoanTypeService` |
| Diagnostics | `new`, `requests`, `reports`, `setup`; download `file.php` | `RequestService`, `ReportService`, `SetupService` |
| Separation | `requests`, `types` | `SeparationService`, `TypeService` |
| Analytics | `overview` | `OverviewService` |

### 10.5 ADM Administrative

```text
Facilities: booking ─► clash and capacity check ─► approved by the Administrative office (own bookings approved at once)
            Shared hall list with CORE2 banquets and HR2 training, so a hall is never double-booked
Records:    upload with an access level (All staff, Department, Restricted) ─► new versions
            ─► retention period ─► disposal (files deleted, register entry kept)
Legal:      contracts, permits and licenses, cases ─► expiry and deadline warnings ─► notes ─► close; link to LOG1 suppliers
Visitors:   pre-registration by the host (only for themselves) ─► check-in (badge, ID type) ─► host notified ─► check-out;
            walk-ins check in at once; HR1 on-site interviews pre-register applicants
```

| Module | Pages | Services |
| --- | --- | --- |
| Administrative | `facilities`, `legal`, `records`, `visitors` | `FacilityService`, `LegalService`, `RecordService`, `VisitorService` |

ADM is the **pilot department** ([section 13](#13-order-of-work)): four pages, clear rules, few links.

### 10.6 CORE1 Hotel

```text
Reservation (walk-in, phone, email, agency, corporate, or an online request ─► confirm / decline)
  ─► deposit (2300 Guest deposits) ─► room assignment
  ─► CHECK-IN: clean or inspected free room, guest ID stored encrypted, deposit applied
  ─► FOLIO: charges (restaurant from CORE2, minibar, laundry, LOG2 transfers), discounts, payments, refunds
  ─► NIGHT AUDIT: tonight's room charge once per in-house guest; plans tomorrow's stay-over cleaning
  ─► CHECK-OUT: posts any room nights not charged yet; needs a zero balance or "bill to company"
       (FIN city-ledger invoice); room goes to housekeeping; feedback link
Housekeeping: task ─► assign attendant (HR3 leave and shift check) ─► done ─► inspected ─► room ready to sell;
              room problems ─► LOG1 work orders; amenities ─► LOG1 storerooms
Lost & Found: logged by any employee ─► received into storage ─► matched to the owner
              ─► released (claim code or courier) or disposed of after 180 days (approver + witness)
```

**Must not change:** a room type is never sold beyond its rooms that are not out of order. A blacklisted guest cannot
book or check in. Each event posts exactly the lines in [core1-core2-log2.md](docs/core1-core2-log2.md) §4.

| Module | Pages | Services |
| --- | --- | --- |
| Hotel | `frontdesk`, `reservations`, `rooms`, `housekeeping`, `guests`, `website`, `lost-found` | `FrontDeskService`, `ReservationService`, `RoomService`, `HousekeepingService`, `GuestService`, `WebsiteService`, `LostFoundService` |
| Rules file | (no page) | `app/Core1/core1.php` → `App\Core1\Hotel\Folio` (`hotel_folio_post()`), rates and availability, deposits |
| Guest website | `/booking/` (index, account, feedback, lost-found, photo) | `customer` guard; own session as today (`ATIERA_BOOKING`) |

### 10.7 CORE2 Restaurant

```text
POS:       seat a table (or take-out / room service) ─► add dishes ─► send to the kitchen in one batch
           ─► kitchen display: Start ─► Ready (red after 15 minutes) ─► served
           ─► pay (cash with change, card, e-wallet) or charge to an in-house guest's room (CORE1 folio)
           ─► closing the sale: revenue + recipe ingredients out of the outlet's storeroom + cost of sales, in one step
           Voids and discounts: pos.supervise and a reason
QR orders: guest scans a table or room code ─► orders on the phone (room: checks the guest's last name)
           ─► server accepts (dishes added to the bill and sent to the kitchen) or rejects with a reason
           ─► guest sees Received ─► Preparing ─► Ready / On the way ─► Served
Tables:    bookings (no double booking within 2 hours); online requests from the guest website ─► confirm / decline
Menu:      items, prices, "86" when sold out, recipes from LOG1 stock items with their food cost %
Banquets:  inquiry ─► confirmed (books the ADM hall; refused if taken) ─► deposit (FIN official receipt)
           ─► billed after the event for the final headcount (FIN invoice, deposit applied) or cancelled (hall released)
```

| Module | Pages | Services |
| --- | --- | --- |
| Restaurant | `pos`, `kitchen`, `tables`, `menu`, `qr`, `banquets` | `PosService`, `KitchenService`, `TableService`, `MenuService`, `QrService`, `BanquetService` |
| Rules files | (no page) | `app/Core2/core2.php` → `App\Core2\Restaurant\SaleCloser` (`rest_close_sale()`), hall clash check |
| QR ordering (guests) | `/booking/order.php?k=…` | **Keep this exact address**: it is printed on the tables and in the rooms |
| Guest kiosk | `/kiosk/` | Own session as today (`ATIERA_KIOSK`) |

The kitchen display refreshes every 20 seconds today; in React use Inertia's `usePoll` (or `router.reload({ only: ['orders'] })`
on a timer) so only the orders are fetched again.

### 10.8 LOG1 Logistics 1

```text
Purchasing: request ─► department head ─► Finance budget check (over budget: Finance Manager + reason)
            ─► quotations (3 from ₱50,000; not the cheapest needs a reason) ─► purchase order
               (accredited suppliers only; from ₱50,000 waits for the Finance Manager)
            ─► receiving (partial allowed, never more than ordered; delivery rated) ─► FIN supplier bill (3-way match)
Stock:      stock requests ─► issue slips ─► counts and adjustments (weighted average cost, every change through one function)
Assets:     register ─► issued to employees (blocks HR4 clearance until returned) ─► work orders with parts
            (technician checked against HR3 leave and shifts)
Suppliers:  accreditation, rating from deliveries, linked ADM contracts and permits
Documents:  logistics document register with attachments; can be filed in ADM Records
```

**Must not change:** nobody approves their own request or PO. Stock changes only through `log_stock_move()` (in Laravel:
`StockLedger::move()`). Budget commitments move from PR to PO, and are freed when a PO closes or a PR is cancelled.

| Module | Pages | Services |
| --- | --- | --- |
| Logistics | `requests`, `orders`, `inventory`, `assets`, `suppliers`, `documents` | `RequestService`, `OrderService`, `InventoryService`, `AssetService`, `SupplierService`, `DocumentService` |
| Rules file | (no page) | `app/Log1/log1.php` → `App\Log1\Logistics\StockLedger` (`log_stock_move()`, `log_post_issue()`, `log_po_commit()`) |

### 10.9 LOG2 Fleet

```text
Trip request (staff trip, guest transfer from the front desk, supplier pickup for a LOG1 PO, delivery)
  ─► dispatcher assigns a vehicle and a driver: seats, overlapping trips, registration, insurance, license,
     and HR3 (driver on approved leave: refused; no shift: overtime warning)
  ─► driver starts ─► finishes with the odometer and any fuel bought
  ─► a finished guest transfer adds its fee to the CORE1 folio; fuel posts to FIN and the department budget
Vehicles & drivers: register, 30-day expiry warnings, maintenance as LOG1 work orders
Fuel & costs: cost per vehicle, per km, per department, per trip type; guest-transfer revenue
```

| Module | Pages | Services |
| --- | --- | --- |
| Fleet | `trips`, `vehicles`, `costs` | `TripService`, `VehicleService` (+ `app/Log2/log2.php` checks) |

### 10.10 FIN Financials

```text
Budgets:     per department and account: budget − committed − spent
Payables:    supplier bill matched to PO and receiving (3-way match, within ₱1) or direct bill (budget checked)
             ─► voucher ─► approved by someone other than the preparer ─► released by the cashier (bank, check, cash; EWT withheld)
             HR vouchers (payroll, claims, final pay, loans) arrive automatically and are released the same way
Receivables: invoices (city ledger, banquets) ─► collections
Ledger:      system entries once per event (source + source_id unique); manual entries saved as Draft and posted
             by a second person; reversal
Reports:     trial balance, income statement, balance sheet, BIR 2307
```

**Must not change:** preparer ≠ approver for vouchers, POs and journal entries, even for an Admin. The trial balance
stays balanced after every demo script.

| Module | Pages | Services |
| --- | --- | --- |
| Financials | `budgets`, `ledger`, `payables`, `receivables`, `reports` | `BudgetService`, `LedgerService`, `PayablesService`, `ReceivablesService`, `ReportService` |
| Rules file | (no page) | `app/Fin/fin.php` → `JournalPoster` (`fin_post()`), `BudgetGuard` (`fin_budget_*()`), `HrVoucherSync` (`fin_sync_hr_vouchers()`), `VoucherRelease` (`fin_release_voucher()`) |

### 10.11 Shared (every department)

| Feature | Flow that stays the same | Pages | Services |
| --- | --- | --- | --- |
| Employee (201 file) | Staff list, add or change an employee, departments, positions, employment types, job history, government IDs (encrypted), payroll bank account | `shared/employee/*` (8 pages) | `EmployeeService`, `NewEmployeeService`, `OrganizationService`, `ContractTypeService`, `JobHistoryService`, `GovernmentIdService` |
| Roles & permissions | Roles, the permission matrix with scopes, user role assignments, the audit trail (read-only) | `shared/rbac/roles`, `matrix`, `assignments`, `audit-trail` | `RbacService`, `AuditTrailService` |
| My approvals | One inbox for everything waiting for me; backup approvers while on leave; escalation after 3 days | `shared/approvals/inbox` | `ApprovalService` (+ `approvals.php`) |
| Announcements | Post (managers: their own department only) ─► notified ─► "I have read this" ─► who read it | `shared/announcements/board` | `AnnouncementService` |
| Helpdesk | Open ─► Assigned ─► In Progress ⇄ On Hold ─► Resolved ─► Closed by the requester (or reopened); SLA warning at 75%, breach escalated, held time excluded; links to a room, a Lost & Found item, LOG1 stock or a purchase request | `shared/helpdesk/new`, `my-tickets`, `queue`, `ticket`, `dashboard`, `admin` | `TicketService`, `SlaService`, `HelpdeskReportService` |
| Executive | GM dashboard for every department; Live Office | `shared/executive/dashboard`, `live-office` (+ `live-office-feed.php` JSON) | `DashboardService` |
| Settings | Approval limits, session timeout, security alerts, notification preferences and alerts, dropdown types, email log, chatbot review | `shared/settings/*` | `ApprovalRuleService`, `SessionTimeoutService`, `SecurityAlertService`, `NotificationPreferenceService`, `ConfigurableTypeService`, `NotificationAlertService`, `EmailLogService` |
| User & sign-in | Profile, change password, user accounts, creating accounts, export passwords; sign-in with reCAPTCHA, lockout, email and device verification, 2FA, passkeys, QR sign-in, quick codes, step-up | `shared/user/*` (9 pages, 17 sign-in files) | `ProfileService`, `PasswordService`, `UserAccountService`, `AccountCreationService`, `ExportProtectionService`, `AccountSettingsService` (+ `login-security.php`, `passkeys.php`) |
| Notifications, search, exports, help | Bell (per person and role), global search, table exports, system help | `include/*` (12 endpoints) | `Notifier`, search index, `Export` |
| ATIERAbot | Reads live records within the user's permissions and row scope; never returns pay, contact details, ID numbers or bank details | `chatbot`, `api/chatbot.php`, chat history | `App\Services\Chatbot\*`, using `Access` for every dataset |

### 10.12 Guest sites and devices

These have their own sign-in (or none) and must keep their addresses, because guests, applicants and devices use them
from outside:

| Site | Address (keep) | Sign-in in Laravel |
| --- | --- | --- |
| Hotel website and booking requests | `/booking/` | `customer` guard (booking customer accounts) |
| QR ordering | `/booking/order.php?k=` | None: the QR key, as today |
| Careers portal | `/careers/` | `applicant` guard |
| Guest kiosk assistant | `/kiosk/` | Its own short session, as today |
| Clock-in kiosk | `/hr3/time-check/clockin-python.php` | Registered kiosk device, as today |
| Document check | `/verify/document.php` | None |

Laravel accepts `.php` in a route path (`Route::get('booking/order.php', …)`), so these addresses can stay exactly as
they are.

## 11. How the departments connect

The departments connect through the shared database and direct function calls, not APIs
([department-links.md](docs/department-links.md)). That stays the same: each shared function becomes a class method
that the other departments call.

```mermaid
flowchart LR
  HR1[HR1 hiring] -->|new employee, login| HR3[HR3 time, leave, shifts]
  HR1 -->|manpower budget| FIN[FIN financials]
  HR3 -->|timesheets, leave| HR4[HR4 payroll]
  HR3 -->|claims| FIN
  HR4 -->|payroll, final pay| FIN
  HR3 -->|leave and shifts| LOG2[LOG2 fleet]
  HR3 -->|leave and shifts| CORE1[CORE1 hotel]
  HR3 -->|leave and shifts| LOG1[LOG1 supply chain]
  HR3 -->|leave and shifts| HR2[HR2 training]
  HR2 -->|training room| ADM[ADM facilities]
  HR2 -->|training cost| FIN
  CORE1 -->|occupancy, arrivals| PLAN[HR3 staffing planner]
  CORE2[CORE2 restaurant] -->|banquet guests| PLAN
  PLAN -->|shifts| HR3
  CORE2 -->|room charges| CORE1
  LOG2 -->|transfer fees| CORE1
  CORE1 -->|work orders, amenities| LOG1
  CORE2 -->|recipe stock| LOG1
  CORE2 <-->|halls| ADM
  LOG1 -->|budget check, bills| FIN
  CORE1 -->|folios, invoices| FIN
  CORE2 -->|sales, deposits| FIN
  LOG2 -->|fuel| FIN
  LOG1 -->|issued assets| HR4
```

| From → To | Today | In Laravel (suggested class) |
| --- | --- | --- |
| HR1 → HR3 | `hr1_hire()` | `App\Hr1\Recruitment\HireService::hire()` |
| HR3 → HR4 | `hr4_compute_period()` | `App\Hr4\Payroll\PayrollComputeService::compute()` |
| HR3, HR4 → FIN | `fin_sync_hr_vouchers()` | `App\Fin\Financials\HrVoucherSync::sync()` |
| HR3 → LOG2, CORE1, LOG1, HR2 | `wf_check()`, `wf_options()` | `App\Hr3\Staffing\Availability::check()`, `::options()` |
| CORE1, CORE2 → HR3 | `wf_staffing()` | `App\Hr3\Staffing\PlannerService` |
| Every posting department → FIN | `fin_post()` | `App\Fin\Financials\JournalPoster::post()` |
| LOG1, HR1, HR2, LOG2 → FIN budgets | `fin_budget_check()`, `fin_budget_record()` | `App\Fin\Financials\BudgetGuard` |
| CORE2, LOG2 → CORE1 | `hotel_folio_post()` | `App\Core1\Hotel\Folio::post()` |
| CORE2 → LOG1 | `rest_close_sale()` → `log_stock_move()` | `SaleCloser::close()` → `StockLedger::move()` |
| CORE2, HR2 ↔ ADM | hall clash check | `App\Adm\Administrative\FacilityService` (one hall calendar) |
| LOG1 → HR4 | clearance asset check | `App\Log1\Logistics\AssetService::issuedTo()` |
| All → ATIERAbot | `HrModuleDataTools` | `App\Services\Chatbot\HrModuleDataTools` + `Access` |

**Port these shared classes before the departments that call them** (phase 2 below). Until then, a Laravel page must
**not** call an old helper function: the old helpers use their own mysqli connection, so their writes would not be part
of Laravel's transaction. During the move, both copies (old function and new class) write the same tables in the same
way. That is why features are frozen ([rule 2](#3-rules-for-the-whole-move)).

## 12. Things that are not normal pages

| Today | In Laravel |
| --- | --- |
| JSON endpoints (`include/get-notifications.php`, `search.php`, kiosk `api.php`, `live-office-feed.php`, time-attendance JSON) | Routes that return `response()->json([...])`. React calls them with `fetch`. Keep the old address while old pages still call it. |
| Downloads and exports (`export-download.php`, `exportpdf.php`, private file downloads) | Controller actions that check access, then return `response()->download()` or `streamDownload()`. In React, use `<a href>`, not `<Link>`. |
| Scheduled jobs (`tools/cron/*.php`, `tools/helpdesk-sla-check.php`, the absence job) | One Artisan command each, scheduled in `routes/console.php` (example below). |
| Python face service (`python/face_service/`) | Unchanged. Laravel calls it with the `Http` client, as the PHP code does today. |
| Discord notifications and the Discord callback | `Http` client; keep the callback address registered with Discord. |
| Email (PHPMailer, `tools/cron/email-notifications.php`) | Laravel `Mail` (or the same PHPMailer wrapper), same templates. |
| Backups (`app/System/backup.php`, `tools/backup-restore.php`) | An Artisan command with the same encryption and restore test. |
| Demo seeds (`database/seeds/*.sql`) | Imported as today into the test database. |

```php
// routes/console.php: one line per old job, at the same times as your current Task Scheduler entries
use Illuminate\Support\Facades\Schedule;

Schedule::command('helpdesk:sla-check')->everyFiveMinutes();
Schedule::command('hr3:attendance-exceptions')->dailyAt('01:00');
Schedule::command('hr3:absences')->dailyAt('01:30');
Schedule::command('approvals:escalate')->dailyAt('07:00');
Schedule::command('notifications:email')->everyMinute();
// discord-notifications, hr1-retention, lost-found-expiry, notification-reminders, backup-database: the same way
```

On Windows, Task Scheduler runs `php artisan schedule:run` every minute (program: `php.exe`, argument: the full path
of `artisan` followed by `schedule:run`, start in: the project folder). Remove the old task entries when each job moves.

## 13. Order of work

Move a department only after the shared classes it calls are ported. Each phase ends with the system fully working.

| Phase | What | Done when |
| --- | --- | --- |
| 0. Ready | Old system on PHP 8.3; Laravel app; legacy bridge; deploy | Every old page, kiosk and guest site works through Laravel's `public/`. CI is green. |
| 1. Foundation | `User`, `Access` + Gate, the per-page checks, `Db`, `AuditTrail`, `Notifier`, `Settings`, `FieldCrypto`, `UploadStore`, `AppLayout` with sidebar, header, search and notifications, the small components | A test page in Laravel shows the same sidebar and menu for each demo account as the old pages. |
| 2. Shared rules | `JournalPoster`, `BudgetGuard`, `HrVoucherSync`, `StockLedger`, `Availability`, `Folio`, `SaleCloser`, hall calendar | Their tests (copied from `tests/database/*`) pass: same rows written as the old functions. |
| 3. Pilot: ADM | 4 pages | Demo scenario Q passes. Measure how long one page took, then plan the rest. |
| 4. LOG2, LOG1, FIN | 14 pages | [log1-fin.md](docs/log1-fin.md) §6 and the LOG2 steps of [core1-core2-log2.md](docs/core1-core2-log2.md) §8 pass; the trial balance balances. |
| 5. CORE1, CORE2 | 13 pages + booking site, QR ordering, guest kiosk | [core1-core2-log2.md](docs/core1-core2-log2.md) §8 passes; printed QR codes still work. |
| 6. HR1, HR2, HR3, HR4 | 80 pages + careers portal, clock-in kiosk | [full-hr-testing-guide.md](docs/full-hr-testing-guide.md) passes. **Payroll:** compute one real period in both systems on a copy of the database and compare every payslip to the centavo before switching. |
| 7. Shared pages | Employee, RBAC, approvals inbox, announcements, helpdesk, executive, settings, user accounts, search, exports, ATIERAbot | [helpdesk.md](docs/helpdesk.md), [approvals.md](docs/approvals.md) and the RBAC checks (scenario I) pass. |
| 8. Sign-in and security | Login, reCAPTCHA, lockout, email and device verification, 2FA, passkeys, QR sign-in, quick codes, step-up | [login-security.md](docs/login-security.md) checks pass. Then delete `LegacySessionBridge` and set `LEGACY_BRIDGE=false`. |
| 9. Clean-up | Delete `legacy/` and `public/legacy.php`; move the old-address redirects into Laravel; update `docs/`, Docker and CI | No request reaches old code. |

## 14. Proving that the process did not change

Use this checklist for each department before its old pages are deleted:

1. **Every role, every page.** For each demo account, each page opens or gives 403 exactly as before. Each button
   appears for the same people.
2. **Every action has a feature test** for its main rule: who may do it, the status it moves to, the refusal messages,
   and "never your own".
3. **The demo script passes** (the department's "Try it with the demo accounts" section in `docs/`).
4. **Same rows written.** Run the demo script on two copies of the test database, one with the old pages and one with
   the new ones. Export the department's tables (and `fin_journal`, `notifications`, `user_audit_logs`) and compare
   them, ignoring ids and times. They must match.
5. **Money matches.** The FIN trial balance balances. For HR4, payslips match to the centavo.
6. **Same people are told.** Notifications and emails go to the same people with the same text.
7. **Old links work.** Bookmarks, old notifications, emails, QR codes, verification codes and calendar feeds open the
   right new page.
8. **ATIERAbot** gives the same answers for that department's example questions.

**CI after the move:** PHP 8.3, Node 22, `composer install`, `npm ci && npm run build`, import the schema, migrations
and demo seeds into MariaDB, then `php artisan migrate` and `php artisan test`. Keep running the old tests until the
department's old code is gone. Use Laravel Pint with the `psr12` preset for code style (it replaces PHP CS Fixer).

## 15. Mistakes to avoid

| Mistake | What happens | Instead |
| --- | --- | --- |
| Running Laravel's default `users` migration, `migrate:fresh` or `RefreshDatabase` against `atiera_db` | Tables or all data are dropped | Edit the default migration ([6.2](#62-fix-laravels-default-migrations-before-the-first-migrate)); tests use `DatabaseTransactions` on `atiera_db_test`; back up first |
| Using Laravel's `notifications` table or `database` channel | Clashes with our `notifications` table | Use `Notifier` |
| Encrypting with Laravel's `Crypt` | Existing government IDs and bank accounts cannot be read | `FieldCrypto` with `HR_DATA_KEY` and `enc:v1:` |
| Turning on the starter kit's two-factor | It overwrites `users.two_factor_secret`, and people are locked out | Port the existing 2FA in phase 8 |
| Calling an old helper (`fin_post()`) from a Laravel page | Its writes run on another connection, outside the transaction | Port it to a class first ([section 11](#11-how-the-departments-connect)) |
| Hiding a button in React and trusting that | Anyone can still send the request | `Gate::authorize()` in every action |
| Using `<Link>` for downloads, exports, logout or old pages | Inertia shows an error box instead of the page | `<a href>` (full page load) |
| Forgetting the time zone | Dates move by 8 hours | `Asia/Manila` in PHP and `+08:00` on the connection |
| Forgetting UUID keys or missing `updated_at` | Eloquent errors on save | `$incrementing = false`, `$keyType = 'string'`, `$timestamps = false` |
| Letting `FormRequest` show its default messages for business rules | "The note field is required." instead of "Write why the request is rejected." | Business rules and messages stay in the service |
| Improving a rule while moving it | The old and new pages behave differently | Freeze; write the idea down for after the move |
| Dropping an old address | QR codes, documents, calendar feeds and old notifications break | Redirect every old address, keeping the `?query` |
| Leaving PHP runnable in `uploads/` | An uploaded script could run | The `.htaccess` deny rule in [7.1](#71-publiclegacyphp) |
| Moving to PHP 8.4 or 8.5 at the same time | Extra warnings in the old code while you also move pages | PHP 8.3 first; upgrade PHP later |

## 16. When the move is finished

1. `legacy/` and `public/legacy.php` are deleted; `public/index.php` is Laravel's own again.
2. The old-address list from `legacy/app/Http/redirects.php` (plus every moved `.php` page) lives in a Laravel
   `LegacyAddressController` that answers 308 and keeps the `?query`. Keep it as long as old links may exist.
3. `LegacySessionBridge` and `LEGACY_BRIDGE` are gone; Laravel owns sign-in.
4. The `docs/` guides point at the new files: `architecture.md`, `folder-map.md` and `ui-architecture.md` are rewritten
   for Laravel; the department guides keep their process sections as they are.
5. `Dockerfile` uses `php:8.3-apache` (or newer) with a Node build step for Vite; CI runs `php artisan test`.
6. **Only now**, plan improvements (Eloquent models, the starter kit's UI components, newer PHP), one department at a
   time, each with its tests.

## 17. References

- Laravel 13 documentation: <https://laravel.com/docs/13.x>
- Laravel 13 release notes (PHP 8.3 minimum): <https://laravel.com/docs/13.x/releases>
- Laravel starter kits: <https://laravel.com/docs/13.x/starter-kits>
- Inertia.js v3: <https://inertiajs.com/docs/v3/getting-started>
- Inertia.js v3 upgrade guide: <https://inertiajs.com/docs/v3/getting-started/upgrade-guide>
- PHP for Windows (Thread Safe builds for Apache): <https://windows.php.net/download/>
- This project:
  - [architecture.md](docs/architecture.md), [folder-map.md](docs/folder-map.md)
  - [department-links.md](docs/department-links.md), [log1-fin.md](docs/log1-fin.md),
    [core1-core2-log2.md](docs/core1-core2-log2.md), [hr3-processes.md](docs/hr3-processes.md)
  - [full-hr-testing-guide.md](docs/full-hr-testing-guide.md), [helpdesk.md](docs/helpdesk.md),
    [lost-and-found.md](docs/lost-and-found.md), [approvals.md](docs/approvals.md),
    [login-security.md](docs/login-security.md)

## UI: main's design on laravel-13

The React pages are being given main's look (colours, sidebar, cards, tables) without changing controllers, routes,
props or permissions. The full guide is [UIux.md](UIux.md). One short note per step:

### Step 0: set up

- `.env` got `APP_NAME` and `VITE_APP_NAME` ("ATIERA Hotel & Restaurant"), so the title no longer says "Laravel".
  `.env` is not committed.
- Main is checked out next to this folder with `git worktree add ../AtieraMain main` (opens at
  `http://localhost/AtieraMain/`) for side-by-side comparison.

### Step 1: colours, font and dark mode

- `resources/views/app.blade.php` links main's `theme.css`, `app.css`, `components.css`, `sidebar.css` and
  `hr-modules.css` after Vite's CSS (one copy of main's design, shared with the Blade pages). The first-paint script
  sets main's switch (`data-theme`, `.dark`, `.theme-light`/`.theme-dark`) and the first-paint background is main's
  `--app-bg`. `@fonts` is gone.
- `resources/css/app.css`: the shadcn `oklch` colours are removed; every Tailwind colour points at main's names
  (`--app-bg`, `--surface`, `--text`, `--muted`, `--border`, `--accent`...). Main's `--muted` is grey text, so shadcn's
  `muted` background uses `--surface-muted`. Font is main's system font. `dark:` follows `[data-theme='dark']`.
- `vite.config.ts`: the Instrument Sans (Bunny Fonts) download is removed.
- `resources/js/hooks/use-appearance.tsx` works like main's `HRTheme`: `localStorage.theme` + `theme` cookie
  (light, dark or system; an old `appearance` choice is copied over once), sets the same classes on `<html>` and
  `<body>`, follows other tabs, and fires `themeChanged` on `window`.
- `HandleAppearance` reads the `theme` cookie (then the old `appearance` one). `theme` is now in the unencrypted
  cookie list in `bootstrap/app.php`; before, the sign-in page's `$request->cookie('theme')` could never read the
  cookie that `theme.js` writes.
- `sonner.tsx` and the auth logo use main's names instead of `--popover`/`--foreground`.
- Checked: `npm run types:check`, `vp check` on the changed files, `npm run build`, `php artisan test` (458 passed,
  123 skipped); the rendered shell has `data-theme="dark"` with a dark cookie and the five CSS files.
- Known until step 2: main's `main { padding }` rule adds to the page's own padding.

### Step 2: sidebar, title row, module tabs and phone bars

- `app/Support/Navigation/Shell.php` (shared as the `shell` prop by `HandleInertiaRequests`): main's sidebar sections
  from `resources/views/layouts/navigation.php` (same labels, icons, active prefixes and permission checks, `.php`
  dropped), the page → heading/module list of every `hr_shell_open()` call on main, the phone shortcuts and the account
  button (role, department, photo). `NavAccess.php` asks the permission questions like main's rbac helpers.
- `app/Support/Navigation/ModuleTabs.php`: main's `hr_module_tabs_config()` (all modules), `hr_module_tabs()`,
  `hr_module_landing()` and `hr_module_active_tab_label()`. It is a class, not `config/module-tabs.php`, because some
  labels and rules are closures, which `config:cache` cannot store. A label is only run when it is a closure (a string
  such as "Report" is callable in PHP because Laravel defines `report()`).
- `resources/js/components/shell/`: `shell.tsx` (main's `.app-page-layout` frame, `main.hr-page`), `sidebar.tsx`,
  `sidebar-search.tsx`, `page-header.tsx`, `module-tabs.tsx`, `account-menu.tsx`, `mobile-bar.tsx`, `bottom-nav.tsx`,
  `sidebar-icon.tsx` (main's exact sidebar SVG paths), `tab-icon.tsx`, and `page-title.tsx` (`<PageTitle>` for a page
  that names its own heading, e.g. one record). `layouts/app-layout.tsx` uses `Shell`, so every page has main's frame.
- Behaviour copied from main's `sidebar.js`: collapse saved in `localStorage.sidebar_state` (and set before the first
  paint in `app.blade.php`), folded sections in `atiera:sidebar-collapsed-sections`, the open page's section unfolds,
  phone menu with overlay, Escape and focus trap, `/` or Ctrl+K focuses search.
- `public/assets/css/header.css`: main's notification panel and theme picker rules, moved unchanged from the inline
  `<style>` in main's `header.php`.
- The starter-kit sidebar (`app-sidebar`, `app-sidebar-header`, `layouts/app/*`, `ui/sidebar` and the pieces only it
  used) is removed; `HeaderSearch` moved into the sidebar; the `sidebarOpen` and empty `navigation` props are gone.
- Checked: types, lint, `php artisan test`, the React page sweep plus `npm run test:react` (212 pages render), and
  screenshots of main and laravel-13 side by side (Shifts page, light, dark, 390 px phone): same frame. Main's second
  header button is keyboard shortcuts; laravel-13 shows Help there (it has no shortcuts window).
- Expected until step 4: pages still print their own heading and padding, and some their own tab row.

### Step 3: shared building blocks

- `components/erp/index.tsx` keeps every prop but prints main's markup: `Panel` → `section.hr-card` + `hr-card-title`,
  `Stat`/`Stats` → `hr-stat` in `hr-grid hr-grid-2/3/4`, `StatusBadge` → `hr-badge-*` (same word lists), `Field` →
  `hr-field`, `Select`/`selectClass` → `hr-input`, `linkClass` → `hr-link`, `Tabs` → `module-nav`, `FlashMessage` and
  `Notice` → `hr-alert-*`, `Details` → `hr-kv`, `Pills` → `hr-pills`/`hr-pill`, `Pager` → main's page numbers, and
  `Page` no longer prints an `<h1>` or padding (its title is only the fallback heading, via `<PageTitle fallback>`).
- `DataTable` prints DataTables 2's own markup (`dt-container`, `dt-search`, `dt-length`, `dt-paging`, sortable
  `th.dt-orderable-*`) around `table.ui-table`, so `components.css` styles it like main; `hooks/use-table-controls.ts`
  does the search, sorting, 10/25/50/100 page size and paging on the rows the page already has (no jQuery). Like main,
  one page hides the size menu and pager, five rows or fewer hide the search, and an empty or "Actions" heading is not
  sortable. A column may pass `sort` when its cell text is not the value to sort on.
- `app.blade.php` links DataTables' stylesheet only (`assets/vendor/datatables`), before main's CSS, for the sort
  arrows and pager.
- `components/ui`: `Button` → `ui-button` + `ui-button-primary/secondary/danger` (`size="icon"` → `ui-icon-button`),
  `Input` → `ui-input`, `Card` → `hr-card`/`hr-card-title`, `Badge` → `hr-badge-*`, `Alert` → `hr-alert-*`, `Dialog`
  keeps Radix (focus trap, Escape) inside main's `ui-modal` / `ui-modal-panel` / `ui-modal-header` / `ui-modal-footer`,
  toasts use the `hr-alert` colours, and field errors use `--danger-text`.
- Checked: types, lint, `php artisan test`, `npm run test:react` (212 pages), and screenshots of LOG1 Suppliers next to
  main's: same cards, pills, table, sort arrows and badges. What is left differs per page (layout, a page's own search
  box or heading): step 4.

### Step 4: page touch-ups (one commit per department)

- A scripted pass over `resources/js/pages` (not `careers/*` or the public `technology` page): the page's own padding
  wrapper (`p-4 md:p-6`, `mx-auto max-w-7xl p-6`, a nested `<main>`) became a plain `div`; a plain-text `<h1>` became
  `<PageTitle … fallback />` (main's "Module | Tab" heading wins; pages main never had keep their own name); raw tables
  got `ui-table` inside `ui-table-scroll`; numbered "how it works" lists use `hr-timeline`.
- Computed headings by hand: a record or year name became an `hr-card-title` section heading, a tab name a fallback
  title, and a purchase request uses main's record pattern (`Purchase Requests | PR-…`). Content headings main also
  had (dashboard greeting, profile name, the printed certificate) stay.
- Side panels follow main per page: where main's view used `hr-split hr-split-form` (form or help panel on top, list
  below) or `hr-split` (two columns), the laravel-13 page's two-column grid now uses the same class.
- Tab rows that repeated main's module tabs were removed (CORE1, CORE2, LOG1, LOG2, FIN, FIN remittances, and the
  claims/leave link rows). Links to pages that are not tabs (leave types, claim expense types, employees with claims)
  stay as `hr-link`. Front Desk's "Voids, discounts and refunds" tab was added to the catalog. Like main, the module
  tabs show no counts.
- Eight HR3 pages (attendance log, exceptions, corrections, absences, rules, office locations, overtime, official
  business) and the migration preview had no layout at all; they now have main's frame.
- The home dashboard uses main's markup and `dashboard.css` (welcome banner, my day, needs your attention, KPIs).
- Checked: types, lint (no new warnings), `php artisan test`, the page sweep plus `npm run test:react` (212 pages), and
  screenshots next to main for Dashboard, Front Desk, POS, Payroll periods, Applicant pipeline, General ledger, Trips,
  Suppliers and the Employee masterlist (light, dark, 390 px phone).
- Still different on some pages (page content, not the design): a few pages build stat tiles with `Card` instead of
  `hr-stat`, keep a short description under the heading, place their own search box differently, or show the table
  export in the header's Export menu instead of main's PDF/Excel buttons above each table.

### Step 5

These notes; the guide is [UIux.md](UIux.md).
