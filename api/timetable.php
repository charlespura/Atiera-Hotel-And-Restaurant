<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// --- Load .env file ---
function loadEnv($path) {
    if (!file_exists($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        list($name, $value) = explode("=", $line, 2);
        putenv(trim($name) . "=" . trim($value));
    }
}
loadEnv(__DIR__ . '/.env');

$apiKey = getenv("timetable_api_key");

// REST API URL
$api_url = "https://hr3.atierahotelandrestaurant.com/api/TimeandAttendance.php";

// --- Secure request with Authorization header ---
$opts = [
    "http" => [
        "method" => "GET",
        "header" => "Authorization: Bearer " . $apiKey . "\r\n"
                   . "Content-Type: application/json\r\n"
    ]
];

$context = stream_context_create($opts);

// --- Fetch JSON data from API ---
$response = file_get_contents($api_url, false, $context);
if ($response === false) {
    die("Failed to fetch data from API.");
}

$attendances = json_decode($response, true);

// --- Helper function for image URL ---
function imageUrl($fullPath) {
    if (empty($fullPath)) return '';
    $fullPath = str_replace('\\', '/', $fullPath);
    if (strpos($fullPath, '/public_html/') !== false) {
        $relative = substr($fullPath, strpos($fullPath, '/public_html/') + strlen('/public_html'));
    } else {
        $relative = $fullPath;
    }
    return $relative;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Timetable</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { border-collapse: collapse; width: 100%; font-size: 14px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #eee; }
        tr:nth-child(even) { background: #f9f9f9; }
        img { max-width: 80px; max-height: 80px; border-radius: 4px; border: 1px solid #ccc; cursor: pointer; }
    </style>
</head>
<body>

<h2>Attendance Timetable</h2>

<?php if (empty($attendances)): ?>
    <p>No attendance records found.</p>
<?php else: ?>
    <table>
        <thead>
            <tr>
                <th>Employee ID</th>
                <th>Name</th>
                <th>Department</th>
                <th>Position</th>
                <th>Username</th>
                <th>Work Date</th>
                <th>Clock In</th>
                <th>Clock Out</th>
                <th>Break In</th>
                <th>Break Out</th>
                <th>Break Violation</th>
                <th>Clock In Photo</th>
                <th>Clock Out Photo</th>
                <th>Hours Worked</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($attendances as $att): ?>
            <tr>
                <td><?= htmlspecialchars($att['employee_id'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['employee_name'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['department'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['position'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['username'] ?? '-') ?></td>
                <td><?= htmlspecialchars(isset($att['clock_in']) ? substr($att['clock_in'], 0, 10) : '-') ?></td>
                <td><?= htmlspecialchars($att['clock_in'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['clock_out'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['break_in'] ?? 'Not Started') ?></td>
                <td><?= htmlspecialchars($att['break_out'] ?? 'Not Ended') ?></td>
                <td><?= htmlspecialchars($att['break_violation'] ?? '-') ?></td>

                <!-- Clock In Photo -->
                <td class="px-4 py-2 whitespace-nowrap">
                    <?php if(!empty($att['clock_in_image'])): ?>
                        <img 
                            src="/public_html/<?= htmlspecialchars(imageUrl($att['clock_in_image'])) ?>" 
                            data-src="/public_html/<?= htmlspecialchars(imageUrl($att['clock_in_image'])) ?>"
                            alt="Clock In Photo"
                        >
                    <?php else: ?>
                        <span style="color:#888;">No Photo</span>
                    <?php endif; ?>
                </td>

                <!-- Clock Out Photo -->
                <td class="px-4 py-2 whitespace-nowrap">
                    <?php if(!empty($att['clock_out_image'])): ?>
                        <img 
                            src="/public_html/<?= htmlspecialchars(imageUrl($att['clock_out_image'])) ?>" 
                            data-src="/public_html/<?= htmlspecialchars(imageUrl($att['clock_out_image'])) ?>"
                            alt="Clock Out Photo"
                        >
                    <?php else: ?>
                        <span style="color:#888;">No Photo</span>
                    <?php endif; ?>
                </td>

                <td><?= htmlspecialchars($att['hours_worked'] ?? '-') ?></td>
                <td><?= htmlspecialchars($att['remarks'] ?? '-') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

</body>
</html>
