<div id="claimsnavbar" class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">

    <a href="viewAssignClaim.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="folder-open" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
           <span>Employee Claims</span>
       <?php elseif ($roles === 'Employee'): ?>
           <span>My Claims</span>
       <?php endif; ?>
    </a>
    
    <!-- Claims Links -->
    <a href="claims.php?reset=1"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="file-plus" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
           <span>Assign Claims</span>
       <?php elseif ($roles === 'Employee'): ?>
           <span>Submit Claims</span>
       <?php endif; ?>
    </a>

    <!-- Configure dropdown only for Admin/Manager -->
<?php if (in_array($roles, ['Admin', 'Manager'])): ?>
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="eventType.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="calendar" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
                <span>Event Type</span>
            </a>
            <a href="expensesType.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="credit-card" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
                <span>Expenses Type</span>
            </a>
            <a href="claimsView.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="pie-chart" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
                <span>Claims Budget Summary</span>
            </a>
        </div>
    </div>
<?php endif; ?>

</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Only setup dropdown if elements exist (Admin/Manager view)
if (btn && menu && arrow) {
    // Function to position dropdown relative to button inside navbar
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

    // Update position on scroll and resize
    window.addEventListener("scroll", positionDropdown);
    window.addEventListener("resize", positionDropdown);

    // Close dropdown when clicking outside
    document.addEventListener("click", (e) => {
        if(!btn.contains(e.target) && !menu.contains(e.target)){
            menu.classList.add("hidden");
            arrow.classList.remove("rotate-180");
        }
    });
}

// Active Link Highlighting - KEEP ICON COLORS
const currentFile = window.location.pathname.split("/").pop();

// Highlight main navbar links
document.querySelectorAll('#claimsnavbar > a').forEach(link => {
    const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
    if(linkHref === currentFile){
        link.classList.add('bg-gray-700', 'font-semibold');
        // DO NOT change icon color - keep original colors
    }
});

// Highlight dropdown links and open dropdown if active
if (menu) {
    document.querySelectorAll('#configMenu a').forEach(link => {
        const linkHref = link.getAttribute('href').split("?")[0]; // ignore query params
        if(linkHref === currentFile){
            link.classList.add('bg-gray-700', 'font-semibold');
            if(btn) btn.classList.add('bg-gray-700', 'font-semibold');
            // DO NOT change icon color - keep original colors
            // DO NOT open dropdown automatically
        }
    });
}

// Initialize Lucide icons
if(typeof lucide !== "undefined" && lucide.createIcons){
    lucide.createIcons();
}
</script>

<style>
/* Ensure dropdown can escape horizontal overflow */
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

/* Icon colors */
.text-blue-400 { color: #60a5fa; }
.text-green-400 { color: #4ade80; }
.text-slate-400 { color: #94a3b8; }
.text-purple-400 { color: #c084fc; }
.text-amber-400 { color: #fbbf24; }
.text-indigo-400 { color: #818cf8; }

/* Hover states */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-green-400 { color: #86efac; }
.group:hover .text-slate-400 { color: #cbd5e1; }
.group:hover .text-purple-400 { color: #d8b4fe; }
.group:hover .text-amber-400 { color: #fcd34d; }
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
.bg-gray-700 i.text-green-400,
.bg-gray-700 i.text-slate-400,
.bg-gray-700 i.text-purple-400,
.bg-gray-700 i.text-amber-400,
.bg-gray-700 i.text-indigo-400 {
    color: inherit;
}

/* Explicitly define colors for active state to ensure they don't change */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
.bg-gray-700 i.text-purple-400 { color: #c084fc; }
.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
.bg-gray-700 i.text-indigo-400 { color: #818cf8; }
</style>