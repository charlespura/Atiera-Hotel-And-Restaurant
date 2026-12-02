<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
session_start();
require_once __DIR__ . '/../../app/Support/db.php';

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

try {
    hr_exec("INSERT INTO office_locations (office_name, latitude, longitude, allowed_radius) VALUES (?, ?, ?, ?)",
        [$officeName, $latitude, $longitude, $radius]);
    $_SESSION['flash_message'] = "✅ Office location saved successfully.";
    $_SESSION['flash_type'] = "success";
} catch (mysqli_sql_exception $e) {
    error_log('Office location save failed: ' . $e->getMessage());
    $_SESSION['flash_message'] = "❌ Failed to save location.";
    $_SESSION['flash_type'] = "error";
}

header("Location: setOfficeLocation.php");
exit;
