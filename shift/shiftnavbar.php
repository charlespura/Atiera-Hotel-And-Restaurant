<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">

    <a href="assignShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="calendar-range" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
        <?php if(in_array($roles, ['Admin','Manager'])): ?>
            <span>Assign Shift</span>
        <?php elseif(in_array($roles, ['Employee'])): ?>
            <span>My Shift</span>
        <?php endif; ?>
    </a>

    <?php if(in_array($roles, ['Admin','Manager'])): ?>
    <a href="viewShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="calendar" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
        <span>View Shift</span>
    </a>
    <a href="noShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="calendar-x" class="w-4 h-4 text-red-400 group-hover:text-red-300 transition-colors"></i>
        <span>No Shift Employee</span>
    </a>
       <a href="shiftAutoBalance.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="scale" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
        <span>Shift Auto Balance</span>
    </a>
    <?php endif; ?>

    <a href="reqShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
        <i data-lucide="file-text" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors"></i>
        <?php if(in_array($roles, ['Admin','Manager'])): ?>
            <span>View Request Shift</span>
        <?php elseif(in_array($roles, ['Employee'])): ?>
            <span>Request Shift</span>
        <?php endif; ?>
    </a>

    <?php if(in_array($roles, ['Admin','Manager'])): ?>
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="addShift.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="plus-circle" class="w-4 h-4 inline mr-2 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
                <span>Add Shift</span>
            </a>
            <a href="reqType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="list-checks" class="w-4 h-4 inline mr-2 text-green-400 group-hover:text-green-300 transition-colors"></i>
                <span>Request Type</span>
            </a>
            <a href="statusType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="badge-check" class="w-4 h-4 inline mr-2 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
                <span>Status Type</span>
            </a>
               <a href="holiday.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="calendar" class="w-4 h-4 inline mr-2 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
                <span>Holiday</span>
            </a>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- Lucide Icons Script -->
<script src="https://unpkg.com/lucide@latest"></script>
<script>
// Initialize Lucide icons with custom colors
document.addEventListener('DOMContentLoaded', function() {
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Function to position dropdown relative to button inside navbar
function positionDropdown() {
    if(!btn || !menu) return;
    const rect = btn.getBoundingClientRect();
    menu.style.top = rect.bottom + "px";
    menu.style.left = rect.left + "px";
}

if (btn) {
    // Toggle dropdown
    btn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();
        menu.classList.toggle("hidden");
        arrow.classList.toggle("rotate-180");
        positionDropdown();
    });
}

// Update position on scroll and resize
window.addEventListener("scroll", positionDropdown);
window.addEventListener("resize", positionDropdown);

// Close dropdown when clicking outside
document.addEventListener("click", (e) => {
    if(btn && menu && !btn.contains(e.target) && !menu.contains(e.target)){
        menu.classList.add("hidden");
        arrow?.classList.remove("rotate-180");
    }
});

// Highlight active links - KEEP ICON COLORS
const currentPath = window.location.pathname.split("/").pop();

// Main nav links
document.querySelectorAll(".bg-gray-800 > a").forEach(link => {
    if(link.getAttribute("href") === currentPath){
        link.classList.add("bg-gray-700", "font-semibold");
        // DO NOT change icon color - keep original colors
    }
});

// Dropdown links highlighting without opening
document.querySelectorAll("#configMenu a").forEach(link => {
    if(link.getAttribute("href") === currentPath){
        link.classList.add("bg-gray-700", "font-semibold");
        if(btn) btn.classList.add("bg-gray-700", "font-semibold");
        // DO NOT change icon color - keep original colors
    }
});

// Re-initialize icons if needed (for dynamic content)
if (typeof lucide !== 'undefined' && lucide.createIcons) {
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
    position: fixed;
    min-width: 12rem;
}

/* Icon colors */
.text-blue-400 { color: #60a5fa; }
.text-green-400 { color: #4ade80; }
.text-red-400 { color: #f87171; }
.text-purple-400 { color: #c084fc; }
.text-amber-400 { color: #fbbf24; }
.text-slate-400 { color: #94a3b8; }
.text-white { color: #ffffff; }

/* Hover states */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-green-400 { color: #86efac; }
.group:hover .text-red-400 { color: #fca5a5; }
.group:hover .text-purple-400 { color: #d8b4fe; }
.group:hover .text-amber-400 { color: #fcd34d; }
.group:hover .text-slate-400 { color: #cbd5e1; }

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
.bg-gray-700 i.text-red-400,
.bg-gray-700 i.text-purple-400,
.bg-gray-700 i.text-amber-400,
.bg-gray-700 i.text-slate-400 {
    color: inherit;
}

/* Explicitly define colors for active state to ensure they don't change */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-red-400 { color: #f87171; }
.bg-gray-700 i.text-purple-400 { color: #c084fc; }
.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
</style>