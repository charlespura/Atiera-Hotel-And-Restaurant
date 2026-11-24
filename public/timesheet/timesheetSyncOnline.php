<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
// timesheetSyncOnline.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// --- Include DB connection ---
include __DIR__ . '/../../config/database/main.php';

// --- API URL ---
$apiUrl = "https://hr3.atierahotelandrestaurant.com/api/timesheetApiSync.php";

// --- Fetch timesheets from API ---
$timesheetsJson = file_get_contents($apiUrl);
if (!$timesheetsJson) {
    die("Failed to fetch timesheets from API.");
}

$timesheets = json_decode($timesheetsJson, true);
if (!$timesheets) {
    die("Invalid JSON from API.");
}

$inserted = 0;
$updated = 0;

foreach ($timesheets as $ts) {

    $timesheet_id = mysqli_real_escape_string($conn, $ts['timesheet_id']);
    $user_id      = mysqli_real_escape_string($conn, $ts['user_id']);
    $schedule_id  = isset($ts['schedule_id']) ? mysqli_real_escape_string($conn, $ts['schedule_id']) : NULL;
    $period_start = $ts['period_start'];
    $period_end   = $ts['period_end'];
    $total_hours  = $ts['total_hours'] ?? 0;
    $break_hours  = $ts['break_hours'] ?? 0;
    $overtime_hours = $ts['overtime_hours'] ?? 0;
    $undertime_hours = $ts['undertime_hours'] ?? 0;
    $late_minutes = $ts['late_minutes'] ?? 0;
    $break_violation = $ts['break_violation'] ?? 0;
    $status       = $ts['status'] ?? 'Pending';
    $remarks      = isset($ts['remarks']) ? mysqli_real_escape_string($conn, $ts['remarks']) : NULL;
    $created_at   = $ts['created_at'];
    $updated_at   = $ts['updated_at'];
    $sync_status  = $ts['sync_status'] ?? 1;

    // --- Check if timesheet already exists ---
    $checkSql = "SELECT timesheet_id FROM timesheet WHERE timesheet_id = '$timesheet_id'";
    $result = mysqli_query($conn, $checkSql);

    if (mysqli_num_rows($result) > 0) {
        // Update existing timesheet
        $updateSql = "UPDATE timesheet SET
            user_id='$user_id',
            schedule_id=" . ($schedule_id ? "'$schedule_id'" : "NULL") . ",
            period_start='$period_start',
            period_end='$period_end',
            total_hours='$total_hours',
            break_hours='$break_hours',
            overtime_hours='$overtime_hours',
            undertime_hours='$undertime_hours',
            late_minutes='$late_minutes',
            break_violation='$break_violation',
            status='$status',
            remarks=" . ($remarks ? "'$remarks'" : "NULL") . ",
            created_at='$created_at',
            updated_at='$updated_at',
            sync_status='$sync_status'
            WHERE timesheet_id='$timesheet_id'";

        mysqli_query($conn, $updateSql);
        $updated++;
    } else {
        // Insert new timesheet
        $insertSql = "INSERT INTO timesheet (
            timesheet_id, user_id, schedule_id, period_start, period_end,
            total_hours, break_hours, overtime_hours, undertime_hours, late_minutes,
            break_violation, status, remarks, created_at, updated_at, sync_status
        ) VALUES (
            '$timesheet_id',
            '$user_id',
            " . ($schedule_id ? "'$schedule_id'" : "NULL") . ",
            '$period_start',
            '$period_end',
            '$total_hours',
            '$break_hours',
            '$overtime_hours',
            '$undertime_hours',
            '$late_minutes',
            '$break_violation',
            '$status',
            " . ($remarks ? "'$remarks'" : "NULL") . ",
            '$created_at',
            '$updated_at',
            '$sync_status'
        )";

        mysqli_query($conn, $insertSql);
        $inserted++;
    }
}

echo "<div class='p-4 bg-green-100 text-green-800 rounded'>
        Timesheet sync completed: <strong>$inserted inserted</strong>, <strong>$updated updated</strong>.
      </div>";

mysqli_close($conn);
?>
<script>
// Optional: auto-refresh every 1 min
setTimeout(() => {
    location.reload();
}, 60000);
</script>
