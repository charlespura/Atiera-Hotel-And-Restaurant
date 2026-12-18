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

    function say(english, filipino) {
        return String(document.documentElement.getAttribute('lang') || 'en').toLowerCase().startsWith('fil') ? filipino : english;
    }

    function preferenceLabel(value) {
        return value === 'dark' ? say('Dark mode', 'Madilim') : value === 'light' ? say('Light mode', 'Maliwanag') : say('System', 'System');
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
        var nextLabel = dark ? say('Light mode', 'Maliwanag') : say('Dark mode', 'Madilim');
        var preference = explicitPreference ? currentTheme : 'system';
        document.querySelectorAll('[data-theme-select]').forEach(function (control) {
            control.value = preference;
        });
        document.querySelectorAll('[data-theme-picker]').forEach(function (picker) {
            var trigger = picker.querySelector('[data-theme-picker-toggle]');
            var current = picker.querySelector('[data-theme-current]');
            var label = preferenceLabel(preference);
            if (current) current.textContent = label;
            if (trigger) trigger.setAttribute('aria-label', say('Color theme: ', 'Tema ng kulay: ') + label);
            picker.querySelectorAll('[data-theme-choice]').forEach(function (choice) {
                choice.setAttribute('aria-selected', String(choice.getAttribute('data-theme-choice') === preference));
            });
        });
        document.querySelectorAll(CONTROL_SELECTOR).forEach(function (control) {
            control.setAttribute('aria-pressed', String(dark));
            control.setAttribute('aria-label', say('Switch to ' + next + ' mode', dark ? 'Lumipat sa maliwanag na tema' : 'Lumipat sa madilim na tema'));
            control.setAttribute('title', say('Switch to ' + next + ' mode', dark ? 'Lumipat sa maliwanag na tema' : 'Lumipat sa madilim na tema'));
        });
        document.querySelectorAll('[data-theme-label]').forEach(function (label) {
            label.textContent = label.getAttribute('data-theme-label') === 'short' ?
                (dark ? say('Light', 'Maliwanag') : say('Dark', 'Madilim')) : nextLabel;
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

    function pickerChoices(picker) {
        if (!picker) return [];
        return Array.prototype.slice.call(picker.querySelectorAll('[data-theme-choice]'));
    }

    function closeThemePicker(picker, restoreFocus) {
        if (!picker) return;
        var trigger = picker.querySelector('[data-theme-picker-toggle]');
        var options = picker.querySelector('[role="listbox"]');
        picker.removeAttribute('data-open');
        if (options) options.hidden = true;
        if (trigger) {
            trigger.setAttribute('aria-expanded', 'false');
            if (restoreFocus) trigger.focus();
        }
    }

    function openThemePicker(picker) {
        if (!picker) return;
        var trigger = picker.querySelector('[data-theme-picker-toggle]');
        var options = picker.querySelector('[role="listbox"]');
        var choices = pickerChoices(picker);
        if (options) options.hidden = false;
        picker.setAttribute('data-open', 'true');
        if (trigger) trigger.setAttribute('aria-expanded', 'true');
        var selected = choices.find(function (choice) { return choice.getAttribute('aria-selected') === 'true'; }) || choices[0];
        if (selected) selected.focus();
    }

    // Returns the closest ancestor that really carries the attribute, or null.
    function closestWith(target, attribute) {
        var found = target && target.closest ? target.closest('[' + attribute + ']') : null;
        return found && found.getAttribute && found.getAttribute(attribute) !== null ? found : null;
    }

    function closeOpenPickers(except) {
        document.querySelectorAll('[data-theme-picker][data-open="true"]').forEach(function (openPicker) {
            if (openPicker !== except) closeThemePicker(openPicker, false);
        });
    }

    // One delegated click handler for the picker and the toggle buttons, so repeated loading never doubles it.
    document.addEventListener('click', function (event) {
        var target = event.target && event.target.nodeType === 3 ? event.target.parentElement : event.target;

        var trigger = closestWith(target, 'data-theme-picker-toggle');
        if (trigger) {
            var picker = closestWith(trigger, 'data-theme-picker');
            var shouldOpen = trigger.getAttribute('aria-expanded') !== 'true';
            closeOpenPickers(null);
            if (shouldOpen) openThemePicker(picker);
            return;
        }

        var choice = closestWith(target, 'data-theme-choice');
        if (choice) {
            var preference = choice.getAttribute('data-theme-choice');
            if (validPreference(preference)) setTheme(preference);
            closeThemePicker(closestWith(choice, 'data-theme-picker'), true);
            return;
        }

        closeOpenPickers(null);

        var control = target && target.closest ? target.closest(CONTROL_SELECTOR) : null;
        if (!control || control.disabled || control.getAttribute('aria-disabled') === 'true' || event.defaultPrevented) return;
        event.preventDefault();
        toggleTheme();
    });

    document.addEventListener('focusin', function (event) {
        document.querySelectorAll('[data-theme-picker][data-open="true"]').forEach(function (openPicker) {
            if (!openPicker.contains(event.target)) closeThemePicker(openPicker, false);
        });
    });

    document.addEventListener('keydown', function (event) {
        var target = event.target;
        var trigger = closestWith(target, 'data-theme-picker-toggle');
        if (trigger && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
            event.preventDefault();
            openThemePicker(closestWith(trigger, 'data-theme-picker'));
            return;
        }

        var choice = closestWith(target, 'data-theme-choice');
        if (!choice) return;
        var picker = closestWith(choice, 'data-theme-picker');
        var choices = pickerChoices(picker);
        if (!choices.length) return;
        var index = choices.indexOf(choice);
        var nextIndex = index;
        if (event.key === 'ArrowDown') nextIndex = (index + 1) % choices.length;
        else if (event.key === 'ArrowUp') nextIndex = (index - 1 + choices.length) % choices.length;
        else if (event.key === 'Home') nextIndex = 0;
        else if (event.key === 'End') nextIndex = choices.length - 1;
        else if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            choice.click();
            return;
        } else if (event.key === 'Escape') {
            event.preventDefault();
            event.stopImmediatePropagation();
            closeThemePicker(picker, true);
            return;
        } else {
            return;
        }
        event.preventDefault();
        choices[nextIndex].focus();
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
