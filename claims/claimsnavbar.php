<nav id="claimsnavbar" class="module-nav flex flex-wrap relative" aria-label="Claims and reimbursement navigation">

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
    <div class="module-nav-dropdown relative">
        <button id="configBtn" type="button" data-module-nav-toggle aria-controls="configMenu" aria-expanded="false"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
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

</nav>
