<nav class="module-nav flex flex-wrap relative" aria-label="Leave management navigation">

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
    <div class="module-nav-dropdown relative">
        <button id="configBtn" type="button" data-module-nav-toggle aria-controls="configMenu" aria-expanded="false" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu" class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
            <a href="leaveType.php" class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
                <i data-lucide="tag" class="w-4 h-4 text-orange-400 group-hover:text-orange-300 transition-colors"></i>
                <span>Leave Type</span>
            </a>
        </div>
    </div>
<?php endif; ?>

</nav>
