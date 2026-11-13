<?php
require __DIR__ . "/../../config/database/superadmin.php";


/* ===== SESSION TIMEOUT (5 MINUTES) ===== */
$timeout = 300;
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY']) > $timeout) {
    session_unset();
    session_destroy();
    header("Location: login.php?timeout=1");
    exit;
}
$_SESSION['LAST_ACTIVITY'] = time();

/* ===== AUTH CHECK ===== */
if (!isset($_SESSION['super_admin'])) {
    die("Unauthorized");
}

/* ===== HANDLE FORM SUBMISSIONS ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Add Department
    if (isset($_POST['add_department'])) {
        $dep_name = trim($_POST['department_name']);
        $secret_key = bin2hex(random_bytes(16)); // 32 char random key
        $stmt = $conn->prepare("INSERT INTO department_secrets (department, secret_key, is_active) VALUES (?, ?, 1)");
        $stmt->bind_param("ss", $dep_name, $secret_key);
        $stmt->execute();
    }

    // Update Department (name / status / regenerate key)
    if (isset($_POST['update_department'])) {
        $dep_id = $_POST['dep_id'];
        $new_name = trim($_POST['department_name']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        // regenerate key if requested
        if (isset($_POST['regenerate_key'])) {
            $new_key = bin2hex(random_bytes(16));
            $stmt = $conn->prepare("UPDATE department_secrets SET department=?, is_active=?, secret_key=? WHERE id=?");
            $stmt->bind_param("sisi", $new_name, $is_active, $new_key, $dep_id);
        } else {
            $stmt = $conn->prepare("UPDATE department_secrets SET department=?, is_active=? WHERE id=?");
            $stmt->bind_param("sii", $new_name, $is_active, $dep_id);
        }
        $stmt->execute();
    }

    header("Location: manage_departments.php");
    exit;
}

/* ===== FETCH DEPARTMENTS ===== */
$departments = $conn->query("SELECT * FROM department_secrets ORDER BY id ASC");
?>

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html>
<head>
<title>Manage Departments</title>
<style>
body{ font-family: Arial, sans-serif; background:#f4f6f9; margin:20px;}
h2{ margin-bottom:10px; }
table{ width:100%; border-collapse:collapse; margin-top:20px;}
th, td{ border:1px solid #ccc; padding:8px; text-align:center;}
th{ background:#007bff; color:#fff;}
input[type=text]{ width:100%; padding:5px;}
.btn{ padding:5px 10px; border:none; border-radius:4px; cursor:pointer;}
.btn.add{ background:#28a745; color:#fff;}
.btn.update{ background:#007bff; color:#fff;}
.btn.red{ background:#dc3545; color:#fff;}
form{ margin:0;}
</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>

<h2>Manage Departments</h2>
<a href="dashboard.php" class="btn">Back to Dashboard</a>

<!-- Add New Department -->
<h3>Add New Department</h3>
<form method="POST">
    <input type="text" name="department_name" placeholder="Department Name" required>
    <button type="submit" name="add_department" class="ui-button ui-button-primary btn add">Add</button>
</form>

<!-- Existing Departments -->
<h3>Existing Departments</h3>
<div class="ui-table-scroll overflow-x-auto"><table class="ui-table">
    <tr>
        <th>ID</th>
        <th>Department</th>
        <th>Secret Key</th>
        <th>Active</th>
        <th>Actions</th>
    </tr>
    <?php while($row = $departments->fetch_assoc()): ?>
    <tr>
        <form method="POST">
            <td><?= $row['id'] ?></td>
            <td><input type="text" name="department_name" value="<?= htmlspecialchars($row['department']) ?>" required></td>
            <td style="font-size:12px;"><?= $row['secret_key'] ?></td>
            <td><input type="checkbox" name="is_active" <?= $row['is_active'] ? 'checked' : '' ?>></td>
            <td><div class="ui-actions">
                <input type="hidden" name="dep_id" value="<?= $row['id'] ?>">
                <button type="submit" name="update_department" class="ui-action ui-action-edit btn update" data-ui-action="edit" aria-label="Edit department" title="Edit department"><i data-lucide="pencil" aria-hidden="true"></i> Update</button>
                <button type="submit" name="regenerate_key" class="ui-button ui-button-secondary btn add">Regenerate Key</button>
            </div></td>
        </form>
    </tr>
    <?php endwhile; ?>
</table></div>

</body>
</html>
