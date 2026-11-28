<?php
require_once __DIR__ . '/../../app/Support/audit_request.php'; // audit trail
require_once __DIR__ . '/../../app/Support/page_access.php'; // RBAC page gate (endpoint without the bootstrap)
hr_enforce_page_access();
include __DIR__ . '/../../config/database/main.php';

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

<?php if (session_status() === PHP_SESSION_NONE) { session_start(); } ?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Office Locations</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="p-4 sm:p-6">
<main class="page-panel max-w-6xl mx-auto p-6">

<h1 class="text-2xl font-semibold mb-6"><?= $editData ? 'Edit Location' : 'Add Location' ?></h1>

<form method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-8">
    <input type="hidden" name="id" value="<?= $editData['id'] ?? '' ?>">

    <div>
        <label for="office_name" class="block text-sm font-medium mb-2">Office name</label>
        <input id="office_name" type="text" name="office_name" class="w-full border rounded-lg px-3 py-2" placeholder="Office name" required
            value="<?= $editData['office_name'] ?? '' ?>">
    </div>

    <div>
        <label for="latitude" class="block text-sm font-medium mb-2">Latitude</label>
        <input id="latitude" type="number" step="0.00000001" name="latitude" class="w-full border rounded-lg px-3 py-2" placeholder="Latitude" required
            value="<?= $editData['latitude'] ?? '' ?>">
    </div>

    <div>
        <label for="longitude" class="block text-sm font-medium mb-2">Longitude</label>
        <input id="longitude" type="number" step="0.00000001" name="longitude" class="w-full border rounded-lg px-3 py-2" placeholder="Longitude" required
            value="<?= $editData['longitude'] ?? '' ?>">
    </div>

    <div>
        <label for="allowed_radius" class="block text-sm font-medium mb-2">Allowed radius (meters)</label>
        <input id="allowed_radius" type="number" name="allowed_radius" class="w-full border rounded-lg px-3 py-2" placeholder="Radius (meters)" required
            value="<?= $editData['allowed_radius'] ?? 100 ?>">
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

<h2 class="text-xl font-semibold mb-4">Office Locations</h2>

<div class="overflow-x-auto rounded-xl border">
<table class="ui-table w-full">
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
        <td><?= $row['id'] ?></td>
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
</main>

</body>
</html>
