<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require __DIR__ . '/../config/database/connection.php';
$sql = file_get_contents(__DIR__ . '/../database/migrations/20261113_chatbot_workflows.sql');
$conn->query($sql);
$conn->close();
echo "Chatbot workflow migration applied.\n";
