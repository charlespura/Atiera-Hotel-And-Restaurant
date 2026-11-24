<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>

<nav class="module-nav flex flex-wrap relative" aria-label="Settings navigation">
    
    <a href="<?= hr3_url() ?>/user/pdfReportPassword.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="file-lock" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Export Protection</span>
    </a>
    
    <a href="<?= hr3_url() ?>/settings/notificationManagement.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="bell" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
       <span>Notification Management</span>
    </a>
    
    <!-- <a href="<?= hr3_url() ?>/settings/syncToCloud.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="cloud" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
       <span>Sync To Cloud</span>
    </a> -->
    
    <a href="<?= hr3_url() ?>/settings/emailNotification.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="mail" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Email Settings</span>
    </a>

    <?php
    // Assume $roles contains the role of the currently logged-in user
    // e.g., $roles = $_SESSION['user_role'];

    if (in_array($roles, ['Admin'])): 
    ?>
    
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
    
    
    <!-- Dropdown wrapper -->
    <div class="module-nav-dropdown relative">
        <button id="configBtn" type="button" data-module-nav-toggle aria-controls="configMenu" aria-expanded="false"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown menu -->
        <div id="configMenu"
             class="module-nav-menu hidden absolute mt-2 bg-gray-800 border border-gray-700 rounded-lg shadow-lg w-48 z-50">
            <a href="<?= hr3_url() ?>/settings/module_name.php"
               class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
               <i data-lucide="puzzle" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
               <span>Module Status Detected</span>
            </a>
        </div>
    </div>

    <?php 
    else: 
    endif; 
    ?>
    
</nav>

<?php 
else: 
endif; 
?>

<!-- Add this to your settings pages if not already present -->
<script src="https://unpkg.com/lucide@latest"></script>
