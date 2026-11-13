<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php'; // local DB

$cloudApiUrl = "https://hr3.atierahotelandrestaurant.com/sampleSync/todos_sync_api.php";

// 1. Get all local todos that are not yet synced
$sql = "SELECT * FROM todos WHERE sync_status = 0";
$result = mysqli_query($conn, $sql);

if (!$result) {
    die("Error fetching local todos: " . mysqli_error($conn));
}

while ($todo = mysqli_fetch_assoc($result)) {

    // 2. Prepare JSON data exactly like your example
    $data = [
        'todo_id' => $todo['todo_code'],   // use todo_code as unique identifier
        'employee_id' => $todo['employee_id'],
        'title' => $todo['title'],
        'description' => $todo['description'],
        'status' => $todo['status'],
        'priority' => $todo['priority'],
        'due_date' => $todo['due_date'] ?? null
    ];

    // 3. Send JSON POST to cloud
    $ch = curl_init($cloudApiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $response = curl_exec($ch);

    if (curl_errno($ch)) {
        echo 'cURL error: ' . curl_error($ch) . "\n";
        continue;
    }

    curl_close($ch);

    $resp = json_decode($response, true);

    // 4. If cloud responded success, mark as synced locally
    if (isset($resp['success']) && $resp['success'] == 1) {
        mysqli_query($conn, "UPDATE todos SET sync_status = 1 WHERE todo_id = '".$todo['todo_id']."'");
    } else {
        echo "Cloud sync failed for todo_code: ".$todo['todo_code']." Response: ".$response."\n";
    }
}

echo "Local → Cloud TODO sync completed.\n";
