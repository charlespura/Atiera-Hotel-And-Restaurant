

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>
<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include __DIR__ . '/../dbconnection/mainDB.php';
$result = $conn->query("SELECT * FROM attendance_anomalies ORDER BY created_at DESC");

$anomalies = [];
while ($row = $result->fetch_assoc()) {
    $row['anomalies'] = json_decode($row['anomalies'], true);
    $anomalies[] = $row;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Attendance Anomalies</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://unpkg.com/lucide@latest"></script>
  <link rel="icon" type="image/png" href="../picture/logo2.png" />

  <script>
    document.addEventListener("DOMContentLoaded", function () {
      lucide.createIcons();
    });
  </script>
</head>
<body class="h-screen overflow-hidden">

  <!-- FLEX LAYOUT: Sidebar + Main -->
  <div class="flex h-full">

    <!-- Sidebar -->
    <?php include '../sidebar.php'; ?>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col overflow-y-auto">

      <!-- Main Top Header (inside content) -->
      <main class="p-6 space-y-4">
        <!-- Header -->
        <div class="flex items-center justify-between border-b py-6">
          <!-- Left: Title -->
          <h2 class="text-xl font-semibold text-gray-800" id="main-content-title">Attendance Anomalies </h2>

  <?php include '../profile.php'; ?>


        </div>

      <?php include 'timenavbar.php'; ?>
  
<div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
  <!-- Add your content here -->
   <?php if (!empty($_SESSION['flash_message'])): ?>
  <div class="mb-4 p-3 rounded-lg 
    <?php echo strpos($_SESSION['flash_message'], '✅') !== false 
        ? 'bg-green-100 text-green-800' 
        : 'bg-red-100 text-red-800'; ?>">
    <?php 
      echo $_SESSION['flash_message']; 
      unset($_SESSION['flash_message']); 
    ?>
  </div>
<?php endif; ?>

    <h3 class="text-lg font-semibold mb-6">Detected Anomalies</h3>

  <form action="anomaly_checker.php" method="post" class="mb-6">
    <button type="submit" class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-600 transition">Run Anomaly Check</button>
  </form>
<div class="overflow-x-auto mt-6">
  <table id="anomaliesTable" class="min-w-full border border-gray-200 divide-y divide-gray-200 text-sm text-left">
    <thead class="bg-gray-100 text-gray-700">
      <tr>
        <th class="px-4 py-2">Employee ID</th>
        <th class="px-4 py-2">Work Date</th>
        <th class="px-4 py-2">Anomalies</th>
        <th class="px-4 py-2">Explanation</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-gray-200">
      <?php foreach ($anomalies as $row): ?>
        <tr>
          <td class="px-4 py-2"><?= htmlspecialchars($row['employee_id']) ?></td>
          <td class="px-4 py-2"><?= htmlspecialchars($row['work_date']) ?></td>
          <td class="px-4 py-2"><?= implode(", ", $row['anomalies']) ?></td>
          <td class="px-4 py-2"><?= htmlspecialchars($row['explanation']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<!-- jQuery + DataTables -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
$(document).ready(function () {
    $('#anomaliesTable').DataTable({
        "pageLength": 10,
        "lengthMenu": [5, 10, 25, 50, 100],
        "ordering": true,
        "searching": true,
        "language": {
            "search": "🔍 Search:",
            "lengthMenu": "Show _MENU_ entries",
            "info": "Showing _START_ to _END_ of _TOTAL_ anomalies",
            "paginate": {
                "first": "First",
                "last": "Last",
                "next": "Next",
                "previous": "Prev"
            }
        },
        "columnDefs": [
            // Column index 1 is Work Date
            { "type": "date", "targets": 1 }
        ]
    });
});
</script>


  
</div>




        </main>
        </div>
    </div>

</body>
</html>

