<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-auto relative">

    <a href="addemployee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <span> Add Employee</span>
    </a>

    <a href="employee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <span> Employee List</span>
    </a>

    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
            <i data-lucide="settings" class="w-4 h-4"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i>
        </button>

        <!-- Fixed Dropdown overlay -->
        <div id="configMenu"
             class="hidden fixed bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50"
             style="top:0; left:0;">
        
            <a href="departmentType.php"
               class="block px-3 py-2 rounded hover:bg-gray-700 text-white">
             Department Type
            </a>
                <a href="positionType.php"
               class="block px-3 py-2 rounded hover:bg-gray-700 text-white">
             Position Type
            </a>
               
        </div>
    </div>

</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Dropdown toggle
btn.addEventListener("click", (e) => {
    e.preventDefault();
    menu.classList.toggle("hidden");
    arrow.classList.toggle("rotate-180");

    // Position dropdown below the button
    const rect = btn.getBoundingClientRect();
    menu.style.top = rect.bottom + window.scrollY + "px";
    menu.style.left = rect.left + window.scrollX + "px";
});

document.addEventListener("click", (e) => {
    if (!btn.contains(e.target) && !menu.contains(e.target)) {
        menu.classList.add("hidden");
        arrow.classList.remove("rotate-180");
    }
});

// Highlight active links
const currentPath = window.location.pathname.split("/").pop(); // get filename only

document.querySelectorAll(".nav-link").forEach(link => {
    if(link.getAttribute("href") === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold");
    }
});

document.querySelectorAll(".dropdown-link").forEach(link => {
    if(link.getAttribute("href") === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold");
        // Also show dropdown if active
        menu.classList.remove("hidden");
        arrow.classList.add("rotate-180");
    }
});

// Initialize Lucide icons
if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
}
</script>
