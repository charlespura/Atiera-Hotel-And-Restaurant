<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Include heartbeat file
require_once __DIR__ . '/../../config/heartbeat.php';
updateModuleHeartbeat('HR3 Dashboard');

// ==========================
// SESSION DATA
// ==========================
$userId     = $_SESSION['user_id'] ?? null;
$employeeId = $_SESSION['employee_id'] ?? null;
$roles      = $_SESSION['roles'] ?? 'Employee';

// ==========================
// RBAC: pick the dashboard view from permissions, not the role name.
//   attendance.view scope all → organisation view, department → department view, own → personal view.
// $roles below is only this page's view switch. Without loaded permissions (migration not
// imported) the original role-name behaviour is kept.
// ==========================
require_once __DIR__ . '/../../app/Support/hr.php';
$canSeeSalaryTotals = in_array($roles, ['Admin', 'Manager'], true);
if (!empty($_SESSION['permissions'])) {
    $dashboardScope = hr_scope('attendance.view');
    $roles = $dashboardScope === 'all' ? 'Admin' : ($dashboardScope === 'department' ? 'Manager' : 'Employee');
    // Salary totals are sensitive: only for people allowed to see salaries beyond their own.
    $canSeeSalaryTotals = hr_scope_at_least('employee.sensitive.view', 'department');
}

// ==========================
// CONNECT TO BOTH DATABASES
// ==========================
include __DIR__ . '/../../config/database/employee.php'; // employees DB
$empConn = $conn;

include __DIR__ . '/../../config/database/main.php';    // shifts/attendance DB
$shiftConn = $conn;

// ==========================
// GET MANAGER DEPARTMENT
// ==========================
$userDeptId = null;
if ($roles === 'Manager' && !empty($employeeId)) {
    $stmt = $empConn->prepare("SELECT department_id FROM employees WHERE employee_id = ? LIMIT 1");
    $stmt->bind_param("s", $employeeId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $userDeptId = $row['department_id'];
    }
    $stmt->close();
}

// ==========================
// HELPER: DEPARTMENT FILTERS
// ==========================
$deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
    : "";

// ==========================
// EMPLOYEES SUMMARY
// ==========================
$totalEmployees  = $empConn->query("
    SELECT COUNT(*) AS c FROM employees e WHERE 1=1" . 
    ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['c'] ?? 0;

$activeEmployees = $empConn->query("
    SELECT COUNT(*) AS c FROM employees e WHERE e.status = 1" . 
    ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['c'] ?? 0;

$onLeaveEmployees = $empConn->query("
    SELECT COUNT(*) AS c FROM employees e WHERE e.status = 2" . 
    ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['c'] ?? 0;

$inactiveEmployees = $empConn->query("
    SELECT COUNT(*) AS c FROM employees e WHERE e.status NOT IN (1,2)" . 
    ($roles === 'Manager' ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['c'] ?? 0;

// ==========================
// DEPARTMENT STATS
// ==========================
$departmentStats = $empConn->query("
    SELECT d.name, COUNT(e.employee_id) as emp_count
    FROM departments d
    LEFT JOIN employees e ON e.department_id = d.department_id
    GROUP BY d.department_id
    ORDER BY emp_count DESC
    LIMIT 5
");

// ==========================
// CLAIMS SUMMARY
// ==========================
$claimsData = $shiftConn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN c.status NOT IN ('Cancelled', 'Rejected') THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN c.status IN ('Pending', 'Initiated', 'Submitted') THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN c.status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN c.status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN c.status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
        IFNULL(SUM(c.total_amount),0) as total_amount,
        IFNULL(SUM(CASE WHEN c.status = 'Approved' THEN c.total_amount ELSE 0 END),0) as approved_amount
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc();

$totalClaims = $claimsData['total'] ?? 0;
$activeClaims = $claimsData['active'] ?? 0;
$pendingClaims = $claimsData['pending'] ?? 0;
$approvedClaims = $claimsData['approved'] ?? 0;
$rejectedClaims = $claimsData['rejected'] ?? 0;
$cancelledClaims = $claimsData['cancelled'] ?? 0;
$totalClaimsAmount = $claimsData['total_amount'] ?? 0;
$approvedClaimsAmount = $claimsData['approved_amount'] ?? 0;

// ==========================
// LEAVE SUMMARY
// ==========================
$leaveData = $shiftConn->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN lr.status = 'Pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN lr.status = 'Approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN lr.status = 'Rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN lr.status = 'Cancelled' THEN 1 ELSE 0 END) as cancelled,
        IFNULL(SUM(lr.total_days),0) as total_days
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc();

$totalLeave = $leaveData['total'] ?? 0;
$pendingLeave = $leaveData['pending'] ?? 0;
$approvedLeave = $leaveData['approved'] ?? 0;
$rejectedLeave = $leaveData['rejected'] ?? 0;
$cancelledLeave = $leaveData['cancelled'] ?? 0;
$totalLeaveDays = $leaveData['total_days'] ?? 0;

// ==========================
// ATTENDANCE / ANOMALIES
// ==========================
$totalAnomalies = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM attendance_anomalies aa
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = aa.employee_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['c'] ?? 0;

$criticalAnomalies = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM attendance_anomalies aa
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = aa.employee_id
    WHERE aa.anomaly_score >= 70 $deptFilter
")->fetch_assoc()['c'] ?? 0;

$totalAttendance = $shiftConn->query("
    SELECT COUNT(*) AS c
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.user_id = a.user_id
    WHERE 1=1 $deptFilter
")->fetch_assoc()['c'] ?? 0;

$attendanceToday = $shiftConn->query("
    SELECT COUNT(DISTINCT a.user_id) AS c
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.user_id = a.user_id
    WHERE DATE(a.clock_in) = CURDATE() $deptFilter
")->fetch_assoc()['c'] ?? 0;

$avgHoursToday = $shiftConn->query("
    SELECT IFNULL(AVG(a.hours_worked),0) AS avg_hours
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.user_id = a.user_id
    WHERE DATE(a.clock_in) = CURDATE() $deptFilter
")->fetch_assoc()['avg_hours'] ?? 0;

// ==========================
// WEEKLY ATTENDANCE TREND - FIXED
// ==========================
$chartLabels = [];
$chartCounts = [];

$attendanceQuery = $shiftConn->query("
    SELECT 
        DATE(a.clock_in) AS d, 
        COUNT(DISTINCT a.user_id) AS unique_employees
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.user_id = a.user_id
    WHERE a.clock_in >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND a.clock_in < CURDATE()
    AND 1=1 $deptFilter
    GROUP BY DATE(a.clock_in)
    ORDER BY d ASC
");

if ($attendanceQuery && $attendanceQuery->num_rows > 0) {
    while ($row = $attendanceQuery->fetch_assoc()) {
        $chartLabels[] = date('M d', strtotime($row['d']));
        $chartCounts[] = (int)$row['unique_employees'];
    }
} else {
    // Fallback data for the last 7 days
    for ($i = 6; $i >= 0; $i--) {
        $chartLabels[] = date('M d', strtotime("-$i days"));
        $chartCounts[] = 0;
    }
}

// ==========================
// CLAIMS TREND (Last 7 days)
// ==========================
$claimsTrendData = [];
$claimsTrendLabels = [];

$claimsTrendQuery = $shiftConn->query("
    SELECT 
        DATE(c.created_at) AS claim_date, 
        c.status, 
        COUNT(*) AS total
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE c.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
    AND 1=1 $deptFilter
    GROUP BY DATE(c.created_at), c.status
    ORDER BY DATE(c.created_at) ASC
");

if ($claimsTrendQuery) {
    while ($row = $claimsTrendQuery->fetch_assoc()) {
        $date = $row['claim_date'];
        $status = $row['status'];
        $total = (int)$row['total'];
        
        if (!in_array($date, $claimsTrendLabels)) {
            $claimsTrendLabels[] = $date;
        }
        
        if (!isset($claimsTrendData[$status])) {
            $claimsTrendData[$status] = [];
        }
        $claimsTrendData[$status][$date] = $total;
    }
}

// ==========================
// LEAVE TREND (Monthly)
// ==========================
$leaveMonths = [];
$leaveCounts = [];
$leaveDays = [];

$monthlyLeaveQuery = $shiftConn->query("
    SELECT 
        DATE_FORMAT(lr.created_at, '%Y-%m') as month,
        COUNT(*) as total_requests,
        SUM(lr.total_days) as total_days
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE lr.created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    AND 1=1 $deptFilter
    GROUP BY DATE_FORMAT(lr.created_at, '%Y-%m')
    ORDER BY month ASC
    LIMIT 6
");

if ($monthlyLeaveQuery) {
    while ($row = $monthlyLeaveQuery->fetch_assoc()) {
        $leaveMonths[] = date('M Y', strtotime($row['month'] . '-01'));
        $leaveCounts[] = (int)$row['total_requests'];
        $leaveDays[] = (float) $row['total_days'];
    }
}

// ==========================
// SALARY SUMMARY
// ==========================
$totalSalary = $empConn->query("
    SELECT IFNULL(SUM(salary_amount),0) AS s
    FROM employees e
    " . ($roles === 'Manager' && $userDeptId ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['s'] ?? 0;

$avgSalary = $empConn->query("
    SELECT IFNULL(AVG(salary_amount),0) AS avg
    FROM employees e
    " . ($roles === 'Manager' && $userDeptId ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "")
)->fetch_assoc()['avg'] ?? 0;

// ==========================
// RECENT EMPLOYEES
// ==========================
$recentEmployees = $empConn->query("
    SELECT employee_code, first_name, last_name, hire_date, salary_amount, status
    FROM employees e
    " . ($roles === 'Manager' && $userDeptId ? "WHERE e.department_id = '".$empConn->real_escape_string($userDeptId)."'" : "") . "
    ORDER BY created_at DESC
    LIMIT 5
");

// ==========================
// RECENT ACTIVITY
// ==========================
$recentActivity = $shiftConn->query("
    (SELECT 
        'claim' as type,
        c.created_at as date,
        CONCAT(e.first_name, ' ', e.last_name) as employee,
        CONCAT('Submitted claim - ', c.currency_code, ' ', FORMAT(c.total_amount, 0)) as description,
        c.status
    FROM claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    WHERE 1=1 $deptFilter
    ORDER BY c.created_at DESC
    LIMIT 3)
    UNION ALL
    (SELECT 
        'leave' as type,
        lr.created_at as date,
        CONCAT(e.first_name, ' ', e.last_name) as employee,
        CONCAT('Requested ', lr.total_days, ' days leave') as description,
        lr.status
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    WHERE 1=1 $deptFilter
    ORDER BY lr.created_at DESC
    LIMIT 3)
    UNION ALL
    (SELECT 
        'attendance' as type,
        a.clock_in as date,
        CONCAT(e.first_name, ' ', e.last_name) as employee,
        CONCAT('Clocked in at ', TIME_FORMAT(a.clock_in, '%h:%i %p')) as description,
        'Present' as status
    FROM attendance a
    JOIN hr3_employeedbhr3.employees e ON e.user_id = a.user_id
    WHERE 1=1 $deptFilter
    ORDER BY a.clock_in DESC
    LIMIT 3)
    ORDER BY date DESC
    LIMIT 7
");

// ==========================
// TOP PERFORMERS (by attendance)
// ==========================
$topPerformers = $shiftConn->query("
    SELECT 
        e.first_name,
        e.last_name,
        COUNT(a.attendance_id) as attendance_count
    FROM hr3_employeedbhr3.employees e
    LEFT JOIN attendance a ON a.user_id = e.user_id 
        AND a.clock_in >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    WHERE 1=1 $deptFilter
    GROUP BY e.employee_id
    HAVING attendance_count > 0
    ORDER BY attendance_count DESC
    LIMIT 5
");

// ==========================
// UPCOMING LEAVE
// ==========================
$upcomingLeave = $shiftConn->query("
    SELECT 
        lr.start_date,
        lr.total_days,
        lt.leave_name,
        CONCAT(e.first_name, ' ', e.last_name) as employee_name
    FROM leave_requests lr
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = lr.employee_id
    JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
    WHERE lr.start_date >= CURDATE()
    AND lr.status = 'Approved'
    AND 1=1 $deptFilter
    ORDER BY lr.start_date ASC
    LIMIT 5
");

?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>HR3 Dashboard</title>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="icon" type="image/png" href="<?= hr3_url() ?>/picture/logo2.png" />
<style>
    /* Dashboard card reveal animation (scroll + hover) */
    .dash-reveal {
        opacity: 0;
        transform: translateY(14px) scale(0.985);
        transition:
            opacity 520ms cubic-bezier(0.21, 1, 0.32, 1),
            transform 520ms cubic-bezier(0.21, 1, 0.32, 1);
        will-change: opacity, transform;
    }

    .dash-reveal.dash-reveal--in {
        opacity: 1;
        transform: translateY(0) scale(1);
    }

    /* Subtle lift on hover (only after reveal) */
    .dash-reveal.dash-reveal--in.dash-reveal--card:hover {
        transform: translateY(-3px) scale(1.01);
    }

    /* Stat card shine on reveal / hover */
    .dash-stat-card {
        position: relative;
        overflow: hidden;
    }
    .dash-stat-card::after {
        content: "";
        position: absolute;
        top: -20%;
        left: -60%;
        width: 45%;
        height: 140%;
        transform: skewX(-18deg) translateX(-120%);
        background: linear-gradient(
            90deg,
            rgba(255, 255, 255, 0) 0%,
            rgba(255, 255, 255, 0.45) 50%,
            rgba(255, 255, 255, 0) 100%
        );
        pointer-events: none;
        opacity: 0;
    }
    .dash-stat-card.dash-reveal--in::after {
        opacity: 0.55;
        animation: dashShine 900ms cubic-bezier(0.21, 1, 0.32, 1) 1;
    }
    .dash-stat-card:hover::after {
        opacity: 0.65;
        animation: dashShine 900ms cubic-bezier(0.21, 1, 0.32, 1) 1;
    }
    @keyframes dashShine {
        0% { transform: skewX(-18deg) translateX(-120%); }
        100% { transform: skewX(-18deg) translateX(360%); }
    }

    @media (prefers-reduced-motion: reduce) {
        .dash-reveal,
        .dash-reveal.dash-reveal--in {
            opacity: 1 !important;
            transform: none !important;
            transition: none !important;
        }
        .dash-stat-card::after {
            display: none !important;
            animation: none !important;
        }
    }
</style>
<script>
    // Shared (Admin/Manager + Employee) dashboard reveal
    window.__hr3DashboardRevealInit = false;
    window.initHr3DashboardReveal = function initHr3DashboardReveal() {
        if (window.__hr3DashboardRevealInit) return;
        window.__hr3DashboardRevealInit = true;

        const main = document.querySelector('main');
        if (!main) return;

        const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        const selectors = [
            // Top stat cards (anchors)
            'a.bg-white.shadow-lg.rounded-2xl.p-6',
            // Standard cards
            'div.bg-white.rounded-2xl.shadow.p-6',
            'div.bg-white.shadow-lg.rounded-2xl.p-6',
            // Gradient welcome card (employee view)
            'div.bg-gradient-to-r.rounded-2xl.p-8'
        ];

        const targets = Array.from(main.querySelectorAll(selectors.join(',')));
        if (targets.length === 0) return;

        targets.forEach((el, idx) => {
            el.classList.add('dash-reveal');
            if (el.tagName === 'A' || el.classList.contains('shadow-lg')) {
                el.classList.add('dash-reveal--card');
            }
            const delay = Math.min(idx * 35, 220);
            el.style.transitionDelay = `${delay}ms`;
        });

        function formatCount(value, el) {
            const prefix = el.getAttribute('data-countup-prefix') || '';
            const suffix = el.getAttribute('data-countup-suffix') || '';
            const decimalsAttr = el.getAttribute('data-countup-decimals');
            const decimals = decimalsAttr !== null ? Math.max(0, Math.min(6, parseInt(decimalsAttr, 10) || 0)) : 0;
            const format = el.getAttribute('data-countup-format') || '';

            let out = '';
            if (format === 'currency0') {
                out = Math.round(value).toLocaleString('en-US');
            } else if (decimals > 0) {
                out = value.toFixed(decimals);
            } else {
                out = Math.round(value).toLocaleString('en-US');
            }
            return `${prefix}${out}${suffix}`;
        }

        function animateCountupWithin(container) {
            const nodes = Array.from(container.querySelectorAll('[data-countup][data-countup-to]'));
            if (nodes.length === 0) return;

            for (const el of nodes) {
                if (el.__countedUp) continue;
                el.__countedUp = true;

                const to = parseFloat(el.getAttribute('data-countup-to') || '0');
                const isNumber = Number.isFinite(to);
                if (!isNumber) continue;

                const duration = 650;
                const start = performance.now();
                const from = 0;

                const tick = (now) => {
                    const t = Math.min(1, (now - start) / duration);
                    // easeOutCubic
                    const eased = 1 - Math.pow(1 - t, 3);
                    const current = from + (to - from) * eased;
                    el.textContent = formatCount(current, el);
                    if (t < 1) requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
            }
        }

        if (prefersReducedMotion || !('IntersectionObserver' in window)) {
            targets.forEach((el) => {
                el.classList.add('dash-reveal--in');
                animateCountupWithin(el);
            });
            return;
        }

        const io = new IntersectionObserver((entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    entry.target.classList.add('dash-reveal--in');
                    animateCountupWithin(entry.target);
                    io.unobserve(entry.target);
                }
            }
        }, { threshold: 0.12, rootMargin: '0px 0px -10% 0px' });

        targets.forEach((el) => io.observe(el));
    };
</script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-100">
<div class="flex h-full">

    <!-- SIDEBAR -->
    <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

    <!-- MAIN CONTENT -->
    <div class="flex-1 flex flex-col overflow-y-auto">
        <main class="p-6 space-y-8">

         <!-- Header -->
<div class="flex items-center justify-between border-b ">
    <div>
        <h2 class="text-2xl font-semibold text-gray-800" id="main-content-title">
            <?= $roles === 'Admin' ? 'HR Dashboard' : ($roles === 'Manager' ? 'Department Dashboard' : 'My Dashboard') ?>
        </h2>
    </div>
    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
</div>

<?php include __DIR__ . '/../../resources/views/partials/hr-overview.php'; // HR1–HR4 cards, by permission ?>

<?php if (in_array($roles, ['Admin', 'Manager'])): ?>

<!-- ==================== STATS CARDS ==================== -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 gap-6 mt-6">

    <!-- Card: Total Employees -->
    <a href="<?= hr3_url() ?>/employee/employee.php"
       class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
              hover:bg-blue-50 transition duration-200 border-l-4 border-transparent">
        <div>
            <h3 class="text-gray-500 text-xs uppercase tracking-wider">Total Employees</h3>
            <p class="text-2xl font-bold text-gray-800 mt-1" data-countup data-countup-to="<?= (int)$totalEmployees ?>"><?= $totalEmployees ?></p>
            <p class="text-xs text-green-600 mt-1" data-countup data-countup-to="<?= (int)$activeEmployees ?>" data-countup-suffix=" active"><?= $activeEmployees ?> active</p>
        </div>
        <i data-lucide="users" class="w-10 h-10 text-blue-500 transition-transform duration-200 group-hover:scale-110"></i>
    </a>

    <!-- Card: Attendance Today -->
    <a href="<?= hr3_url() ?>/timeAndattendance/time.php"
       class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
              hover:bg-green-50 transition duration-200 border-l-4 border-transparent">
        <div>
            <h3 class="text-gray-500 text-xs uppercase tracking-wider">Attendance Today</h3>
            <p class="text-2xl font-bold text-gray-800 mt-1" data-countup data-countup-to="<?= (int)$attendanceToday ?>"><?= $attendanceToday ?></p>
            <p class="text-xs text-gray-500 mt-1" data-countup data-countup-to="<?= (float)number_format((float)$avgHoursToday, 1, '.', '') ?>" data-countup-decimals="1" data-countup-prefix="Avg: " data-countup-suffix=" hrs">Avg: <?= number_format($avgHoursToday, 1) ?> hrs</p>
        </div>
        <i data-lucide="check-circle" class="w-10 h-10 text-green-500 transition-transform duration-200 group-hover:scale-110"></i>
    </a>

    <!-- Card: Active Claims -->
    <a href="<?= hr3_url() ?>/claims/viewAssignClaim.php"
       class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
              hover:bg-amber-50 transition duration-200 border-l-4 border-transparent">
        <div>
            <h3 class="text-gray-500 text-xs uppercase tracking-wider">Active Claims</h3>
            <p class="text-2xl font-bold text-gray-800 mt-1" data-countup data-countup-to="<?= (int)$activeClaims ?>"><?= $activeClaims ?></p>
            <p class="text-xs text-amber-600 mt-1" data-countup data-countup-to="<?= (float)$totalClaimsAmount ?>" data-countup-prefix="₱" data-countup-suffix=" total" data-countup-format="currency0">₱<?= number_format($totalClaimsAmount, 0) ?> total</p>
        </div>
        <i data-lucide="file-text" class="w-10 h-10 text-amber-500 transition-transform duration-200 group-hover:scale-110"></i>
    </a>

    <!-- Card: Leave Requests -->
    <a href="<?= hr3_url() ?>/leave/assignLeave.php"
       class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
              hover:bg-purple-50 transition duration-200 border-l-4 border-transparent">
        <div>
            <h3 class="text-gray-500 text-xs uppercase tracking-wider">Leave Requests</h3>
            <p class="text-2xl font-bold text-gray-800 mt-1" data-countup data-countup-to="<?= (int)$totalLeave ?>"><?= $totalLeave ?></p>
            <p class="text-xs text-purple-600 mt-1" data-countup data-countup-to="<?= (int)$pendingLeave ?>" data-countup-suffix=" pending"><?= $pendingLeave ?> pending</p>
        </div>
        <i data-lucide="calendar" class="w-10 h-10 text-purple-500 transition-transform duration-200 group-hover:scale-110"></i>
    </a>

    <!-- Card: Anomalies -->
    <a href="<?= hr3_url() ?>/timeAndattendance/timeAnomaly.php"
       class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
              hover:bg-red-50 transition duration-200 border-l-4 border-transparent">
        <div>
            <h3 class="text-gray-500 text-xs uppercase tracking-wider">Anomalies</h3>
            <p class="text-2xl font-bold text-gray-800 mt-1" data-countup data-countup-to="<?= (int)$totalAnomalies ?>"><?= $totalAnomalies ?></p>
            <p class="text-xs text-red-600 mt-1" data-countup data-countup-to="<?= (int)$criticalAnomalies ?>" data-countup-suffix=" critical"><?= $criticalAnomalies ?> critical</p>
        </div>
        <i data-lucide="alert-triangle" class="w-10 h-10 text-red-500 transition-transform duration-200 group-hover:scale-110"></i>
    </a>

    <!-- Card: Total Salary (RBAC: employee.sensitive.view at department or all scope) -->
    <?php if ($canSeeSalaryTotals): ?>
    <a href="<?= hr3_url() ?>/employee/employee.php"
       class="dash-stat-card group block bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between 
              hover:bg-indigo-50 transition duration-200 border-l-4 border-transparent">
        <div>
            <h3 class="text-gray-500 text-xs uppercase tracking-wider">Total Salary</h3>
            <p class="text-2xl font-bold text-gray-800 mt-1" data-countup data-countup-to="<?= (float)number_format(((float)$totalSalary/1000000), 1, '.', '') ?>" data-countup-decimals="1" data-countup-prefix="₱" data-countup-suffix="M">₱<?= number_format($totalSalary/1000000, 1) ?>M</p>
            <p class="text-xs text-gray-500 mt-1" data-countup data-countup-to="<?= (float)number_format(((float)$avgSalary/1000), 0, '.', '') ?>" data-countup-decimals="0" data-countup-prefix="Avg: ₱" data-countup-suffix="k">Avg: ₱<?= number_format($avgSalary/1000, 0) ?>k</p>
        </div>
        <i data-lucide="wallet" class="w-10 h-10 text-indigo-500 transition-transform duration-200 group-hover:scale-110"></i>
    </a>
    <?php endif; ?>

</div>

<!-- ==================== CHARTS ROW 1 ==================== -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
    
    <!-- Weekly Attendance Trend - FIXED -->
    <div class="bg-white rounded-2xl shadow p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-semibold text-gray-800">📈 Weekly Attendance Trend</h3>
            <span class="text-xs bg-blue-100 text-blue-800 px-3 py-1 rounded-full">
                Last 7 days
            </span>
        </div>
        <div style="height: 200px;">
            <canvas id="attendanceChart"></canvas>
        </div>
    </div>

    <!-- Department Distribution -->
    <div class="bg-white rounded-2xl shadow p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-semibold text-gray-800">🏢 Department Distribution</h3>
            <!-- <a href="<?= hr3_url() ?>/employee/department.php" class="text-xs text-blue-600 hover:underline">View all</a> -->
        </div>
        <div class="space-y-3">
            <?php 
            $maxCount = 0;
            $deptData = [];
            if ($departmentStats) {
                while($dept = $departmentStats->fetch_assoc()) {
                    $deptData[] = $dept;
                    if($dept['emp_count'] > $maxCount) $maxCount = $dept['emp_count'];
                }
            }
            $colors = ['bg-blue-500', 'bg-green-500', 'bg-amber-500', 'bg-purple-500', 'bg-pink-500'];
            $i = 0;
            foreach($deptData as $dept): 
            ?>
            <div>
                <div class="flex justify-between text-sm mb-1">
                    <span class="font-medium text-gray-700"><?= htmlspecialchars($dept['name'] ?? 'Unknown') ?></span>
                    <span class="text-gray-600"><?= $dept['emp_count'] ?? 0 ?> employees</span>
                </div>
                <div class="w-full bg-gray-200 rounded-full h-2">
                    <div class="<?= $colors[$i % 5] ?> h-2 rounded-full" style="width: <?= $maxCount > 0 ? (($dept['emp_count'] ?? 0)/$maxCount)*100 : 0 ?>%"></div>
                </div>
            </div>
            <?php $i++; endforeach; ?>
        </div>
    </div>
</div>

<!-- ==================== CHARTS ROW 2 ==================== -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    
    <!-- Leave Status - Donut -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-2">🍃 Leave Status</h3>
        <div class="flex justify-center" style="height: 150px;">
            <canvas id="donutLeave"></canvas>
        </div>
        <div class="grid grid-cols-3 gap-2 mt-4 text-center text-xs">
            <div><span class="inline-block w-2 h-2 bg-yellow-400 rounded-full mr-1"></span> Pending: <?= $pendingLeave ?></div>
            <div><span class="inline-block w-2 h-2 bg-green-500 rounded-full mr-1"></span> Approved: <?= $approvedLeave ?></div>
            <div><span class="inline-block w-2 h-2 bg-red-500 rounded-full mr-1"></span> Rejected: <?= $rejectedLeave ?></div>
        </div>
    </div>

    <!-- Anomaly vs Normal -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-2">⚠️ Attendance Health</h3>
        <div class="flex justify-center" style="height: 150px;">
            <canvas id="pieAnomaly"></canvas>
        </div>
        <div class="flex justify-center mt-4 space-x-4 text-xs">
            <div><span class="inline-block w-2 h-2 bg-blue-500 rounded-full mr-1"></span> Normal: <?= max(0, $totalAttendance - $totalAnomalies) ?></div>
            <div><span class="inline-block w-2 h-2 bg-red-500 rounded-full mr-1"></span> Anomalies: <?= $totalAnomalies ?></div>
        </div>
    </div>

    <!-- Employee Status -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-2">👥 Employee Status</h3>
        <div class="flex justify-center" style="height: 150px;">
            <canvas id="barStatus"></canvas>
        </div>
        <div class="grid grid-cols-3 gap-2 mt-4 text-center text-xs">
            <div><span class="inline-block w-2 h-2 bg-green-500 rounded-full mr-1"></span> Active: <?= $activeEmployees ?></div>
            <div><span class="inline-block w-2 h-2 bg-blue-500 rounded-full mr-1"></span> On Leave: <?= $onLeaveEmployees ?></div>
            <div><span class="inline-block w-2 h-2 bg-gray-500 rounded-full mr-1"></span> Inactive: <?= $inactiveEmployees ?></div>
        </div>
    </div>
</div>

<!-- ==================== CHARTS ROW 3 ==================== -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    
    <!-- Claims Trend Line Chart -->
    <div class="bg-white rounded-2xl shadow p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-semibold text-gray-800">💰 Claims Over Time</h3>
            <span class="text-xs bg-green-100 text-green-800 px-3 py-1 rounded-full">
                ₱<?= number_format($approvedClaimsAmount, 0) ?> approved
            </span>
        </div>
        <div style="height: 200px;">
            <canvas id="claimsLineChart"></canvas>
        </div>
    </div>

    <!-- Monthly Leave Trend -->
    <div class="bg-white rounded-2xl shadow p-6">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-semibold text-gray-800">📊 Monthly Leave Trend</h3>
            <span class="text-xs bg-purple-100 text-purple-800 px-3 py-1 rounded-full">
                <?= array_sum($leaveDays) ?> total days
            </span>
        </div>
        <div style="height: 200px;">
            <canvas id="leaveTrendChart"></canvas>
        </div>
    </div>
</div>

<!-- ==================== RECENT ACTIVITY & TOP PERFORMERS ==================== -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    
    <!-- Recent Activity Feed -->
    <div class="bg-white rounded-2xl shadow p-6 lg:col-span-2">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i data-lucide="activity" class="w-5 h-5 mr-2 text-blue-500"></i>
            Recent Activity
        </h3>
        <div class="space-y-3">
            <?php if ($recentActivity && $recentActivity->num_rows > 0): ?>
                <?php while($activity = $recentActivity->fetch_assoc()): ?>
                <div class="flex items-center p-3 bg-gray-50 rounded-xl hover:bg-gray-100 transition">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center 
                        <?= $activity['type'] == 'attendance' ? 'bg-green-100' : ($activity['type'] == 'claim' ? 'bg-amber-100' : 'bg-purple-100') ?>">
                        <i data-lucide="<?= $activity['type'] == 'attendance' ? 'clock' : ($activity['type'] == 'claim' ? 'file-text' : 'calendar') ?>" 
                           class="w-4 h-4 <?= $activity['type'] == 'attendance' ? 'text-green-600' : ($activity['type'] == 'claim' ? 'text-amber-600' : 'text-purple-600') ?>"></i>
                    </div>
                    <div class="ml-3 flex-1">
                        <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($activity['employee'] ?? '') ?></p>
                        <p class="text-xs text-gray-500"><?= htmlspecialchars($activity['description'] ?? '') ?></p>
                        <p class="text-xs text-gray-400 mt-1"><?= isset($activity['date']) ? date('M d, g:i A', strtotime($activity['date'])) : '' ?></p>
                    </div>
                    <span class="text-xs px-2 py-1 rounded-full 
                        <?= isset($activity['status']) && ($activity['status'] == 'Approved' || $activity['status'] == 'Present') ? 'bg-green-100 text-green-700' : 
                          (isset($activity['status']) && ($activity['status'] == 'Pending' || $activity['status'] == 'Initiated' || $activity['status'] == 'Submitted') ? 'bg-yellow-100 text-yellow-700' : 
                          (isset($activity['status']) && ($activity['status'] == 'Rejected' || $activity['status'] == 'Cancelled') ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-700')) ?>">
                        <?= $activity['status'] ?? '' ?>
                    </span>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="text-gray-500 text-sm text-center py-4">No recent activity</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Top Performers & Upcoming Leave -->
    <div class="space-y-6">
        
        <!-- Top Performers -->
        <div class="bg-white rounded-2xl shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i data-lucide="award" class="w-5 h-5 mr-2 text-yellow-500"></i>
                Top Performers
            </h3>
            <div class="space-y-3">
                <?php if ($topPerformers && $topPerformers->num_rows > 0): ?>
                    <?php while($performer = $topPerformers->fetch_assoc()): ?>
                    <div class="flex items-center justify-between">
                        <div class="flex items-center">
                            <span class="w-6 h-6 bg-blue-100 rounded-full flex items-center justify-center text-xs font-bold text-blue-700 mr-2">
                                <?= substr($performer['first_name'] ?? '', 0, 1) ?><?= substr($performer['last_name'] ?? '', 0, 1) ?>
                            </span>
                            <span class="text-sm font-medium text-gray-800">
                                <?= htmlspecialchars(($performer['first_name'] ?? '') . ' ' . ($performer['last_name'] ?? '')) ?>
                            </span>
                        </div>
                        <div class="text-xs">
                            <span class="font-bold text-gray-900"><?= $performer['attendance_count'] ?? 0 ?></span>
                            <span class="text-gray-500"> days</span>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="text-gray-500 text-sm text-center py-2">No data available</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Upcoming Leave -->
        <div class="bg-white rounded-2xl shadow p-6">
            <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
                <i data-lucide="calendar" class="w-5 h-5 mr-2 text-purple-500"></i>
                Upcoming Leave
            </h3>
            <div class="space-y-3">
                <?php if ($upcomingLeave && $upcomingLeave->num_rows > 0): ?>
                    <?php while($leave = $upcomingLeave->fetch_assoc()): ?>
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($leave['employee_name'] ?? '') ?></p>
                            <p class="text-xs text-gray-500"><?= htmlspecialchars($leave['leave_name'] ?? '') ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-xs font-semibold text-gray-900"><?= isset($leave['start_date']) ? date('M d', strtotime($leave['start_date'])) : '' ?></p>
                            <p class="text-xs text-gray-500"><?= (float) ($leave['total_days'] ?? 0) ?> days</p>
                        </div>
                    </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="text-gray-500 text-sm text-center py-2">No upcoming leave</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ==================== RECENT EMPLOYEES ==================== -->
<div class="bg-white rounded-2xl shadow p-6">
    <div class="flex justify-between items-center mb-4">
        <h3 class="text-lg font-semibold text-gray-800 flex items-center">
            <i data-lucide="user-plus" class="w-5 h-5 mr-2 text-green-500"></i>
            Recently Hired
        </h3>
        <a href="<?= hr3_url() ?>/employee/employee.php" class="text-xs text-blue-600 hover:underline">View all</a>
    </div>
    <div class="overflow-x-auto">
        <table class="ui-table min-w-full divide-y divide-gray-200">
            <thead>
                <tr class="bg-gray-50">
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Employee Code</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Name</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Hire Date</th>
                    <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase">Salary</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if ($recentEmployees): ?>
                    <?php while($emp = $recentEmployees->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm font-mono text-gray-600"><?= htmlspecialchars($emp['employee_code'] ?? '') ?></td>
                        <td class="px-4 py-3 text-sm font-medium text-gray-900"><?= htmlspecialchars(($emp['first_name'] ?? '') . ' ' . ($emp['last_name'] ?? '')) ?></td>
                        <td class="px-4 py-3 text-sm text-gray-600"><?= isset($emp['hire_date']) ? date('M d, Y', strtotime($emp['hire_date'])) : '' ?></td>
                        <td class="px-4 py-3 text-sm text-right font-mono">₱<?= number_format($emp['salary_amount'] ?? 0, 0) ?></td>
                        <td class="px-4 py-3 text-sm text-center">
                            <span class="px-2 py-1 rounded-full text-xs 
                                <?= ($emp['status'] ?? 0) == 1 ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                                <?= ($emp['status'] ?? 0) == 1 ? 'Active' : 'Inactive' ?>
                            </span>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ==================== SCRIPTS ==================== -->
<script>
document.addEventListener("DOMContentLoaded", function() {
    lucide.createIcons();

    if (typeof window.initHr3DashboardReveal === 'function') {
        window.initHr3DashboardReveal();
    }

    // Live Clock
  

    // 📈 Weekly Attendance Trend - FIXED
    <?php if (!empty($chartLabels) && !empty($chartCounts)): ?>
    new Chart(document.getElementById('attendanceChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Unique Employees',
                data: <?= json_encode($chartCounts) ?>,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59,130,246,0.1)',
                borderWidth: 3,
                pointBackgroundColor: '#3b82f6',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                y: { 
                    beginAtZero: true, 
                    grid: { color: 'rgba(0,0,0,0.03)' },
                    ticks: { stepSize: 1 }
                },
                x: { grid: { display: false } }
            }
        }
    });
    <?php endif; ?>

    // 🍃 Leave Donut Chart
    new Chart(document.getElementById('donutLeave').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: ['Pending', 'Approved', 'Rejected', 'Cancelled'],
            datasets: [{
                data: [<?= $pendingLeave ?>, <?= $approvedLeave ?>, <?= $rejectedLeave ?>, <?= $cancelledLeave ?>],
                backgroundColor: ['#facc15', '#22c55e', '#ef4444', '#9ca3af'],
                borderWidth: 0
            }]
        },
        options: {
            cutout: '70%',
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } }
        }
    });

    // ⚠️ Anomaly Pie Chart
    new Chart(document.getElementById('pieAnomaly').getContext('2d'), {
        type: 'pie',
        data: {
            labels: ['Normal', 'Anomalies'],
            datasets: [{
                data: [<?= max(0, $totalAttendance - $totalAnomalies) ?>, <?= $totalAnomalies ?>],
                backgroundColor: ['#3b82f6', '#ef4444'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } }
        }
    });

    // 👥 Employee Status Bar Chart
    new Chart(document.getElementById('barStatus').getContext('2d'), {
        type: 'bar',
        data: {
            labels: ['Active', 'On Leave', 'Inactive'],
            datasets: [{
                data: [<?= $activeEmployees ?>, <?= $onLeaveEmployees ?>, <?= $inactiveEmployees ?>],
                backgroundColor: ['#22c55e', '#3b82f6', '#9ca3af'],
                borderRadius: 6,
                barPercentage: 0.6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { 
                    beginAtZero: true, 
                    grid: { color: 'rgba(0,0,0,0.03)' },
                    ticks: { stepSize: 1 }
                },
                x: { grid: { display: false } }
            }
        }
    });

    // 📊 Monthly Leave Trend Chart
    <?php if (!empty($leaveMonths)): ?>
    new Chart(document.getElementById('leaveTrendChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($leaveMonths) ?>,
            datasets: [
                {
                    label: 'Leave Requests',
                    data: <?= json_encode($leaveCounts) ?>,
                    backgroundColor: '#8b5cf6',
                    borderRadius: 6,
                    yAxisID: 'y'
                },
                {
                    label: 'Total Days',
                    data: <?= json_encode($leaveDays) ?>,
                    backgroundColor: '#c084fc',
                    borderRadius: 6,
                    yAxisID: 'y1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'top', labels: { boxWidth: 12 } }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    title: { display: true, text: 'Request Count' },
                    grid: { color: 'rgba(0,0,0,0.03)' },
                    ticks: { stepSize: 1 }
                },
                y1: {
                    beginAtZero: true,
                    position: 'right',
                    title: { display: true, text: 'Days' },
                    grid: { drawOnChartArea: false },
                    ticks: { stepSize: 1 }
                }
            }
        }
    });
    <?php endif; ?>

    // 💰 Claims Line Chart
    <?php if (!empty($claimsTrendLabels)): ?>
    new Chart(document.getElementById('claimsLineChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: <?= json_encode($claimsTrendLabels) ?>,
            datasets: [
                <?php 
                $statusColors = [
                    'Initiated' => '#FBBF24',
                    'Submitted' => '#60A5FA',
                    'Approved' => '#34D399',
                    'Rejected' => '#ef4444',
                    'Paid' => '#A78BFA',
                    'Cancelled' => '#9ca3af'
                ];
                foreach ($statusColors as $status => $color): 
                    if (isset($claimsTrendData[$status])): 
                        $dataPoints = [];
                        foreach ($claimsTrendLabels as $date) {
                            $dataPoints[] = $claimsTrendData[$status][$date] ?? 0;
                        }
                ?>
                {
                    label: '<?= $status ?>',
                    data: <?= json_encode($dataPoints) ?>,
                    borderColor: '<?= $color ?>',
                    backgroundColor: 'rgba(0,0,0,0)',
                    borderWidth: 2,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    tension: 0.3
                },
                <?php 
                    endif;
                endforeach; 
                ?>
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'top', labels: { boxWidth: 12 } },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                y: { 
                    beginAtZero: true, 
                    title: { display: true, text: 'Number of Claims' },
                    grid: { color: 'rgba(0,0,0,0.03)' },
                    ticks: { stepSize: 1 }
                },
                x: { grid: { display: false } }
            }
        }
    });
    <?php endif; ?>

});
</script>

<?php endif; ?>

<!-- ==================== EMPLOYEE DASHBOARD ==================== -->
<?php if (in_array($roles, ['Employee'])): ?>

<?php
// Re-fetch employee data for employee view
if (!isset($_SESSION['employee_id'])) {
    header("Location: ../index.php");
    exit();
}

$employeeId = $_SESSION['employee_id'];

// Fetch employee info
$empQuery = $empConn->query("
    SELECT 
        e.*, 
        d.name AS department_name, 
        p.title AS position_name, 
        c.name AS contract_name
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    LEFT JOIN contract_types c ON e.contract_type_id = c.contract_type_id
    WHERE e.employee_id = '$employeeId'
");
$employee = $empQuery->fetch_assoc();
$userId = $employee['user_id'] ?? null;

// Personal Claims
$totalClaims = $shiftConn->query("SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId'")->fetch_assoc()['c'] ?? 0;
$pendingClaims = $shiftConn->query("SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId' AND status IN ('Initiated','Submitted')")->fetch_assoc()['c'] ?? 0;
$approvedClaims = $shiftConn->query("SELECT COUNT(*) AS c FROM claims WHERE employee_id = '$employeeId' AND status = 'Approved'")->fetch_assoc()['c'] ?? 0;
$totalClaimAmount = $shiftConn->query("SELECT IFNULL(SUM(total_amount),0) AS total FROM claims WHERE employee_id = '$employeeId'")->fetch_assoc()['total'] ?? 0;

// Personal Leave
$totalLeave = $shiftConn->query("SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId'")->fetch_assoc()['c'] ?? 0;
$pendingLeave = $shiftConn->query("SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId' AND status = 'Pending'")->fetch_assoc()['c'] ?? 0;
$approvedLeave = $shiftConn->query("SELECT COUNT(*) AS c FROM leave_requests WHERE employee_id = '$employeeId' AND status = 'Approved'")->fetch_assoc()['c'] ?? 0;
$totalLeaveDays = $shiftConn->query("SELECT IFNULL(SUM(total_days),0) AS days FROM leave_requests WHERE employee_id = '$employeeId' AND status = 'Approved'")->fetch_assoc()['days'] ?? 0;

// Leave Balance
$leaveBalance = $shiftConn->query("
    SELECT lt.leave_name, elb.total_days
    FROM employee_leave_balance elb
    JOIN leave_types lt ON lt.leave_type_id = elb.leave_type_id
    WHERE elb.employee_id = '$employeeId'
    ORDER BY elb.total_days DESC
");

// Attendance
$totalAttendance = $shiftConn->query("SELECT COUNT(*) AS c FROM attendance WHERE user_id = '$userId'")->fetch_assoc()['c'] ?? 0;
$presentThisMonth = $shiftConn->query("
    SELECT COUNT(*) AS c 
    FROM attendance 
    WHERE user_id = '$userId'
    AND MONTH(clock_in) = MONTH(CURDATE())
    AND YEAR(clock_in) = YEAR(CURDATE())
")->fetch_assoc()['c'] ?? 0;

// Personal Attendance Trend
$personalChartLabels = [];
$personalChartCounts = [];

$personalAttendanceQuery = $shiftConn->query("
    SELECT DATE(clock_in) AS d, COUNT(*) AS c
    FROM attendance
    WHERE user_id = '$userId'
    GROUP BY DATE(clock_in)
    ORDER BY d DESC
    LIMIT 7
");

if ($personalAttendanceQuery) {
    $tempData = [];
    while ($row = $personalAttendanceQuery->fetch_assoc()) {
        $tempData[] = $row;
    }
    $tempData = array_reverse($tempData);
    foreach ($tempData as $row) {
        $personalChartLabels[] = date('M d', strtotime($row['d']));
        $personalChartCounts[] = (int)$row['c'];
    }
}

// Recent Claims
$recentClaims = $shiftConn->query("
    SELECT reference_id, total_amount, status, created_at
    FROM claims
    WHERE employee_id = '$employeeId'
    ORDER BY created_at DESC
    LIMIT 5
");

// Recent Leave
$recentLeave = $shiftConn->query("
    SELECT lt.leave_name, lr.total_days, lr.status, lr.start_date
    FROM leave_requests lr
    JOIN leave_types lt ON lt.leave_type_id = lr.leave_type_id
    WHERE lr.employee_id = '$employeeId'
    ORDER BY lr.created_at DESC
    LIMIT 5
");
?>

<!-- Employee Welcome Header -->
<div class="bg-gradient-to-r bg-gray-800 to-indigo-700 rounded-2xl p-8 text-white mb-6">
    <div class="flex items-center justify-between">
        <div>
            <h2 class="text-3xl font-bold mb-2">Welcome back, <?= htmlspecialchars($employee['first_name'] ?? '') ?>! 👋</h2>
            <p class="text-blue-100"><?= date('l, F j, Y') ?></p>
        </div>
        <div class="bg-white/20 rounded-full p-4">
            <i data-lucide="user" class="w-12 h-12"></i>
        </div>
    </div>
</div>

<!-- Employee Stats Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
    <div class="bg-white shadow-lg rounded-2xl p-6 border-l-4 border-blue-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Attendance This Month</p>
                <p class="text-3xl font-bold text-gray-800"><?= $presentThisMonth ?></p>
                <p class="text-xs text-gray-500 mt-1">out of <?= date('t') ?> days</p>
            </div>
            <i data-lucide="calendar-check" class="w-10 h-10 text-blue-500"></i>
        </div>
    </div>

    <div class="bg-white shadow-lg rounded-2xl p-6 border-l-4 border-green-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Approved Leave</p>
                <p class="text-3xl font-bold text-gray-800"><?= $approvedLeave ?></p>
                <p class="text-xs text-gray-500 mt-1"><?= $totalLeaveDays ?> days total</p>
            </div>
            <i data-lucide="umbrella" class="w-10 h-10 text-green-500"></i>
        </div>
    </div>

    <div class="bg-white shadow-lg rounded-2xl p-6 border-l-4 border-amber-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Pending Requests</p>
                <p class="text-3xl font-bold text-gray-800"><?= $pendingClaims + $pendingLeave ?></p>
                <p class="text-xs text-gray-500 mt-1">Claims: <?= $pendingClaims ?> • Leave: <?= $pendingLeave ?></p>
            </div>
            <i data-lucide="clock" class="w-10 h-10 text-amber-500"></i>
        </div>
    </div>

    <div class="bg-white shadow-lg rounded-2xl p-6 border-l-4 border-purple-500">
        <div class="flex items-center justify-between">
            <div>
                <p class="text-gray-500 text-sm">Total Claims</p>
                <p class="text-3xl font-bold text-gray-800"><?= $totalClaims ?></p>
                <p class="text-xs text-gray-500 mt-1">₱<?= number_format($totalClaimAmount, 0) ?> total</p>
            </div>
            <i data-lucide="wallet" class="w-10 h-10 text-purple-500"></i>
        </div>
    </div>
</div>

<!-- Employee Profile & Charts -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    
    <!-- Profile Card -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i data-lucide="id-card" class="w-5 h-5 mr-2 text-blue-500"></i>
            My Profile
        </h3>
        <div class="space-y-3">
            <div class="flex justify-between">
                <span class="text-gray-500 text-sm">Employee Code</span>
                <span class="text-sm font-mono font-medium"><?= htmlspecialchars($employee['employee_code'] ?? '') ?></span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500 text-sm">Department</span>
                <span class="text-sm font-medium"><?= htmlspecialchars($employee['department_name'] ?? 'N/A') ?></span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500 text-sm">Position</span>
                <span class="text-sm font-medium"><?= htmlspecialchars($employee['position_name'] ?? 'N/A') ?></span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500 text-sm">Hire Date</span>
                <span class="text-sm font-medium"><?= isset($employee['hire_date']) ? date('M d, Y', strtotime($employee['hire_date'])) : 'N/A' ?></span>
            </div>
            <div class="flex justify-between">
                <span class="text-gray-500 text-sm">Status</span>
                <span class="px-2 py-1 text-xs rounded-full <?= ($employee['status'] ?? 0) == 1 ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-800' ?>">
                    <?= ($employee['status'] ?? 0) == 1 ? 'Active' : 'Inactive' ?>
                </span>
            </div>
        </div>
    </div>

    <!-- My Attendance Trend -->
    <div class="bg-white rounded-2xl shadow p-6 lg:col-span-2">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i data-lucide="activity" class="w-5 h-5 mr-2 text-green-500"></i>
            My Attendance (Last 7 Days)
        </h3>
        <div style="height: 150px;">
            <canvas id="personalAttendanceChart"></canvas>
        </div>
    </div>
</div>

<!-- Leave Balance & Recent Activity -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    
    <!-- Leave Balance -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i data-lucide="gauge" class="w-5 h-5 mr-2 text-purple-500"></i>
            My Leave Balance
        </h3>
        <div class="space-y-4">
            <?php if ($leaveBalance && $leaveBalance->num_rows > 0): ?>
                <?php while($balance = $leaveBalance->fetch_assoc()): ?>
                <div>
                    <div class="flex justify-between text-sm mb-1">
                        <span class="font-medium text-gray-700"><?= htmlspecialchars($balance['leave_name'] ?? '') ?></span>
                        <span class="text-gray-600"><?= $balance['remaining_days'] ?? 0 ?> / <?= $balance['total_days'] ?? 0 ?> days</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="bg-purple-600 h-2 rounded-full" style="width: <?= ($balance['total_days'] ?? 0) > 0 ? (($balance['remaining_days'] ?? 0)/($balance['total_days'] ?? 1))*100 : 0 ?>%"></div>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="text-gray-500 text-sm text-center py-4">No leave balance information</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Recent Claims -->
    <div class="bg-white rounded-2xl shadow p-6">
        <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
            <i data-lucide="file-text" class="w-5 h-5 mr-2 text-amber-500"></i>
            Recent Claims
        </h3>
        <div class="space-y-3">
            <?php if ($recentClaims && $recentClaims->num_rows > 0): ?>
                <?php while($claim = $recentClaims->fetch_assoc()): ?>
                <div class="flex items-center justify-between p-2 hover:bg-gray-50 rounded-lg">
                    <div>
                        <p class="text-sm font-medium text-gray-800">#<?= htmlspecialchars($claim['reference_id'] ?? '') ?></p>
                        <p class="text-xs text-gray-500"><?= isset($claim['created_at']) ? date('M d, Y', strtotime($claim['created_at'])) : '' ?></p>
                    </div>
                    <div class="text-right">
                        <p class="text-sm font-semibold">₱<?= number_format($claim['total_amount'] ?? 0, 0) ?></p>
                        <span class="text-xs px-2 py-1 rounded-full 
                            <?= ($claim['status'] ?? '') == 'Approved' ? 'bg-green-100 text-green-800' : 
                              (($claim['status'] ?? '') == 'Rejected' ? 'bg-red-100 text-red-800' : 
                              'bg-yellow-100 text-yellow-800') ?>">
                            <?= $claim['status'] ?? '' ?>
                        </span>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="text-gray-500 text-sm text-center py-4">No claims submitted</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Recent Leave Requests -->
<div class="bg-white rounded-2xl shadow p-6">
    <h3 class="text-lg font-semibold text-gray-800 mb-4 flex items-center">
        <i data-lucide="calendar" class="w-5 h-5 mr-2 text-blue-500"></i>
        Recent Leave Requests
    </h3>
    <div class="overflow-x-auto">
        <table class="ui-table min-w-full divide-y divide-gray-200">
            <thead>
                <tr class="bg-gray-50">
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Leave Type</th>
                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Start Date</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Days</th>
                    <th class="px-4 py-3 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
                <?php if ($recentLeave && $recentLeave->num_rows > 0): ?>
                    <?php while($leave = $recentLeave->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-sm font-medium text-gray-900"><?= htmlspecialchars($leave['leave_name'] ?? '') ?></td>
                        <td class="px-4 py-3 text-sm text-gray-600"><?= isset($leave['start_date']) ? date('M d, Y', strtotime($leave['start_date'])) : '' ?></td>
                        <td class="px-4 py-3 text-sm text-center"><?= (float) ($leave['total_days'] ?? 0) ?></td>
                        <td class="px-4 py-3 text-sm text-center">
                            <span class="px-2 py-1 rounded-full text-xs 
                                <?= ($leave['status'] ?? '') == 'Approved' ? 'bg-green-100 text-green-800' : 
                                  (($leave['status'] ?? '') == 'Rejected' ? 'bg-red-100 text-red-800' : 
                                  'bg-yellow-100 text-yellow-800') ?>">
                                <?= $leave['status'] ?? '' ?>
                            </span>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-gray-500">No leave requests found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
    lucide.createIcons();
    if (typeof window.initHr3DashboardReveal === 'function') {
        window.initHr3DashboardReveal();
    }

    // Personal Attendance Chart
    <?php if (!empty($personalChartLabels) && !empty($personalChartCounts)): ?>
    new Chart(document.getElementById('personalAttendanceChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: <?= json_encode($personalChartLabels) ?>,
            datasets: [{
                label: 'Days Attended',
                data: <?= json_encode($personalChartCounts) ?>,
                borderColor: '#22c55e',
                backgroundColor: 'rgba(34,197,94,0.1)',
                borderWidth: 3,
                pointBackgroundColor: '#22c55e',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                tension: 0.3,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                y: { 
                    beginAtZero: true, 
                    grid: { color: 'rgba(0,0,0,0.03)' },
                    ticks: { stepSize: 1 }
                },
                x: { grid: { display: false } }
            }
        }
    });
    <?php endif; ?>
});
</script>

<?php endif; ?>

        </main>
    </div>
</div>
</body>
</html>
