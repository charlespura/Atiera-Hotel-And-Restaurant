
<!-- 

*** © 2026 ATIERA BSIT 4101 CLUSTER 1  ***

    ________________.________________________    _____   
  /  _  \__    ___/|   \_   _____/\______   \  /  _  \  
 /  /_\  \|    |   |   ||    __)_  |       _/ /  /_\  \ 
/    |    \    |   |   ||        \ |    |   \/    |    \
\____|__  /____|   |___/_______  / |____|_  /\____|__  /
        \/                     \/         \/         \/ 
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
   ___ ___ ______________________________.____          
  /   |   \\_____  \__    ___/\_   _____/|    |         
 /    ~    \/   |   \|    |    |    __)_ |    |         
 \    Y    /    |    \    |    |        \|    |___      
  \___|_  /\_______  /____|   /_______  /|_______ \     
        \/         \/                 \/         \/     
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
  ____                                                  
 /  _ \                                                 
 >  _ </\                                               
/  <_\ \/                                               
\_____\ \                                               
       \/                                               
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
 _____________________ _________                        
 \______   \_   _____//   _____/                        
  |       _/|    __)_ \_____  \                         
  |    |   \|        \/        \                        
  |____|_  /_______  /_______  /                        
         \/        \/        \/                         
________________   ____ ___                             
\__    ___/  _  \ |    |   \                            
  |    | /  /_\  \|    |   /                            
  |    |/    |    \    |  /                             
  |____|\____|__  /______/                              
                \/                                      
__________    _____    __________________               
\______   \  /  _  \   \      \__    ___/               
 |       _/ /  /_\  \  /   |   \|    |                  
 |    |   \/    |    \/    |    \    |                  
 |____|_  /\____|__  /\____|__  /____|                  
        \/         \/         \/                        
                                                        
                                                        
                                                        
                                                        
                                                        
                                                        
  ___ _____________________                             
 /   |   \______   \_____  \                            
/    ~    \       _/ _(__  <                            
\    Y    /    |   \/       \                           
 \___|_  /|____|_  /______  /                           
       \/        \/       \/                            
                                                            




Welcome to ATIERA HOTEL & RESTAURANT HR3! -->


<!DOCTYPE html>

<html lang="en" class="scroll-smooth antialiased ">
<head>
<script>
  // If the login page ever loads inside an iframe (e.g., after a timeout),
  // break out to the top window so the sidebar/shell is removed.
  if (window.top !== window.self) {
    window.top.location = window.location.href;
  }
</script>
  
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>ATIERA — Secure Login</title>
<link rel="icon" href="picture/logo2.png">

<?php
require_once __DIR__ . '/../../../app/Support/navigation.php';
 include_once APP_ROOT . '/resources/views/partials/assets.php'; ?>
<link rel="stylesheet" href="assets/css/auth.css?v=<?= filemtime(app_public_path('assets/css/auth.css')) ?>">
</head>

<body class="auth-page">
<?php include_once APP_ROOT . '/resources/views/partials/cookie-notice.php'; ?>

  <div class="auth-shell">
    <section class="auth-brand" aria-labelledby="brandHeading">
      <a class="auth-brand-logo" href="index.php" aria-label="ATIERA home">
        <img src="picture/logo.png" alt="ATIERA" draggable="false">
        <span>HOTEL &amp; RESTAURANT</span>
      </a>
      <div class="auth-brand-copy reveal">
        <span class="auth-eyebrow">ATIERA TEAM WORKSPACE</span>
        <h1 id="brandHeading">Great hospitality.<br><span>Exceptional people.</span></h1>
        <p>Your people, your workplace, and your day.<br>All connected in one secure space.</p>
        <button type="button" class="demo-launch" data-demo-open aria-haspopup="dialog" aria-controls="system-demo">
          <span class="demo-launch-icon" aria-hidden="true">&#9654;</span>
          <span>Watch the HR3 demo</span><span class="demo-launch-note">With narration</span>
        </button>
        <div class="auth-brand-rule" aria-hidden="true"></div>
        <div class="auth-brand-note">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 8 9 8 9s8-4.5 8-9V6l-8-3Z"/><path d="m8.5 11.5 2.5 2.5 4.5-4.5"/></svg>
          <span>Protected access. A trusted workspace.</span>
        </div>
      </div>
      <div class="auth-brand-footer">ATIERA HOTEL &amp; RESTAURANT <span>People first. Always.</span></div>
      <div class="auth-brand-art" aria-hidden="true"><span></span><span></span><span></span></div>
    </section>

    <main class="auth-main">
      <div class="auth-toolbar">
        <a class="auth-mobile-brand" href="index.php" aria-label="ATIERA home"><img src="picture/logo.png" alt="ATIERA"></a>
        <span class="auth-portal-label">ATIERA WORKSPACE</span>
        <div class="auth-toolbar-actions">
          <button id="modeBtn" type="button" class="auth-theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Switch color theme" title="Switch color theme">
            <span data-theme-icon aria-hidden="true">☾</span><span data-theme-label>Dark mode</span>
          </button>
          <?php include_once APP_ROOT . '/resources/views/partials/accessibility-menu.php'; ?>
        </div>
      </div>
      <div class="auth-card-wrap">
        <div id="card" class="card auth-card reveal">
          <span class="auth-eyebrow auth-card-eyebrow">WELCOME TO ATIERA</span>
          <h2>Sign in to your workspace</h2>
          <p class="auth-subtitle">Enter your assigned account credentials to continue.</p>
          <button type="button" class="demo-launch demo-launch-mobile" data-demo-open aria-haspopup="dialog" aria-controls="system-demo">
            <span class="demo-launch-icon" aria-hidden="true">&#9654;</span>
            <span>Watch the HR3 demo</span><span class="demo-launch-note">With narration</span>
          </button>

      <!-- Inline attempt + info banners -->
      <div id="alert" class="alert alert-error hidden mb-2" role="alert"></div>
      <div id="info"  class="alert alert-info  hidden mb-4" role="status"></div>
<?php if ($showCaptcha): ?>
<!-- reCAPTCHA appears after a couple of failed sign-ins from this network or for this name (LoginController.php). -->
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>

<form id="loginForm" class="auth-form" novalidate action="index.php" method="POST">
  <?= app_form_token_field() ?>
  <input type="hidden" name="action" value="login">

  <?php if (!empty($errors)): ?>
  <div class="alert alert-error" role="alert">
    <?php foreach ($errors as $error): ?>
      <p><?php echo htmlspecialchars($error); ?></p>
    <?php endforeach; ?>
  </div>
  <?php elseif ($notice !== ''): ?>
  <div class="alert alert-info" role="status"><p><?= htmlspecialchars($notice) ?></p></div>
  <?php endif; ?>

  <!-- Username -->
  <div class="field">
    <input id="username" name="username" type="text" autocomplete="username webauthn"
      value="<?= htmlspecialchars($postedUsername, ENT_QUOTES, 'UTF-8') ?>"
      class="input peer" placeholder=" " required aria-describedby="userHelp">
    <label for="username" class="float-label">Email or username</label>
    <span class="icon-right pr-2" aria-hidden="true">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
        <path d="M12 12a5 5 0 1 0-5-5 5 5 0 0 0 5 5Zm0 2c-5.33 0-8 2.67-8 5v1h16v-1c0-2.33-2.67-5-8-5Z" fill="currentColor"/>
      </svg>
    </span>
  </div>
  <p id="userHelp" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
    Use your assigned email address or username.
  </p>

  <!-- Password -->
  <div>
    <div class="auth-caps-row">
      <span id="capsNote" class="hidden text-xs px-2 py-0.5 rounded bg-amber-50 border border-amber-300 text-amber-800 dark:bg-amber-900/30 dark:border-amber-700 dark:text-amber-200">Caps Lock is ON</span>
    </div>
    <div class="field">
      <input id="password" name="password" type="password" autocomplete="current-password"
        class="input pr-12 peer" placeholder=" " required>
      <label for="password" class="float-label">Password</label>
      <div class="icon-right flex items-center gap-1">
        <button type="button" id="togglePw" class="w-9 h-9 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center" aria-label="Show password" aria-pressed="false" title="Show/Hide password">
          <svg id="eyeOn" width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M12 5C7 5 2.73 8.11 1 12c1.73 3.89 6 7 11 7s9.27-3.11 11-7c-1.73-3.89-6-7-11-7Zm0 11a4 4 0 1 1 4-4 4 4 0 0 1-4 4Z" fill="currentColor"/>
          </svg>
          <svg id="eyeOff" class="hidden" width="18" height="18" viewBox="0 0 24 24" fill="none">
            <path d="M3 4.27 4.28 3 21 19.72 19.73 21l-2.2-2.2A11.73 11.73 0 0 1 12 19c-5 0-9.27-3.11-11-7a12.71 12.71 0 0 1 4.1-4.73L3 4.27ZM12 7a5 5 0 0 1 5 5 5 5 0 0 1-.46 2.11L14.6 12.17A2.5 2.5 0 0 0 11.83 9.4L9.9 7.46A4.84 4.84 0 0 1 12 7Z" fill="currentColor"/>
          </svg>
        </button>
      </div>
    </div>
    <div class="w-full flex justify-end">
  <a href="<?= app_url() ?>/user/forgotPassword.php"
     class="auth-text-link">
    Forgot password?
  </a>
</div>

  </div>

  <?php if ($showCaptcha): ?>
  <!-- reCAPTCHA v2 Checkbox -->
  <div class="g-recaptcha auth-captcha" data-sitekey="<?= htmlspecialchars(app_env('RECAPTCHA_SITE_KEY', ''), ENT_QUOTES, 'UTF-8') ?>"></div>
  <?php endif; ?>
<!-- Terms & Conditions -->
<div class="auth-checkbox-row auth-terms">
  <input type="checkbox" id="terms" name="terms" required checked>
  <label for="terms" class="text-sm text-slate-600 dark:text-slate-400">
    By Logging in you agree to the 
    <a href="<?= app_url() ?>/user/privacyPolicy.php" target="_blank" class="text-blue-600 underline">Privacy Policy</a>
    and 
    <a href="<?= app_url() ?>/user/terms.php" target="_blank" class="text-blue-600 underline">Terms & Conditions</a>.
  </label>
</div>

<!-- Remember Me -->
<div class="auth-checkbox-row">
  <input type="checkbox" id="remember" name="remember">
  <label for="remember" class="text-sm text-slate-600 dark:text-slate-400">
    Remember me
  </label>
</div>

  <!-- Submit -->
<button id="submitBtn" type="submit" class="btn" aria-live="polite">
  <span id="btnText">Sign In</span>
  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
</button>


<div class="auth-divider"><span>or sign in with</span></div>
<script>
document.querySelector("form").addEventListener("submit", function () {
  const btn = document.getElementById("submitBtn");
  const text = document.getElementById("btnText");

  // Prevent multiple clicks
  btn.disabled = true;
  btn.classList.add("loading");
  text.textContent = "Signing in...";
});
</script>

<div class="auth-alternatives">
  <!-- Passkey (Face ID, Touch ID, Windows Hello, security key): shown only where the browser supports passkeys -->
  <button id="passkeySignInBtn" type="button" class="btn btn-outline auth-passkey" hidden>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21v-1a6 6 0 0 1 9.5-4.9"/><circle cx="17.5" cy="14.5" r="2.5"/><path d="m19.3 16.3 2.7 2.7-1.5 1.5M20.5 18.5l-1 1"/></svg>
    <span data-passkey-label>Sign in with a passkey</span>
  </button>
  <!-- Quick Sign-In Button -->
  <button id="quickSignInBtn" type="button" class="btn btn-outline">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m13 2-9 12h7l-1 8 10-13h-7l1-7Z"/></svg>
    Quick sign in
  </button>
  <!-- QR Sign-In Button -->
  <button id="qrSignInBtn" type="button" class="btn btn-outline">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 3h6v6H3zM15 3h6v6h-6zM3 15h6v6H3zM15 15h2v2h-2zM20 15h1v3M15 20v1h3M21 20v1"/></svg>
    QR sign in
  </button>
</div>

<p class="auth-footer">
    © 2026 ATIERA BSIT 4101 CLUSTER 1
    <span class="auth-footer-links"><a href="<?= app_url() ?>/include/downloadApp.php">Download app</a><span aria-hidden="true">·</span><a href="<?= app_url() ?>/timeCheck/clockinPython.php">Face recognition</a></span>
</p>

</form>







        </div>
      </div>
    </main>
  </div>

  <!-- Device Verification Modal -->
<div id="deviceVerificationModal" class="modal hidden">
    <div class="modal-content">
        <div class="modal-header">
              <h3 class="text-xl font-bold  text-slate-500 dark:text-slate-400 mb-4">Verify this browser</h3>


            <button type="button" class="modal-close" onclick="closeDeviceModal()" aria-label="Close modal">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M18 6L6 18M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="modal-body">
            <?php if ($loginStep === 'email' && $stepNotice !== ''): ?>
                <div class="alert alert-success" role="status"><?= htmlspecialchars($stepNotice) ?></div>
            <?php endif; ?>

            <?php if ($loginStep === 'email' && !empty($stepErrors)): ?>
                <div class="alert alert-error" role="alert">
                    <?php foreach ($stepErrors as $error): ?>
                        <?php echo htmlspecialchars($error); ?><br>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <p class="modal-description">
                This browser has not been used with your account before, so we emailed you a 6-digit code.
                Enter it below and this browser is trusted for
                <strong class="highlight"><?= APP_AUTH_DEVICE_DAYS ?> days</strong>.
            </p>

            <form method="POST" id="deviceVerificationForm" action="index.php">
                <?= app_form_token_field() ?>
                <input type="hidden" name="action" value="verify_device">
                
                <div class="code-inputs">
                    <?php for($i = 1; $i <= 6; $i++): ?>
                        <input type="text" 
                               class="code-input" 
                               maxlength="1" 
                               data-index="<?php echo $i; ?>" 
                               oninput="moveToNext(this, <?php echo $i; ?>)" 
                               onkeydown="handleBackspace(this, <?php echo $i; ?>);"
                               onpaste="handlePaste(event)"
                               autocomplete="off"
                               inputmode="numeric"
                               pattern="[0-9]*"
                               aria-label="Digit <?php echo $i; ?> of verification code">
                    <?php endfor; ?>
                </div>
                <input type="hidden" name="verification_code" id="fullCode">
                
                <button type="submit" id="verifyBtn" class="btn btn-primary btn-full">
                    <span id="btnVerifyText">Verify and sign in</span>
                </button>

                <div id="verificationStatus" class="status-message"></div>
            </form>

            <div class="modal-footer">
                <div id="countdown" class="countdown-timer">
                    <span class="countdown-label">Code expires in:</span>
                    <span id="deviceTimer" class="countdown-time" data-seconds="<?= (int) $codeSecondsLeft ?>">--:--</span>
                </div>
                <div class="auth-step-actions">
                    <form method="POST" action="index.php">
                        <?= app_form_token_field() ?>
                        <input type="hidden" name="action" value="resend_code">
                        <button type="submit" class="auth-link-button" id="resendLink">Send a new code</button>
                    </form>
                    <form method="POST" action="index.php">
                        <?= app_form_token_field() ?>
                        <input type="hidden" name="action" value="cancel">
                        <button type="submit" class="auth-link-button">Use a different account</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Global functions for device verification modal
function moveToNext(input, index) {
    // Only allow numbers
    input.value = input.value.replace(/[^0-9]/g, '');
    
    // Remove error class if present
    input.classList.remove('error');
    
    // Add filled class if value exists
    if (input.value) {
        input.classList.add('filled');
    } else {
        input.classList.remove('filled');
    }
    
    // Auto-focus next input if value entered
    if (input.value.length === 1 && index < 6) {
        const nextInput = document.querySelector(`.code-input[data-index="${index + 1}"]`);
        if (nextInput) {
            nextInput.focus();
            nextInput.select();
        }
    }
    
    // Update hidden input
    updateFullCode();
}

function handleBackspace(input, index) {
    if (event.key === 'Backspace' && !input.value && index > 1) {
        event.preventDefault();
        const prevInput = document.querySelector(`.code-input[data-index="${index - 1}"]`);
        if (prevInput) {
            prevInput.focus();
            prevInput.value = '';
            prevInput.select();
            updateFullCode();
        }
    }
}

function handlePaste(event) {
    event.preventDefault();
    const pasteData = event.clipboardData.getData('text').replace(/[^0-9]/g, '');
    
    if (pasteData.length >= 6) {
        const inputs = document.querySelectorAll('.code-input');
        const code = pasteData.substring(0, 6);
        
        code.split('').forEach((digit, index) => {
            if (inputs[index]) {
                inputs[index].value = digit;
                inputs[index].classList.add('filled');
                inputs[index].classList.remove('error');
            }
        });
        
        // Focus last input
        if (inputs[5]) {
            inputs[5].focus();
            inputs[5].select();
        }
        
        updateFullCode();
    }
}

function updateFullCode() {
    let fullCode = '';
    const inputs = document.querySelectorAll('.code-input');
    
    inputs.forEach(input => {
        fullCode += input.value || '';
    });
    
    document.getElementById('fullCode').value = fullCode;
    
    // Enable/disable verify button based on code completion
    const verifyBtn = document.getElementById('verifyBtn');
    if (fullCode.length === 6) {
        verifyBtn.disabled = false;
        verifyBtn.classList.remove('disabled');
    } else {
        verifyBtn.disabled = true;
        verifyBtn.classList.add('disabled');
    }
}

function closeDeviceModal() {
    const modal = document.getElementById('deviceVerificationModal');
    modal.classList.remove('active');
    document.body.style.overflow = 'auto';
    
    // Clear all inputs
    const inputs = document.querySelectorAll('.code-input');
    inputs.forEach(input => {
        input.value = '';
        input.classList.remove('filled', 'error');
    });
    document.getElementById('fullCode').value = '';
}

// Initialize modal on page load
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('deviceVerificationModal');
    
    // Show modal if needed (the controller keeps the second step in the session)
    <?php if ($loginStep === 'email'): ?>
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        updateFullCode();
        
        // Start timer
        startCountdown();
        
        // Focus first input
        setTimeout(() => {
            const firstInput = document.querySelector('.code-input[data-index="1"]');
            if (firstInput) {
                firstInput.focus();
            }
        }, 300);
    <?php endif; ?>
});

function startCountdown() {
    const timerElement = document.getElementById('deviceTimer');
    const countdownElement = document.getElementById('countdown');
    let timeLeft = Number(timerElement?.dataset.seconds || 0); // from the server: the code's real expiry
    
    function updateTimer() {
        const minutes = Math.floor(timeLeft / 60);
        const seconds = timeLeft % 60;
        
        if (timerElement) {
            timerElement.textContent = 
                `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            
            // Update colors based on time
            if (timeLeft <= 60) {
                timerElement.style.color = '#ef4444'; // Red
            } else if (timeLeft <= 180) {
                timerElement.style.color = '#f59e0b'; // Yellow
            } else {
                timerElement.style.color = ''; // Reset to default
            }
        }
        
        if (timeLeft > 0) {
            timeLeft--;
            setTimeout(updateTimer, 1000);
        } else {
            // Code expired
            if (countdownElement) {
                countdownElement.innerHTML = 
                    '<span class="text-red-600 font-semibold">Code expired. Tap "Send a new code".</span>';
            }
            
            // Disable form
            const inputs = document.querySelectorAll('.code-input');
            const verifyBtn = document.getElementById('verifyBtn');
            
            inputs.forEach(input => input.disabled = true);
            verifyBtn.disabled = true;
            verifyBtn.textContent = 'Code Expired';
            verifyBtn.classList.add('disabled');
        }
    }
    
    updateTimer();
}
</script>

<!-- Quick Sign-In Modal -->
<div id="quickSignModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
  <!-- Animated white box -->
  <div id="quickSignModalContent"
       class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-lg w-96 text-center relative 
              transform transition-all duration-300 scale-95 opacity-0">
    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">
      Quick Sign-In Code
    </h2>

    <!-- Generated Code -->
    <p id="generatedCode" class="text-2xl font-mono font-bold tracking-widest text-indigo-600 dark:text-indigo-400 mb-3">
      ABC123
    </p>

    <p class="text-sm text-gray-500 dark:text-gray-400 mb-2">
      On a phone or computer where you are already signed in, open your profile menu →
      <span class="font-medium">Approve a sign-in</span> and enter this code. You will see this browser's details before you approve.
    </p>
    <p id="quickSignStatus" class="auth-sign-in-status" role="status"></p>

    <!-- Fixed Countdown - changed ID to avoid conflict -->
    <p id="quickSignCountdown" class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-4">--s</p>

    <!-- Close Button -->
    <div class="flex justify-center pt-2">
      <button id="closeModalBtn"
              class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-medium shadow transition">
        Close
      </button>
    </div>
  </div>
</div>
<script>
const btn = document.getElementById('quickSignInBtn');
const modal = document.getElementById('quickSignModal');
const modalContent = document.getElementById('quickSignModalContent');
const codeEl = document.getElementById('generatedCode');
const countdownEl = document.getElementById('quickSignCountdown'); // Fixed: changed ID
const closeBtn = document.getElementById('closeModalBtn');

let pollTimer, countdownTimer;

// --- OPEN MODAL ---
function openModal() {
    modal.classList.remove('hidden');
    modal.classList.add('flex');

    // animate in
    setTimeout(() => {
        modalContent.classList.remove('scale-95', 'opacity-0');
        modalContent.classList.add('scale-100', 'opacity-100');
    }, 10);
}

// --- CLOSE MODAL ---
function closeModal() {
    // animate out
    modalContent.classList.remove('scale-100', 'opacity-100');
    modalContent.classList.add('scale-95', 'opacity-0');

    modal.classList.add('hidden');
    modal.classList.remove('flex');

    clearInterval(pollTimer);
    clearInterval(countdownTimer);
}

// --- BUTTON CLICK (generate code) ---
btn.addEventListener('click', async () => {
    try {
        const res = await fetch('user/generate_quick_code.php', { method: 'POST' });
        const data = await res.json();

        if (!data.success) {
            alert('❌ Could not generate code: ' + data.message);
            return;
        }

        const codeId = data.id;
        codeEl.textContent = data.code;
        document.getElementById('quickSignStatus').textContent = '';
        openModal();

        // Countdown timer - Fixed to show actual seconds
        let expiresAt = new Date(data.expires_at).getTime();
        
        // Clear any existing timer
        if (countdownTimer) clearInterval(countdownTimer);
        
        countdownTimer = setInterval(() => {
            let now = Date.now();
            let remaining = Math.floor((expiresAt - now) / 1000);
            
            if (remaining <= 0) {
                countdownEl.textContent = "Expired";
                clearInterval(countdownTimer);
                clearInterval(pollTimer);
            } else {
                countdownEl.textContent = `${remaining}s`; // Shows like "60s", "30s", etc.
            }
        }, 1000);

        // Poll server every 3 seconds
        if (pollTimer) clearInterval(pollTimer);
        
        pollTimer = setInterval(async () => {
            const check = await fetch(`user/check_code_status.php?id=${encodeURIComponent(codeId)}`);
            const status = await check.json();

            if (status.denied) {
                clearInterval(countdownTimer);
                clearInterval(pollTimer);
                countdownEl.textContent = '';
                document.getElementById('quickSignStatus').textContent = 'This request was denied on the other device.';
                return;
            }
            if (status.approved) {
                clearInterval(countdownTimer);
                clearInterval(pollTimer);

                if (status.token) {
                    window.location.href = `<?= app_url() ?>/user/quick_login_redirect.php?token=${status.token}`;
                } else {
                    window.location.href = status.redirect.startsWith('/')
                        ? window.location.origin + status.redirect
                        : status.redirect;
                }
            }
        }, 3000);

    } catch (err) {
        console.error(err);
        alert('❌ Error generating Quick Sign-In code.');
    }
});

// --- CLOSE BUTTON ---
closeBtn.addEventListener('click', closeModal);

// Close modal when clicking outside
modal.addEventListener('click', (e) => {
    if (e.target === modal) {
        closeModal();
    }
});
</script>

<script src="<?= app_url('/assets/vendor/qrcode/qrcode-generator.js') ?>"></script>
<!-- QR Sign-In Modal -->
<div id="qrSignModal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
  <div id="qrSignModalContent"
       class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-lg w-96 text-center relative
              transform transition-all duration-300 scale-95 opacity-0">
    <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-2">
      QR Sign-In
    </h2>

    <div class="flex items-center justify-center">
      <div id="qrCodeBox" class="bg-white rounded-xl p-3 shadow-inner border border-slate-200"></div>
    </div>

    <p class="text-sm text-gray-500 dark:text-gray-400 mt-3">
      On a phone where you are already signed in, open your profile menu → <span class="font-medium">Approve a sign-in</span>
      → <span class="font-medium">Scan QR code</span>, then check this browser's details and approve.
    </p>
    <p id="qrSignStatus" class="auth-sign-in-status" role="status"></p>

    <p id="qrSignCountdown" class="text-sm font-medium text-gray-700 dark:text-gray-300 mt-2">--s</p>

    <div class="flex justify-center pt-4">
      <button id="closeQrModalBtn"
              class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-medium shadow transition">
        Close
      </button>
    </div>
  </div>
</div>

<script>
const qrBtn = document.getElementById('qrSignInBtn');
const qrModal = document.getElementById('qrSignModal');
const qrModalContent = document.getElementById('qrSignModalContent');
const qrCountdownEl = document.getElementById('qrSignCountdown');
const qrCloseBtn = document.getElementById('closeQrModalBtn');
const qrBox = document.getElementById('qrCodeBox');

let qrPollTimer = null;
let qrCountdownTimer = null;

function openQrModal() {
  qrModal.classList.remove('hidden');
  qrModal.classList.add('flex');
  setTimeout(() => {
    qrModalContent.classList.remove('scale-95', 'opacity-0');
    qrModalContent.classList.add('scale-100', 'opacity-100');
  }, 10);
}

function closeQrModal() {
  qrModalContent.classList.remove('scale-100', 'opacity-100');
  qrModalContent.classList.add('scale-95', 'opacity-0');

  qrModal.classList.add('hidden');
  qrModal.classList.remove('flex');

  if (qrPollTimer) clearInterval(qrPollTimer);
  if (qrCountdownTimer) clearInterval(qrCountdownTimer);
  qrPollTimer = null;
  qrCountdownTimer = null;
}

function renderQr(payload) {
  // Drawn in this browser (assets/vendor/qrcode/qrcode-generator.js): the sign-in token never goes to another website.
  qrBox.innerHTML = '';
  const qr = qrcode(0, 'M');
  qr.addData(payload);
  qr.make();
  qrBox.innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2, scalable: true, alt: 'QR code for signing in' });
}

qrBtn.addEventListener('click', async () => {
  try {
    const res = await fetch('user/generate_qr_login.php', { method: 'POST' });
    const text = await res.text();
    let data = null;
    try { data = JSON.parse(text); } catch { data = { success: false, message: text || 'Invalid server response' }; }

    if (!data.success) {
      alert('❌ Could not generate QR: ' + (data.message || 'Unknown error'));
      return;
    }

    renderQr(data.payload);
    document.getElementById('qrSignStatus').textContent = '';
    openQrModal();

    // Countdown
    const expiresAt = new Date(data.expires_at).getTime();
    if (qrCountdownTimer) clearInterval(qrCountdownTimer);
    qrCountdownTimer = setInterval(() => {
      const remaining = Math.floor((expiresAt - Date.now()) / 1000);
      if (remaining <= 0) {
        qrCountdownEl.textContent = "Expired";
        clearInterval(qrCountdownTimer);
        if (qrPollTimer) clearInterval(qrPollTimer);
      } else {
        qrCountdownEl.textContent = `${remaining}s`;
      }
    }, 1000);

    // Poll approval
    if (qrPollTimer) clearInterval(qrPollTimer);
    qrPollTimer = setInterval(async () => {
      const check = await fetch(`user/check_qr_login_status.php?id=${encodeURIComponent(data.id)}`);
      const status = await check.json();
      if (status && status.denied) {
        clearInterval(qrCountdownTimer);
        clearInterval(qrPollTimer);
        qrCountdownEl.textContent = '';
        qrBox.innerHTML = '';
        document.getElementById('qrSignStatus').textContent = 'This request was denied on the other device.';
        return;
      }
      if (status && status.approved && status.token) {
        clearInterval(qrCountdownTimer);
        clearInterval(qrPollTimer);
        window.location.href = `<?= app_url() ?>/user/qr_login_redirect.php?token=${encodeURIComponent(status.token)}`;
      }
    }, 2000);

  } catch (err) {
    console.error(err);
    alert('❌ Error generating QR Sign-In token.');
  }
});

qrCloseBtn.addEventListener('click', closeQrModal);
qrModal.addEventListener('click', (e) => {
  if (e.target === qrModal) closeQrModal();
});
</script>

  <?php
// Pass server time and TOTP step (Google Auth default is 30s)
$currentUnixTime = time();
$step = 30; // If you really want 60s, change this
$remaining = $step - ($currentUnixTime % $step);
?>

<!-- 2FA Modal -->
<div id="twoFAModal" class="<?= $loginStep === '2fa' ? '' : 'hidden ' ?>fixed inset-0 bg-black/50 flex items-center justify-center z-50" role="dialog" aria-modal="true" aria-labelledby="twoFATitle">
  <div class="bg-white dark:bg-slate-800 p-6 rounded-2xl shadow-lg w-96">
    <h2 id="twoFATitle" class="text-lg font-semibold text-gray-900 dark:text-white mb-2 text-center">
      Two-Factor Authentication
    </h2>
    <p class="text-sm text-center text-gray-500 dark:text-gray-400 mb-3">Enter the 6-digit code from your authenticator app.</p>
    <?php if ($loginStep === '2fa' && !empty($stepErrors)): ?>
      <div class="alert alert-error" role="alert"><?php foreach ($stepErrors as $error): ?><?= htmlspecialchars($error) ?><br><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="POST" action="index.php" id="twoFAForm" class="space-y-4">
      <?= app_form_token_field() ?>
      <input type="hidden" name="action" value="verify_2fa">
      <input type="hidden" name="2fa_code" id="final2FACode">
      <input type="hidden" name="mode" id="authMode" value="otp">

      <!-- OTP Input Boxes -->
      <div id="otpWrapper" class="flex justify-between gap-2">
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
        <input type="text" maxlength="1" class="otp-box" />
      </div>

      <!-- Recovery Input -->
      <div id="recoveryWrapper" class="hidden">
        <input type="text" name="recovery_code" id="recoveryCode"
               class="w-full px-3 py-2 border rounded-lg dark:bg-slate-700 dark:text-white"
               placeholder="Enter your recovery code" />
      </div>

      <!-- Countdown with circle -->
      <div id="timerWrapper" class="flex flex-col items-center mt-4">
        <svg class="w-14 h-14 transform -rotate-90">
          <circle cx="28" cy="28" r="26" stroke="currentColor" stroke-width="5"
                  class="text-gray-300 dark:text-gray-700 fill-transparent"/>
          <circle id="progressCircle" cx="28" cy="28" r="26" stroke="currentColor" stroke-width="5"
                  stroke-dasharray="163" stroke-dashoffset="0"
                  class="text-green-500 fill-transparent transition-all"/>
        </svg>
        <span id="timer" class="mt-1 text-sm font-medium">--s</span>
      </div>

      <!-- Toggle Links -->
      <p class="text-xs text-gray-500 text-center mt-2">
        <span id="switchToRecovery">
          Lost access to your authenticator app?
          <button type="button" onclick="toggleRecovery(true)" class="text-indigo-600 hover:underline">
            Use a recovery code instead
          </button>
        </span>
        <span id="switchToOTP" class="hidden">
          Have access to your authenticator app?
          <button type="button" onclick="toggleRecovery(false)" class="text-indigo-600 hover:underline">
            Use the 6-digit code instead
          </button>
        </span>
      </p>

      <!-- Buttons -->
      <div class="flex justify-end gap-2 pt-4">
        <button type="submit" form="cancelLoginForm" class="px-4 py-2 rounded-xl bg-gray-200 hover:bg-gray-300 text-gray-800 dark:bg-slate-700 dark:hover:bg-slate-600 dark:text-gray-200 transition">
          Cancel
        </button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-medium shadow transition">
          Verify
        </button>
      </div>
    </form>
    <form id="cancelLoginForm" method="POST" action="index.php" hidden>
      <?= app_form_token_field() ?>
      <input type="hidden" name="action" value="cancel">
    </form>
  </div>
</div>

<!-- Styles (same as before) -->
<!-- Script -->
<script>
(function() {
  const modal = document.getElementById('twoFAModal');
  if (!modal) return;

  const inputs = modal.querySelectorAll('.otp-box');
  const finalInput = modal.querySelector('#final2FACode');
  const form = modal.querySelector('#twoFAForm');
  const otpWrapper = modal.querySelector('#otpWrapper');
  const timerEl = modal.querySelector('#timer');
  const circle = modal.querySelector('#progressCircle');
  const authMode = modal.querySelector('#authMode');

  const step = <?php echo $step; ?>;
  let timeLeft = <?php echo $remaining; ?>;
  const circumference = 2 * Math.PI * 26;
  circle.setAttribute("stroke-dasharray", circumference);

  // OTP Input Handling
  inputs.forEach((input, i) => {
    input.addEventListener('input', () => {
      if (input.value.length === 1 && i < inputs.length - 1) inputs[i + 1].focus();
      input.classList.remove('error');
      updateFinalCode();
    });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && !input.value && i > 0) inputs[i - 1].focus();
    });
    input.addEventListener('paste', (e) => {
      e.preventDefault();
      let pasteData = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g, '');
      if (/^\d{6}$/.test(pasteData)) {
        pasteData.split('').forEach((digit, idx) => { if (inputs[idx]) inputs[idx].value = digit; });
        inputs[5].focus();
        updateFinalCode();
      }
    });
  });

  function updateFinalCode() {
    finalInput.value = Array.from(inputs).map(input => input.value).join('');
  }

  form.addEventListener('submit', (e) => {
    if (authMode.value === "otp") {
      updateFinalCode();
      if (finalInput.value.length !== 6) {
        e.preventDefault();
        inputs.forEach(input => { if (!input.value) input.classList.add('error'); });
        otpWrapper.classList.remove('shake'); void otpWrapper.offsetWidth;
        otpWrapper.classList.add('shake');
      }
    } else {
      // Recovery code mode: just ensure not empty
      const recoveryCode = document.getElementById('recoveryCode').value.trim();
      if (!recoveryCode) {
        e.preventDefault();
        document.getElementById('recoveryCode').classList.add('error');
      }
    }
  });

  function updateTimer() {
    timerEl.textContent = timeLeft + "s";
    const progress = (timeLeft / step) * circumference;
    circle.setAttribute("stroke-dashoffset", circumference - progress);

    if (timeLeft > step * 0.5) {
      circle.setAttribute("class", "text-green-500 fill-transparent transition-all");
      timerEl.className = "mt-1 text-sm font-medium text-green-600";
    } else if (timeLeft > step * 0.2) {
      circle.setAttribute("class", "text-amber-500 fill-transparent transition-all");
      timerEl.className = "mt-1 text-sm font-medium text-amber-500";
    } else {
      circle.setAttribute("class", "text-red-500 fill-transparent transition-all");
      timerEl.className = "mt-1 text-sm font-medium text-red-600";
    }

    timeLeft--; if (timeLeft < 0) timeLeft = step;
  }

  updateTimer();
  setInterval(updateTimer, 1000);

  // Toggle Recovery Mode
  window.toggleRecovery = function(useRecovery) {
    const recoveryWrapper = document.getElementById('recoveryWrapper');
    const timerWrapper = document.getElementById('timerWrapper');
    const switchToRecovery = document.getElementById('switchToRecovery');
    const switchToOTP = document.getElementById('switchToOTP');

    if (useRecovery) {
      inputs.forEach(input => { input.value = ''; });
      finalInput.value = '';
      otpWrapper.classList.add('hidden');
      recoveryWrapper.classList.remove('hidden');
      timerWrapper.classList.add('hidden');
      switchToRecovery.classList.add('hidden');
      switchToOTP.classList.remove('hidden');
      authMode.value = "recovery";
    } else {
      otpWrapper.classList.remove('hidden');
      recoveryWrapper.classList.add('hidden');
      timerWrapper.classList.remove('hidden');
      switchToRecovery.classList.remove('hidden');
      switchToOTP.classList.add('hidden');
      authMode.value = "otp";
    }
  }
})();
</script>



<script>
// The authenticator-code window opens when the password was right and 2FA is on (LoginController.php).
<?php if ($loginStep === '2fa'): ?>
document.addEventListener('DOMContentLoaded', () => {
  const first = document.querySelector('#twoFAModal .otp-box');
  if (first) first.focus();
});
<?php endif; ?>
</script>

<script src="assets/js/passkeys.js?v=<?= filemtime(app_public_path('assets/js/passkeys.js')) ?>"></script>
<script>
// "Sign in with a passkey": shown only when this browser supports passkeys (assets/js/passkeys.js).
(function () {
  const button = document.getElementById('passkeySignInBtn');
  if (!button || !window.AtieraPasskeys || !AtieraPasskeys.supported()) return;
  button.hidden = false;
  const label = button.querySelector('[data-passkey-label]');
  const tokenInput = document.querySelector('#loginForm input[name="_token"]');
  const alertBox = document.getElementById('alert');
  button.addEventListener('click', async () => {
    button.disabled = true;
    label.textContent = 'Waiting for your passkey…';
    alertBox.classList.add('hidden');
    try {
      const result = await AtieraPasskeys.signIn('user/passkey_login.php', tokenInput ? tokenInput.value : '');
      label.textContent = 'Signing you in…';
      window.location.href = result.redirect;
    } catch (error) {
      button.disabled = false;
      label.textContent = 'Sign in with a passkey';
      alertBox.textContent = AtieraPasskeys.message(error);
      alertBox.classList.remove('hidden');
    }
  });
})();
</script>

  <!-- ===== Center Popup (success/goodbye only; slow animations) ===== -->
  <div id="popupBackdrop" class="hidden fixed inset-0 z-[60] bg-black/40 backdrop-blur-[2px] will-change-[opacity]"></div>
  <div id="popupRoot" class="hidden fixed inset-0 z-[61] grid place-items-center pointer-events-none">
    <div id="popupCard" class="pointer-events-auto w-[92%] max-w-sm rounded-2xl p-6 card shadow-2xl opacity-0 scale-95"
         role="alertdialog" aria-modal="true" aria-labelledby="popupTitle" aria-describedby="popupMsg">
      <div id="popupIconWrap" class="mx-auto mb-3 w-14 h-14 rounded-full flex items-center justify-center text-white relative overflow-visible"
           style="background:linear-gradient(180deg,var(--blue-600),var(--blue-800)); box-shadow:0 10px 18px rgba(2,6,23,.18)">
        <svg id="popupIcon" width="26" height="26" viewBox="0 0 24 24" fill="none">
          <path d="M9.5 16.2 5.8 12.5l-1.3 1.3 5 5 10-10-1.3-1.3-8.7 8.7Z" fill="currentColor"/>
        </svg>
        <span id="iconRipple" class="absolute inset-0 rounded-full border border-white/60 opacity-0"></span>
      </div>
      <h4 id="popupTitle" class="text-xl font-extrabold text-center" style="color:var(--gold)">Hello, Admin 👋</h4>
      <p id="popupMsg" class="mt-1 text-sm text-center text-slate-600 dark:text-slate-400 typing"></p>
      <div class="mt-4 flex justify-center">
        <button id="popupOkBtn" class="btn !w-auto px-4 py-2 text-sm">OK</button>
      </div>
    </div>
  </div>

<script>
  const $ = (s, r=document)=>r.querySelector(s);

  // Elements
  const form      = $('#loginForm');
  const userEl    = $('#username');
  const pwEl      = $('#password');
  const toggle    = $('#togglePw');
  const eyeOn     = $('#eyeOn');
  const eyeOff    = $('#eyeOff');
  const alertBox  = $('#alert');
  const infoBox   = $('#info');
  const submitBtn = $('#submitBtn');
  const btnText   = $('#btnText');
  const capsNote  = $('#capsNote');
  const pwBar     = $('#pwBar');
  const pwLabel   = $('#pwLabel');
  /* ---------- Alerts helpers ---------- */
  const showError = (msg)=>{ alertBox.textContent = msg; alertBox.classList.remove('hidden'); };
  const hideError = ()=> alertBox.classList.add('hidden');
  const showInfo  = (msg)=>{ infoBox.textContent = msg; infoBox.classList.remove('hidden'); };
  const hideInfo  = ()=> infoBox.classList.add('hidden');

  /* ---------- Caps Lock chip ---------- */
  function caps(e){
    const on = e.getModifierState && e.getModifierState('CapsLock');
    if (capsNote) capsNote.classList.toggle('hidden', !on);
  }
  pwEl.addEventListener('keyup', caps);
  pwEl.addEventListener('keydown', caps);

  /* ---------- Password meter ---------- */
  pwEl.addEventListener('input', () => {
    const v = pwEl.value;
    let score = 0;
    if (v.length >= 6) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const widths = ['12%','38%','64%','88%','100%'];
    const labels = ['weak','fair','okay','good','strong'];
    if (pwBar) pwBar.style.width = widths[score];
    if (pwLabel) pwLabel.textContent = labels[score];
  });

  /* ---------- Show/Hide password ---------- */
  toggle.addEventListener('click', () => {
    const show = pwEl.type === 'password';
    pwEl.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', String(show));
    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    eyeOn.classList.toggle('hidden', show);
    eyeOff.classList.toggle('hidden', !show);
    pwEl.focus();
  });

  /* ---------- Popup (success & goodbye only, slow animation) ---------- */
  (() => {
    const backdrop  = $('#popupBackdrop');
    const root      = $('#popupRoot');
    const card      = $('#popupCard');
    const titleEl   = $('#popupTitle');
    const msgEl     = $('#popupMsg');
    const okBtn     = $('#popupOkBtn');
    const icon      = $('#popupIcon');
    const ripple    = $('#iconRipple');

    let autoTimer = null;
    let closeResolver = null;
    let typingTimer = null;

    const ICONS = {
      success: `<path d="M9.5 16.2 5.8 12.5l-1.3 1.3 5 5 10-10-1.3-1.3-8.7 8.7Z" fill="currentColor"/>`,
      goodbye: `<path d="M12 2a5 5 0 0 0-5 5v3H5a2 2 0 0 0-2 2v7h18v-7a2 2 0 0 0-2-2h-2V7a5 5 0 0 0-5-5Z" fill="currentColor"/>`
    };

    function setIcon(variant){ icon.innerHTML = ICONS[variant] || ICONS.success; }
    function pulseRipple(){ ripple.style.animation = 'none'; void ripple.offsetWidth; ripple.style.animation = 'ripple .6s ease-out'; }

    function typeMessage(text, speed=30){
      clearInterval(typingTimer);
      msgEl.classList.add('typing');
      msgEl.textContent = '';
      let i = 0;
      typingTimer = setInterval(()=>{
        msgEl.textContent += text.charAt(i++);
        if (i >= text.length) { clearInterval(typingTimer); msgEl.classList.remove('typing'); }
      }, speed);
    }

    function animateIn(variant, title, message){
      root.classList.remove('hidden'); backdrop.classList.remove('hidden');
      backdrop.style.animation = 'fadeBackdrop 3s both';
      card.style.animation     = 'popSpring 3s both';
      titleEl.style.animation  = 'slideUp 3s ease-out both';
      msgEl.style.animation    = 'slideUp 3s ease-out both';
      root.classList.remove('popup-success','popup-goodbye');
      root.classList.add(`popup-${variant}`);
      setIcon(variant);
      titleEl.textContent = title || 'Notice';
      pulseRipple();
      typeMessage(message || '');
      okBtn?.focus({ preventScroll:true });
    }

    function animateOut(){
      backdrop.style.animation = 'fadeBackdrop 2s reverse both';
      card.style.animation     = 'popSpring 2s reverse both';
      setTimeout(() => {
        root.classList.add('hidden'); backdrop.classList.add('hidden');
      }, 160);
    }

    window.showPopup = function({ title='Notice', message='', variant='success', autocloseMs=0, onClose=null } = {}){
      clearTimeout(autoTimer);
      animateIn(variant, title, message);
      if (onClose) closeResolver = onClose;
      if (autocloseMs > 0){ autoTimer = setTimeout(() => { window.hidePopup(); }, autocloseMs); }
    };

    window.hidePopup = function(){
      animateOut();
      if (typeof closeResolver === 'function'){ try { closeResolver(); } catch{} }
      closeResolver = null;
    };

    backdrop.addEventListener('click', () => window.hidePopup());
    okBtn.addEventListener('click', () => window.hidePopup());
    document.addEventListener('keydown', (e)=>{ if (e.key === 'Escape') window.hidePopup(); });
  })();

  /* ---------- Logout popup ---------- */
  (function handleLogout(){
    const q = new URLSearchParams(location.search);
    if (q.get('logout') === '1') {
      sessionStorage.removeItem('atiera_logged_in');
      showPopup({
        title: 'Goodbye, ADMIN 👋',
        message: 'Thank you ADMIN — See you next time!',
        variant: 'goodbye',
        autocloseMs: 4200
      });
    }
  })();

  /* ---------- Auth + lockout ---------- */
  const MAX_TRIES = 5, LOCK_MS = 60_000;
  const triesKey = 'atiera_login_tries';
  const lockKey  = 'atiera_login_lock';
  let   lockTimer = null;

  const num = key => Number(localStorage.getItem(key) || '0');
  const setNum = (key,val) => localStorage.setItem(key, String(val));

  function mmss(ms){
    const s = Math.max(0, Math.ceil(ms/1000));
    const m = Math.floor(s/60);
    const r = s % 60;
    return (m? `${m}:${String(r).padStart(2,'0')}` : `${r}s`);
  }

  function startLockCountdown(until){
    clearInterval(lockTimer);
    submitBtn.disabled = true;
    const tick = () => {
      const left = until - Date.now();
      if (left <= 0){
        clearInterval(lockTimer);
        localStorage.removeItem(lockKey);
        setNum(triesKey, 0);
        submitBtn.disabled = false;
        btnText.textContent = 'Sign In';
        hideError(); hideInfo();
        return;
      }
      btnText.textContent = `Locked ${mmss(left)}`;
      showError(`Too many attempts. Try again in ${mmss(left)}.`);
    };
    tick();
    lockTimer = setInterval(tick, 250);
  }

  function checkLock(){
    const until = Number(localStorage.getItem(lockKey) || '0');
    if (until > Date.now()) { startLockCountdown(until); return true; }
    return false;
  }

  function startLoading(){ submitBtn.disabled = true; btnText.textContent = 'Checking…'; }
  function stopLoading(ok=false){
    if (ok){ btnText.textContent = 'Success'; }
    else { btnText.textContent = 'Sign In'; submitBtn.disabled = false; }
  }

  function shakeCard(){
    const card = document.getElementById('card');
    card.style.animation = 'shakeX .35s ease-in-out';
    setTimeout(()=> card.style.animation = '', 360);
  }


  // Resume countdown if locked
  checkLock();
</script>
<script>
// Clear previous chat history on new login
localStorage.removeItem('chatHistory');
</script>
<script>
  console.clear();
  console.log(
    "%cSTOP!",
    "color: red; font-size: 40px; font-weight: bold;"
  );
  console.log(
    "%cThis console is intended for developers.\n" +
    "Do not paste or run code here unless you fully understand what it does.\n" +
    "Running unknown code may compromise your system or account.",
    "font-size: 16px; color: black;"
  );
</script>



<?php include APP_ROOT . '/resources/views/components/system-demo.php'; ?>
<script>
(function () {
  const widget = document.getElementById('a11yWidget');
  const toggle = document.getElementById('a11yToggle');
  if (!widget) return;

  const modals = ['#cookieModal', '#deviceVerificationModal', '#quickSignModal', '#qrSignModal', '#twoFAModal', '#popupRoot', '#system-demo']
    .map((selector) => document.querySelector(selector))
    .filter(Boolean);

  function isOpen(modal) {
    if (modal.id === 'system-demo') return modal.open;
    if (modal.id === 'deviceVerificationModal') return modal.classList.contains('active');
    return !modal.classList.contains('hidden');
  }

  function syncAccessibilityButton() {
    const modalOpen = modals.some(isOpen);
    document.body.classList.toggle('auth-modal-open', modalOpen);
    if (modalOpen && toggle) {
      widget.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    }
  }

  const observer = new MutationObserver(syncAccessibilityButton);
  modals.forEach((modal) => observer.observe(modal, { attributes: true, attributeFilter: ['class', 'open'] }));
  syncAccessibilityButton();
})();
</script>
</body>
</html>
