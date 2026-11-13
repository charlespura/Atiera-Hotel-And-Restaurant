<?php
require_once __DIR__ . '/../../../app/Support/navigation.php';

require_once dirname(__DIR__, 3) . '/bootstrap/paths.php';
require_once HR3_ROOT . '/bootstrap/app.php';

$roles = $_SESSION['roles'] ?? 'Employee';
$loggedInUserName = $_SESSION['user_name'] ?? 'Guest';

$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$currentPath = (string) parse_url($currentUri, PHP_URL_PATH);
$escapeSidebar = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$sidebarIcon = static function ($name) {
    $paths = [
        'home' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="9" cy="7" r="4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18m-12 4h2m3 0h2m-7 3h2"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8m-8 4h6"/>',
        'leave' => '<path d="M22 2 9 15m13-13-8 20-5-7-7-5Z"/>',
        'wallet' => '<path d="M20 8V5a2 2 0 0 0-2-2H5a3 3 0 0 0 0 6h15v11H5a3 3 0 0 1-3-3V6m18 7h-4v4h4"/>',
        'user-plus' => '<circle cx="9" cy="7" r="4"/><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m18-13v6m-3-3h6"/>',
        'settings' => '<path d="M9.2 4.3 10 2h4l.8 2.3 2 .9 2.5-.5 2 3.5-1.7 1.8.2 2-.2 2 1.7 1.8-2 3.5-2.5-.5-2 .9L14 22h-4l-.8-2.3-2-.9-2.5.5-2-3.5L4.4 14l-.2-2 .2-2L2.7 8.2l2-3.5 2.5.5Z"/><circle cx="12" cy="12" r="3"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9"/>',
        'chevron' => '<path d="m14 6-6 6 6 6"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'close' => '<path d="m6 6 12 12M6 18 18 6"/>',
        'moon' => '<path d="M20.8 13a9 9 0 0 1-9.8-9.8A9 9 0 1 0 20.8 13Z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>',
    ];
    $themeAttributes = in_array($name, ['moon', 'sun'], true) ? ' data-theme-icon="' . $name . '"' . ($name === 'sun' ? ' hidden' : '') : '';
    return '<svg' . $themeAttributes . ' width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? $paths['home']) . '</svg>';
};

$dashboardPath = '/timesheet/dashboard.php';
$sidebarLinks = [
    ['Dashboard', $dashboardPath, 'home', '/timesheet/dashboard.php|/timesheet/employee_dashboard.php'],
];
if ($roles !== 'Employee') {
    $sidebarLinks[] = ['Employee', '/employee/employee.php', 'users', '/employee/'];
}
$sidebarLinks = array_merge($sidebarLinks, [
    ['Time & Attendance', '/timeAndattendance/time.php', 'clock', '/timeAndattendance/|/timeCheck/'],
    ['Shift & Schedule', '/shift/assignShift.php', 'calendar', '/shift/'],
    ['Timesheet', '/timesheet/timesheet.php', 'file', '/timesheet/timesheet'],
    ['Leave Management', '/leave/assignLeave.php', 'leave', '/leave/'],
    ['Claims & Reimbursement', '/claims/viewAssignClaim.php', 'wallet', '/claims/'],
]);
if (in_array($roles, ['Admin'], true)) {
    $sidebarLinks[] = ['User Management', '/user/userProfile.php', 'user-plus', '/user/userProfile.php|/user/createUser.php|/user/userLog.php|/user/roleType.php'];
}
$isSidebarActive = static function ($patterns) use ($currentPath) {
    foreach (explode('|', $patterns) as $pattern) {
        if (strpos($currentPath, $pattern) !== false) {
            return true;
        }
    }
    return false;
};
$nameWords = preg_split('/\s+/', trim($loggedInUserName));
$initials = strtoupper(substr($nameWords[0] ?? 'U', 0, 1) . (count($nameWords) > 1 ? substr(end($nameWords), 0, 1) : ''));
?>
<!-- hr-persistent-shell:start -->
<script>
// Existing module templates keep their own PHP controller and shared layout.
(function () {
    document.body.classList.add('app-page');
    var layout = document.currentScript.parentElement.closest('.flex.h-full');
    if (layout) layout.classList.add('app-page-layout');
    try { document.documentElement.classList.toggle('sidebar-collapsed', localStorage.getItem('sidebar_state') === 'collapsed'); } catch (_) {}
})();
</script>
<a class="skip-link" href="#app-page-content">Skip to main content</a>
<div class="mobile-page-bar">
    <button id="mobile-menu-button" class="mobile-menu-button" type="button" aria-label="Open navigation" aria-controls="sidebar" aria-expanded="false"><?= $sidebarIcon('menu') ?></button>
    <a class="mobile-workspace-brand" href="<?= hr3_url() ?><?= $escapeSidebar($dashboardPath) ?>"><strong>ATIERA</strong><span>People workspace</span></a>
</div>
<aside id="sidebar" class="app-sidebar" aria-label="Main navigation">
    <div class="sidebar-brand">
        <a href="<?= hr3_url() ?><?= $escapeSidebar($dashboardPath) ?>" class="sidebar-brand-link" aria-label="HR workspace dashboard">
            <span class="sidebar-brand-mark"><img src="<?= hr3_url() ?>/picture/logo2.png" alt="" width="36" height="36"></span>
            <span class="sidebar-brand-copy"><strong>ATIERA</strong><span>People workspace</span></span>
        </a>
        <button id="sidebar-mobile-close" class="sidebar-mobile-close" type="button" aria-label="Close navigation"><?= $sidebarIcon('close') ?></button>
        <button id="sidebar-toggle" class="sidebar-toggle" type="button" aria-label="Collapse navigation" aria-controls="sidebar" aria-expanded="true"><?= $sidebarIcon('chevron') ?></button>
    </div>
    <nav class="sidebar-navigation" aria-label="Workspace">
        <?php require HR3_ROOT . '/resources/views/partials/global-search.php'; ?>
        <p class="sidebar-section-label">Workspace</p>
        <?php foreach ($sidebarLinks as $link): $active = $isSidebarActive($link[3]); ?>
            <a href="<?= hr3_url() ?><?= $escapeSidebar($link[1]) ?>" class="sidebar-link<?= $active ? ' is-active' : '' ?>" data-route-prefix="<?= $escapeSidebar($link[3]) ?>" title="<?= $escapeSidebar($link[0]) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
                <?= $sidebarIcon($link[2]) ?><span class="sidebar-text"><?= $escapeSidebar($link[0]) ?></span><span class="sidebar-active-dot" aria-hidden="true"></span>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
        <div class="sidebar-utility-link sidebar-theme-setting" title="Appearance">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/></svg>
            <select data-theme-select aria-label="Color theme">
                <option value="light">Light mode</option>
                <option value="dark">Dark mode</option>
                <option value="system" selected>System</option>
            </select>
        </div>
        <a class="sidebar-utility-link" href="<?= hr3_url() ?>/user/setting.php" title="Settings"><?= $sidebarIcon('settings') ?><span class="sidebar-text">Settings</span></a>
        <div class="sidebar-user">
            <a href="<?= hr3_url() ?>/user/profile.php" class="sidebar-user-profile" title="Your profile">
                <span class="sidebar-avatar" aria-hidden="true"><?= $escapeSidebar($initials) ?></span>
                <span class="sidebar-user-copy"><strong><?= $escapeSidebar($loggedInUserName) ?></strong><span><?= $escapeSidebar($roles) ?></span></span>
            </a>
            <a href="<?= hr3_url() ?>/logout.php" class="sidebar-logout" aria-label="Sign out" title="Sign out"><?= $sidebarIcon('logout') ?></a>
        </div>
    </div>
</aside>
<button id="mobile-menu-overlay" class="mobile-menu-overlay" type="button" aria-label="Close navigation" tabindex="-1" hidden></button>
<nav class="bottom-nav" aria-label="Mobile shortcuts">
    <?php foreach (array_slice($sidebarLinks, $roles !== 'Employee' ? 2 : 1, 5) as $link): $active = $isSidebarActive($link[3]); ?>
        <?php $shortNames = ['clock' => 'Time', 'calendar' => 'Shift', 'file' => 'Timesheet', 'leave' => 'Leave', 'wallet' => 'Claims']; ?>
        <a href="<?= hr3_url() ?><?= $escapeSidebar($link[1]) ?>" class="bottom-nav-item<?= $active ? ' active' : '' ?>" data-route-prefix="<?= $escapeSidebar($link[3]) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= $sidebarIcon($link[2]) ?><span><?= $shortNames[$link[2]] ?? $escapeSidebar($link[0]) ?></span></a>
    <?php endforeach; ?>
</nav>
<?php
$chatbotPartial = true;
require HR3_ROOT . '/resources/views/components/chatbot.php';
unset($chatbotPartial);
?>
<!-- hr-persistent-shell:end -->
