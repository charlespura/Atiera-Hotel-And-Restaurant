<!-- Cookie Notice Toggle -->
<div id="cookieToggle" class="fixed bottom-6 left-6 flex items-center z-[9999]">

<!-- Cookie Button (Fixed) -->
<button id="cookieBtn" class="cookie-btn">
  🍪
</button>

<style>
/* Cookie Button like your .btn */
.cookie-btn {
  width:3rem; /* adjust size to fit your layout */
  height:3rem;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:.6rem;
  background: linear-gradient(180deg, var(--blue-600,#0F4C81), var(--blue-800,#0A3A66));
  color:#fff;
  font-weight:800;
  border-radius:14px;
  padding:0.95rem 1rem;
  border:1px solid rgba(255,255,255,.06);
  transition:transform .08s ease, filter .15s ease, box-shadow .2s ease;
  box-shadow:0 8px 18px rgba(2,6,23,.18);
}

.cookie-btn:hover:not(:disabled){
  filter:saturate(1.08);
  box-shadow:0 12px 26px rgba(2,6,23,.26);
}

.cookie-btn:active:not(:disabled){
  transform:translateY(1px) scale(.99);
}

.cookie-btn:disabled{
  opacity:.7;
  cursor:not-allowed;
  filter:grayscale(.2);
}

/* Optional: Add a loading spinner if you want */
.cookie-btn.loading::after{
  content:"";
  width:18px;
  height:18px;
  border:3px solid rgba(255,255,255,.4);
  border-top-color:#fff;
  border-radius:50%;
  animation:spin .8s linear infinite;
}

@keyframes spin{
  to{ transform:rotate(360deg); }
}
</style>



  <!-- Sliding Label -->
  <span id="cookieLabel"
        class="opacity-0 max-w-0 overflow-hidden whitespace-nowrap
               bg-[#0A2A66] text-white dark:bg-gray-800 text-sm rounded-full
               px-0 py-2 ml-3 shadow-lg
               transition-all duration-700 ease-in-out">
    Cookies notice
  </span>
</div>

<!-- Cookie Modal -->
<div id="cookieModal"
     class="fixed inset-0 hidden items-center justify-center z-[10000] p-4 transition-colors duration-300">
  <div id="cookieModalBox"
       class="rounded-2xl shadow-2xl max-w-md w-full p-6 mx-auto
              transform scale-95 opacity-0 transition-all duration-300 ease-out sm:mx-4">
    <h2 id="cookieModalTitle" class="text-lg font-semibold mb-3 text-center sm:text-left">
      Cookies must be enabled
    </h2>

    <p id="cookieModalText" class="text-sm leading-relaxed">
      Cookies must be enabled in your browser.<br><br>
      This system uses essential cookies to support secure authentication
      and maintain your login session. Optional cookies may be used to
      remember your username for convenience.<br><br>
      By logging in, you agree to the use of essential cookies.
    </p>

    <div class="mt-6 flex justify-center sm:justify-end">
      <button id="cookieModalBtn" onclick="closeCookieModal()"
              class="px-5 py-2 rounded-lg transition-all duration-300">
        Got it
      </button>
    </div>
  </div>
</div>

<script>
const cookieBtn = document.getElementById('cookieBtn');
const cookieLabel = document.getElementById('cookieLabel');
const cookieModal = document.getElementById('cookieModal');
const cookieModalBox = document.getElementById('cookieModalBox');
const cookieModalTitle = document.getElementById('cookieModalTitle');
const cookieModalText = document.getElementById('cookieModalText');
const cookieModalBtn = document.getElementById('cookieModalBtn');

// Function to apply current theme colors
function applyCookieModalTheme() {
  if (document.documentElement.classList.contains('dark')) {
    cookieModal.style.backgroundColor = 'rgba(0,0,0,0.6)';
    cookieModalBox.style.backgroundColor = '#111827'; // Tailwind gray-900
    cookieModalTitle.style.color = '#60A5FA'; // Tailwind blue-400
    cookieModalText.style.color = '#D1D5DB'; // Tailwind gray-300
    cookieModalBtn.style.backgroundColor = '#2563EB'; // blue-600
    cookieModalBtn.style.color = '#fff';
    cookieModalBtn.onmouseover = () => cookieModalBtn.style.backgroundColor = '#1D4ED8';
    cookieModalBtn.onmouseout = () => cookieModalBtn.style.backgroundColor = '#2563EB';
  } else {
    cookieModal.style.backgroundColor = 'rgba(0,0,0,0.5)';
    cookieModalBox.style.backgroundColor = '#ffffff';
    cookieModalTitle.style.color = '#0A2A66';
    cookieModalText.style.color = '#4B5563'; // gray-600
    cookieModalBtn.style.backgroundColor = '#0F4C81';
    cookieModalBtn.style.color = '#fff';
    cookieModalBtn.onmouseover = () => cookieModalBtn.style.backgroundColor = '#0A3A66';
    cookieModalBtn.onmouseout = () => cookieModalBtn.style.backgroundColor = '#0F4C81';
  }
}

// Slide label on hover (desktop)
cookieBtn.addEventListener('mouseenter', () => {
  cookieLabel.classList.add('max-w-[220px]', 'px-5', 'opacity-100');
});
cookieBtn.addEventListener('mouseleave', () => {
  cookieLabel.classList.remove('max-w-[220px]', 'px-5', 'opacity-100');
});

// Toggle label on click (mobile)
cookieBtn.addEventListener('click', () => {
  cookieLabel.classList.toggle('max-w-[220px]');
  cookieLabel.classList.toggle('px-5');
  cookieLabel.classList.toggle('opacity-100');

  openCookieModal();
});

function openCookieModal() {
  applyCookieModalTheme();
  cookieModal.classList.remove("hidden");
  cookieModal.classList.add("flex");

  setTimeout(() => {
    cookieModalBox.classList.remove("scale-95", "opacity-0");
    cookieModalBox.classList.add("scale-100", "opacity-100");
  }, 50);
}

function closeCookieModal() {
  cookieModalBox.classList.remove("scale-100", "opacity-100");
  cookieModalBox.classList.add("scale-95", "opacity-0");

  setTimeout(() => {
    cookieModal.classList.add("hidden");
    cookieModal.classList.remove("flex");
  }, 200);
}

// Update modal theme when dark mode changes
new MutationObserver(() => applyCookieModalTheme())
  .observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });

// Apply dark mode initially if set
applyCookieModalTheme();
</script>
