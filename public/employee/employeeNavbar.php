<?php
// Each tab follows its RBAC permission (app/Support/page_access.php uses the same rules).
// Without loaded permissions (RBAC not installed) every tab shows, as before.
$employeeNavCan = static function (string $permission, string $scope = 'own'): bool {
    return empty($_SESSION['permissions']) || (function_exists('hr_scope_at_least') && hr_scope_at_least($permission, $scope));
};
$employeeNavEdit = $employeeNavCan('employee.edit', 'all');
?>
<nav class="module-nav flex flex-wrap relative" aria-label="Employee navigation">

   <?php if ($employeeNavCan('employee.view', 'department')): ?>
   <a href="employee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="users" class="w-4 h-4 text-blue-400 group-hover:text-blue-300 transition-colors"></i>
       <span>Employee MasterList</span>
    </a>
    <?php endif; ?>

    <?php if ($employeeNavEdit): ?>
    <a href="addemployee.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="user-plus" class="w-4 h-4 text-green-400 group-hover:text-green-300 transition-colors"></i>
       <span>Add Employee</span>
    </a>
    <?php endif; ?>

    <?php if (is_file(__DIR__ . '/jobHistory.php') && $employeeNavCan('employee.view', 'department')): ?>
    <a href="jobHistory.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="folder-open" class="w-4 h-4 text-violet-400 group-hover:text-violet-300 transition-colors"></i>
       <span>201 File &amp; Job History</span>
    </a>
    <?php endif; ?>

    <?php if (is_file(__DIR__ . '/governmentIds.php') && $employeeNavCan('employee.sensitive.view')): ?>
    <a href="governmentIds.php"
       class="nav-link flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
       <i data-lucide="shield" class="w-4 h-4 text-rose-400 group-hover:text-rose-300 transition-colors"></i>
       <span>Government IDs</span>
    </a>
    <?php endif; ?>

    <?php if ($employeeNavEdit): ?>
    <div class="module-nav-dropdown relative">
        <button id="configBtn" type="button" data-module-nav-toggle aria-controls="configMenu" aria-expanded="false"
            class="flex items-center gap-2 px-3 py-2 rounded hover:bg-gray-700 text-white group">
            <i data-lucide="settings" class="w-4 h-4 text-slate-400 group-hover:text-slate-300 transition-colors"></i>
            <span>Configure</span>
            <i data-lucide="chevron-down" class="w-4 h-4 transition-transform text-slate-400 group-hover:text-slate-300" id="configArrow"></i>
        </button>

        <!-- Dropdown inside navbar -->
        <div id="configMenu"
             class="module-nav-menu hidden absolute bg-gray-800 border border-gray-700 rounded-lg shadow-lg p-2 space-y-2 w-48 z-50">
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
    <?php endif; ?>
</nav>

