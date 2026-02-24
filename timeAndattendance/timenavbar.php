<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">

    <!-- Actual Nav Items -->
    <div id="navbar-container" class="flex flex-wrap md:flex-nowrap gap-2">
        <?php if ($roles !== 'Employee'): ?>
        <?php endif; ?>
        
        <a href="/public_html/timeAndattendance/time.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="clock" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
           <span>Attendance Log</span>
        </a>
        
        <?php
        if (in_array($roles, ['Admin'])): 
        ?>
        <a href="/public_html/timeAndattendance/timeAnomaly.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
           <span>Attendance Anomaly</span>
        </a>
             <a href="/public_html/timeAndattendance/absenceManagement.php"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="alert-circle" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
           <span>Absence Management</span>
        </a>
        <a href="/public_html/timeCheck/clockin.php"
           target="_blank"
           rel="noopener noreferrer"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="camera" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
           <span>Face Recognition</span>
        </a>     
        
        <a href="/GithubProject/CCtvmonitoring/cctvmonitoring.php"
           target="_blank"
           rel="noopener noreferrer"
           class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
           <i data-lucide="camera" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
           <span>CCTV Monitoring</span>
        </a>

        <div class="relative inline-block text-left">
            <button id="configBtn" type="button" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
                <span>Configure</span>
                <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
            </button>

            <!-- Dropdown inside navbar - Fixed duplicate IDs -->
            <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
                <a href="/public_html/timeCheck/setOfficeLocation.php" class="dropdown-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                    <i data-lucide="map-pin" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
                    <span>Add Allowed Location</span>
                </a>
                <!-- <a href="/public_html/timesheet/manageAllowedLocation.php" class="dropdown-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                    <i data-lucide="edit-3" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
                    <span>Manage Allowed Location</span>
                </a> -->
            </div>
        </div>
        
        <?php 
        endif; 
        ?>

    </div>

</div>

<script>
// Get references to dropdown elements
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Only setup dropdown if elements exist
if (btn && menu && arrow) {
    // Position dropdown relative to navbar button
    function positionDropdown() {
        menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
        menu.style.left = btn.offsetLeft + "px";
        menu.style.position = 'absolute';
    }

    // Toggle dropdown
    btn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        menu.classList.toggle("hidden");
        arrow.classList.toggle("rotate-180");
        positionDropdown();
    });

    // Reposition dropdown on scroll and resize
    window.addEventListener("scroll", positionDropdown);
    window.addEventListener("resize", positionDropdown);

    // Close dropdown when clicking outside
    document.addEventListener("click", (e) => {
        if(btn && menu && !btn.contains(e.target) && !menu.contains(e.target)){
            menu.classList.add("hidden");
            arrow?.classList.remove("rotate-180");
        }
    });
}

// Active Link Highlighting
const currentFile = window.location.pathname.split("/").pop();

// Highlight top navbar links - KEEP ICON COLORS
document.querySelectorAll('#navbar-container > a').forEach(link => {
    const linkHref = link.getAttribute('href').split("/").pop();
    if(linkHref === currentFile) {
        link.classList.add('bg-gray-700', 'font-semibold');
        // DO NOT change icon color - keep original colors
    }
});

// Highlight dropdown links - KEEP ICON COLORS
document.querySelectorAll('#configMenu a').forEach(link => {
    const linkHref = link.getAttribute('href').split("/").pop();
    if(linkHref === currentFile) {
        link.classList.add('bg-gray-700', 'font-semibold');
        if(btn) btn.classList.add('bg-gray-700', 'font-semibold');
        // DO NOT change icon color - keep original colors
    }
});

// Initialize Lucide icons
if(typeof lucide !== "undefined" && lucide.createIcons){
    lucide.createIcons();
}
</script>

<style>
/* Ensure navbar overflow allows dropdown to escape */
.overflow-x-auto {
    overflow-x: visible;
}

/* Rotate animation for chevron */
.rotate-180 {
    transform: rotate(180deg);
}

/* Smooth transitions */
.group:hover i {
    transition: color 0.2s ease;
}

/* Dropdown positioning */
#configMenu {
    position: absolute;
    min-width: 12rem;
}

/* Icon colors */
.text-blue-400 { color: #60a5fa; }
.text-amber-400 { color: #fbbf24; }
.text-purple-400 { color: #c084fc; }
.text-slate-400 { color: #94a3b8; }
.text-green-400 { color: #4ade80; }
.text-indigo-400 { color: #818cf8; }
.text-white { color: #ffffff; }

/* Hover states */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-amber-400 { color: #fcd34d; }
.group:hover .text-purple-400 { color: #d8b4fe; }
.group:hover .text-slate-400 { color: #cbd5e1; }
.group:hover .text-green-400 { color: #86efac; }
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
.bg-gray-700 i.text-slate-400,
.bg-gray-700 i.text-green-400,
.bg-gray-700 i.text-indigo-400 {
    color: inherit; /* This lets them keep their original color classes */
}

/* But we need to ensure the color classes themselves are applied */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
.bg-gray-700 i.text-purple-400 { color: #c084fc; }
.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-indigo-400 { color: #818cf8; }
</style>