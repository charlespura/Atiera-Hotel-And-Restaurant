import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { t } from '@/lib/i18n';

/** A quick visit shows nothing, so the page does not flicker on every click. */
const SLOW_MS = 300;

export type VisitState = 'idle' | 'loading' | 'saving' | 'offline';

/** What the frame is waiting for: a page, an action, or a server it could not reach. Background refreshes do not count. */
export function useVisitState(): VisitState {
    const [state, setState] = useState<VisitState>('idle');

    useEffect(() => {
        let timer: number | undefined;
        let current: unknown = null;
        const stops = [
            router.on('start', (event) => {
                const { visit } = event.detail;
                if (visit.prefetch || visit.async || !visit.showProgress) {
                    return;
                }
                window.clearTimeout(timer);
                current = visit;
                setState('idle');
                timer = window.setTimeout(
                    () =>
                        setState(visit.method === 'get' ? 'loading' : 'saving'),
                    SLOW_MS,
                );
            }),
            router.on('finish', (event) => {
                if (event.detail.visit !== current) {
                    return;
                }
                window.clearTimeout(timer);
                current = null;
                setState((now) => (now === 'offline' ? now : 'idle'));
            }),
            router.on('networkError', (event) => {
                event.preventDefault(); // shown below, so not an uncaught error too
                window.clearTimeout(timer);
                setState('offline');
            }),
            router.on('success', () => {
                setState((now) => (now === 'offline' ? 'idle' : now));
            }),
        ];

        return () => {
            window.clearTimeout(timer);
            stops.forEach((stop) => stop());
        };
    }, []);

    return state;
}

export function VisitStatus({ state }: { state: VisitState }) {
    return (
        <>
            {/* Always in the page, so screen readers announce the change. */}
            <div className="hr-visit-status" role="status">
                {(state === 'loading' || state === 'saving') && (
                    <span>
                        <i aria-hidden="true" />
                        {state === 'loading'
                            ? t('Loading…')
                            : t('Please wait…')}
                    </span>
                )}
            </div>
            {state === 'offline' && (
                <div
                    className="hr-alert hr-alert-danger hr-visit-offline"
                    role="alert"
                >
                    {t(
                        'ATIERA could not be reached. Check your connection and try again. If you were saving, check first whether it was saved.',
                    )}
                </div>
            )}
        </>
    );
}
