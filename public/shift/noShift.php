<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

include __DIR__ . '/../../config/database/employee.php'; // employee DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php'; // shift DB
$shiftConn = $conn;

// Capture filters from AJAX or GET
$start_date   = $_REQUEST['start_date'] ?? '';
$end_date     = $_REQUEST['end_date'] ?? '';
$employee_id  = $_REQUEST['employee_id'] ?? '';
$department_id = $_REQUEST['department_id'] ?? '';

// Get logged-in user's department (for Manager)
$user_department_id = $_SESSION['department_id'] ?? '';
$roles = $_SESSION['roles'] ?? 'Employee';

// If this is an AJAX request, return JSON data
$isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
          || (isset($_POST['is_ajax']) && $_POST['is_ajax'] === '1');

// --- Fetch employees list for autocomplete (from employee DB) ---
$employees = [];
$empSql = "SELECT employee_id, first_name, last_name, department_id FROM employees WHERE 1=1";

// Managers see only their department
if ($roles === 'Manager' && $user_department_id) {
    $empSql .= " AND department_id = '" . $empConn->real_escape_string($user_department_id) . "'";
}

$empSql .= " ORDER BY first_name, last_name";
$empResult = $empConn->query($empSql);
if ($empResult && $empResult->num_rows > 0) {
    while ($row = $empResult->fetch_assoc()) {
        $employees[] = $row;
    }
}

// --- Fetch departments list (from employee DB, NOT main DB) ---
$departments = [];
$deptSql = "SELECT department_id, name FROM departments ORDER BY name";
$deptResult = $empConn->query($deptSql);
if ($deptResult && $deptResult->num_rows > 0) {
    while ($row = $deptResult->fetch_assoc()) {
        $departments[] = $row;
    }
}

// --- Function to get employees missing shifts by date ---
function getNoShiftEmployees($empConn, $shiftConn, $start_date, $end_date, $employee_id, $department_id, $roles, $user_department_id) {
    $noShiftEmployees = [];
    $missingByDate = [];

    if ($start_date && $end_date) {
        // Build date list (inclusive)
        $dateList = [];
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $end->modify('+1 day');
        $period = new DatePeriod($start, new DateInterval('P1D'), $end);
        foreach ($period as $dt) {
            $dateList[] = $dt->format('Y-m-d');
        }

        // Use employee DB for employee data
        $empSql = "
            SELECT 
                e.employee_id, 
                e.first_name, 
                e.last_name,
                e.employee_code,
                e.hire_date,
                e.department_id,
                d.name AS department_name,
                p.title AS position_title
            FROM hr3_employeedbhr3.employees e
            LEFT JOIN hr3_employeedbhr3.departments d ON e.department_id = d.department_id
            LEFT JOIN hr3_employeedbhr3.positions p ON e.position_id = p.position_id
            WHERE 1=1
        ";

        // Managers only: filter by department
        if ($roles === 'Manager' && $user_department_id) {
            $empSql .= " AND e.department_id = '" . $empConn->real_escape_string($user_department_id) . "'";
        }

        // Filter by department if provided
        if ($department_id) {
            $empSql .= " AND e.department_id = '" . $empConn->real_escape_string($department_id) . "'";
        }

        // Filter by specific employee if provided
        if ($employee_id) {
            $empSql .= " AND e.employee_id = '" . $empConn->real_escape_string($employee_id) . "'";
        }

        $empSql .= " ORDER BY d.name, e.first_name, e.last_name";

        $empResult = $empConn->query($empSql);
        $employeeMap = [];
        if ($empResult && $empResult->num_rows > 0) {
            while ($row = $empResult->fetch_assoc()) {
                $employeeMap[$row['employee_id']] = $row;
            }
        }

        if (!empty($employeeMap)) {
            // Fetch schedules from main DB for the filtered employees
            $employeeIds = array_keys($employeeMap);
            $escapedIds = array_map(function ($id) use ($shiftConn) {
                return "'" . $shiftConn->real_escape_string($id) . "'";
            }, $employeeIds);

            $scheduleSql = "
                SELECT employee_id, work_date
                FROM hr3_maindbhr3.employee_schedules
                WHERE work_date BETWEEN '" . $shiftConn->real_escape_string($start_date) . "'
                                  AND '" . $shiftConn->real_escape_string($end_date) . "'
                  AND employee_id IN (" . implode(',', $escapedIds) . ")
            ";

            $scheduleResult = $shiftConn->query($scheduleSql);
            $scheduledMap = [];
            if ($scheduleResult && $scheduleResult->num_rows > 0) {
                while ($row = $scheduleResult->fetch_assoc()) {
                    $scheduledMap[$row['employee_id']][$row['work_date']] = true;
                }
            }

            foreach ($employeeMap as $empId => $row) {
                $missingDates = [];
                foreach ($dateList as $date) {
                    if (empty($scheduledMap[$empId][$date])) {
                        $missingDates[] = $date;
                        $missingByDate[$date][] = [
                            'employee_id' => $row['employee_id'],
                            'first_name' => $row['first_name'],
                            'last_name' => $row['last_name'],
                            'department_name' => $row['department_name'] ?? 'Unassigned'
                        ];
                    }
                }

                if (!empty($missingDates)) {
                    // Calculate days employed
                    if ($row['hire_date']) {
                        $hireDate = new DateTime($row['hire_date']);
                        $today = new DateTime();
                        $interval = $today->diff($hireDate);
                        $row['days_employed'] = $interval->days;
                        $row['years_employed'] = $interval->y;
                        $row['months_employed'] = $interval->m;
                    } else {
                        $row['days_employed'] = 0;
                        $row['years_employed'] = 0;
                        $row['months_employed'] = 0;
                    }

                    $row['missing_dates'] = $missingDates;
                    $row['missing_dates_formatted'] = array_map(function ($d) {
                        return date('M j', strtotime($d));
                    }, $missingDates);
                    $noShiftEmployees[] = $row;
                }
            }
        }
    }

    ksort($missingByDate);
    return [
        'employees' => $noShiftEmployees,
        'missingByDate' => $missingByDate
    ];
}

// Get employees missing shifts by date
$missingData = getNoShiftEmployees(
    $empConn, $shiftConn, $start_date, $end_date,
    $employee_id, $department_id, $roles, $user_department_id
);
$noShiftEmployees = $missingData['employees'];
$missingByDate = $missingData['missingByDate'];

// Calculate statistics
$totalEmployees = count($noShiftEmployees);
$departmentStats = [];
foreach ($noShiftEmployees as $emp) {
    $dept = $emp['department_name'] ?? 'Unassigned';
    if (!isset($departmentStats[$dept])) {
        $departmentStats[$dept] = 0;
    }
    $departmentStats[$dept]++;
}

// If this is an AJAX request, return JSON data
if ($isAjax) {
    header('Content-Type: application/json');
    $missingByDateFormatted = [];
    foreach ($missingByDate as $date => $emps) {
        $missingByDateFormatted[] = [
            'date' => $date,
            'formatted' => date('M d, Y', strtotime($date)),
            'employees' => $emps
        ];
    }
    echo json_encode([
        'success' => true,
        'employees' => $noShiftEmployees,
        'total' => $totalEmployees,
        'departmentStats' => $departmentStats,
        'missingByDate' => $missingByDateFormatted,
        'dateRange' => [
            'start' => $start_date,
            'end' => $end_date,
            'formatted_start' => $start_date ? date('M d, Y', strtotime($start_date)) : '',
            'formatted_end' => $end_date ? date('M d, Y', strtotime($end_date)) : ''
        ]
    ]);
    exit;
}

$dateRangeText = '';
if ($start_date && $end_date) {
    $dateRangeText = " from " . date('M d, Y', strtotime($start_date)) . " to " . date('M d, Y', strtotime($end_date));
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Shift and Schedule | No Shift Assignment</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        .missing-shifts { min-width: 0; }
        .missing-shifts-heading { flex-wrap: wrap; gap: 12px; }
        .missing-shifts-heading h2 { flex-wrap: wrap; }
        .missing-shifts-filters {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
            gap: 16px;
        }
        .missing-shifts-filters > * { min-width: 0; }
        .missing-shifts-filter-actions { display: flex; align-items: end; flex-wrap: wrap; gap: 8px; }
        .missing-shifts-filter-actions .ui-button-primary { flex: 1; }
        .missing-shifts-state {
            padding: clamp(28px, 5vw, 64px) 20px;
            text-align: center;
            background: var(--surface-muted);
            border: 1px dashed var(--border);
            border-radius: 12px;
            color: var(--text);
        }
        .missing-shifts-state h3 { color: var(--text); }
        .missing-shifts-state p, .missing-shifts-legend { color: var(--muted); }
        .missing-shifts-legend { display: flex; justify-content: center; flex-wrap: wrap; gap: 12px 24px; }
        .missing-shifts-stat { background: var(--surface-muted); }
        .missing-shifts-results-heading { flex-wrap: wrap; gap: 12px; }
        .missing-shifts .ui-table-scroll:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
        .missing-shifts .ui-table { min-width: 800px; }
        .stat-card {
            transition: all 0.3s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1);
        }
        .fade-in {
            animation: fadeIn 0.5s ease-in;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .loading-spinner {
            border: 3px solid var(--border);
            border-top: 3px solid var(--accent);
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .validation-message {
            animation: slideDown 0.3s ease-out;
        }
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        .date-hint {
            animation: fadeInOut 3s ease-in-out;
        }
        @keyframes fadeInOut {
            0% { opacity: 0; transform: translateY(-5px); }
            10% { opacity: 1; transform: translateY(0); }
            90% { opacity: 1; transform: translateY(0); }
            100% { opacity: 0; transform: translateY(-5px); }
        }
    </style>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            lucide.createIcons();
        });
    </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-50">

    <!-- FLEX LAYOUT: Sidebar + Main -->
    <div class="flex h-full">

        <!-- Sidebar -->
        <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-y-auto">

            <!-- Main Top Header -->
            <main class="p-6 space-y-4">
                <!-- Header -->
                <div class="flex items-center justify-between border-b ">
                    <!-- Left: Title with Icon -->
                    <h2 class="text-xl font-semibold text-gray-800 flex items-center" id="main-content-title">
                   
                        Shift and Schedule | No Shift Assignment
                    </h2>
                    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
                </div>

                <!-- Sub Navigation -->
                <?php include __DIR__ . '/shiftnavbar.php'; ?>

                <!-- Main Content Area -->
                <div class="missing-shifts bg-white shadow-xl rounded-2xl p-8 w-full mx-auto mt-6 fade-in">
                    
                    <!-- Header with Stats Summary -->
                    <div class="missing-shifts-heading flex flex-col md:flex-row justify-between items-start md:items-center mb-8">
                        <div>
                            <h2 class="text-2xl font-bold text-gray-800 flex items-center">
                                <i data-lucide="users" class="w-7 h-7 mr-2 text-red-500"></i>
                                Employees Missing Shifts
                                <span class="text-sm font-normal text-gray-500" id="dateRangeText"><?php echo $dateRangeText; ?></span>
                            </h2>
                            <p class="text-gray-600 mt-1">
                                Track employees who haven't been assigned shifts for the selected period
                            </p>
                        </div>
                        
                        <!-- Quick Stats -->
                        <div id="quickStats" class="flex space-x-3 mt-4 md:mt-0">
                            <?php if ($start_date && $end_date): ?>
                                <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-2 text-center">
                                    <span class="block text-2xl font-bold text-red-600" id="totalEmployees"><?php echo $totalEmployees; ?></span>
                                    <span class="text-xs text-gray-600">Missing Shifts</span>
                                </div>
                                <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-2 text-center">
                                    <span class="block text-2xl font-bold text-blue-600" id="totalDepartments"><?php echo count($departmentStats); ?></span>
                                    <span class="text-xs text-gray-600">Departments</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Filter Form (AJAX - No Page Refresh) -->
                    <div id="missing-shifts-filters" class="missing-shifts-filters mb-8 bg-gray-50 p-4 rounded-xl border border-gray-200">
                        <div>
                            <label for="start_date" class="block text-sm font-medium text-gray-700 mb-1">Start Date</label>
                            <input type="date" id="start_date" name="start_date" value="<?php echo htmlspecialchars($start_date); ?>" 
                                   class="ui-input w-full border border-gray-300 rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 filter-input">
                        </div>
                        
                        <div>
                            <label for="end_date" class="block text-sm font-medium text-gray-700 mb-1">End Date</label>
                            <input type="date" id="end_date" name="end_date" value="<?php echo htmlspecialchars($end_date); ?>" 
                                   class="ui-input w-full border border-gray-300 rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 filter-input">
                        </div>

                        <!-- Department Filter -->
                        <div>
                            <label for="department_id" class="block text-sm font-medium text-gray-700 mb-1">Department</label>
                            <select id="department_id" name="department_id" class="ui-input w-full border border-gray-300 rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 filter-input">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['department_id']; ?>" 
                                        <?php echo ($department_id == $dept['department_id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Employee Autocomplete -->
                        <div class="relative">
                            <label for="employeeInput" class="block text-sm font-medium text-gray-700 mb-1">Employee</label>
                            <input type="text" id="employeeInput" class="ui-input w-full border border-gray-300 rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                   placeholder="Type employee name..." autocomplete="off"
                                   value="<?php
                                       if ($employee_id) {
                                           $emp = array_filter($employees, fn($e) => $e['employee_id'] == $employee_id);
                                           if ($emp) {
                                               $emp = reset($emp);
                                               echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']);
                                           }
                                       }
                                   ?>">
                            <input type="hidden" id="employee_id" name="employee_id" value="<?php echo htmlspecialchars($employee_id); ?>">
                            <div id="suggestions" class="absolute z-20 w-full bg-white border border-gray-300 rounded-lg mt-1 max-h-60 overflow-auto hidden shadow-lg"></div>
                        </div>

                        <div class="missing-shifts-filter-actions">
                            <button type="button" onclick="applyFilters()" class="ui-button ui-button-primary">
                                <i data-lucide="search" class="w-4 h-4"></i>
                                <span>Apply Filters</span>
                            </button>
                            <button type="button" onclick="resetFilters()" class="ui-button ui-button-secondary" title="Reset filters" aria-label="Reset filters">
                                <i data-lucide="x" class="w-4 h-4"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Validation Message Container -->
                    <div id="validationContainer"></div>

                    <!-- Loading Indicator -->
                    <div id="loadingIndicator" class="hidden flex justify-center items-center py-12">
                        <div class="loading-spinner"></div>
                        <span class="ml-3 text-gray-600">Loading data...</span>
                    </div>

                    <!-- Results Container -->
                    <div id="resultsContainer">
                        <?php if ($start_date && $end_date): ?>
                            
                            <!-- Department Distribution -->
                            <?php if (count($departmentStats) > 1 && empty($department_id)): ?>
                                <div id="departmentStats" class="mb-6 grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
                                    <?php foreach ($departmentStats as $deptName => $count): ?>
                                        <div class="missing-shifts-stat border border-gray-200 rounded-lg p-3 text-center stat-card">
                                            <span class="block text-lg font-bold text-gray-800"><?php echo $count; ?></span>
                                            <span class="block text-xs text-gray-600 truncate" title="<?php echo htmlspecialchars($deptName); ?>">
                                                <?php echo htmlspecialchars(strlen($deptName) > 20 ? substr($deptName, 0, 20) . '...' : $deptName); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Results Count -->
                            <div class="missing-shifts-results-heading flex justify-between items-center mb-4">
                                <h3 class="text-lg font-semibold text-gray-800">
                                    Results 
                                    <span class="ml-2 text-sm font-normal text-gray-500" id="resultCount">
                                        (<?php echo $totalEmployees; ?> employee<?php echo $totalEmployees != 1 ? 's' : ''; ?> found)
                                    </span>
                                </h3>
                                
                                <?php if (!empty($noShiftEmployees)): ?>
                                    <button type="button" onclick="exportToCSV()" class="ui-button ui-button-secondary">
                                        <i data-lucide="download" class="w-4 h-4"></i>
                                        <span>Export to CSV</span>
                                    </button>
                                <?php endif; ?>
                            </div>

                            <!-- Employees Table -->
                            <div id="employeesTable">
                                <?php if (!empty($noShiftEmployees)): ?>
                                    <div class="ui-table-scroll" role="region" aria-label="Employees missing shifts" tabindex="0">
                                        <table class="ui-table min-w-full divide-y divide-gray-200">
                                            <thead class="bg-gray-50">
                                                <tr>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Employee</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Code</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Position</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Missing Dates</th>
                                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody class="bg-white divide-y divide-gray-200">
                                                <?php foreach ($noShiftEmployees as $emp): ?>
                                                    <tr class="hover:bg-gray-50 transition duration-150">
                                                        <td class="px-6 py-4 whitespace-nowrap">
                                                            <div class="flex items-center">
                                                                <div class="flex-shrink-0 h-10 w-10 bg-red-100 rounded-full flex items-center justify-center">
                                                                    <i data-lucide="user" class="w-5 h-5 text-red-600"></i>
                                                                </div>
                                                                <div class="ml-4">
                                                                    <div class="text-sm font-medium text-gray-900">
                                                                        <?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?>
                                                                    </div>
                                                                    <div class="text-sm text-gray-500">
                                                                        ID: <?php echo htmlspecialchars($emp['employee_id']); ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                            <?php echo htmlspecialchars($emp['employee_code'] ?? 'N/A'); ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                            <?php echo htmlspecialchars($emp['department_name'] ?? 'Unassigned'); ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                            <?php echo htmlspecialchars($emp['position_title'] ?? 'No Position'); ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-normal text-xs text-gray-600">
                                                            <?php echo htmlspecialchars(implode(', ', $emp['missing_dates_formatted'] ?? [])); ?>
                                                        </td>
                                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                            <a href="assignShift.php?employee_id=<?php echo urlencode($emp['employee_id']); ?>&start_date=<?php echo urlencode($start_date); ?>&end_date=<?php echo urlencode($end_date); ?>" 
                                                               class="ui-action ui-action-view">
                                                                <i data-lucide="clock" class="w-4 h-4"></i>
                                                                <span>Assign Shift</span>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>

                                    <?php if (!empty($missingByDate)): ?>
                                        <div id="missingByDate" class="mt-6">
                                            <h3 class="text-lg font-semibold text-gray-800 mb-3">Missing Dates by Day</h3>
                                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                                <?php foreach ($missingByDate as $date => $emps): ?>
                                                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                                                        <div class="text-sm font-semibold text-gray-800">
                                                            <?php echo date('M d, Y', strtotime($date)); ?>
                                                        </div>
                                                        <div class="mt-2 text-xs text-gray-600 space-y-1">
                                                            <?php foreach ($emps as $emp): ?>
                                                                <div>
                                                                    <?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?>
                                                                    <span class="text-gray-400">
                                                                        (<?php echo htmlspecialchars($emp['department_name'] ?? 'Unassigned'); ?>)
                                                                    </span>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <!-- No Results State -->
                                    <div class="missing-shifts-state">
                                        <div class="flex justify-center mb-4">
                                            <div class="bg-green-100 p-4 rounded-full">
                                                <i data-lucide="check-circle" class="w-12 h-12 text-green-600"></i>
                                            </div>
                                        </div>
                                        <h3 class="text-xl font-semibold text-gray-700 mb-2">All Good! 🎉</h3>
                                        <p class="text-gray-500 max-w-md mx-auto">
                                            All employees have shifts assigned between 
                                            <span class="font-medium"><?php echo date('M d, Y', strtotime($start_date)); ?></span> 
                                            and 
                                            <span class="font-medium"><?php echo date('M d, Y', strtotime($end_date)); ?></span>.
                                        </p>
                                    </div>
                                <?php endif; ?>
                            </div>

                        <?php else: ?>
                            <!-- Initial State - No Date Selected -->
                            <div class="missing-shifts-state">
                                <div class="flex justify-center mb-4">
                                    <div class="bg-blue-100 p-4 rounded-full">
                                        <i data-lucide="calendar" class="w-12 h-12 text-blue-600"></i>
                                    </div>
                                </div>
                                <h3 class="text-xl font-semibold text-gray-700 mb-2">Select Date Range</h3>
                                <p class="text-gray-500 max-w-md mx-auto">
                                    Please select a start and end date above to check which employees don't have shifts assigned.
                                </p>
                                <div class="missing-shifts-legend mt-8 text-sm">
                                    <div class="flex items-center space-x-2">
                                        <div class="w-3 h-3 bg-red-500 rounded-full"></div>
                                        <span>Employees without shifts</span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                                        <span>All shifts assigned</span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script>
        // Employee autocomplete functionality
        const employees = <?php echo json_encode($employees); ?>;
        const employeeInputEl = document.getElementById('employeeInput');
        const suggestions = document.getElementById('suggestions');
        const hiddenInput = document.getElementById('employee_id');

        employeeInputEl.addEventListener('input', () => {
            const value = employeeInputEl.value.toLowerCase();
            suggestions.innerHTML = '';
            hiddenInput.value = '';

            if (!value) {
                suggestions.classList.add('hidden');
                hiddenInput.value = '';
                return;
            }

            const matches = employees.filter(emp =>
                (emp.first_name + ' ' + emp.last_name).toLowerCase().includes(value)
            );

            if (matches.length === 0) {
                suggestions.classList.add('hidden');
                hiddenInput.value = '';
                return;
            }

            matches.forEach(emp => {
                const div = document.createElement('div');
                div.classList.add('ui-combobox-option', 'border-b', 'border-gray-100', 'last:border-0');
                div.textContent = emp.first_name + ' ' + emp.last_name;
                div.addEventListener('click', () => {
                    employeeInputEl.value = emp.first_name + ' ' + emp.last_name;
                    hiddenInput.value = emp.employee_id;
                    suggestions.classList.add('hidden');
                    applyFilters(); // Auto-apply filters when employee selected
                });
                suggestions.appendChild(div);
            });

            suggestions.classList.remove('hidden');
        });

        // Hide suggestions when clicking outside
        document.addEventListener('click', (e) => {
            if (!employeeInputEl.contains(e.target) && !suggestions.contains(e.target)) {
                suggestions.classList.add('hidden');
            }
        });

        // Auto-submit when date/department filters change
        document.querySelectorAll('.filter-input').forEach(input => {
            input.addEventListener('change', function() {
                if (this.id === 'start_date' || this.id === 'end_date') {
                    // Don't auto-submit if either date is missing
                    const startDate = document.getElementById('start_date').value;
                    const endDate = document.getElementById('end_date').value;
                    
                    if (startDate && endDate) {
                        // Both dates are selected, proceed with auto-submit
                        applyFilters();
                    }
                } else if (this.id === 'department_id') {
                    // For department, only auto-submit if both dates are selected
                    const startDate = document.getElementById('start_date').value;
                    const endDate = document.getElementById('end_date').value;
                    
                    if (startDate && endDate) {
                        applyFilters();
                    }
                }
            });
        });

        // Add visual hint when clicking date inputs without selection
        document.addEventListener('DOMContentLoaded', function() {
            const startDateInput = document.getElementById('start_date');
            const endDateInput = document.getElementById('end_date');
            
            function handleDateInputClick(e) {
                const startDate = document.getElementById('start_date').value;
                const endDate = document.getElementById('end_date').value;
                
                // If this input is empty and the other has a value, show hint
                if (e.target.id === 'start_date' && !startDate && endDate) {
                    showTemporaryHint('Select start date');
                } else if (e.target.id === 'end_date' && !endDate && startDate) {
                    showTemporaryHint('Select end date');
                } else if (!startDate && !endDate) {
                    showTemporaryHint('Select both start and end dates');
                }
            }
            
            function showTemporaryHint(message) {
                // Remove any existing hint
                const existingHint = document.getElementById('dateHint');
                if (existingHint) {
                    existingHint.remove();
                }
                
                // Create hint element
                const hintDiv = document.createElement('div');
                hintDiv.id = 'dateHint';
                hintDiv.className = 'text-sm text-blue-600 mt-1 flex items-center date-hint';
                hintDiv.style.gridColumn = '1 / -1';
                hintDiv.innerHTML = `
                    <i data-lucide="info" class="w-4 h-4 mr-1"></i>
                    <span>${message}</span>
                `;
                
                // Add after the date inputs
                const dateInputsContainer = document.getElementById('missing-shifts-filters');
                dateInputsContainer.appendChild(hintDiv);
                
                // Reinitialize Lucide icons
                if (window.lucide) {
                    lucide.createIcons();
                }
                
                // Remove after 3 seconds
                setTimeout(() => {
                    const hint = document.getElementById('dateHint');
                    if (hint) {
                        hint.style.transition = 'opacity 0.3s ease';
                        hint.style.opacity = '0';
                        setTimeout(() => hint.remove(), 300);
                    }
                }, 3000);
            }
            
            startDateInput.addEventListener('click', handleDateInputClick);
            endDateInput.addEventListener('click', handleDateInputClick);
            
            // Clear validation message when user starts typing/selecting
            startDateInput.addEventListener('input', removeValidationMessages);
            endDateInput.addEventListener('input', removeValidationMessages);
        });

        // Apply filters via AJAX (no page refresh)
        function applyFilters() {
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;
            const deptId = document.getElementById('department_id').value;
            const empId = document.getElementById('employee_id').value;

            // Clear any existing validation messages
            removeValidationMessages();

            if (!startDate || !endDate) {
                showValidationMessage('Please select both start and end dates');
                return;
            }

            // Validate that end date is not before start date
            if (new Date(endDate) < new Date(startDate)) {
                showValidationMessage('End date cannot be before start date');
                return;
            }

            // Show loading indicator
            document.getElementById('loadingIndicator').classList.remove('hidden');
            document.getElementById('resultsContainer').classList.add('opacity-50');

            // Prepare data for AJAX
            const formData = new FormData();
            formData.append('start_date', startDate);
            formData.append('end_date', endDate);
            formData.append('department_id', deptId);
            formData.append('employee_id', empId);
            formData.append('is_ajax', '1');

            // Send AJAX request
            fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    updateResults(data);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showValidationMessage('An error occurred while filtering. Please try again.');
            })
            .finally(() => {
                // Hide loading indicator
                document.getElementById('loadingIndicator').classList.add('hidden');
                document.getElementById('resultsContainer').classList.remove('opacity-50');
            });
        }

        // Show validation message
        function showValidationMessage(message) {
            // Remove any existing validation message
            removeValidationMessages();
            
            const validationContainer = document.getElementById('validationContainer');
            
            // Create validation message element
            const validationDiv = document.createElement('div');
            validationDiv.id = 'validationMessage';
            validationDiv.className = 'mb-4 p-3 bg-red-100 border border-red-400 text-red-700 rounded-lg flex items-center validation-message';
            validationDiv.innerHTML = `
                <i data-lucide="alert-circle" class="w-5 h-5 mr-2 flex-shrink-0"></i>
                <span class="flex-1">${message}</span>
                <button onclick="this.parentElement.remove()" class="ml-auto text-red-500 hover:text-red-700">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            `;
            
            validationContainer.innerHTML = '';
            validationContainer.appendChild(validationDiv);
            
            // Reinitialize Lucide icons
            if (window.lucide) {
                lucide.createIcons();
            }
            
            // Auto-hide after 5 seconds
            setTimeout(() => {
                const msg = document.getElementById('validationMessage');
                if (msg) {
                    msg.style.transition = 'opacity 0.5s ease';
                    msg.style.opacity = '0';
                    setTimeout(() => {
                        if (msg.parentNode) {
                            msg.remove();
                        }
                    }, 500);
                }
            }, 5000);
        }

        // Remove validation messages
        function removeValidationMessages() {
            const validationContainer = document.getElementById('validationContainer');
            if (validationContainer) {
                validationContainer.innerHTML = '';
            }
        }

        // Update results with AJAX response
        function updateResults(data) {
            const container = document.getElementById('resultsContainer');
            const statsContainer = document.getElementById('quickStats');
            const dateRangeText = document.getElementById('dateRangeText');
            
            // Update date range text
            if (dateRangeText) {
                dateRangeText.textContent = ` from ${data.dateRange.formatted_start} to ${data.dateRange.formatted_end}`;
            }

            // Update quick stats
            statsContainer.innerHTML = `
                <div class="bg-red-50 border border-red-200 rounded-lg px-4 py-2 text-center">
                    <span class="block text-2xl font-bold text-red-600">${data.total}</span>
                    <span class="text-xs text-gray-600">Missing Shifts</span>
                </div>
                <div class="bg-blue-50 border border-blue-200 rounded-lg px-4 py-2 text-center">
                    <span class="block text-2xl font-bold text-blue-600">${Object.keys(data.departmentStats).length}</span>
                    <span class="text-xs text-gray-600">Departments</span>
                </div>
            `;

            // Build department stats HTML
            let deptStatsHtml = '';
            if (Object.keys(data.departmentStats).length > 1 && !document.getElementById('department_id').value) {
                deptStatsHtml = '<div id="departmentStats" class="mb-6 grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">';
                for (const [deptName, count] of Object.entries(data.departmentStats)) {
                    const shortName = deptName.length > 20 ? deptName.substring(0, 20) + '...' : deptName;
                    deptStatsHtml += `
                        <div class="missing-shifts-stat border border-gray-200 rounded-lg p-3 text-center stat-card">
                            <span class="block text-lg font-bold text-gray-800">${count}</span>
                            <span class="block text-xs text-gray-600 truncate" title="${deptName}">${shortName}</span>
                        </div>
                    `;
                }
                deptStatsHtml += '</div>';
            }

            // Build table HTML
            let tableHtml = '';
            if (data.employees.length > 0) {
                tableHtml = `
                    <div class="missing-shifts-results-heading flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-gray-800">
                            Results 
                            <span class="ml-2 text-sm font-normal text-gray-500">
                                (${data.total} employee${data.total !== 1 ? 's' : ''} found)
                            </span>
                        </h3>
                        <button type="button" onclick="exportToCSV()" class="ui-button ui-button-secondary">
                            <i data-lucide="download" class="w-4 h-4"></i>
                            <span>Export to CSV</span>
                        </button>
                    </div>
                    <div class="ui-table-scroll" role="region" aria-label="Employees missing shifts" tabindex="0">
                        <table class="ui-table min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Employee</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Code</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Department</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Position</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Missing Dates</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                `;
                
                data.employees.forEach(emp => {
                    tableHtml += `
                        <tr class="hover:bg-gray-50 transition duration-150">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="flex-shrink-0 h-10 w-10 bg-red-100 rounded-full flex items-center justify-center">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-red-600"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                    </div>
                                    <div class="ml-4">
                                        <div class="text-sm font-medium text-gray-900">
                                            ${emp.first_name} ${emp.last_name}
                                        </div>
                                        <div class="text-sm text-gray-500">
                                            ID: ${emp.employee_id}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                ${emp.employee_code || 'N/A'}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                ${emp.department_name || 'Unassigned'}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                ${emp.position_title || 'No Position'}
                            </td>
                            <td class="px-6 py-4 whitespace-normal text-xs text-gray-600">
                                ${(emp.missing_dates_formatted || []).join(', ')}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <a href="assignShift.php?employee_id=${encodeURIComponent(emp.employee_id)}&start_date=${encodeURIComponent(data.dateRange.start)}&end_date=${encodeURIComponent(data.dateRange.end)}" 
                                   class="ui-action ui-action-view">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                    <span>Assign Shift</span>
                                </a>
                            </td>
                        </tr>
                    `;
                });
                
                tableHtml += `
                            </tbody>
                        </table>
                    </div>
                `;
            } else {
                tableHtml = `
                    <div class="missing-shifts-state">
                        <div class="flex justify-center mb-4">
                            <div class="bg-green-100 p-4 rounded-full">
                                <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-green-600"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            </div>
                        </div>
                        <h3 class="text-xl font-semibold text-gray-700 mb-2">All Good! 🎉</h3>
                        <p class="text-gray-500 max-w-md mx-auto">
                            All employees have shifts assigned between 
                            <span class="font-medium">${data.dateRange.formatted_start}</span> 
                            and 
                            <span class="font-medium">${data.dateRange.formatted_end}</span>.
                        </p>
                    </div>
                `;
            }

            // Build missing-by-date HTML
            let missingByDateHtml = '';
            if (Array.isArray(data.missingByDate) && data.missingByDate.length > 0) {
                missingByDateHtml = `
                    <div id="missingByDate" class="mt-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-3">Missing Dates by Day</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                `;
                data.missingByDate.forEach(item => {
                    const employeesHtml = (item.employees || []).map(emp => {
                        const deptName = emp.department_name || 'Unassigned';
                        return `<div>${emp.first_name} ${emp.last_name} <span class="text-gray-400">(${deptName})</span></div>`;
                    }).join('');
                    missingByDateHtml += `
                        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                            <div class="text-sm font-semibold text-gray-800">${item.formatted}</div>
                            <div class="mt-2 text-xs text-gray-600 space-y-1">
                                ${employeesHtml}
                            </div>
                        </div>
                    `;
                });
                missingByDateHtml += `
                        </div>
                    </div>
                `;
            }

            container.innerHTML = deptStatsHtml + tableHtml + missingByDateHtml;
            
            // Reinitialize Lucide icons for new content
            if (window.lucide) {
                lucide.createIcons();
            }
        }

        // Reset all filters
        function resetFilters() {
            document.getElementById('start_date').value = '';
            document.getElementById('end_date').value = '';
            document.getElementById('department_id').value = '';
            document.getElementById('employeeInput').value = '';
            document.getElementById('employee_id').value = '';
            
            // Clear validation messages
            removeValidationMessages();
            
            // Open the initial state through workspace navigation when available.
            if (window.HRNavigation) window.HRNavigation.navigate('noShift.php');
            else window.location.href = 'noShift.php';
        }

        // Export to CSV function
        function exportToCSV() {
            <?php if (!empty($noShiftEmployees)): ?>
                const employees = <?php echo json_encode($noShiftEmployees); ?>;
                const startDate = '<?php echo $start_date; ?>';
                const endDate = '<?php echo $end_date; ?>';
                
                // Create CSV content
                let csvContent = "Employee ID,Name,Employee Code,Department,Position,Missing Dates,Status\n";
                
                employees.forEach(emp => {
                    const name = emp.first_name + ' ' + emp.last_name;
                    const missingDates = (emp.missing_dates_formatted || []).join('; ');
                    csvContent += `"${emp.employee_id}","${name}","${emp.employee_code || 'N/A'}","${emp.department_name || 'Unassigned'}","${emp.position_title || 'No Position'}","${missingDates}","Missing Shift Days"\n`;
                });
                
                // Create download link
                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
                const link = document.createElement('a');
                const url = URL.createObjectURL(blob);
                link.setAttribute('href', url);
                link.setAttribute('download', `no_shift_employees_${startDate}_to_${endDate}.csv`);
                link.style.visibility = 'hidden';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            <?php endif; ?>
        }

        // Initialize Lucide icons
        document.addEventListener("DOMContentLoaded", function () {
            lucide.createIcons();
        });
    </script>
</body>
</html>
<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once __DIR__ . '/../../config/heartbeat.php';

// Update heartbeat for Time & Attendance module
updateModuleHeartbeat('Employee Management');
?>
