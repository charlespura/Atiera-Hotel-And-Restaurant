<?php
/**
 * Floating accessibility controls.
 *
 * Include this once near the top of <body>.
 */
?>
<style>
  :root {
    --a11y-font-scale: 1;
    --a11y-letter-spacing: 0px;
    --a11y-line-height: normal;
    --a11y-font-weight: inherit;
  }

  html.a11y-ready body {
    font-size: calc(100% * var(--a11y-font-scale));
    letter-spacing: var(--a11y-letter-spacing);
    line-height: var(--a11y-line-height);
    font-weight: var(--a11y-font-weight);
  }

  html.a11y-dyslexia body,
  html.a11y-dyslexia input,
  html.a11y-dyslexia button,
  html.a11y-dyslexia select,
  html.a11y-dyslexia textarea {
    font-family: "Trebuchet MS", Verdana, Arial, sans-serif !important;
  }

  html.a11y-highlight-titles h1,
  html.a11y-highlight-titles h2,
  html.a11y-highlight-titles h3,
  html.a11y-highlight-titles h4,
  html.a11y-highlight-titles h5,
  html.a11y-highlight-titles h6 {
    outline: 3px solid #facc15 !important;
    outline-offset: 3px !important;
    background: rgba(250, 204, 21, .18) !important;
  }

  html.a11y-highlight-links a {
    outline: 3px solid #22c55e !important;
    outline-offset: 2px !important;
    background: rgba(34, 197, 94, .16) !important;
    text-decoration: underline !important;
    text-decoration-thickness: 2px !important;
  }

  html.a11y-stop-animations *,
  html.a11y-stop-animations *::before,
  html.a11y-stop-animations *::after {
    animation: none !important;
    transition: none !important;
    scroll-behavior: auto !important;
  }

  html.a11y-big-cursor,
  html.a11y-big-cursor * {
    cursor: zoom-in !important;
  }

  html.a11y-contrast-dark body {
    background: #000 !important;
    color: #fff !important;
  }

  html.a11y-contrast-dark .card,
  html.a11y-contrast-dark input,
  html.a11y-contrast-dark textarea,
  html.a11y-contrast-dark select,
  html.a11y-contrast-dark .modal-content {
    background: #050505 !important;
    color: #fff !important;
    border-color: #fff !important;
  }

  html.a11y-contrast-light body {
    background: #fff !important;
    color: #000 !important;
  }

  html.a11y-contrast-light .card,
  html.a11y-contrast-light input,
  html.a11y-contrast-light textarea,
  html.a11y-contrast-light select,
  html.a11y-contrast-light .modal-content {
    background: #fff !important;
    color: #000 !important;
    border-color: #000 !important;
  }

  html.a11y-contrast-high body {
    background: #000 !important;
    color: #ff0 !important;
  }

  html.a11y-contrast-high a,
  html.a11y-contrast-high button {
    color: #ff0 !important;
  }

  html.a11y-monochrome {
    filter: grayscale(1) !important;
  }

  html.a11y-saturation-high {
    filter: saturate(1.8) !important;
  }

  html.a11y-saturation-low {
    filter: saturate(.45) !important;
  }

  .a11y-widget {
    position: fixed;
    right: 18px;
    top: 18px;
    z-index: 2147483000;
    font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    color: #111827;
  }

  .a11y-toggle {
    width: 58px;
    height: 58px;
    border: 0;
    border-radius: 999px;
    display: grid;
    place-items: center;
    background: #1b2f73;
    color: #fff;
    box-shadow: 0 14px 35px rgba(2, 6, 23, .32);
    cursor: pointer;
  }

  .a11y-toggle:focus-visible,
  .a11y-panel button:focus-visible,
  .a11y-panel select:focus-visible {
    outline: 3px solid #facc15;
    outline-offset: 3px;
  }

  .a11y-panel {
    position: absolute;
    right: 0;
    top: 72px;
    width: min(380px, calc(100vw - 28px));
    max-height: min(680px, calc(100vh - 110px));
    overflow: auto;
    background: #fff;
    border: 1px solid #d1d5db;
    border-radius: 16px;
    box-shadow: 0 24px 70px rgba(15, 23, 42, .28);
    transform: translateY(-8px);
    opacity: 0;
    pointer-events: none;
    transition: opacity .18s ease, transform .18s ease;
  }

  .a11y-widget.is-open .a11y-panel {
    transform: translateY(0);
    opacity: 1;
    pointer-events: auto;
  }

  .a11y-header {
    position: sticky;
    top: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px;
    background: #1b2f73;
    color: #fff;
    border-radius: 16px 16px 0 0;
  }

  .a11y-title {
    margin: 0;
    font-size: 18px;
    font-weight: 800;
  }

  .a11y-close {
    width: 36px;
    height: 36px;
    border: 1px solid rgba(255, 255, 255, .32);
    border-radius: 10px;
    background: rgba(255, 255, 255, .12);
    color: #fff;
    cursor: pointer;
  }

  .a11y-content {
    padding: 14px;
  }

  .a11y-group {
    margin-bottom: 16px;
  }

  .a11y-group-title {
    margin: 0 0 8px;
    font-size: 13px;
    font-weight: 800;
    color: #4b5563;
    text-transform: uppercase;
    letter-spacing: .04em;
  }

  .a11y-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
  }

  .a11y-control,
  .a11y-step,
  .a11y-select,
  .a11y-reset {
    min-height: 46px;
    border: 1px solid #d1d5db;
    border-radius: 10px;
    background: #f9fafb;
    color: #111827;
    font-size: 13px;
    font-weight: 700;
  }

  .a11y-control,
  .a11y-step,
  .a11y-reset {
    cursor: pointer;
  }

  .a11y-control[aria-pressed="true"] {
    border-color: #1b2f73;
    background: #dbeafe;
    color: #15265e;
    box-shadow: inset 0 0 0 1px #1b2f73;
  }

  .a11y-step-row {
    display: grid;
    grid-template-columns: 46px 1fr 46px;
    gap: 8px;
  }

  .a11y-step-value {
    min-height: 46px;
    display: grid;
    place-items: center;
    border: 1px solid #d1d5db;
    border-radius: 10px;
    background: #fff;
    font-size: 13px;
    font-weight: 800;
  }

  .a11y-select {
    width: 100%;
    padding: 0 12px;
  }

  .a11y-reset {
    width: 100%;
    background: #111827;
    color: #fff;
  }

  .a11y-reading-guide {
    position: fixed;
    left: 0;
    right: 0;
    top: 50%;
    z-index: 2147482999;
    height: 12px;
    background: rgba(250, 204, 21, .85);
    border-block: 2px solid rgba(17, 24, 39, .75);
    pointer-events: none;
    display: none;
  }

  html.a11y-reading-guide-on .a11y-reading-guide {
    display: block;
  }

  @media (max-width: 640px) {
    .a11y-widget {
      right: 12px;
      top: 12px;
    }

    .a11y-toggle {
      width: 54px;
      height: 54px;
    }
  }
</style>

<div class="a11y-reading-guide" id="a11yReadingGuide" aria-hidden="true"></div>

<div class="a11y-widget" id="a11yWidget">
  <button class="a11y-toggle" id="a11yToggle" type="button" aria-label="Open accessibility menu" aria-expanded="false">
    <svg width="28" height="28" viewBox="0 0 24 24" aria-hidden="true" fill="none">
      <circle cx="12" cy="5" r="2.4" fill="currentColor"></circle>
      <path d="M4 9.25h16v2H14.5V21h-2V16.5h-1V21h-2v-9.75H4v-2Z" fill="currentColor"></path>
    </svg>
  </button>

  <section class="a11y-panel" id="a11yPanel" aria-label="Accessibility Menu">
    <div class="a11y-header">
      <h2 class="a11y-title">Accessibility Menu</h2>
      <button class="a11y-close" id="a11yClose" type="button" aria-label="Close accessibility menu">X</button>
    </div>

    <div class="a11y-content">
      <div class="a11y-group">
        <label class="a11y-group-title" for="a11yLanguage">Language</label>
        <select class="a11y-select" id="a11yLanguage">
          <option value="en">English</option>
          <option value="fil">Filipino</option>
        </select>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Content Adjustments</p>
        <div class="a11y-grid">
          <button class="a11y-control" type="button" data-toggle="highlightTitles">Highlight Title</button>
          <button class="a11y-control" type="button" data-toggle="highlightLinks">Highlight Links</button>
          <button class="a11y-control" type="button" data-toggle="dyslexia">Dyslexia Font</button>
          <button class="a11y-control" type="button" data-toggle="bigCursor">Big Cursor</button>
        </div>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Adjust Font Size</p>
        <div class="a11y-step-row">
          <button class="a11y-step" type="button" data-step="fontSize" data-dir="-1" aria-label="Decrease font size">-</button>
          <div class="a11y-step-value" id="a11yFontSizeValue">100%</div>
          <button class="a11y-step" type="button" data-step="fontSize" data-dir="1" aria-label="Increase font size">+</button>
        </div>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Letter Spacing</p>
        <div class="a11y-step-row">
          <button class="a11y-step" type="button" data-step="letterSpacing" data-dir="-1" aria-label="Decrease letter spacing">-</button>
          <div class="a11y-step-value" id="a11yLetterSpacingValue">0</div>
          <button class="a11y-step" type="button" data-step="letterSpacing" data-dir="1" aria-label="Increase letter spacing">+</button>
        </div>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Line Height</p>
        <div class="a11y-step-row">
          <button class="a11y-step" type="button" data-step="lineHeight" data-dir="-1" aria-label="Decrease line height">-</button>
          <div class="a11y-step-value" id="a11yLineHeightValue">Normal</div>
          <button class="a11y-step" type="button" data-step="lineHeight" data-dir="1" aria-label="Increase line height">+</button>
        </div>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Font Weight</p>
        <div class="a11y-step-row">
          <button class="a11y-step" type="button" data-step="fontWeight" data-dir="-1" aria-label="Decrease font weight">-</button>
          <div class="a11y-step-value" id="a11yFontWeightValue">Normal</div>
          <button class="a11y-step" type="button" data-step="fontWeight" data-dir="1" aria-label="Increase font weight">+</button>
        </div>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Color Adjustments</p>
        <div class="a11y-grid">
          <button class="a11y-control" type="button" data-mode="contrast" data-value="dark">Dark Contrast</button>
          <button class="a11y-control" type="button" data-mode="contrast" data-value="light">Light Contrast</button>
          <button class="a11y-control" type="button" data-mode="contrast" data-value="high">High Contrast</button>
          <button class="a11y-control" type="button" data-mode="contrast" data-value="mono">Monochrome</button>
          <button class="a11y-control" type="button" data-mode="contrast" data-value="highSat">High Saturation</button>
          <button class="a11y-control" type="button" data-mode="contrast" data-value="lowSat">Low Saturation</button>
        </div>
      </div>

      <div class="a11y-group">
        <p class="a11y-group-title">Tools</p>
        <div class="a11y-grid">
          <button class="a11y-control" type="button" data-toggle="readingGuide">Reading Guide</button>
          <button class="a11y-control" type="button" data-toggle="stopAnimations">Stop Animations</button>
        </div>
      </div>

      <button class="a11y-reset" id="a11yReset" type="button">Reset Accessibility</button>
    </div>
  </section>
</div>

<script>
(function () {
  const storageKey = 'atiera_accessibility_settings';
  const defaults = {
    fontSize: 0,
    letterSpacing: 0,
    lineHeight: 0,
    fontWeight: 0,
    language: 'en',
    contrast: '',
    highlightTitles: false,
    highlightLinks: false,
    dyslexia: false,
    bigCursor: false,
    readingGuide: false,
    stopAnimations: false
  };

  const root = document.documentElement;
  const widget = document.getElementById('a11yWidget');
  const toggle = document.getElementById('a11yToggle');
  const close = document.getElementById('a11yClose');
  const language = document.getElementById('a11yLanguage');
  const guide = document.getElementById('a11yReadingGuide');
  const fontSizeValue = document.getElementById('a11yFontSizeValue');
  const letterSpacingValue = document.getElementById('a11yLetterSpacingValue');
  const lineHeightValue = document.getElementById('a11yLineHeightValue');
  const fontWeightValue = document.getElementById('a11yFontWeightValue');
  let settings = loadSettings();
  const injectedStyleId = 'a11y-injected-effects';
  const injectedEffectCss = `
    :root {
      --a11y-font-scale: 1;
      --a11y-letter-spacing: 0px;
      --a11y-line-height: normal;
      --a11y-font-weight: inherit;
    }
    html.a11y-ready body {
      font-size: calc(100% * var(--a11y-font-scale));
      letter-spacing: var(--a11y-letter-spacing);
      line-height: var(--a11y-line-height);
      font-weight: var(--a11y-font-weight);
    }
    html.a11y-dyslexia body,
    html.a11y-dyslexia input,
    html.a11y-dyslexia button,
    html.a11y-dyslexia select,
    html.a11y-dyslexia textarea {
      font-family: "Trebuchet MS", Verdana, Arial, sans-serif !important;
    }
    html.a11y-highlight-titles h1,
    html.a11y-highlight-titles h2,
    html.a11y-highlight-titles h3,
    html.a11y-highlight-titles h4,
    html.a11y-highlight-titles h5,
    html.a11y-highlight-titles h6 {
      outline: 3px solid #facc15 !important;
      outline-offset: 3px !important;
      background: rgba(250, 204, 21, .18) !important;
    }
    html.a11y-highlight-links a {
      outline: 3px solid #22c55e !important;
      outline-offset: 2px !important;
      background: rgba(34, 197, 94, .16) !important;
      text-decoration: underline !important;
      text-decoration-thickness: 2px !important;
    }
    html.a11y-stop-animations *,
    html.a11y-stop-animations *::before,
    html.a11y-stop-animations *::after {
      animation: none !important;
      transition: none !important;
      scroll-behavior: auto !important;
    }
    html.a11y-big-cursor,
    html.a11y-big-cursor * {
      cursor: zoom-in !important;
    }
    html.a11y-contrast-dark body {
      background: #000 !important;
      color: #fff !important;
    }
    html.a11y-contrast-dark .card,
    html.a11y-contrast-dark input,
    html.a11y-contrast-dark textarea,
    html.a11y-contrast-dark select,
    html.a11y-contrast-dark .modal-content {
      background: #050505 !important;
      color: #fff !important;
      border-color: #fff !important;
    }
    html.a11y-contrast-light body {
      background: #fff !important;
      color: #000 !important;
    }
    html.a11y-contrast-light .card,
    html.a11y-contrast-light input,
    html.a11y-contrast-light textarea,
    html.a11y-contrast-light select,
    html.a11y-contrast-light .modal-content {
      background: #fff !important;
      color: #000 !important;
      border-color: #000 !important;
    }
    html.a11y-contrast-high body {
      background: #000 !important;
      color: #ff0 !important;
    }
    html.a11y-contrast-high a,
    html.a11y-contrast-high button {
      color: #ff0 !important;
    }
    html.a11y-monochrome {
      filter: grayscale(1) !important;
    }
    html.a11y-saturation-high {
      filter: saturate(1.8) !important;
    }
    html.a11y-saturation-low {
      filter: saturate(.45) !important;
    }
  `;

  function loadSettings() {
    try {
      return Object.assign({}, defaults, JSON.parse(localStorage.getItem(storageKey) || '{}'));
    } catch (error) {
      return Object.assign({}, defaults);
    }
  }

  function saveSettings() {
    localStorage.setItem(storageKey, JSON.stringify(settings));
  }

  function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
  }

  function setClass(name, on) {
    root.classList.toggle(name, Boolean(on));
  }

  function clearContrastClasses() {
    root.classList.remove(
      'a11y-contrast-dark',
      'a11y-contrast-light',
      'a11y-contrast-high',
      'a11y-monochrome',
      'a11y-saturation-high',
      'a11y-saturation-low'
    );
  }

  function applyToRoot(targetRoot) {
    targetRoot.classList.add('a11y-ready');
    targetRoot.style.setProperty('--a11y-font-scale', String(1 + (settings.fontSize * 0.1)));
    targetRoot.style.setProperty('--a11y-letter-spacing', settings.letterSpacing > 0 ? (settings.letterSpacing * 1.5) + 'px' : '0px');
    targetRoot.style.setProperty('--a11y-line-height', settings.lineHeight > 0 ? String(1.45 + (settings.lineHeight * 0.18)) : 'normal');
    targetRoot.style.setProperty('--a11y-font-weight', settings.fontWeight > 0 ? String(500 + (settings.fontWeight * 100)) : 'inherit');
    targetRoot.setAttribute('lang', settings.language || 'en');

    targetRoot.classList.toggle('a11y-highlight-titles', Boolean(settings.highlightTitles));
    targetRoot.classList.toggle('a11y-highlight-links', Boolean(settings.highlightLinks));
    targetRoot.classList.toggle('a11y-dyslexia', Boolean(settings.dyslexia));
    targetRoot.classList.toggle('a11y-big-cursor', Boolean(settings.bigCursor));
    targetRoot.classList.toggle('a11y-reading-guide-on', Boolean(settings.readingGuide));
    targetRoot.classList.toggle('a11y-stop-animations', Boolean(settings.stopAnimations));

    targetRoot.classList.remove(
      'a11y-contrast-dark',
      'a11y-contrast-light',
      'a11y-contrast-high',
      'a11y-monochrome',
      'a11y-saturation-high',
      'a11y-saturation-low'
    );

    if (settings.contrast === 'dark') targetRoot.classList.add('a11y-contrast-dark');
    if (settings.contrast === 'light') targetRoot.classList.add('a11y-contrast-light');
    if (settings.contrast === 'high') targetRoot.classList.add('a11y-contrast-high');
    if (settings.contrast === 'mono') targetRoot.classList.add('a11y-monochrome');
    if (settings.contrast === 'highSat') targetRoot.classList.add('a11y-saturation-high');
    if (settings.contrast === 'lowSat') targetRoot.classList.add('a11y-saturation-low');
  }

  function injectIntoDocument(doc) {
    if (!doc || !doc.documentElement) return;
    if (doc.head && !doc.getElementById(injectedStyleId)) {
      const style = doc.createElement('style');
      style.id = injectedStyleId;
      style.textContent = injectedEffectCss;
      doc.head.appendChild(style);
    }
    applyToRoot(doc.documentElement);
  }

  function syncIframes() {
    document.querySelectorAll('iframe').forEach(function (frame) {
      try {
        if (frame.contentDocument) injectIntoDocument(frame.contentDocument);
      } catch (error) {
        return;
      }
    });
  }

  function applySettings() {
    applyToRoot(root);
    syncIframes();
    updateUi();
    saveSettings();
  }

  function updateUi() {
    fontSizeValue.textContent = Math.round((1 + settings.fontSize * 0.1) * 100) + '%';
    letterSpacingValue.textContent = settings.letterSpacing === 0 ? '0' : '+' + settings.letterSpacing;
    lineHeightValue.textContent = settings.lineHeight === 0 ? 'Normal' : '+' + settings.lineHeight;
    fontWeightValue.textContent = settings.fontWeight === 0 ? 'Normal' : '+' + settings.fontWeight;
    language.value = settings.language || 'en';

    document.querySelectorAll('.a11y-control[data-toggle]').forEach(function (button) {
      button.setAttribute('aria-pressed', String(Boolean(settings[button.dataset.toggle])));
    });

    document.querySelectorAll('.a11y-control[data-mode="contrast"]').forEach(function (button) {
      button.setAttribute('aria-pressed', String(settings.contrast === button.dataset.value));
    });
  }

  function openMenu() {
    widget.classList.add('is-open');
    toggle.setAttribute('aria-expanded', 'true');
  }

  function closeMenu() {
    widget.classList.remove('is-open');
    toggle.setAttribute('aria-expanded', 'false');
  }

  toggle.addEventListener('click', function () {
    widget.classList.toggle('is-open');
    toggle.setAttribute('aria-expanded', String(widget.classList.contains('is-open')));
  });

  close.addEventListener('click', closeMenu);

  document.addEventListener('click', function (event) {
    if (!widget.contains(event.target)) closeMenu();
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') closeMenu();
  });

  document.querySelectorAll('.a11y-control[data-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      const key = button.dataset.toggle;
      settings[key] = !settings[key];
      applySettings();
    });
  });

  document.querySelectorAll('.a11y-control[data-mode="contrast"]').forEach(function (button) {
    button.addEventListener('click', function () {
      settings.contrast = settings.contrast === button.dataset.value ? '' : button.dataset.value;
      applySettings();
    });
  });

  document.querySelectorAll('.a11y-step').forEach(function (button) {
    button.addEventListener('click', function () {
      const key = button.dataset.step;
      const dir = Number(button.dataset.dir || 0);
      const limits = {
        fontSize: [0, 4],
        letterSpacing: [0, 4],
        lineHeight: [0, 4],
        fontWeight: [0, 3]
      };
      settings[key] = clamp((settings[key] || 0) + dir, limits[key][0], limits[key][1]);
      applySettings();
    });
  });

  language.addEventListener('change', function () {
    settings.language = language.value;
    applySettings();
  });

  document.getElementById('a11yReset').addEventListener('click', function () {
    settings = Object.assign({}, defaults);
    applySettings();
  });

  document.addEventListener('mousemove', function (event) {
    if (!settings.readingGuide || !guide) return;
    guide.style.top = Math.max(0, event.clientY - 6) + 'px';
  });

  function bindIframes() {
    document.querySelectorAll('iframe').forEach(function (frame) {
      if (frame.dataset.a11yBound) return;
      frame.dataset.a11yBound = '1';
      frame.addEventListener('load', function () {
        window.setTimeout(syncIframes, 0);
      });
    });
    syncIframes();
  }

  bindIframes();
  new MutationObserver(bindIframes).observe(document.body, { childList: true, subtree: true });

  applySettings();
})();
</script>