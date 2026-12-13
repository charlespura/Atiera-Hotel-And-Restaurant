import { router } from '@inertiajs/react';

/*
 * Plain links (<a href="/…">) and plain GET forms (filters that submit on change) inside the React app would make the
 * browser load a whole new page: the sidebar, header and chatbot are rebuilt and the screen flickers. This turns them
 * into Inertia visits, like <Link>. Anything that is not a page of the app still opens normally:
 *  - links with target, download, data-reload, or a modifier key / middle click;
 *  - files, exports, print views and sign-out (by address);
 *  - other Blade pages: the server answers an Inertia visit to them with 409 + X-Inertia-Location
 *    (HandleInertiaRequests), and Inertia then does a full page load.
 */
const NATIVE =
    /(^\/logout|\/sign-out|\/export|\/download|\/print|\/files?\/|\/uploads?\/|\/storage\/|\.(pdf|csv|xlsx?|zip|png|jpe?g|gif|webp|svg|txt|json|xml)$)/i;

let installed = false;

/** ?export=pdf, ?download=1, ?print=1: a file, not a page. */
const NATIVE_QUERY = /(^|&)(export|download|print|format)=/i;

function sameApp(url: URL): boolean {
    return url.origin === window.location.origin && !NATIVE.test(url.pathname) && !NATIVE_QUERY.test(url.search.slice(1));
}

function inApp(element: Element): boolean {
    return element.closest('#app') !== null && element.closest('[data-reload]') === null;
}

export function installInertiaLinks(): void {
    if (installed || typeof window === 'undefined') {
        return;
    }
    installed = true;

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!(anchor instanceof HTMLAnchorElement) || !inApp(anchor) || anchor.hasAttribute('download')) {
            return;
        }
        const target = anchor.getAttribute('target');
        if (target && target !== '_self') {
            return;
        }
        const raw = anchor.getAttribute('href') ?? '';
        if (raw === '' || raw.startsWith('#') || /^(mailto|tel|javascript):/i.test(raw)) {
            return;
        }
        const url = new URL(anchor.href, window.location.href);
        if (!sameApp(url)) {
            return;
        }
        // Only the #part changes: let the browser scroll.
        if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash !== '') {
            return;
        }
        event.preventDefault();
        router.visit(url.pathname + url.search + url.hash);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || !inApp(form)) {
            return;
        }
        if ((form.getAttribute('method') ?? 'get').toLowerCase() !== 'get') {
            return;
        }
        const target = form.getAttribute('target');
        if (target && target !== '_self') {
            return;
        }
        const url = new URL(form.action || window.location.href, window.location.href);
        if (!sameApp(url)) {
            return;
        }
        const submitter = (event as SubmitEvent).submitter;
        let data: FormData;
        try {
            data = new FormData(form, submitter instanceof HTMLElement ? submitter : undefined);
        } catch {
            data = new FormData(form);
        }
        const params = new URLSearchParams();
        data.forEach((value, key) => {
            if (typeof value === 'string') {
                params.append(key, value);
            }
        });
        event.preventDefault();
        const search = params.toString();
        router.visit(url.pathname + (search ? '?' + search : ''), {
            // A filter form on the same page keeps the reader where they were.
            preserveScroll: url.pathname === window.location.pathname,
        });
    });
}
