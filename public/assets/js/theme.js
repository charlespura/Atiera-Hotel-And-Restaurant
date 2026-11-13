/* Shared theme controller for native PHP pages. */
(function (window, document) {
    'use strict';

    if (window.HRTheme && window.HRTheme.version === 1) {
        window.HRTheme.refresh();
        return;
    }

    var STORAGE_KEY = 'theme';
    var LEGACY_KEY = 'app-shell-theme';
    var CONTROL_SELECTOR = '[data-theme-toggle], #themeToggleBtn, #darkModeToggle';
    var currentTheme;
    var explicitPreference = false;
    var announcing = false;
    var mediaQuery = null;

    function validTheme(value) {
        return value === 'dark' || value === 'light';
    }

    function validPreference(value) {
        return validTheme(value) || value === 'system';
    }

    function systemTheme() {
        return mediaQuery && mediaQuery.matches ? 'dark' : 'light';
    }

    function readStorage(key) {
        try {
            return window.localStorage.getItem(key);
        } catch (error) {
            return null;
        }
    }

    function writeStorage(key, value) {
        try {
            if (window.localStorage.getItem(key) !== value) {
                window.localStorage.setItem(key, value);
            }
        } catch (error) {
            // The selected theme still works when browser storage is disabled.
        }
    }

    function readCookie() {
        try {
            var match = document.cookie.match(/(?:^|;\s*)theme=([^;]*)/);
            return match ? decodeURIComponent(match[1]) : null;
        } catch (error) {
            return null;
        }
    }

    function writeCookie(theme) {
        try {
            document.cookie = 'theme=' + theme + '; Path=/; Max-Age=31536000; SameSite=Lax' +
                (window.location.protocol === 'https:' ? '; Secure' : '');
        } catch (error) {
            // Cookie restrictions must not prevent changing the presentation.
        }
    }

    function persist(theme) {
        writeStorage(STORAGE_KEY, theme);
        // Keep older module pages working while `theme` is the source of truth.
        writeStorage(LEGACY_KEY, theme);
        writeCookie(theme);
    }

    function savedPreference() {
        var values = [readStorage(STORAGE_KEY), readStorage(LEGACY_KEY), readCookie()];
        for (var index = 0; index < values.length; index += 1) {
            if (validPreference(values[index])) return values[index];
        }
        return null;
    }

    function applyElement(element) {
        if (!element) return;
        var dark = currentTheme === 'dark';
        element.setAttribute('data-theme', currentTheme);
        element.classList.toggle('dark', dark);
        element.classList.toggle('theme-dark', dark);
        element.classList.toggle('theme-light', !dark);
        element.style.colorScheme = currentTheme;
    }

    function refreshControls() {
        var dark = currentTheme === 'dark';
        var next = dark ? 'light' : 'dark';
        var nextLabel = dark ? 'Light mode' : 'Dark mode';
        document.querySelectorAll('[data-theme-select]').forEach(function (control) {
            control.value = explicitPreference ? currentTheme : 'system';
        });
        document.querySelectorAll(CONTROL_SELECTOR).forEach(function (control) {
            control.setAttribute('aria-pressed', String(dark));
            control.setAttribute('aria-label', 'Switch to ' + next + ' mode');
            control.setAttribute('title', 'Switch to ' + next + ' mode');
        });
        document.querySelectorAll('[data-theme-label]').forEach(function (label) {
            label.textContent = label.getAttribute('data-theme-label') === 'short' ?
                (dark ? 'Light' : 'Dark') : nextLabel;
        });
        document.querySelectorAll('[data-theme-icon]').forEach(function (icon) {
            var kind = icon.getAttribute('data-theme-icon');
            icon.setAttribute('aria-hidden', 'true');
            if (kind === 'sun' || kind === 'moon') {
                var hidden = kind !== (dark ? 'sun' : 'moon');
                icon.hidden = hidden;
                // SVG elements need the attribute; their `hidden` property is not reflected.
                if (hidden) icon.setAttribute('hidden', '');
                else icon.removeAttribute('hidden');
            } else if (icon.tagName.toLowerCase() !== 'svg') {
                icon.textContent = dark ? '☀' : '☾';
            }
        });
    }

    function refresh() {
        applyElement(document.documentElement);
        applyElement(document.body);
        refreshControls();
    }

    function announce() {
        announcing = true;
        try {
            window.dispatchEvent(new window.CustomEvent('themeChanged', {
                detail: { theme: currentTheme, source: 'HRTheme' }
            }));
        } finally {
            announcing = false;
        }
    }

    function commit(theme, options) {
        if (!validPreference(theme)) return currentTheme;
        var preference = theme;
        if (theme === 'system') theme = systemTheme();
        options = options || {};
        var nextExplicit = preference !== 'system' && (typeof options.explicit === 'boolean' ? options.explicit : true);
        var changed = theme !== currentTheme || explicitPreference !== nextExplicit;
        currentTheme = theme;
        explicitPreference = nextExplicit;
        if (options.persist) persist(preference);
        refresh();
        if (changed) announce();
        return currentTheme;
    }

    function setTheme(theme) {
        return commit(theme, { persist: true });
    }

    function toggleTheme() {
        return setTheme(currentTheme === 'dark' ? 'light' : 'dark');
    }

    try {
        mediaQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    } catch (error) {
        mediaQuery = null;
    }
    var initialPreference = savedPreference();
    explicitPreference = !!initialPreference && initialPreference !== 'system';
    currentTheme = explicitPreference ? initialPreference : systemTheme();
    if (initialPreference) persist(initialPreference);

    window.HRTheme = Object.freeze({
        version: 1,
        get: function () { return currentTheme; },
        preference: function () { return explicitPreference ? currentTheme : 'system'; },
        set: setTheme,
        toggle: toggleTheme,
        refresh: refresh
    });

    // Apply the root in <head>; apply the body as soon as the parser creates it.
    refresh();
    if (!document.body && window.MutationObserver && document.documentElement) {
        var bodyObserver = new window.MutationObserver(function () {
            if (document.body) {
                refresh();
                bodyObserver.disconnect();
            }
        });
        bodyObserver.observe(document.documentElement, { childList: true });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refresh, { once: true });
    }

    document.addEventListener('click', function (event) {
        var target = event.target && event.target.nodeType === 3 ? event.target.parentElement : event.target;
        var control = target && target.closest ? target.closest(CONTROL_SELECTOR) : null;
        if (!control || control.disabled || control.getAttribute('aria-disabled') === 'true' || event.defaultPrevented) return;
        event.preventDefault();
        toggleTheme();
    });

    document.addEventListener('change', function (event) {
        var control = event.target;
        if (!control || !control.getAttribute || control.getAttribute('data-theme-select') === null || control.disabled || event.defaultPrevented) return;
        setTheme(control.value);
    });

    window.addEventListener('storage', function (event) {
        if (event.key !== STORAGE_KEY && event.key !== LEGACY_KEY && event.key !== null) return;
        // Read the latest shared value: queued events can describe an older
        // selection. Do not write it back and generate another storage event.
        var saved = savedPreference();
        if (saved) writeCookie(saved);
        commit(saved || 'system', {
            explicit: !!saved && saved !== 'system'
        });
    });

    window.addEventListener('themeChanged', function (event) {
        if (announcing || !event.detail || event.detail.source === 'HRTheme') return;
        if (validPreference(event.detail.theme)) setTheme(event.detail.theme);
    });

    if (mediaQuery) {
        var followSystem = function (event) {
            if (!explicitPreference) commit(event.matches ? 'dark' : 'light', { explicit: false });
        };
        if (mediaQuery.addEventListener) mediaQuery.addEventListener('change', followSystem);
        else if (mediaQuery.addListener) mediaQuery.addListener(followSystem);
    }

})(window, document);
