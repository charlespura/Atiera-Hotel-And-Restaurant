<?php
require_once __DIR__ . '/../../bootstrap/app.php'; // sign-in, form token, permissions, audit trail and page access
require_once HR3_ROOT . '/app/Support/hr.php'; // page shell (hr_head, hr_shell_open)
include __DIR__ . '/../../config/database/connection.php';

/* ======================
   HANDLE ADD / UPDATE
====================== */
if (isset($_POST['save'])) {
    $id = $_POST['id'] ?? '';
    $office_name = $_POST['office_name'];
    $latitude = $_POST['latitude'];
    $longitude = $_POST['longitude'];
    $allowed_radius = $_POST['allowed_radius'];

    if ($id) {
        // UPDATE
        $stmt = $conn->prepare("
            UPDATE office_locations 
            SET office_name=?, latitude=?, longitude=?, allowed_radius=? 
            WHERE id=?
        ");
        $stmt->bind_param("sddii", $office_name, $latitude, $longitude, $allowed_radius, $id);
    } else {
        // INSERT
        $stmt = $conn->prepare("
            INSERT INTO office_locations (office_name, latitude, longitude, allowed_radius) 
            VALUES (?, ?, ?, ?)
        ");
        $stmt->bind_param("sddi", $office_name, $latitude, $longitude, $allowed_radius);
    }

    $stmt->execute();
    header("Location: manageAllowedLocation.php");
    exit;
}

/* ======================
   HANDLE DELETE
====================== */
// A POST with the form token (app/Support/csrf_guard.php): a link can no longer delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete'])) {
    $id = $_POST['delete'];
    $stmt = $conn->prepare("DELETE FROM office_locations WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: manageAllowedLocation.php");
    exit;
}

/* ======================
   HANDLE EDIT FETCH
====================== */
$editData = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM office_locations WHERE id=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editData = $stmt->get_result()->fetch_assoc();
}

/* ======================
   FETCH ALL RECORDS
====================== */
$result = $conn->query("SELECT * FROM office_locations ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<?php hr_head('Time and Attendance | Office Locations'); ?>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
<?php hr_shell_open('Time and Attendance | Office Locations', 'attendance'); ?>

<div class="hr-card">
<h3 class="hr-card-title"><?= $editData ? 'Edit Location' : 'Add Location' ?></h3>

<form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <input type="hidden" name="id" value="<?= hr_e((string) ($editData['id'] ?? '')) ?>">

    <div>
        <label for="office_name" class="hr-label">Office name</label>
        <input id="office_name" type="text" name="office_name" class="hr-input" placeholder="Office name" required
            value="<?= hr_e((string) ($editData['office_name'] ?? '')) ?>">
    </div>

    <div>
        <label for="latitude" class="hr-label">Latitude</label>
        <input id="latitude" type="number" step="0.00000001" name="latitude" class="hr-input" placeholder="Latitude" required
            value="<?= hr_e((string) ($editData['latitude'] ?? '')) ?>">
    </div>

    <div>
        <label for="longitude" class="hr-label">Longitude</label>
        <input id="longitude" type="number" step="0.00000001" name="longitude" class="hr-input" placeholder="Longitude" required
            value="<?= hr_e((string) ($editData['longitude'] ?? '')) ?>">
    </div>

    <div>
        <label for="allowed_radius" class="hr-label">Allowed radius (meters)</label>
        <input id="allowed_radius" type="number" name="allowed_radius" class="hr-input" placeholder="Radius (meters)" required
            value="<?= hr_e((string) ($editData['allowed_radius'] ?? 100)) ?>">
    </div>

    <div class="flex items-center gap-3 sm:col-span-2">
    <button type="submit" name="save" class="ui-button ui-button-primary">
        <?= $editData ? 'Update' : 'Save' ?>
    </button>

    <?php if ($editData): ?>
        <a href="manageAllowedLocation.php" class="ui-button ui-button-secondary">Cancel</a>
    <?php endif; ?>
    </div>
</form>
</div>

<div class="hr-card">
<h3 class="hr-card-title">Office Locations</h3>

<div class="ui-table-scroll">
<table class="ui-table">
    <thead>
    <tr>
        <th>ID</th>
        <th>Office</th>
        <th>Latitude</th>
        <th>Longitude</th>
        <th>Radius</th>
        <th scope="col" data-orderable="false">Actions</th>
    </tr>
    </thead>
    <tbody>
    <?php while ($row = $result->fetch_assoc()): ?>
    <tr>
        <td><?= (int) $row['id'] ?></td>
        <td><?= htmlspecialchars($row['office_name']) ?></td>
        <td><?= $row['latitude'] ?></td>
        <td><?= $row['longitude'] ?></td>
        <td><?= $row['allowed_radius'] ?></td>
        <td>
            <div class="ui-actions">
            <a href="?edit=<?= $row['id'] ?>" class="ui-action ui-action-edit" data-ui-action="edit" title="Edit allowed location" aria-label="Edit allowed location"><i data-lucide="pencil" aria-hidden="true"></i> Edit</a>
            <a href="?delete=<?= $row['id'] ?>" data-hr-post 
               data-ui-confirm="Delete this location?" class="ui-action ui-action-delete ui-action-icon" data-ui-action="delete" title="Delete allowed location" aria-label="Delete allowed location"><i data-lucide="trash-2" aria-hidden="true"></i> <span class="sr-only">Delete allowed location</span></a>
            </div>
        </td>
    </tr>
    <?php endwhile; ?>
    </tbody>
</table>
</div>
</div>

<?php hr_shell_close(); ?>
</div>
</body>
</html>
