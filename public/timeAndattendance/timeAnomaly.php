<?php
require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../../config/database/main.php';

// Get user role and department from session
$user_role = $_SESSION['roles'] ?? 'Employee';
$user_department_id = $_SESSION['department_id'] ?? '';

/* ---------------- FILTER LOGIC ---------------- */
$where = [];
$params = [];
$types = "";

/* Employee filter (Name OR ID) */
if (!empty($_GET['employee_id'])) {
    $where[] = "(a.employee_id LIKE ? OR CONCAT(e.first_name, ' ', e.last_name) LIKE ?)";
    $params[] = "%".$_GET['employee_id']."%";
    $params[] = "%".$_GET['employee_id']."%";
    $types .= "ss";
}

/* Date filters */
if (!empty($_GET['date_from'])) {
    $where[] = "a.work_date >= ?";
    $params[] = $_GET['date_from'];
    $types .= "s";
}

if (!empty($_GET['date_to'])) {
    $where[] = "a.work_date <= ?";
    $params[] = $_GET['date_to'];
    $types .= "s";
}

/* Specific anomaly filter */
$requestedId = $_GET['id'] ?? '';
if ($requestedId !== '') {
    $where[] = "a.id = ?";
    $params[] = $requestedId;
    $types .= "s";
}

/* Role-based filter */
if ($user_role === 'Manager' && $user_department_id) {
    $where[] = "e.department_id = ?";
    $params[] = $user_department_id;
    $types .= "s";
}

/* ---------------- MAIN QUERY ---------------- */
$sql = "
SELECT 
    a.*,
    CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
    d.name AS department_name,
    p.title AS position_title
FROM attendance_anomalies a
LEFT JOIN hr3_employeedbhr3.employees e 
    ON a.employee_id = e.employee_id
LEFT JOIN hr3_employeedbhr3.departments d 
    ON e.department_id = d.department_id
LEFT JOIN hr3_employeedbhr3.positions p 
    ON e.position_id = p.position_id
";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.created_at DESC";

/* Execute query */
$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

/* Fetch results */
$anomalies = [];
while ($row = $result->fetch_assoc()) {
    $row['anomalies'] = json_decode($row['anomalies'], true);
    $anomalies[] = $row;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Time and Attendance | Anomalies</title>
<link rel="icon" type="image/png" href="../picture/logo2.png" />
<script src="https://unpkg.com/lucide@latest"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<style>
  .anomaly-highlight {
    outline: 2px solid #f59e0b;
    background-color: #fffbeb;
    transition: background-color 0.5s ease;
  }
  
  /* Custom filter styling */
  .filter-container {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
    align-items: center;
  }
  
  .filter-input {
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    transition: all 0.15s ease;
  }
  
  .filter-input:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
  }
  
  .filter-button {
    background-color: #1f2937;
    color: white;
    border-radius: 0.5rem;
    padding: 0.5rem 1rem;
    font-size: 0.875rem;
    transition: all 0.15s ease;
    cursor: pointer;
    border: none;
  }
  
  .filter-button:hover {
    background-color: #111827;
  }
  
  /* Custom DataTables styling */
  .dataTables_wrapper .dataTables_filter {
    display: none; /* Hide default search */
  }
  
  .custom-search-wrapper {
    margin-bottom: 1rem;
    display: flex;
    justify-content: flex-end;
  }
  
  .top-search-bar {
    margin-bottom: 1.5rem;
    width: 100%;
  }
  
  .search-input-container {
    position: relative;
    width: 100%;
  }
  
  .search-icon {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
  }
  
  #topSearch {
    width: 100%;
    padding: 0.75rem 1rem 0.75rem 2.5rem;
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
    font-size: 0.875rem;
    transition: all 0.15s ease;
  }
  
  #topSearch:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
  }
  
  .search-clear {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #9ca3af;
    cursor: pointer;
    display: none;
  }
  
  .search-clear:hover {
    color: #4b5563;
  }
  
  #searchStats {
    font-size: 0.875rem;
    color: #6b7280;
    margin-top: 0.5rem;
  }
  
  .dataTables_paginate {
    margin-top: 1rem;
  }
  
  .dataTables_info {
    margin-top: 0.5rem;
    font-size: 0.875rem;
    color: #6b7280;
  }
</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden">

<div class="flex h-full">

<!-- Sidebar -->
<?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

<!-- Main -->
<div class="flex-1 flex flex-col overflow-y-auto">
<main class="p-6 space-y-4">

<!-- Header -->
<div class="flex items-center justify-between border-b">
    <h2 class="text-xl font-semibold text-gray-800 mt-4">Time and Attendance | Attendance Anomalies</h2>
    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
</div>

<?php include __DIR__ . '/timenavbar.php'; ?>

<div class="bg-white shadow-md rounded-2xl p-8 mt-8">

<?php if (!empty($_SESSION['flash_message'])): ?>
<div class="mb-4 p-3 rounded-lg 
<?= strpos($_SESSION['flash_message'], '✅') !== false ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
<?= $_SESSION['flash_message']; unset($_SESSION['flash_message']); ?>
</div>
<?php endif; ?>

<div class="flex justify-between items-center mb-4">
    <h3 class="text-lg font-semibold">Detected Anomalies</h3>
    
    <!-- Run Checker -->
    <form action="anomaly_checker.php" method="post" class="inline">
        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 transition-colors">
            Run Anomaly Check
        </button>
    </form>
</div>

<!-- Advanced Filter Section -->
<div class="mb-6 p-4 bg-gray-50 rounded-lg">
    <form method="GET" class="filter-container">
        <input type="text" 
               name="employee_id" 
               id="employeeFilter"
               placeholder="Employee Name or ID" 
               value="<?= htmlspecialchars($_GET['employee_id'] ?? '') ?>" 
               class="filter-input flex-1 min-w-[200px]">
        
        <input type="date" 
               name="date_from" 
               id="dateFromFilter"
               value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>" 
               class="filter-input">
        
        <input type="date" 
               name="date_to" 
               id="dateToFilter"
               value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>" 
               class="filter-input">
        
        <button type="submit" class="filter-button">
            Apply Filters
        </button>
        
        <?php if (!empty($_GET['employee_id']) || !empty($_GET['date_from']) || !empty($_GET['date_to'])): ?>
        <a href="?" class="text-sm text-gray-600 hover:text-gray-900 underline ml-2">
            Clear Filters
        </a>
        <?php endif; ?>
    </form>
</div>

<!-- TOP SEARCH BAR -->
<div class="top-search-bar">
    <div class="search-input-container">
        <i data-lucide="search" class="search-icon" size="18"></i>
        <input type="text" 
               id="topSearch" 
               placeholder="Search by employee name, ID, anomalies, explanation..." 
               autocomplete="off">
        <i data-lucide="x" id="clearSearch" class="search-clear" size="18" title="Clear search"></i>
    </div>
    <div id="searchStats" class="flex justify-between items-center">
        <span>Showing <span id="visibleCount">0</span> of <span id="totalCount"><?= count($anomalies) ?></span> entries</span>
        <span class="text-xs text-gray-400">Instant search • No page reload</span>
    </div>
</div>

<!-- TABLE -->
<div class="overflow-x-auto">
    <table id="anomaliesTable" class="ui-table min-w-full border border-gray-200 text-sm">
        <thead class="bg-gray-100">
            <tr>
                <th class="px-4 py-2 text-left">Employee</th>
                <th class="px-4 py-2 text-left">Work Date</th>
                <th class="px-4 py-2 text-left">Anomaly Score</th>
                <th class="px-4 py-2 text-left">Anomalies</th>
                <th class="px-4 py-2 text-left">Explanation</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($anomalies as $row): ?>
            <?php 
            $isHighlighted = $requestedId !== '' && (string)$row['id'] === (string)$requestedId;
            $anomalyTypes = is_array($row['anomalies']) ? implode(", ", $row['anomalies']) : $row['anomalies'];
            ?>
            <tr class="border-t hover:bg-gray-50 transition-colors<?= $isHighlighted ? ' anomaly-highlight' : '' ?>">
                <td class="px-4 py-2">
                    <div class="font-semibold text-gray-900"><?= htmlspecialchars($row['employee_name'] ?? 'Unknown Employee') ?></div>
                    <div class="text-sm text-gray-600"><?= htmlspecialchars($row['position_title'] ?? '—') ?> • <?= htmlspecialchars($row['department_name'] ?? '—') ?></div>
                    <div class="text-xs text-gray-400">ID: <?= htmlspecialchars($row['employee_id']) ?></div>
                </td>
                <td class="px-4 py-2"><?= htmlspecialchars($row['work_date']) ?></td>
                <td class="px-4 py-2">
                    <span class="font-bold <?= ($row['anomaly_score'] ?? 0) > 70 ? 'text-red-600' : (($row['anomaly_score'] ?? 0) > 40 ? 'text-orange-500' : 'text-yellow-600') ?>">
                        <?= htmlspecialchars($row['anomaly_score'] ?? 0) ?>%
                    </span>
                </td>
                <td class="px-4 py-2">
                    <?php 
                    if (!empty($row['anomalies']) && is_array($row['anomalies'])) {
                        $badges = [];
                        foreach ($row['anomalies'] as $anomaly) {
                            $badges[] = '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800 mr-1 mb-1">' . htmlspecialchars($anomaly) . '</span>';
                        }
                        echo implode('', $badges);
                    } else {
                        echo '—';
                    }
                    ?>
                </td>
                <td class="px-4 py-2 text-gray-600"><?= htmlspecialchars($row['explanation'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

</div>
</main>
</div>
</div>

<script>
$(document).ready(function () {
    // Initialize DataTable with custom options
    var table = $('#anomaliesTable').DataTable({
        pageLength: 10,
        lengthMenu: [[10, 25, 50, -1], [10, 25, 50, "All"]],
        ordering: true,
        searching: true,
        language: {
            search: "",
            searchPlaceholder: "Search...",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ entries",
            infoEmpty: "Showing 0 to 0 of 0 entries",
            infoFiltered: "(filtered from _MAX_ total entries)",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Previous"
            }
        },
        columnDefs: [
            { orderable: true, targets: '_all' }
        ],
        initComplete: function() {
            // Highlight row if ID parameter exists
            <?php if ($requestedId !== ''): ?>
            setTimeout(function() {
                $('.anomaly-highlight').get(0)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 100);
            <?php endif; ?>
            
            // Update stats on init
            updateSearchStats();
        }
    });

    // Custom search functionality with top search bar
    $('#topSearch').on('keyup', function() {
        var searchTerm = this.value;
        table.search(searchTerm).draw();
        
        // Show/hide clear button
        if (searchTerm.length > 0) {
            $('#clearSearch').show();
        } else {
            $('#clearSearch').hide();
        }
        
        // Update stats
        updateSearchStats();
    });

    // Clear search
    $('#clearSearch').on('click', function() {
        $('#topSearch').val('');
        table.search('').draw();
        $(this).hide();
        updateSearchStats();
        $('#topSearch').focus();
    });

    // Update search statistics
    function updateSearchStats() {
        var info = table.page.info();
        $('#visibleCount').text(info.recordsDisplay);
        $('#totalCount').text(info.recordsTotal);
    }

    // Update stats on table draw
    table.on('draw', function() {
        updateSearchStats();
    });

    // Initialize Lucide icons
    lucide.createIcons();

    // Hide clear button initially if search is empty
    if ($('#topSearch').val().length === 0) {
        $('#clearSearch').hide();
    }
});

// Optional: Auto-submit filter form when date inputs change
document.getElementById('dateFromFilter')?.addEventListener('change', function() {
    document.querySelector('.filter-container form').submit();
});

document.getElementById('dateToFilter')?.addEventListener('change', function() {
    document.querySelector('.filter-container form').submit();
});

// Debounced employee filter (waits for user to stop typing)
let employeeTimeout;
document.getElementById('employeeFilter')?.addEventListener('input', function() {
    clearTimeout(employeeTimeout);
    employeeTimeout = setTimeout(() => {
        if (this.value.length > 2 || this.value.length === 0) {
            document.querySelector('.filter-container form').submit();
        }
    }, 500);
});

// Keyboard shortcut: Ctrl+F focuses the search bar
document.addEventListener('keydown', function(e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
        e.preventDefault();
        document.getElementById('topSearch').focus();
    }
});
</script>

</body>
</html>