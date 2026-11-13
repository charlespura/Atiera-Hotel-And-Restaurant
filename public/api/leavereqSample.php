<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

// leavereqSample.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// REST API URLs
$leaveApi = 'http://localhost' . hr3_url('api/leaveApihr2.php'); // Leave requests
$empApi   = 'http://localhost' . hr3_url('api/employeesApi.php');   // Employee MasterList API
$balanceApi = 'http://localhost' . hr3_url('api/leaveApihr2.php?view=balance'); // Leave balance API

$message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $attachmentPath = null;
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/uploads/leave_attachments/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $filename = uniqid() . '_' . basename($_FILES['attachment']['name']);
        $destination = $uploadDir . $filename;

        if (move_uploaded_file($_FILES['attachment']['tmp_name'], $destination)) {
            $attachmentPath = 'uploads/leave_attachments/' . $filename;
        } else {
            $message = "Failed to upload file.";
        }
    }

    if (!$message) {
        $postData = [
            'employee_id'   => $_POST['employee_id'] ?? '',
            'leave_type_id' => $_POST['leave_type_id'] ?? '',
            'start_date'    => $_POST['start_date'] ?? '',
            'end_date'      => $_POST['end_date'] ?? '',
            'reason'        => $_POST['reason'] ?? '',
            'attachment'    => $attachmentPath
        ];

        $ch = curl_init($leaveApi);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        $httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $message = ($httpcode == 200) ? "Leave request submitted successfully!" : "Error submitting leave request: $response";
    }
}

// Fetch leave requests
$leaveRequests = json_decode(file_get_contents($leaveApi), true);

// Fetch Employee MasterList
$employees = json_decode(file_get_contents($empApi), true);

// Helper for attachment
function attachmentUrl($fullPath) {
    if (empty($fullPath)) return '';
    $fullPath = str_replace('\\', '/', $fullPath);
    return $fullPath;
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Leave Requests</title>
<style>
body { font-family: Arial, sans-serif; margin: 20px; }
table { border-collapse: collapse; width: 100%; font-size: 14px; margin-bottom: 30px; }
th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
th { background: #eee; }
tr:nth-child(even) { background: #f9f9f9; }
input, select, textarea { padding: 5px; width: 100%; margin-bottom: 10px; }
button { padding: 8px 12px; background: #007BFF; color: #fff; border: none; cursor: pointer; }
button:hover { background: #0056b3; }
.message { margin-bottom: 20px; padding: 10px; background: #e7f3fe; border: 1px solid #b3d4fc; }
.leave-balance { margin-top: 10px; padding: 10px; border: 1px solid #ccc; background: #f9f9f9; }
</style>
<script>
function fetchLeaveBalance(empId) {
    if (!empId) {
        document.getElementById('leaveBalance').innerHTML = '';
        return;
    }
    fetch('http://localhost<?= hr3_url() ?>/api/leaveApihr2.php?employee_id=' + empId + '&view=balance')
        .then(res => res.json())
        .then(data => {
            if (data.error) {
                document.getElementById('leaveBalance').innerHTML = 'Error fetching leave balance';
                return;
            }
            let html = '<strong>Leave Balances:</strong><ul>';
            data.forEach(lb => {
                html += `<li>${lb.leave_name}: ${lb.remaining_days} remaining of ${lb.entitled_days}</li>`;
            });
            html += '</ul>';
            document.getElementById('leaveBalance').innerHTML = html;
        })
        .catch(err => {
            document.getElementById('leaveBalance').innerHTML = 'Error fetching leave balance';
        });
}
</script>
</head>
<body>

<h2>Submit a New Leave Request</h2>

<?php if($message): ?>
<div class="message"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">
 <label>Employee:</label>
<select name="employee_id" required onchange="fetchLeaveBalance(this.value)">
    <option value="">Select Employee</option>
    <?php foreach($employees as $emp): ?>
        <option value="<?= htmlspecialchars($emp['employee_id']) ?>">
            <?= htmlspecialchars($emp['full_name'] ?: 'Unnamed Employee') ?>
        </option>
    <?php endforeach; ?>
</select>


    <div id="leaveBalance" class="leave-balance"></div>

    <label>Leave Type:</label>
    <select name="leave_type_id" required>
        <option value="">Select Leave Type</option>
        <option value="1">Sick Leave</option>
        <option value="2">Vacation Leave</option>
        <option value="3">Emergency Leave</option>
        <option value="4">Paternity Leave</option>
        <option value="5">Solo Parent Leave</option>
    </select>

    <label>Start Date:</label>
    <input type="date" name="start_date" required>

    <label>End Date:</label>
    <input type="date" name="end_date" required>

    <label>Reason:</label>
    <textarea name="reason" rows="3" placeholder="Optional reason for leave"></textarea>

    <label>Attachment (Optional):</label>
    <input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf">

    <button type="submit">Submit Leave Request</button>
</form>

<h2>Existing Leave Requests</h2>

<?php if (empty($leaveRequests)): ?>
<p>No leave requests found.</p>
<?php else: ?>
<table>
<thead>
<tr>
<th>Request ID</th>
<th>Employee Name</th>
<th>Leave Type</th>
<th>Start Date</th>
<th>End Date</th>
<th>Total Days</th>
<th>Status</th>
<th>Reason</th>
<th>Attachment</th>
<th>Approved By</th>
<th>Approved Date</th>
<th>Created At</th>
</tr>
</thead>
<tbody>
<?php foreach ($leaveRequests as $lr): ?>
<tr>
<td><?= htmlspecialchars($lr['leave_request_id'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['employee_name'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['leave_name'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['start_date'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['end_date'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['total_days'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['status'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['reason'] ?? '-') ?></td>
<td>
<?php if (!empty($lr['attachment'])): ?>
<a href="<?= htmlspecialchars(attachmentUrl($lr['attachment'])) ?>" target="_blank">View</a>
<?php else: ?>
<span style="color:#888;">No Attachment</span>
<?php endif; ?>
</td>
<td><?= htmlspecialchars($lr['approved_by_name'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['approved_date'] ?? '-') ?></td>
<td><?= htmlspecialchars($lr['created_at'] ?? '-') ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php endif; ?>

</body>
</html>
