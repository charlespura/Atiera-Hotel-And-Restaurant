import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/**
 * Brings the named props up to date every few seconds while the page is on screen. The header tells the server that
 * nobody touched anything, so a till left alone is still signed out (EnsureSessionIsValid).
 */
export function useRefresh(only: string[], seconds: number, paused = false) {
    const names = only.join(',');
    useEffect(() => {
        if (paused) {
            return;
        }
        const timer = window.setInterval(() => {
            if (!document.hidden) {
                router.reload({
                    only: names.split(','),
                    headers: { 'X-Background-Refresh': '1' },
                });
            }
        }, seconds * 1000);
        return () => window.clearInterval(timer);
    }, [names, seconds, paused]);
}
