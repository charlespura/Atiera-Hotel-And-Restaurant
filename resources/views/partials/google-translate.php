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
    <svg id="translateArrow" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 ml-1 transition-transform duration-200 transform" fill="none" viewBox="0 0 24 24" stroke="currentColor">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
    </svg>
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

<style>
/* Dropdown animation */
.opacity-0 { opacity: 0; }
.opacity-100 { opacity: 1; }
.translate-y-[-10px] { transform: translateY(-10px); }
.translate-y-0 { transform: translateY(0); }
.pointer-events-none { pointer-events: none; }
.pointer-events-auto { pointer-events: auto; }
#translatePopup { transition: opacity 0.2s ease, transform 0.2s ease; }

/* Arrow rotation */
.rotate-180 { transform: rotate(180deg); }
.notranslate, .notranslate * { translate: no !important; }

/* Responsive */
@media (max-width: 640px) {
  #translatePopup { width: 95vw !important; right: 2.5vw; }
}
</style>

<script>
(function() { // IIFE to scope everything locally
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

  const langList = document.getElementById('langList');
  const btn = document.getElementById('translateBtn');
  const menu = document.getElementById('translatePopup');
  const arrow = document.getElementById('translateArrow');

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

  // Dropdown toggle with arrow rotation
  btn.addEventListener('click', (e) => {
    e.stopPropagation();
    const isOpen = !menu.classList.contains('opacity-0');

    if (isOpen) {
      menu.classList.add('opacity-0', 'translate-y-[-10px]', 'pointer-events-none');
      arrow.classList.remove('rotate-180');
    } else {
      menu.classList.remove('opacity-0', 'translate-y-[-10px]', 'pointer-events-none');
      arrow.classList.add('rotate-180');
    }
  });

  // Click outside closes dropdown
  document.addEventListener('click', (e) => {
    if (!btn.contains(e.target) && !menu.contains(e.target)) {
      menu.classList.add('opacity-0', 'translate-y-[-10px]', 'pointer-events-none');
      arrow.classList.remove('rotate-180');
    }
  });

  // Click language
  langList.addEventListener('click', (e) => {
    const lang = e.target.closest('[data-lang]')?.dataset.lang;
    if (!lang) return;
    setLanguage(lang);
  });

  function setLanguage(langCode) {
    const select = document.querySelector('.goog-te-combo');
    if (!select) return;
    select.value = langCode;
    select.dispatchEvent(new Event('change'));
    localStorage.setItem('selectedLanguage', langCode);
    renderLangList(langCode);

    menu.classList.add('opacity-0', 'translate-y-[-10px]', 'pointer-events-none');
    arrow.classList.remove('rotate-180');
  }

  // Google Translate init
  window.googleTranslateElementInit = function() {
    new google.translate.TranslateElement({ pageLanguage: 'en', autoDisplay: false }, 'google_translate_element');
    const savedLang = localStorage.getItem('selectedLanguage');
    if (savedLang && savedLang !== 'en') setLanguage(savedLang);
  }
})();
</script>

<script src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>
