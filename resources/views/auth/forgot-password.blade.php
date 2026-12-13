
<!DOCTYPE html>
<html lang="en" class="scroll-smooth {{ $theme === 'dark' ? 'dark' : '' }}">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>ATIERA — Password Recovery</title>
<link rel="icon" href="/picture/logo2.png">

<style>
  :root{
    --blue-600:#1b2f73; --blue-700:#15265e; --blue-800:#0f1c49; --blue-a:#2342a6;
    --gold:#d4af37; --ink:#0f172a; --muted:#64748b;
    --ring:0 0 0 3px rgba(35,66,166,.28);
    --card-bg: rgba(255,255,255,.95); --card-border: rgba(226,232,240,.9);
    --wm-opa-light:.35; --wm-opa-dark:.55;
  }
  @media (prefers-color-scheme: dark){ :root{ --ink:#e5e7eb; --muted:#9ca3af; } }

  body{
    min-height:100svh; margin:0; color:var(--ink);
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(255,255,255,.18) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.08) 0, transparent 40%),
      linear-gradient(140deg, rgba(15,28,73,1) 50%, rgba(255,255,255,1) 50%);
  }
  html.dark body{
    background:
      radial-gradient(70% 60% at 8% 10%, rgba(212,175,55,.08) 0, transparent 60%),
      radial-gradient(40% 40% at 100% 0%, rgba(212,175,55,.12) 0, transparent 40%),
      linear-gradient(140deg, rgba(7,12,38,1) 50%, rgba(11,21,56,1) 50%);
    color:#e5e7eb;
  }

  .bg-watermark{ position:fixed; inset:0; z-index:-1; display:grid; place-items:center; pointer-events:none; }
  .bg-watermark img{
    width:min(820px,70vw); max-height:68vh; object-fit:contain; opacity:var(--wm-opa-light);
    filter: drop-shadow(0 0 26px rgba(255,255,255,.40)) drop-shadow(0 14px 34px rgba(0,0,0,.25));
    transition:opacity .25s ease, filter .25s ease, transform .6s ease;
  }
  html.dark .bg-watermark img{
    opacity:var(--wm-opa-dark);
    filter: drop-shadow(0 0 34px rgba(255,255,255,.55)) drop-shadow(0 16px 40px rgba(0,0,0,.30));
  }

  .card{
    background:var(--card-bg); -webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);
    border:1px solid var(--card-border); border-radius:18px; box-shadow:0 16px 48px rgba(2,6,23,.18);
  }
  html.dark .card{ background:rgba(17,24,39,.92); border-color:rgba(71,85,105,.55); box-shadow:0 16px 48px rgba(0,0,0,.5); }

  /* Fix autofill colors in dark mode */
  html.dark input:-webkit-autofill,
  html.dark input:-webkit-autofill:hover,
  html.dark input:-webkit-autofill:focus,
  html.dark input:-webkit-autofill:active {
    -webkit-box-shadow: 0 0 0 1000px #0b1220 inset !important;
    -webkit-text-fill-color: #e5e7eb !important;
    caret-color: #e5e7eb;
    transition: background-color 9999s ease-in-out 0s;
  }

  .btn{
    width:100%; display:inline-flex; align-items:center; justify-content:center; gap:.6rem;
    background:linear-gradient(180deg, var(--blue-600), var(--blue-800));
    color:#fff; font-weight:800; border-radius:14px; padding:.95rem 1rem; border:1px solid rgba(255,255,255,.06);
    transition:transform .08s ease, filter .15s ease, box-shadow .2s ease; box-shadow:0 8px 18px rgba(2,6,23,.18);
  }
  .btn:hover{ filter:saturate(1.08); box-shadow:0 12px 26px rgba(2,6,23,.26); }
  .btn:active{ transform:translateY(1px) scale(.99); }

  /* Input styling for dark mode */
  html.dark input[type="text"],
  html.dark input[type="email"],
  html.dark input[type="password"] {
    background: #0b1220;
    border-color: #243041;
    color: #e5e7eb;
  }

  html.dark input[type="text"]:focus,
  html.dark input[type="email"]:focus,
  html.dark input[type="password"]:focus {
    border-color: var(--blue-a);
    box-shadow: var(--ring);
    background: #0b1220;
  }

  html.dark input::placeholder {
    color: #94a3b8;
  }
</style>
@include('partials.legacy-assets')
</head>

<body class="grid md:grid-cols-2 gap-0 place-items-center p-6 md:p-10">

<!-- Watermark -->
<div class="bg-watermark" aria-hidden="true">
    <img src="/picture/logo.png" alt="ATIERA watermark" id="wm">
</div>

<!-- Left panel -->
<section class="hidden md:flex w-full h-full items-center justify-center">
    <div class="max-w-lg text-white px-6">
      <img src="/picture/logo.png" alt="ATIERA" class="w-56 mb-6 drop-shadow-xl select-none" draggable="false">
      <h1 class="text-4xl font-extrabold leading-tight tracking-tight">
        ATIERA <span style="color:var(--gold)">HOTEL & RESTAURANT</span> HR3 <br>
      </h1>
      <p class="mt-4 text-white/90 text-lg">Secure • Fast • Intuitive</p>
    </div>
</section>

<!-- Right panel - Main UI -->
<main class="w-full max-w-md mx-auto">
<div class="card p-6 sm:p-8">

  <!-- Add Dark Mode Toggle Button -->
  <div class="flex items-center justify-between mb-4">
    <h3 class="text-xl font-bold text-slate-600 dark:text-slate-400 mb-0">Password Recovery</h3>
    <button type="button" id="modeBtn" data-theme-toggle class="ui-button ui-button-secondary" aria-pressed="false" title="Toggle dark mode"><span data-theme-label>Dark mode</span></button>
  </div>

  @if ($message)
    <div class="{{ $messageType === 'success'
                  ? 'bg-green-100 dark:bg-green-900/30 border-green-300 dark:border-green-700 text-green-700 dark:text-green-300'
                  : 'bg-red-100 dark:bg-red-900/30 border-red-300 dark:border-red-700 text-red-700 dark:text-red-300' }}
                p-3 rounded mb-4 border">
      {{ $message }}
    </div>
  @endif

  @if ($showResetForm)
    <!-- SIMPLIFIED Reset Form -->
    <form method="POST" id="resetForm">
      <input type="hidden" name="oobCode" value="{{ $resetToken }}">

      <div class="mb-8">
        <div class="flex items-center justify-between mb-4">
          <label for="password" class="block text-gray-900 dark:text-gray-300 font-semibold">
            New Password <span class="text-red-500 ml-1">*</span>
          </label>
        </div>

        <!-- New Password -->
        <div class="relative mb-4">
          <div class="relative">
            <input type="password" id="password" name="new_password" autocomplete="new-password" aria-describedby="reset-password-requirements" required
              class="ui-input w-full px-4 py-3 border border-gray-300 dark:border-gray-600 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all duration-200 text-black dark:text-white dark:bg-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400"
              placeholder="Enter new password (min 8 characters)">
          </div>
        </div>

        <!-- Confirm Password -->
        <label for="confirm_password" class="block text-gray-900 dark:text-gray-300 font-semibold mb-2">Confirm Password <span class="text-red-500 ml-1">*</span></label>
        <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required
          class="ui-input w-full border border-gray-300 dark:border-gray-600 p-3 rounded-xl mb-4 focus:ring-2 focus:ring-blue-500 text-black dark:text-white dark:bg-gray-900 placeholder:text-gray-500 dark:placeholder:text-gray-400"
          placeholder="Re-enter password">

        <div id="reset-password-requirements" class="ui-form-tip rounded-xl border p-4 mt-4">
          <p class="font-semibold text-black dark:text-white mb-2 flex items-center gap-2">
            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-blue-600 dark:text-blue-400" viewBox="0 0 20 20" fill="currentColor">
              <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
            </svg>
            Password Requirements
          </p>
          <ul class="text-sm text-black dark:text-gray-300 list-disc pl-5">
            <li>Minimum 8 characters</li>
            <li>Include uppercase and lowercase letters</li>
            <li>Include at least one number</li>
          </ul>
        </div>
      </div>

      <button type="submit" name="reset_password" class="ui-button ui-button-primary w-full mt-4">Reset Password</button>
    </form>

    <a href="/shared/user/forgot-password.php" class="block text-center mt-4 py-3 text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 font-medium">
      Request New Link
    </a>

  @elseif ($showRequestForm)
    <!-- Request Reset Link Form -->
    <form method="POST" class="space-y-6">
      <div class="mb-4">
        <p class="text-gray-600 dark:text-gray-400 mb-4">Enter your email address and we'll send you a password reset link.</p>

        <label for="email" class="block text-gray-900 dark:text-gray-300 font-semibold mb-2">Email address</label>
        <div class="ui-field ui-field-has-icon relative">
                <div class="ui-field-icon" aria-hidden="true">
                  <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"></rect><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path></svg>
          </div>
          <input id="email" name="email" type="email" autocomplete="email" aria-describedby="recovery-email-help"
            class="ui-input w-full pl-10 pr-4 py-3
                  border border-gray-300 dark:border-gray-600
                  rounded-xl
                  focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                  transition-all duration-200
                  text-black dark:text-white
                  bg-white dark:bg-gray-900
                  placeholder-gray-500 dark:placeholder-gray-400"
            placeholder="Enter your registered email"
            required>
        </div>

        <p id="recovery-email-help" class="text-xs text-gray-500 dark:text-gray-400 mt-2">
          Check your spam folder if you don't see the email
        </p>
      </div>

      <button type="submit" name="send_reset" class="ui-button ui-button-primary w-full">Send Reset Link</button>
    </form>
  @endif

  <p class="text-xs text-center text-slate-500 dark:text-slate-400 mt-8">
    © {{ date('Y') }} ATIERA BSIT 4101 CLUSTER 1
  </p>

  <div class="mt-6 pt-6 border-t border-gray-200 dark:border-gray-700">
    <a href="/index.php" class="block w-full text-center py-3 text-blue-600 dark:text-blue-400 hover:text-blue-800 dark:hover:text-blue-300 font-medium">
      ← Back to Login
    </a>
  </div>
</div>
</main>

<!-- SIMPLE JavaScript for password match only and theme sync -->
<script>
// Password match validation
const passwordInput = document.getElementById("password");
const confirmInput = document.getElementById("confirm_password");

if (passwordInput && confirmInput) {
    confirmInput.addEventListener("input", function() {
        if (passwordInput.value !== confirmInput.value) {
            confirmInput.setCustomValidity("Passwords do not match");
            confirmInput.setAttribute('aria-invalid', 'true');
        } else {
            confirmInput.setCustomValidity("");
            confirmInput.removeAttribute('aria-invalid');
        }
    });

    passwordInput.addEventListener("input", function() {
        confirmInput.setCustomValidity("");
        confirmInput.removeAttribute('aria-invalid');
    });
}

// Theme controls are managed by assets/js/theme.js.

// Security warning
console.clear();
console.log(
    "%cSTOP!",
    "color: #d4af37; font-size: 40px; font-weight: bold;"
);
console.log(
    "%cThis console is intended for developers.\n" +
    "Do not paste or run code here unless you fully understand what it does.\n" +
    "Running unknown code may compromise your system or account.",
    "font-size: 14px; color: #666;"
);
</script>

</body>
</html>
