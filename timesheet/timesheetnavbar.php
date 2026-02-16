<div class="bg-gray-800 px-4 py-3 flex flex-wrap md:flex-nowrap gap-2 text-sm font-medium text-white rounded-b-md relative">

    <a href="timesheet.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="clock" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Timesheet</span>
    </a>
    
    <?php if ($roles !== 'Employee'): ?>
    
    <a href="timesheetReport.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="bar-chart-2" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Report</span>
    </a>
    
    <a href="timesheet15day.php"
       class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="calendar-days" class="w-4 h-4 text-purple-400 group-hover:text-purple-300 transition-colors"></i>
       <span>Timesheet 15 days</span>
    </a>
    
    <?php endif; ?>
    
</div>

<script>
// Highlight active link based on current page - KEEP ICON COLORS
const currentPage = window.location.pathname.split("/").pop(); // e.g., timesheet.php
const links = document.querySelectorAll('.bg-gray-800 a');

links.forEach(link => {
    const href = link.getAttribute('href');
    if (href === currentPage) {
        link.classList.add('bg-gray-700', 'font-semibold');
        // DO NOT change icon color - keep original colors
    }
});

// Initialize Lucide icons
if (typeof lucide !== "undefined" && lucide.createIcons) {
    lucide.createIcons();
}
</script>

<style>
/* Icon colors */
.text-blue-400 { color: #60a5fa; }
.text-green-400 { color: #4ade80; }
.text-purple-400 { color: #c084fc; }

/* Hover states */
.group:hover .text-blue-400 { color: #93c5fd; }
.group:hover .text-green-400 { color: #86efac; }
.group:hover .text-purple-400 { color: #d8b4fe; }

/* Smooth transitions */
.group:hover i {
    transition: color 0.2s ease;
}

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
.bg-gray-700 i.text-purple-400 {
    color: inherit;
}

/* Explicitly define colors for active state to ensure they don't change */
.bg-gray-700 i.text-blue-400 { color: #60a5fa; }
.bg-gray-700 i.text-green-400 { color: #4ade80; }
.bg-gray-700 i.text-purple-400 { color: #c084fc; }
</style>