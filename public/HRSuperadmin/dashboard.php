<?php
require __DIR__ . "/../../config/database/superadmin.php";


/* ===== SESSION TIMEOUT (5 MINUTES) ===== */
$timeout = 300;
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY']) > $timeout) {
    session_unset();
    session_destroy();
    header("Location: login.php?timeout=1");
    exit;
}
$_SESSION['LAST_ACTIVITY'] = time();

/* ===== AUTH CHECK ===== */
if (!isset($_SESSION['super_admin'])) {
    header("Location: login.php");
    exit;
}

/* ===== HANDLE DEPARTMENT MANAGEMENT FORM SUBMISSIONS ===== */
/* ===== HANDLE DEPARTMENT MANAGEMENT FORM SUBMISSIONS ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Add Department
    if (isset($_POST['add_department'])) {
        $dep_name = trim($_POST['department_name']);
        $secret_key = bin2hex(random_bytes(16));
        $stmt = $conn->prepare("INSERT INTO department_secrets (department, secret_key, is_active) VALUES (?, ?, 1)");
        $stmt->bind_param("ss", $dep_name, $secret_key);
        $stmt->execute();
    }

    // Update Department
    if (isset($_POST['update_department'])) {
        $dep_id = $_POST['dep_id'];
        $new_name = trim($_POST['department_name']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if (isset($_POST['regenerate_key'])) {
            $new_key = bin2hex(random_bytes(16));
            $stmt = $conn->prepare("UPDATE department_secrets SET department=?, is_active=?, secret_key=? WHERE id=?");
            $stmt->bind_param("sisi", $new_name, $is_active, $new_key, $dep_id);
        } else {
            $stmt = $conn->prepare("UPDATE department_secrets SET department=?, is_active=? WHERE id=?");
            $stmt->bind_param("sii", $new_name, $is_active, $dep_id);
        }
        $stmt->execute();
    }

    // DELETE Department
    if (isset($_POST['delete_department'])) {
        $dep_id = $_POST['dep_id'];
        $stmt = $conn->prepare("DELETE FROM department_secrets WHERE id=?");
        $stmt->bind_param("i", $dep_id);
        $stmt->execute();
    }

    header("Location: dashboard.php");
    exit;
}


/* ===== FETCH DEPARTMENTS FOR CARDS & MANAGEMENT ===== */
$departments = $conn->query("
    SELECT d.*, COUNT(a.id) AS access_count
    FROM department_secrets d
    LEFT JOIN audit_logs a ON d.department = a.department
    GROUP BY d.id
");

/* ===== FETCH AUDIT LOGS ===== */
$filter_department = $_GET['department'] ?? '';
$filter_admin      = $_GET['admin'] ?? '';

$query = "SELECT * FROM audit_logs WHERE 1=1";
$params = [];
$types = "";
if ($filter_department) { $query .= " AND department=?"; $params[] = $filter_department; $types.="s"; }
if ($filter_admin)      { $query .= " AND admin_email=?"; $params[] = $filter_admin; $types.="s"; }
$query .= " ORDER BY accessed_at DESC";

$stmt = $conn->prepare($query);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$logs = $stmt->get_result();

/* ===== FETCH DISTINCT DEPARTMENTS FOR FILTERS ===== */
$departments_res = $conn->query("SELECT DISTINCT department FROM department_secrets ORDER BY department ASC");
$dep_options = [];
while($d = $departments_res->fetch_assoc()) { $dep_options[] = $d['department']; }

/* ===== DEPARTMENT DATA WITH MODULES ===== */
$department_details = [
    'HR1' => [
        'title' => 'HUMAN RESOURCE 1',
        'subtitle' => 'Talent Acquisition & Workforce Entry',
        'color' => '#3b82f6',
        'icon' => 'fa-user-plus',
        'modules' => [
            'Applicant Management',
            'Recruitment Management',
            'New Hire Onboarding',
            'Performance Management (Initial)',
            'Social Recognition'
        ]
    ],
    'HR2' => [
        'title' => 'HUMAN RESOURCE 2',
        'subtitle' => 'Talent Development & Career Pathing',
        'color' => '#10b981',
        'icon' => 'fa-graduation-cap',
        'modules' => [
            'Competency Management',
            'Learning Management',
            'Training Management',
            'Succession Planning',
            'Employee Self-Service (ESS)'
        ]
    ],
    'HR3' => [
        'title' => 'HUMAN RESOURCE 3',
        'subtitle' => 'Workforce Operations & Time Management',
        'color' => '#8b5cf6',
        'icon' => 'fa-clock',
        'modules' => [
            'Time and Attendance System',
            'Shift and Schedule Management',
            'Timesheet Management',
            'Leave Management',
            'Claims and Reimbursement'
        ]
    ],
    'HR4' => [
        'title' => 'HUMAN RESOURCE 4',
        'subtitle' => 'Compensation & HR Intelligence',
        'color' => '#ef4444',
        'icon' => 'fa-chart-line',
        'modules' => [
            'Core Human Capital Management (HCM)',
            'Payroll Management',
            'Compensation Planning',
            'HR Analytics Dashboard',
            'HMO & Benefits Administration'
        ]
    ],
    'FIN1' => [
        'title' => 'FINANCIALS',
        'subtitle' => 'Financial Management System',
        'color' => '#f59e0b',
        'icon' => 'fa-money-bill-wave',
        'modules' => [
            'Disbursement',
            'Budget Management',
            'Collection',
            'General Ledger',
            'Accounts Payable / Accounts Receivables'
        ]
    ]
];



?>
<?php



// Total Departments
$totalDepartmentsRes = $conn->query("SELECT COUNT(*) as total FROM department_secrets");
$totalDepartments = $totalDepartmentsRes->fetch_assoc()['total'] ?? 0;

// Active Sessions (this assumes you have a table to track logins, else we can approximate)
$activeSessionsRes = $conn->query("SELECT COUNT(*) as total FROM super_admins WHERE last_login >= NOW() - INTERVAL 5 MINUTE");
$activeSessions = $activeSessionsRes->fetch_assoc()['total'] ?? 0;

// Today's Accesses
$todayAccessesRes = $conn->query("SELECT COUNT(*) as total FROM audit_logs WHERE DATE(accessed_at) = CURDATE()");
$todayAccesses = $todayAccessesRes->fetch_assoc()['total'] ?? 0;

// System Health (we can calculate % of active departments as a simple metric)
$activeDepartmentsRes = $conn->query("SELECT COUNT(*) as active FROM department_secrets WHERE is_active=1");
$activeDepartments = $activeDepartmentsRes->fetch_assoc()['active'] ?? 0;
$systemHealth = $totalDepartments > 0 ? round(($activeDepartments / $totalDepartments) * 100) : 0;
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Panel | Department Management</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --primary: #3b82f6;
            --secondary: #8b5cf6;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --dark: #1f2937;
            --light: #f9fafb;
        }

        * {
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        }

        body {
            background: linear-gradient(135deg, #f3f4f6 0%, #e5e7eb 100%);
            min-height: 100vh;
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .department-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            cursor: pointer;
        }

        .department-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            transition: width 0.3s ease;
        }

        .department-card:hover::before {
            width: 8px;
        }

        .department-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .module-tag {
            display: inline-block;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 20px;
            padding: 4px 12px;
            margin: 2px;
            font-size: 0.75rem;
            backdrop-filter: blur(4px);
            transition: all 0.2s ease;
        }

        .module-tag:hover {
            transform: scale(1.05);
            background: rgba(255, 255, 255, 0.3);
        }

        .tab-btn {
            position: relative;
            overflow: hidden;
            transition: all 0.3s ease;
        }

        .tab-btn::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 50%;
            width: 0;
            height: 3px;
            background: var(--primary);
            transition: all 0.3s ease;
            transform: translateX(-50%);
        }

        .tab-btn.active::after {
            width: 100%;
        }

        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .modal-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        .modal-content {
            transform: translateY(-20px);
            transition: transform 0.3s ease;
        }

        .modal-overlay.active .modal-content {
            transform: translateY(0);
        }

        .audit-row {
            transition: all 0.2s ease;
        }

        .audit-row:hover {
            background: rgba(59, 130, 246, 0.05);
        }

        .status-badge {
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .status-active {
            background: rgba(16, 185, 129, 0.1);
            color: #10b981;
        }

        .status-inactive {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
        }

        .secret-key {
            font-family: 'Courier New', monospace;
            background: rgba(0, 0, 0, 0.05);
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
        }
    </style>
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="text-gray-800">
    <!-- Header -->
    <header class="glass-card sticky top-0 z-50 mb-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center py-4">
                <div class="flex items-center space-x-4">
                    <div class="h-12 w-12 rounded-xl bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center shadow-lg">
                        <i class="fas fa-crown text-white text-xl"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">Super Admin Panel</h1>
                        <p class="text-sm text-gray-600">Welcome back, <span class="font-semibold text-blue-600"><?= htmlspecialchars($_SESSION['super_admin']) ?></span></p>
                    </div>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="hidden md:flex items-center space-x-6">
                        <div class="text-center">
                            <div class="text-xs text-gray-500">Last Activity</div>
                            <div class="text-sm font-semibold"><?= date('H:i') ?></div>
                        </div>
                        <div class="h-8 w-px bg-gray-300"></div>
                    </div>
                    <a href="logout.php" class="px-5 py-2.5 bg-gradient-to-r from-red-500 to-red-600 hover:from-red-600 hover:to-red-700 text-white rounded-xl font-medium transition-all duration-300 flex items-center space-x-2 shadow-lg hover:shadow-xl">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <!-- Stats Overview -->
       <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
    <div class="glass-card rounded-2xl p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm text-gray-600">Total Departments</p>
                <p class="text-3xl font-bold text-gray-900"><?= $totalDepartments ?></p>
            </div>
            <div class="h-12 w-12 rounded-xl bg-blue-100 flex items-center justify-center">
                <i class="fas fa-building text-blue-600 text-xl"></i>
            </div>
        </div>
    </div>
    <div class="glass-card rounded-2xl p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm text-gray-600">Active Sessions</p>
                <p class="text-3xl font-bold text-gray-900"><?= $activeSessions ?></p>
            </div>
            <div class="h-12 w-12 rounded-xl bg-green-100 flex items-center justify-center">
                <i class="fas fa-user-check text-green-600 text-xl"></i>
            </div>
        </div>
    </div>
    <div class="glass-card rounded-2xl p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm text-gray-600">Today's Accesses</p>
                <p class="text-3xl font-bold text-gray-900"><?= $todayAccesses ?></p>
            </div>
            <div class="h-12 w-12 rounded-xl bg-purple-100 flex items-center justify-center">
                <i class="fas fa-chart-line text-purple-600 text-xl"></i>
            </div>
        </div>
    </div>
    <div class="glass-card rounded-2xl p-6">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-sm text-gray-600">System Health</p>
                <p class="text-3xl font-bold text-gray-900"><?= $systemHealth ?>%</p>
            </div>
            <div class="h-12 w-12 rounded-xl bg-yellow-100 flex items-center justify-center">
                <i class="fas fa-heartbeat text-yellow-600 text-xl"></i>
            </div>
        </div>
    </div>
</div>


        <!-- Tabs Navigation -->
        <div class="mb-8">
            <div class="border-b border-gray-200">
                <nav class="-mb-px flex space-x-8">
                    <button onclick="showTab('dashboard')" id="btn-dashboard" class="tab-btn py-4 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-blue-300 active">
                        <i class="fas fa-th-large mr-2"></i>Dashboard
                    </button>
                    <button onclick="showTab('audit')" id="btn-audit" class="tab-btn py-4 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-blue-300">
                        <i class="fas fa-clipboard-list mr-2"></i>Audit Logs
                    </button>
                    <button onclick="showTab('manage')" id="btn-manage" class="tab-btn py-4 px-1 text-sm font-medium text-gray-500 hover:text-gray-700 border-b-2 border-transparent hover:border-blue-300">
                        <i class="fas fa-cog mr-2"></i>Manage Departments
                    </button>
                </nav>
            </div>
        </div>

        <!-- Dashboard Tab -->
        <div id="dashboard" class="tab-content active">
            <div class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-8">
                <?php
                while($row = $departments->fetch_assoc()):
                    $dept = $row['department'];
                    $details = $department_details[$dept] ?? [
                        'title' => $dept,
                        'subtitle' => 'Department',
                        'color' => '#6b7280',
                        'icon' => 'fa-building',
                        'modules' => []
                    ];
                ?>
                <div class="department-card glass-card rounded-2xl overflow-hidden shadow-lg"
                     style="border-left: 4px solid <?= $details['color'] ?>;"
                     <?= $row['is_active'] ? "onclick=\"go('{$dept}')\"" : '' ?>
                     data-department="<?= $dept ?>">
                    <div class="p-6">
                        <div class="flex items-start justify-between mb-4">
                            <div class="h-14 w-14 rounded-xl flex items-center justify-center text-white shadow-lg"
                                 style="background: linear-gradient(135deg, <?= $details['color'] ?> 0%, <?= $details['color'] ?>99 100%);">
                                <i class="fas <?= $details['icon'] ?> text-xl"></i>
                            </div>
                            <div class="text-right">
                                <div class="text-xs font-semibold px-3 py-1 rounded-full <?= $row['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                    <?= $row['is_active'] ? 'ACTIVE' : 'INACTIVE' ?>
                                </div>
                                <div class="text-sm text-gray-500 mt-1"><?= $row['access_count'] ?> accesses</div>
                            </div>
                        </div>

                        <h3 class="text-xl font-bold text-gray-900 mb-2"><?= htmlspecialchars($details['title']) ?></h3>
                        <p class="text-sm text-gray-600 mb-4"><?= htmlspecialchars($details['subtitle']) ?></p>

                        <div class="mb-6">
                            <div class="flex items-center text-sm text-gray-500 mb-2">
                                <i class="fas fa-cube mr-2"></i>
                                <span>Modules Included:</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach(array_slice($details['modules'], 0, 3) as $module): ?>
                                    <span class="module-tag" style="color: <?= $details['color'] ?>; border: 1px solid <?= $details['color'] ?>30;">
                                        <?= htmlspecialchars($module) ?>
                                    </span>
                                <?php endforeach; ?>
                                <?php if(count($details['modules']) > 3): ?>
                                    <span class="module-tag" style="color: <?= $details['color'] ?>; border: 1px solid <?= $details['color'] ?>30;">
                                        +<?= count($details['modules']) - 3 ?> more
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="flex justify-between items-center pt-4 border-t border-gray-100">
                            <button onclick="event.stopPropagation(); showModulesModal('<?= $dept ?>')"
                                    class="text-sm font-medium px-4 py-2 rounded-lg hover:bg-gray-100 transition-colors flex items-center space-x-2">
                                <i class="fas fa-eye"></i>
                                <span>View All Modules</span>
                            </button>
                            <button class="px-5 py-2 rounded-xl font-medium text-white transition-all duration-300 shadow-md hover:shadow-lg"
                                    style="background: linear-gradient(135deg, <?= $details['color'] ?> 0%, <?= $details['color'] ?>99 100%);"
                                    onclick="event.stopPropagation(); go('<?= $dept ?>')">
                                <i class="fas fa-arrow-right mr-2"></i>Access
                            </button>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>
        </div>

        <!-- Audit Logs Tab -->
        <div id="audit" class="tab-content hidden">
            <div class="glass-card rounded-2xl p-6 mb-8">
                <h3 class="text-lg font-bold text-gray-900 mb-4">Filter Audit Logs</h3>
                <form method="GET" class="flex flex-col md:flex-row gap-4">
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department</label>
                        <select name="department" class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                            <option value="">All Departments</option>
                            <?php foreach($dep_options as $d): ?>
                                <option value="<?= $d ?>" <?= $d==$filter_department?'selected':'' ?>><?= $d ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Admin Email</label>
                        <input type="text" name="admin" placeholder="Enter admin email"
                               value="<?= htmlspecialchars($filter_admin) ?>"
                               class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="px-6 py-3 bg-gradient-to-r from-blue-500 to-blue-600 hover:from-blue-600 hover:to-blue-700 text-white rounded-xl font-medium transition-all duration-300 shadow-md hover:shadow-lg flex items-center">
                            <i class="fas fa-filter mr-2"></i>Filter Results
                        </button>
                    </div>
                </form>
            </div>

            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="ui-table min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">ID</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Admin Email</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Department</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">IP Address</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Accessed At</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php while($row = $logs->fetch_assoc()): ?>
                            <tr class="audit-row hover:bg-blue-50">
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900"><?= $row['id'] ?></td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                    <div class="flex items-center">
                                        <div class="h-8 w-8 rounded-full bg-blue-100 flex items-center justify-center mr-3">
                                            <i class="fas fa-user text-blue-600 text-sm"></i>
                                        </div>
                                        <?= htmlspecialchars($row['admin_email']) ?>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php
                                    $deptColor = $department_details[$row['department']]['color'] ?? '#6b7280';
                                    ?>
                                    <span class="px-3 py-1 rounded-full text-xs font-semibold"
                                          style="background: <?= $deptColor ?>20; color: <?= $deptColor ?>;">
                                        <?= htmlspecialchars($row['department']) ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                    <code class="secret-key"><?= htmlspecialchars($row['ip_address']) ?></code>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                    <?= date('M d, Y H:i', strtotime($row['accessed_at'])) ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Manage Departments Tab -->
        <div id="manage" class="tab-content hidden">
            <!-- Add New Department Card -->
            <div class="glass-card rounded-2xl p-6 mb-8">
                <h3 class="text-lg font-bold text-gray-900 mb-4">Add New Department</h3>
                <form method="POST" class="flex flex-col md:flex-row gap-4 items-end">
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Department Name</label>
                        <input type="text" name="department_name" placeholder="Enter department name" required
                               class="w-full px-4 py-3 rounded-xl border border-gray-300 focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                    </div>
                    <button type="submit" name="add_department"
                            class="px-6 py-3 bg-gradient-to-r from-green-500 to-green-600 hover:from-green-600 hover:to-green-700 text-white rounded-xl font-medium transition-all duration-300 shadow-md hover:shadow-lg flex items-center">
                        <i class="fas fa-plus mr-2"></i>Add Department
                    </button>
                </form>
            </div>

            <!-- Existing Departments -->
            <div class="glass-card rounded-2xl overflow-hidden">
                <div class="p-6 border-b border-gray-200">
                    <h3 class="text-lg font-bold text-gray-900">Existing Departments</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="ui-table min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">ID</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Department</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Secret Key</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Status</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-semibold text-gray-700 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php
                            $departments_manage = $conn->query("SELECT * FROM department_secrets ORDER BY id ASC");
                            while($row = $departments_manage->fetch_assoc()):
                            ?>
                            <tr>
                                <form method="POST">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900">
                                        <?= $row['id'] ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <input type="text" name="department_name"
                                               value="<?= htmlspecialchars($row['department']) ?>" required
                                               class="px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all">
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="secret-key text-xs"><?= $row['secret_key'] ?></div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <label class="inline-flex items-center cursor-pointer">
                                            <input type="hidden" name="is_active" value="0">
                                            <input type="checkbox" name="is_active" value="1"
                                                   <?= $row['is_active']?'checked':'' ?>
                                                   class="sr-only peer">
                                            <div class="relative w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-green-500"></div>
                                            <span class="ml-3 text-sm font-medium text-gray-700">
                                                <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                                            </span>
                                        </label>
                                    </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium space-x-2">
    <div class="ui-actions"><input type="hidden" name="dep_id" value="<?= $row['id'] ?>">

    <button type="submit" name="update_department"
            class="ui-action ui-action-edit px-4 py-2 bg-blue-100 text-blue-700 hover:bg-blue-200 rounded-lg font-medium transition-colors" data-ui-action="edit" aria-label="Edit department" title="Edit department">
        <i data-lucide="pencil" aria-hidden="true"></i>Update
    </button>

    <button type="submit" name="regenerate_key"
            class="px-4 py-2 bg-yellow-100 text-yellow-700 hover:bg-yellow-200 rounded-lg font-medium transition-colors">
        <i class="fas fa-key mr-1"></i>Regenerate Key
    </button>

 <button type="button" onclick="openDeleteModal(<?= $row['id'] ?>)"
        class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" aria-label="Delete department" title="Delete department">
    <i data-lucide="trash-2" aria-hidden="true"></i><span class="sr-only">Delete department</span>
</button></div>

</td>

                                </form>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>


    </main>
    <script>
function openDeleteModal(depId) {
    document.getElementById('deleteDepId').value = depId;
    document.getElementById('deleteModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('deleteModal').classList.add('hidden');
}

// Optional: close modal on clicking outside the box
window.addEventListener('click', function(e) {
    const modal = document.getElementById('deleteModal');
    if (e.target === modal) closeModal();
});
</script>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="ui-modal fixed inset-0 bg-black/50 flex items-center justify-center hidden z-50" data-ui-modal aria-labelledby="deleteModalTitle" role="dialog" aria-modal="true" tabindex="-1">
    <div class="ui-modal-panel bg-white rounded-xl shadow-lg w-96">
        <div class="p-6 border-b">
            <h3 class="ui-modal-header text-lg font-semibold text-gray-900" id="deleteModalTitle">Delete department?</h3>
        </div>
        <div class="p-6">
            <p class="text-gray-700 mb-4">Are you sure you want to delete this department? This action cannot be undone.</p>
            <form method="POST" id="deleteForm">
                <input type="hidden" name="dep_id" id="deleteDepId">
                <div class="ui-modal-footer flex justify-end space-x-2">
                    <button type="button" onclick="closeModal()"
                            class="ui-button ui-button-secondary px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200" data-ui-modal-close>Cancel</button>
                    <button type="submit" name="delete_department"
                            class="ui-button ui-button-danger px-4 py-2 bg-red-100 text-red-700 rounded-lg hover:bg-red-200">Delete</button>
                </div>
            </form>
        </div>
    </div>
</div>

    <!-- Modules Modal -->
    <div id="modulesModal" class="ui-modal modal-overlay" data-ui-modal aria-labelledby="modalTitle" role="dialog" aria-modal="true" tabindex="-1">
        <div class="ui-modal-panel modal-content w-full max-w-2xl mx-4">
            <div class="glass-card rounded-2xl overflow-hidden shadow-2xl">
                <div class="p-6 border-b border-gray-200 flex justify-between items-center">
                    <h3 id="modalTitle" class="ui-modal-header text-xl font-bold text-gray-900"></h3>
                    <button onclick="closeModulesModal()" class="ui-button ui-button-secondary text-gray-400 hover:text-gray-600 transition-colors" data-ui-modal-close type="button" aria-label="Close dialog" title="Close dialog">
                        <i class="fas fa-times text-2xl"></i>
                    </button>
                </div>
                <div class="p-6">
                    <p id="modalSubtitle" class="text-gray-600 mb-6"></p>
                    <div id="modulesList" class="space-y-3"></div>
                </div>
                <div class="ui-modal-footer p-6 border-t border-gray-200 flex justify-end">
                    <button onclick="closeModulesModal()" class="ui-button ui-button-secondary px-5 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-800 rounded-xl font-medium transition-colors" data-ui-modal-close type="button">
                        Close
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Tab switching
        function showTab(tab) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.add('hidden');
                content.classList.remove('active');
            });

            // Remove active class from all buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
                btn.classList.remove('border-blue-500', 'text-blue-600');
                btn.classList.add('text-gray-500');
            });

            // Show selected tab
            const selectedTab = document.getElementById(tab);
            selectedTab.classList.remove('hidden');
            selectedTab.classList.add('active');

            // Activate selected button
            const selectedBtn = document.getElementById('btn-' + tab);
            selectedBtn.classList.add('active', 'border-blue-500', 'text-blue-600');
            selectedBtn.classList.remove('text-gray-500');
        }

        // Navigation function
        function go(dep) {
            window.location.href = "go_department.php?dep=" + dep;
        }

        // Modules Modal functions
        function showModulesModal(department) {
            const details = <?= json_encode($department_details) ?>[department] || {
                title: department,
                subtitle: 'Department',
                modules: ['No modules information available']
            };

            document.getElementById('modalTitle').textContent = details.title;
            document.getElementById('modalSubtitle').textContent = details.subtitle;

            const modulesList = document.getElementById('modulesList');
            modulesList.innerHTML = '';

            details.modules.forEach(module => {
                const moduleItem = document.createElement('div');
                moduleItem.className = 'flex items-start space-x-3';
                moduleItem.innerHTML = `
                    <div class="h-6 w-6 rounded-lg flex items-center justify-center mt-0.5"
                         style="background: ${details.color}20; color: ${details.color};">
                        <i class="fas fa-check text-xs"></i>
                    </div>
                    <div>
                        <p class="text-gray-800 font-medium">${module}</p>
                    </div>
                `;
                modulesList.appendChild(moduleItem);
            });

            document.getElementById('modulesModal').classList.add('active');
        }

        function closeModulesModal() {
            document.getElementById('modulesModal').classList.remove('active');
        }

        // Close modal when clicking outside
        document.getElementById('modulesModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModulesModal();
            }
        });

        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModulesModal();
            }
        });

        // Initialize first tab as active
        document.addEventListener('DOMContentLoaded', function() {
            showTab('dashboard');
        });
    </script>
</body>
</html>
