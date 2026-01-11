<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">

    <a href="assignShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
        <i data-lucide="calendar-range" class="w-4 h-4"></i>
        <?php if(in_array($roles, ['Admin','Manager'])): ?>
            <span>Assign Shift</span>
        <?php elseif(in_array($roles, ['Employee'])): ?>
            <span>My Shift</span>
        <?php endif; ?>
    </a>

    <?php if(in_array($roles, ['Admin','Manager'])): ?>
    <a href="viewShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
        <i data-lucide="calendar" class="w-4 h-4"></i>
        <span>View Shift</span>
    </a>
    <a href="noShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
        <i data-lucide="calendar" class="w-4 h-4"></i>
        <span>No Shift Employee</span>
    </a>
       <a href="shiftAutoBalance.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
        <i data-lucide="calendar" class="w-4 h-4"></i>
        <span>Shift Auto Balance</span>
    </a>
    <?php endif; ?>

    <a href="reqShift.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
        <i data-lucide="file-text" class="w-4 h-4"></i>
        <?php if(in_array($roles, ['Admin','Manager'])): ?>
            <span>View Request Shift</span>
        <?php elseif(in_array($roles, ['Employee'])): ?>
            <span>Request Shift</span>
        <?php endif; ?>
    </a>

    <?php if(in_array($roles, ['Admin','Manager'])): ?>
    <div class="relative inline-block text-left">
        <button id="configBtn" type="button" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
            <i data-lucide="settings" class="w-4 h-4"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="addShift.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Add Shift</a>
            <a href="reqType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Request Type</a>
            <a href="statusType.php" class="block px-3 py-2 rounded hover:bg-gray-700 text-white">Status Type</a>
        </div>
    </div>
    <?php endif; ?>

</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Function to position dropdown relative to button inside navbar
function positionDropdown() {
    if(!btn || !menu) return;
    menu.style.top = (btn.offsetTop + btn.offsetHeight) + "px";
    menu.style.left = btn.offsetLeft + "px";
}

// Toggle dropdown
btn.addEventListener("click", (e) => {
    e.preventDefault();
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

// Highlight active links
const currentPath = window.location.pathname.split("/").pop();

// Main nav links
document.querySelectorAll(".bg-gray-800 > a").forEach(link => {
    if(link.getAttribute("href") === currentPath){
        link.classList.add("bg-gray-700", "font-semibold");
    }
});

// Dropdown links highlighting without opening
document.querySelectorAll("#configMenu a").forEach(link => {
    if(link.getAttribute("href") === currentPath){
        link.classList.add("bg-gray-700", "font-semibold"); // highlight the active link
        if(btn) btn.classList.add("bg-gray-700", "font-semibold"); // highlight the button
        // Do NOT open dropdown automatically
        // if(menu) menu.classList.remove("hidden");
        // if(arrow) arrow.classList.add("rotate-180");
        // positionDropdown(); // optional, only needed when dropdown is opened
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
</style>
