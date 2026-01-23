<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">


   <a href="employee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <span> Employee List</span>
    </a>

    <a href="addemployee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
       <i data-lucide="calendar-range" class="w-4 h-4"></i>
       <span> Add Employee</span>
    </a>


<button id="syncEmployeeBtn"
    class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
    <i data-lucide="refresh-cw" class="w-4 h-4"></i>
    <span>Sync Employees</span>
</button>

    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white">
            <i data-lucide="settings" class="w-4 h-4"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu"
             class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="departmentType.php"
               class="dropdown-link block px-3 py-2 rounded hover:bg-gray-700 text-white">
               Department Type
            </a>
            <a href="positionType.php"
               class="dropdown-link block px-3 py-2 rounded hover:bg-gray-700 text-white">
               Position Type
            </a>
        </div>
    </div>
</div>

<script>
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Function to position dropdown below the button
function positionDropdown() {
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

// Update position on window resize or scroll to follow the button
window.addEventListener("resize", positionDropdown);
window.addEventListener("scroll", positionDropdown);

// Close dropdown when clicking outside
document.addEventListener("click", (e) => {
    if (!btn.contains(e.target) && !menu.contains(e.target)) {
        menu.classList.add("hidden");
        arrow.classList.remove("rotate-180");
    }
});

// Highlight active nav links
const currentPath = window.location.pathname.split("/").pop();

document.querySelectorAll(".nav-link").forEach(link => {
    if(link.getAttribute("href") === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold");
    }
});

document.querySelectorAll(".dropdown-link").forEach(link => {
    if(link.getAttribute("href") === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold"); // highlight active link
        if(btn) btn.classList.add("bg-gray-700", "font-semibold"); // highlight the button
        // Do NOT open dropdown automatically
        // menu.classList.remove("hidden");
        // arrow.classList.add("rotate-180");
    }
});


// Initialize Lucide icons
if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
}
</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
const syncBtn = document.getElementById("syncEmployeeBtn");

// Function to handle employee sync
async function syncEmployees() {
    // Disable button
    syncBtn.disabled = true;
    syncBtn.innerHTML = "⏳ Syncing...";

    try {
        const response = await fetch("/public_html/employee/syncEmployee.php");

        if (!response.ok) {
            throw new Error("Network response was not ok");
        }

        const resultText = await response.text();

        // ✅ SweetAlert success
        Swal.fire({
            icon: 'success',
            title: 'Sync Completed!',
            html: `<pre style="text-align:left">${resultText}</pre>`,
            timer: 5000,
            timerProgressBar: true
        });

    } catch (error) {
        console.error("Employee sync failed:", error);

        Swal.fire({
            icon: 'error',
            title: 'Sync Failed',
            text: 'Please check the console for details.'
        });
    } finally {
        // Re-enable button
        syncBtn.disabled = false;
        syncBtn.innerHTML = `
            <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            <span>Sync Employees</span>
        `;
        if (window.lucide) lucide.createIcons();
    }
}

// Manual click triggers sync with confirmation
if (syncBtn) {
    syncBtn.addEventListener("click", () => {
        Swal.fire({
            title: 'Sync employees from API now?',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, sync now',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (result.isConfirmed) {
                syncEmployees();
            }
        });
    });
}

// Auto sync every 1 minute (without confirmation, no alert)
setInterval(syncEmployees, 60000);

</script>
