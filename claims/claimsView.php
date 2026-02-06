<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | View Claims</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
  
  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded", () => lucide.createIcons());</script>
</head>
<body class="h-screen overflow-hidden bg-gray-50">
  <div class="flex h-full">

    <?php include '../sidebar.php'; ?>

    <div class="flex-1 flex flex-col overflow-y-auto">
      <main class="p-6 space-y-4">
        <div class="flex items-center justify-between border-b">
          <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Employee Claims</h2>
          <?php include '../profile.php'; ?>
        </div>

        <?php include 'claimsnavbar.php'; ?>


<?php
// claimsViewSummary.php

// Include database connection
include __DIR__ . '/../dbconnection/mainDb.php';

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Fetch all rows from department_budget_summary
$sql = "SELECT id, department_code, period, currency, total_budget, allocated, spent, updated_at FROM department_budget_summary";
$result = mysqli_query($conn, $sql);

?>

   <!-- Page Body -->
        <p class="text-gray-600"></p>
      </main>

<div class="bg-white shadow-lg rounded-xl p-6 w-full mx-auto border border-gray-100">
    <h1 class="text-2xl font-bold text-gray-800 mb-6 pb-3 border-b border-gray-200">Department Budget Summary</h1>

    <div class="overflow-x-auto rounded-lg border border-gray-200">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">ID</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Dept Code</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Period</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Currency</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Total Budget</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Allocated</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Spent</th>
                    <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Last Updated</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-100">
                <?php
                if ($result && mysqli_num_rows($result) > 0) {
                    while ($row = mysqli_fetch_assoc($result)) {
                        // Calculate percentage for visual indicators
                        $allocatedPercent = ($row['total_budget'] > 0) ? ($row['allocated'] / $row['total_budget']) * 100 : 0;
                        $spentPercent = ($row['total_budget'] > 0) ? ($row['spent'] / $row['total_budget']) * 100 : 0;
                        
                        echo "<tr class='hover:bg-gray-50 transition-colors duration-150'>";
                        echo "<td class='px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900'>" . htmlspecialchars($row['id']) . "</td>";
                        echo "<td class='px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-600'>" . htmlspecialchars($row['department_code']) . "</td>";
                        echo "<td class='px-6 py-4 whitespace-nowrap text-sm text-gray-700'>" . htmlspecialchars($row['period']) . "</td>";
                        echo "<td class='px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900'>" . htmlspecialchars($row['currency']) . "</td>";
                        
                        // Total Budget with emphasized styling
                        echo "<td class='px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900'>" 
                             . htmlspecialchars($row['currency']) . " " 
                             . number_format(htmlspecialchars($row['total_budget']), 2) . "</td>";
                        
                        // Allocated with visual indicator
                        echo "<td class='px-6 py-4 whitespace-nowrap'>";
                        echo "<div class='flex items-center'>";
                        echo "<span class='text-sm font-semibold " . ($allocatedPercent > 90 ? 'text-red-600' : 'text-green-600') . "'>" 
                             . htmlspecialchars($row['currency']) . " " 
                             . number_format(htmlspecialchars($row['allocated']), 2) . "</span>";
                        echo "<div class='ml-2 w-16 bg-gray-200 rounded-full h-1.5'>";
                        echo "<div class='bg-blue-500 h-1.5 rounded-full' style='width: " . min($allocatedPercent, 100) . "%'></div>";
                        echo "</div>";
                        echo "</div>";
                        echo "</td>";
                        
                        // Spent with visual indicator
                        echo "<td class='px-6 py-4 whitespace-nowrap'>";
                        echo "<div class='flex items-center'>";
                        echo "<span class='text-sm font-semibold " . ($spentPercent > 90 ? 'text-red-600' : ($spentPercent > 70 ? 'text-yellow-600' : 'text-green-600')) . "'>" 
                             . htmlspecialchars($row['currency']) . " " 
                             . number_format(htmlspecialchars($row['spent']), 2) . "</span>";
                        echo "<div class='ml-2 w-16 bg-gray-200 rounded-full h-1.5'>";
                        echo "<div class='" . ($spentPercent > 90 ? 'bg-red-500' : ($spentPercent > 70 ? 'bg-yellow-500' : 'bg-green-500')) . " h-1.5 rounded-full' style='width: " . min($spentPercent, 100) . "%'></div>";
                        echo "</div>";
                        echo "</div>";
                        echo "</td>";
                        
                        // Last Updated
                        echo "<td class='px-6 py-4 whitespace-nowrap text-sm text-gray-500'>" . htmlspecialchars($row['updated_at']) . "</td>";
                        echo "</tr>";
                    }
                } else {
                    echo "<tr><td colspan='8' class='px-6 py-8 text-center text-gray-500'>";
                    echo "<div class='flex flex-col items-center justify-center'>";
                    echo "<svg class='w-12 h-12 text-gray-300 mb-3' fill='none' stroke='currentColor' viewBox='0 0 24 24'>";
                    echo "<path stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'></path>";
                    echo "</svg>";
                    echo "<p class='text-lg font-medium text-gray-400'>No records found</p>";
                    echo "</div>";
                    echo "</td></tr>";
                }

                // Free result set
                mysqli_free_result($result);

                // Close connection
                mysqli_close($conn);
                ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
