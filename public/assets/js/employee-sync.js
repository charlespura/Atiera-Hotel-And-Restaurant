(function () {
    'use strict';

    const button = document.getElementById('syncEmployeeBtn');
    const text = document.getElementById('syncBtnText');
    const progress = document.getElementById('syncProgress');
    const status = document.getElementById('employeeSyncStatus');
    if (!button || !text || !progress || button.dataset.syncInitialized) return;
    button.dataset.syncInitialized = 'true';

    const storageKey = 'nextEmployeeSync';
    const period = 60000;
    let syncing = false;
    let confirming = false;
    let stopped = false;
    let nextSync = readNextSync();

    function readNextSync() {
        try {
            const saved = Date.parse(window.localStorage.getItem(storageKey));
            if (Number.isFinite(saved)) return Math.min(saved, Date.now() + period);
        } catch (_) { /* Private browsing may disable localStorage. */ }
        return Date.now() + period;
    }

    function scheduleNextSync() {
        nextSync = Date.now() + period;
        saveNextSync();
    }

    function saveNextSync() {
        try {
            window.localStorage.setItem(storageKey, new Date(nextSync).toISOString());
        } catch (_) { /* The in-memory countdown remains available. */ }
    }

    function showStatus(message, detail) {
        if (!status) return;
        status.textContent = message;
        status.title = detail || message;
    }

    function renderCountdown() {
        if (syncing || stopped) return;
        const remaining = Math.max(0, Math.ceil((nextSync - Date.now()) / 1000));
        text.textContent = `Sync Employees in ${remaining}s`;
        progress.style.width = `${Math.max(0, Math.min(100, (60 - remaining) / 60 * 100))}%`;
    }

    function dialog(options) {
        if (window.Swal && typeof window.Swal.fire === 'function') {
            return window.Swal.fire(options);
        }
        if (options.showCancelButton) {
            return Promise.resolve({ isConfirmed: window.confirm(options.title) });
        }
        window.alert(`${options.title}\n${options.text}`);
        return Promise.resolve({});
    }

    async function syncEmployees(automatic) {
        if (syncing || stopped) return;
        syncing = true;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        text.textContent = 'Syncing employees…';
        progress.style.width = '100%';
        showStatus('Checking the employee source…');

        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 20000);
        try {
            const response = await window.fetch(button.dataset.syncUrl || 'syncEmployee.php', {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: controller.signal
            });
            let result;
            try {
                result = await response.json();
            } catch (_) {
                throw new Error('Employee sync returned an unexpected response. Please try again later.');
            }
            if (response.status === 401) stopped = true;
            if (!response.ok || !result || result.success !== true) {
                throw new Error(result && typeof result.message === 'string'
                    ? result.message : 'Employee sync is unavailable. Please try again later.');
            }

            const message = typeof result.message === 'string' ? result.message : 'Employee sync completed.';
            showStatus(message);
            if (!automatic) {
                await dialog({ icon: 'success', title: 'Sync completed', text: message });
            }
        } catch (error) {
            const message = error.name === 'AbortError'
                ? 'Employee source took too long to respond. Please try again later.'
                : error.message || 'Employee sync is unavailable. Please try again later.';
            showStatus(stopped
                ? 'Sign in again to resume employee sync.'
                : 'Sync unavailable. Retrying automatically.', message);
            if (!automatic) {
                await dialog({ icon: 'error', title: 'Sync unavailable', text: message });
            }
        } finally {
            window.clearTimeout(timeout);
            syncing = false;
            button.disabled = stopped;
            button.setAttribute('aria-busy', 'false');
            scheduleNextSync();
            if (stopped) {
                text.textContent = 'Sign in to sync employees';
                progress.style.width = '0%';
            } else {
                renderCountdown();
            }
        }
    }

    button.addEventListener('click', async function () {
        if (syncing || stopped || confirming) return;
        confirming = true;
        try {
            const result = await dialog({
                title: 'Sync employees from API now?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Yes, sync now',
                cancelButtonText: 'Cancel'
            });
            if (result.isConfirmed) await syncEmployees(false);
        } finally {
            confirming = false;
        }
    });

    saveNextSync();
    renderCountdown();
    window.setInterval(function () {
        if (syncing || stopped) return;
        if (Date.now() >= nextSync) {
            syncEmployees(true);
        } else {
            renderCountdown();
        }
    }, 1000);
})();
