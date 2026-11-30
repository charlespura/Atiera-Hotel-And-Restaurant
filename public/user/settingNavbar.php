<?php
require_once __DIR__ . '/../../app/Support/navigation.php';
require_once __DIR__ . '/../../app/Support/rbac.php';
$isSuperAdmin = hr_has_role('Super Admin');

// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager']) || $isSuperAdmin): 
?>

<nav class="module-nav flex flex-wrap relative" aria-label="Settings navigation">
    
    <a href="<?= hr3_url() ?>/user/pdfReportPassword.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="file-lock" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Export Protection</span>
    </a>
    
    <?php
    // The rest is for administrators: Notification Management and Email Settings refuse other roles,
    // so managers only see the tab they can open.
    if (in_array($roles, ['Admin'])):
    ?>

    <a href="<?= hr3_url() ?>/settings/notificationManagement.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="bell" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
       <span>Notification Management</span>
    </a>

    <a href="<?= hr3_url() ?>/settings/emailNotification.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="mail" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Email Settings</span>
    </a>

    <a href="<?= hr3_url() ?>/settings/system_health.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="activity" class="w-4 h-4 text-red-400 group-hover:text-red-300 transition-colors"></i>
       <span>Monitoring & Maintenance</span>
    </a>
        <a href="<?= hr3_url() ?>/settings/discord_management_notification.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="message-square" class="w-4 h-4 text-red-400 group-hover:text-red-300 transition-colors"></i>
       <span>Discord Management</span>
    </a>
    
    
    <a href="<?= hr3_url() ?>/settings/module_name.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="layout-grid" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
       <span>System Status</span>
    </a>

    <?php endif; ?>

    <?php if ($isSuperAdmin): // Session Timeout: Super Admin only (public/settings/sessionTimeout.php) ?>
    <a href="<?= hr3_url() ?>/settings/sessionTimeout.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="timer" class="w-4 h-4 text-sky-400 group-hover:text-sky-300 transition-colors"></i>
       <span>Session Timeout</span>
    </a>
    <?php endif; ?>
    
</nav>

<?php 
else: 
endif; 
?>

<!-- Add this to your settings pages if not already present -->
<script src="https://unpkg.com/lucide@latest"></script>
