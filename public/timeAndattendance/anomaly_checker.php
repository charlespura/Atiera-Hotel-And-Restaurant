<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include __DIR__ . '/../../config/database/main.php';

// -----------------------------
// Fetch attendance data
// -----------------------------
$attendanceJson = @file_get_contents("https://hr3.atierahotelandrestaurant.com/api/TimeandAttendance.php");
if ($attendanceJson === false) {
    die("Failed to fetch attendance data.");
}
$attendanceData = json_decode($attendanceJson, true) ?: [];

// -----------------------------
// Process each attendance record
// -----------------------------
foreach ($attendanceData as $record) {
    $employeeId = $record['employee_id'] ?? '';
    $workDateRaw = $record['work_date'] ?? '';

    // -----------------------------
    // Validate and format date
    // -----------------------------
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDateRaw)) {
        continue; // skip invalid or incomplete dates
    }
    $workDate = $workDateRaw;

    // -----------------------------
    // Skip if already exists in attendance_anomalies
    // -----------------------------
    $check = $conn->prepare("SELECT id FROM attendance_anomalies WHERE employee_id = ? AND work_date = ?");
    $check->bind_param("ss", $employeeId, $workDate);
    $check->execute();
    $check->store_result();
    if ($check->num_rows > 0) {
        $check->close();
        continue; // already processed
    }
    $check->close();

    // -----------------------------
    // Rule-based anomaly detection
    // -----------------------------
    $anomalies = [];
    $rawScore = 0; // raw score before normalization

    if (!empty($record['clock_in']) && !empty($record['clock_out'])) {
        $shiftSeconds = strtotime($record['clock_out']) - strtotime($record['clock_in']);
        if ($shiftSeconds < 120) { 
            $anomalies[] = "Invalid Shift";
            $rawScore += 50; 
        } elseif ($shiftSeconds < 4 * 3600) { 
            $anomalies[] = "Short Shift";
            $rawScore += 20; 
        }
    }

    if (($record['break_in'] ?? '') === "Not Started" || ($record['break_out'] ?? '') === "Not Ended") {
        $anomalies[] = "Missing Break";
        $rawScore += 10;
    }

    if (empty($record['clock_out'])) {
        $anomalies[] = "Incomplete Shift";
        $rawScore += 20;
    }

    // -----------------------------
    // Skip if raw score is 0
    // -----------------------------
    if ($rawScore === 0 || empty($anomalies)) {
        continue; 
    }

    // -----------------------------
    // Normalize score to 0-100%
    // -----------------------------
    $maxScore = 100; // max possible score
    $anomalyScore = round(($rawScore / $maxScore) * 100);

    // -----------------------------
    // Human-readable explanation
    // -----------------------------
    $explanations = [];
    foreach ($anomalies as $anomaly) {
        switch ($anomaly) {
            case "Invalid Shift":
                $explanations[] = "The recorded shift is extremely short and likely invalid.";
                break;
            case "Short Shift":
                $explanations[] = "The shift duration is shorter than expected, please check if the employee left early.";
                break;
            case "Missing Break":
                $explanations[] = "The employee did not properly start or end their break.";
                break;
            case "Incomplete Shift":
                $explanations[] = "The employee clocked in but did not clock out.";
                break;
            default:
                $explanations[] = "Anomaly detected: $anomaly";
        }
    }
    $explanationText = implode(" ", $explanations);

    // -----------------------------
    // Save anomaly in attendance_anomalies
    // -----------------------------
    $stmt = $conn->prepare("
        INSERT INTO attendance_anomalies (employee_id, work_date, anomalies, explanation, anomaly_score) 
        VALUES (?, ?, ?, ?, ?)
    ");
    $jsonAnomalies = json_encode($anomalies);
    $stmt->bind_param("ssssi", $employeeId, $workDate, $jsonAnomalies, $explanationText, $anomalyScore);
    $stmt->execute();
    $stmt->close();
}

// -----------------------------
// Success message & redirect
// -----------------------------
$_SESSION['flash_message'] = "✅ Anomaly check completed!";
header("Location: timeAnomaly.php");
exit;
