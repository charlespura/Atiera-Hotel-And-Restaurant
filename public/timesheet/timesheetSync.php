<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php';

// Cloud API URL
$cloudApiUrl = "https://hr3.atierahotelandrestaurant.com/timesheet/timesheet_sync_api.php";

// Fetch unsynced timesheets
$sql = "SELECT * FROM timesheet WHERE sync_status IS NULL OR sync_status = 0";
$result = mysqli_query($conn, $sql);

if (!$result) {
    header("Location: ../settings/syncToCloud.php?status=error");
    exit;
}

$successCount = 0;
$failCount = 0;

while ($ts = mysqli_fetch_assoc($result)) {

    $data = [
        'timesheet_id'    => $ts['timesheet_id'],
        'user_id'         => $ts['user_id'],
        'schedule_id'     => $ts['schedule_id'],
        'period_start'    => $ts['period_start'] ?? null,
        'period_end'      => $ts['period_end'] ?? null,
        'total_hours'     => $ts['total_hours'] ?? null,
        'break_hours'     => $ts['break_hours'] ?? null,
        'overtime_hours'  => $ts['overtime_hours'] ?? null,
        'undertime_hours' => $ts['undertime_hours'] ?? null,
        'late_minutes'    => $ts['late_minutes'] ?? null,
        'break_violation' => $ts['break_violation'] ?? null,
        'status'          => $ts['status'] ?? null,
        'remarks'         => $ts['remarks'] ?? null,
        'created_at'      => $ts['created_at'] ?? null,
        'updated_at'      => $ts['updated_at'] ?? null,
    ];

    $ch = curl_init($cloudApiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        $failCount++;
        curl_close($ch);
        continue;
    }

    curl_close($ch);

    $resp = json_decode($response, true);

    if (isset($resp['success']) && $resp['success'] == 1) {
        mysqli_query(
            $conn,
            "UPDATE timesheet SET sync_status = 1 WHERE timesheet_id = '{$ts['timesheet_id']}'"
        );
        $successCount++;
    } else {
        $failCount++;
    }
}

// Redirect result
if ($successCount > 0 && $failCount === 0) {
    header("Location: ../settings/syncToCloud.php?status=success");
} elseif ($successCount > 0 && $failCount > 0) {
    header("Location: ../settings/syncToCloud.php?status=partial");
} else {
    header("Location: ../settings/syncToCloud.php?status=error");
}

exit;
