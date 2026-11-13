<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$apiUrl = "https://hr3.atierahotelandrestaurant.com/sampleSync/todos_api.php";
include __DIR__ . '/../../config/database/employee.php';

// Fetch API data
$todosJson = file_get_contents($apiUrl);
if (!$todosJson) {
    echo "Failed to fetch TODO API data.\n";
    exit;
}

$todos = json_decode($todosJson, true);
if (!$todos) {
    echo "Invalid JSON data from TODO API.\n";
    exit;
}

foreach ($todos as $todo) {

    $todoCode = mysqli_real_escape_string($conn, $todo['todo_id']);

    // Skip existing todo
    $sql = "SELECT todo_id FROM todos WHERE todo_code = '$todoCode'";
    $result = mysqli_query($conn, $sql);
    if (mysqli_num_rows($result) > 0) {
        continue;
    }

    // Employee mapping (NO foreign key, just value storage)
    $employeeId = mysqli_real_escape_string($conn, $todo['employee_id']);

    // Todo fields
    $todoId = uniqid();
    $title = mysqli_real_escape_string($conn, $todo['title']);
    $description = mysqli_real_escape_string($conn, $todo['description'] ?? '');
    $status = mysqli_real_escape_string($conn, $todo['status'] ?? 'pending');
    $priority = mysqli_real_escape_string($conn, $todo['priority'] ?? 'medium');
    $dueDate = $todo['due_date'] ?? null;

    $sqlInsertTodo = "INSERT INTO todos
        (todo_id, todo_code, employee_id, title, description, status, priority, due_date)
        VALUES
        ('$todoId', '$todoCode', '$employeeId', '$title', '$description', '$status', '$priority', '$dueDate')";

    mysqli_query($conn, $sqlInsertTodo);
}

echo "Todo sync completed.\n";
mysqli_close($conn);
