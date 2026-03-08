<?php
// Assume $roles contains the role of the currently logged-in user
// e.g., $roles = $_SESSION['user_role'];

if (in_array($roles, ['Admin', 'Manager'])): 
?>

<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">
    
    <a href="/public_html/user/pdfReportPassword.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="file-text" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>PDF Password</span>
    </a>
    
    <a href="/public_html/settings/notificationManagement.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="bell" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
       <span>Notification Management</span>
    </a>
    
    <!-- <a href="/public_html/settings/syncToCloud.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="cloud" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
       <span>Sync To Cloud</span>
    </a> -->
    
    <a href="/public_html/settings/emailNotification.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="mail" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Email Settings</span>
    </a>

    <?php
    // Assume $roles contains the role of the currently logged-in user
    // e.g., $roles = $_SESSION['user_role'];

    if (in_array($roles, ['Admin'])): 
    ?>
    
    <a href="/public_html/settings/system_health.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="activity" class="w-4 h-4 text-red-400 group-hover:text-red-300 transition-colors"></i>
       <span>Monitoring & Maintenance</span>
    </a>
        <a href="/public_html/settings/discord_management_notification.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="message-square" class="w-4 h-4 text-red-400 group-hover:text-red-300 transition-colors"></i>
       <span>Discord Management</span>
    </a>
    
    
    <!-- Dropdown wrapper -->
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown menu -->
        <div id="configMenu"
             class="hidden absolute mt-2 bg-gray-800 border border-gray-700 rounded-lg shadow-lg w-48 z-50">
            <a href="/public_html/settings/module_name.php"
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
    
</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

if (btn && menu && arrow) {
    btn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        menu.classList.toggle("hidden");
        arrow.classList.toggle("rotate-180");
    });

    // Close dropdown if clicked outside
    document.addEventListener("click", (e) => {
        if (btn && menu && !btn.contains(e.target) && !menu.contains(e.target)) {
            menu.classList.add("hidden");
            arrow?.classList.remove("rotate-180");
        }
    });
}

// Initialize Lucide icons
if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
}
</script>

<?php 
else: 
endif; 
?>

<script>
// --- Active Link Highlighting for Settings Navbar - KEEP ICON COLORS ---
const currentFile = window.location.pathname.split("/").pop(); // Get current file name

// Get references to dropdown elements (if they exist)
const configBtn = document.getElementById("configBtn");
const configMenu = document.getElementById("configMenu");
const configArrow = document.getElementById("configArrow");

// Highlight main navbar links
document.querySelectorAll('.bg-gray-800 > a').forEach(link => {
    const linkHref = link.getAttribute('href').split("/").pop(); // get filename from full path
    if(linkHref === currentFile) {
        link.classList.add('bg-gray-700', 'font-semibold');
        // DO NOT change icon color - keep original colors
    }
});

// Highlight dropdown links
if (configMenu) {
    document.querySelectorAll('#configMenu a').forEach(link => {
        const linkHref = link.getAttribute('href').split("/").pop(); // get filename from full path
        if(linkHref === currentFile){
            link.classList.add('bg-gray-700', 'font-semibold');
            if(configBtn) configBtn.classList.add('bg-gray-700', 'font-semibold');
            // DO NOT change icon color - keep original colors
            // DO NOT open dropdown automatically
        }
    });
}
</script>

<style>
/* Rotate animation for chevron */
.rotate-180 {
    transform: rotate(180deg);
}

/* Smooth transitions */
.group:hover i {
    transition: color 0.2s ease;
}

/* Icon colors */
.text-blue-400 { color: #60a5fa; }
.text-amber-400 { color: #fbbf24; }
.text-purple-400 { color: #c084fc; }
.text-green-400 { color: #4ade80; }
.text-red-400 { color: #f87171; }
.text-slate-400 { color: #94a3b8; }
.text-indigo-400 { color: #818cf8; }

/* Hover states */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-amber-400 { color: #fcd34d; }
.group:hover .text-purple-400 { color: #d8b4fe; }
.group:hover .text-green-400 { color: #86efac; }
.group:hover .text-red-400 { color: #fca5a5; }
.group:hover .text-slate-400 { color: #cbd5e1; }
.group:hover .text-indigo-400 { color: #a5b4fc; }

/* Active link styling - only background changes, icons keep their colors */
.bg-gray-700 {
    background-color: #374151;
}

.font-semibold {
    font-weight: 600;
}

/* Ensure active icons keep their original colors */
.bg-gray-700 i.text-blue-400,
.bg-gray-700 i.text-amber-400,
.bg-gray-700 i.text-purple-400,
.bg-gray-700 i.text-green-400,
.bg-gray-700 i.text-red-400,
.bg-gray-700 i.text-slate-400,
.bg-gray-700 i.text-indigo-400 {
    color: inherit;
}

/* Explicitly define colors for active state to ensure they don't change */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
.bg-gray-700 i.text-purple-400 { color: #c084fc; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-red-400 { color: #f87171; }
.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
.bg-gray-700 i.text-indigo-400 { color: #818cf8; }
</style>
<!-- Add this to your settings pages if not already present -->
<script src="https://unpkg.com/lucide@latest"></script>