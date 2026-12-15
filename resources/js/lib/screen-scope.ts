/** Browser resources owned by a mounted screen. Dispose before React mounts a replacement. */
export function screenScope() {
    const controller = new AbortController();
    const { signal } = controller;
    const timers = new Set<number>();
    function cancel(id?: number | null) {
        if (id == null) return;
        window.clearTimeout(id);
        timers.delete(id);
    }
    function later(run: () => void, delay: number) {
        if (signal.aborted) return 0;
        const id = window.setTimeout(() => {
            timers.delete(id);
            run();
        }, delay);
        timers.add(id);
        return id;
    }
    function repeat(run: () => void, delay: number) {
        if (signal.aborted) return 0;
        const id = window.setInterval(run, delay);
        timers.add(id);
        return id;
    }
    function listen(
        target: EventTarget,
        type: string,
        listener: EventListener,
        capture = false,
    ) {
        target.addEventListener(type, listener, { signal, capture });
    }
    function dispose() {
        controller.abort();
        timers.forEach(cancel);
    }
    return { signal, later, repeat, cancel, listen, dispose };
}
