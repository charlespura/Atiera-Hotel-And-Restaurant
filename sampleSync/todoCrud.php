<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../dbconnection/mainDb.php'; // your DB connection

// Handle Add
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

// Handle Update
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

// Handle Delete
if (isset($_GET['delete'])) {
    $todo_id = mysqli_real_escape_string($conn, $_GET['delete']);
    mysqli_query($conn, "DELETE FROM todos WHERE todo_id='$todo_id'");
    header("Location: todocrud.php");
    exit;
}

// Fetch single todo for editing
$edit = null;
if (isset($_GET['edit'])) {
    $todo_id = mysqli_real_escape_string($conn, $_GET['edit']);
    $res = mysqli_query($conn, "SELECT * FROM todos WHERE todo_id='$todo_id'");
    $edit = mysqli_fetch_assoc($res);
}

// Fetch all todos
$todos = mysqli_query($conn, "SELECT * FROM todos ORDER BY created_at DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Todo CRUD</title>
    <style>
        table { border-collapse: collapse; width: 100%; margin-top: 20px;}
        table, th, td { border: 1px solid #ccc; padding: 8px; text-align: left;}
        form { margin-top: 20px; }
        input, select { padding: 5px; margin: 5px;}
    </style>
</head>
<body>
    <h2>Todo CRUD</h2>

    <form method="post">
        <input type="hidden" name="todo_id" value="<?= $edit['todo_id'] ?? '' ?>">
        <label>Todo Code: <input type="text" name="todo_code" value="<?= $edit['todo_code'] ?? '' ?>" required></label>
        <label>Employee ID: <input type="text" name="employee_id" value="<?= $edit['employee_id'] ?? '' ?>" required></label>
        <label>Title: <input type="text" name="title" value="<?= $edit['title'] ?? '' ?>" required></label>
        <label>Description: <input type="text" name="description" value="<?= $edit['description'] ?? '' ?>"></label>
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
        <label>Due Date: <input type="date" name="due_date" value="<?= $edit['due_date'] ?? '' ?>"></label>
        <button type="submit" name="<?= $edit ? 'update' : 'add' ?>"><?= $edit ? 'Update' : 'Add' ?></button>
        <?php if($edit): ?>
            <a href="todocrud.php">Cancel</a>
        <?php endif; ?>
    </form>

    <table>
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
        </tr>
        <?php while($row = mysqli_fetch_assoc($todos)): ?>
            <tr>
                <td><?= htmlspecialchars($row['todo_code']) ?></td>
                <td><?= htmlspecialchars($row['employee_id']) ?></td>
                <td><?= htmlspecialchars($row['title']) ?></td>
                <td><?= htmlspecialchars($row['description']) ?></td>
                <td><?= htmlspecialchars($row['status']) ?></td>
                <td><?= htmlspecialchars($row['priority']) ?></td>
                <td><?= htmlspecialchars($row['due_date']) ?></td>
                <td><?= $row['sync_status'] == '1' ? 'Synced' : 'Not Synced' ?></td>
                <td>
                    <a href="?edit=<?= $row['todo_id'] ?>">Edit</a> | 
                    <a href="?delete=<?= $row['todo_id'] ?>" onclick="return confirm('Delete this todo?')">Delete</a>
                </td>
            </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>
