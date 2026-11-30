<?php
require_once __DIR__ . '/../../app/Support/navigation.php';

require_once __DIR__ . '/../../bootstrap/app.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../../config/database/main.php';

error_reporting(E_ALL);

// Must be logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

// Initialize verification variables (same as your other files)
$nfc_error = null;
$password_error = null;
$show_nfc_modal = false;
$show_password_modal = false;
$show_content = false;
$verification_method = $_SESSION['verification_method'] ?? null;

// === CHECK FOR EXISTING VALID NFC SESSION FIRST ===
if (isset($_SESSION['nfc_token']) && isset($_SESSION['nfc_verified_at'])) {
    if (time() - $_SESSION['nfc_verified_at'] <= 300) {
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
        unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
    }
}

// === CHECK FOR EXISTING VALID PASSWORD SESSION ===
if (!$show_content && isset($_SESSION['password_verified_at'])) {
    if (time() - $_SESSION['password_verified_at'] <= 300) {
        $show_content = true;
        $show_nfc_modal = false;
        $show_password_modal = false;
    } else {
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
            $stmt = $conn->prepare("SELECT password_hash FROM users WHERE user_id = ?");
            $stmt->bind_param("s", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
            $stmt->close();
            
            if ($user && password_verify($entered_password, $user['password_hash'])) {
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
        $show_nfc_modal = false;
        $show_password_modal = true;
    }
    
    if ($has_nfc_token && !$show_content) {
        $token = $_GET['token'];
        
        $stmt = $conn->prepare("SELECT used, user_id FROM nfc_tokens WHERE token = ?");
        $stmt->bind_param("s", $token);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if (!$row) {
            $nfc_error = "Invalid NFC token. Please tap your NFC tag again or use password.";
            $show_password_modal = true;
        } elseif ($row['used'] == 1) {
            if (isset($_SESSION['nfc_token']) && $_SESSION['nfc_token'] === $token && 
                isset($_SESSION['nfc_verified_at']) && time() - $_SESSION['nfc_verified_at'] <= 300) {
                $show_content = true;
                $show_password_modal = false;
                $_SESSION['nfc_verified_page'] = true;
            } else {
                $nfc_error = "This NFC token has already been used. Please tap your NFC tag again or use password.";
                $show_password_modal = true;
            }
        } elseif ($row['user_id'] != $_SESSION['user_id']) {
            $nfc_error = "This NFC token belongs to another user.";
            $show_password_modal = true;
        } else {
            if (!isset($_SESSION['nfc_token']) || !isset($_SESSION['nfc_verified_at'])) {
                $_SESSION['nfc_token'] = $token;
                $_SESSION['nfc_verified_at'] = time();
            }
            
            if ($_SESSION['nfc_token'] !== $token) {
                $nfc_error = "Session mismatch. Please tap your NFC tag again.";
                $show_password_modal = true;
            } elseif (time() - $_SESSION['nfc_verified_at'] > 300) {
                unset($_SESSION['nfc_token'], $_SESSION['nfc_verified_at']);
                $nfc_error = "NFC session expired. Please tap your NFC tag again.";
                $show_password_modal = true;
            } else {
                $show_content = true;
                $show_password_modal = false;
                
                $stmt = $conn->prepare("UPDATE nfc_tokens SET used = 1, used_at = NOW() WHERE token = ?");
                $stmt->bind_param("s", $token);
                $stmt->execute();
                $stmt->close();
                
                $_SESSION['nfc_verified_page'] = true;
                $_SESSION['verification_method'] = 'nfc';
            }
        }
    }
}

// Clear verification method if showing modals
if ($show_password_modal || $show_nfc_modal) {
    unset($_SESSION['verification_method']);
}

// Check if amounts are revealed globally
$amounts_revealed = isset($_SESSION['amounts_revealed']) && $_SESSION['amounts_revealed'] === true;

// Get employee_id from URL
$employee_id = $_GET['employee_id'] ?? '';
if (empty($employee_id)) {
    header("Location: claims.php");
    exit;
}

$userId = $_SESSION['user_id'];
$employeeId = $_SESSION['employee_id'] ?? null;
$accessScope = hr_view_scope('claims.approve'); // from permissions: 'all', 'department' or 'own'

include __DIR__ . '/../../config/database/employee.php';
$empConn = $conn;
include __DIR__ . '/../../config/database/main.php';
$shiftConn = $conn;

// Get employee details
$empStmt = $empConn->prepare("
    SELECT 
        e.*,
        d.name AS department_name,
        p.title AS position_title
    FROM employees e
    LEFT JOIN departments d ON e.department_id = d.department_id
    LEFT JOIN positions p ON e.position_id = p.position_id
    WHERE e.employee_id = ?
");
$empStmt->bind_param("s", $employee_id);
$empStmt->execute();
$employee = $empStmt->get_result()->fetch_assoc();
$empStmt->close();

if (!$employee) {
    header("Location: claims.php");
    exit;
}

// Record-level access: the employee_id comes from the URL, so check this person is in the
// viewer's claims.view scope (own record / own department / everyone).
$canViewTheseClaims = !empty($_SESSION['permissions'])
    ? hr_can('claims.view', ['employee_id' => $employee['employee_id'], 'department_id' => $employee['department_id']])
    : ($accessScope === 'all' || $employee['employee_id'] === $employeeId);
if (!$canViewTheseClaims) {
    hr_forbidden('You can only view claims you are allowed to see.');
}

// Get all claims for this employee
$claimsQuery = "
    SELECT 
        c.claim_id,
        c.reference_id,
        c.event_type_id,
        et.event_name,
        c.currency_code,
        DATE(c.created_at) AS submitted_date,
        c.status,
        c.total_amount,
        c.remarks
    FROM claims c
    LEFT JOIN claim_event_types et ON c.event_type_id = et.event_type_id
    WHERE c.employee_id = ?
    ORDER BY c.created_at DESC
";

$claimsStmt = $shiftConn->prepare($claimsQuery);
$claimsStmt->bind_param("s", $employee_id);
$claimsStmt->execute();
$claims = $claimsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$claimsStmt->close();

// Calculate totals
$total_claims = count($claims);
$total_amount = array_sum(array_column($claims, 'total_amount'));

// Count by status
$status_counts = [
    'Initiated' => 0,
    'Submitted' => 0,
    'Endorsed' => 0,
    'Approved' => 0,
    'Rejected' => 0,
    'Cancelled' => 0,
    'Paid' => 0
];

foreach ($claims as $claim) {
    if (isset($status_counts[$claim['status']])) {
        $status_counts[$claim['status']]++;
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Claims Details</title>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <link rel="icon" type="image/png" href="../picture/logo2.png" />
    
    <style>
        /* Copy all the style from your claims.php here */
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
        
        .animate-fade-in-up {
            animation: fadeInUp 0.3s ease-out;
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

        .revealed-amount {
            font-weight: 600;
            color: #059669;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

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

        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        
        .status-initiated {
            background-color: #e0f2fe;
            color: #0369a1;
        }
        
        .status-submitted {
            background-color: #cffafe;
            color: #0e7490;
        }
        
        .status-approved {
            background-color: #dcfce7;
            color: #166534;
        }
        
        .status-rejected {
            background-color: #fee2e2;
            color: #991b1b;
        }
        
        .status-cancelled {
            background-color: #f3f4f6;
            color: #1f2937;
        }
        
        .status-paid {
            background-color: #fef9c3;
            color: #854d0e;
        }
    </style>
<?php include __DIR__ . '/../../resources/views/partials/assets.php'; ?>
</head>
<body class="h-screen overflow-hidden <?php echo ($show_password_modal || $show_nfc_modal) ? 'modal-open' : ''; ?>">

<?php if ($show_password_modal && !$show_content): ?>
<!-- Password Verification Modal - Hybrid with NFC Option -->
<div id="passwordModal" class="ui-modal verification-modal fixed inset-0 z-[9999] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true" data-ui-modal="" data-ui-modal-static="">
    <div class="fixed inset-0 bg-gray-900/75 backdrop-blur-sm transition-opacity" aria-hidden="true"></div>
    
    <div class="ui-verification-frame">
        <div class="ui-modal-panel ui-verification-panel relative w-full max-w-md transform overflow-hidden rounded-2xl bg-white text-left shadow-xl transition-all sm:my-8 animate-fade-in-up">
            
            <div class="ui-verification-content">
                <div class="ui-verification-layout">
                    <div class="ui-verification-icon" aria-hidden="true">
                        <i data-lucide="shield" class="h-7 w-7 text-blue-600 sm:h-6 sm:w-6"></i>
                    </div>
                    
                    <h3 class="ui-modal-title ui-verification-title" id="modal-title">Verification Required</h3>
                </div>
                <div class="ui-verification-body">
                        
                        <div class="method-tabs ui-verification-tabs" role="group" aria-label="Verification method">
                            <button type="button" onclick="switchMethod('password')" id="tabPassword" class="method-tab ui-verification-tab active" aria-pressed="true" aria-controls="passwordMethod">
                                <i data-lucide="key"></i>
                                Password
                            </button>
                            <button type="button" onclick="switchMethod('nfc')" id="tabNfc" class="method-tab ui-verification-tab" aria-pressed="false" aria-controls="nfcMethod">
                                <i data-lucide="fingerprint"></i>
                                NFC Tag
                            </button>
                        </div>
                        
                        <div id="passwordMethod" class="ui-verification-method" role="region" aria-labelledby="tabPassword" aria-hidden="false">
                            <div class="ui-verification-notice rounded-lg bg-blue-50 p-3 mb-4">
                                <p class="text-sm text-blue-700 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
                                    Enter your account password to access this page.
                                </p>
                            </div>
                            
                            <?php if ($password_error): ?>
                                <div class="mb-4 rounded-lg bg-red-50 p-3">
                                    <p class="text-sm text-red-700 break-words flex items-center gap-2">
                                        <i data-lucide="alert-circle" class="h-4 w-4 shrink-0"></i>
                                        <?= htmlspecialchars($password_error) ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            
                            <form method="POST" action="" id="passwordForm" aria-label="Verify your account">
                                <input type="text" name="username" autocomplete="username" value="<?= htmlspecialchars((string) ($_SESSION['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="sr-only" tabindex="-1" aria-hidden="true" readonly>
                                <label for="userPassword" class="sr-only">Account password</label>
                                <input type="hidden" name="verify_password" value="1">
                                
                                <div class="password-input-wrapper ui-field ui-field-has-action">
                                    <input type="password" 
                                           name="user_password" 
                                           id="userPassword" 
                                           class="password-input ui-input"
                                           placeholder="Enter your password"
                                           autocomplete="current-password"
                                           required>
                                    <button type="button" 
                                            class="ui-field-action"
                                            onclick="togglePasswordVisibility()"
                                            aria-label="Toggle password visibility">
                                        <i data-lucide="eye" id="passwordEye" class="h-5 w-5"></i>
                                    </button>
                                </div>
                                
                                <div id="capsWarning" class="caps-warning hidden">
                                    <i data-lucide="alert-triangle" class="h-4 w-4"></i>
                                    Caps Lock is on
                                </div>
                                
                                <div class="mt-2 text-right">
                                    <a href="<?= hr3_url() ?>/user/forgotPassword.php"
                                       class="text-xs text-blue-600 hover:underline">
                                        Forgot Password?
                                    </a>
                                </div>
                                
                                <button type="submit" 
                                        id="verifyPasswordBtn"
                                        class="ui-button ui-button-primary mt-4 w-full inline-flex items-center justify-center rounded-lg bg-blue-600 px-5 py-3 text-sm font-medium text-white shadow-sm hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors min-h-[44px]">
                                    <i data-lucide="log-in" class="mr-2 h-4 w-4"></i>
                                    Verify & Access
                                </button>
                            </form>
                        </div>
                        
                        <div id="nfcMethod" class="ui-verification-method hidden" role="region" aria-labelledby="tabNfc" aria-hidden="true">
                            <div class="ui-verification-notice rounded-lg bg-purple-50 p-3 mb-4">
                                <p class="text-sm text-purple-700 flex items-center gap-2">
                                    <i data-lucide="info" class="h-4 w-4 shrink-0"></i>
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
                            
                            <div class="ui-verification-instructions mt-6 rounded-lg bg-gray-50 p-4">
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
                            
                            <div class="mt-4 text-center">
                                <div class="inline-flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1.5">
                                    <div class="h-2 w-2 rounded-full bg-green-500 animate-pulse"></div>
                                    <span class="text-xs text-gray-600" id="nfcRetryIndicator">Checking for NFC...</span>
                                </div>
                            </div>
                        </div>
                        
                    </div>
                
                <div class="ui-modal-footer ui-verification-footer">
                    <button type="button" onclick="goBack()"
                            class="ui-button ui-button-secondary">
                        <i data-lucide="arrow-left" class="mr-2 h-4 w-4"></i>
                        Cancel
                    </button>
                    
                    <a href="../timesheet/dashboard.php" 
                       class="ui-button ui-button-secondary">
                        <i data-lucide="home" class="mr-2 h-4 w-4"></i>
                        Go to Dashboard
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
function goBack() {
    if (document.referrer) {
        window.history.back();
    } else {
        window.location.href = '../timesheet/dashboard.php';
    }
}
</script>
<?php endif; ?>

<!-- Money Verification Modal -->
<div id="moneyVerifyModal" class="ui-modal money-verify-modal" data-ui-modal="" role="dialog" aria-modal="true" aria-labelledby="moneyModalTitle" data-ui-modal-static="">
    <div class="modal-backdrop"></div>
    <form id="moneyPasswordForm" class="ui-modal-panel modal-content" method="POST" aria-label="Verify access to claim amounts">
        <input type="text" name="username" autocomplete="username" value="<?= htmlspecialchars((string) ($_SESSION['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="sr-only" tabindex="-1" aria-hidden="true" readonly>
        <label for="moneyPassword" class="sr-only">Account password</label>
        <div class="text-center mb-6">
            <div class="mx-auto w-16 h-16 bg-gradient-to-br from-purple-100 to-indigo-100 rounded-full flex items-center justify-center mb-4">
                <i data-lucide="lock" class="w-8 h-8 text-purple-600"></i>
            </div>
            <h3 class="ui-modal-title text-xl font-bold text-gray-900" id="moneyModalTitle">Verify to View Amount</h3>
            <p class="text-sm text-gray-600 mt-2" id="moneyModalDescription">Enter your password to reveal this amount</p>
        </div>
        
        <div id="moneyErrorMsg" class="mb-4 p-3 bg-red-50 rounded-lg text-red-700 text-sm hidden"></div>
        
        <div class="password-input-wrapper">
            <input type="password" 
                   id="moneyPassword" name="money_password"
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
        
        <button type="submit" id="verifyMoneyBtn" class="ui-button ui-button-primary money-verify-btn">
            <i data-lucide="unlock" class="inline-block mr-2 h-4 w-4"></i>
            Verify & Reveal Amount
        </button>
        
        <?php if (!isset($_SESSION['amounts_revealed']) || $_SESSION['amounts_revealed'] !== true): ?>
        <button type="button" id="verifyAllMoneyBtn" class="money-verify-btn" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
            <i data-lucide="eye" class="inline-block mr-2 h-4 w-4"></i>
            Verify & Reveal All Amounts
        </button>
        <?php endif; ?>
        
        <button type="button" onclick="hideMoneyModal()" class="ui-button ui-button-secondary w-full mt-3 text-sm text-gray-500 hover:text-gray-700" data-ui-modal-close="" aria-label="Cancel">
            Cancel
        </button>
    </form>
</div>

<!-- Main Content - Blurred until verification -->
<div class="main-content-wrapper <?php echo $show_content ? 'clear-content' : 'blur-content'; ?>">
    <div class="flex h-full">
        <?php include __DIR__ . '/../../resources/views/layouts/sidebar.php'; ?>
        
        <div class="flex-1 flex flex-col overflow-y-auto">
            <main class="p-6 space-y-4">
                <div class="flex items-center justify-between border-b">
                    <div class="flex items-center flex-wrap gap-2">
                        <h2 class="text-xl font-semibold text-gray-800 mt-4" id="main-content-title">
                            Claims | Employee Details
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
                    <?php include __DIR__ . '/../../resources/views/layouts/header.php'; ?>
                </div>
                
                <?php include __DIR__ . '/claimsnavbar.php'; ?>
                
                <!-- Employee Info Card -->
                <div class="bg-white shadow-lg rounded-2xl p-6 mt-6">
                    <div class="flex items-start justify-between">
                        <div>
                            <h3 class="text-2xl font-bold text-gray-800"><?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?></h3>
                            <p class="text-gray-600 mt-1">
                                <?= htmlspecialchars($employee['position_title'] ?? 'No Position') ?> 
                                <?php if ($employee['department_name']): ?>
                                    • <?= htmlspecialchars($employee['department_name']) ?>
                                <?php endif; ?>
                            </p>
                            <p class="text-sm text-gray-500 mt-2">Employee ID: <?= htmlspecialchars($employee['employee_id']) ?></p>
                        </div>
                        <a href="viewAssignClaim.php" class="bg-gray-600 text-white px-4 py-2 rounded-lg hover:bg-gray-700 transition-colors">
                            <i data-lucide="arrow-left" class="inline-block w-4 h-4 mr-2"></i>
                            Back to Summary
                        </a>
                    </div>
                </div>
                
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                    <div class="bg-white shadow-lg rounded-2xl p-6">
                        <h3 class="text-gray-500 text-sm font-medium">Total Claims</h3>
                        <p class="text-3xl font-bold text-gray-800"><?= $total_claims ?></p>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6">
                        <h3 class="text-gray-500 text-sm font-medium">Pending</h3>
                        <p class="text-3xl font-bold text-yellow-600"><?= $status_counts['Submitted'] + $status_counts['Endorsed'] ?></p>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6">
                        <h3 class="text-gray-500 text-sm font-medium">Approved</h3>
                        <p class="text-3xl font-bold text-green-600"><?= $status_counts['Approved'] ?></p>
                    </div>
                    <div class="bg-white shadow-lg rounded-2xl p-6">
                        <h3 class="text-gray-500 text-sm font-medium">Total Amount</h3>
                        <div class="masked-amount-wrapper inline-block" data-total-amount="true" data-amount="<?= $total_amount ?>" data-currency="">
                            <?php if ($amounts_revealed): ?>
                                <p class="text-2xl font-bold text-gray-800 revealed-amount">
                                    <i data-lucide="eye" class="inline-block w-5 h-5 mr-1"></i>
                                    <?= number_format($total_amount, 2) ?>
                                </p>
                            <?php else: ?>
                                <span class="masked-amount text-2xl font-bold" style="font-size: 1.5rem; padding: 8px 16px;">
                                    <i data-lucide="eye-off" class="inline-block w-5 h-5"></i>
                                    ****
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Claims Table -->
                <div class="bg-white shadow-md rounded-2xl p-6">
                    <h3 class="text-lg font-semibold mb-4">Claim History</h3>
                    
                    <div class="overflow-x-auto">
                        <table id="claimsTable" class="ui-table min-w-full border border-gray-300 rounded-lg overflow-hidden">
                            <thead class="bg-gray-100 text-gray-700 uppercase text-xs md:text-sm">
                                <tr>
                                    <th class="px-3 py-2 text-left">Reference ID</th>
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
                                    <?php foreach ($claims as $claim): ?>
                                        <?php 
                                            $status = htmlspecialchars($claim['status'] ?? '');
                                            $statusClass = match(strtolower($status)) {
                                                'approved'  => 'status-approved',
                                                'submitted' => 'status-submitted',
                                                'initiated' => 'status-initiated',
                                                'rejected'  => 'status-rejected',
                                                'cancelled' => 'status-cancelled',
                                                'paid'      => 'status-paid',
                                                default     => 'bg-gray-100 text-gray-700'
                                            };
                                        ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($claim['reference_id'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($claim['event_name'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($claim['currency_code'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap"><?= htmlspecialchars($claim['submitted_date'] ?? '-') ?></td>
                                            <td class="px-3 py-2 whitespace-nowrap">
                                                <span class="status-badge <?= $statusClass ?>">
                                                    <?= $status ?: '-' ?>
                                                </span>
                                            </td>
                                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                                <div class="masked-amount-wrapper" data-claim-id="<?= $claim['claim_id'] ?>" data-amount="<?= $claim['total_amount'] ?? 0 ?>" data-currency="<?= htmlspecialchars($claim['currency_code'] ?? '') ?>">
                                                    <?php if ($amounts_revealed): ?>
                                                        <span class="revealed-amount">
                                                            <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                                                            <?= $claim['currency_code'] ? $claim['currency_code'] . ' ' : '' ?><?= number_format($claim['total_amount'] ?? 0, 2) ?>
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
                                                <a href="claims.php?claim_id=<?= $claim['claim_id'] ?>" 
                                                   class="text-blue-600 hover:underline font-medium">View</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="px-3 py-4 text-center text-gray-500">No claims found for this employee.</td>
                                    </tr>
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
<div class="verification-overlay"></div>
<?php endif; ?>

<script>
// Method switching
function switchMethod(method) {
    const passwordMethod = document.getElementById('passwordMethod');
    const nfcMethod = document.getElementById('nfcMethod');
    const tabPassword = document.getElementById('tabPassword');
    const tabNfc = document.getElementById('tabNfc');
    const passwordSelected = method === 'password';
    tabPassword.setAttribute('aria-pressed', String(passwordSelected));
    tabNfc.setAttribute('aria-pressed', String(!passwordSelected));
    passwordMethod.setAttribute('aria-hidden', String(!passwordSelected));
    nfcMethod.setAttribute('aria-hidden', String(passwordSelected));
    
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
        
        fetch('<?= hr3_url() ?>/include/check_nfc_status.php?t=' + Date.now())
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

let currentAmountContext = null;
let moneyRevealTimeout = null;

function showMoneyModal(amount, currency, element) {
    currentAmountContext = {
        amount: amount,
        currency: currency,
        element: element,
        mode: 'single'
    };
    
    document.getElementById('moneyModalTitle').textContent = 'Verify to View Amount';
    document.getElementById('moneyModalDescription').textContent = 'Enter your password to reveal this amount';
    document.getElementById('moneyPassword').value = '';
    document.getElementById('moneyErrorMsg').classList.add('hidden');
    
    document.getElementById('moneyVerifyModal').classList.add('show');
    document.body.classList.add('modal-open');
    
    setTimeout(() => {
        document.getElementById('moneyPassword').focus();
    }, 300);
}

function showRevealAllModal() {
    currentAmountContext = {
        mode: 'all'
    };
    
    document.getElementById('moneyModalTitle').textContent = 'Verify to Reveal All Amounts';
    document.getElementById('moneyModalDescription').textContent = 'Enter your password to reveal all claim amounts';
    document.getElementById('moneyPassword').value = '';
    document.getElementById('moneyErrorMsg').classList.add('hidden');
    
    document.getElementById('moneyVerifyModal').classList.add('show');
    document.body.classList.add('modal-open');
    
    setTimeout(() => {
        document.getElementById('moneyPassword').focus();
    }, 300);
}

function hideMoneyModal() {
    document.getElementById('moneyVerifyModal').classList.remove('show');
    document.body.classList.remove('modal-open');
    currentAmountContext = null;
    
    if (moneyRevealTimeout) {
        clearTimeout(moneyRevealTimeout);
    }
}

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
            window.location.reload();
        }
    } catch (error) {
        console.error('Error:', error);
    }
}

async function verifyMoneyPassword() {
    const password = document.getElementById('moneyPassword').value;
    const errorMsg = document.getElementById('moneyErrorMsg');
    const verifyBtn = document.getElementById('verifyMoneyBtn');
    if (verifyBtn.disabled) return;
    
    if (!password) {
        errorMsg.textContent = 'Please enter your password';
        errorMsg.classList.remove('hidden');
        return;
    }
    
    if (!currentAmountContext) {
        hideMoneyModal();
        return;
    }
    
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
                const allResponse = await fetch('reveal_all_amounts.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    }
                });
                
                const allData = await allResponse.json();
                
                if (allData.success) {
                    window.location.reload();
                }
            } else {
                const wrapper = currentAmountContext.element;
                const amount = currentAmountContext.amount;
                const currency = currentAmountContext.currency;
                
                const formattedAmount = new Intl.NumberFormat('en-US', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }).format(amount);
                
                if (wrapper.dataset.total === 'true' || wrapper.dataset.totalAmount === 'true') {
                    wrapper.innerHTML = `
                        <span class="revealed-amount text-2xl font-bold">
                            <i data-lucide="eye" class="inline-block w-5 h-5 mr-1"></i>
                            ${formattedAmount}
                        </span>
                    `;
                } else {
                    wrapper.innerHTML = `
                        <span class="revealed-amount">
                            <i data-lucide="eye" class="inline-block w-4 h-4 mr-1"></i>
                            ${currency ? currency + ' ' : ''}${formattedAmount}
                        </span>
                    `;
                }
                
                if (moneyRevealTimeout) {
                    clearTimeout(moneyRevealTimeout);
                }
                
                moneyRevealTimeout = setTimeout(() => {
                    if (wrapper) {
                        if (wrapper.dataset.total === 'true' || wrapper.dataset.totalAmount === 'true') {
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
                }, 30000);
                
                hideMoneyModal();
            }
        } else {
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
        verifyBtn.disabled = false;
        verifyBtn.innerHTML = '<i data-lucide="unlock" class="inline-block mr-2 h-4 w-4"></i> Verify & Reveal Amount';
        
        if (typeof lucide !== 'undefined' && lucide.createIcons) {
            lucide.createIcons();
        }
    }
}

document.getElementById('verifyAllMoneyBtn')?.addEventListener('click', function() {
    if (currentAmountContext) {
        currentAmountContext.mode = 'all';
        verifyMoneyPassword();
    }
});

document.getElementById('userPassword')?.addEventListener('keyup', function(e) {
    const capsWarning = document.getElementById('capsWarning');
    const isCapsOn = e.getModifierState && e.getModifierState('CapsLock');
    capsWarning.classList.toggle('hidden', !isCapsOn);
});

document.getElementById('moneyPassword')?.addEventListener('keyup', function(e) {
    const capsWarning = document.getElementById('moneyCapsWarning');
    const isCapsOn = e.getModifierState && e.getModifierState('CapsLock');
    capsWarning.classList.toggle('hidden', !isCapsOn);
});

document.addEventListener('DOMContentLoaded', function() {
    function attachMoneyClickHandlers() {
        document.querySelectorAll('.masked-amount-wrapper .masked-amount').forEach(element => {
            element.addEventListener('click', function(e) {
                e.stopPropagation();
                const wrapper = this.closest('.masked-amount-wrapper');
                const amount = wrapper.dataset.amount;
                const currency = wrapper.dataset.currency;
                showMoneyModal(amount, currency, wrapper);
            });
        });
    }
    
    attachMoneyClickHandlers();
    
    document.getElementById('moneyPasswordForm').addEventListener('submit', function(event) {
        event.preventDefault();
        verifyMoneyPassword();
    });
    
    const backdrop = document.querySelector('.money-verify-modal .modal-backdrop');
    if (backdrop) {
        backdrop.addEventListener('click', hideMoneyModal);
    }
    
    $('#claimsTable').DataTable({
        pageLength: 10,
        lengthMenu: [5, 10, 25, 50, 100],
        ordering: true,
        searching: true,
        scrollX: true,
        autoWidth: false,
        language: {
            search: "🔍 Search:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ claims",
            infoEmpty: "No records found.",
            emptyTable: "No claims found.",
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
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

document.getElementById('passwordForm')?.addEventListener('submit', function() {
    const btn = document.getElementById('verifyPasswordBtn');
    btn.disabled = true;
    btn.innerHTML = '<i data-lucide="loader" class="mr-2 h-4 w-4 animate-spin"></i> Verifying...';
    
    if (typeof lucide !== 'undefined' && lucide.createIcons) {
        lucide.createIcons();
    }
});

window.addEventListener('beforeunload', function() {
    if (window.nfcInterval) {
        clearInterval(window.nfcInterval);
    }
    if (moneyRevealTimeout) {
        clearTimeout(moneyRevealTimeout);
    }
});
</script>
</body>
</html>