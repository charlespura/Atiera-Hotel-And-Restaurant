<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    die("Please login first.");
}

// Must have NFC session
if (!isset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at'], $_GET['token'])) {
    die("Please tap NFC tag.");
}

// Token must match session
if ($_SESSION['nfc_token'] !== $_GET['token']) {
    die("Invalid NFC session.");
}

// Expire NFC after 2 minutes
if (time() - $_SESSION['nfc_verified_at'] > 120) {
    unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    die("NFC session expired. Tap again.");
}

// Validate token in DB
$token = $_GET['token'];

$stmt = $conn->prepare("SELECT used FROM nfc_tokens WHERE token = ?");
$stmt->bind_param("s", $token);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if (!$row || $row['used'] == 1) {
    die("Token invalid or already used.");
}
?>
<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) {
  header("Location: ../index.php");
  exit;
}

// ✅ RESET CLAIM SESSION IMMEDIATELY IF ?reset=1 IS PRESENT
if (isset($_GET['reset']) && $_GET['reset'] == 1) {
    unset($_SESSION['created_claim_id']);
    header("Location: claims.php"); // redirect to fresh page without ?reset=1
    exit;
}

$employeeId = $_SESSION['employee_id'] ?? null;
$roles = $_SESSION['roles'] ?? 'Employee';

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

$message = '';
$messageType = '';

// ✅ Ensure claimId is loaded from session, post, or URL
$claimIdFromUrl  = $_GET['claim_id'] ?? null;
$claimIdFromPost = $_POST['claim_id'] ?? null;
$claimIdFromSession = $_SESSION['created_claim_id'] ?? null;

// ✅ Auto-reset session if claim in URL is different from current session claim
if ($claimIdFromUrl && $claimIdFromSession && $claimIdFromUrl !== $claimIdFromSession) {
    unset($_SESSION['created_claim_id']);
    $claimIdFromSession = null;
}

// ✅ Determine current claimId (priority: POST > URL > SESSION)
$claimId = $claimIdFromPost ?? $claimIdFromUrl ?? $claimIdFromSession;

// ✅ If claim_id comes from URL or POST, store it in session for consistency
if ($claimId && !isset($_SESSION['created_claim_id'])) {
    $_SESSION['created_claim_id'] = $claimId;
}
// ✅ Fetch the employee_id for the viewed claim (if any)
$claimEmployeeId = null;
if ($claimId) {
    $stmt = $shiftConn->prepare("SELECT employee_id FROM claims WHERE claim_id = ?");
    $stmt->bind_param("s", $claimId);
    $stmt->execute();
    $stmt->bind_result($claimEmployeeId);
    $stmt->fetch();
    $stmt->close();

    // store for display logic
    if ($claimEmployeeId) {
        $_SESSION['created_claim_employee_id'] = $claimEmployeeId;
    }
}

// ✅ Optional safety: verify claim exists before showing assign view
if ($claimId) {
    $checkClaim = $shiftConn->prepare("SELECT claim_id FROM claims WHERE claim_id = ?");
    $checkClaim->bind_param("s", $claimId);
    $checkClaim->execute();
    $checkClaim->store_result();

    if ($checkClaim->num_rows === 0) {
        unset($_SESSION['created_claim_id']);
        $claimId = null;
    }
    $checkClaim->close();
}

include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;
include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

$message = '';
$messageType = '';


// ============ CREATE CLAIM ============

// ============ CREATE CLAIM ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_claim'])) {
    // ✅ Get employee_id from the form or fallback to current user
    $selectedEmployeeId = $_POST['employee_id'] ?? $employeeId;

    $eventTypeId = $_POST['event_type_id'];
    $currencyCode = $_POST['currency_code'];
    $remarks = $_POST['remarks'];

    if (empty($selectedEmployeeId)) {
        $message = 'Please select an employee.';
        $messageType = 'error';
    } else {
        $claimId = uniqid('claim_');
        $referenceId = date('YmdHis');

        $stmt = $shiftConn->prepare("
            INSERT INTO claims (claim_id, employee_id, reference_id, event_type_id, status, currency_code, remarks, created_at, updated_at)
            VALUES (?, ?, ?, ?, 'Initiated', ?, ?, NOW(), NOW())
        ");
        $stmt->bind_param("ssssss", $claimId, $selectedEmployeeId, $referenceId, $eventTypeId, $currencyCode, $remarks);

        if ($stmt->execute()) {
            $_SESSION['created_claim_employee_id'] = $selectedEmployeeId;
            $_SESSION['created_claim_id'] = $claimId;
            $message = 'Claim created successfully!';
            $messageType = 'success';

            // ✅ Redirect after creation to reload session properly
            header("Location: claims.php?claim_id=" . urlencode($claimId));
            exit;
        } else {
            $message = 'Error creating claim: ' . $stmt->error;
            $messageType = 'error';
        }
        $stmt->close();
    }
}


// ============ HANDLE CLAIM ACTIONS ============

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  $claimId = $_POST['claim_id'] ?? ($_SESSION['created_claim_id'] ?? null);

    $currentUserId = $_SESSION['employee_id'] ?? null;

    if (!$claimId) {
        $message = 'Claim ID is missing.';
        $messageType = 'error';
    }

    // Submit Claim (Employee)
    if (isset($_POST['submit_claim']) && $claimId) {
        $stmt = $shiftConn->prepare("UPDATE claims SET status='Submitted', updated_at=NOW() WHERE claim_id=?");
        $stmt->bind_param("s", $claimId);
        if ($stmt->execute()) {
            $message = 'Claim submitted successfully!';
            $messageType = 'success';
            unset($_SESSION['created_claim_id']);
        } else {
            $message = 'Error submitting claim: ' . $stmt->error;
            $messageType = 'error';
        }
        $stmt->close();
    }

    // Cancel Claim (Employee or Admin)
    if (isset($_POST['cancel_claim']) && $claimId) {
        $cancelReason = trim($_POST['cancel_reason'] ?? '');
        if (empty($cancelReason)) {
            $message = 'Please provide a reason for canceling the claim.';
            $messageType = 'error';
        } else {
            $stmt = $shiftConn->prepare("
                UPDATE claims 
                SET status='Cancelled', 
                    cancelled_by=?, 
                    cancelled_reason=?, 
                    cancelled_at=NOW(), 
                    updated_at=NOW() 
                WHERE claim_id=?
            ");
            $stmt->bind_param("sss", $currentUserId, $cancelReason, $claimId);

            if ($stmt->execute()) {
                $message = 'Claim cancelled successfully.';
                $messageType = 'error'; // red
                unset($_SESSION['created_claim_id']);
            } else {
                $message = 'Error canceling claim: ' . $stmt->error;
                $messageType = 'error';
            }
            $stmt->close();
        }
    }

// Approve Claim (Admin)
if (isset($_POST['approve_claim']) && $claimId && $roles === 'Admin') {

    // 1. Get employee_id and reference_id from claims
    $stmtGet = $shiftConn->prepare("SELECT employee_id, reference_id FROM claims WHERE claim_id=?");
    $stmtGet->bind_param("s", $claimId);
    $stmtGet->execute();
    $stmtGet->bind_result($employeeId, $referenceId);
    $stmtGet->fetch();
    $stmtGet->close();

    // 2. Get employee name from employees table
    $stmtEmp = $empConn->prepare("SELECT CONCAT(first_name, ' ', last_name) FROM employees WHERE employee_id=?");
    $stmtEmp->bind_param("s", $employeeId);
    $stmtEmp->execute();
    $stmtEmp->bind_result($employeeName);
    $stmtEmp->fetch();
    $stmtEmp->close();

    // 3. Approve the claim
    $stmt = $shiftConn->prepare("UPDATE claims SET status='Approved', updated_at=NOW() WHERE claim_id=?");
    $stmt->bind_param("s", $claimId);

    if ($stmt->execute()) {
        // Use reference_id in the message
        $message = "Claim {$referenceId} ({$employeeName}) approved successfully!";
        $messageType = 'success';
        unset($_SESSION['created_claim_id']);
    } else {
        $message = 'Error approving claim: ' . $stmt->error;
        $messageType = 'error';
    }
    $stmt->close();
}


    // Decline Claim (Admin)
    if (isset($_POST['decline_claim']) && $claimId && $roles === 'Admin') {
        $declineReason = trim($_POST['decline_reason'] ?? 'Declined by admin');
        $stmt = $shiftConn->prepare("
            UPDATE claims 
            SET status='Rejected', 
                cancelled_by=?, 
                cancelled_reason=?, 
                updated_at=NOW() 
            WHERE claim_id=?
        ");
        $stmt->bind_param("sss", $currentUserId, $declineReason, $claimId);

        if ($stmt->execute()) {
            $message = 'Claim Rejected successfully.';
            $messageType = 'error'; // red color
            unset($_SESSION['created_claim_id']);
        } else {
            $message = 'Error declining claim: ' . $stmt->error;
            $messageType = 'error';
        }
        $stmt->close();
    }
}

// Ensure claimId always loaded if already created
$claimId = $_SESSION['created_claim_id'] ?? ($_POST['claim_id'] ?? null);

// ============ ADD EXPENSE ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_expense'])) {
  if ($claimId) {
    $expenseType = $_POST['expense_type_id'];
    $expenseDate = $_POST['expense_date'];
    $note = $_POST['note'];
    $amount = $_POST['amount'];

    $expId = uniqid('exp_');
    $stmt = $shiftConn->prepare("
      INSERT INTO claim_expenses (expense_id, claim_id, expense_type_id, expense_date, note, amount)
      VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("sssssd", $expId, $claimId, $expenseType, $expenseDate, $note, $amount);
    $stmt->execute();
    $stmt->close();
  } else {
    $message = 'Claim ID not found — please create claim first.';
    $messageType = 'error';
  }
}

// ============ ADD ATTACHMENT ============
if (isset($_POST['add_attachment'])) {
 $claimId = $_POST['claim_id'] ?? ($_SESSION['created_claim_id'] ?? null);

    $description = $_POST['description'] ?? '';
    $addedBy = $_SESSION['employee_id'] ?? null;

    if (empty($claimId)) {
        $message = 'No claim selected for attachment. Please create or select a claim first.';
        $messageType = 'error';
    } else {
        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $fileTmp  = $_FILES['file']['tmp_name'];
            $fileName = basename($_FILES['file']['name']);
            $fileType = $_FILES['file']['type'];
            $fileSize = $_FILES['file']['size'];

            $uniqueName = time() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);
            $targetFile = $uploadDir . $uniqueName;

            if (move_uploaded_file($fileTmp, $targetFile)) {
                $relativePath = 'claims/uploads/' . $uniqueName;

                $stmt = $shiftConn->prepare("
                    INSERT INTO claim_attachments 
                        (attachment_id, claim_id, file_name, file_type, file_size, description, file_path, date_added, added_by) 
                    VALUES (UUID(), ?, ?, ?, ?, ?, ?, NOW(), ?)
                ");
                $stmt->bind_param(
                    "sssssss",
                    $claimId,
                    $fileName,
                    $fileType,
                    $fileSize,
                    $description,
                    $relativePath,
                    $addedBy
                );

                if ($stmt->execute()) {
                    $message = 'File uploaded successfully.';
                    $messageType = 'success';
                } else {
                    $message = 'Database error: ' . htmlspecialchars($stmt->error);
                    $messageType = 'error';
                }

                $stmt->close();
            } else {
                $message = 'Failed to move uploaded file.';
                $messageType = 'error';
            }
        } else {
            $message = 'No file selected or upload error occurred.';
            $messageType = 'error';
        }
    }
}

// ======================== DROPDOWN DATA ========================
$events = $shiftConn->query("SELECT event_type_id, event_name FROM claim_event_types WHERE is_active=1");
$currencies = $shiftConn->query("SELECT currency_code, currency_name FROM currencies WHERE is_active=1");
$expenses = $shiftConn->query("SELECT expense_type_id, expense_name FROM claim_expense_types WHERE is_active=1");

// ======================== DETERMINE WHICH EMPLOYEE TO SHOW ========================

// Default to the logged-in employee
$displayEmployeeId = $_SESSION['employee_id'] ?? null;

// If admin or manager AND a claim is being viewed, show that claim’s employee
if (in_array(strtolower($roles), ['admin', 'manager'])) {
    if (!empty($claimEmployeeId)) {
        $displayEmployeeId = $claimEmployeeId;
    } elseif (!empty($_SESSION['created_claim_employee_id'])) {
        $displayEmployeeId = $_SESSION['created_claim_employee_id'];
    }
}

// Fetch employee details for display
$employee = null;
if (!empty($displayEmployeeId)) {
    $stmt = $empConn->prepare("SELECT CONCAT(first_name, ' ', last_name) AS fullname FROM employees WHERE employee_id = ?");
    $stmt->bind_param("s", $displayEmployeeId);
    $stmt->execute();
    $employee = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

?>


<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Claims | Create Claim</title>
  <script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/public_html/src/output.css">
  <script src="https://unpkg.com/lucide@latest"></script>
    <!-- jQuery + Select2 -->
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

  <link rel="icon" type="image/png" href="../picture/logo2.png" />
  <script>document.addEventListener("DOMContentLoaded",()=>{lucide.createIcons();});</script>
</head>
<body class="h-screen overflow-hidden">
<div class="flex h-full">
  <?php include '../sidebar.php'; ?>
  <div class="flex-1 flex flex-col overflow-y-auto">
    <main class="p-6 space-y-4">
      <div class="flex items-center justify-between border-b">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">Claims</h2>
        <?php include '../profile.php'; ?>
      </div>
      <?php include 'claimsnavbar.php'; ?>

      <div class="bg-white shadow-md rounded-2xl p-10 w-full mx-auto mt-10 mb-10">
        <?php if ($message): ?>
          <div class="mb-4 p-3 rounded <?= $messageType=='success'?'bg-green-100 text-green-700':'bg-red-100 text-red-700' ?>">
            <?= $message ?>
          </div>
        <?php endif; ?>

        <?php if (!isset($_SESSION['created_claim_id'])): ?>
          
       <form method="POST">
  <h3 class="text-lg font-semibold mb-4">Create Claim Request</h3>
  <div class="grid grid-cols-2 gap-4">
    <div>
      
      <label class="block mb-1">Employee Name</label>
      <?php if ($roles === 'Admin'): ?>
        <select id="employeeSelect" name="employee_id" required class="border rounded w-full p-2"></select>

      
        <script>
        $(document).ready(function() {
          $('#employeeSelect').select2({
            placeholder: '-- Search Employee --',
            minimumInputLength: 2,
            ajax: {
              url: 'search_employee.php',
              dataType: 'json',
              delay: 250,
              data: function (params) {
                return { q: params.term };
              },
              processResults: function (data) {
                return {
                  results: $.map(data, function (item) {
                    return {
                      id: item.employee_id,
                      text: item.fullname
                    };
                  })
                };
              },
              cache: true
            },
            width: '100%'
          });
        });
        </script>

      <?php else: ?>
        <input type="hidden" name="employee_id" value="<?= htmlspecialchars($employeeId) ?>">
        <input type="text" class="border rounded w-full p-2 bg-gray-100" 
               value="<?= htmlspecialchars($employee['fullname'] ?? '') ?>" readonly>
      <?php endif; ?>
    </div>

    <div>
      <label class="block mb-1">Event</label>
      <select name="event_type_id" required class="border rounded w-full p-2">
        <option value="">-- Select --</option>
        <?php while($r=$events->fetch_assoc()): ?>
          <option value="<?= $r['event_type_id'] ?>"><?= htmlspecialchars($r['event_name']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>

    <div>
      <label class="block mb-1">Currency</label>
      <select name="currency_code" required class="border rounded w-full p-2">
        <option value="">-- Select --</option>
        <?php while($r=$currencies->fetch_assoc()): ?>
          <option value="<?= $r['currency_code'] ?>"><?= htmlspecialchars($r['currency_name']) ?></option>
        <?php endwhile; ?>
      </select>
    </div>

    <div class="col-span-2">
      <label class="block mb-1">Remarks</label>
      <textarea name="remarks" class="border rounded w-full p-2" required></textarea>
    </div>
  </div>

  <div class="mt-6 text-right">
    <button type="submit" name="create_claim" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Create</button>
  </div>
</form>

        <?php else: ?>
          <?php
          $claimId = $_SESSION['created_claim_id'];
          $claim = $shiftConn->query("SELECT c.*, e.event_name FROM claims c LEFT JOIN claim_event_types e ON c.event_type_id=e.event_type_id WHERE claim_id='$claimId'")->fetch_assoc();
          $expRows = $shiftConn->query("SELECT ex.*, t.expense_name FROM claim_expenses ex LEFT JOIN claim_expense_types t ON ex.expense_type_id=t.expense_type_id WHERE claim_id='$claimId'");
          $attRows = $shiftConn->query("SELECT * FROM claim_attachments WHERE claim_id='$claimId'");
          ?>
          <h3 class="text-lg font-semibold mb-4">Assign Claim</h3>
          <div class="grid grid-cols-2 gap-4 mb-6">
            <div><strong>Employee:</strong> <?= htmlspecialchars($employee['fullname']) ?></div>
            <div><strong>Reference ID:</strong> <?= $claim['reference_id'] ?></div>
            <div><strong>Event:</strong> <?= htmlspecialchars($claim['event_name']) ?></div>
            <div><strong>Status:</strong> <?= $claim['status'] ?></div>
            <div><strong>Currency:</strong> <?= $claim['currency_code'] ?></div>
            <div><strong>Remarks:</strong> <?= htmlspecialchars($claim['remarks']) ?></div>
          </div>

          <h4 class="font-semibold mb-2">Expenses</h4>
          <form method="POST">
            <div class="grid grid-cols-5 gap-2 mb-3">
              <select name="expense_type_id" required class="border rounded p-2">
                <option value="">Expense Type</option>
                <?php while($r=$expenses->fetch_assoc()): ?>
                  <option value="<?= $r['expense_type_id'] ?>"><?= htmlspecialchars($r['expense_name']) ?></option>
                <?php endwhile; ?>
              </select>
              <input type="date" name="expense_date" required class="border rounded p-2">
              <input type="text" name="note" placeholder="Note" class="border rounded p-2">
              <input type="number" step="0.01" name="amount" required class="border rounded p-2" placeholder="Amount">
              <button type="submit" name="add_expense" class="bg-green-600 text-white px-3 rounded">Add</button>
            </div>
          </form>

          <table class="w-full border mb-6">
            <thead class="bg-gray-100">
              <tr><th class="border p-2">Type</th><th class="border p-2">Date</th><th class="border p-2">Note</th><th class="border p-2">Amount</th></tr>
            </thead>
            <tbody>
              <?php $total=0; while($r=$expRows->fetch_assoc()): $total+=$r['amount']; ?>
                <tr>
                  <td class="border p-2"><?= htmlspecialchars($r['expense_name']) ?></td>
                  <td class="border p-2"><?= $r['expense_date'] ?></td>
                  <td class="border p-2"><?= htmlspecialchars($r['note']) ?></td>
                  <td class="border p-2 text-right"><?= number_format($r['amount'],2) ?></td>
                </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
          <div class="text-right font-semibold mb-6">Total Amount: <?= number_format($total,2) . ' ' . htmlspecialchars($claim['currency_code']) ?></div>

        <h4 class="font-semibold mb-2">Attachments</h4>

<form method="POST" enctype="multipart/form-data" class="mb-4">
  <div class="grid grid-cols-4 gap-2 mb-3">
    <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId ?? '') ?>">

    <input type="file" name="file" required class="border p-2">
    <input type="text" name="description" placeholder="Description" class="border p-2">
    <button type="submit" name="add_attachment" class="bg-blue-600 text-white px-3 rounded">Add</button>
  </div>
</form>

<div class="w-full border rounded-lg shadow-sm overflow-x-auto">
  <table class="min-w-full border-collapse border border-gray-300">
    <thead class="bg-gray-100">
      <tr>
        <th class="border p-2 text-left">File Name</th>
        <th class="border p-2 text-left hidden sm:table-cell">Description</th>
        <th class="border p-2 text-left hidden sm:table-cell">Size</th>
        <th class="border p-2 text-left hidden sm:table-cell">Type</th>
        <th class="border p-2 text-center">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if($attRows->num_rows > 0): ?>
        <?php while($r = $attRows->fetch_assoc()): ?>
        <tr class="hover:bg-gray-50">
          <td class="border p-2 break-words">
            <div class="sm:block">
              <?php if (!empty($r['file_path'])): ?>
                <a href="/public_html/<?= htmlspecialchars($r['file_path']) ?>" target="_blank" class="text-blue-600 hover:underline">
                  <?= htmlspecialchars($r['file_name']) ?>
                </a>
              <?php else: ?>
                <?= htmlspecialchars($r['file_name'] ?? '-') ?>
              <?php endif; ?>
            </div>
            <!-- Mobile stacked info -->
            <div class="sm:hidden mt-1 text-gray-500 text-sm">
              <div>Description: <?= htmlspecialchars($r['description'] ?? '-') ?></div>
              <div>Size: <?= number_format($r['file_size']/1024,1) ?> KB</div>
              <div>Type: <?= htmlspecialchars($r['file_type'] ?? '-') ?></div>
            </div>
          </td>
          <td class="border p-2 text-center whitespace-nowrap">
            <?php if (!empty($r['file_path'])): ?>
              <a href="/public_html/<?= htmlspecialchars($r['file_path']) ?>" download class="text-green-600 hover:underline">
                Download
              </a>
            <?php else: ?>
              <span class="text-gray-400 italic">Unavailable</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr>
          <td colspan="5" class="text-center text-gray-500 py-4 italic">
            No attachments found.
          </td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>



<div class="flex flex-col sm:flex-row sm:justify-end gap-2 mt-6">
  <a href="claims.php?reset=1" class="bg-gray-600 text-white px-4 py-2 rounded hover:bg-gray-700 w-full sm:w-auto text-center">
      Back
  </a>

  <form method="POST" class="flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
      <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId) ?>">

      <?php if ($roles === 'Admin'): ?>
          <button type="submit" name="approve_claim" class="bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700 w-full sm:w-auto text-center">
              Approve
          </button>
          <button type="submit" name="decline_claim" class="bg-yellow-500 text-white px-4 py-2 rounded hover:bg-yellow-600 w-full sm:w-auto text-center">
              Rejected
          </button>
          <button type="button" id="cancelBtn" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 w-full sm:w-auto text-center">
              Cancel
          </button>
      <?php else: ?>
          <button type="submit" name="submit_claim" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700 w-full sm:w-auto text-center">
              Submit
          </button>
          <button type="button" id="cancelBtn" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700 w-full sm:w-auto text-center">
              Cancel
          </button>
      <?php endif; ?>
  </form>
</div>


<!-- Cancel Modal -->
<div id="cancelModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center hidden">
    <div class="bg-white rounded-lg p-6 w-96">
        <h3 class="text-lg font-semibold mb-4">Cancel Claim</h3>
        <form method="POST">
            <input type="hidden" name="claim_id" value="<?= htmlspecialchars($claimId) ?>">
            <label class="block mb-2">Reason for cancel:</label>
            <textarea name="cancel_reason" class="border rounded w-full p-2 mb-4" required></textarea>
            <div class="flex justify-end gap-2">
                <button type="button" id="closeModal" class="bg-gray-400 text-white px-4 py-2 rounded hover:bg-gray-500">Close</button>
                <button type="submit" name="cancel_claim" class="bg-red-600 text-white px-4 py-2 rounded hover:bg-red-700">Confirm Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
    const cancelBtn = document.getElementById('cancelBtn');
    const cancelModal = document.getElementById('cancelModal');
    const closeModal = document.getElementById('closeModal');

    cancelBtn.addEventListener('click', () => cancelModal.classList.remove('hidden'));
    closeModal.addEventListener('click', () => cancelModal.classList.add('hidden'));
</script>


        <?php endif; ?>
      </div>
    </main>
  </div>
</div>

<?php
if (isset($_GET['reset'])) {
  unset($_SESSION['created_claim_id']);
  header("Location: claims.php");
  exit;
}
?>
</body>
</html>
