(() => {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    const scriptUrl = document.currentScript && document.currentScript.src;
    if (!scriptUrl) {
        return;
    }

    const appRoot = new URL('../../', scriptUrl);
    navigator.serviceWorker.register(new URL('sw.js', appRoot), {
        scope: appRoot.pathname,
        updateViaCache: 'none',
    }).catch(() => {
        // Service workers require HTTPS or localhost; normal browser access still works without one.
    });
})();
