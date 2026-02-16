<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md overflow-x-visible relative">

   <a href="employee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="users" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Employee MasterList</span>
    </a>

    <a href="addemployee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="user-plus" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Add Employee</span>
    </a>

    <!-- Button with progress bar wrapper -->
    <div class="relative inline-block w-60">
        <button id="syncEmployeeBtn"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white w-full relative overflow-hidden group">
            <i data-lucide="refresh-cw" class="w-4 h-4 text-amber-400 group-hover:text-amber-300 transition-colors z-10 relative"></i>
            <span id="syncBtnText" class="z-10 relative">Sync Employees in 60s</span>
            <!-- Progress bar -->
            <div id="syncProgress" class="absolute left-0 top-0 h-full bg-green-500 opacity-30 w-0 transition-all"></div>
        </button>
    </div>

    <div class="relative inline-block text-left">
        <button id="configBtn" type="button"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu"
             class="hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="departmentType.php"
               class="dropdown-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
               <i data-lucide="building" class="w-4 h-4 text-indigo-400 group-hover:text-indigo-300 transition-colors"></i>
               <span>Department Type</span>
            </a>
            <a href="positionType.php"
               class="dropdown-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
               <i data-lucide="briefcase" class="w-4 h-4 text-orange-400 group-hover:text-orange-300 transition-colors"></i>
               <span>Position Type</span>
            </a>
        </div>
    </div>
</div>

<script>
// Get references to dropdown elements
const btn = document.getElementById("configBtn");
const menu = document.getElementById("configMenu");
const arrow = document.getElementById("configArrow");

// Only setup dropdown if elements exist
if (btn && menu && arrow) {
    // Function to position dropdown below the button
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

    // Update position on window resize or scroll to follow the button
    window.addEventListener("resize", positionDropdown);
    window.addEventListener("scroll", positionDropdown);

    // Close dropdown when clicking outside
    document.addEventListener("click", (e) => {
        if (btn && menu && !btn.contains(e.target) && !menu.contains(e.target)) {
            menu.classList.add("hidden");
            arrow?.classList.remove("rotate-180");
        }
    });
}

// Highlight active nav links - KEEP ICON COLORS
const currentPath = window.location.pathname.split("/").pop();

document.querySelectorAll(".nav-link").forEach(link => {
    const linkHref = link.getAttribute("href");
    if(linkHref === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold");
        // DO NOT change icon color - keep original colors
    }
});

document.querySelectorAll(".dropdown-link").forEach(link => {
    const linkHref = link.getAttribute("href");
    if(linkHref === currentPath) {
        link.classList.add("bg-gray-700", "font-semibold");
        if(btn) btn.classList.add("bg-gray-700", "font-semibold");
        // DO NOT change icon color - keep original colors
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
const syncText = document.getElementById("syncBtnText");
const syncProgress = document.getElementById("syncProgress");
let countdown = 60; // seconds
let intervalId;

// Use localStorage key
const LS_KEY = "nextEmployeeSync";

// Function to get remaining seconds
function getRemainingSeconds() {
    const nextSync = localStorage.getItem(LS_KEY);
    if (nextSync) {
        const diff = Math.floor((new Date(nextSync) - new Date()) / 1000);
        return diff > 0 ? diff : 0;
    }
    return 60;
}

// Set the next auto-sync timestamp
function setNextSync(seconds = 60) {
    const next = new Date(new Date().getTime() + seconds * 1000);
    localStorage.setItem(LS_KEY, next);
}

// Function to handle employee sync
async function syncEmployees(auto = false) {
    syncBtn.disabled = true;
    syncText.textContent = "⏳ Syncing...";
    syncProgress.style.width = '100%';
    if (window.lucide) lucide.createIcons();

    try {
        const response = await fetch("/public_html/employee/syncEmployee.php");
        if (!response.ok) throw new Error("Network response was not ok");
        const resultText = await response.text();

        if (!auto) {
            Swal.fire({
                icon: 'success',
                title: 'Sync Completed!',
                html: `<pre style="text-align:left">${resultText}</pre>`,
                timer: 5000,
                timerProgressBar: true
            });
        } else {
            console.log("Auto-sync completed:", resultText);
        }
    } catch (error) {
        console.error("Employee sync failed:", error);
        if (!auto) {
            Swal.fire({
                icon: 'error',
                title: 'Sync Failed',
                text: 'Please check the console for details.'
            });
        }
    } finally {
        countdown = 60;
        setNextSync(60); // reset timestamp
        syncBtn.disabled = false;
        syncProgress.style.width = '0%';
    }
}

// Manual sync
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
                syncEmployees(false);
            }
        });
    });
}

// Countdown and progress bar
function startCountdown() {
    // initialize countdown based on localStorage
    countdown = getRemainingSeconds();

    intervalId = setInterval(() => {
        countdown--;
        if (countdown <= 0) {
            countdown = 60;
            syncEmployees(true); // auto-sync
        }

        // Update button text and progress
        if (syncText) syncText.textContent = `Sync Employees in ${countdown}s`;
        if (syncProgress) syncProgress.style.width = `${((60 - countdown) / 60) * 100}%`;

        if (window.lucide) lucide.createIcons();

        // update localStorage every second
        setNextSync(countdown);
    }, 1000);
}

// Start countdown on page load
startCountdown();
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
.text-green-400 { color: #4ade80; }
.text-amber-400 { color: #fbbf24; }
.text-slate-400 { color: #94a3b8; }
.text-indigo-400 { color: #818cf8; }
.text-orange-400 { color: #fb923c; }
.text-white { color: #ffffff; }

/* Hover states */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-green-400 { color: #86efac; }
.group:hover .text-amber-400 { color: #fcd34d; }
.group:hover .text-slate-400 { color: #cbd5e1; }
.group:hover .text-indigo-400 { color: #a5b4fc; }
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
.bg-gray-700 i.text-amber-400,
.bg-gray-700 i.text-slate-400,
.bg-gray-700 i.text-indigo-400,
.bg-gray-700 i.text-orange-400 {
    color: inherit;
}

/* But we need to ensure the color classes themselves are applied when active */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-amber-400 { color: #fbbf24; }
.bg-gray-700 i.text-slate-400 { color: #94a3b8; }
.bg-gray-700 i.text-indigo-400 { color: #818cf8; }
.bg-gray-700 i.text-orange-400 { color: #fb923c; }
</style>