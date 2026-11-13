<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../../config/database/main.php'; // local DB connection
$cloudApiUrl = "https://hr3.atierahotelandrestaurant.com/sampleSync/todos_sync_api.php";

// -------------------- Handle Add --------------------
if (isset($_POST['add'])) {
    $todo_code = mysqli_real_escape_string($conn, $_POST['todo_code']);
    $employee_id = mysqli_real_escape_string($conn, $_POST['employee_id']);
    $title = mysqli_real_escape_string($conn, $_POST['title']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    $priority = mysqli_real_escape_string($conn, $_POST['priority']);
    $due_date = !empty($_POST['due_date']) ? "'".mysqli_real_escape_string($conn, $_POST['due_date'])."'" : "NULL";

    $todo_id = uniqid();
    $sql = "INSERT INTO todos (todo_id, todo_code, employee_id, title, description, status, sync_status, priority, due_date, created_at)
            VALUES ('$todo_id', '$todo_code', '$employee_id', '$title', '$description', '$status', '0', '$priority', $due_date, NOW())";
    mysqli_query($conn, $sql);
    header("Location: todocrud.php");
    exit;
}

// -------------------- Handle Update --------------------
if (isset($_POST['update'])) {
    $todo_id = mysqli_real_escape_string($conn, $_POST['todo_id']);
    $todo_code = mysqli_real_escape_string($conn, $_POST['todo_code']);
    $employee_id = mysqli_real_escape_string($conn, $_POST['employee_id']);
    $title = mysqli_real_escape_string($conn, $_POST['title']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    $priority = mysqli_real_escape_string($conn, $_POST['priority']);
    $due_date = !empty($_POST['due_date']) ? "'".mysqli_real_escape_string($conn, $_POST['due_date'])."'" : "NULL";

    $sql = "UPDATE todos SET
            todo_code='$todo_code',
            employee_id='$employee_id',
            title='$title',
            description='$description',
            status='$status',
            priority='$priority',
            due_date=$due_date,
            sync_status='0'
            WHERE todo_id='$todo_id'";
    mysqli_query($conn, $sql);
    header("Location: todocrud.php");
    exit;
}

// -------------------- Handle Delete --------------------
if (isset($_GET['delete'])) {
    $todo_id = mysqli_real_escape_string($conn, $_GET['delete']);
    mysqli_query($conn, "DELETE FROM todos WHERE todo_id='$todo_id'");
    header("Location: todocrud.php");
    exit;
}

// -------------------- Fetch single todo for editing --------------------
$edit = null;
if (isset($_GET['edit'])) {
    $todo_id = mysqli_real_escape_string($conn, $_GET['edit']);
    $res = mysqli_query($conn, "SELECT * FROM todos WHERE todo_id='$todo_id'");
    $edit = mysqli_fetch_assoc($res);
}

// -------------------- Manual Sync Online --------------------
if (isset($_POST['sync_online'])) {
    $result = mysqli_query($conn, "SELECT * FROM todos WHERE sync_status='0'");
    while ($todo = mysqli_fetch_assoc($result)) {
        $data = [
            'todo_id' => $todo['todo_code'],
            'employee_id' => $todo['employee_id'],
            'title' => $todo['title'],
            'description' => $todo['description'],
            'status' => $todo['status'],
            'priority' => $todo['priority'],
            'due_date' => $todo['due_date'] ?? null
        ];

        $ch = curl_init($cloudApiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $response = curl_exec($ch);
        curl_close($ch);

        $resp = json_decode($response, true);
        if (isset($resp['success']) && $resp['success']==1) {
            mysqli_query($conn, "UPDATE todos SET sync_status='1' WHERE todo_id='".$todo['todo_id']."'");
        }
    }
    header("Location: todocrud.php");
    exit;
}

// -------------------- AJAX Handlers --------------------
if (isset($_GET['fetch_table'])) {
    $todos = mysqli_query($conn, "SELECT * FROM todos ORDER BY created_at DESC");
    echo "<div class='ui-table-scroll overflow-x-auto'><table class='ui-table'>
        <tr>
            <th>Todo Code</th>
            <th>Employee ID</th>
            <th>Title</th>
            <th>Description</th>
            <th>Status</th>
            <th>Priority</th>
            <th>Due Date</th>
            <th>Sync Status</th>
            <th>Actions</th>
        </tr>";
    while($row = mysqli_fetch_assoc($todos)){
        echo "<tr>
            <td>".htmlspecialchars($row['todo_code'] ?? '')."</td>
            <td>".htmlspecialchars($row['employee_id'] ?? '')."</td>
            <td>".htmlspecialchars($row['title'] ?? '')."</td>
            <td>".htmlspecialchars($row['description'] ?? '')."</td>
            <td>".htmlspecialchars($row['status'] ?? '')."</td>
            <td>".htmlspecialchars($row['priority'] ?? '')."</td>
            <td>".htmlspecialchars($row['due_date'] ?? '')."</td>
            <td>".($row['sync_status']=='1'?'Synced':'Not Synced')."</td>
            <td><div class='ui-actions'>
                <a href='?edit=".$row['todo_id']."' class='ui-action ui-action-edit' data-ui-action='edit' aria-label='Edit todo' title='Edit todo'><i data-lucide='pencil' aria-hidden='true'></i> Edit</a>
                <a href='?delete=".$row['todo_id']."' data-ui-confirm='Delete this todo?' class='ui-action ui-action-delete ui-action-icon' data-ui-action='delete' aria-label='Delete todo' title='Delete todo'><i data-lucide='trash-2' aria-hidden='true'></i> <span class='sr-only'>Delete todo</span></a>
            </div></td>
        </tr>";
    }
    echo "</table></div>";
    exit;
}

if (isset($_GET['auto_sync'])) {
    $result = mysqli_query($conn, "SELECT * FROM todos WHERE sync_status='0'");
    while ($todo = mysqli_fetch_assoc($result)) {
        $data = [
            'todo_id' => $todo['todo_code'],
            'employee_id' => $todo['employee_id'],
            'title' => $todo['title'],
            'description' => $todo['description'],
            'status' => $todo['status'],
            'priority' => $todo['priority'],
            'due_date' => $todo['due_date'] ?? null
        ];

        $ch = curl_init($cloudApiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        $response = curl_exec($ch);
        curl_close($ch);

        $resp = json_decode($response, true);
        if (isset($resp['success']) && $resp['success']==1) {
            mysqli_query($conn, "UPDATE todos SET sync_status='1' WHERE todo_id='".$todo['todo_id']."'");
        }
    }
    echo "Auto-sync done";
    exit;
}
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Todo CRUD</title>
<style>
table { border-collapse: collapse; width: 100%; margin-top: 20px;}
table, th, td { border: 1px solid #ccc; padding: 8px; text-align: left;}
form { margin-top: 20px; }
input, select, button { padding: 5px; margin: 5px;}
</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>
<h2>Todo CRUD</h2>

<!-- Add / Update Form -->
<form method="post">
    <input type="hidden" name="todo_id" value="<?= $edit['todo_id'] ?? '' ?>">
    <label>Todo Code: <input type="text" name="todo_code" value="<?= htmlspecialchars($edit['todo_code'] ?? '') ?>" required></label>
    <label>Employee ID: <input type="text" name="employee_id" value="<?= htmlspecialchars($edit['employee_id'] ?? '') ?>" required></label>
    <label>Title: <input type="text" name="title" value="<?= htmlspecialchars($edit['title'] ?? '') ?>" required></label>
    <label>Description: <input type="text" name="description" value="<?= htmlspecialchars($edit['description'] ?? '') ?>"></label>
    <label>Status:
        <select name="status">
            <option value="pending" <?= ($edit['status'] ?? '')=='pending' ? 'selected' : '' ?>>Pending</option>
            <option value="completed" <?= ($edit['status'] ?? '')=='completed' ? 'selected' : '' ?>>Completed</option>
        </select>
    </label>
    <label>Priority:
        <select name="priority">
            <option value="low" <?= ($edit['priority'] ?? '')=='low' ? 'selected' : '' ?>>Low</option>
            <option value="medium" <?= ($edit['priority'] ?? '')=='medium' ? 'selected' : '' ?>>Medium</option>
            <option value="high" <?= ($edit['priority'] ?? '')=='high' ? 'selected' : '' ?>>High</option>
        </select>
    </label>
    <label>Due Date: <input type="date" name="due_date" value="<?= htmlspecialchars($edit['due_date'] ?? '') ?>"></label>
    <button type="submit" class="ui-button ui-button-primary" name="<?= $edit ? 'update' : 'add' ?>"><?= $edit ? 'Update' : 'Add' ?></button>
    <?php if($edit): ?><a href="todocrud.php" class="ui-button ui-button-secondary">Cancel</a><?php endif; ?>
</form>

<!-- Manual Sync Button -->
<form method="post">
    <button type="submit" name="sync_online" class="ui-button ui-button-secondary">Sync Online</button>
</form>

<!-- Todos Table (loaded via AJAX) -->
<div id="todo-table"></div>

<script>
// Auto-refresh table every 3 seconds
function refreshTable() {
    fetch('todocrud.php?fetch_table=1')
    .then(res => res.text())
    .then(html => document.getElementById('todo-table').innerHTML = html);
}

// Auto-sync online every 5 seconds if online
function autoSync() {
    if (navigator.onLine) {
        fetch('todocrud.php?auto_sync=1')
        .then(res => res.text())
        .then(data => console.log('Auto-sync done'));
    }
}

refreshTable();
setInterval(refreshTable, 3000);
setInterval(autoSync, 5000);
</script>
</body>
</html>
