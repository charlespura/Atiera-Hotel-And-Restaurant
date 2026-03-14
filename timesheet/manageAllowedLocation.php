<?php
include __DIR__ . '/../dbconnection/mainDb.php';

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
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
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

<?php include __DIR__ . '/../include/theme-sync.php'; ?>
<!DOCTYPE html>
<html>
<head>
    <title>Manage Office Locations</title>
    <style>
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
        form { margin-bottom: 20px; }
        input { padding: 5px; margin: 5px; }
        .btn { padding: 6px 12px; cursor: pointer; }
    </style>
</head>
<body>

<h2><?= $editData ? 'Edit Location' : 'Add Location' ?></h2>

<form method="POST">
    <input type="hidden" name="id" value="<?= $editData['id'] ?? '' ?>">

    <input type="text" name="office_name" placeholder="Office Name" required
        value="<?= $editData['office_name'] ?? '' ?>">

    <input type="number" step="0.00000001" name="latitude" placeholder="Latitude" required
        value="<?= $editData['latitude'] ?? '' ?>">

    <input type="number" step="0.00000001" name="longitude" placeholder="Longitude" required
        value="<?= $editData['longitude'] ?? '' ?>">

    <input type="number" name="allowed_radius" placeholder="Radius (meters)" required
        value="<?= $editData['allowed_radius'] ?? 100 ?>">

    <button type="submit" name="save" class="btn">
        <?= $editData ? 'Update' : 'Save' ?>
    </button>

    <?php if ($editData): ?>
        <a href="manageAllowedLocation.php">Cancel</a>
    <?php endif; ?>
</form>

<h2>Office Locations</h2>

<table>
    <tr>
        <th>ID</th>
        <th>Office</th>
        <th>Latitude</th>
        <th>Longitude</th>
        <th>Radius</th>
        <th>Actions</th>
    </tr>

    <?php while ($row = $result->fetch_assoc()): ?>
    <tr>
        <td><?= $row['id'] ?></td>
        <td><?= htmlspecialchars($row['office_name']) ?></td>
        <td><?= $row['latitude'] ?></td>
        <td><?= $row['longitude'] ?></td>
        <td><?= $row['allowed_radius'] ?></td>
        <td>
            <a href="?edit=<?= $row['id'] ?>">Edit</a> |
            <a href="?delete=<?= $row['id'] ?>" 
               onclick="return confirm('Delete this location?')">Delete</a>
        </td>
    </tr>
    <?php endwhile; ?>
</table>

</body>
</html>
