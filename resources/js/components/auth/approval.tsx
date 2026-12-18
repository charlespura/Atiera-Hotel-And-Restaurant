import { t as translate } from '@/lib/i18n';
import { useEffect, useRef, useState } from 'react';

export type ApprovalKind = 'quick' | 'qr';
type Challenge = {
    success: boolean;
    message?: string;
    code: string;
    payload: string;
    expires_at: string;
    id: string;
};
type Status = {
    success: boolean;
    approved: boolean;
    denied?: boolean;
    expired?: boolean;
    token?: string;
};

function qrImage(payload: string) {
    const { qrcode } = window as Window & {
        qrcode?: (
            size: number,
            level: string,
        ) => {
            addData: (text: string) => void;
            make: () => void;
            createDataURL: (cell: number, margin: number) => string;
        };
    };
    if (!qrcode) throw new Error('QR library unavailable');
    const qr = qrcode(0, 'M');
    qr.addData(payload);
    qr.make();
    return qr.createDataURL(6, 24);
}

export default function Approval({
    kind,
    csrf,
    close,
}: {
    kind: ApprovalKind;
    csrf: string;
    close: () => void;
}) {
    const qr = kind === 'qr';
    const [code, setCode] = useState('');
    const [status, setStatus] = useState('Generating code…');
    const [seconds, setSeconds] = useState(0);
    const button = useRef<HTMLButtonElement>(null);
    useEffect(() => {
        button.current?.focus();
        const controller = new AbortController();
        const { signal } = controller;
        let poll: number;
        let countdown: number;
        function stop(message: string) {
            window.clearTimeout(poll);
            window.clearInterval(countdown);
            controller.abort();
            setStatus(message);
            setCode('');
            setSeconds(0);
        }
        async function start() {
            const res = await fetch(
                '/shared/user/' +
                    (qr ? 'generate-qr-login' : 'generate-quick-code') +
                    '.php',
                {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                    },
                    signal,
                },
            );
            const data = (await res.json()) as Challenge;
            if (signal.aborted) return;
            if (!data.success) {
                stop(
                    data.message ||
                        'Could not generate a code. Please try again.',
                );
                return;
            }
            const expires = Date.parse(data.expires_at);
            setCode(qr ? qrImage(data.payload) : data.code);
            setStatus('Waiting for approval…');
            function tick() {
                const left = Math.ceil((expires - Date.now()) / 1000);
                if (left > 0) setSeconds(left);
                else stop('Code expired. Close this window and try again.');
            }
            async function check() {
                try {
                    const response = await fetch(
                        '/shared/user/' +
                            (qr
                                ? 'check-qr-login-status'
                                : 'check-code-status') +
                            '.php?id=' +
                            encodeURIComponent(data.id),
                        { signal, cache: 'no-store' },
                    );
                    const result = (await response.json()) as Status;
                    if (signal.aborted) return;
                    if (result.denied) return stop('Sign-in denied.');
                    if (result.expired)
                        return stop(
                            'Code expired. Close this window and try again.',
                        );
                    if (!result.success)
                        return stop(
                            'Unable to check approval. Please try again.',
                        );
                    if (result.approved && result.token) {
                        stop('Signing you in…');
                        window.location.assign(
                            '/shared/user/' +
                                kind +
                                '-login-redirect.php?token=' +
                                encodeURIComponent(result.token),
                        );
                        return;
                    }
                    poll = window.setTimeout(check, 2000);
                } catch {
                    if (!signal.aborted)
                        stop('Unable to check approval. Please try again.');
                }
            }
            countdown = window.setInterval(tick, 1000);
            poll = window.setTimeout(check, 2000);
            tick();
        }
        void start().catch(() => {
            if (!signal.aborted)
                stop('Unable to generate a code. Please try again.');
        });
        return () => {
            controller.abort();
            window.clearTimeout(poll);
            window.clearInterval(countdown);
        };
    }, [kind, qr, csrf]);
    return (
        <div
            id={kind + 'SignModal'}
            className="modal active"
            role="dialog"
            aria-modal="true"
            aria-labelledby="approvalTitle"
            onKeyDown={(e) => {
                if (e.key === 'Escape') close();
            }}
        >
            <div className="modal-content p-6 text-center">
                <h2 id="approvalTitle" className="mb-2 text-lg font-semibold">
                    {qr ? translate("QR Sign-In") : translate("Quick Sign-In Code")}
                </h2>
                {code &&
                    (qr ? (
                        <div className="flex justify-center">
                            <img
                                width={220}
                                height={220}
                                src={code}
                                alt={translate("QR code for signing in")}
                            />
                        </div>
                    ) : (
                        <p className="mb-3 font-mono text-2xl font-bold tracking-widest">
                            {code}
                        </p>
                    ))}
                <p className="modal-description">
                    {translate("On a device where you are signed in, open your profile menu and choose")} <strong>{translate("Approve a sign-in")}</strong>.{' '}
                    {qr
                        ? translate("Choose Scan QR code and scan this code.")
                        : translate("Enter this code.")}{' '}
                    {translate("Check this browser’s details before approving.")}</p>
                <p className="auth-sign-in-status" role="status">
                    {status}
                </p>
                {seconds > 0 && <p className="mb-4">{seconds}s</p>}
                <button
                    ref={button}
                    type="button"
                    className="ui-button ui-button-secondary"
                    onClick={close}
                >
                    {translate("Close")}</button>
            </div>
        </div>
    );
}
