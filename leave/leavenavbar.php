<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">

<?php if(in_array($roles, ['Admin', 'Manager'])): ?> 
    <a href="assignLeave.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="pen-tool" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Assign Leave</span>
    </a>
    <a href="leaveBalance.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="scale" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Leave Balance</span>
    </a>
    <a href="employeeLeaveBalance.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="users" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
       <span>Employee Leave Balance</span>
    </a>
<?php endif; ?>

<?php if($roles === 'Employee'): ?> 
    <a href="assignLeave.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="calendar-plus" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
       <span>Request Leave</span>
    </a>
    <a href="leaveBalance.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="pie-chart" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
       <span>My Leave Balance</span>
    </a>
<?php endif; ?>

<?php if(in_array($roles, ['Admin', 'Manager'])): ?>
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="leaveType.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="tag" class="w-4 h-4 text-orange-400 group-hover:text-orange-300 transition-colors"></i>
                <span>Leave Type</span>
            </a>
        </div>
    </div>
<?php endif; ?>

</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Only setup dropdown if elements exist
if (btn && menu && arrow) {
    // Position dropdown relative to navbar button
    function positionDropdown() {
        menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
        menu.style.left = btn.offsetLeft + "px";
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

// Active Link Highlighting - KEEP ICON COLORS
const currentFile = window.location.pathname.split("/").pop();

// Highlight top navbar links
document.querySelectorAll('.bg-gray-800 > a').forEach(link => {
    const linkHref = link.getAttribute('href');
    if(linkHref === currentFile){
        link.classList.add('bg-gray-700', 'font-semibold');
        // DO NOT change icon color - keep original colors
    }
});

// Highlight dropdown links without opening dropdown
if (menu) {
    document.querySelectorAll('#configMenu a').forEach(link => {
        const linkHref = link.getAttribute('href');
        if(linkHref === currentFile){
            link.classList.add('bg-gray-700', 'font-semibold');
            if(btn) btn.classList.add('bg-gray-700', 'font-semibold');
            // DO NOT change icon color - keep original colors
            // Do NOT open dropdown automatically
        }
    });
}

// Initialize Lucide icons
if(typeof lucide !== "undefined" && lucide.createIcons){
    lucide.createIcons();
}
</script>

<style>
/* Allow dropdown to escape horizontal overflow */
.overflow-x-visible {
    overflow-x: visible !important;
}

/* Rotate animation for chevron */
.rotate-180 {
    transform: rotate(180deg);
}

/* Smooth transitions */
.group:hover i {
    transition: color 0.2s ease;
}

/* Icon colors - Admin/Manager section */
.text-blue-400 { color: #60a5fa; }
.text-green-400 { color: #4ade80; }
.text-purple-400 { color: #c084fc; }

/* Icon colors - Employee section */
.text-amber-400 { color: #fbbf24; }
.text-indigo-400 { color: #818cf8; }

/* Icon colors - Configure section */
.text-slate-400 { color: #94a3b8; }
.text-orange-400 { color: #fb923c; }

/* Hover states - Admin/Manager section */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-green-400 { color: #86efac; }
.group:hover .text-purple-400 { color: #d8b4fe; }

/* Hover states - Employee section */
.group:hover .text-amber-400 { color: #fcd34d; }
.group:hover .text-indigo-400 { color: #a5b4fc; }

/* Hover states - Configure section */
.group:hover .text-slate-400 { color: #cbd5e1; }
.group:hover .text-orange-400 { color: #fdba74; }

/* Active link styling - only background changes, icons keep their colors */
.bg-gray-700 {
    background-color: #374151;
}

.font-semibold {
    font-weight: 600;
}

/* Ensure active icons keep their original colors */
.bg-gray-700 i.text-blue-400,
.bg-gray-700 i.text-green-400,
.bg-gray-700 i.text-purple-400,
.bg-gray-700 i.text-amber-400,
.bg-gray-700 i.text-indigo-400,
.bg-gray-700 i.text-slate-400,
.bg-gray-700 i.text-orange-400 {
    color: inherit;
}

/* Explicitly define colors for active state to ensure they don't change */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-purple-400 { color: #c084fc; }
.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
.bg-gray-700 i.text-indigo-400 { color: #818cf8; }
.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
.bg-gray-700 i.text-orange-400 { color: #fb923c; }
</style>