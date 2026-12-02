<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
include __DIR__ . '/../../config/database/connection.php';

if (!isset($conn)) {
    die("Database connection not found.");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("HTTP/1.1 405 Method Not Allowed");
    exit;
}

$officeName = trim($_POST['office_name'] ?? '');
$latitude   = $_POST['latitude'] ?? '';
$longitude  = $_POST['longitude'] ?? '';
$radius     = $_POST['radius'] ?? '';

if ($officeName === '' || $latitude === '' || $longitude === '' || $radius === '') {
    $_SESSION['flash_message'] = "❌ All fields are required.";
    $_SESSION['flash_type'] = "error";
    header("Location: setOfficeLocation.php");
    exit;
}

$latitude  = floatval($latitude);
$longitude = floatval($longitude);
$radius    = intval($radius);

if ($latitude == 0 || $longitude == 0) {
    $_SESSION['flash_message'] = "❌ Invalid GPS coordinates.";
    $_SESSION['flash_type'] = "error";
    header("Location: setOfficeLocation.php");
    exit;
}

$stmt = mysqli_prepare(
    $conn,
    "INSERT INTO office_locations (office_name, latitude, longitude, allowed_radius)
     VALUES (?, ?, ?, ?)"
);

if (!$stmt) {
    die("Prepare failed: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $stmt,
    "sddi",
    $officeName,
    $latitude,
    $longitude,
    $radius
);

if (mysqli_stmt_execute($stmt)) {
    $_SESSION['flash_message'] = "✅ Office location saved successfully.";
    $_SESSION['flash_type'] = "success";
} else {
    $_SESSION['flash_message'] = "❌ Failed to save location.";
    $_SESSION['flash_type'] = "error";
}

mysqli_stmt_close($stmt);
header("Location: setOfficeLocation.php");
exit;
