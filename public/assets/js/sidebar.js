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

    // Sign out after the idle timeout (set by the Super Admin, data-idle-minutes on the sidebar; 15 by default)
    // without activity in any ATIERA tab, with a one-minute warning first. While someone is active,
    // user/keepalive.php is called every few minutes so the server's own timer (bootstrap/app.php) does not
    // expire on a page that is being read. Tabs share the last activity
    // through localStorage, so working in one tab keeps the others open.
    const logoutUrl = new URL(sidebar.dataset.logoutUrl || '../logout.php', window.location.href).href;
    const keepaliveUrl = new URL('user/keepalive.php', logoutUrl).href;
    const idleMinutes = Math.min(60, Math.max(5, Number(sidebar.dataset.idleMinutes) || 15));
    const IDLE_MS = idleMinutes * 60 * 1000, WARN_MS = 60 * 1000, PING_MS = 4 * 60 * 1000, KEY = 'atiera:lastActivity';
    let lastLocal = Date.now(), lastPing = Date.now(), warning = null;
    const lastActivity = () => {
        try { return Math.max(lastLocal, Number(localStorage.getItem(KEY) || 0)); } catch (error) { return lastLocal; }
    };
    const ping = () => {
        lastPing = Date.now();
        fetch(keepaliveUrl, { method: 'POST', credentials: 'same-origin', redirect: 'manual' })
            .then(response => { if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 403) window.location.reload(); })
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
        if (force || now - lastPing > PING_MS) ping();
    };
    const resetIdle = () => markActive(false);
    let signingOut = false;
    setInterval(() => {
        const idle = Date.now() - lastActivity();
        if (idle >= IDLE_MS) {
            if (signingOut) return;
            signingOut = true;
            // Sign-out is a POST with the form token (assets/js/csrf.js, app/Support/csrf_guard.php).
            if (window.HR3Csrf) window.HR3Csrf.post(logoutUrl, { timeout: '1' });
            else window.location.href = logoutUrl;
        } else if (idle >= IDLE_MS - WARN_MS) {
            showWarning(Math.ceil((IDLE_MS - idle) / 1000));
        } else if (warning) {
            hideWarning();
        }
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
