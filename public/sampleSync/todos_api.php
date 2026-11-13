<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php';

// Fetch all todos from database
$sql = "SELECT todo_code, employee_id, title, description, status, priority, due_date
        FROM todos
        ORDER BY created_at DESC";

$result = mysqli_query($conn, $sql);

$todos = [];

if ($result && mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $todos[] = [
            'todo_id' => $row['todo_code'],
            'employee_id' => $row['employee_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'status' => $row['status'],
            'priority' => $row['priority'],
            'due_date' => $row['due_date'],
        ];
    }
}

// Output JSON
header('Content-Type: application/json');
echo json_encode($todos, JSON_PRETTY_PRINT);

mysqli_close($conn);
