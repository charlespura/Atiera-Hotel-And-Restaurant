# HR3 Feature Inventory

This document summarizes the features implemented in the PHP code inside `AtieraHotelAndRestaurant`, starting from `index.php` and following the actual application flow. Existing feature URLs remain in place; shared implementation files now live in `app/`, `bootstrap/`, `config/`, and `resources/`. See [project architecture](architecture.md) for their responsibilities.

## 1. Entry Flow

### `index.php`
- Main login page for the HR3 system.
- Starts session handling and timezone setup.
- Supports username or email login.
- Uses Google reCAPTCHA on login.
- Tracks failed login attempts in `login_attempts`.
- Locks accounts, usernames, or IPs after repeated failed attempts.
- Supports trusted-device recognition with expiry.
- Sends device verification codes by email for untrusted devices.
- Supports 2FA using Google Authenticator.
- Supports 2FA recovery codes.
- Stores remember-me tokens.
- Logs login activity into `user_logins`.
- Forces email verification before full access.
- Can resend verification email.
- Redirects successful login to `timesheet/dashboard.php`.

### `logout.php`
- Ends the session.
- Clears remember-me tokens.
- Updates active login log records with logout time.
- Signs out only on a POST with the form token; opening the link asks "Sign out?" first.

## 2. Persistent Workspace And PHP Pages

### `app-shell.php`
- Preserves old shell bookmarks with an HTTP 302 redirect to the native module URL.
- Resolves existing UI pages through an explicit allowlist in `app/Support/navigation.php`.
- Blocks external URLs, traversal, header injection, non-PHP files, and API or mutation-only endpoints.
- Preserves module filters and anchors while removing obsolete `embed` parameters.
- Defaults invalid bookmarks to `timesheet/dashboard.php`.
- Sends clock-in bookmarks directly to the standalone clock-in page.
- Rejects legacy POST requests with HTTP 405 so submitted data is never silently discarded.
- Does not render an iframe or an additional document.

### `resources/views/layouts/sidebar.php` and `navigation.php`
- Uses `bootstrap/app.php` for authenticated access and inactivity timeout checks before page output.
- Renders shared navigation on the initial PHP document and keeps it in place during eligible content navigation.
- Links use existing PHP URLs; Back/Forward update page content and restore scroll position, while Reload opens the current URL normally.
- Keeps the sidebar collapse state, global search and chatbot instance during content swaps; native document loads restore saved preferences.
- Provides desktop sidebar and mobile bottom navigation.
- Owns the single Light/Dark mode control for authenticated pages.
- Routes users to:
  - Employee
  - Dashboard
  - Time and Attendance
  - Shift and Schedule
  - Timesheet
  - Leave Management
  - Claims and Reimbursement

### `assets/js/navigation.js`, `page-runtime.js` and `app/Support/page_response.php`
- Loads same-origin allowlisted UI GET destinations and filter forms without an iframe.
- Replaces the content column, page dialogs and styles while preserving the shared navigation/search/chatbot region.
- Updates the URL, document title, active navigation, heading focus and loading announcement.
- Initializes page scripts in order inside a disposable scope, including existing inline handlers and DOM-ready callbacks.
- Cleans up page listeners, timers, requests, observers, registered plugins and tracked media/resources when leaving.
- Retains native navigation for POST forms, uploads, destructive actions, downloads, token/authentication and standalone flows.
- Falls back to normal navigation when a response cannot be displayed as workspace content.

### `resources/views/layouts/header.php`
- Shows current user profile summary in the header.
- Displays department, role, profile image, clock, fullscreen toggle, and notification UI.
- Account and notification menus close on outside click or Escape, with keyboard focus restored to the trigger.
- Loads keyboard shortcuts support.

## 3. Dashboard

### `timesheet/dashboard.php`
- Central HR dashboard.
- Role-aware summary for Admin, Manager, and Employee views.
- Displays employee counts, status counts, claim counts, leave counts, attendance counts, and anomaly counts.
- Shows attendance trend charts.
- Shows claims trend data.
- Filters data by manager department where applicable.

### `timesheet/dashboard2.php`, `timesheet/employee_dashboard.php`
- Older dashboard addresses kept for bookmarks: both send people to `timesheet/dashboard.php`.

## 4. Employee Management

### Main files
- `employee/employee.php`
- `employee/addemployee.php`
- `employee/updateEmployee.php`
- `employee/deleteEmployee.php`
- `employee/viewPersonalDetails.php`
- `employee/departmentType.php`
- `employee/positionType.php`

### Features
- Employee master list with search and filtering.
- Department-based access restrictions for managers.
- Add employee records.
- Update employee records.
- Delete employee records.
- View employee personal details.
- Manage department types.
- Manage position types.
- New hires come from HR1 *Hire* in this system (the external HR1 importers and their sync button were removed on 2026-11-27).

## 5. Time And Attendance

### Main files
- `timeAndattendance/time.php`
- `timeAndattendance/exceptions.php` (attendance exceptions; `timeAnomaly.php` and `anomaly_checker.php` redirect to it)
- `timeAndattendance/corrections.php` (attendance corrections filed by the employee, approved by the manager)
- `timeAndattendance/absenceManagement.php`
- `timeAndattendance/rules.php` (HR3 attendance rules)
- `timeAndattendance/employeeAttendanceReport.php`
- `timeAndattendance/attendance_report_pdf.php`
- `timeAndattendance/cronjobAbsence.php`, `tools/cron/attendance_exceptions.php` (nightly check)
- `timeCheck/clockinPython.php` (the kiosk: local Python face service; `clockin.php` and `clock.php` redirect to it)
- `timeCheck/verifyPython.php`
- `timeCheck/geoLocation.php`
- `timeCheck/setOfficeLocation.php` (office locations, registered kiosk devices, office network)
- `include/hr3File.php` (private HR3 files after a permission check)

### Features
- Attendance log viewing.
- Schedule-aware attendance lookup.
- Hours-worked formatting and summaries.
- AI-like attendance insight analysis in `time.php`.
- Attendance exceptions compared with the schedule (missing clock-out, left early, overtime not approved, worked on
  leave, weak face match, absences, late and absence patterns), each routed to the person who acts first, with
  Open / Explained / Resolved / Dismissed and My approvals ([HR3 processes](hr3-processes.md)).
- Attendance corrections (Certificate of Attendance): the employee files, the manager approves, the timesheet follows.
- Absence management (the same decisions as the Exceptions inbox).
- Employee attendance reporting.
- Export attendance reports to PDF; the Exceptions and Corrections tables export to PDF and Excel.
- Face-recognition clock-in kiosk (the face match of each clock-in is saved for review).
- Geolocation / allowed-location enforcement for clocking.
- Office location setup for allowed clock-in areas.
- Background absence and exception checking via cron scripts.
- (The CCTV link was removed on 2026-11-30: it pointed outside this system.)

## 6. Shift And Schedule Management

### Main files
- `shift/assignShift.php`
- `shift/viewShift.php`
- `shift/noShift.php`
- `shift/reqShift.php`
- `shift/shiftAutoBalance.php`
- `shift/addShift.php`
- `shift/reqType.php`
- `shift/statusType.php`
- `shift/holiday.php`
- `shift/download_calendar.php` (My schedule as a calendar file: published weeks only, as on the page)
- `shift/calendar_feed.php` (the private calendar link for Google Calendar and phones, no sign-in: a random secret per employee, published weeks only, reset on My schedule; `app/Support/hr3/calendar.php`)
- `shift/pdfreport.php` (shift report of one position's week, for schedule managers; print or PDF)
- `shift/exportpdf.php` (that report as a PDF)
- `shift/discord_callback.php` (Connect with Discord: links the signed-in employee, `app/Support/hr3/discord.php`)

### Features
- Assign shifts by employee, department, role, and week.
- Manager department filtering for schedule actions.
- View employee schedules with filters.
- Track employees with no assigned shifts.
- Employee shift request submission.
- Admin/manager request approval and rejection.
- Request deletion and bulk deletion.
- Request types configuration.
- Request status configuration.
- Shift template/type creation.
- Holiday configuration.
- Schedule note saving.
- Calendar event loading.
- Calendar download/export.
- PDF schedule export/reporting.
- Shift auto-balancing across employees.
- Discord DM notifications during shift balancing.
- Discord OAuth connection callback for employees.

## 7. Timesheet Management

### Main files
- `timesheet/timesheet.php`
- `timesheet/timesheetReport.php`
- `timesheet/timesheet15day.php`
- `timesheet/manageAllowedLocation.php`

### Features
- View all timesheets with filtering.
- Timesheet generation from attendance and schedule data.
- Individual timesheet approval and rejection.
- Bulk timesheet approval and rejection.
- Remarks on approval/rejection actions.
- 15-day period timesheet view.
- Timesheet report generation by employee and date range.
- PDF/HTML/Excel export support inside report generation logic.
- Password-protected report generation using saved report passwords.
- Detailed timesheet modal/detail fetch.
- Sync support between local and online timesheet sources.
- Allowed-location management page exists for timesheet/location-related control.

## 8. Leave Management

### Main files
- `leave/assignLeave.php`
- `leave/leave.php`
- `leave/leaveBalance.php`
- `leave/employeeLeaveBalance.php`
- `leave/leaveType.php`
- `leave/get_leave_balance.php`

### Features
- Assign leave on behalf of employees.
- Employee leave request submission.
- Leave request approval, rejection, and cancellation.
- Leave request deletion.
- Leave-type configuration.
- Gender-aware leave-type filtering.
- Leave balance assignment.
- Leave balance editing and deletion.
- View employee leave balances.
- View personal leave balances.
- Attachment upload for leave requests.
- Remaining-balance validation before submission.
- Upcoming leave counters and summary cards.

## 9. Claims And Reimbursement

### Main files
- `claims/viewAssignClaim.php`
- `claims/claims.php`
- `claims/claimsView.php`
- `claims/claimsSummary.php`
- `claims/employee_claims_list.php`
- `claims/employee_claims_detail.php`
- `claims/eventType.php`
- `claims/expensesType.php`
- `app/Support/hr3/claims.php` (the claim rules) and `app/Support/hr3/claims_lock.php` (the password / NFC check and hidden amounts)

### Features
- Employee claims list and detail views.
- Create claim drafts.
- Submit claims.
- Cancel claims.
- Approve claims.
- Reject claims.
- Add claim expense lines.
- Add claim attachments.
- Event-type configuration.
- Expense-type configuration.
- Claims budget summary page.
- Department budget summary read, create, update, and delete in `claimsSummary.php` (JSON), behind the same claims lock as the Budget summary page: password or NFC check in the last five minutes and *Show amounts*.
- Claim filters (name, reference, department, event, status, dates, amount, age, currency) on Claims to review.
- Extra security for viewing amounts:
  - password verification
  - NFC verification
  - hide/show all amounts (showing asks for the password again)

## 10. User Management And Account Security

### Main files
- `user/userProfile.php`
- `user/userLog.php`
- `user/createUser.php`
- `user/roleType.php`
- `user/changePassword.php`
- `user/forgotPassword.php`
- `user/resetPassword.php`
- `user/verify-email.php`
- `user/quick_signin.php`
- `user/generate_quick_code.php`
- `user/pdfReportPassword.php`
- `user/setting.php`
- `user/profile.php`
- `user/privacyPolicy.php`
- `user/terms.php`
- `user/check_code_status.php`
- `user/quick_login_redirect.php`

### Features
- User profile management.
- User login activity logs.
- Create user accounts linked to employees.
- Assign roles to users.
- Capture or upload reference/profile image during user creation.
- Face token support during account creation.
- Email verification flow.
- Forgot-password flow with reset token email.
- Password reset page.
- Change-password page for logged-in users.
- Quick sign-in code generation.
- Quick sign-in approval page.
- PDF report password management.
- Terms and privacy pages.
- Code status checking for quick login workflows.

### `user/setting.php`
- Google Authenticator 2FA enable/disable.
- QR-code setup for 2FA.
- Recovery code generation and storage.
- Discord account connect/disconnect controls.
- Bot invite and OAuth setup links.

## 11. Notification, Settings, And Monitoring

### Main files
- `settings/notificationManagement.php`
- `settings/notificationPreferences.php`
- `settings/viewNotification.php`
- `settings/emailNotification.php`
- `settings/email_dashboard.php`
- `settings/discord_management_notification.php`
- `settings/send_discord_notification.php`
- `tools/cron/email_notifications.php`
- `tools/cron/discord_notifications.php`
- `tools/cron/notification_reminders.php`
- `settings/process_discord_notifications_cron.php` (admins only from the web)
- `settings/system_health.php`
- `settings/module_name.php`

### Features
- Admin notification management table, filtered by type, department, alerts, read state and date.
- Alerts on/off per department, company-wide.
- Enable/disable individual notifications.
- Personal notification preferences: Bell, Email and Discord for everything and per department. Work waiting for the person always shows in the bell.
- Bell with the real unread count; it pauses while the tab is in the background.
- Notification inbox view: 50 at a time with "Load more", grouped by day, filtered by department or unread.
- Old notifications deleted by the morning job (read after 180 days, unread after a year).
- Mark single notification as read.
- Mark all notifications as read.
- Email notification processing and logging.
- Email notification diagnostics and stats.
- Discord notification sending, test sending, and logging.
- System health dashboard:
  - disk usage
  - PHP memory usage
  - main DB status
  - employee DB status
  - module heartbeat status
  - API heartbeat status
  - mobile API heartbeat status
  - alerts
  - DB backup actions
- Module heartbeat listing and cleanup.
- Cloud sync settings page exists.

## 12. Search, Help, Chatbot, And Utilities

### Main files
- `resources/views/partials/global-search.php`
- `include/search.php`
- `include/search_index.php`
- `include/systemHelp.php`
- `chatbot.php` (public adapter for `resources/views/components/chatbot.php`)
- `api/chatbot.php` (chat widget endpoint; adapter for `app/Http/Controllers/Chat/AssistantController.php`)
- `api/chatbotApi.php` (older chatbot route; forwards `action=chatbot` and `confirm_hr_action` to the same controller. Its mobile API actions were removed on 2026-11-29)
- `get_chat_history.php` (adapter for `app/Http/Controllers/Chat/GetHistoryController.php`)
- `save_chat_history.php` (adapter for `app/Http/Controllers/Chat/SaveHistoryController.php`)
- `include/getNotifications.php`
- `include/markAsRead.php`
- `include/markAllAsRead.php`
- `resources/views/partials/assets.php`
- `include/updateFullscreenPref.php`
- `config/keyboard-shortcuts.php`
- `resources/views/partials/keyboard-shortcuts.php`
- `resources/views/partials/google-translate.php`
- `include/downloadApp.php`
- `resources/views/partials/cookie-notice.php`
- `include/nfc.php`
- `include/check_nfc_status.php`
- `include/verify_device.php`
- `include/generate_report.php`

### Features
- Global search UI in sidebar.
- Search API returning JSON results.
- System help/manual page.
- Shared chatbot UI persists beside the workspace content during partial navigation.
- Chat history save/load.
- Open chatbot conversation and settings remain in place during content swaps; native document loads initialize a new instance and reload stored history.
- Chatbot API can answer or act on:
  - shift info
  - leave info
  - timesheet info
  - claims info
  - attendance info
  - attendance exception info
  - holiday info
  - profile info
  - employee and admin summary questions
  - leave actions
- Notification dropdown in the header.
- Saved theme restoration across PHP page navigation and synchronization across tabs.
- Fullscreen can stay active during same-document content swaps; entering it requires a user gesture, and native document loads follow browser fullscreen behavior.
- Keyboard shortcuts modal/helper.
- Google Translate helper file exists.
- Download-app helper file exists.
- Cookie notice component exists.
- NFC helper/status support.
- Trusted browsers, sessions, passkeys and sign-in alerts: see [sign-in security](login-security.md).
- System report generation with PDF/Excel/CSV output paths in `include/generate_report.php`.

## 13. Mobile APIs

Removed on 2026-11-29: the mobile app is no longer built or used, and its endpoints (`mobileAppApi/`) accepted a bare user ID and had a second password login without the web sign-in's protections. Staff use the web app on phones; see [sign-in security](login-security.md) for passkeys and QR sign-in.

## 14. Public/Integration APIs (removed)

On 2026-11-27 the integration APIs for other teams were removed, because every ATIERA department is now built in this one system and they connect through the shared database (see [LOG1 and FIN](log1-fin.md)): `employeesApi`, `timesheetApi`, `scheduleApi`, `scheduleManagerApi`, `leaveApi`, `leaveReqApi`, `leaveApihr2`, `hr4ApiLeave`, `claimsApi`, `claimsApprove`, `core1ApiShift`, `core2ApiShift`, `TimeandAttendance` and `timetable`. The attendance anomaly checker reads the database directly. Kept: the chatbot endpoints (`api/chatbot.php`, `api/chatbotApi.php`). The mobile app APIs (`mobileAppApi/`) were removed on 2026-11-29. On 2026-11-30 the unused outside connections of HR3 were removed too: the Face++ kiosk (`timeCheck/verify.php`), the timesheet cloud sync (`api/timesheetApiOnline.php`, `timesheet/timesheet_sync_api.php`, `timesheet/timesheetSync.php`, `timesheet/timesheetSyncOnline.php`, `syncOnlineToLocal/`, Settings → Sync To Cloud) and the Discord bot commands (`api/discord/`); Discord notifications stay ([HR3 processes](hr3-processes.md)).

## 15. ADM Administrative Department

The Super Admin department gateway (`HRSuperadmin/`) and the HR3 SSO receiver (`hr3/sso-login.php`) were removed on 2026-11-21: they were not used, and their open registration page and MD5 passwords were a security risk. Staff sign in through the normal login page.

### Main files
- `administrative/facilities.php`
- `administrative/records.php`
- `administrative/legal.php`
- `administrative/visitors.php`

### Features
- Facilities reservation: rooms, halls, equipment and vehicles; clash and capacity checks; approval by the Administrative office.
- Documents and records: access levels (All staff, Department, Restricted), versions, retention period and disposal, audited downloads.
- Legal management: contracts, permits and licenses, cases; expiry and deadline warnings; notes; links to stored documents.
- Visitor management: pre-registration by the host, front-desk check-in/out with badge and ID type, host notification, visitor log; applicants with an on-site interview are pre-registered by HR1.

## 15b. LOG1 Logistics 1 and FIN Financials

Suppliers, purchase requests with a budget check, quotations and purchase orders, receiving, storerooms and issue slips, assets and work orders, logistics documents; payables and payments (including HR4 payroll, HR3 claims and final pay), receivables, general ledger, budgets and financial reports. Details: [log1-fin.md](log1-fin.md).

## 16. Sync And Sample Utilities

There is no sync any more: the timesheet cloud sync (`syncOnlineToLocal/`, `api/timesheetApiOnline.php` and the
`timesheet/*Sync*` files) was not used and was removed on 2026-11-30. One system, one database.

The `sampleSync/` todo experiments, `api/fullApi.php` (whole tables without login) and `api/leavereqSample.php` (unchecked upload) were removed on 2026-11-21 as security risks; see [security audit](security-audit.md).

## 17. Cross-Cutting Technical Features

- Role-aware access across Admin, Manager, Employee, and Super Admin flows.
- Manager department scoping in multiple modules.
- Separate employee DB and main DB usage.
- Heartbeat tracking for modules and APIs.
- Responsive layout with mobile navigation.
- Persistent-sidebar navigation with existing PHP URLs, browser history, disposable page scripts and native fallback.
- Theme synchronization through `assets/js/theme.js` and the shared asset manifest.
- Application support code under `app/Support/` and connection configuration under `config/database/`.
- Shared views under `resources/views/`; source CSS under `resources/css/` and browser assets under `assets/`.
- One database (`atiera_db`, [database.md](database.md)) with its schema snapshot at `database/schema/atiera_db.sql`; runtime caches and exports under `storage/`.
- Notification system with in-app, email, and Discord delivery paths.
- Report export support across multiple modules.
- File upload support for leave and claims attachments.
- Session timeout protection.
- Trusted-device and 2FA security model.

## 18. Main User Journey Summary

1. User enters through `index.php`.
2. Login is validated with reCAPTCHA, lockout checks, email verification, device verification, and optional 2FA.
3. Successful login lands on the dashboard.
4. The initial module page includes the shared `resources/views/layouts/sidebar.php` navigation; old `app-shell.php` bookmarks redirect to that page.
5. Eligible Employee, Attendance, Shift, Timesheet, Leave, Claims, User and Settings navigation replaces page content while keeping the sidebar, search and chatbot. Submissions and other excluded destinations use native navigation.
6. Notifications, chatbot, search, and reporting are available globally.
