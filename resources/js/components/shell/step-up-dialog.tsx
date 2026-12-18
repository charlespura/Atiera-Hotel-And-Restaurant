import { t as translate } from '@/lib/i18n';
import { router, usePage } from '@inertiajs/react';
import type { Method, RequestPayload } from '@inertiajs/core';
import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

/*
 * "Confirm it is you" as a window on the page, not a page of its own. When a click needs a fresh password check, the
 * server sends the person back to the same page with the `stepUp` prop (HandleInertiaRequests). This window asks for
 * the password (StepUpController, modal=1) and then sends the click that asked for it again.
 */
type Visit = { url: string; method: Method; data: RequestPayload };

let last: Visit | null = null;

/** Remembers the latest visit that was not the step-up itself, so it can be repeated after the check. */
function rememberVisits(): () => void {
    return router.on('before', (event) => {
        const visit = event.detail.visit;
        if (visit.prefetch || visit.url.pathname === '/shared/user/step-up') {
            return;
        }
        last = { url: visit.url.pathname + visit.url.search, method: visit.method, data: visit.data };
    });
}

export function StepUpHost() {
    const { stepUp } = usePage().props;
    const [ask, setAsk] = useState<{ purpose: string; repeat: Visit | null } | null>(null);
    const [password, setPassword] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => rememberVisits(), []);
    useEffect(() => {
        if (stepUp) {
            setAsk({ purpose: stepUp.purpose, repeat: last });
            setPassword('');
            setError('');
        }
    }, [stepUp?.id]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (!ask) {
            return;
        }
        document.documentElement.classList.add('ui-modal-open');
        input.current?.focus();
        const onKey = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setAsk(null);
            }
        };
        document.addEventListener('keydown', onKey);

        return () => {
            document.removeEventListener('keydown', onKey);
            document.documentElement.classList.remove('ui-modal-open');
        };
    }, [ask]);

    if (!ask) {
        return null;
    }

    const confirm = (event: React.FormEvent) => {
        event.preventDefault();
        setBusy(true);
        router.post(
            '/shared/user/step-up',
            { password, purpose: ask.purpose, intended: window.location.pathname + window.location.search, modal: true },
            {
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => setError(errors.password ?? 'That password is not correct.'),
                onSuccess: () => {
                    const repeat = ask.repeat;
                    setAsk(null);
                    if (repeat) {
                        router.visit(repeat.url, { method: repeat.method, data: repeat.data, preserveScroll: true });
                    }
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    return createPortal(
        <div
            className="ui-modal ui-modal-form"
            role="dialog"
            aria-modal="true"
            aria-labelledby="step-up-title"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) {
                    setAsk(null);
                }
            }}
        >
            <form className="ui-modal-panel" onSubmit={confirm}>
                <h2 id="step-up-title">{translate("Confirm it is you")}</h2>
                <p>{translate('Enter your ATIERA password to :purpose. This confirmation lasts five minutes.', { purpose: translate(ask.purpose) })}</p>
                <label className="hr-field">
                    <span>{translate("Password")}</span>
                    <input
                        ref={input}
                        type="password"
                        className="hr-input"
                        autoComplete="current-password"
                        required
                        value={password}
                        onChange={(event) => setPassword(event.target.value)}
                        aria-invalid={error !== '' || undefined}
                        aria-describedby={error ? 'step-up-error' : undefined}
                    />
                </label>
                {error && (
                    <p id="step-up-error" role="alert" className="text-sm text-[var(--danger-text)]">
                        {error}
                    </p>
                )}
                <div className="ui-modal-footer">
                    <button type="button" className="ui-button ui-button-secondary" onClick={() => setAsk(null)}>
                        {translate("Cancel")}</button>
                    <button type="submit" className="ui-button ui-button-primary" disabled={busy || password === ''}>
                        {translate("Confirm")}</button>
                </div>
            </form>
        </div>,
        document.body,
    );
}
