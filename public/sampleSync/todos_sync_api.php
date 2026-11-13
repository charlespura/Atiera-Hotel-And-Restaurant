<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php'; // cloud DB

// Get JSON POST data
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => 0, 'message' => 'No data received']);
    exit;
}

// Escape values
$todoCode = mysqli_real_escape_string($conn, $data['todo_id']);
$employeeId = mysqli_real_escape_string($conn, $data['employee_id']);
$title = mysqli_real_escape_string($conn, $data['title']);
$description = mysqli_real_escape_string($conn, $data['description']);
$status = mysqli_real_escape_string($conn, $data['status']);
$priority = mysqli_real_escape_string($conn, $data['priority']);
$dueDate = $data['due_date'] ? "'".$data['due_date']."'" : "NULL";

// Check if todo exists
$res = mysqli_query($conn, "SELECT todo_id FROM todos WHERE todo_code='$todoCode'");

if (mysqli_num_rows($res) > 0) {
    // Update existing
    $sql = "UPDATE todos SET 
                employee_id='$employeeId',
                title='$title',
                description='$description',
                status='$status',
                priority='$priority',
                due_date=$dueDate
            WHERE todo_code='$todoCode'";
} else {
    // Insert new
    $sql = "INSERT INTO todos (todo_id, todo_code, employee_id, title, description, status, priority, due_date, created_at)
            VALUES ('".uniqid()."', '$todoCode', '$employeeId', '$title', '$description', '$status', '$priority', $dueDate, NOW())";
}

if (mysqli_query($conn, $sql)) {
    echo json_encode(['success' => 1]);
} else {
    echo json_encode(['success' => 0, 'message' => mysqli_error($conn)]);
}
