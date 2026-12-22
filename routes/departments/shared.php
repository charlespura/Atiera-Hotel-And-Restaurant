<?php

use App\Http\Controllers\Shared\Announcements\BoardController;
use App\Http\Controllers\Shared\Approvals\InboxController;
use App\Http\Controllers\Shared\ChatbotController;
use App\Http\Controllers\Shared\DashboardController;
use App\Http\Controllers\Shared\Employee\AddemployeeController;
use App\Http\Controllers\Shared\Employee\ContractTypeController;
use App\Http\Controllers\Shared\Employee\DepartmentTypeController;
use App\Http\Controllers\Shared\Employee\EmployeeController;
use App\Http\Controllers\Shared\Employee\GovernmentIdsController;
use App\Http\Controllers\Shared\Employee\JobHistoryController;
use App\Http\Controllers\Shared\Employee\PositionTypeController;
use App\Http\Controllers\Shared\Employee\ViewPersonalDetailsController;
use App\Http\Controllers\Shared\Executive\DashboardController as ExecutiveDashboardController;
use App\Http\Controllers\Shared\Executive\LiveOfficeController;
use App\Http\Controllers\Shared\Exports\ExportDownloadController;
use App\Http\Controllers\Shared\HeaderController;
use App\Http\Controllers\Shared\HelpController;
use App\Http\Controllers\Shared\Helpdesk\HelpdeskController;
use App\Http\Controllers\Shared\Helpdesk\SignInHelpController;
use App\Http\Controllers\Shared\Rbac\AuditTrailController;
use App\Http\Controllers\Shared\Rbac\RbacController;
use App\Http\Controllers\Shared\Settings\ApprovalRulesController;
use App\Http\Controllers\Shared\Settings\ChatbotReviewController;
use App\Http\Controllers\Shared\Settings\ConfigurableTypesController;
use App\Http\Controllers\Shared\Settings\DiscordConsoleController;
use App\Http\Controllers\Shared\Settings\EmailDashboardController;
use App\Http\Controllers\Shared\Settings\EmailSettingsController;
use App\Http\Controllers\Shared\Settings\NotificationManagementController;
use App\Http\Controllers\Shared\Settings\NotificationPreferencesController;
use App\Http\Controllers\Shared\Settings\NotificationsController;
use App\Http\Controllers\Shared\Settings\SecurityAlertsController;
use App\Http\Controllers\Shared\Settings\SessionTimeoutController;
use App\Http\Controllers\Shared\Settings\SystemController;
use App\Http\Controllers\Shared\User\ChangePasswordController;
use App\Http\Controllers\Shared\User\CreateUserController;
use App\Http\Controllers\Shared\User\ExportProtectionController;
use App\Http\Controllers\Shared\User\PrivacyController;
use App\Http\Controllers\Shared\User\ProfileController;
use App\Http\Controllers\Shared\User\SettingController;
use App\Http\Controllers\Shared\User\UserLogController;
use App\Http\Controllers\Shared\User\UserProfileController;
use App\Shared\Navigation\Shell;
use App\Shared\Settings\ConfigurableTypeService;
use Illuminate\Support\Facades\Route;

// Shared pages (employee, RBAC, approvals, announcements, helpdesk, executive, settings, user). Each page keeps its
// .php address as a 308 redirect for old links; forms already open on a legacy page still post there.

// The home dashboard is available to every signed-in user. Each section checks its permissions.
Route::get(Shell::DASHBOARD, [DashboardController::class, 'index'])
    ->middleware(['auth', 'session.checks'])->name('shared.dashboard');

Route::middleware(['auth', 'session.checks', 'permission:employee.edit'])
    ->match(['get', 'post'], '/shared/employee/contract-type', [ContractTypeController::class, 'index'])
    ->name('shared.employee.contract-type');
Route::get('/shared/employee/contract-type.php', [ContractTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.contract-type.legacy');

// Company-wide employee editors only (legacy page access: employee.edit at scope all).
Route::middleware(['auth', 'session.checks', 'permission:employee.edit'])
    ->match(['get', 'post'], '/shared/employee/department-type', [DepartmentTypeController::class, 'index'])
    ->name('shared.employee.department-type');
Route::get('/shared/employee/department-type.php', [DepartmentTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.department-type.legacy');

// Company-wide employee editors only (legacy page access: employee.edit at scope all).
Route::middleware(['auth', 'session.checks', 'permission:employee.edit'])
    ->match(['get', 'post'], '/shared/employee/position-type', [PositionTypeController::class, 'index'])
    ->name('shared.employee.position-type');
Route::get('/shared/employee/position-type.php', [PositionTypeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.position-type.legacy');

Route::middleware(['auth', 'session.checks', 'permission:employee.view'])
    ->match(['get', 'post'], '/shared/employee/job-history', [JobHistoryController::class, 'index'])
    ->name('shared.employee.job-history');
Route::get('/shared/employee/job-history.php', [JobHistoryController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.job-history.legacy');

Route::middleware(['auth', 'session.checks', 'permission:employee.sensitive.view'])
    ->match(['get', 'post'], '/shared/employee/government-ids', [GovernmentIdsController::class, 'index'])
    ->name('shared.employee.government-ids');
Route::get('/shared/employee/government-ids.php', [GovernmentIdsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.government-ids.legacy');

Route::middleware(['auth', 'session.checks', 'permission:employee.view'])
    ->get('/shared/employee/employee', [EmployeeController::class, 'index'])->name('shared.employee.employee');
Route::post('/shared/employee/delete-employee', [EmployeeController::class, 'delete'])
    ->middleware(['auth', 'session.checks', 'permission:employee.edit'])->name('shared.employee.delete');
Route::get('/shared/employee/employee.php', [EmployeeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.employee.legacy');

Route::middleware(['auth', 'session.checks', 'permission:employee.view'])
    ->match(['get', 'post'], '/shared/employee/view-personal-details', [ViewPersonalDetailsController::class, 'index'])
    ->name('shared.employee.details');
Route::get('/shared/employee/view-personal-details.php', [ViewPersonalDetailsController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.details.legacy');

Route::middleware(['auth', 'session.checks', 'permission:employee.edit'])
    ->match(['get', 'post'], '/shared/employee/addemployee', [AddemployeeController::class, 'index'])
    ->name('shared.employee.add');
Route::get('/shared/employee/addemployee.php', [AddemployeeController::class, 'legacy'])
    ->middleware(['auth', 'session.checks'])->name('shared.employee.add.legacy');

// Helpdesk: each page checks its own permission (requesters, department handlers, helpdesk admins).
Route::middleware(['auth', 'session.checks'])->prefix('shared/helpdesk')->name('shared.helpdesk.')->controller(HelpdeskController::class)->group(function (): void {
    Route::match(['get', 'post'], '/new', 'create')->name('new');
    Route::get('/my-tickets', 'myTickets')->name('my-tickets');
    Route::get('/queue', 'queue')->name('queue');
    Route::match(['get', 'post'], '/ticket', 'ticket')->name('ticket');
    Route::match(['get', 'post'], '/admin', 'admin')->name('admin');
    Route::get('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/{page}.php', 'legacy')->whereIn('page', ['new', 'my-tickets', 'queue', 'ticket', 'admin', 'dashboard'])->name('legacy');
});

// Help requests from the sign-in page: anyone may send one (rate limited), helpdesk admins work them.
Route::post('/sign-in-help', [SignInHelpController::class, 'store'])->name('sign-in-help.send');
Route::middleware(['auth', 'session.checks', 'permission:helpdesk.admin'])->group(function (): void {
    Route::get('/shared/helpdesk/sign-in-requests', [SignInHelpController::class, 'index'])->name('shared.helpdesk.sign-in-requests');
    Route::post('/shared/helpdesk/sign-in-requests', [SignInHelpController::class, 'resolve'])->name('shared.helpdesk.sign-in-requests.resolve');
});

Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/approvals/inbox', [InboxController::class, 'index'])->name('shared.approvals.inbox');
Route::get('/shared/approvals/inbox.php', [InboxController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.approvals.inbox.legacy');

Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/announcements/board', [BoardController::class, 'index'])->name('shared.announcements.board');
Route::get('/shared/announcements/board.php', [BoardController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.announcements.board.legacy');

// Settings
Route::middleware(['auth', 'session.checks', 'permission:system.settings.manage'])->group(function (): void {
    Route::get('/shared/settings/approval-rules', [ApprovalRulesController::class, 'index'])->name('shared.settings.approval-rules');
    Route::post('/shared/settings/approval-rules', [ApprovalRulesController::class, 'save'])
        ->middleware('step-up:change payment and manager approval limits')->name('shared.settings.approval-rules.save');
    Route::get('/shared/settings/session-timeout', [SessionTimeoutController::class, 'index'])->name('shared.settings.session-timeout');
    Route::post('/shared/settings/session-timeout', [SessionTimeoutController::class, 'save'])
        ->middleware('step-up:change the session timeout')->name('shared.settings.session-timeout.save');
});
Route::get('/shared/settings/session-timeout.php', [SessionTimeoutController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.settings.session-timeout.legacy');
Route::get('/shared/settings/approval-rules.php', [ApprovalRulesController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.settings.approval-rules.legacy');
Route::middleware(['auth', 'session.checks', 'permission:security.alerts.receive'])
    ->match(['get', 'post'], '/shared/settings/security-alerts', [SecurityAlertsController::class, 'index'])->name('shared.settings.security-alerts');
Route::get('/shared/settings/security-alerts.php', [SecurityAlertsController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.settings.security-alerts.legacy');
Route::get('/shared/settings/email-dashboard', [EmailDashboardController::class, 'index'])->middleware(['auth', 'session.checks'])->name('shared.settings.email-dashboard');
Route::get('/shared/settings/email-dashboard.php', [EmailDashboardController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.settings.email-dashboard.legacy');
Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/settings/notification-preferences', [NotificationPreferencesController::class, 'index'])
    ->name('shared.settings.notification-preferences');
Route::get('/shared/settings/notification-preferences.php', [NotificationPreferencesController::class, 'legacy'])->middleware(['auth', 'session.checks'])
    ->name('shared.settings.notification-preferences.legacy');

// Roles & permissions: role.assign or rbac.manage to view; each action checks the rest.
Route::middleware(['auth', 'session.checks', 'permission:role.assign,rbac.manage'])->prefix('shared/rbac')->name('shared.rbac.')->controller(RbacController::class)->group(function (): void {
    Route::match(['get', 'post'], '/roles', 'roles')->name('roles');
    Route::match(['get', 'post'], '/matrix', 'matrix')->name('matrix');
    Route::match(['get', 'post'], '/assignments', 'assignments')->name('assignments');
});
Route::get('/shared/rbac/{page}.php', [RbacController::class, 'legacy'])->whereIn('page', ['roles', 'matrix', 'assignments'])
    ->middleware(['auth', 'session.checks'])->name('shared.rbac.legacy');
Route::get('/shared/user/role-type.php', [RbacController::class, 'roleTypes'])->middleware(['auth', 'session.checks'])->name('shared.user.role-type.legacy');
Route::get('/shared/user/role-type', [RbacController::class, 'roleTypes'])->middleware(['auth', 'session.checks'])->name('shared.user.role-type');
Route::get('/shared/rbac/audit-trail', [AuditTrailController::class, 'index'])->middleware(['auth', 'session.checks', 'permission:audit.view'])->name('shared.rbac.audit-trail');
Route::get('/shared/rbac/audit-trail.php', [AuditTrailController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.rbac.audit-trail.legacy');

// Protected exports: the "Export ready" page's download link, at the legacy address the old pages also print.
Route::get('/include/export-download.php', ExportDownloadController::class)->middleware(['auth', 'session.checks'])->name('shared.exports.download');
Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/user/pdf-report-password', [ExportProtectionController::class, 'index'])
    ->name('shared.user.pdf-report-password');
Route::get('/shared/user/pdf-report-password.php', [ExportProtectionController::class, 'legacy'])->middleware(['auth', 'session.checks'])
    ->name('shared.user.pdf-report-password.legacy');

// Change password: anyone signed in, also while a one-time password from HR still has to be replaced.
Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/user/change-password', [ChangePasswordController::class, 'index'])
    ->name('shared.user.change-password');
Route::get('/shared/user/change-password.php', [ChangePasswordController::class, 'legacy'])->middleware(['auth', 'session.checks'])
    ->name('shared.user.change-password.legacy');

// User log (login logs): admins and managers (the legacy page-access rule, checked in the controller).
Route::get('/shared/user/user-log', [UserLogController::class, 'index'])->middleware(['auth', 'session.checks'])->name('shared.user.user-log');
Route::get('/shared/user/user-log.php', [UserLogController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.user.user-log.legacy');

// My settings: anyone signed in (Sign-in & security link, shared ATIERAbot answers, Discord).
Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/user/setting', [SettingController::class, 'index'])->name('shared.user.setting');
Route::get('/shared/user/setting/discord-connect', [SettingController::class, 'discordConnect'])->middleware(['auth', 'session.checks'])->name('shared.user.setting.discord-connect');
Route::get('/shared/user/setting.php', [SettingController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.user.setting.legacy');

// My profile: anyone signed in (edit own details, request a change, see what HR keeps).
Route::middleware(['auth', 'session.checks'])->match(['get', 'post'], '/shared/user/profile', [ProfileController::class, 'index'])->name('shared.user.profile');
Route::get('/shared/user/profile/download', [ProfileController::class, 'download'])->middleware(['auth', 'session.checks', 'throttle:10,1'])->name('shared.user.profile.download');
Route::get('/shared/user/profile.php', [ProfileController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.user.profile.legacy');

// Data privacy: anyone signed in, for their own answers (HR data notice, face recognition).
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::get('/shared/user/privacy', [PrivacyController::class, 'index'])->name('shared.user.privacy');
    Route::post('/shared/user/privacy', [PrivacyController::class, 'store'])->middleware('throttle:30,1')->name('shared.user.privacy.store');
});

// User accounts: admins and managers view (checked in the controller); company-wide user.manage acts.
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::get('/shared/user/user-profile', [UserProfileController::class, 'index'])->name('shared.user.user-profile');
    Route::post('/shared/user/user-profile', [UserProfileController::class, 'act'])->name('shared.user.user-profile.act');
    Route::get('/shared/user/user-profile.php', [UserProfileController::class, 'legacy'])->name('shared.user.user-profile.legacy');
});

// Create account: user.invite (own department) or company-wide user.invite / user.manage, checked in the controller.
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::get('/shared/user/create-user', [CreateUserController::class, 'index'])->name('shared.user.create-user');
    Route::post('/shared/user/create-user', [CreateUserController::class, 'store'])->name('shared.user.create-user.store');
    Route::get('/shared/user/create-user.php', [CreateUserController::class, 'legacy'])->name('shared.user.create-user.legacy');
});

// Settings > Dropdown types: each group's permission, checked in the controller.
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    foreach (ConfigurableTypeService::GROUPS as $group => $spec) {
        Route::match(['get', 'post'], $spec['path'], [ConfigurableTypesController::class, 'index'])
            ->defaults('typeGroup', $group)->name('shared.settings.types.'.$group);
    }
    Route::match(['get', 'post'], '/shared/settings/configurable-types', [ConfigurableTypesController::class, 'index'])->name('shared.settings.configurable-types');
    Route::get('/shared/settings/configurable-types.php', [ConfigurableTypesController::class, 'legacy'])->name('shared.settings.configurable-types.legacy');
});

// Settings > Notification management: company-wide user.manage, checked in the controller.
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::match(['get', 'post'], '/shared/settings/notification-management', [NotificationManagementController::class, 'index'])->name('shared.settings.notification-management');
    Route::get('/shared/settings/notification-management.php', [NotificationManagementController::class, 'legacy'])->name('shared.settings.notification-management.legacy');
});

// Notifications page and the bell (anyone signed in). Marking read replaces include/mark-as-read.php and
// mark-all-as-read.php.
Route::middleware(['auth', 'session.checks'])->controller(NotificationsController::class)->group(function (): void {
    Route::get('/shared/settings/view-notification', 'index')->name('shared.settings.view-notification');
    Route::get('/shared/settings/view-notification.php', 'legacy')->name('shared.settings.view-notification.legacy');
    Route::get('/include/get-notifications.php', 'feed')->name('shared.notifications.feed');
    Route::get('/include/open-notification.php', 'open')->name('shared.notifications.open');
    Route::post('/shared/notifications/read', 'read')->name('shared.notifications.read');
    Route::post('/shared/notifications/read-all', 'readAll')->name('shared.notifications.read-all');
});

// Settings > ATIERAbot review: chatbot.review.
Route::middleware(['auth', 'session.checks', 'permission:chatbot.review'])->group(function (): void {
    Route::get('/shared/settings/chatbot-review', [ChatbotReviewController::class, 'index'])->name('shared.settings.chatbot-review');
    Route::post('/shared/settings/chatbot-review', [ChatbotReviewController::class, 'save'])->name('shared.settings.chatbot-review.save');
});
Route::get('/shared/settings/chatbot-review.php', [ChatbotReviewController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.settings.chatbot-review.legacy');

// Owner / GM dashboard: executive.dashboard.view.
Route::get('/shared/executive/dashboard', [ExecutiveDashboardController::class, 'index'])->middleware(['auth', 'session.checks', 'permission:executive.dashboard.view'])
    ->name('shared.executive.dashboard');
Route::get('/shared/executive/dashboard.php', [ExecutiveDashboardController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.executive.dashboard.legacy');

// Live Office: executive.dashboard.view. The feed is polled every few seconds and does not count as activity.
Route::middleware(['auth', 'session.checks', 'permission:executive.dashboard.view'])->group(function (): void {
    Route::get('/shared/executive/live-office', [LiveOfficeController::class, 'index'])->name('shared.executive.live-office');
    Route::get('/shared/executive/live-office/feed', [LiveOfficeController::class, 'feed'])->name('shared.executive.live-office.feed');
    Route::get('/shared/executive/live-office-feed.php', [LiveOfficeController::class, 'feed'])->name('shared.executive.live-office.feed.legacy');
});
Route::get('/shared/executive/live-office.php', [LiveOfficeController::class, 'legacy'])->middleware(['auth', 'session.checks'])->name('shared.executive.live-office.legacy');

// System status and Monitoring & Maintenance: company-wide user.manage, checked in the controller.
Route::middleware(['auth', 'session.checks'])->controller(SystemController::class)->group(function (): void {
    Route::get('/shared/settings/system-status', 'status')->name('shared.settings.system-status');
    Route::get('/shared/settings/system-health', 'health')->name('shared.settings.system-health');
    Route::post('/shared/settings/system-health', 'act')->name('shared.settings.system-health.act');
    Route::get('/shared/settings/{page}.php', 'legacy')->whereIn('page', ['module-name', 'system-health'])->name('shared.settings.system.legacy');
});

// Email and Discord notification settings: company-wide user.manage, checked in the controllers. The old Discord job
// page and its include now open the Discord console (the job itself is php artisan notifications:discord).
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::get('/shared/settings/email-notification', [EmailSettingsController::class, 'index'])->name('shared.settings.email-notification');
    Route::post('/shared/settings/email-notification/send', [EmailSettingsController::class, 'send'])->name('shared.settings.email-notification.send');
    Route::get('/shared/settings/email-notification.php', [EmailSettingsController::class, 'legacy'])->name('shared.settings.email-notification.legacy');
    Route::get('/shared/settings/discord-management-notification', [DiscordConsoleController::class, 'index'])->name('shared.settings.discord');
    Route::post('/shared/settings/discord-management-notification/send', [DiscordConsoleController::class, 'send'])->name('shared.settings.discord.send');
    foreach (['discord-management-notification', 'process-discord-notifications-cron', 'send-discord-notification'] as $old) {
        Route::get("/shared/settings/$old.php", [DiscordConsoleController::class, 'legacy'])->name("shared.settings.discord.legacy.$old");
    }
});

// The header: search, clock, full screen, table export, and System Help.
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::get('/include/search.php', [HeaderController::class, 'search'])->name('shared.header.search');
    Route::get('/include/clock-info.php', [HeaderController::class, 'clock'])->name('shared.header.clock');
    Route::post('/shared/header/fullscreen', [HeaderController::class, 'fullscreen'])->name('shared.header.fullscreen');
    Route::post('/shared/exports/table', [HeaderController::class, 'exportTable'])->name('shared.exports.table');
    Route::get('/shared/help', [HelpController::class, 'index'])->name('shared.help');
    Route::get('/include/system-help.php', [HelpController::class, 'legacy'])->name('shared.help.legacy');
});

// ATIERAbot: the assistant on every staff page (resources/views/chatbot/widget.blade.php) and its old addresses.
Route::middleware(['auth', 'session.checks'])->group(function (): void {
    Route::post('/api/chatbot.php', [ChatbotController::class, 'message'])->name('shared.chatbot.message');
    Route::match(['get', 'post'], '/api/chatbot-api.php', [ChatbotController::class, 'legacyApi'])->name('shared.chatbot.legacy-api');
    Route::match(['get', 'post'], '/api/chatbotApi.php', [ChatbotController::class, 'legacyApi'])->name('shared.chatbot.legacy-api-old');
    Route::get('/get-chat-history.php', [ChatbotController::class, 'history'])->name('shared.chatbot.history');
    Route::post('/save-chat-history.php', [ChatbotController::class, 'saveHistory'])->name('shared.chatbot.history.save');
    Route::get('/chatbot.php', [ChatbotController::class, 'page'])->name('shared.chatbot.page');
});
