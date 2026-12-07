(() => {
    'use strict';
    const sidebar = document.getElementById('sidebar');
    if (!sidebar) return;
    const root = document.documentElement;
    const layout = sidebar.closest('.flex.h-full');
    document.body.classList.add('app-page');
    layout?.classList.add('app-page-layout');
    const content = layout && [...layout.children].find(element => element.classList.contains('flex-1'));
    if (content) {
        content.classList.add('app-page-content');
        content.id ||= 'app-page-content';
        if (!content.hasAttribute('tabindex')) content.setAttribute('tabindex', '-1');
    }
    const toggle = document.getElementById('sidebar-toggle');
    const mobileToggle = document.getElementById('mobile-menu-button');
    const mobileClose = document.getElementById('sidebar-mobile-close');
    const overlay = document.getElementById('mobile-menu-overlay');
    const mobile = window.matchMedia('(max-width: 767px)');
    let returnFocus = null;

    const setCollapsed = (collapsed, persist = false) => {
        root.classList.toggle('sidebar-collapsed', collapsed);
        sidebar.classList.toggle('collapsed', collapsed);
        toggle?.setAttribute('aria-expanded', String(!collapsed));
        toggle?.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation');
        if (persist) {
            try { localStorage.setItem('sidebar_state', collapsed ? 'collapsed' : 'expanded'); } catch (_) { /* Storage can be unavailable in private browsing. */ }
        }
    };
    try { setCollapsed(localStorage.getItem('sidebar_state') === 'collapsed'); } catch (_) { setCollapsed(false); }
    toggle?.addEventListener('click', () => setCollapsed(!root.classList.contains('sidebar-collapsed'), true));

    const close = (restoreFocus = false) => {
        sidebar.classList.remove('sidebar-open');
        root.classList.remove('mobile-navigation-open');
        if (overlay) overlay.hidden = true;
        mobileToggle?.setAttribute('aria-expanded', 'false');
        sidebar.inert = mobile.matches;
        if (restoreFocus) returnFocus?.focus();
    };
    const open = () => {
        returnFocus = document.activeElement;
        sidebar.inert = false;
        sidebar.classList.add('sidebar-open');
        root.classList.add('mobile-navigation-open');
        if (overlay) overlay.hidden = false;
        mobileToggle?.setAttribute('aria-expanded', 'true');
        mobileClose?.focus();
    };
    mobileToggle?.addEventListener('click', () => sidebar.classList.contains('sidebar-open') ? close(true) : open());
    mobileClose?.addEventListener('click', () => close(true));
    overlay?.addEventListener('click', () => close(true));
    document.addEventListener('keydown', event => {
        if (!mobile.matches || !sidebar.classList.contains('sidebar-open')) return;
        if (event.key === 'Escape') {
            close(true);
            return;
        }
        if (event.key !== 'Tab') return;
        const controls = [...sidebar.querySelectorAll('a[href], button:not([disabled]), input:not([disabled])')].filter(element => element.getClientRects().length);
        const first = controls[0];
        const last = controls[controls.length - 1];
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
    });
    mobile.addEventListener('change', () => { close(); sidebar.inert = mobile.matches; });
    sidebar.inert = mobile.matches;

    const searchIcon = sidebar.querySelector('.search-icon');
    searchIcon?.addEventListener('click', () => {
        setCollapsed(false, true);
        document.getElementById('inputSearch')?.focus();
    });
    const search = document.getElementById('inputSearch');
    search?.setAttribute('aria-label', 'Search the HR workspace');
    if (search) search.placeholder = 'Search workspace…';

    const sections = [...sidebar.querySelectorAll('.sidebar-section')];
    const SECTION_STORAGE_KEY = 'atiera:sidebar-collapsed-sections';
    const sectionButton = section => section.querySelector('[data-sidebar-section-toggle]');
    // Any department can be folded, the current one too; moving into a department opens it.
    const setSectionCollapsed = (section, collapsed) => {
        section.classList.toggle('is-collapsed', Boolean(collapsed));
        sectionButton(section)?.setAttribute('aria-expanded', String(!collapsed));
    };
    const currentSection = () => sections.find(section => section.classList.contains('is-current')) || null;
    const saveCollapsedSections = () => {
        const collapsed = sections
            .filter(section => section.classList.contains('is-collapsed'))
            .map(section => sectionButton(section)?.dataset.sectionKey)
            .filter(Boolean);
        try { localStorage.setItem(SECTION_STORAGE_KEY, JSON.stringify(collapsed)); } catch (_) { /* Storage can be unavailable in private browsing. */ }
    };
    let savedCollapsedSections = [];
    try {
        const stored = JSON.parse(localStorage.getItem(SECTION_STORAGE_KEY) || '[]');
        if (Array.isArray(stored)) savedCollapsedSections = stored.filter(key => typeof key === 'string');
    } catch (_) { /* Storage can be unavailable or contain invalid data. */ }
    sections.forEach(section => {
        const key = sectionButton(section)?.dataset.sectionKey;
        setSectionCollapsed(section, savedCollapsedSections.includes(key));
        sectionButton(section)?.addEventListener('click', () => {
            setSectionCollapsed(section, !section.classList.contains('is-collapsed'));
            saveCollapsedSections();
        });
    });
    let lastCurrent = currentSection();
    document.addEventListener('hr:navigation:complete', () => {
        const current = currentSection();
        if (current && current !== lastCurrent && current.classList.contains('is-collapsed')) {
            setSectionCollapsed(current, false);
            saveCollapsedSections();
        }
        lastCurrent = current;
    });

    // Sign out after the idle timeout (set by the Super Admin, data-idle-minutes on the sidebar; 15 by default)
    // without activity in any ATIERA tab, with a one-minute warning first. Tabs share the last activity and the
    // last ping through localStorage, so working in one tab keeps the others open.
    // The server has its own timer (bootstrap/app.php) that only moves when a page loads or shared/user/keepalive.php is
    // called. So that it never runs out before this one: activity pings at most every 4 minutes, and once the last
    // ping is half the timeout old and there was activity since, the interval below pings too. Each ping answers
    // with this person's current limit (idle_seconds), so a changed setting reaches tabs that are already open.
    const logoutUrl = new URL(sidebar.dataset.logoutUrl || '../logout.php', window.location.href).href;
    const keepaliveUrl = new URL('shared/user/keepalive.php', logoutUrl).href;
    const clampMinutes = value => Math.min(60, Math.max(5, Number(value) || 15));
    let IDLE_MS = clampMinutes(sidebar.dataset.idleMinutes) * 60 * 1000;
    const WARN_MS = 60 * 1000, PING_MS = 4 * 60 * 1000, KEY = 'atiera:lastActivity', PING_KEY = 'atiera:lastPing';
    const shared = key => { try { return Number(localStorage.getItem(key) || 0); } catch (error) { return 0; } };
    const share = (key, value) => { try { localStorage.setItem(key, String(value)); } catch (error) { /* private mode: this tab only */ } };
    let lastLocal = Date.now(), lastPing = Date.now(), warning = null;
    share(PING_KEY, lastPing); // loading this page reset the server's timer
    const lastActivity = () => Math.max(lastLocal, shared(KEY));
    const lastPingAt = () => Math.max(lastPing, shared(PING_KEY));
    const ping = () => {
        lastPing = Date.now();
        share(PING_KEY, lastPing);
        fetch(keepaliveUrl, { method: 'POST', credentials: 'same-origin', redirect: 'manual' })
            .then(response => {
                if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) {
                    window.location.reload();
                    return null;
                }
                return response.ok ? response.json() : null;
            })
            .then(body => {
                const seconds = Number(body && body.idle_seconds);
                if (seconds >= 300 && seconds <= 3600) IDLE_MS = seconds * 1000;
            })
            .catch(() => {});
    };
    const hideWarning = () => { warning?.remove(); warning = null; };
    const showWarning = seconds => {
        if (!warning) {
            warning = document.createElement('div');
            warning.className = 'hr-idle-warning';
            warning.setAttribute('role', 'alertdialog');
            warning.setAttribute('aria-labelledby', 'hrIdleText');
            warning.innerHTML = '<p id="hrIdleText"><strong>Still there?</strong> For your security you will be signed out in <span data-idle-seconds></span> seconds.</p>'
                + '<div><button type="button" class="ui-button ui-button-primary" data-idle-stay>Stay signed in</button> '
                + '<a class="ui-button ui-button-secondary" href="' + logoutUrl + '" data-hr-post>Sign out now</a></div>';
            warning.querySelector('[data-idle-stay]').addEventListener('click', () => { markActive(true); });
            document.body.appendChild(warning);
            warning.querySelector('[data-idle-stay]').focus({ preventScroll: true });
        }
        warning.querySelector('[data-idle-seconds]').textContent = String(seconds);
    };
    const markActive = force => {
        const now = Date.now();
        if (!force && now - lastLocal < 1000) return;
        lastLocal = now;
        try { localStorage.setItem(KEY, String(now)); } catch (error) { /* private mode: this tab only */ }
        hideWarning();
        if (force || now - lastPingAt() > Math.min(PING_MS, IDLE_MS / 2)) ping();
    };
    const resetIdle = () => markActive(false);
    let signingOut = false;
    setInterval(() => {
        const last = lastActivity(), idle = Date.now() - last;
        if (idle >= IDLE_MS) {
            if (signingOut) return;
            signingOut = true;
            setTimeout(() => { signingOut = false; }, 10000); // the sign-out did not leave this page (offline): try again
            // Sign-out is a POST with the form token (assets/js/csrf.js, app/Support/system/csrf-guard.php).
            if (window.HR3Csrf) window.HR3Csrf.post(logoutUrl, { timeout: '1' });
            else window.location.href = logoutUrl;
        } else if (idle >= IDLE_MS - WARN_MS) {
            showWarning(Math.ceil((IDLE_MS - idle) / 1000));
        } else if (warning) {
            hideWarning();
        }
        if (!signingOut && idle < IDLE_MS && last > lastPingAt() && Date.now() - lastPingAt() >= IDLE_MS / 2) ping();
    }, 1000);
    const watchActivity = target => {
        if (!target || target.__hrActivityBound) return;
        target.__hrActivityBound = true;
        ['pointerdown', 'pointermove', 'keydown', 'scroll', 'touchstart'].forEach(name => target.addEventListener(name, resetIdle, { passive: true }));
    };
    watchActivity(document);
    markActive(false);
    window.HRSidebar = { close, watchActivity };
})();
