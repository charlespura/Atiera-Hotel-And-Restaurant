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

    // Keep the existing 15 minute idle timeout on each native page.
    const logoutUrl = sidebar.querySelector('.sidebar-logout')?.href || new URL('../logout.php', window.location.href).href;
    let idleTimer;
    const resetIdle = () => {
        clearTimeout(idleTimer);
        idleTimer = setTimeout(() => { window.location.href = logoutUrl; }, 15 * 60 * 1000);
    };
    const watchActivity = target => {
        if (!target || target.__hrActivityBound) return;
        target.__hrActivityBound = true;
        ['pointerdown', 'pointermove', 'keydown', 'scroll', 'touchstart'].forEach(name => target.addEventListener(name, resetIdle, { passive: true }));
    };
    watchActivity(document);
    resetIdle();
    window.HRSidebar = { close, watchActivity };
})();
