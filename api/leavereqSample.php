<?php
// leavereqSample.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include __DIR__ . '/../dbconnection/dbEmployee.php'; // Employee DB
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php'; // Main DB (leave)
$leaveConn = $conn;

// Assume user role is set (example: from session)
$userRole = 'Admin'; // change dynamically in real scenario

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = trim($_POST['employee_id']);
    $leave_type_id = intval($_POST['leave_type_id']);
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $reason = trim($_POST['reason']);
    $attachmentPath = null;

    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = basename($_FILES['attachment']['name']);
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $newFileName = uniqid('leave_') . '.' . $ext;
        $targetFile = $uploadDir . $newFileName;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetFile)) {
            $attachmentPath = 'uploads/' . $newFileName;
        }
    }

    $start_ts = strtotime($start_date);
    $end_ts = strtotime($end_date);
    $days = ($end_ts - $start_ts) / (60 * 60 * 24) + 1;

    $postData = [
        "employee_id" => $employee_id,
        "leave_type_id" => $leave_type_id,
        "start_date" => $start_date,
        "end_date" => $end_date,
        "total_days" => $days,
        "reason" => $reason,
        "attachment" => $attachmentPath
    ];

    $ch = curl_init("http://localhost/public_html/api/leaveApihr2.php");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode === 200 || $httpCode === 201) {
        $message = "✅ Leave request submitted successfully!";
        $messageType = "success";
    } else {
        $message = "❌ Failed to submit leave request.<br>Response: <pre>" . htmlspecialchars($response) . "</pre>";
        $messageType = "error";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Leave Request Sample (API Test)</title>
<link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 p-6">

<div class="max-w-xl mx-auto bg-white p-6 rounded-lg shadow">
    <h1 class="text-2xl font-bold mb-4 text-gray-700">Leave Request (API Demo)</h1>

    <?php if ($message): ?>
        <div class="mb-4 p-3 rounded <?= $messageType === 'success' ? 'bg-green-500 text-white' : 'bg-red-500 text-white' ?>">
            <?= $message ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="space-y-4">

        <?php if ($userRole === 'Admin'): ?>
        <div>
            <label class="block mb-1">Employee</label>
            <select id="employee_id" name="employee_id" class="w-full border p-2 rounded" required>
                <option value="">-- Select Employee --</option>
                <?php
                    $res = $empConn->query("SELECT employee_id, CONCAT(first_name, ' ', last_name) AS name FROM employees ORDER BY name ASC");
                    while ($emp = $res->fetch_assoc()) {
                        echo "<option value='{$emp['employee_id']}'>{$emp['name']} ({$emp['employee_id']})</option>";
                    }
                ?>
            </select>
        </div>
        <?php else: ?>
        <input type="hidden" name="employee_id" value="<?= htmlspecialchars($userEmployeeId ?? '') ?>">
        <?php endif; ?>

        <div>
            <label class="block mb-1">Leave Type</label>
            <select id="leave_type_id" name="leave_type_id" class="w-full border p-2 rounded" required>
                <option value="">-- Select Leave Type --</option>
            </select>
        </div>

        <div>
            <label class="block mb-1">Start Date</label>
            <input type="date" name="start_date" class="w-full border p-2 rounded" required>
        </div>

        <div>
            <label class="block mb-1">End Date</label>
            <input type="date" name="end_date" class="w-full border p-2 rounded" required>
        </div>

        <div>
            <label class="block mb-1">Reason</label>
            <textarea name="reason" class="w-full border p-2 rounded" placeholder="Reason for leave"></textarea>
        </div>

        <div>
            <label class="block mb-1">Attachment (optional)</label>
            <input type="file" name="attachment" class="w-full border p-2 rounded">
        </div>

        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded w-full">
            Submit to API
        </button>
    </form>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const empSelect = document.getElementById('employee_id');
    const leaveSelect = document.getElementById('leave_type_id');

    function loadLeaveTypes(empId) {
        leaveSelect.innerHTML = '<option>Loading...</option>';
        if (!empId) {
            leaveSelect.innerHTML = '<option value="">-- Select Leave Type --</option>';
            return;
        }
        fetch(`/public_html/api/leaveApihr2.php?employee_id=${empId}&view=balance`)
        .then(res => res.json())
        .then(data => {
            leaveSelect.innerHTML = '';
            if (data.length === 0) {
                leaveSelect.innerHTML = '<option value="">No leave types available</option>';
                return;
            }
            data.forEach(b => {
                if (b.remaining_days > 0) {
                    const opt = document.createElement('option');
                    opt.value = b.leave_type_id;
                    opt.textContent = `${b.leave_name} (${b.remaining_days} days left)`;
                    leaveSelect.appendChild(opt);
                }
            });
            if (!leaveSelect.innerHTML.trim()) {
                leaveSelect.innerHTML = '<option value="">No leave types available</option>';
            }
        })
        .catch(() => {
            leaveSelect.innerHTML = '<option value="">Error loading leave types</option>';
        });
    }

    empSelect?.addEventListener('change', () => {
        loadLeaveTypes(empSelect.value);
    });

    // If non-admin (hidden employee_id), load their leave types automatically
    <?php if ($userRole !== 'Admin'): ?>
    loadLeaveTypes("<?= $userEmployeeId ?? '' ?>");
    <?php endif; ?>
});
</script>

</body>
</html>
