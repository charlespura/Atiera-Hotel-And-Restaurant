<div class="account-theme-setting account-translate-setting flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2 sm:py-2.5 text-xs sm:text-sm text-gray-700 hover:bg-indigo-50 hover:text-indigo-600 transition-colors group">
  <div class="w-6 h-6 sm:w-8 sm:h-8 bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-indigo-100 flex-shrink-0" aria-hidden="true">🌐</div>
  <span class="font-medium min-w-0 flex-1">Translate</span>
  <div id="translateWrapper" class="account-theme-picker notranslate">
    <button id="translateBtn" type="button" class="account-theme-trigger" aria-haspopup="listbox"
            aria-controls="translatePopup" aria-expanded="false" aria-label="Translate language: English">
      <span id="translateCurrent">English</span>
      <svg id="translateArrow" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
      </svg>
    </button>
    <div id="translatePopup" class="account-theme-options account-translate-options notranslate" role="listbox" aria-label="Select language" hidden>
      <div id="langList" class="account-translate-list"></div>
    </div>
  </div>
</div>

<!-- Hidden Google Translate -->
<div id="google_translate_element" style="display:none;"></div>

<style>
.account-translate-options { width: min(224px, calc(100vw - 32px)); max-height: min(360px, calc(100dvh - 140px)); overflow-y: auto; overscroll-behavior: contain; scrollbar-width: thin; }
.account-translate-list { display: flex; flex-direction: column; gap: 2px; }
.account-theme-option.account-translate-option { justify-content: flex-start; gap: 10px; }
.account-theme-option.account-translate-option .account-theme-check { margin-left: auto; }
.account-translate-flag { width: 22px; flex: 0 0 22px; font-size: 16px; text-align: center; }
.account-translate-name { flex: 1; }
.account-translate-options[hidden] { display: none; }
.notranslate, .notranslate * { translate: no !important; }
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
  const wrapper = document.getElementById('translateWrapper');
  const btn = document.getElementById('translateBtn');
  const menu = document.getElementById('translatePopup');
  const currentLabel = document.getElementById('translateCurrent');

  // Private windows and blocked site data can make localStorage throw; the picker then just starts in English.
  function savedLanguage() {
    try { return localStorage.getItem('selectedLanguage'); } catch (error) { return null; }
  }

  function activeLanguage() {
    const saved = savedLanguage() || 'en';
    return languages[saved] ? saved : 'en';
  }

  function renderLangList(active = activeLanguage()) {
    langList.innerHTML = '';
    for (const code in languages) {
      const lang = languages[code];
      const option = document.createElement('button');
      option.type = 'button';
      option.setAttribute('role', 'option');
      option.setAttribute('aria-selected', String(active === code));
      option.tabIndex = -1;
      option.dataset.lang = code;
      option.className = 'account-theme-option account-translate-option';
      const flag = document.createElement('span');
      flag.className = 'account-translate-flag';
      flag.setAttribute('aria-hidden', 'true');
      flag.textContent = lang.flag;
      const name = document.createElement('span');
      name.className = 'account-translate-name';
      name.textContent = lang.name;
      const check = document.createElement('span');
      check.className = 'account-theme-check';
      check.setAttribute('aria-hidden', 'true');
      check.textContent = '✓';
      option.append(flag, name, check);
      langList.appendChild(option);
    }
    const language = languages[active] || languages.en;
    currentLabel.textContent = language.name;
    btn.setAttribute('aria-label', 'Translate language: ' + language.name);
  }
  renderLangList();

  function setOpen(open, focusActive = false) {
    menu.hidden = !open;
    btn.setAttribute('aria-expanded', String(open));
    if (open && focusActive) {
      const selected = langList.querySelector('[aria-selected="true"]') || langList.querySelector('[data-lang]');
      if (selected) selected.focus();
    }
  }

  btn.addEventListener('click', () => setOpen(menu.hidden, true));

  document.addEventListener('click', (event) => {
    if (!wrapper.contains(event.target)) setOpen(false);
  });

  document.addEventListener('focusin', (event) => {
    if (!wrapper.contains(event.target)) setOpen(false);
  });

  langList.addEventListener('click', (event) => {
    const option = event.target.closest('[data-lang]');
    if (option) setLanguage(option.dataset.lang, true);
  });

  document.addEventListener('keydown', (event) => {
    const target = event.target;
    if (target === btn && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
      event.preventDefault();
      setOpen(true, true);
      return;
    }
    const option = target.closest && target.closest('#langList [data-lang]');
    if (!option) return;
    const options = Array.from(langList.querySelectorAll('[data-lang]'));
    const index = options.indexOf(option);
    let next = index;
    if (event.key === 'ArrowDown') next = (index + 1) % options.length;
    else if (event.key === 'ArrowUp') next = (index - 1 + options.length) % options.length;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = options.length - 1;
    else if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault();
      option.click();
      return;
    } else if (event.key === 'Escape') {
      event.preventDefault();
      event.stopImmediatePropagation();
      setOpen(false);
      btn.focus();
      return;
    } else {
      return;
    }
    event.preventDefault();
    options[next].focus();
  });

  function setLanguage(langCode, restoreFocus = false) {
    if (!languages[langCode]) return;
    try { localStorage.setItem('selectedLanguage', langCode); } catch (error) { /* the choice lasts for this page only */ }
    renderLangList(langCode);
    setOpen(false);
    if (restoreFocus) btn.focus();
    const select = document.querySelector('.goog-te-combo');
    if (!select) return;
    select.value = langCode;
    select.dispatchEvent(new Event('change'));
  }

  // Google Translate init
  window.googleTranslateElementInit = function() {
    new google.translate.TranslateElement({ pageLanguage: 'en', autoDisplay: false }, 'google_translate_element');
    const savedLang = savedLanguage();
    if (savedLang && savedLang !== 'en') setLanguage(savedLang);
  }
})();
</script>

<script src="//translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>
