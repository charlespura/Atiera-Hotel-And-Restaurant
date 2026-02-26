<?php
session_start();
include __DIR__ . '/../dbconnection/mainDb.php';

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    die("Please login first.");
}

// Initialize variables
$nfc_error = null;
$password_error = null;
$show_nfc_modal = false;
$show_password_modal = false;
$show_content = false;
$verification_method = $_SESSION['verification_method'] ?? null;

// === CHECK FOR EXISTING VALID NFC SESSION FIRST ===
if (isset($_SESSION['nfc_token']) && isset($_SESSION['nfc_verified_at'])) {
    if (time() - $_SESSION['nfc_verified_at'] <= 300) {
        // Valid NFC session exists
        $stmt = $conn->prepare("SELECT used FROM nfc_tokens WHERE token = ? AND user_id = ?");
        $stmt->bind_param("ss", $_SESSION['nfc_token'], $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if ($row) {
            $show_content = true;
            $show_nfc_modal = false;
            $show_password_modal = false;
        }
    } else {
        // Session expired - clear it
        unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    }
}

// === CHECK FOR EXISTING VALID PASSWORD SESSION ===
if (!$show_content && isset($_SESSION['password_verified_at'])) {
    if (time() - $_SESSION['password_verified_at'] <= 300) {
        // Valid password session exists
        $show_content = true;
        $show_nfc_modal = false;
        $show_password_modal = false;
    } else {
        // Session expired - clear it
        unset($_SESSION['password_verified_at']);
    }
}

// Only proceed with verification if we don't already have valid content
if (!$show_content) {
    
    // === CHECK FOR NFC TOKEN IN URL ===
    $has_nfc_token = isset($_GET['token']) && !empty($_GET['token']);
    
    // === CHECK FOR PASSWORD VERIFICATION SUBMISSION ===
    if (isset($_POST['verify_password'])) {
        $entered_password = $_POST['user_password'] ?? '';
        $user_id = $_SESSION['user_id'];
        
        if (empty($entered_password)) {
            $password_error = "Please enter your password.";
            $show_password_modal = true;
        } else {
            // Verify password from main users table
            $stmt = $conn->prepare("SELECT password_hash FROM users WHERE user_id = ?");
            $stmt->bind_param("s", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
            
            if ($user && password_verify($entered_password, $user['password_hash'])) {
                // Password verified successfully
                $_SESSION['password_verified_at'] = time();
                $_SESSION['verification_method'] = 'password';
                $show_content = true;
                $show_password_modal = false;
                $show_nfc_modal = false;
            } else {
                $password_error = "Incorrect password. Please try again.";
                $show_password_modal = true;
            }
        }
    }
    
    // === NFC VERIFICATION LOGIC ===
    if (!$has_nfc_token && !$show_content && !isset($_POST['verify_password'])) {
        // No token and no password attempt - show verification choice
        $show_nfc_modal = false;
        $show_password_modal = true;
    }
    
    if ($has_nfc_token && !$show_content) {
        // We have a token in the URL, verify it
        $token = $_GET['token'];
        
        // First check if token exists and is unused in database
        $stmt = $conn->prepare("SELECT used, user_id FROM nfc_tokens WHERE token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if (!$row) {
            // Token not in database
            $nfc_error = "Invalid NFC token. Please tap your NFC tag again or use password.";
            $show_password_modal = true;
        } elseif ($row['used'] == 1) {
            // Token already used - check if it's the current session token
            if (isset($_SESSION['nfc_token']) && $_SESSION['nfc_token'] === $token && 
                isset($_SESSION['nfc_verified_at']) && time() - $_SESSION['nfc_verified_at'] <= 300) {
                // This is the same token from an active session - allow access
                $show_content = true;
                $show_password_modal = false;
                $_SESSION['nfc_verified_page'] = true;
            } else {
                // Token already used and not in active session
                $nfc_error = "This NFC token has already been used. Please tap your NFC tag again or use password.";
                $show_password_modal = true;
            }
        } elseif ($row['user_id'] != $_SESSION['user_id']) {
            // Token belongs to different user
            $nfc_error = "This NFC token belongs to another user.";
            $show_password_modal = true;
        } else {
            // Token exists and is unused - check session
            if (!isset($_SESSION['nfc_token']) || !isset($_SESSION['nfc_verified_at'])) {
                // Session lost but token is valid - recreate session
                $_SESSION['nfc_token'] = $token;
                $_SESSION['nfc_verified_at'] = time();
            }
            
            // Now check if session token matches
            if ($_SESSION['nfc_token'] !== $token) {
                $nfc_error = "Session mismatch. Please tap your NFC tag again.";
                $show_password_modal = true;
            } elseif (time() - $_SESSION['nfc_verified_at'] > 300) {
                // Session expired
                unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
                $nfc_error = "NFC session expired. Please tap your NFC tag again.";
                $show_password_modal = true;
            } else {
                // SUCCESS! All checks passed
                $show_content = true;
                $show_password_modal = false;
                
                // Mark token as used so it can't be reused by others
                $stmt = $conn->prepare("UPDATE nfc_tokens SET used = 1, used_at = NOW() WHERE token = ?");
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $stmt->close();
                
                // Store in session that NFC was verified for this page load
                $_SESSION['nfc_verified_page'] = true;
                $_SESSION['verification_method'] = 'nfc';
            }
        }
    }
}

// Check for global amount reveal session
$amounts_revealed = isset($_SESSION['amounts_revealed']) && $_SESSION['amounts_revealed'] === true;

// Clear verification method if showing modals
if ($show_password_modal || $show_nfc_modal) {
    unset($_SESSION['verification_method']);
}
?>

<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once '../config/heartbeat.php';

// Update heartbeat
updateModuleHeartbeat('Claims And Reimbursement');

// ==========================
// AUTH CHECK
// ==========================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// ==========================
// SESSION DATA
// ==========================
$userId     = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
$roles      = $_SESSION['roles'] ?? 'Employee';

// ==========================
// DB Connections
// ==========================
include __DIR__ . '/../dbconnection/dbEmployee.php';
$empConn = $conn;

include __DIR__ . '/../dbconnection/mainDb.php';
$shiftConn = $conn;

// ==========================
// GET MANAGER DEPARTMENT (FIXED)
// ==========================
$userDeptId = null;

if ($roles === 'Manager') {
    if (empty($employeeId)) {
        $userDeptId = null;
    } else {
        $stmt = $empConn->prepare(
            "SELECT department_id 
             FROM employees 
             WHERE employee_id = ? 
             LIMIT 1"
        );
        $stmt->bind_param("s", $employeeId);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($row = $res->fetch_assoc()) {
            $userDeptId = $row['department_id'];
        }

        $stmt->close();
    }
}

// ==========================
// FILTERS - Get from GET or set defaults
// ==========================
$filters = [
    'employee_name' => $_GET['employee_name'] ?? '',
    'reference_id'  => $_GET['reference_id'] ?? '',
    'event_type'    => $_GET['event_type'] ?? '',
    'status'        => $_GET['status'] ?? '',
    'from_date'     => $_GET['from_date'] ?? '',
    'to_date'       => $_GET['to_date'] ?? '',
    'current_only'  => isset($_GET['current_only'])
];
$requestedId = $_GET['id'] ?? '';

// ==========================
// BASE QUERY
// ==========================
$sql = "
    SELECT 
        c.claim_id,
        c.reference_id,
        CONCAT(e.first_name,' ',e.last_name) AS employee_name,
        et.event_name,
        c.currency_code,
        c.status,
        c.total_amount,
        DATE(c.created_at) AS submitted_date
    FROM hr3_maindbhr3.claims c
    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
    LEFT JOIN hr3_maindbhr3.claim_event_types et ON et.event_type_id = c.event_type_id
    WHERE 1=1
";

$params = [];
$types  = "";

// ==========================
// ROLE-BASED VISIBILITY (FIXED)
// ==========================
if ($roles === 'Manager') {
    if (empty($userDeptId)) {
        $sql .= " AND 1=0 ";
    } else {
        $sql .= " AND e.department_id = ?";
        $params[] = $userDeptId;
        $types .= "i";
    }
} elseif ($roles === 'Employee') {
    $sql .= " AND c.employee_id = ?";
    $params[] = $employeeId;
    $types .= "s";
}

// ==========================
// APPLY FILTERS
// ==========================
if ($filters['employee_name'] !== '') {
    $sql .= " AND (e.first_name LIKE ? OR e.last_name LIKE ?)";
    $params[] = '%' . $filters['employee_name'] . '%';
    $params[] = '%' . $filters['employee_name'] . '%';
    $types .= "ss";
}

if ($filters['reference_id'] !== '') {
    $sql .= " AND c.reference_id LIKE ?";
    $params[] = '%' . $filters['reference_id'] . '%';
    $types .= "s";
}

if ($filters['event_type'] !== '') {
    $sql .= " AND et.event_name = ?";
    $params[] = $filters['event_type'];
    $types .= "s";
}

if ($filters['status'] !== '') {
    $sql .= " AND c.status = ?";
    $params[] = $filters['status'];
    $types .= "s";
}

if ($filters['from_date'] !== '') {
    $sql .= " AND DATE(c.created_at) >= ?";
    $params[] = $filters['from_date'];
    $types .= "s";
}

if ($filters['to_date'] !== '') {
    $sql .= " AND DATE(c.created_at) <= ?";
    $params[] = $filters['to_date'];
    $types .= "s";
}

if ($requestedId !== '') {
    $sql .= " AND c.claim_id = ?";
    $params[] = $requestedId;
    $types .= "s";
}

if ($filters['current_only']) {
    $sql .= " AND e.status = 'Active'";
}

// ==========================
// FINALIZE QUERY
// ==========================
$sql .= " ORDER BY c.created_at DESC";

$stmt = $shiftConn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();
$claims = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ==========================
// EVENT TYPES (FILTER DROPDOWN)
// ==========================
$eventTypesRes = $shiftConn->query(
    "SELECT event_name FROM claim_event_types WHERE is_active = 1 ORDER BY event_name ASC"
);
$eventTypes = $eventTypesRes->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes">
    <title>Claims | View Claims</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/public_html/src/output.css">
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    
    <style>
        /* Blur effect for unverified content */
        .blur-content {
            filter: blur(8px);
            pointer-events: none;
            user-select: none;
            position: relative;
            transition: filter 0.3s ease;
        }
        
        .clear-content {
            filter: blur(0);
            pointer-events: auto;
            user-select: auto;
            transition: filter 0.3s ease;
        }
        
        /* Overlay for unverified state */
        .verification-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(4px);
            z-index: 40;
            display: <?php echo (!$show_content) ? 'block' : 'none'; ?>;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes pingSlow {
            75%, 100% {
                transform: scale(1.5);
                opacity: 0;
            }
        }
        
        @keyframes ripple {
            0% {
                transform: scale(0.8);
                opacity: 0.5;
            }
            100% {
                transform: scale(2);
                opacity: 0;
            }
        }
        
        @keyframes pingDelayed {
            75%, 100% {
                transform: scale(1.8);
                opacity: 0;
            }
        }
        
        .animate-fade-in-up {
            animation: fadeInUp 0.3s ease-out;
        }
        
        .animate-ping-slow {
            animation: pingSlow 2s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        
        .animate-ping-delayed {
            animation: pingDelayed 2s cubic-bezier(0, 0, 0.2, 1) 0.5s infinite;
        }
        
        .animate-ripple {
            animation: ripple 2s cubic-bezier(0, 0, 0.2, 1) infinite;
        }
        
        body.modal-open {
            overflow: hidden;
        }
        
        .password-input-wrapper {
            position: relative;
            width: 100%;
        }
        
        .password-input {
            width: 100%;
            padding: 12px 45px 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.2s ease;
            background: white;
        }
        
        .password-input:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
            outline: none;
        }
        
        .dark .password-input {
            background: #2b4670;
            border-color: #334155;
            color: white;
        }
        
        .dark .password-input:focus {
            border-color: #60a5fa;
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.2);
        }
        
        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #64748b;
            padding: 8px;
            border-radius: 8px;
            transition: background-color 0.2s;
        }
        
        .toggle-password:hover {
            background-color: rgba(0, 0, 0, 0.05);
        }
        
        .dark .toggle-password:hover {
            background-color: rgba(255, 255, 255, 0.1);
        }

        .claim-highlight {
            outline: 2px solid #f59e0b;
        }
        .claim-highlight td {
            background-color: #fffbeb !important;
        }
        
        .caps-warning {
            font-size: 12px;
            color: #d97706;
            margin-top: 4px;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .method-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 12px;
        }
        
        .method-tab {
            flex: 1;
            padding: 10px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.2s;
            background: #f1f5f9;
            border: 2px solid transparent;
        }
        
        .dark .method-tab {
            background: #b5d0fa;
        }
        
        .method-tab.active {
            background: #3b82f6;
            color: white;
            border-color: #2563eb;
        }
        
        .method-tab i {
            width: 20px;
            height: 20px;
        }

        .main-content-wrapper {
            position: relative;
            width: 100%;
            height: 100%;
        }

        .verification-modal {
            position: fixed;
            z-index: 9999;
        }

        /* Money masking styles */
        .masked-amount {
            cursor: pointer;
            transition: all 0.2s ease;
            position: relative;
            display: inline-block;
            padding: 4px 8px;
            border-radius: 6px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 500;
            letter-spacing: 2px;
        }

        .masked-amount:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }

        .masked-amount i {
            margin-right: 4px;
        }

        .revealed-amount {
            font-weight: 600;
            color: #059669;
            transition: all 0.2s ease;
        }

        /* Money verification modal */
        .money-verify-modal {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 10000;
            display: flex;
            align-items: center;
            justify-content: center;
            visibility: hidden;
            opacity: 0;
            transition: all 0.3s ease;
        }

        .money-verify-modal.show {
            visibility: visible;
            opacity: 1;
        }

        .money-verify-modal .modal-backdrop {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
        }

        .money-verify-modal .modal-content {
            position: relative;
            background: white;
            border-radius: 24px;
            padding: 30px;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            transform: translateY(20px);
            transition: all 0.3s ease;
        }

        .money-verify-modal.show .modal-content {
            transform: translateY(0);
        }

        .money-password-input {
            width: 100%;
            padding: 14px 45px 14px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.2s;
            margin: 15px 0;
        }

        .money-password-input:focus {
            border-color: #8b5cf6;
            box-shadow: 0 0 0 3px rgba(139, 92, 246, 0.2);
            outline: none;
        }

        .money-verify-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            margin-bottom: 8px;
        }

        .money-verify-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px -5px rgba(102, 126, 234, 0.5);
        }

        .money-verify-btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .money-verify-btn.secondary {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        }

        .reveal-all-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-radius: 8px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            border: none;
            margin-left: 16px;
        }

        .reveal-all-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);
        }

        .reveal-all-button.hide-all {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
        }

        .verification-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 12px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
    </style>
</head>

<body class="h-screen overflow-hidden bg-gray-50 <?php echo ($show_password_modal || $show_nfc_modal) ? 'modal-open' : ''; ?>">

<?php if ($show_password_modal && !$show_content): ?>
<!-- Password Verification Modal - Hybrid with NFC Option -->
<div id="passwordModal" class="verification-modal fixed inset-0 z-[9999] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <!-- Background overlay with blur effect -->
    <div class="fixed inset-0 bg-gray-900 bg-opacity-75 backdrop-blur-sm transition-opacity" aria-hidden="true"></div>
    
    <!-- Center modal with responsive padding -->
    <div class="flex min-h-screen items-center justify-center p-4 text-center sm:p-0">
        <!-- Modal panel - Responsive width and spacing -->
        <div class="relative w-full max-w-md transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 animate-fade-in-up">
            
            <!-- Mobile-optimized padding -->
            <div class="px-5 py-6 sm:p-8">
                <div class="sm:flex sm:items-start">
                    <!-- Icon section - responsive sizing -->
                    <div class="mx-auto flex h-14 w-14 flex-shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-blue-50 to-indigo-100 sm:mx-0 sm:h-12 sm:w-12">
                        <i data-lucide="shield" class="h-7 w-7 text-blue-600 sm:h-6 sm:w-6"></i>
                    </div>
                    
                    <!-- Content - better mobile text spacing -->
                    <div class="mt-4 text-center sm:mt-0 sm:ml-5 sm:text-left w-full">
                        <h3 class="text-xl font-semibold leading-6 text-gray-900 sm:text-lg" id="modal-title">
                            Verification Required
                        </h3>
                        
                        <!-- Method Tabs -->
                        <div class="method-tabs mt-4">
                            <button type="button" onclick="switchMethod('password')" id="tabPassword" class="method-tab active">
                                <i data-lucide="key"></i>
                                Password
                            </button>
                            <button type="button" onclick="switchMethod('nfc')" id="tabNfc" class="method-tab">
                                <i data-lucide="fingerprint"></i>
                                NFC Tag
                            </button>
                        </div>
                        
                        <!-- Password Method Content -->
                        <div id="passwordMethod" class="mt-4">
                            <div class="rounded-lg bg-blue-50 p-3 mb-4">
                                <p class="text-sm text-blue-700 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 flex-shrink-0"></i>
                                    Enter your account password to access this page.
                                </p>
                            </div>
                            
                            <?php if ($password_error): ?>
                                <div class="mb-4 rounded-lg bg-red-50 p-3">
                                    <p class="text-sm text-red-700 break-words flex items-center gap-2">
                                        <i data-lucide="alert-circle" class="h-4 w-4 flex-shrink-0"></i>
                                        <?= htmlspecialchars($password_error) ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST" action="" id="passwordForm">
                                <input type="hidden" name="verify_password" value="1">
                                
                                <div class="password-input-wrapper">
                                    <input type="password" 
                                           name="user_password" 
                                           id="userPassword" 
                                           class="password-input" 
                                           placeholder="Enter your password"
                                           autocomplete="current-password"
                                           autofocus
                                           required>
                                    <button type="button" 
                                            class="toggle-password" 
                                            onclick="togglePasswordVisibility()"
                                            aria-label="Toggle password visibility">
                                        <i data-lucide="eye" id="passwordEye" class="h-5 w-5"></i>
                                    </button>
                                </div>
                                
                                <!-- Caps Lock Warning -->
                                <div id="capsWarning" class="caps-warning hidden">
                                    <i data-lucide="alert-triangle" class="h-4 w-4"></i>
                                    Caps Lock is on
                                </div>
                                
                                <!-- Forgot Password Link -->
                                <div class="mt-2 text-right">
                                    <a href="/public_html/user/forgotPassword.php" 
                                       class="text-xs text-blue-600 hover:underline">
                                        Forgot Password?
                                    </a>
                                </div>
                                
                                <!-- Submit Button -->
                                <button type="submit" 
                                        id="verifyPasswordBtn"
                                        class="mt-4 w-full inline-flex items-center justify-center rounded-lg bg-blue-600 px-5 py-3 text-sm font-medium text-white shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors min-h-[44px]">
                                    <i data-lucide="log-in" class="mr-2 h-4 w-4"></i>
                                    Verify & Access
                                </button>
                            </form>
                        </div>
                        
                        <!-- NFC Method Content (initially hidden) -->
                        <div id="nfcMethod" class="mt-4 hidden">
                            <div class="rounded-lg bg-purple-50 p-3 mb-4">
                                <p class="text-sm text-purple-700 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 flex-shrink-0"></i>
                                    Tap your NFC tag to verify and access this page.
                                </p>
                            </div>
                            
                            <?php if ($nfc_error): ?>
                                <div class="mb-4 rounded-lg bg-red-50 p-3">
                                    <p class="text-sm text-red-700 break-words">
                                        <?= htmlspecialchars($nfc_error) ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <!-- NFC tap animation -->
                            <div class="mt-6 flex justify-center">
                                <div class="relative">
                                    <div class="absolute inset-0 rounded-full animate-ping-slow bg-blue-400 opacity-30"></div>
                                    <div class="absolute inset-0 rounded-full animate-ping-delayed bg-blue-400 opacity-20"></div>
                                    
                                    <div class="relative rounded-full bg-gradient-to-br from-blue-500 to-blue-600 p-5 shadow-lg">
                                        <i data-lucide="smartphone" class="h-10 w-10 text-white"></i>
                                        <div class="absolute -inset-1 rounded-full border-2 border-blue-300 opacity-50 animate-ripple"></div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Instructions -->
                            <div class="mt-6 rounded-lg bg-gray-50 p-4">
                                <p class="text-sm font-semibold text-gray-800 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 text-blue-600"></i>
                                    Steps to verify:
                                </p>
                                <ol class="mt-3 space-y-2 text-sm text-gray-600">
                                    <li class="flex gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-xs font-medium text-blue-700">1</span>
                                        <span>Hold your NFC card/tag near the reader</span>
                                    </li>
                                    <li class="flex gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-xs font-medium text-blue-700">2</span>
                                        <span>Wait for the verification process</span>
                                    </li>
                                    <li class="flex gap-3">
                                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-blue-100 text-xs font-medium text-blue-700">3</span>
                                        <span>You will be automatically redirected</span>
                                    </li>
                                </ol>
                            </div>
                            
                            <!-- Auto-refresh indicator -->
                            <div class="mt-4 text-center">
                                <div class="inline-flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1.5">
                                    <div class="h-2 w-2 rounded-full bg-green-500 animate-pulse"></div>
                                    <span class="text-xs text-gray-600" id="nfcRetryIndicator">Checking for NFC...</span>
                                </div>
                            </div>
                        </div>
                        
                    </div>
                </div>
                
                <!-- Action buttons -->
              <!-- Action buttons -->
<div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
    <!-- Cancel button - goes back to previous page -->
    <button onclick="goBack()" 
            class="inline-flex w-full items-center justify-center rounded-lg border border-gray-300 bg-white px-5 py-3 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 sm:w-auto sm:px-4 sm:py-2.5 transition-colors min-h-[44px]">
        <i data-lucide="arrow-left" class="mr-2 h-4 w-4"></i>
        Cancel
    </button>
    
    <!-- Go to Dashboard button -->
    <a href="../timesheet/dashboard.php" 
       class="inline-flex w-full items-center justify-center rounded-lg border border-gray-300 bg-white px-5 py-3 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 sm:w-auto sm:px-4 sm:py-2.5 transition-colors min-h-[44px]">
        <i data-lucide="home" class="mr-2 h-4 w-4"></i>
        Go to Dashboard
    </a>
</div>
            </div>
        </div>
    </div>
</div>

<script>
// Function to go back to previous page
function goBack() {
    // Check if there's a history to go back to
    if (document.referrer) {
        // If there's a referring page, go back to it
        window.history.back();
    } else {
        // If no history, you can redirect to a default page
        // You can change this to any default page you want
        window.location.href = '../timesheet/dashboard.php';
    }
}

// Your existing JavaScript code continues here...
</script>
<script>
// Method switching
function switchMethod(method) {
    const passwordMethod = document.getElementById('passwordMethod');
    const nfcMethod = document.getElementById('nfcMethod');
    const tabPassword = document.getElementById('tabPassword');
    const tabNfc = document.getElementById('tabNfc');
    
    if (method === 'password') {
        passwordMethod.classList.remove('hidden');
        nfcMethod.classList.add('hidden');
        tabPassword.classList.add('active');
        tabNfc.classList.remove('active');
        
        setTimeout(() => {
            document.getElementById('userPassword').focus();
        }, 100);
        
        if (window.nfcInterval) {
            clearInterval(window.nfcInterval);
            window.nfcInterval = null;
        }
    } else {
        passwordMethod.classList.add('hidden');
        nfcMethod.classList.remove('hidden');
        tabPassword.classList.remove('active');
        tabNfc.classList.add('active');
        
        startNfcChecking();
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
}

// Toggle password visibility
function togglePasswordVisibility() {
    const passwordInput = document.getElementById('userPassword');
    const eyeIcon = document.getElementById('passwordEye');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        eyeIcon.setAttribute('data-lucide', 'eye-off');
    } else {
        passwordInput.type = 'password';
        eyeIcon.setAttribute('data-lucide', 'eye');
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
}

// Caps Lock detection
document.getElementById('userPassword')?.addEventListener('keyup', function(e) {
    const capsWarning = document.getElementById('capsWarning');
    const isCapsOn = e.getModifierState && e.getModifierState('CapsLock');
    capsWarning.classList.toggle('hidden', !isCapsOn);
});

// NFC checking
let nfcRetryCount = 0;
const maxNfcRetries = 20;

function startNfcChecking() {
    if (window.nfcInterval) {
        clearInterval(window.nfcInterval);
    }
    
    nfcRetryCount = 0;
    
    window.nfcInterval = setInterval(() => {
        if (nfcRetryCount >= maxNfcRetries) {
            clearInterval(window.nfcInterval);
            document.getElementById('nfcRetryIndicator').innerHTML = 'Verification timeout - please try again';
            document.getElementById('nfcRetryIndicator').classList.add('text-red-600');
            return;
        }
        
        nfcRetryCount++;
        document.getElementById('nfcRetryIndicator').innerHTML = `Checking for NFC... (${nfcRetryCount}/${maxNfcRetries})`;
        
        fetch('/public_html/include/check_nfc_status.php?t=' + Date.now())
            .then(response => response.json())
            .then(data => {
                if (data.valid) {
                    clearInterval(window.nfcInterval);
                    document.getElementById('nfcRetryIndicator').innerHTML = 'NFC verified! Redirecting...';
                    document.getElementById('nfcRetryIndicator').classList.add('text-green-600');
                    setTimeout(() => window.location.reload(), 500);
                }
            })
            .catch(error => console.error('Error:', error));
    }, 3000);
}

// Prevent form double submission
document.getElementById('passwordForm')?.addEventListener('submit', function() {
    const btn = document.getElementById('verifyPasswordBtn');
    btn.disabled = true;
    btn.innerHTML = '<i data-lucide="loader" class="mr-2 h-4 w-4 animate-spin"></i> Verifying...';
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

// Initialize based on current method
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('token')) {
        switchMethod('nfc');
    } else {
        <?php if ($show_password_modal && !$show_content): ?>
        switchMethod('password');
        <?php endif; ?>
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

// Clean up on page unload
window.addEventListener('beforeunload', function() {
    if (window.nfcInterval) {
        clearInterval(window.nfcInterval);
    }
});
</script>
<?php endif; ?>

<!-- Money Verification Modal -->
<div id="moneyVerifyModal" class="money-verify-modal">
    <div class="modal-backdrop"></div>
    <div class="modal-content">
        <div class="text-center mb-6">
            <div class="mx-auto w-16 h-16 bg-gradient-to-br from-purple-100 to-indigo-100 rounded-full flex items-center justify-center mb-4">
                <i data-lucide="lock" class="w-8 h-8 text-purple-600"></i>
            </div>
            <h3 class="text-xl font-bold text-gray-900" id="moneyModalTitle">Verify to View Amount</h3>
            <p class="text-sm text-gray-600 mt-2" id="moneyModalDescription">Enter your password to reveal this amount</p>
        </div>
        
        <div id="moneyErrorMsg" class="mb-4 p-3 bg-red-50 rounded-lg text-red-700 text-sm hidden"></div>
        
        <div class="password-input-wrapper">
            <input type="password" 
                   id="moneyPassword" 
                   class="money-password-input" 
                   placeholder="Enter your password"
                   autocomplete="current-password">
            <button type="button" 
                    class="toggle-password" 
                    onclick="toggleMoneyPasswordVisibility()"
                    style="right: 12px;">
                <i data-lucide="eye" id="moneyPasswordEye" class="h-5 w-5"></i>
            </button>
        </div>
        
        <div id="moneyCapsWarning" class="caps-warning hidden mb-3">
            <i data-lucide="alert-triangle" class="h-4 w-4"></i>
            Caps Lock is on
        </div>
        
        <button type="button" id="verifyMoneyBtn" class="money-verify-btn">
            <i data-lucide="unlock" class="inline-block mr-2 h-4 w-4"></i>
            Verify & Reveal Amount
        </button>
        
        <?php if (!isset($_SESSION['amounts_revealed']) || $_SESSION['amounts_revealed'] !== true): ?>
        <button type="button" id="verifyAllMoneyBtn" class="money-verify-btn secondary">
            <i data-lucide="eye" class="inline-block mr-2 h-4 w-4"></i>
            Verify & Reveal All Amounts
        </button>
        <?php endif; ?>
        
        <button type="button" onclick="hideMoneyModal()" class="w-full mt-3 text-sm text-gray-500 hover:text-gray-700">
            Cancel
        </button>
    </div>
</div>

<!-- Main Content - Blurred until verification -->
<div class="main-content-wrapper <?php echo $show_content ? 'clear-content' : 'blur-content'; ?>">
    <div class="flex h-full">
        <?php include '../sidebar.php'; ?>

        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-4">
           <div class="flex items-center justify-between border-b">
    <div class="flex items-center flex-wrap gap-2">
        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">
            Claims | View Claims
            <?php if (isset($_SESSION['verification_method'])): ?>
                <span class="ml-2 text-sm font-normal text-gray-500">
                    (Verified via: <?= $_SESSION['verification_method'] === 'nfc' ? 'NFC Tag' : 'Password' ?>)
                </span>
            <?php endif; ?>
        </h2>
        
        <div class="flex items-center mt-4">
            <?php if ($amounts_revealed): ?>
                <span class="verification-badge">
                    <i data-lucide="eye" class="w-3 h-3"></i>
                    All Amounts Revealed
                </span>
                <button onclick="hideAllAmounts()" class="reveal-all-button hide-all ml-2 text-xs px-3 py-1.5">
                    <i data-lucide="eye-off" class="w-3 h-3"></i>
                    Hide All
                </button>
            <?php else: ?>
                <button onclick="showRevealAllModal()" class="reveal-all-button ml-2 text-xs px-3 py-1.5">
                    <i data-lucide="eye" class="w-3 h-3"></i>
                    Reveal All
                </button>
            <?php endif; ?>
        </div>
    </div>
    <?php include '../profile.php'; ?>
</div>
           

                <?php include 'claimsnavbar.php'; ?>

                <?php
                // DASHBOARD METRICS (Only for Admin/Manager)
                $roles = $_SESSION['roles'] ?? 'Employee';
                $loggedInUserId = $_SESSION['employee_id'] ?? null;

                // DB Connections
                include __DIR__ . '/../dbconnection/dbEmployee.php';
                $empConn = $conn;
                include __DIR__ . '/../dbconnection/mainDb.php';
                $claimConn = $conn;

                // GET MANAGER DEPARTMENT
                $userDeptId = null;
                if ($roles === 'Manager' && !empty($loggedInUserId)) {
                    $stmt = $empConn->prepare("
                        SELECT department_id 
                        FROM employees 
                        WHERE employee_id = ? 
                        LIMIT 1
                    ");
                    $stmt->bind_param("s", $loggedInUserId);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    if ($row = $res->fetch_assoc()) {
                        $userDeptId = $row['department_id'];
                    }
                    $stmt->close();
                }

                $deptFilter = ($roles === 'Manager' && !empty($userDeptId)) 
                    ? " AND e.department_id = '".$empConn->real_escape_string($userDeptId)."' "
                    : "";

                // DASHBOARD METRICS
                $totalClaimsRes = $claimConn->query("
                    SELECT COUNT(*) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE 1=1 $deptFilter
                ");
                $totalClaims = $totalClaimsRes->fetch_assoc()['total'] ?? 0;

                $pendingClaimsRes = $claimConn->query("
                    SELECT COUNT(*) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE c.status='Submitted' $deptFilter
                ");
                $pendingClaims = $pendingClaimsRes->fetch_assoc()['total'] ?? 0;

                $approvedClaimsRes = $claimConn->query("
                    SELECT COUNT(*) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE c.status='Approved' $deptFilter
                ");
                $approvedClaims = $approvedClaimsRes->fetch_assoc()['total'] ?? 0;

                $paidClaimsRes = $claimConn->query("
                    SELECT COUNT(*) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE c.status='Paid' $deptFilter
                ");
                $paidClaims = $paidClaimsRes->fetch_assoc()['total'] ?? 0;

                $cancelledClaimsRes = $claimConn->query("
                    SELECT COUNT(*) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE c.status='Cancelled' $deptFilter
                ");
                $cancelledClaims = $cancelledClaimsRes->fetch_assoc()['total'] ?? 0;

                $totalAmountRes = $claimConn->query("
                    SELECT IFNULL(SUM(c.total_amount),0) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE 1=1 $deptFilter
                ");
                $totalAmount = $totalAmountRes->fetch_assoc()['total'] ?? 0;

                $today = date("Y-m-d");
                $upcomingClaimsRes = $claimConn->prepare("
                    SELECT COUNT(*) AS total
                    FROM claims c
                    JOIN hr3_employeedbhr3.employees e ON e.employee_id = c.employee_id
                    WHERE c.created_at >= ? AND c.status IN ('Submitted','Approved') $deptFilter
                ");
                $upcomingClaimsRes->bind_param("s", $today);
                $upcomingClaimsRes->execute();
                $upcomingClaimsData = $upcomingClaimsRes->get_result()->fetch_assoc();
                $upcomingClaims = $upcomingClaimsData['total'] ?? 0;
                $upcomingClaimsRes->close();
                ?>

                <?php if (in_array($roles, ['Admin', 'Manager'])): ?>
                <!-- Dashboard Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6">
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Total Claims</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $totalClaims ?></p>
                        </div>
                        <i data-lucide="file-text" class="w-10 h-10 text-purple-500"></i>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Pending Claims</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $pendingClaims ?></p>
                        </div>
                        <i data-lucide="clock" class="w-10 h-10 text-yellow-500"></i>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Approved Claims</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $approvedClaims ?></p>
                        </div>
                        <i data-lucide="check-circle" class="w-10 h-10 text-green-500"></i>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Paid Claims</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $paidClaims ?></p>
                        </div>
                        <i data-lucide="dollar-sign" class="w-10 h-10 text-teal-500"></i>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
                        <div>
                            <h3 class="text-gray-500 text-sm font-medium">Cancelled Claims</h3>
                            <p class="text-2xl font-bold text-gray-800"><?= $cancelledClaims ?></p>
                        </div>
                        <i data-lucide="x-circle" class="w-10 h-10 text-red-500"></i>
                    </div>
                 <div class="bg-white shadow-lg rounded-2xl p-6 flex items-center justify-between">
    <div>
        <h3 class="text-gray-500 text-sm font-medium">Total Amount Claimed</h3>
        <div class="masked-amount-wrapper" data-total-amount="true" data-amount="<?= $totalAmount ?>" data-currency="">
            <?php if ($amounts_revealed): ?>
                <p class="text-2xl font-bold text-gray-800 revealed-amount">
                    <i data-lucide="eye" class="inline-block w-5 h-5 mr-1"></i>
                    <?= number_format($totalAmount, 2) ?>
                </p>
            <?php else: ?>
                <span class="masked-amount text-2xl font-bold" style="font-size: 1.5rem; padding: 8px 16px;">
                    <i data-lucide="eye-off" class="inline-block w-5 h-5"></i>
                    ****
                </span>
            <?php endif; ?>
        </div>
    </div>
    <i data-lucide="trending-up" class="w-10 h-10 text-indigo-500"></i>
</div>
                </div>
                <?php endif; ?>

                <!-- FILTER FORM - Now visible to all roles -->
           <!-- FILTER FORM -->
<form id="filterForm" class="bg-white shadow-md rounded-2xl p-6 mt-6 space-y-4">
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <label class="block text-sm font-medium mb-1">Employee Name</label>
            <input type="text" name="employee_name" 
                   value="<?= htmlspecialchars($filters['employee_name']) ?>" 
                   placeholder="Type to filter..." 
                   class="w-full border rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Reference ID</label>
            <input type="text" name="reference_id" 
                   value="<?= htmlspecialchars($filters['reference_id']) ?>" 
                   placeholder="Type to filter..." 
                   class="w-full border rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Event Name</label>
            <select name="event_type" class="w-full border rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <option value="">-- All Events --</option>
                <?php foreach ($eventTypes as $event): ?>
                    <option value="<?= htmlspecialchars($event['event_name']) ?>" 
                            <?= $filters['event_type'] == $event['event_name'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($event['event_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">Status</label>
            <select name="status" class="w-full border rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                <option value="">-- All Status --</option>
                <?php foreach (['Initiated','Submitted','Approved','Rejected','Paid','Cancelled'] as $st): ?>
                    <option value="<?= $st ?>" <?= $filters['status'] == $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">From Date</label>
            <input type="date" name="from_date" 
                   value="<?= htmlspecialchars($filters['from_date']) ?>" 
                   class="w-full border rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
        </div>
        <div>
            <label class="block text-sm font-medium mb-1">To Date</label>
            <input type="date" name="to_date" 
                   value="<?= htmlspecialchars($filters['to_date']) ?>" 
                   class="w-full border rounded-lg p-2.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
        </div>
    </div>

    <div class="flex items-center justify-between mt-4">
        <div class="space-x-2">
            <button type="button" id="resetFilters" 
                    class="px-4 py-2 bg-gray-200 rounded-lg hover:bg-gray-300 transition-colors">
                Reset Filters
            </button>
        </div>
      
    </div>
</form>

                <!-- ================== RESULTS ================== -->
            <div class="flex justify-between items-center mb-4">
    <h3 class="text-lg font-semibold text-gray-800">Employee Claims</h3>
    <span class="record-count text-sm text-gray-600">(<?= count($claims) ?>) Records Found</span>
</div>

                    <!-- Responsive Table Wrapper -->
                    <div class="overflow-x-auto w-full">
                        <table id="claimsTable" class="min-w-full border border-gray-300 rounded-lg overflow-hidden text-sm md:text-base">
                            <thead class="bg-gray-100 text-gray-700 uppercase text-xs md:text-sm">
                                <tr>
                                    <th class="px-3 py-2 text-left">Reference ID</th>
                                    <th class="px-3 py-2 text-left">Employee Name</th>
                                    <th class="px-3 py-2 text-left">Event</th>
                                    <th class="px-3 py-2 text-left">Currency</th>
                                    <th class="px-3 py-2 text-left">Submitted Date</th>
                                    <th class="px-3 py-2 text-left">Status</th>
                                    <th class="px-3 py-2 text-right">Amount</th>
                                    <th class="px-3 py-2 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (!empty($claims)): ?>
                                    <?php foreach ($claims as $row): ?>
                                        <?php $isHighlighted = $requestedId !== '' && (string)$row['claim_id'] === (string)$requestedId; ?>
                                        <tr class="hover:bg-gray-50 transition-colors<?= $isHighlighted ? ' claim-highlight' : '' ?>">
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['reference_id'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['employee_name'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['event_name'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['currency_code'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($row['submitted_date'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap">
                                                <?php 
                                                    $status = htmlspecialchars($row['status'] ?? '');
                                                    $statusColor = match(strtolower($status)) {
                                                        'approved'  => 'bg-green-100 text-green-700',
                                                        'submitted' => 'bg-blue-100 text-blue-700',
                                                        'pending'   => 'bg-yellow-100 text-yellow-700',
                                                        'rejected'  => 'bg-red-100 text-red-700',
                                                        'cancelled' => 'bg-purple-100 text-purple-700',
                                                        'paid'      => 'bg-teal-100 text-teal-700',
                                                        default     => 'bg-gray-100 text-gray-700'
                                                    };
                                                ?>
                                                <span class="px-2 py-1 rounded-full text-xs font-medium <?= $statusColor ?>">
                                                    <?= $status ?: '-' ?>
                                                </span>
                                            </td>
                                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                                <div class="masked-amount-wrapper" data-claim-id="<?= $row['claim_id'] ?>" data-amount="<?= $row['total_amount'] ?? 0 ?>" data-currency="<?= htmlspecialchars($row['currency_code'] ?? '') ?>">
                                                    <?php if ($amounts_revealed): ?>
                                                        <span class="revealed-amount">
                                                            <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                                                            <?= $row['currency_code'] ? $row['currency_code'] . ' ' : '' ?><?= number_format($row['total_amount'] ?? 0, 2) ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="masked-amount">
                                                            <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                                                            ****
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="px-3 py-2 text-center whitespace-nowrap">
                                                <a href="claims.php?claim_id=<?= $row['claim_id'] ?? 0 ?>" 
                                                   class="text-blue-600 hover:underline font-medium">View</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <!-- <tr>
                                        <td colspan="8" class="px-3 py-4 text-center text-gray-500">No claims found.</td>
                                    </tr> -->
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>
        </div>
    </div>
</div>

<?php if (!$show_content): ?>
<!-- Overlay for extra blur effect -->
<div class="verification-overlay"></div>
<?php endif; ?>

<!-- jQuery + DataTables -->
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>

<script>
// Money masking functionality
let currentAmountContext = null;
let moneyRevealTimeout = null;
let isRevealAllMode = false;

// Toggle money password visibility
function toggleMoneyPasswordVisibility() {
    const passwordInput = document.getElementById('moneyPassword');
    const eyeIcon = document.getElementById('moneyPasswordEye');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        eyeIcon.setAttribute('data-lucide', 'eye-off');
    } else {
        passwordInput.type = 'password';
        eyeIcon.setAttribute('data-lucide', 'eye');
    }
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
}

// Update the showMoneyModal function to accept null claimId
function showMoneyModal(claimId, amount, currency, element) {
    isRevealAllMode = false;
    currentAmountContext = {
        claimId: claimId,
        amount: amount,
        currency: currency,
        element: element,
        mode: 'single'
    };
    
    document.getElementById('moneyModalTitle').textContent = 'Verify to View Amount';
    document.getElementById('moneyModalDescription').textContent = 'Enter your password to reveal this amount';
    document.getElementById('moneyPassword').value = '';
    document.getElementById('moneyErrorMsg').classList.add('hidden');
    
    // Hide the "Reveal All" button in the modal if amounts are already revealed
    const revealAllBtn = document.getElementById('verifyAllMoneyBtn');
    if (revealAllBtn) {
        <?php if (isset($_SESSION['amounts_revealed']) && $_SESSION['amounts_revealed'] === true): ?>
        revealAllBtn.style.display = 'none';
        <?php else: ?>
        revealAllBtn.style.display = 'block';
        <?php endif; ?>
    }
    
    document.getElementById('moneyVerifyModal').classList.add('show');
    document.body.classList.add('modal-open');
    
    setTimeout(() => {
        document.getElementById('moneyPassword').focus();
    }, 300);
}

// Show modal for reveal all amounts
function showRevealAllModal() {
    isRevealAllMode = true;
    currentAmountContext = {
        mode: 'all'
    };
    
    document.getElementById('moneyModalTitle').textContent = 'Verify to Reveal All Amounts';
    document.getElementById('moneyModalDescription').textContent = 'Enter your password to reveal all claim amounts';
    document.getElementById('moneyPassword').value = '';
    document.getElementById('moneyErrorMsg').classList.add('hidden');
    
    // Hide the "Reveal All" button in the modal
    const revealAllBtn = document.getElementById('verifyAllMoneyBtn');
    if (revealAllBtn) {
        revealAllBtn.style.display = 'none';
    }
    
    document.getElementById('moneyVerifyModal').classList.add('show');
    document.body.classList.add('modal-open');
    
    setTimeout(() => {
        document.getElementById('moneyPassword').focus();
    }, 300);
}

// Hide money modal
function hideMoneyModal() {
    document.getElementById('moneyVerifyModal').classList.remove('show');
    document.body.classList.remove('modal-open');
    currentAmountContext = null;
    
    if (moneyRevealTimeout) {
        clearTimeout(moneyRevealTimeout);
    }
}

// Hide all amounts
async function hideAllAmounts() {
    try {
        const response = await fetch('hide_all_amounts.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            }
        });
        
        const data = await response.json();
        
        if (data.success) {
            // Reload the page to update all amounts
            window.location.reload();
        }
    } catch (error) {
        console.error('Error:', error);
    }
}

// Verify money password
async function verifyMoneyPassword() {
    const password = document.getElementById('moneyPassword').value;
    const errorMsg = document.getElementById('moneyErrorMsg');
    const verifyBtn = document.getElementById('verifyMoneyBtn');
    
    if (!password) {
        errorMsg.textContent = 'Please enter your password';
        errorMsg.classList.remove('hidden');
        return;
    }
    
    if (!currentAmountContext) {
        hideMoneyModal();
        return;
    }
    
    // Disable button and show loading
    verifyBtn.disabled = true;
    verifyBtn.innerHTML = '<i data-lucide="loader" class="inline-block mr-2 h-4 w-4 animate-spin"></i> Verifying...';
    
    try {
        const response = await fetch('verify_money_password.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                password: password
            })
        });
        
        const data = await response.json();
        
        if (data.valid) {
            if (currentAmountContext.mode === 'all') {
                // Reveal all amounts
                const allResponse = await fetch('reveal_all_amounts.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    }
                });
                
                const allData = await allResponse.json();
                
                if (allData.success) {
                    // Reload the page to show all amounts revealed
                    window.location.reload();
                }
            } else {
                // Password correct - reveal single amount
                const wrapper = currentAmountContext.element;
                const amount = currentAmountContext.amount;
                const currency = currentAmountContext.currency;
                
                // Format amount
                const formattedAmount = new Intl.NumberFormat('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(amount);
                
                // Check if this is the total amount card
                if (wrapper.dataset.totalAmount === 'true') {
                    // Replace masked content with revealed amount for total card
                    wrapper.innerHTML = `
                        <p class="text-2xl font-bold text-gray-800 revealed-amount">
                            <i data-lucide="eye" class="inline-block w-5 h-5 mr-1"></i>
                            ${formattedAmount}
                        </p>
                    `;
                } else {
                    // Regular claim amount
                    wrapper.innerHTML = `
                        <span class="revealed-amount">
                            <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                            ${currency ? currency + ' ' : ''}${formattedAmount}
                        </span>
                    `;
                }
                
                // Auto-hide after 30 seconds
                if (moneyRevealTimeout) {
                    clearTimeout(moneyRevealTimeout);
                }
                
                moneyRevealTimeout = setTimeout(() => {
                    if (wrapper) {
                        if (wrapper.dataset.totalAmount === 'true') {
                            wrapper.innerHTML = `
                                <span class="masked-amount text-2xl font-bold" style="font-size: 1.5rem; padding: 8px 16px;">
                                    <i data-lucide="eye-off" class="inline-block w-5 h-5"></i>
                                    ****
                                </span>
                            `;
                        } else {
                            wrapper.innerHTML = `
                                <span class="masked-amount">
                                    <i data-lucide="eye-off" class="inline-block w-4 h-4"></i>
                                    ****
                                </span>
                            `;
                        }
                        
                        if (typeof lucide !== 'undefined' && lucide.createIcons) {
                            lucide.createIcons();
                        }
                    }
                }, 30000); // 30 seconds
                
                hideMoneyModal();
            }
        } else {
            // Password incorrect
            errorMsg.textContent = 'Incorrect password. Please try again.';
            errorMsg.classList.remove('hidden');
            document.getElementById('moneyPassword').value = '';
            document.getElementById('moneyPassword').focus();
        }
    } catch (error) {
        console.error('Error:', error);
        errorMsg.textContent = 'An error occurred. Please try again.';
        errorMsg.classList.remove('hidden');
    } finally {
        // Re-enable button
        verifyBtn.disabled = false;
        verifyBtn.innerHTML = '<i data-lucide="unlock" class="inline-block mr-2 h-4 w-4"></i> Verify & Reveal Amount';
        
        if (typeof lucide !== 'undefined' && lucide.createIcons) {
            lucide.createIcons();
        }
    }
}

// Handle reveal all button in modal
document.getElementById('verifyAllMoneyBtn')?.addEventListener('click', function() {
    if (currentAmountContext) {
        currentAmountContext.mode = 'all';
        verifyMoneyPassword();
    }
});

// Caps Lock detection for money password
document.getElementById('moneyPassword')?.addEventListener('keyup', function(e) {
    const capsWarning = document.getElementById('moneyCapsWarning');
    const isCapsOn = e.getModifierState && e.getModifierState('CapsLock');
    capsWarning.classList.toggle('hidden', !isCapsOn);
});

// Initialize masking after DataTable loads
$(document).ready(function () {
    // Initialize DataTable
    let table = $('#claimsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: false,
        scrollX: true,
        autoWidth: false,
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ claims",
            infoEmpty: "No records found.",
            emptyTable: "No claims records found.",
            paginate: {
                first: "First",
                last: "Last",
                next: "Next",
                previous: "Prev"
            }
        },
        columnDefs: [
            { orderable: false, targets: -1 }
        ],
        drawCallback: function() {
            // Reattach click handlers after table redraw
            attachMoneyClickHandlers();
            if (typeof lucide !== 'undefined' && lucide.createIcons) {
                lucide.createIcons();
            }
        }
    });

    // Attach click handlers to masked amount wrappers
    function attachMoneyClickHandlers() {
        document.querySelectorAll('.masked-amount-wrapper .masked-amount').forEach(element => {
            element.addEventListener('click', function(e) {
                e.stopPropagation();
                const wrapper = this.closest('.masked-amount-wrapper');
                const claimId = wrapper.dataset.claimId;
                const amount = wrapper.dataset.amount;
                const currency = wrapper.dataset.currency;
                showMoneyModal(claimId, amount, currency, wrapper);
            });
        });
        
        // Handle total amount click
        document.querySelectorAll('.masked-amount-wrapper[data-total-amount="true"] .masked-amount').forEach(element => {
            element.addEventListener('click', function(e) {
                e.stopPropagation();
                const wrapper = this.closest('.masked-amount-wrapper');
                const amount = wrapper.dataset.amount;
                showMoneyModal(null, amount, '', wrapper);
            });
        });
    }

    // Auto-filter function
    function autoFilterClaims() {
        let formData = new FormData(document.getElementById('filterForm'));
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('id')) {
            formData.append('id', urlParams.get('id'));
        }
        
        // Show loading state
        $('#claimsTable tbody').html(`
            <tr>
                <td colspan="8" class="text-center py-8">
                    <div class="flex justify-center items-center">
                        <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                        <span class="ml-2 text-gray-600">Loading...</span>
                    </div>
                </td>
            </tr>
        `);

        $.ajax({
            url: 'ajax_filter_claims.php',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                // Clear existing data
                table.clear().destroy();
                
                // Update table body
                $('#claimsTable tbody').html(response);
                
                // Reinitialize DataTable
                table = $('#claimsTable').DataTable({
                    pageLength: table.page.len(),
                    lengthMenu: [5, 10, 25, 50, 100],
                    ordering: true,
                    searching: false,
                    scrollX: true,
                    autoWidth: false,
                    language: {
                        search: "🔍 Search:",
                        lengthMenu: "Show _MENU_ entries",
                        info: "Showing _START_ to _END_ of _TOTAL_ claims",
                        infoEmpty: "No records found.",
                        emptyTable: "No claims records found.",
                        paginate: {
                            first: "First",
                            last: "Last",
                            next: "Next",
                            previous: "Prev"
                        }
                    },
                    columnDefs: [
                        { orderable: false, targets: -1 }
                    ],
                    drawCallback: function() {
                        attachMoneyClickHandlers();
                        if (typeof lucide !== 'undefined' && lucide.createIcons) {
                            lucide.createIcons();
                        }
                    }
                });
                
                // Update record count
                let recordCount = $('#claimsTable tbody tr').length;
                if ($('#claimsTable tbody tr td[colspan]').length > 0) {
                    recordCount = 0;
                }
                $('.record-count').text(`(${recordCount}) Records Found`);
                
                // Reinitialize Lucide icons
                if (typeof lucide !== 'undefined' && lucide.createIcons) {
                    lucide.createIcons();
                }
                
                // Reattach click handlers
                attachMoneyClickHandlers();
            },
            error: function(xhr, status, error) {
                console.error('Filter error:', error);
                $('#claimsTable tbody').html(`
                    <tr>
                        <td colspan="8" class="text-center py-4 text-red-600">
                            Error loading data. Please try again.
                        </td>
                    </tr>
                `);
            }
        });
    }

    // Debounce function for text inputs
    function debounce(func, wait) {
        let timeout;
        return function executedFunction(...args) {
            const later = () => {
                clearTimeout(timeout);
                func(...args);
            };
            clearTimeout(timeout);
            timeout = setTimeout(later, wait);
        };
    }

    // Debounced version for text inputs (800ms delay)
    const debouncedFilter = debounce(autoFilterClaims, 800);

    // Event listeners for filters
    $('#filterForm input[type="text"]').on('input', function() {
        debouncedFilter();
    });

    $('#filterForm select, #filterForm input[type="date"]').on('change', function() {
        autoFilterClaims();
    });

    // Reset button handler
    $('#resetFilters').on('click', function(e) {
        e.preventDefault();
        
        // Clear all form fields
        $('#filterForm')[0].reset();
        
        // Clear all select2 or regular selects
        $('#filterForm select').val('');
        
        // Trigger filter with empty values
        autoFilterClaims();
    });

    // Initial record count
    let initialCount = <?= count($claims) ?>;
    $('.record-count').text(`(${initialCount}) Records Found`);
    
    // Initial click handlers
    attachMoneyClickHandlers();
    
    // Verify button click handler
    document.getElementById('verifyMoneyBtn').addEventListener('click', verifyMoneyPassword);
    
    // Enter key in password field
    document.getElementById('moneyPassword').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            verifyMoneyPassword();
        }
    });
    
    // Close modal on backdrop click
    document.querySelector('.money-verify-modal .modal-backdrop').addEventListener('click', hideMoneyModal);
    
    // Initialize Lucide icons
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

// Clean up on page unload
window.addEventListener('beforeunload', function() {
    if (moneyRevealTimeout) {
        clearTimeout(moneyRevealTimeout);
    }
});
</script>
</body>
</html>
