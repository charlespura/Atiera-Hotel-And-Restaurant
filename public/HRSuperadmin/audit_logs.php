<?php
require __DIR__ . "/../../config/database/superadmin.php";
session_start();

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

/* ===== FILTERS ===== */
$filter_department = $_GET['department'] ?? '';
$filter_admin      = $_GET['admin'] ?? '';

$query = "SELECT * FROM audit_logs WHERE 1=1";
$params = [];
$types = "";

if ($filter_department) {
    $query .= " AND department = ?";
    $params[] = $filter_department;
    $types .= "s";
}
if ($filter_admin) {
    $query .= " AND admin_email = ?";
    $params[] = $filter_admin;
    $types .= "s";
}

$query .= " ORDER BY accessed_at DESC";

$stmt = $conn->prepare($query);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$logs = $stmt->get_result();

/* ===== FETCH ALL DEPARTMENTS FOR FILTER DROPDOWN ===== */
$departments_res = $conn->query("SELECT DISTINCT department FROM department_secrets ORDER BY department ASC");
$departments = [];
while($d = $departments_res->fetch_assoc()) {
    $departments[] = $d['department'];
}
?>


<!DOCTYPE html>
<html>
<head>
<title>Audit Logs</title>
<style>
body{ font-family: Arial, sans-serif; background:#f4f6f9; margin:20px;}
h2{ margin-bottom:10px;}
table{ width:100%; border-collapse:collapse; margin-top:20px;}
th, td{ border:1px solid #ccc; padding:8px; text-align:center;}
th{ background:#007bff; color:#fff;}
input, select{ padding:5px; margin-right:5px;}
.btn{ padding:5px 10px; border:none; border-radius:4px; cursor:pointer;}
.btn.blue{ background:#007bff; color:#fff;}
.btn.red{ background:#dc3545; color:#fff;}
form{ margin:0;}
</style>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body>

<h2>Audit Logs</h2>
<a href="dashboard.php" class="btn blue">Back to Dashboard</a>

<!-- Filter Form -->
<form method="GET" style="margin-top:15px;">
    <select name="department">
        <option value="">All Departments</option>
        <?php foreach($departments as $d): ?>
            <option value="<?= $d ?>" <?= $d==$filter_department?'selected':'' ?>><?= $d ?></option>
        <?php endforeach; ?>
    </select>
    <input type="text" name="admin" placeholder="Admin Email" value="<?= htmlspecialchars($filter_admin) ?>">
    <button type="submit" class="btn blue">Filter</button>
</form>

<!-- Audit Logs Table -->
<div class="ui-table-scroll overflow-x-auto"><table class="ui-table">
    <tr>
        <th>ID</th>
        <th>Admin Email</th>
        <th>Department</th>
        <th>IP Address</th>
        <th>Accessed At</th>
    </tr>
    <?php while($row = $logs->fetch_assoc()): ?>
    <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['admin_email']) ?></td>
        <td><?= htmlspecialchars($row['department']) ?></td>
        <td><?= htmlspecialchars($row['ip_address']) ?></td>
        <td><?= $row['accessed_at'] ?></td>
    </tr>
    <?php endwhile; ?>
</table></div>

</body>
</html>
