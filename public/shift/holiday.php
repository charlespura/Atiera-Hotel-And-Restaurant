<?php
require_once __DIR__ . '/../../bootstrap/app.php';

error_reporting(E_ALL);

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Manila');

// DB CONNECTIONS
include __DIR__ . '/../../config/database/main.php';
$mainConn = $conn;

// Helper: set flash message
function set_flash_message(string $type, string $message) {
    $_SESSION['flash_message'] = [
        'type' => $type, // success | error
        'text' => $message
    ];
}

// Holidays are company-wide: only who manages schedules for all departments changes them.
$canManageHolidays = hr_scope('schedule.manage') === 'all';

// Handle CRUD Operations
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$canManageHolidays) {
    set_flash_message('error', 'Only HR can change holidays.');
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Copy the fixed-date recurring holidays of a year to the next year (holidays that move every year, like
    // National Heroes Day or Eid'l Fitr, are not recurring: enter them from that year's proclamation).
    if (isset($_POST['copy_recurring'])) {
        $fromYear = (int) $_POST['copy_recurring'];
        $copied = 0;
        $rows = $mainConn->query("SELECT holiday_type_id, holiday_name, holiday_date, description FROM holidays
                                   WHERE is_recurring_yearly = 1 AND status = 'Active' AND YEAR(holiday_date) = $fromYear")->fetch_all(MYSQLI_ASSOC);
        foreach ($rows as $h) {
            $next = ($fromYear + 1) . substr($h['holiday_date'], 4);
            if (!checkdate((int) substr($next, 5, 2), (int) substr($next, 8, 2), $fromYear + 1)) {
                continue; // February 29
            }
            $stmt = $mainConn->prepare("INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by)
                                        SELECT UUID(), ?, ?, ?, ?, 1, 'Active', ? FROM DUAL
                                         WHERE NOT EXISTS (SELECT 1 FROM holidays WHERE holiday_name = ? AND YEAR(holiday_date) = ?)");
            $nextYear = $fromYear + 1;
            $stmt->bind_param("ssssssi", $h['holiday_type_id'], $h['holiday_name'], $next, $h['description'], $_SESSION['user_id'], $h['holiday_name'], $nextYear);
            $stmt->execute();
            $copied += $stmt->affected_rows;
            $stmt->close();
        }
        set_flash_message('success', "$copied holiday(s) copied to " . ($fromYear + 1) . ". Add the holidays that move every year (Holy Week, the Eids, Chinese New Year, National Heroes Day) from the proclamation.");
    }
    
    // Add/Edit Holiday
    if (isset($_POST['save_holiday'])) {
        $holiday_id = $_POST['holiday_id'] ?? '';
        $holiday_type_id = $_POST['holiday_type_id'];
        $holiday_name = $_POST['holiday_name'];
        $holiday_date = $_POST['holiday_date'];
        $description = $_POST['description'];
        $is_recurring_yearly = isset($_POST['is_recurring_yearly']) ? 1 : 0;
        $status = $_POST['status'];
        
        if (empty($holiday_id)) {
            // Insert new holiday
            $sql = "INSERT INTO holidays (holiday_id, holiday_type_id, holiday_name, holiday_date, description, is_recurring_yearly, status, created_by) 
                    VALUES (UUID(), ?, ?, ?, ?, ?, ?, ?)";
            $stmt = $mainConn->prepare($sql);
            $stmt->bind_param("ssssiss", $holiday_type_id, $holiday_name, $holiday_date, $description, $is_recurring_yearly, $status, $_SESSION['user_id']);
            
            if ($stmt->execute()) {
                set_flash_message('success', 'Holiday added successfully');
            } else {
                set_flash_message('error', 'Error adding holiday: ' . $stmt->error);
            }
        } else {
            // Update existing holiday
            $sql = "UPDATE holidays SET holiday_type_id=?, holiday_name=?, holiday_date=?, description=?, is_recurring_yearly=?, status=? WHERE holiday_id=?";
            $stmt = $mainConn->prepare($sql);
            $stmt->bind_param("ssssiss", $holiday_type_id, $holiday_name, $holiday_date, $description, $is_recurring_yearly, $status, $holiday_id);
            
            if ($stmt->execute()) {
                set_flash_message('success', 'Holiday updated successfully');
            } else {
                set_flash_message('error', 'Error updating holiday: ' . $stmt->error);
            }
        }
    }
    
    // Delete Holiday
    if (isset($_POST['delete_holiday'])) {
        $holiday_id = $_POST['holiday_id'];
        $sql = "DELETE FROM holidays WHERE holiday_id = ?";
        $stmt = $mainConn->prepare($sql);
        $stmt->bind_param("s", $holiday_id);
        
        if ($stmt->execute()) {
            set_flash_message('success', 'Holiday deleted successfully');
        } else {
            set_flash_message('error', 'Error deleting holiday: ' . $stmt->error);
        }
    }
    
    // Add Holiday Type
    if (isset($_POST['save_holiday_type'])) {
        $type_id = $_POST['type_id'] ?? '';
        $type_name = $_POST['type_name'];
        $description = $_POST['type_description'];
        $color_code = $_POST['color_code'];
        $is_paid = isset($_POST['is_paid']) ? 1 : 0;
        // How payroll pays work on this kind of day (app/Support/hr4.php): regular +100%, special +30%, none = normal day.
        $pay_rule = in_array($_POST['pay_rule'] ?? '', ['regular', 'special', 'none'], true) ? $_POST['pay_rule'] : 'none';
        
        if (empty($type_id)) {
            $sql = "INSERT INTO holiday_types (holiday_type_id, type_name, description, color_code, is_paid, pay_rule) VALUES (UUID(), ?, ?, ?, ?, ?)";
            $stmt = $mainConn->prepare($sql);
            $stmt->bind_param("sssis", $type_name, $description, $color_code, $is_paid, $pay_rule);
            
            if ($stmt->execute()) {
                set_flash_message('success', 'Holiday type added successfully');
            } else {
                set_flash_message('error', 'Error adding holiday type: ' . $stmt->error);
            }
        } else {
            $sql = "UPDATE holiday_types SET type_name=?, description=?, color_code=?, is_paid=?, pay_rule=? WHERE holiday_type_id=?";
            $stmt = $mainConn->prepare($sql);
            $stmt->bind_param("sssiss", $type_name, $description, $color_code, $is_paid, $pay_rule, $type_id);
            
            if ($stmt->execute()) {
                set_flash_message('success', 'Holiday type updated successfully');
            } else {
                set_flash_message('error', 'Error updating holiday type: ' . $stmt->error);
            }
        }
    }
    
    // Delete Holiday Type
    if (isset($_POST['delete_holiday_type'])) {
        $type_id = $_POST['type_id'];
        $sql = "DELETE FROM holiday_types WHERE holiday_type_id = ?";
        $stmt = $mainConn->prepare($sql);
        $stmt->bind_param("s", $type_id);
        
        if ($stmt->execute()) {
            set_flash_message('success', 'Holiday type deleted successfully');
        } else {
            set_flash_message('error', 'Error deleting holiday type: ' . $stmt->error);
        }
    }
    
    // Redirect to prevent form resubmission
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Get current year for filter
$current_year = isset($_GET['year']) ? $_GET['year'] : date('Y');
$selected_month = isset($_GET['month']) ? $_GET['month'] : '';

// Build query based on filters
$filter_sql = "WHERE 1=1";
if (!empty($selected_month)) {
    $filter_sql .= " AND MONTH(h.holiday_date) = " . intval($selected_month);
}
$filter_sql .= " AND YEAR(h.holiday_date) = " . intval($current_year);

// Fetch holidays with types
$sql = "SELECT h.*, ht.type_name, ht.color_code, ht.is_paid as type_is_paid,
        DATE_FORMAT(h.holiday_date, '%M %d, %Y') as formatted_date,
        DATE_FORMAT(h.holiday_date, '%W') as day_of_week
        FROM holidays h
        JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
        $filter_sql
        ORDER BY h.holiday_date ASC";
$holidays_result = $mainConn->query($sql);

// Fetch all holiday types for dropdown
$types_sql = "SELECT * FROM holiday_types ORDER BY type_name";
$types_result = $mainConn->query($types_sql);

// Get holiday statistics
$stats_sql = "SELECT 
                COUNT(*) as total_holidays,
                SUM(CASE WHEN MONTH(holiday_date) = MONTH(CURDATE()) AND YEAR(holiday_date) = YEAR(CURDATE()) THEN 1 ELSE 0 END) as this_month,
                SUM(CASE WHEN holiday_date >= CURDATE() AND status = 'Active' THEN 1 ELSE 0 END) as upcoming
              FROM holidays h
              JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
              WHERE YEAR(holiday_date) = YEAR(CURDATE())";
$stats_result = $mainConn->query($stats_sql);
$stats = $stats_result->fetch_assoc();

// Get upcoming holidays
$upcoming_sql = "SELECT h.*, ht.type_name, ht.color_code,
                DATEDIFF(h.holiday_date, CURDATE()) as days_until
                FROM holidays h
                JOIN holiday_types ht ON h.holiday_type_id = ht.holiday_type_id
                WHERE h.holiday_date >= CURDATE() 
                AND h.status = 'Active'
                ORDER BY h.holiday_date ASC
                LIMIT 5";
$upcoming_result = $mainConn->query($upcoming_sql);
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Shift and Schedule | Holiday</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    <!-- Include jQuery and Select2 CSS/JS -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <!-- DataTables CSS & JS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <!-- Flatpickr for date picking -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <style>
        .color-preview {
            width: 20px;
            height: 20px;
            border-radius: 4px;
            display: inline-block;
            margin-right: 5px;
        }
        /* Modal animations */
        .modal-transition {
            transition: all 0.3s ease-in-out;
        }
        .modal-scale-enter {
            transform: scale(0.95);
            opacity: 0;
        }
        .modal-scale-enter-active {
            transform: scale(1);
            opacity: 1;
        }
        .modal-scale-exit {
            transform: scale(1);
            opacity: 1;
        }
        .modal-scale-exit-active {
            transform: scale(0.95);
            opacity: 0;
        }
    </style>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            lucide.createIcons();
            
            // Initialize flatpickr for date inputs
            flatpickr(".datepicker", {
                dateFormat: "Y-m-d",
                allowInput: true
            });
            
            // Initialize DataTable
            $('#holidaysTable').DataTable({
                "order": [[2, "asc"]], // Sort by date
                "pageLength": 25,
                "lengthMenu": [10, 25, 50, 100],
                "columnDefs": [
                    { "orderable": false, "targets": [7] } // Disable sorting on actions column
                ]
            });
        });
    </script>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
    <div class="flex h-full">
        <!-- Sidebar -->
        <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b ">
                    <h2 class="text-2xl font-semibold text-gray-800" id="main-content-title">
                        Shift and Schedule | Holiday 
                    </h2>
                    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
                </div>
                
                <!-- Navigation Tabs -->
                <?php include __DIR__ . '/shiftnavbar.php'; ?>
                
                <!-- Flash Messages -->
                <?php if (!empty($_SESSION['flash_message'])): ?>
                    <?php $f = $_SESSION['flash_message']; ?>
                    <div class="mb-4 p-4 rounded-lg <?= $f['type'] === 'success' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                        <?= htmlspecialchars($f['text']) ?>
                    </div>
                    <?php unset($_SESSION['flash_message']); ?>
                <?php endif; ?>

                <!-- Dashboard Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mt-6">
                    <!-- Card: Total Holidays -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm">Total Holidays</h3>
                            <p class="text-3xl font-bold text-gray-800"><?= $stats['total_holidays'] ?? 0 ?></p>
                            <p class="text-xs text-gray-500">for <?= date('Y') ?></p>
                        </div>
                        <i data-lucide="calendar-days" class="w-10 h-10 text-blue-500"></i>
                    </div>

                    <!-- Card: This Month -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm">This Month</h3>
                            <p class="text-3xl font-bold text-gray-800"><?= $stats['this_month'] ?? 0 ?></p>
                            <p class="text-xs text-gray-500"><?= date('F Y') ?></p>
                        </div>
                        <i data-lucide="calendar" class="w-10 h-10 text-green-500"></i>
                    </div>

                    <!-- Card: Upcoming -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm">Upcoming</h3>
                            <p class="text-3xl font-bold text-gray-800"><?= $stats['upcoming'] ?? 0 ?></p>
                            <p class="text-xs text-gray-500">next holidays</p>
                        </div>
                        <i data-lucide="clock" class="w-10 h-10 text-purple-500"></i>
                    </div>

                    <!-- Card: Holiday Types -->
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm">Holiday Types</h3>
                            <p class="text-3xl font-bold text-gray-800"><?= $types_result->num_rows ?></p>
                            <p class="text-xs text-gray-500">categories</p>
                        </div>
                        <i data-lucide="tag" class="w-10 h-10 text-orange-500"></i>
                    </div>
                </div>

                <!-- Upcoming Holidays Preview -->
                <?php if ($upcoming_result && $upcoming_result->num_rows > 0): ?>
                <div class="bg-white shadow-md rounded-2xl p-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center">
                        <i data-lucide="gift" class="w-5 h-5 mr-2 text-red-500"></i>
                        Upcoming Holidays
                    </h3>
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
                        <?php while($upcoming = $upcoming_result->fetch_assoc()): ?>
                        <div class="border rounded-lg p-4" style="border-left: 4px solid <?= $upcoming['color_code'] ?>">
                            <div class="text-sm font-semibold"><?= htmlspecialchars($upcoming['holiday_name']) ?></div>
                            <div class="text-xs text-gray-500"><?= date('M d, Y', strtotime($upcoming['holiday_date'])) ?></div>
                            <div class="text-xs mt-2">
                                <span class="inline-block px-2 py-1 rounded-full text-white text-xs" style="background-color: <?= $upcoming['color_code'] ?>">
                                    <?= $upcoming['type_name'] ?>
                                </span>
                            </div>
                            <div class="text-xs text-gray-600 mt-1">
                                <?= $upcoming['days_until'] ?> days left
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Action Buttons -->
                <div class="flex justify-between items-center">
                    <div class="space-x-2">
                        <button onclick="openAddModal()" class="bg-gray-800 hover:bg-gray-900 text-white hover:text-yellow-500 px-4 py-2 rounded-lg inline-flex items-center transition-all duration-300 transform hover:scale-105">
                            <i data-lucide="plus" class="w-4 h-4 mr-2"></i>
                            Add Holiday
                        </button>
                        <button onclick="openTypeModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg inline-flex items-center transition-all duration-300 transform hover:scale-105">
                            <i data-lucide="folder-plus" class="w-4 h-4 mr-2"></i>
                            Add Holiday Type
                        </button>
                        <button type="button" onclick="openCopyModal()" class="border border-gray-800 px-4 py-2 rounded-lg inline-flex items-center">
                            <i data-lucide="copy" class="w-4 h-4 mr-2"></i>
                            Copy recurring to <?= (int) $current_year + 1 ?>
                        </button>
                    </div>
                    
                    <!-- Year Filter -->
                    <form method="GET" class="flex space-x-2">
                        <select name="month" class="border rounded-lg px-3 py-2 text-sm">
                            <option value="">All Months</option>
                            <?php for($m=1; $m<=12; $m++): ?>
                            <option value="<?= $m ?>" <?= $selected_month == $m ? 'selected' : '' ?>>
                                <?= date('F', mktime(0,0,0,$m,1)) ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                        <select name="year" class="border rounded-lg px-3 py-2 text-sm">
                            <?php for($y=date('Y')-1; $y<=date('Y')+2; $y++): ?>
                            <option value="<?= $y ?>" <?= $current_year == $y ? 'selected' : '' ?>>
                                <?= $y ?>
                            </option>
                            <?php endfor; ?>
                        </select>
                        <button type="submit" class="bg-gray-600 hover:bg-gray-700 text-white px-4 py-2 rounded-lg text-sm transition-all duration-300">
                            Filter
                        </button>
                    </form>
                </div>

                <!-- Holidays Table -->
                <div class="bg-white shadow-md rounded-2xl p-6">
                    <h3 class="text-lg font-semibold mb-4">Holidays List</h3>
                    <div class="overflow-x-auto">
                        <table id="holidaysTable" class="ui-table min-w-full divide-y divide-gray-300">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Holiday Name</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Date</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Day</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Recurring</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Paid</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                    <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if ($holidays_result && $holidays_result->num_rows > 0): ?>
                                    <?php while($holiday = $holidays_result->fetch_assoc()): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($holiday['holiday_name']) ?></div>
                                            <?php if (!empty($holiday['description'])): ?>
                                            <div class="text-xs text-gray-500"><?= htmlspecialchars($holiday['description']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium text-white" style="background-color: <?= $holiday['color_code'] ?>">
                                                <?= htmlspecialchars($holiday['type_name']) ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-sm"><?= $holiday['formatted_date'] ?></td>
                                        <td class="px-4 py-3 text-sm"><?= $holiday['day_of_week'] ?></td>
                                        <td class="px-4 py-3">
                                            <?php if ($holiday['is_recurring_yearly']): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">
                                                    <i data-lucide="repeat" class="w-3 h-3 mr-1"></i> Yearly
                                                </span>
                                            <?php else: ?>
                                                <span class="text-xs text-gray-400">One-time</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?php if ($holiday['type_is_paid']): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-blue-100 text-blue-800">
                                                    <i data-lucide="check" class="w-3 h-3 mr-1"></i> Paid
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
                                                    <i data-lucide="x" class="w-3 h-3 mr-1"></i> Unpaid
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?php if ($holiday['status'] == 'Active'): ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Active</span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">Inactive</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="ui-actions flex items-center space-x-2">
                                                <!-- Edit Button with Animation -->
                                                <button onclick="openEditModal('<?= $holiday['holiday_id'] ?>', '<?= $holiday['holiday_type_id'] ?>', '<?= htmlspecialchars(addslashes($holiday['holiday_name'])) ?>', '<?= $holiday['holiday_date'] ?>', '<?= htmlspecialchars(addslashes($holiday['description'])) ?>', '<?= $holiday['is_recurring_yearly'] ?>', '<?= $holiday['status'] ?>')" 
                                                        class="ui-action-icon ui-action ui-action-edit p-2 bg-gray-800 hover:bg-gray-900 text-white rounded-lg flex items-center justify-center transition-all duration-300 transform hover:scale-110 hover:shadow-lg"
                                                        title="Edit Holiday" data-ui-action="edit" aria-label="Edit holiday" type="button">
                                                    <i data-lucide="pencil" aria-hidden="true"></i>
                                                </button>

                                                <!-- Delete Button with Animation -->
                                                <button onclick="openDeleteModal('<?= $holiday['holiday_id'] ?>', '<?= htmlspecialchars(addslashes($holiday['holiday_name'])) ?>')" 
                                                        class="ui-action-icon ui-action ui-action-delete p-2 bg-red-500 hover:bg-red-700 text-white rounded-lg flex items-center justify-center transition-all duration-300 transform hover:scale-110 hover:shadow-lg"
                                                        title="Delete Holiday" data-ui-action="delete" aria-label="Delete holiday" type="button">
                                                    <i data-lucide="trash-2" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <!-- <tr>
                                        <td colspan="8" class="px-4 py-8 text-center text-gray-500">
                                            No holidays found for the selected period.
                                        </td>
                                    </tr> -->
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Holiday Types Section -->
                <div class="bg-white shadow-md rounded-2xl p-6 mt-6">
                    <h3 class="text-lg font-semibold mb-4">Holiday Types</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php 
                        $types_result->data_seek(0); // Reset pointer
                        while($type = $types_result->fetch_assoc()): 
                        ?>
                        <div class="border rounded-lg p-4 flex items-start justify-between hover:shadow-md transition-all duration-300">
                            <div class="flex items-start space-x-3">
                                <div class="color-preview" style="background-color: <?= $type['color_code'] ?>"></div>
                                <div>
                                    <h4 class="font-medium"><?= htmlspecialchars($type['type_name']) ?></h4>
                                    <p class="text-xs text-gray-500"><?= htmlspecialchars($type['description']) ?></p>
                                    <div class="mt-2">
                                        <?php if ($type['is_paid']): ?>
                                            <span class="text-xs bg-green-100 text-green-800 px-2 py-0.5 rounded">Paid</span>
                                        <?php else: ?>
                                            <span class="text-xs bg-gray-100 text-gray-800 px-2 py-0.5 rounded">Unpaid</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="ui-actions flex space-x-2">
                                <button onclick="editTypeModal('<?= $type['holiday_type_id'] ?>', '<?= htmlspecialchars(addslashes($type['type_name'])) ?>', '<?= htmlspecialchars(addslashes($type['description'])) ?>', '<?= $type['color_code'] ?>', '<?= $type['is_paid'] ?>', '<?= htmlspecialchars($type['pay_rule'] ?? 'none') ?>')" 
                                        class="ui-action-icon ui-action ui-action-edit p-2 bg-gray-800 hover:bg-gray-900 text-white rounded-lg transition-all duration-300 transform hover:scale-110 hover:shadow-lg"
                                        title="Edit Type" data-ui-action="edit" aria-label="Edit holiday type" type="button">
                                    <i data-lucide="pencil" aria-hidden="true"></i>
                                </button>
                                <button onclick="openDeleteTypeModal('<?= $type['holiday_type_id'] ?>', '<?= htmlspecialchars(addslashes($type['type_name'])) ?>')" 
                                        class="ui-action-icon ui-action ui-action-delete p-2 bg-red-500 hover:bg-red-700 text-white rounded-lg transition-all duration-300 transform hover:scale-110 hover:shadow-lg"
                                        title="Delete Type" data-ui-action="delete" aria-label="Delete holiday type" type="button">
                                    <i data-lucide="trash-2" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add/Edit Holiday Modal -->
    <div id="addHolidayModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="ui-modal-panel bg-white rounded-lg p-6 max-w-md w-full transform transition-all duration-300 scale-95 opacity-0">
            <div class="ui-modal-header flex justify-between items-center mb-4">
                <h3 id="modalTitle" class="ui-modal-title text-xl font-semibold">Add Holiday</h3>
                <button onclick="closeModal('addHolidayModal')" class="ui-button ui-button-secondary text-gray-500 hover:text-gray-700" data-ui-modal-close="" aria-label="Close dialog" type="button">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            
            <form method="POST" id="holidayForm">
                <input type="hidden" name="holiday_id" id="holiday_id">
                <input type="hidden" name="save_holiday" value="1">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Holiday Type *</label>
                        <select name="holiday_type_id" id="holiday_type_id" required class="w-full border rounded-lg p-2">
                            <option value="">Select Type</option>
                            <?php 
                            $types_result->data_seek(0);
                            while($type = $types_result->fetch_assoc()): 
                            ?>
                            <option value="<?= $type['holiday_type_id'] ?>" style="color: <?= $type['color_code'] ?>">
                                <?= htmlspecialchars($type['type_name']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Holiday Name *</label>
                        <input type="text" name="holiday_name" id="holiday_name" required 
                               class="w-full border rounded-lg p-2" placeholder="e.g., Christmas Day">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Holiday Date *</label>
                        <input type="text" name="holiday_date" id="holiday_date" required 
                               class="w-full border rounded-lg p-2 datepicker" placeholder="YYYY-MM-DD">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                        <textarea name="description" id="description" rows="3" 
                                  class="w-full border rounded-lg p-2" placeholder="Optional description"></textarea>
                    </div>
                    
                    <div class="flex items-center space-x-4">
                        <label class="flex items-center">
                            <input type="checkbox" name="is_recurring_yearly" id="is_recurring_yearly" value="1" 
                                   class="rounded border-gray-300 text-blue-600">
                            <span class="ml-2 text-sm text-gray-700">Recurring yearly</span>
                        </label>
                        
                        <label class="flex items-center">
                            <span class="mr-2 text-sm text-gray-700">Status:</span>
                            <select name="status" id="status" class="border rounded-lg p-1 text-sm">
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </label>
                    </div>
                    
                    <div class="ui-modal-footer flex justify-end space-x-2 pt-4">
                        <button type="button" onclick="closeModal('addHolidayModal')" 
                                class="ui-button ui-button-secondary px-4 py-2 border rounded-lg hover:bg-gray-50 transition-all duration-300" data-ui-modal-close="" aria-label="Cancel">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="ui-button ui-button-primary px-4 py-2 bg-gray-800 text-white rounded-lg hover:bg-gray-900 transition-all duration-300 transform hover:scale-105">
                            Save Holiday
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Add/Edit Holiday Type Modal -->
    <div id="addTypeModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="typeModalTitle">
        <div class="ui-modal-panel bg-white rounded-lg p-6 max-w-md w-full transform transition-all duration-300 scale-95 opacity-0">
            <div class="ui-modal-header flex justify-between items-center mb-4">
                <h3 id="typeModalTitle" class="ui-modal-title text-xl font-semibold">Add Holiday Type</h3>
                <button onclick="closeModal('addTypeModal')" class="ui-button ui-button-secondary text-gray-500 hover:text-gray-700" data-ui-modal-close="" aria-label="Close dialog" type="button">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            
            <form method="POST" id="typeForm">
                <input type="hidden" name="type_id" id="type_id">
                <input type="hidden" name="save_holiday_type" value="1">
                
                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Type Name *</label>
                        <input type="text" name="type_name" id="type_name" required 
                               class="w-full border rounded-lg p-2" placeholder="e.g., Regular Holiday">
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                        <textarea name="type_description" id="type_description" rows="2" 
                                  class="w-full border rounded-lg p-2" placeholder="Optional description"></textarea>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Color Code</label>
                        <div class="flex items-center space-x-2">
                            <input type="color" name="color_code" id="color_code" value="#3b82f6" 
                                   class="h-10 w-20 border rounded">
                            <input type="text" value="#3b82f6" class="border rounded-lg p-2 flex-1" 
                                   id="color_preview" readonly>
                        </div>
                    </div>
                    
                    <div class="flex items-center">
                        <label class="flex items-center">
                            <input type="checkbox" name="is_paid" id="is_paid" value="1" checked
                                   class="rounded border-gray-300 text-blue-600">
                            <span class="ml-2 text-sm text-gray-700">Paid Holiday</span>
                        </label>
                    </div>
                    <div>
                        <label class="block text-sm text-gray-700 mb-1" for="pay_rule">Pay when worked</label>
                        <select name="pay_rule" id="pay_rule" class="w-full border rounded-lg px-3 py-2">
                            <option value="regular">Regular holiday: +100% (200%)</option>
                            <option value="special">Special non-working day: +30% (130%)</option>
                            <option value="none">Normal working day (no premium)</option>
                        </select>
                    </div>
                    
                    <div class="ui-modal-footer flex justify-end space-x-2 pt-4">
                        <button type="button" onclick="closeModal('addTypeModal')" 
                                class="ui-button ui-button-secondary px-4 py-2 border rounded-lg hover:bg-gray-50 transition-all duration-300" data-ui-modal-close="" aria-label="Cancel">
                            Cancel
                        </button>
                        <button type="submit" 
                                class="ui-button ui-button-primary px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-all duration-300 transform hover:scale-105">
                            Save Type
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Copy Recurring Confirmation Modal -->
    <div id="copyModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="holiday-copyModal-title">
        <div id="copyModalContent" class="ui-modal-panel bg-white rounded-lg shadow-xl w-96 p-6 transform transition-all duration-300 scale-95 opacity-0">
            <div class="flex items-center justify-center mb-4">
                <div class="bg-blue-100 rounded-full p-3">
                    <i data-lucide="copy" class="h-8 w-8 text-blue-600"></i>
                </div>
            </div>
            <h2 class="ui-modal-title text-xl font-bold text-center mb-2" id="holiday-copyModal-title">Copy Recurring Holidays</h2>
            <p class="text-center text-gray-600 mb-6">
                Copy the fixed-date recurring holidays of <span class="font-semibold"><?= (int) $current_year ?></span> to <span class="font-semibold"><?= (int) $current_year + 1 ?></span>?
            </p>
            <form method="POST" class="flex justify-center space-x-3">
                <button type="button" onclick="closeCopyModal()"
                        class="ui-button ui-button-secondary px-6 py-2 rounded-lg bg-gray-300 hover:bg-gray-400 text-gray-700 font-medium transition-all duration-300 transform hover:scale-105" data-ui-modal-close="" aria-label="Cancel">
                    Cancel
                </button>
                <button type="submit" name="copy_recurring" value="<?= (int) $current_year ?>"
                        class="ui-button ui-button-primary px-6 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white font-medium transition-all duration-300 transform hover:scale-105 hover:shadow-lg">
                    Yes, Copy
                </button>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal for Holidays -->
    <div id="deleteModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="holiday-deleteModal-title">
        <div id="deleteModalContent" class="ui-modal-panel bg-white rounded-lg shadow-xl w-96 p-6 transform transition-all duration-300 scale-95 opacity-0">
            <div class="flex items-center justify-center mb-4">
                <div class="bg-red-100 rounded-full p-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5-4h4m-4 0a1 1 0 00-1 1v1h6V4a1 1 0 00-1-1m-4 0h4" />
                    </svg>
                </div>
            </div>
            <h2 class="ui-modal-title text-xl font-bold text-center mb-2" id="holiday-deleteModal-title">Confirm Delete</h2>
            <p id="deleteMessage" class="text-center text-gray-600 mb-6">
                Are you sure you want to delete "<span id="holidayNameDisplay" class="font-semibold"></span>"?<br>
                This action cannot be undone.
            </p>
            
            <form id="deleteForm" method="POST" class="flex justify-center space-x-3">
                <input type="hidden" name="holiday_id" id="delete_holiday_id">
                <input type="hidden" name="delete_holiday" value="1">
                
                <button type="button" onclick="closeDeleteModal()" 
                        class="ui-button ui-button-secondary px-6 py-2 rounded-lg bg-gray-300 hover:bg-gray-400 text-gray-700 font-medium transition-all duration-300 transform hover:scale-105" data-ui-modal-close="" aria-label="Cancel">
                    Cancel
                </button>
                <button type="submit" 
                        class="ui-button ui-button-danger px-6 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-medium transition-all duration-300 transform hover:scale-105 hover:shadow-lg">
                    Yes, Delete
                </button>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal for Holiday Types -->
    <div id="deleteTypeModal" class="ui-modal fixed inset-0 flex items-center justify-center bg-black/50 hidden z-50 transition-opacity duration-300" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="holiday-deleteTypeModal-title">
        <div id="deleteTypeModalContent" class="ui-modal-panel bg-white rounded-lg shadow-xl w-96 p-6 transform transition-all duration-300 scale-95 opacity-0">
            <div class="flex items-center justify-center mb-4">
                <div class="bg-red-100 rounded-full p-3">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5-4h4m-4 0a1 1 0 00-1 1v1h6V4a1 1 0 00-1-1m-4 0h4" />
                    </svg>
                </div>
            </div>
            <h2 class="ui-modal-title text-xl font-bold text-center mb-2" id="holiday-deleteTypeModal-title">Confirm Delete</h2>
            <p id="deleteTypeMessage" class="text-center text-gray-600 mb-6">
                Are you sure you want to delete "<span id="typeNameDisplay" class="font-semibold"></span>"?<br>
                This action cannot be undone.
            </p>
            
            <form id="deleteTypeForm" method="POST" class="flex justify-center space-x-3">
                <input type="hidden" name="type_id" id="delete_type_id">
                <input type="hidden" name="delete_holiday_type" value="1">
                
                <button type="button" onclick="closeDeleteTypeModal()" 
                        class="ui-button ui-button-secondary px-6 py-2 rounded-lg bg-gray-300 hover:bg-gray-400 text-gray-700 font-medium transition-all duration-300 transform hover:scale-105" data-ui-modal-close="" aria-label="Cancel">
                    Cancel
                </button>
                <button type="submit" 
                        class="ui-button ui-button-danger px-6 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-medium transition-all duration-300 transform hover:scale-105 hover:shadow-lg">
                    Yes, Delete
                </button>
            </form>
        </div>
    </div>

    <script>
        // Update color preview
        document.getElementById('color_code').addEventListener('input', function(e) {
            document.getElementById('color_preview').value = e.target.value;
        });

        // Modal Functions with Animations
        function openAddModal() {
            const modal = document.getElementById('addHolidayModal');
            const modalContent = modal.querySelector('.bg-white');
            
            document.getElementById('modalTitle').textContent = 'Add New Holiday';
            document.getElementById('holiday_id').value = '';
            document.getElementById('holidayForm').reset();
            
            modal.classList.remove('hidden');
            
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function openEditModal(id, typeId, name, date, desc, recurring, status) {
            const modal = document.getElementById('addHolidayModal');
            const modalContent = modal.querySelector('.bg-white');
            
            document.getElementById('modalTitle').textContent = 'Edit Holiday';
            document.getElementById('holiday_id').value = id;
            document.getElementById('holiday_type_id').value = typeId;
            document.getElementById('holiday_name').value = name;
            document.getElementById('holiday_date').value = date;
            document.getElementById('description').value = desc;
            document.getElementById('is_recurring_yearly').checked = recurring == 1;
            document.getElementById('status').value = status;
            
            modal.classList.remove('hidden');
            
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function openTypeModal() {
            const modal = document.getElementById('addTypeModal');
            const modalContent = modal.querySelector('.bg-white');
            
            document.getElementById('typeModalTitle').textContent = 'Add Holiday Type';
            document.getElementById('type_id').value = '';
            document.getElementById('typeForm').reset();
            document.getElementById('color_code').value = '#3b82f6';
            document.getElementById('color_preview').value = '#3b82f6';
            
            modal.classList.remove('hidden');
            
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function editTypeModal(id, name, desc, color, isPaid, payRule) {
            const payRuleField = document.getElementById('pay_rule');
            if (payRuleField) payRuleField.value = payRule || 'none';
            const modal = document.getElementById('addTypeModal');
            const modalContent = modal.querySelector('.bg-white');
            
            document.getElementById('typeModalTitle').textContent = 'Edit Holiday Type';
            document.getElementById('type_id').value = id;
            document.getElementById('type_name').value = name;
            document.getElementById('type_description').value = desc;
            document.getElementById('color_code').value = color;
            document.getElementById('color_preview').value = color;
            document.getElementById('is_paid').checked = isPaid == 1;
            
            modal.classList.remove('hidden');
            
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function openCopyModal() {
            const modal = document.getElementById('copyModal');
            const modalContent = document.getElementById('copyModalContent');
            modal.classList.remove('hidden');
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeCopyModal() {
            const modal = document.getElementById('copyModal');
            const modalContent = document.getElementById('copyModalContent');
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            modal.classList.add('hidden');
        }

        function openDeleteModal(holidayId, holidayName) {
            const modal = document.getElementById('deleteModal');
            const modalContent = document.getElementById('deleteModalContent');
            
            document.getElementById('holidayNameDisplay').textContent = holidayName;
            document.getElementById('delete_holiday_id').value = holidayId;
            
            modal.classList.remove('hidden');
            
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function openDeleteTypeModal(typeId, typeName) {
            const modal = document.getElementById('deleteTypeModal');
            const modalContent = document.getElementById('deleteTypeModalContent');
            
            document.getElementById('typeNameDisplay').textContent = typeName;
            document.getElementById('delete_type_id').value = typeId;
            
            modal.classList.remove('hidden');
            
            setTimeout(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            }, 10);
        }

        function closeModal(modalId) {
            const modal = document.getElementById(modalId);
            const modalContent = modal.querySelector('.bg-white');
            
            if (modalContent) {
                modalContent.classList.remove('scale-100', 'opacity-100');
                modalContent.classList.add('scale-95', 'opacity-0');
                
                modal.classList.add('hidden');
            } else {
                modal.classList.add('hidden');
            }
        }

        function closeDeleteModal() {
            const modal = document.getElementById('deleteModal');
            const modalContent = document.getElementById('deleteModalContent');
            
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            
            modal.classList.add('hidden');
        }

        function closeDeleteTypeModal() {
            const modal = document.getElementById('deleteTypeModal');
            const modalContent = document.getElementById('deleteTypeModalContent');
            
            modalContent.classList.remove('scale-100', 'opacity-100');
            modalContent.classList.add('scale-95', 'opacity-0');
            
            modal.classList.add('hidden');
        }

        // Shared components.js handles backdrop clicks and Escape through each
        // dialog's existing close button, including after workspace navigation
        // converts inline onclick attributes into scoped event listeners.

        // Re-render lucide icons
        lucide.createIcons();
    </script>
</body>
</html>
