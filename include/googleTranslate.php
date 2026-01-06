<!-- Translate Wrapper -->
<div id="translateWrapper" class="relative notranslate">

  <!-- Translate Button -->
  <div
    id="translateBtn"
    class="px-4 py-2 text-sm text-gray-700 dark:text-gray-200
           hover:bg-gray-100 dark:hover:bg-gray-700
           cursor-pointer flex items-center gap-2 select-none rounded-md
           transition-colors"
  >
    🌐 <span>Translate</span>
  </div>

  <!-- Translate Popup -->
  <div
    id="translatePopup"
    class="notranslate absolute right-0 top-full mt-2 w-56 sm:w-full
           bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700
           shadow-xl rounded-xl p-3 flex flex-col space-y-1 z-50
           opacity-0 translate-y-[-10px] pointer-events-none
           origin-top transition-all duration-200 ease-out"
    onclick="event.stopPropagation()"
  >
    <h2 class="text-sm font-semibold text-center text-gray-800 dark:text-gray-200 select-none mb-2">
      Select Language
    </h2>

    <div id="langList" class="flex flex-col space-y-1 select-none"></div>
  </div>
</div>

<!-- Hidden Google Translate -->
<div id="google_translate_element" style="display:none;"></div>

<script>
const languages = {
  "en": { name: "English", flag: "🇺🇸" },
  "tl": { name: "Filipino", flag: "🇵🇭" },
  "es": { name: "Español", flag: "🇪🇸" },
  "fr": { name: "Français", flag: "🇫🇷" },
  "de": { name: "Deutsch", flag: "🇩🇪" },
  "it": { name: "Italiano", flag: "🇮🇹" },
  "zh-CN": { name: "中文", flag: "🇨🇳" },
  "ja": { name: "日本語", flag: "🇯🇵" },
  "ko": { name: "한국어", flag: "🇰🇷" },
  "ar": { name: "العربية", flag: "🇸🇦" },
  "ru": { name: "Русский", flag: "🇷🇺" }
};

// Google Translate Init
function googleTranslateElementInit() {
  new google.translate.TranslateElement(
    { pageLanguage: 'en', autoDisplay: false },
    'google_translate_element'
  );

  const savedLang = localStorage.getItem('selectedLanguage');
  if (savedLang && savedLang !== 'en') setLanguage(savedLang);
}

// Build Language List
const langList = document.getElementById('langList');
function renderLangList(active = localStorage.getItem('selectedLanguage') || 'en') {
  langList.innerHTML = '';
  for (const code in languages) {
    const lang = languages[code];
    const div = document.createElement('div');
    div.innerHTML = `${lang.flag} <span>${lang.name}</span>`;
    div.dataset.lang = code;
    div.className = `
      cursor-pointer px-3 py-2 rounded-lg text-sm flex items-center gap-2
      hover:bg-gray-200 dark:hover:bg-gray-700 transition
      ${active === code ? 'bg-blue-500 text-white dark:bg-blue-600' : 'text-gray-800 dark:text-gray-200'}
    `;
    langList.appendChild(div);
  }
}
renderLangList();

// ------------------ Reusable Dropdown Function ------------------
function setupDropdown(buttonId, menuId, arrowId = null) {
  const btn = document.getElementById(buttonId);
  const menu = document.getElementById(menuId);
  const arrow = arrowId ? document.getElementById(arrowId) : null;

  if (!btn || !menu) return;

  btn.addEventListener("click", (e) => {
    e.stopPropagation();
    menu.classList.toggle("hidden");
    menu.classList.toggle("opacity-0");
    menu.classList.toggle("translate-y-[-10px]");
    menu.classList.toggle("pointer-events-none");

    if (arrow) arrow.classList.toggle("rotate-180");
  });

  document.addEventListener("click", (e) => {
    if (!btn.contains(e.target) && !menu.contains(e.target)) {
      menu.classList.add("hidden", "opacity-0", "translate-y-[-10px]", "pointer-events-none");
      if (arrow) arrow.classList.remove("rotate-180");
    }
  });
}

// Initialize translate dropdown
setupDropdown("translateBtn", "translatePopup");

// Click language
langList.addEventListener('click', (e) => {
  const lang = e.target.closest('[data-lang]')?.dataset.lang;
  if (!lang) return;
  setLanguage(lang);
});

// Change language without reload
function setLanguage(langCode) {
  const select = document.querySelector('.goog-te-combo');
  if (!select) return;

  select.value = langCode;
  select.dispatchEvent(new Event('change'));
  localStorage.setItem('selectedLanguage', langCode);

  renderLangList(langCode); // Update active highlight
  document.getElementById("translatePopup").classList.add("opacity-0", "translate-y-[-10px]", "pointer-events-none");
}
</script>

<script src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>

<style>
/* Dropdown animation */
.opacity-0 { opacity: 0; }
.translate-y-[-10px] { transform: translateY(-10px); }
.pointer-events-none { pointer-events: none; }
.notranslate, .notranslate * { translate: no !important; }

/* Responsive */
@media (max-width: 640px) {
  #translatePopup { width: 95vw !important; right: 2.5vw; }
}
</style>
